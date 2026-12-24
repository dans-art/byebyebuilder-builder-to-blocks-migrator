<?php
/**
 * Sliders of separate slider plugins stay with that plugin (D75).
 *
 * Avada's “Revolution Slider” and “LayerSlider” elements already save the
 * plugins' own shortcodes, which the Avada adapter keeps as written (D38).
 * Elementor uses widgets that the slider plugins register, and Smart Slider
 * adds an Avada element of its own that only works while Avada's builder
 * loads; this class turns them into the plugin's shortcode with the same
 * slider ID or alias, so the page keeps showing the same slider after the
 * builder is gone. MetaSlider has no builder widget: pages use its shortcode.
 *
 * Checked against Slider Revolution 6.8.2, LayerSlider 7.2.1, Smart Slider
 * 3.5.1 and MetaSlider 3.116 (2026-12-24).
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
	 * Elementor widget type → shortcode tag, the settings that may hold the
	 * slider ID or alias (first non-empty one wins), and the settings the
	 * widget passes on as shortcode attributes of the same name.
	 *
	 * Slider Revolution's widget saves the finished shortcode (`shortcode`,
	 * older versions `text`), which find_shortcode() picks up; its
	 * `revslidertitle` is only the module's display title.
	 */
	private const ELEMENTOR_WIDGETS = array(
		'slider_revolution' => array(
			'tag'    => 'rev_slider',
			'attr'   => 'alias',
			'keys'   => array(),
			'extras' => array(),
		),
		'layerslider'       => array(
			'tag'    => 'layerslider',
			'attr'   => 'id',
			'keys'   => array( 'identifier' ),
			'extras' => array( 'type', 'skin', 'autostart', 'firstslide' ),
		),
		'smartslider'       => array(
			'tag'    => 'smartslider3',
			'attr'   => 'slider',
			'keys'   => array( 'smartsliderid' ),
			'extras' => array(),
		),
	);

	/**
	 * Avada elements of slider plugins → shortcode tag, attribute and the
	 * element attribute holding the slider ID or alias.
	 */
	private const AVADA_ELEMENTS = array(
		'fusion_smartslider3' => array(
			'tag'  => 'smartslider3',
			'attr' => 'slider',
			'key'  => 'slider',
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
			$value = self::text( $settings[ $key ] ?? '' );
			if ( '' === $value ) {
				continue;
			}
			$extras = '';
			foreach ( $known['extras'] as $extra ) {
				$extra_value = self::text( $settings[ $extra ] ?? '' );
				if ( '' !== $extra_value ) {
					$extras .= sprintf( ' %s="%s"', $extra, esc_attr( $extra_value ) );
				}
			}
			return sprintf( '[%s %s="%s"%s]', $known['tag'], $known['attr'], esc_attr( $value ), $extras );
		}
		return '';
	}

	/**
	 * Shortcode for an Avada element of a slider plugin ('' when the element
	 * is not one, or holds no slider reference).
	 *
	 * @param string               $tag  Element tag.
	 * @param array<string, mixed> $atts Element attributes.
	 */
	public static function avada_shortcode( string $tag, array $atts ): string {
		$known = self::AVADA_ELEMENTS[ $tag ] ?? null;
		if ( null === $known ) {
			return '';
		}
		$value = self::text( $atts[ $known['key'] ] ?? '' );
		if ( '' === $value ) {
			return '';
		}
		return sprintf( '[%s %s="%s"]', $known['tag'], $known['attr'], esc_attr( $value ) );
	}

	/**
	 * A setting as trimmed text ('' when it is not a scalar).
	 *
	 * @param mixed $value Setting.
	 */
	private static function text( $value ): string {
		return is_scalar( $value ) ? trim( (string) $value ) : '';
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
