<?php
/**
 * How the parts of an Elementor widget look.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Elementor;

defined( 'ABSPATH' ) || exit;

/**
 * Widgets made of several parts (an icon box has an icon, a title and a text)
 * keep the colors and fonts of each part under names of their own. Here they
 * become one set of styles per part, so no part takes over another one's look.
 * The values not set are the ones of Elementor's own widget CSS.
 */
final class ElementorLook {

	/**
	 * Widgets whose own settings belong to a part: the element itself only
	 * keeps the settings of the Advanced tab.
	 */
	private const COMPOSITE = array( 'icon-box', 'image-box', 'testimonial', 'accordion', 'nested-accordion', 'toggle', 'divider', 'social-icons', 'flip-box', 'call-to-action', 'price-list', 'testimonial-carousel', 'posts', 'archive-posts', 'search-form', 'post-navigation', 'post-info' );

	/**
	 * Widgets with fonts for several parts, and the group of the part the
	 * block shows (a menu's links, not its dropdown), or '' where the block
	 * has a look of its own (the Mini-Cart's icon and bubble).
	 */
	private const MAIN_TYPOGRAPHY = array(
		'nav-menu'              => 'menu_typography',
		'woocommerce-menu-cart' => '',
	);

	/**
	 * Line around accordion items.
	 */
	private const LINE = '#d5d8dc';

	/**
	 * Settings that style the element itself.
	 *
	 * @param string               $widget   Widget type.
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	public static function own_settings( string $widget, array $settings ): array {
		$has_parts = isset( self::MAIN_TYPOGRAPHY[ $widget ] );
		if ( $has_parts ) {
			$main     = self::MAIN_TYPOGRAPHY[ $widget ];
			$settings = array_filter(
				$settings,
				static function ( string $key ) use ( $main ): bool {
					$is_font    = str_contains( $key, 'typography_' );
					$is_of_main = '' !== $main && str_starts_with( $key, $main . '_' );
					return ! $is_font || $is_of_main;
				},
				ARRAY_FILTER_USE_KEY
			);
		}
		if ( 'icon-list' === $widget ) {
			unset( $settings['icon_color'], $settings['divider_color'] );
			foreach ( array( '', '_tablet', '_mobile' ) as $device ) {
				$settings[ 'align' . $device ] = $settings[ 'icon_align' . $device ] ?? '';
			}
			return $settings;
		}
		if ( 'animated-headline' === $widget ) {
			foreach ( array( '', '_tablet', '_mobile' ) as $device ) {
				$settings[ 'align' . $device ] = $settings[ 'alignment' . $device ] ?? '';
			}
			return array_filter( $settings, static fn( string $key ): bool => ! str_starts_with( $key, 'words_' ) && 'marker_color' !== $key, ARRAY_FILTER_USE_KEY );
		}
		$is_composite = in_array( $widget, self::COMPOSITE, true );
		if ( ! $is_composite ) {
			return $settings;
		}
		return array_filter( $settings, static fn( string $key ): bool => (bool) preg_match( '/^(_|motion_fx|sticky|hover_animation|custom_css)/', $key ), ARRAY_FILTER_USE_KEY );
	}

	/**
	 * Styles of one part: the desktop values, plus '@tablet' and '@mobile' with
	 * the values of those screens.
	 *
	 * @param array<string, mixed>  $settings   Settings.
	 * @param string                $typography Typography group of the part, e.g. title_typography.
	 * @param string                $color      Color setting of the part.
	 * @param array<string, string> $defaults   Styles where nothing is set.
	 * @return array<string, mixed>
	 */
	public static function part( array $settings, string $typography, string $color, array $defaults = array() ): array {
		$plain = array( 'title_color' => $settings[ $color ] ?? '' );
		foreach ( $settings as $key => $value ) {
			$key       = (string) $key;
			$is_member = str_starts_with( $key, $typography . '_' );
			if ( $is_member ) {
				$plain[ 'typography_' . substr( $key, strlen( $typography ) + 1 ) ] = $value;
			}
		}
		$styles = ElementorStyles::styles( $plain );
		$part   = $styles->get( 'base' ) + $defaults;
		foreach ( array( 'tablet', 'mobile' ) as $state ) {
			$values = $styles->get( $state );
			if ( array() !== $values ) {
				$part[ '@' . $state ] = $values;
			}
		}
		return $part;
	}

	/**
	 * Icon box and image box.
	 *
	 * @param string               $widget   Widget type.
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	public static function feature_box( string $widget, array $settings ): array {
		$is_icon  = 'icon-box' === $widget;
		$position = self::value( $settings, 'position', 'top' );
		$layout   = match ( $position ) {
			'left', 'inline-start', 'start' => 'side-left',
			'right', 'inline-end', 'end'    => 'side-right',
			default                         => 'icon-on-top',
		};
		$is_top = 'icon-on-top' === $layout;
		$align  = self::align( self::value( $settings, 'text_align', $is_top ? 'center' : 'left' ) );
		$space  = self::value( $settings, $is_icon ? 'icon_space' : 'image_space', '15px' );
		$title  = self::part( $settings, 'title_typography', 'title_color', array( 'typography.lineHeight' => '1.2' ) );
		$text   = self::part( $settings, 'description_typography', 'description_color' );

		$title['spacing.margin.top']    = $is_top ? $space : '0px';
		$title['spacing.margin.bottom'] = self::value( $settings, 'title_bottom_space', '1rem' );
		$look                           = array(
			'layout'     => $layout,
			'text_align' => $align,
			'gap'        => '0px',
			'side_gap'   => $space,
			'side_align' => self::value( $settings, 'content_vertical_alignment', 'top' ),
			'title'      => $title,
			'text'       => $text,
			'icon_size'  => self::value( $settings, 'icon_size', '50px' ),
			'icon_color' => self::value( $settings, 'primary_color', '' ),
		);
		foreach ( array( 'tablet', 'mobile' ) as $state ) {
			$own = self::align( self::value( $settings, 'text_align_' . $state, '' ) );
			if ( '' !== $own ) {
				$look[ 'text_align_' . $state ] = $own;
			}
		}
		if ( ! $is_icon ) {
			$look['image_width'] = self::value( $settings, 'image_size', '30%' );
		}
		return $look;
	}

	/**
	 * Testimonial: the block carries the look of the name, the text has its own.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	public static function testimonial( array $settings ): array {
		$align = self::align( self::value( $settings, 'testimonial_alignment', 'center' ) );
		return array(
			'quote' => self::part( $settings, 'name_typography', 'name_text_color', array( 'typography.textAlign' => $align ) ),
			'text'  => self::part( $settings, 'content_typography', 'content_content_color', array( 'typography.fontSize' => '1.3em' ) ),
		);
	}

	/**
	 * Accordion and toggle.
	 *
	 * @param string               $widget   Widget type.
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	public static function accordion( string $widget, array $settings ): array {
		$is_toggle = 'toggle' === $widget;
		$is_nested = 'nested-accordion' === $widget;
		$width     = self::value( $settings, 'border_width', '1px' );
		$color     = self::value( $settings, 'border_color', self::LINE );
		$sides     = $is_toggle ? array( 'bottom' ) : array( 'top', 'right', 'bottom', 'left' );
		$item      = array();
		foreach ( $is_nested ? array() : $sides as $side ) {
			$item[ 'border.' . $side . '.width' ] = $width;
			$item[ 'border.' . $side . '.style' ] = 'solid';
			$item[ 'border.' . $side . '.color' ] = $color;
		}
		$title = self::part(
			$settings,
			'title_typography',
			$is_nested ? 'normal_title_color' : 'title_color',
			array(
				'typography.fontWeight' => '700',
				'typography.lineHeight' => '1',
			)
		);
		foreach ( array( 'top', 'bottom' ) as $side ) {
			$title[ 'spacing.padding.' . $side ] = self::side( $settings['title_padding'] ?? null, $side, '15px' );
		}
		$background = self::value( $settings, 'title_background', '' );
		if ( '' !== $background ) {
			$title['color.background'] = $background;
		}
		$icon     = $settings['selected_icon'] ?? $settings['accordion_item_title_icon'] ?? null;
		$has_icon = ! is_array( $icon ) || '' !== ( $icon['value'] ?? '' );
		$align    = self::value( $settings, 'icon_align', $is_nested ? 'end' : 'left' );
		$tag      = self::value( $settings, 'title_html_tag', 'div' );
		$level    = preg_match( '/^h([1-6])$/', $tag, $found ) ? (int) $found[1] : 3;
		return array(
			'title'       => $title,
			'item'        => $item,
			'text'        => self::part( $settings, 'content_typography', 'content_color' ),
			'title_level' => $level,
			'icon_left'   => $has_icon && in_array( $align, array( 'left', 'start' ), true ),
			'no_icon'     => ! $has_icon,
			'inset'       => self::side( $settings['title_padding'] ?? null, 'left', $is_toggle ? '15px' : '20px' ),
			'panel_space' => self::side( $settings['content_padding'] ?? null, 'top', '15px' ),
			'gap'         => self::value( $settings, $is_toggle ? 'space_between' : 'accordion_item_title_space_between', '0px' ),
		);
	}

	/**
	 * Divider line.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, string>
	 */
	public static function divider( array $settings ): array {
		$gap = self::value( $settings, 'gap', '15px' );
		return array(
			'color'         => self::value( $settings, 'color', '' ),
			'style'         => self::value( $settings, 'style', '' ),
			'width'         => self::value( $settings, 'width', '' ),
			'thickness'     => self::value( $settings, 'weight', '' ),
			'align'         => self::align( self::value( $settings, 'align', 'left' ) ),
			'margin_top'    => $gap,
			'margin_bottom' => $gap,
		);
	}

	/**
	 * Icons of an icon list: size, color and the space to the text (a
	 * quarter of the icon and 5px, plus the own gap).
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, string>
	 */
	public static function list_icons( array $settings ): array {
		$size  = self::value( $settings, 'icon_size', '14px' );
		$size  = is_numeric( $size ) ? $size . 'px' : $size;
		$extra = self::value( $settings, 'text_indent', '0px' );
		$is_px = str_ends_with( $size, 'px' ) && str_ends_with( $extra, 'px' );
		$gap   = $is_px ? round( (float) $size / 4 + 5 + (float) $extra, 2 ) . 'px' : 'calc(' . $size . ' / 4 + 5px + ' . $extra . ')';
		return array(
			'size'  => $size,
			'gap'   => $gap,
			'color' => self::value( $settings, 'icon_color', '' ),
		);
	}

	/**
	 * Social icons: size, colors and spacing.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	public static function social( array $settings ): array {
		$icon      = self::value( $settings, 'icon_size', '25px' );
		$padding   = self::value( $settings, 'icon_padding', '0.5em' );
		$pixels    = (float) $icon;
		$around    = str_ends_with( $padding, 'em' ) ? (float) $padding * $pixels : (float) $padding;
		$is_custom = 'custom' === ( $settings['icon_color'] ?? '' );
		$box       = $is_custom ? self::value( $settings, 'icon_primary_color', '' ) : '';
		$is_clear  = $is_custom && self::is_transparent( $box );
		$look      = array(
			'look'  => $is_clear ? 'plain' : 'boxed',
			'size'  => (int) round( $is_clear ? $pixels : $pixels + 2 * $around ),
			'gap'   => self::value( $settings, 'icon_spacing', '5px' ),
			'align' => self::align( self::value( $settings, 'align', 'center' ) ),
		);
		foreach ( array( 'tablet', 'mobile' ) as $state ) {
			$look[ 'align_' . $state ] = self::align( self::value( $settings, 'align_' . $state, '' ) );
		}
		if ( $is_custom ) {
			$look['icon'] = self::value( $settings, 'icon_secondary_color', '#ffffff' );
		}
		if ( $is_custom && ! $is_clear ) {
			$look['box'] = $box;
		}
		if ( ! $is_clear ) {
			$look['radius'] = self::social_radius( $settings );
		}
		return $look;
	}

	/**
	 * Corners of social icon boxes: the own radius, else the shape's
	 * (square 0, rounded 10%, circle as round as core's).
	 *
	 * @param array<string, mixed> $settings Settings.
	 */
	private static function social_radius( array $settings ): string {
		$box     = $settings['border_radius'] ?? null;
		$corners = array();
		foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
			$corners[] = self::side( $box, $side, '' );
		}
		$has_own = '' !== implode( '', $corners );
		if ( $has_own ) {
			$corners  = array_map( static fn( string $corner ): string => '' !== $corner ? $corner : '0', $corners );
			$is_equal = 1 === count( array_unique( $corners ) );
			return $is_equal ? $corners[0] : implode( ' ', $corners );
		}
		return match ( (string) ( $settings['shape'] ?? 'rounded' ) ) {
			'square'  => '0',
			'circle'  => '',
			default   => '10%',
		};
	}

	/**
	 * Whether a color shows nothing: #RRGGBB00, rgba(…, 0) or "transparent".
	 *
	 * @param string $color CSS color.
	 */
	private static function is_transparent( string $color ): bool {
		$color    = strtolower( trim( $color ) );
		$is_named = 'transparent' === $color;
		$is_hex   = (bool) preg_match( '/^#[0-9a-f]{6}0[0-9a-f]$/', $color );
		$is_rgba  = (bool) preg_match( '/^rgba\(.*,\s*0?\.?0+\s*\)$/', $color );
		return $is_named || $is_hex || $is_rgba;
	}

	/**
	 * Left, center or right from Elementor's names.
	 *
	 * @param string $value start, end, flex-start or flex-end.
	 */
	public static function align( string $value ): string {
		return match ( $value ) {
			'start', 'flex-start' => 'left',
			'end', 'flex-end'     => 'right',
			default               => $value,
		};
	}

	/**
	 * A setting as CSS value, or what Elementor uses when it is not set.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @param string               $key      Key.
	 * @param string               $fallback Default.
	 */
	private static function value( array $settings, string $key, string $fallback ): string {
		$value = ElementorStyles::scalar( $settings[ $key ] ?? null );
		return '' !== $value ? $value : $fallback;
	}

	/**
	 * One side of a dimensions setting.
	 *
	 * @param mixed  $box      Dimensions value.
	 * @param string $side     top, right, bottom, left.
	 * @param string $fallback Default.
	 */
	private static function side( mixed $box, string $side, string $fallback ): string {
		$size = is_array( $box ) ? (string) ( $box[ $side ] ?? '' ) : '';
		return '' !== $size ? ElementorStyles::with_unit( $size, (string) ( $box['unit'] ?? 'px' ) ) : $fallback;
	}
}
