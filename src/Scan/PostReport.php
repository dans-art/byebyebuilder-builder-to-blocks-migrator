<?php
/**
 * Per-post scan report (§8): status, counts, fallbacks, dropped settings.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Scan;

use ByeByeBuilder\Capabilities\Capabilities;
use ByeByeBuilder\IR\Document;
use ByeByeBuilder\Map\MapPlan;
use ByeByeBuilder\Pro;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the report array stored in byebyebuilder_items.report.
 */
final class PostReport {

	public const READY         = 'ready';
	public const PARTIAL       = 'partial';
	public const HAS_FORM      = 'has_form';
	public const NEEDS_BUILDER = 'needs_builder';
	public const ERROR         = 'error';
	public const STALE         = 'stale';

	/**
	 * Builds the report for a parsed post.
	 *
	 * @param \WP_Post                         $post           Post.
	 * @param Document                         $document       Parsed document.
	 * @param array<int, array<string, mixed>> $rows           Node plans (site capabilities).
	 * @param array<int, array<string, mixed>> $upgraded       Node plans (all known capabilities).
	 * @param Capabilities                     $caps           Site capabilities.
	 * @param bool                             $can_render     Builder (and Pro, where needed) active.
	 * @param bool                             $pro_available  Elementor Pro active (ignored for other builders).
	 * @return array<string, mixed>
	 */
	public static function build( \WP_Post $post, Document $document, array $rows, array $upgraded, Capabilities $caps, bool $can_render, bool $pro_available ): array {
		$counts               = array(
			'nodes'              => count( $rows ),
			MapPlan::MAPPED      => 0,
			MapPlan::DEGRADED    => 0,
			MapPlan::HTML        => 0,
			MapPlan::PLACEHOLDER => 0,
			'dropped'            => 0,
			'needs_js'           => 0,
			'needs_pro'          => 0,
		);
		$fallbacks            = array();
		$dropped              = array();
		$forms                = array();
		$definitions          = array();
		$needs_render_missing = false;
		foreach ( $rows as $row ) {
			++$counts[ $row['result'] ];
			$counts['dropped'] += count( $row['dropped'] );
			foreach ( $row['dropped'] as $item ) {
				$dropped[ $item['label'] ] = ( $dropped[ $item['label'] ] ?? 0 ) + 1;
			}
			if ( $row['needs_js'] ) {
				++$counts['needs_js'];
			}
			if ( ! empty( $row['needs_pro'] ) ) {
				++$counts['needs_pro'];
			}
			if ( MapPlan::HTML === $row['result'] ) {
				$fallbacks[] = array(
					'element'  => $row['element'],
					'label'    => $row['label'],
					'notes'    => $row['notes'],
					'needs_js' => $row['needs_js'],
					'path'     => $row['path'],
				);
				$missing_pro = $row['requires_pro'] && ! $pro_available;
				if ( ! $can_render || $missing_pro ) {
					$needs_render_missing = true;
				}
			}
			if ( MapPlan::PLACEHOLDER === $row['result'] ) {
				$forms[] = '' !== $row['form'] ? $row['form'] : $row['label'];
				// The form's fields, recipients and messages, to rebuild it in a form plugin (D23).
				$definition = (array) ( $row['definition'] ?? array() );
				if ( array() !== $definition ) {
					$definitions[] = array( 'path' => $row['path'] ) + $definition;
				}
			}
		}
		$page                 = self::page_settings( $document->page_settings, $caps );
		$counts['needs_pro'] += count( (array) ( $document->page_settings['needs_bbb_pro'] ?? array() ) );
		foreach ( $page['dropped'] as $item ) {
			$dropped[ $item['label'] ] = ( $dropped[ $item['label'] ] ?? 0 ) + 1;
		}

		$has_html     = $counts[ MapPlan::HTML ] > 0;
		$has_degraded = $counts[ MapPlan::DEGRADED ] > 0 || array() !== $dropped;
		$status       = self::READY;
		if ( $has_html || $has_degraded ) {
			$status = self::PARTIAL;
		}
		if ( array() !== $forms ) {
			$status = self::HAS_FORM;
		}
		if ( $needs_render_missing ) {
			$status = self::NEEDS_BUILDER;
		}

		return array(
			'title'        => self::title( $post ),
			'post_type'    => $post->post_type,
			'post_status'  => $post->post_status,
			'builder'      => $document->builder,
			'version'      => $document->version,
			'status'       => $status,
			'counts'       => $counts,
			'fallbacks'    => $fallbacks,
			'dropped'      => $dropped,
			'forms'        => $forms,
			'form_fields'  => $definitions,
			'page'         => $page['notes'],
			'warnings'     => $document->warnings(),
			'upgrade'      => self::upgrade_gain( $rows, $upgraded, $caps ),
			'elements'     => self::element_usage( $rows ),
			'shortcodes'   => self::shortcodes( $rows ),
			'globals'      => array_values( array_unique( array_filter( array_column( $rows, 'ref' ) ) ) ),
			'custom_css'   => count( array_filter( array_column( $rows, 'custom_css' ) ) ) + ( '' !== ( $document->page_settings['custom_css'] ?? '' ) ? 1 : 0 ),
			'modified_gmt' => $post->post_modified_gmt,
		);
	}

	/**
	 * Report for a post that failed before planning.
	 *
	 * @param \WP_Post $post    Post.
	 * @param string   $builder Builder.
	 * @param string   $version Version.
	 * @param string   $message Error message.
	 * @return array<string, mixed>
	 */
	public static function error( \WP_Post $post, string $builder, string $version, string $message ): array {
		return array(
			'title'        => self::title( $post ),
			'post_type'    => $post->post_type,
			'post_status'  => $post->post_status,
			'builder'      => $builder,
			'version'      => $version,
			'status'       => self::ERROR,
			'error'        => $message,
			'counts'       => array(),
			'elements'     => array(),
			'modified_gmt' => $post->post_modified_gmt,
		);
	}

	/**
	 * Page-level settings (D24): what is kept, mapped or reported.
	 *
	 * @param array<string, mixed> $settings Normalized page settings.
	 * @param Capabilities         $caps     Capabilities.
	 * @return array{notes: array<int, string>, dropped: array<int, array{label: string, unlock: string|null}>}
	 */
	private static function page_settings( array $settings, Capabilities $caps ): array {
		$notes   = array();
		$dropped = array();
		$css     = (string) ( $settings['custom_css'] ?? '' );
		if ( '' !== $css ) {
			if ( $caps->has_feature( 'block_custom_css' ) ) {
				$notes[] = 'page custom CSS migrated to block custom CSS';
			} else {
				$dropped[] = array(
					'label'  => 'page custom CSS (reported)',
					'unlock' => 'feature:block_custom_css',
				);
			}
		}
		$template            = (string) ( $settings['template'] ?? '' );
		$is_builder_template = '' !== $template && 'default' !== $template;
		if ( $is_builder_template ) {
			$notes[] = 'page template "' . $template . '" mapped to a target theme template if one matches';
		}
		if ( ! empty( $settings['hide_title'] ) ) {
			$notes[] = 'hidden page title mapped to a no-title template if the target theme has one';
		}
		foreach ( (array) ( $settings['needs_bbb_pro'] ?? array() ) as $label ) {
			$dropped[] = array(
				'label'  => $label . ' (' . Pro::NOTE . ')',
				'unlock' => null,
			);
		}
		foreach ( array_keys( (array) ( $settings['other'] ?? array() ) ) as $key ) {
			$dropped[] = array(
				'label'  => 'page setting: ' . str_replace( '_', ' ', (string) $key ),
				'unlock' => null,
			);
		}
		return array(
			'notes'   => $notes,
			'dropped' => $dropped,
		);
	}

	/**
	 * Gains a newer WordPress would bring, grouped by version (D37).
	 *
	 * @param array<int, array<string, mixed>> $rows     Plans with site capabilities.
	 * @param array<int, array<string, mixed>> $upgraded Plans with all capabilities.
	 * @param Capabilities                     $caps     Site capabilities.
	 * @return array<string, array<string, mixed>>
	 */
	private static function upgrade_gain( array $rows, array $upgraded, Capabilities $caps ): array {
		$by_path = array();
		foreach ( $upgraded as $row ) {
			$by_path[ $row['path'] ] = $row;
		}
		$gains = array();
		foreach ( $rows as $row ) {
			$better = $by_path[ $row['path'] ] ?? null;
			if ( null === $better ) {
				continue;
			}
			$was_html      = MapPlan::HTML === $row['result'];
			$is_html_after = MapPlan::HTML === $better['result'];
			$leaves_html   = $was_html && ! $is_html_after;
			$has_block     = null !== $better['block'];
			$other_block   = $has_block && $better['block'] !== $row['block'];
			$needs_upgrade = null !== $better['needs'];
			$gains_element = $leaves_html || $other_block;
			if ( $gains_element && $needs_upgrade ) {
				$version = Capabilities::since( (string) $better['needs'] );
				$gains[ $version ]['elements'][ (string) $better['block'] ] = ( $gains[ $version ]['elements'][ (string) $better['block'] ] ?? 0 ) + 1;
			}
			$kept_after = array_column( $better['dropped'], 'label' );
			foreach ( $row['dropped'] as $item ) {
				$unlocked = null !== $item['unlock'] && ! in_array( $item['label'], $kept_after, true );
				if ( $unlocked ) {
					$version                       = Capabilities::since( (string) $item['unlock'] );
					$gains[ $version ]['settings'] = ( $gains[ $version ]['settings'] ?? 0 ) + 1;
				}
			}
		}
		$current = $caps->effective_version();
		$gains   = array_filter( $gains, static fn( string $version ): bool => version_compare( $version, $current, '>' ), ARRAY_FILTER_USE_KEY );
		uksort( $gains, 'version_compare' );
		return $gains;
	}

	/**
	 * Element usage for the site-wide summary.
	 *
	 * @param array<int, array<string, mixed>> $rows Plans.
	 * @return array<string, array<string, mixed>>
	 */
	private static function element_usage( array $rows ): array {
		$usage = array();
		foreach ( $rows as $row ) {
			$key = $row['builder'] . '|' . $row['element'];
			if ( ! isset( $usage[ $key ] ) ) {
				$usage[ $key ] = array(
					'builder'  => $row['builder'],
					'element'  => $row['element'],
					'uses'     => 0,
					'results'  => array(),
					'blocks'   => array(),
					'needs_js' => false,
					'degraded' => array(),
				);
			}
			++$usage[ $key ]['uses'];
			$usage[ $key ]['results'][ $row['result'] ] = ( $usage[ $key ]['results'][ $row['result'] ] ?? 0 ) + 1;
			if ( MapPlan::DEGRADED === $row['result'] ) {
				foreach ( self::degraded_reasons( $row ) as $reason ) {
					$usage[ $key ]['degraded'][ $reason ] = ( $usage[ $key ]['degraded'][ $reason ] ?? 0 ) + 1;
				}
			}
			if ( null !== $row['block'] ) {
				$usage[ $key ]['blocks'][ $row['block'] ] = true;
			}
			if ( $row['needs_js'] ) {
				$usage[ $key ]['needs_js'] = true;
			}
		}
		foreach ( $usage as &$entry ) {
			$entry['blocks'] = array_keys( $entry['blocks'] );
		}
		return $usage;
	}

	/**
	 * Why a node is degraded: the mapper's notes ("tabs shown as accordion")
	 * and the settings the target block cannot keep ("tablet padding").
	 *
	 * @param array<string, mixed> $row Node plan.
	 * @return array<int, string>
	 */
	private static function degraded_reasons( array $row ): array {
		$notes   = array_map( 'strval', (array) $row['notes'] );
		$dropped = array_map( static fn( array $item ): string => 'lost: ' . $item['label'], (array) $row['dropped'] );
		return array_values( array_unique( array_merge( $notes, $dropped ) ) );
	}

	/**
	 * Third-party shortcodes kept as written (D38): shortcode nodes and inline ones in text.
	 *
	 * @param array<int, array<string, mixed>> $rows Plans.
	 * @return array<string, int>
	 */
	private static function shortcodes( array $rows ): array {
		$tags = array();
		foreach ( $rows as $row ) {
			if ( '' !== $row['shortcode'] ) {
				$tags[ $row['shortcode'] ] = ( $tags[ $row['shortcode'] ] ?? 0 ) + 1;
			}
			$found = '' !== $row['text'] && preg_match_all( '/\[([a-zA-Z][a-zA-Z0-9_\-]*)[\s\]\/]/', (string) $row['text'], $matches );
			if ( $found ) {
				foreach ( $matches[1] as $tag ) {
					$tags[ $tag ] = ( $tags[ $tag ] ?? 0 ) + 1;
				}
			}
		}
		return $tags;
	}

	/**
	 * Plain-text post title (no texturize entities) for reports and CSV.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function title( \WP_Post $post ): string {
		return html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}
}
