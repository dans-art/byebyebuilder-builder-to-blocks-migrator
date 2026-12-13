<?php
/**
 * Sliders of separate slider plugins stay with that plugin (D75).
 *
 * Avada's “Revolution Slider” and “LayerSlider” elements already save the
 * plugins' own shortcodes, which the Avada adapter keeps as written (D38).
 * Elementor uses widgets that the slider plugins register; this class turns
 * them into the plugin's shortcode with the same slider ID or alias, so the
 * page keeps showing the same slider after the builder is gone.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source;

defined( 'ABSPATH' ) || exit;

/**
 * Third-party slider widgets → shortcodes.
 */
final class SliderPlugins {

	/**
	 * Shortcode tags of the supported slider plugins.
	 */
	public const TAGS = array( 'rev_slider', 'layerslider', 'smartslider3', 'metaslider' );

	/**
	 * Elementor widget type → shortcode tag, and the settings that may hold
	 * the slider ID or alias (first non-empty one wins).
	 */
	private const ELEMENTOR_WIDGETS = array(
		'slider_revolution' => array(
			'tag'  => 'rev_slider',
			'attr' => 'alias',
			'keys' => array( 'revslidertitle', 'alias', 'slider_alias' ),
		),
		'layerslider'       => array(
			'tag'  => 'layerslider',
			'attr' => 'id',
			'keys' => array( 'identifier', 'id', 'slider_id' ),
		),
		'smartslider'       => array(
			'tag'  => 'smartslider3',
			'attr' => 'slider',
			'keys' => array( 'smartsliderid', 'slider', 'slider_id' ),
		),
		'metaslider'        => array(
			'tag'  => 'metaslider',
			'attr' => 'id',
			'keys' => array( 'slider_id', 'id', 'metaslider' ),
		),
	);

	/**
	 * Shortcode for an Elementor widget of a slider plugin ('' when the widget
	 * is not one, or holds no slider reference).
	 *
	 * @param string               $widget   Widget type.
	 * @param array<string, mixed> $settings Widget settings.
	 */
	public static function elementor_shortcode( string $widget, array $settings ): string {
		$known = self::ELEMENTOR_WIDGETS[ $widget ] ?? null;
		if ( null === $known ) {
			return '';
		}
		// Some widgets store the finished shortcode; prefer it as written.
		$stored = self::find_shortcode( $settings );
		if ( '' !== $stored ) {
			return $stored;
		}
		foreach ( $known['keys'] as $key ) {
			$value     = $settings[ $key ] ?? '';
			$has_value = is_scalar( $value ) && '' !== trim( (string) $value );
			if ( $has_value ) {
				return sprintf( '[%s %s="%s"]', $known['tag'], $known['attr'], esc_attr( trim( (string) $value ) ) );
			}
		}
		return '';
	}

	/**
	 * Tag of a shortcode text ('' when none).
	 *
	 * @param string $text Shortcode.
	 */
	public static function tag( string $text ): string {
		return preg_match( '/^\[([a-zA-Z0-9_\-]+)/', $text, $found ) ? $found[1] : '';
	}

	/**
	 * First supported slider shortcode found anywhere in the settings.
	 *
	 * @param array<mixed> $settings Settings.
	 */
	private static function find_shortcode( array $settings ): string {
		$pattern = '/\[(?:' . implode( '|', array_map( 'preg_quote', self::TAGS ) ) . ')\b[^\]]*\]/';
		foreach ( $settings as $value ) {
			if ( is_array( $value ) ) {
				$nested = self::find_shortcode( $value );
				if ( '' !== $nested ) {
					return $nested;
				}
				continue;
			}
			$is_text = is_string( $value ) && str_contains( $value, '[' );
			if ( $is_text && preg_match( $pattern, $value, $found ) ) {
				return $found[0];
			}
		}
		return '';
	}
}
