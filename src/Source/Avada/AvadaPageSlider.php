<?php
/**
 * The slider a page shows through its Avada page options.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

defined( 'ABSPATH' ) || exit;

/**
 * Page options can show a slider between the header and the content
 * (Slider Type and the slider of that type). Avada's theme prints it, not
 * the content, so it becomes the first section of the page: the same
 * slider element in a full width container.
 */
final class AvadaPageSlider {

	/**
	 * Slider types: the page option with the slider and the element showing it.
	 *
	 * @var array<string, array{option: string, element: string}>
	 */
	private const TYPES = array(
		'flex'  => array(
			'option'  => 'wooslider',
			'element' => '[fusion_fusionslider name="%s" /]',
		),
		'rev'   => array(
			'option'  => 'revslider',
			'element' => '[rev_slider alias="%s"]',
		),
		'layer' => array(
			'option'  => 'slider',
			'element' => '[layerslider id="%s"]',
		),
	);

	/**
	 * The page's slider as builder elements ('' when it shows none).
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function shortcodes( \WP_Post $post ): string {
		$options = (array) get_post_meta( $post->ID, '_fusion', true );
		$type    = (string) ( $options['slider_type'] ?? '' );
		$known   = self::TYPES[ $type ] ?? null;
		if ( null === $known ) {
			return '';
		}
		$slider  = trim( (string) ( $options[ $known['option'] ] ?? '' ) );
		$is_none = in_array( $slider, array( '', '0' ), true );
		if ( $is_none ) {
			return '';
		}
		$box   = array(
			'type'            => 'flex',
			'hundred_percent' => 'yes',
			'padding_top'     => '0px',
			'padding_bottom'  => '0px',
			'padding_left'    => '0px',
			'padding_right'   => '0px',
			'admin_label'     => __( 'Page slider', 'byebyebuilder-builder-to-blocks-migrator' ),
		);
		$attrs = '';
		foreach ( $box as $name => $value ) {
			$attrs .= sprintf( ' %s="%s"', $name, esc_attr( $value ) );
		}
		return '[fusion_builder_container' . $attrs . '][fusion_builder_row][fusion_builder_column type="1_1" margin_top="0px" margin_bottom="0px"]'
			. sprintf( $known['element'], esc_attr( $slider ) )
			. '[/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
	}
}
