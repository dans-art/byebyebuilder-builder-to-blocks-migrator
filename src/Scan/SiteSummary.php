<?php
/**
 * Site-wide summary of a scan (§8).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Scan;

use ByeByeBuilder\Capabilities\Capabilities;
use ByeByeBuilder\Detect\Detector;
use ByeByeBuilder\Map\MapPlan;

defined( 'ABSPATH' ) || exit;

/**
 * Aggregates post reports into the run report.
 */
final class SiteSummary {

	/**
	 * Posts per status.
	 *
	 * @var array<string, int>
	 */
	private array $statuses = array();

	/**
	 * Element usage keyed builder|element.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $elements = array();

	/**
	 * Upgrade gains by WordPress version.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $upgrade = array();

	/**
	 * Kept shortcodes: tag → [count, posts].
	 *
	 * @var array<string, array{count: int, posts: int}>
	 */
	private array $shortcodes = array();

	/**
	 * Global/template references found in content: ID => number of posts.
	 *
	 * @var array<int, int>
	 */
	private array $referenced = array();

	/**
	 * Global items.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $globals = array();

	/**
	 * Fallback elements that need JavaScript.
	 *
	 * @var int
	 */
	private int $needs_js = 0;

	/**
	 * Form placeholders.
	 *
	 * @var int
	 */
	private int $forms = 0;

	/**
	 * Adds one post report.
	 *
	 * @param array<string, mixed> $report Post report.
	 */
	public function add_post( array $report ): void {
		$status                    = (string) $report['status'];
		$this->statuses[ $status ] = ( $this->statuses[ $status ] ?? 0 ) + 1;
		$this->needs_js           += (int) ( $report['counts']['needs_js'] ?? 0 );
		$this->forms              += count( (array) ( $report['forms'] ?? array() ) );
		foreach ( (array) ( $report['elements'] ?? array() ) as $key => $usage ) {
			if ( ! isset( $this->elements[ $key ] ) ) {
				$this->elements[ $key ] = array(
					'builder'  => $usage['builder'],
					'element'  => $usage['element'],
					'uses'     => 0,
					'posts'    => 0,
					'results'  => array(),
					'blocks'   => array(),
					'needs_js' => false,
				);
			}
			$entry          = &$this->elements[ $key ];
			$entry['uses'] += $usage['uses'];
			++$entry['posts'];
			foreach ( $usage['results'] as $result => $count ) {
				$entry['results'][ $result ] = ( $entry['results'][ $result ] ?? 0 ) + $count;
			}
			$entry['blocks']   = array_values( array_unique( array_merge( $entry['blocks'], $usage['blocks'] ) ) );
			$entry['needs_js'] = $entry['needs_js'] || $usage['needs_js'];
			unset( $entry );
		}
		foreach ( (array) ( $report['upgrade'] ?? array() ) as $version => $gain ) {
			foreach ( (array) ( $gain['elements'] ?? array() ) as $block => $count ) {
				$this->upgrade[ $version ]['elements'][ $block ] = ( $this->upgrade[ $version ]['elements'][ $block ] ?? 0 ) + $count;
			}
			$this->upgrade[ $version ]['settings'] = ( $this->upgrade[ $version ]['settings'] ?? 0 ) + (int) ( $gain['settings'] ?? 0 );
		}
		foreach ( (array) ( $report['shortcodes'] ?? array() ) as $tag => $count ) {
			$this->shortcodes[ $tag ]['count'] = ( $this->shortcodes[ $tag ]['count'] ?? 0 ) + $count;
			$this->shortcodes[ $tag ]['posts'] = ( $this->shortcodes[ $tag ]['posts'] ?? 0 ) + 1;
		}
		$ids = array_unique( array_map( 'intval', (array) ( $report['globals'] ?? array() ) ) );
		foreach ( $ids as $id ) {
			$this->referenced[ $id ] = ( $this->referenced[ $id ] ?? 0 ) + 1;
		}
	}

	/**
	 * Adds a global item.
	 *
	 * @param array<string, mixed> $item Item.
	 */
	public function add_global( array $item ): void {
		$this->globals[] = $item;
	}

	/**
	 * Posts referencing each global/template item: ID => count.
	 *
	 * @return array<int, int>
	 */
	public function referenced_globals(): array {
		return $this->referenced;
	}

	/**
	 * Counts for the run row.
	 *
	 * @param int   $candidates Posts checked.
	 * @param float $seconds    Duration.
	 * @return array<string, mixed>
	 */
	public function counts( int $candidates, float $seconds ): array {
		return array(
			'candidates' => $candidates,
			'posts'      => array_sum( $this->statuses ),
			'statuses'   => $this->statuses,
			'needs_js'   => $this->needs_js,
			'forms'      => $this->forms,
			'globals'    => count( $this->globals ),
			'seconds'    => round( $seconds, 2 ),
		);
	}

	/**
	 * The run report.
	 *
	 * @param Capabilities $caps Capabilities used.
	 * @return array<string, mixed>
	 */
	public function report( Capabilities $caps ): array {
		$elements = array_values( $this->elements );
		foreach ( $elements as &$entry ) {
			$entry['result'] = self::dominant_result( $entry['results'] );
		}
		unset( $entry );
		usort( $elements, static fn( array $a, array $b ): int => $b['uses'] <=> $a['uses'] );

		$owners     = new ShortcodeOwners();
		$detector   = new Detector();
		$shortcodes = array();
		foreach ( $this->shortcodes as $tag => $usage ) {
			if ( $detector->is_builder_shortcode( (string) $tag ) ) {
				continue;
			}
			$owner        = $owners->lookup( (string) $tag );
			$shortcodes[] = array(
				'tag'        => (string) $tag,
				'count'      => $usage['count'],
				'posts'      => $usage['posts'],
				'registered' => $owner['registered'],
				'owner'      => $owner['owner'],
			);
		}
		$upgrade = $this->upgrade;
		uksort( $upgrade, 'version_compare' );
		return array(
			'statuses'      => $this->statuses,
			'elements'      => $elements,
			'needs_js'      => $this->needs_js,
			'forms'         => $this->forms,
			'upgrade'       => array(
				'current' => $caps->effective_version(),
				'gains'   => $upgrade,
			),
			'shortcodes'    => $shortcodes,
			'globals'       => $this->globals,
			'viewport_note' => 'Builder breakpoints are mapped by name; core viewports (mobile ≤ 480px, tablet 481–782px) differ from builder defaults.',
		);
	}

	/**
	 * Summary result of an element type: Mapped / Degraded / HTML / Placeholder.
	 *
	 * @param array<string, int> $results Result counts.
	 */
	private static function dominant_result( array $results ): string {
		foreach ( array( MapPlan::PLACEHOLDER, MapPlan::HTML, MapPlan::DEGRADED ) as $result ) {
			if ( ! empty( $results[ $result ] ) ) {
				return $result;
			}
		}
		return MapPlan::MAPPED;
	}
}
