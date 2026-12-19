<?php
/**
 * Fills in the settings Avada elements take from the Global Options.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

defined( 'ABSPATH' ) || exit;

/**
 * An attribute that is missing or empty falls back to a Global Option (or a
 * fixed default) in Avada; without it spacing and lines would get lost.
 */
final class AvadaDefaults {

	private const SIDES = array( 'top', 'right', 'bottom', 'left' );

	/**
	 * Adds the defaults of an element to its attributes.
	 *
	 * @param string                $tag            Shortcode tag.
	 * @param array<string, string> $atts           Attributes.
	 * @param AvadaOptions          $options        Global Options.
	 * @param bool                  $is_full_width  The page uses a 100% width template.
	 * @return array<string, string>
	 */
	public static function fill( string $tag, array $atts, AvadaOptions $options, bool $is_full_width ): array {
		$defaults = match ( $tag ) {
			'fusion_builder_container'    => self::sides( 'padding', $options, $is_full_width ? 'container_padding_100' : 'container_padding_default' ),
			'fusion_builder_column',
			'fusion_builder_column_inner' => array(
				'margin_top'    => $options->value( 'col_margin', 'top' ),
				'margin_bottom' => $options->value( 'col_margin', 'bottom' ),
			),
			'fusion_title'                => self::sides( 'margin', $options, 'title_margin' ) + self::sides( 'margin', $options, 'title_margin_mobile', '_small' ) + array( 'text_transform' => $options->value( 'title_text_transform' ) ),
			'fusion_star_rating'          => array(
				'font_size'     => (string) ( $atts['icon_font_size'] ?? '' ),
				'text_color'    => (string) ( $atts['icon_color'] ?? '' ),
				'content_align' => (string) ( $atts['alignment'] ?? '' ),
			),
			'fusion_tb_woo_price'         => array(
				'font_size'                     => (string) ( $atts['price_font_size'] ?? '' ),
				'text_color'                    => (string) ( $atts['price_color'] ?? $options->value( 'primary_color' ) ),
				'fusion_font_variant_text_font' => (string) ( $atts['fusion_font_variant_price_typography'] ?? '' ),
				'fusion_font_family_text_font'  => (string) ( $atts['fusion_font_family_price_typography'] ?? '' ),
			),
			'fusion_imageframe'           => self::picture_frame( $atts, $options ),
			'fusion_tb_featured_slider' => array( 'margin_bottom' => '60px' ),
			'fusion_tb_related'           => array( 'margin_top' => '55px' ),
			'fusion_menu'                 => array(
				'text_color'                     => (string) ( $atts['color'] ?? '' ),
				'font_size'                      => '16px',
				'fusion_font_variant_typography' => '400',
			),
			'fusion_content_boxes'        => self::sides( 'margin', $options, 'content_box_margin' ),
			'fusion_menu_anchor'          => array( 'id' => (string) ( $atts['name'] ?? '' ) ),
			'fusion_modal'                => array( 'id' => self::popup_anchor( (string) ( $atts['name'] ?? '' ) ) ),
			'fusion_button'               => self::popup_link( $atts ),
			'fusion_tb_meta'              => self::meta( $atts, $options ),
			'fusion_tb_pagination'        => self::pagination( $atts, $options ),
			'fusion_breadcrumbs'          => array(
				'font_size'  => $options->value( 'breadcrumbs_font_size' ),
				'text_color' => $options->value( 'breadcrumbs_text_color' ),
			),
			default                       => array(),
		};
		foreach ( $defaults as $key => $value ) {
			$is_unset = '' === trim( (string) ( $atts[ $key ] ?? '' ) );
			if ( $is_unset && '' !== $value ) {
				$atts[ $key ] = $value;
			}
		}
		if ( 'fusion_tb_pagination' === $tag ) {
			// Its border size is for the lines above and below only.
			unset( $atts['border_size'] );
		}
		return $atts;
	}

	/**
	 * Anchor of a popup.
	 *
	 * @param string $name Name of the popup.
	 */
	public static function popup_anchor( string $name ): string {
		$slug = sanitize_title( $name );
		return '' !== $slug ? 'popup-' . $slug : '';
	}

	/**
	 * Link of a button that opens a popup of the page.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, string>
	 */
	private static function popup_link( array $atts ): array {
		$anchor = self::popup_anchor( (string) ( $atts['modal'] ?? '' ) );
		return '' !== $anchor ? array( 'link' => '#' . $anchor ) : array();
	}

	/**
	 * Border and round corners of a picture.
	 *
	 * @param array<string, string> $atts    Attributes.
	 * @param AvadaOptions          $options Global Options.
	 * @return array<string, string>
	 */
	private static function picture_frame( array $atts, AvadaOptions $options ): array {
		$radius = trim( (string) ( $atts['borderradius'] ?? '' ) );
		$radius = '' !== $radius ? $radius : $options->value( 'imageframe_border_radius' );
		$width  = trim( (string) ( $atts['bordersize'] ?? '' ) );
		$color  = trim( (string) ( $atts['bordercolor'] ?? '' ) );
		return array(
			'border_radius' => 'round' === $radius ? '50%' : $radius,
			'border_size'   => '' !== $width ? $width : $options->value( 'imageframe_border_size' ),
			'border_color'  => '' !== $color ? $color : $options->value( 'imgframe_border_color' ),
			'border_style'  => 'solid',
		);
	}

	/**
	 * The four sides of a spacing option.
	 *
	 * @param string       $property padding or margin.
	 * @param AvadaOptions $options  Global Options.
	 * @param string       $option   Option key.
	 * @param string       $suffix   Attribute suffix ('_small' for phones).
	 * @return array<string, string>
	 */
	private static function sides( string $property, AvadaOptions $options, string $option, string $suffix = '' ): array {
		$sides = array();
		foreach ( self::SIDES as $side ) {
			$sides[ $property . '_' . $side . $suffix ] = $options->value( $option, $side );
		}
		return $sides;
	}

	/**
	 * The line of post details: small text between two thin lines.
	 *
	 * @param array<string, string> $atts    Attributes.
	 * @param AvadaOptions          $options Global Options.
	 * @return array<string, string>
	 */
	private static function meta( array $atts, AvadaOptions $options ): array {
		return array(
			'font_size'           => $options->value( 'meta_font_size' ),
			'text_color'          => $options->value( 'link_color' ),
			'border_color'        => $options->value( 'sep_color' ),
			'border_style'        => 'solid',
			'border_sizes_top'    => (string) ( $atts['border_top'] ?? '1px' ),
			'border_sizes_bottom' => (string) ( $atts['border_bottom'] ?? '1px' ),
			'min_height'          => (string) ( $atts['height'] ?? '33' ),
		);
	}

	/**
	 * Previous / next links between two lines.
	 *
	 * @param array<string, string> $atts    Attributes.
	 * @param AvadaOptions          $options Global Options.
	 * @return array<string, string>
	 */
	private static function pagination( array $atts, AvadaOptions $options ): array {
		$size = (string) ( $atts['border_size'] ?? '1' );
		return array(
			'font_size'           => $options->value( 'body_typography', 'font-size' ),
			'text_color'          => $options->value( 'link_color' ),
			'border_color'        => $options->value( 'sep_color' ),
			'border_style'        => 'solid',
			'border_sizes_top'    => $size,
			'border_sizes_bottom' => $size,
			'min_height'          => (string) ( $atts['height'] ?? '36' ),
		);
	}
}
