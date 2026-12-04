<?php
/**
 * Global items section (§8): saved templates, global elements, theme parts,
 * popups, kits, forms and Elementor Pro custom code (D8, D41, D50).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Scan;

defined( 'ABSPATH' ) || exit;

/**
 * Describes builder library posts and what each will become.
 */
final class GlobalItems {

	/**
	 * Elementor template type → planned result.
	 */
	private const ELEMENTOR_TYPES = array(
		'page'           => 'unsynced pattern',
		'section'        => 'unsynced pattern',
		'container'      => 'unsynced pattern',
		'widget'         => 'unsynced pattern',
		'popup'          => 'unsynced pattern (Popups)',
		'header'         => 'template part',
		'footer'         => 'template part',
		'single'         => 'template',
		'single-post'    => 'template',
		'single-page'    => 'template',
		'archive'        => 'template',
		'search-results' => 'template',
		'error-404'      => 'template',
		'loop-item'      => 'post template',
		'kit'            => 'not converted (colors and fonts resolved)',
	);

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
			$becomes = self::ELEMENTOR_TYPES[ $kind ] ?? 'unsynced pattern';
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
