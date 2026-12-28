<?php
/**
 * Header and footer of the Hello Elementor theme.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Elementor;

defined( 'ABSPATH' ) || exit;

/**
 * Hello Elementor draws its header and footer from the Elementor kit (Site
 * Settings → Header & Footer) when no Theme Builder template takes their place.
 * This class writes them as Elementor elements, so the adapter converts them
 * like any other content: a row with the site branding, the menu and, in the
 * footer, the copyright line.
 */
final class HelloTheme {

	/**
	 * Theme folder (template) of Hello Elementor.
	 */
	public const TEMPLATE = 'hello-elementor';

	/**
	 * Part IDs: the parts have no post of their own.
	 */
	public const HEADER_ID = -1;
	public const FOOTER_ID = -2;

	/**
	 * Hello's own look, from its header-footer.css.
	 */
	private const TITLE_SIZE = array(
		'header' => 2.5,
		'footer' => 1.5,
	);

	/**
	 * Content width of a boxed header or footer.
	 */
	private const BOXED_WIDTH = array(
		'unit' => 'px',
		'size' => 1140,
	);

	/**
	 * Elements of the header or footer, or none when Hello hides it.
	 *
	 * @param string               $area 'header' or 'footer'.
	 * @param array<string, mixed> $kit  Kit settings (_elementor_page_settings).
	 * @param array<string, mixed> $site Site: has_logo, name, tagline, menu (ID of the menu at the area's location, 0 for none), dynamic (Hello's Header & Footer feature is on).
	 * @return array<int, array<string, mixed>>
	 */
	public static function elements( string $area, array $kit, array $site ): array {
		$is_dynamic = ! empty( $site['dynamic'] );
		$children   = $is_dynamic ? self::dynamic_children( $area, $kit, $site ) : self::classic_children( $area, $site );
		if ( array() === $children ) {
			return array();
		}
		$own = $is_dynamic ? self::settings( $kit, 'hello_' . $area . '_' ) : array();
		return array( self::row( $area, $own, $children ) );
	}

	/**
	 * Settings of one area without their prefix, globals included.
	 *
	 * @param array<string, mixed> $kit    Kit settings.
	 * @param string               $prefix Prefix, e.g. hello_header_.
	 * @return array<string, mixed>
	 */
	public static function settings( array $kit, string $prefix ): array {
		$own     = array();
		$globals = array();
		foreach ( $kit as $key => $value ) {
			if ( str_starts_with( (string) $key, $prefix ) ) {
				$own[ substr( (string) $key, strlen( $prefix ) ) ] = $value;
			}
		}
		foreach ( (array) ( $kit['__globals__'] ?? array() ) as $key => $value ) {
			if ( str_starts_with( (string) $key, $prefix ) ) {
				$globals[ substr( (string) $key, strlen( $prefix ) ) ] = $value;
			}
		}
		if ( array() !== $globals ) {
			$own['__globals__'] = $globals;
		}
		return $own;
	}

	/**
	 * Header or footer of Hello's Header & Footer feature.
	 *
	 * @param string               $area Area.
	 * @param array<string, mixed> $kit  Kit settings.
	 * @param array<string, mixed> $site Site.
	 * @return array<int, array<string, mixed>>
	 */
	private static function dynamic_children( string $area, array $kit, array $site ): array {
		$own      = self::settings( $kit, 'hello_' . $area . '_' );
		$shows    = static fn( string $part ): bool => 'yes' === ( $own[ $part . '_display' ] ?? 'yes' );
		$has_logo = ! empty( $site['has_logo'] );
		// Hello's header shows the title where the site has no logo; its footer shows nothing there.
		$default_type = 'header' === $area && ! $has_logo ? 'title' : 'logo';
		$logo_type    = (string) ( $own['logo_type'] ?? $default_type );
		$branding     = array();
		$name         = (string) ( $site['name'] ?? '' );
		$tagline      = (string) ( $site['tagline'] ?? '' );
		$shows_logo   = $shows( 'logo' ) && 'logo' === $logo_type && $has_logo;
		$shows_title  = $shows( 'logo' ) && 'title' === $logo_type && '' !== $name;
		if ( $shows_logo ) {
			$branding[] = self::logo( $own );
		}
		if ( $shows_title ) {
			$branding[] = self::title( $area, $own );
		}
		if ( $shows( 'tagline' ) && '' !== $tagline ) {
			$branding[] = self::tagline( $own );
		}
		$children = array();
		if ( array() !== $branding ) {
			$children[] = self::branding( $branding );
		}
		$menu = (int) ( $site['menu'] ?? 0 );
		if ( $shows( 'menu' ) && $menu > 0 ) {
			$children[] = self::menu( $menu, $own );
		}
		$copyright = (string) ( $own['copyright_text'] ?? __( 'All rights reserved', 'byebyebuilder-builder-to-blocks-migrator' ) );
		$has_line  = 'footer' === $area && $shows( 'copyright' ) && '' !== trim( $copyright );
		if ( $has_line ) {
			$children[] = self::copyright( $copyright, $own );
		}
		return $children;
	}

	/**
	 * Header or footer of Hello's classic templates: the site's logo or
	 * title, the tagline and the menu in the header; the menu in the footer.
	 *
	 * @param string               $area Area.
	 * @param array<string, mixed> $site Site.
	 * @return array<int, array<string, mixed>>
	 */
	private static function classic_children( string $area, array $site ): array {
		$children = array();
		$name     = (string) ( $site['name'] ?? '' );
		$tagline  = (string) ( $site['tagline'] ?? '' );
		if ( 'header' === $area ) {
			$branding = array();
			if ( ! empty( $site['has_logo'] ) ) {
				$branding[] = self::logo( array() );
			} elseif ( '' !== $name ) {
				$branding[] = self::title( $area, array() );
			}
			if ( '' !== $tagline ) {
				$branding[] = self::tagline( array() );
			}
			if ( array() !== $branding ) {
				$children[] = self::branding( $branding );
			}
		}
		$menu = (int) ( $site['menu'] ?? 0 );
		if ( $menu > 0 ) {
			$children[] = self::menu( $menu, array() );
		}
		return $children;
	}

	/**
	 * The row of the header or footer: the items spread over the width.
	 *
	 * @param string                           $area     Area.
	 * @param array<string, mixed>             $own      Area settings.
	 * @param array<int, array<string, mixed>> $children Elements.
	 * @return array<string, mixed>
	 */
	private static function row( string $area, array $own, array $children ): array {
		$layout     = (string) ( $own['layout'] ?? 'default' );
		$is_full    = 'full-width' === ( $own['width'] ?? 'boxed' );
		$is_stacked = 'stacked' === $layout;
		$direction  = 'inverted' === $layout ? 'row-reverse' : 'row';
		$side       = ElementorStyles::scalar( $own['gap'] ?? null );
		$side       = '' !== $side ? $side : '0';
		$settings   = array(
			'html_tag'             => $area,
			'content_width'        => $is_full ? 'full' : 'boxed',
			'boxed_width'          => $own['custom_width'] ?? self::BOXED_WIDTH,
			'flex_direction'       => $is_stacked ? 'column' : $direction,
			'flex_justify_content' => $is_stacked ? 'center' : 'space-between',
			'flex_align_items'     => 'center',
			'flex_wrap'            => 'wrap',
			'flex_gap'             => self::no_gap(),
			'padding'              => array(
				'unit'     => 'custom',
				'top'      => '1rem',
				'right'    => $side,
				'bottom'   => '1rem',
				'left'     => $side,
				'isLinked' => false,
			),
		);
		$globals    = array();
		foreach ( $own as $key => $value ) {
			if ( str_starts_with( (string) $key, 'background_' ) ) {
				$settings[ $key ] = $value;
			}
		}
		foreach ( (array) ( $own['__globals__'] ?? array() ) as $key => $value ) {
			if ( str_starts_with( (string) $key, 'background_' ) ) {
				$globals[ $key ] = $value;
			}
		}
		if ( array() !== $globals ) {
			$settings['__globals__'] = $globals;
		}
		return self::container( 'hello-' . $area, $settings, $children );
	}

	/**
	 * Logo, title and tagline above each other.
	 *
	 * @param array<int, array<string, mixed>> $items Elements.
	 * @return array<string, mixed>
	 */
	private static function branding( array $items ): array {
		if ( 1 === count( $items ) ) {
			return $items[0];
		}
		$settings = array(
			'content_width'        => 'full',
			'flex_direction'       => 'column',
			'flex_justify_content' => 'center',
			'flex_gap'             => array(
				'unit'   => 'rem',
				'size'   => 0.5,
				'column' => '0.5',
				'row'    => '0.5',
			),
			'padding'              => array(
				'unit'     => 'px',
				'top'      => '0',
				'right'    => '0',
				'bottom'   => '0',
				'left'     => '0',
				'isLinked' => true,
			),
		);
		return self::container( 'hello-branding', $settings, $items );
	}

	/**
	 * Site logo.
	 *
	 * @param array<string, mixed> $own Area settings.
	 * @return array<string, mixed>
	 */
	private static function logo( array $own ): array {
		$width = ElementorStyles::scalar( $own['logo_width'] ?? null );
		$props = array( 'kind' => 'simple' );
		if ( str_ends_with( $width, 'px' ) ) {
			$props['logo_width'] = (int) $width;
		}
		return self::widget( 'hello-logo', 'theme-site-logo', array(), $props );
	}

	/**
	 * Site title, a link to the home page, in Hello's size unless set.
	 *
	 * @param string               $area Area.
	 * @param array<string, mixed> $own  Area settings.
	 * @return array<string, mixed>
	 */
	private static function title( string $area, array $own ): array {
		$settings = array(
			'typography_typography'  => 'custom',
			'typography_font_size'   => array(
				'unit' => 'rem',
				'size' => self::TITLE_SIZE[ $area ] ?? 1.5,
			),
			'typography_font_weight' => '500',
			'typography_line_height' => array(
				'unit' => 'em',
				'size' => 1.2,
			),
		);
		$settings = array_merge( $settings, self::part( $own, 'title', 'title_color' ) );
		$props    = array(
			'kind'  => 'simple',
			'attrs' => array( 'level' => 0 ),
		);
		return self::widget( 'hello-title', 'theme-site-title', $settings, $props );
	}

	/**
	 * Site tagline.
	 *
	 * @param array<string, mixed> $own Area settings.
	 * @return array<string, mixed>
	 */
	private static function tagline( array $own ): array {
		$props = array( 'kind' => 'simple' );
		return self::widget( 'hello-tagline', 'theme-site-tagline', self::part( $own, 'tagline', 'text_color' ), $props );
	}

	/**
	 * Navigation of the area's menu.
	 *
	 * @param int                  $menu Menu ID.
	 * @param array<string, mixed> $own  Area settings.
	 * @return array<string, mixed>
	 */
	private static function menu( int $menu, array $own ): array {
		$layout   = (string) ( $own['menu_layout'] ?? 'horizontal' );
		$dropdown = (string) ( $own['menu_dropdown'] ?? 'tablet' );
		$overlay  = 'none' === $dropdown ? 'never' : 'mobile';
		$overlay  = 'dropdown' === $layout ? 'always' : $overlay;
		$props    = array(
			'kind'    => 'menu',
			'menu'    => (string) $menu,
			'overlay' => $overlay,
		);
		// The nav menu widget keeps only the fonts of its links (ElementorLook::own_settings()).
		return self::widget( 'hello-menu', 'nav-menu', self::part( $own, 'menu', 'text_color', 'menu_typography' ), $props );
	}

	/**
	 * Copyright line.
	 *
	 * @param string               $text Text.
	 * @param array<string, mixed> $own  Area settings.
	 * @return array<string, mixed>
	 */
	private static function copyright( string $text, array $own ): array {
		$settings = array_merge(
			array( 'editor' => '<p>' . wp_kses_post( $text ) . '</p>' ),
			self::part( $own, 'copyright', 'text_color' )
		);
		// Hello's copyright line has no margin of its own.
		return self::widget( 'hello-copyright', 'text-editor', $settings, array( 'trailing_margin' => '0' ) );
	}

	/**
	 * Color and typography of a part, under the keys of a widget.
	 *
	 * @param array<string, mixed> $own   Area settings.
	 * @param string               $part  Part, e.g. title or menu.
	 * @param string               $color Widget color key.
	 * @param string               $fonts Widget font group.
	 * @return array<string, mixed>
	 */
	private static function part( array $own, string $part, string $color, string $fonts = 'typography' ): array {
		$settings = array();
		$globals  = array();
		$renamed  = static fn( string $key ): string => match ( true ) {
			$part . '_color' === $key                            => $color,
			str_starts_with( $key, $part . '_typography_' ) => $fonts . '_' . substr( $key, strlen( $part . '_typography_' ) ),
			default                                              => '',
		};
		foreach ( $own as $key => $value ) {
			$name = $renamed( (string) $key );
			if ( '' !== $name ) {
				$settings[ $name ] = $value;
			}
		}
		foreach ( (array) ( $own['__globals__'] ?? array() ) as $key => $value ) {
			$name = $renamed( (string) $key );
			if ( '' !== $name ) {
				$globals[ $name ] = $value;
			}
		}
		if ( array() !== $globals ) {
			$settings['__globals__'] = $globals;
		}
		return $settings;
	}

	/**
	 * Container element.
	 *
	 * @param string                           $id       Element ID.
	 * @param array<string, mixed>             $settings Settings.
	 * @param array<int, array<string, mixed>> $children Elements.
	 * @return array<string, mixed>
	 */
	private static function container( string $id, array $settings, array $children ): array {
		return array(
			'id'       => $id,
			'elType'   => 'container',
			'settings' => $settings,
			'elements' => $children,
		);
	}

	/**
	 * Widget element. `theme_props` marks it as written by the plugin (no
	 * Elementor defaults); theme widgets carry their converted props there, so
	 * the free plugin converts them without Elementor Pro.
	 *
	 * @param string               $id       Element ID.
	 * @param string               $widget   Widget type.
	 * @param array<string, mixed> $settings Settings.
	 * @param array<string, mixed> $props    Props: those of a theme element (with `kind`), or a plain widget's own.
	 * @return array<string, mixed>
	 */
	private static function widget( string $id, string $widget, array $settings, array $props ): array {
		return array(
			'id'          => $id,
			'elType'      => 'widget',
			'widgetType'  => $widget,
			'settings'    => $settings,
			'elements'    => array(),
			'theme_props' => $props,
		);
	}

	/**
	 * No space between the elements of a row.
	 *
	 * @return array<string, string>
	 */
	private static function no_gap(): array {
		return array(
			'unit'   => 'px',
			'size'   => '0',
			'column' => '0',
			'row'    => '0',
		);
	}
}
