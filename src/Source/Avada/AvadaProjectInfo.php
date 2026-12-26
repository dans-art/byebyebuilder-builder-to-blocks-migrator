<?php
/**
 * The Project URL and Copyright of an Avada portfolio item.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

defined( 'ABSPATH' ) || exit;

/**
 * A portfolio item's page options can hold a Project URL and a Copyright
 * link. Avada's Project Details print them from the post's options; core has
 * no block that reads them, so they become text at the end of the item's
 * content (decided 2026-12-24).
 */
final class AvadaProjectInfo {

	/**
	 * The links: page option of the address and of its text, with the label.
	 *
	 * @var array<string, string>
	 */
	private const LINKS = array(
		'project_url' => 'project_url_text',
		'copy_url'    => 'copy_url_text',
	);

	/**
	 * The item's links as builder elements ('' when it has none).
	 *
	 * @param \WP_Post $post        Post.
	 * @param bool     $opens_tab   Whether the links open in a new tab (Avada's portfolio_link_icon_target).
	 */
	public static function shortcodes( \WP_Post $post, bool $opens_tab ): string {
		$is_work = 'avada_portfolio' === $post->post_type;
		if ( ! $is_work ) {
			return '';
		}
		$options = (array) get_post_meta( $post->ID, '_fusion', true );
		$labels  = array(
			'project_url' => __( 'Project URL:', 'byebyebuilder-builder-to-blocks-migrator' ),
			'copy_url'    => __( 'Copyright:', 'byebyebuilder-builder-to-blocks-migrator' ),
		);
		$target  = $opens_tab ? ' target="_blank" rel="noopener noreferrer"' : '';
		$lines   = '';
		foreach ( self::LINKS as $url_key => $text_key ) {
			$url       = trim( (string) ( $options[ $url_key ] ?? '' ) );
			$text      = trim( (string) ( $options[ $text_key ] ?? '' ) );
			$has_link  = '' !== $url;
			$has_text  = '' !== $text;
			$is_listed = $has_link && $has_text;
			if ( ! $is_listed ) {
				continue;
			}
			$lines .= sprintf(
				'<p><strong>%s</strong> <a href="%s"%s>%s</a></p>',
				esc_html( $labels[ $url_key ] ),
				esc_url( $url ),
				$target,
				wp_kses_post( $text )
			);
		}
		if ( '' === $lines ) {
			return '';
		}
		return '[fusion_builder_container type="flex" admin_label="' . esc_attr__( 'Project details', 'byebyebuilder-builder-to-blocks-migrator' ) . '"][fusion_builder_row][fusion_builder_column type="1_1"][fusion_text]'
			. $lines
			. '[/fusion_text][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
	}
}
