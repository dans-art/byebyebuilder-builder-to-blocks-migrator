<?php
/**
 * Global items section (§8): saved templates, global elements, theme parts,
 * popups, kits, forms and Elementor Pro custom code (D8, D41, D50).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Scan;

use ByeByeBuilder\Pro;

defined( 'ABSPATH' ) || exit;

/**
 * Describes builder library posts and what each will become.
 */
final class GlobalItems {

	/**
	 * Free Elementor template type → planned result.
	 */
	private const ELEMENTOR_TYPES = array(
		'page'      => 'unsynced pattern',
		'section'   => 'unsynced pattern',
		'container' => 'unsynced pattern',
		'kit'       => 'not converted (colors and fonts resolved)',
	);

	/**
	 * Elementor Pro template types: converted by ByeByeBuilder Pro only (D64).
	 */
	public const ELEMENTOR_PRO_TYPES = array( 'widget', 'popup', 'header', 'footer', 'single', 'single-post', 'single-page', 'archive', 'search-results', 'error-404', 'loop-item' );

	/**
	 * Avada post type → planned result.
	 */
	private const AVADA_TYPES = array(
		'fusion_element'    => 'unsynced pattern',
		'fusion_template'   => 'unsynced pattern',
		'fusion_tb_section' => 'template part / template',
		'fusion_tb_layout'  => 'template mapping (display conditions)',
		'awb_off_canvas'    => 'unsynced pattern (Popups)',
		'fusion_form'       => 'form placeholder + JSON export',
		'slide'             => 'not converted',
	);

	/**
	 * One global item row.
	 *
	 * @param \WP_Post                  $post       Library post.
	 * @param int                       $references Number of posts that reference this item.
	 * @param array<string, mixed>|null $theme      Theme plan summary of the part (PlanSummary), if it is one.
	 * @return array<string, mixed>
	 */
	public static function describe( \WP_Post $post, int $references, ?array $theme = null ): array {
		$is_referenced = $references > 0;
		$kind          = $post->post_type;
		$becomes       = self::AVADA_TYPES[ $post->post_type ] ?? '';
		if ( 'elementor_library' === $post->post_type ) {
			$kind    = (string) get_post_meta( $post->ID, '_elementor_template_type', true );
			$becomes = self::elementor_result( $kind );
		}
		$is_pattern = str_starts_with( $becomes, 'unsynced pattern' );
		if ( $is_pattern && $is_referenced ) {
			$becomes = 'synced pattern';
		}
		if ( 'elementor_snippet' === $post->post_type ) {
			$kind    = 'custom code';
			$becomes = 'not converted (copy manually)';
		}
		$conditions = get_post_meta( $post->ID, '_elementor_conditions', true );
		$item       = array(
			'id'         => $post->ID,
			'title'      => PostReport::title( $post ),
			'post_type'  => $post->post_type,
			'kind'       => $kind,
			'becomes'    => $becomes,
			'referenced' => $references,
			'conditions' => is_array( $conditions ) ? array_values( array_map( 'strval', $conditions ) ) : array(),
			'templates'  => array(),
			'lost'       => array(),
		);
		if ( null !== $theme ) {
			$item = array_merge( $item, array_intersect_key( $theme, array_flip( array( 'becomes', 'templates', 'conditions', 'lost' ) ) ) );
		}
		return $item;
	}

	/**
	 * Planned result of an Elementor library post by template type.
	 *
	 * @param string $kind Template type (_elementor_template_type).
	 */
	private static function elementor_result( string $kind ): string {
		$is_pro_type = in_array( $kind, self::ELEMENTOR_PRO_TYPES, true );
		$default     = $is_pro_type ? 'not converted (' . Pro::NOTE . ')' : 'unsynced pattern';
		$becomes     = self::ELEMENTOR_TYPES[ $kind ] ?? $default;
		/**
		 * Filters what an Elementor library post becomes. ByeByeBuilder Pro
		 * returns the results of the Elementor Pro template types (D64).
		 *
		 * @param string $becomes Planned result.
		 * @param string $kind    Template type.
		 */
		return (string) apply_filters( 'byebyebuilder_elementor_template_result', $becomes, $kind );
	}

	/**
	 * Elementor Pro Custom Code snippets with their code (D41).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function custom_code(): array {
		$snippets = get_posts(
			array(
				'post_type'      => 'elementor_snippet',
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'posts_per_page' => -1,
			)
		);
		$out      = array();
		foreach ( $snippets as $snippet ) {
			$conditions = get_post_meta( $snippet->ID, '_elementor_conditions', true );
			$out[]      = array(
				'id'         => $snippet->ID,
				'title'      => PostReport::title( $snippet ),
				'status'     => $snippet->post_status,
				'location'   => (string) get_post_meta( $snippet->ID, '_elementor_location', true ),
				'priority'   => (int) get_post_meta( $snippet->ID, '_elementor_priority', true ),
				'conditions' => is_array( $conditions ) ? array_values( array_map( 'strval', $conditions ) ) : array(),
				'code'       => (string) get_post_meta( $snippet->ID, '_elementor_code', true ),
			);
		}
		return $out;
	}
}
