<?php
/**
 * Menu items that become other blocks than links.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Theme;

use ByeByeBuilder\Source\Avada\AvadaMegaMenu;
use ByeByeBuilder\Source\Avada\AvadaMenuItems;

defined( 'ABSPATH' ) || exit;

/**
 * Core's converter turns every menu item into a link. Items the builder shows
 * as cart, account, search or button get the block made for it, when the site
 * has that block.
 */
final class MenuItems {

	/**
	 * Class that marks an item while core converts the menu.
	 */
	private const MARK = 'bbb-menu-item-';

	/**
	 * Converts a classic menu to navigation blocks.
	 *
	 * @param \WP_Term $menu Classic menu.
	 */
	public static function convert( \WP_Term $menu ): string {
		add_filter( 'wp_setup_nav_menu_item', array( self::class, 'mark' ) );
		$content = \WP_Classic_To_Block_Menu_Converter::convert( $menu );
		remove_filter( 'wp_setup_nav_menu_item', array( self::class, 'mark' ) );
		$content   = is_string( $content ) ? $content : '';
		$has_marks = str_contains( $content, self::MARK );
		// Icon items beside a menu button stand next to the navigation (ThemeBuilders), not in it.
		$leaves_out = array() !== AvadaMenuItems::beside_button( (string) $menu->term_id ) ? AvadaMenuItems::BESIDE : array();
		return $has_marks ? serialize_blocks( self::replace( parse_blocks( $content ), $leaves_out ) ) : $content;
	}

	/**
	 * Marks an item that is more than a link.
	 *
	 * @param object $item Menu item.
	 */
	public static function mark( object $item ): object {
		$id   = (int) ( $item->ID ?? 0 );
		$role = $id > 0 ? AvadaMenuItems::role( $id ) : '';
		// A mega menu item carries its ID: its panel's links are read again when it is replaced.
		$mark = 'mega_menu' === $role ? self::MARK . $role . '_' . $id : self::MARK . $role;
		if ( '' !== $role ) {
			$item->classes = array_merge( (array) ( $item->classes ?? array() ), array( $mark ) );
		}
		return $item;
	}

	/**
	 * Replaces marked links by their blocks.
	 *
	 * @param array<int, array<string, mixed>> $blocks     Parsed blocks.
	 * @param array<int, string>               $leaves_out Roles of top-level items left out.
	 * @return array<int, array<string, mixed>>
	 */
	private static function replace( array $blocks, array $leaves_out = array() ): array {
		$replaced = array();
		foreach ( $blocks as $block ) {
			$class     = (string) ( $block['attrs']['className'] ?? '' );
			$is_marked = 1 === preg_match( '/\s*' . self::MARK . '([a-z_]+?)(?:_(\d+))?(?=\s|$)/', $class, $found );
			if ( ! $is_marked ) {
				$replaced[] = self::with_inner( $block, self::replace( (array) $block['innerBlocks'] ) );
				continue;
			}
			$block['attrs']['className'] = trim( str_replace( $found[0], '', $class ) );
			// Left out only where ThemeBuilders::beside_menu() can put its block beside the menu.
			$is_beside = in_array( $found[1], $leaves_out, true ) && self::has_beside_block( $found[1] );
			if ( $is_beside ) {
				continue;
			}
			if ( 'mega_menu' === $found[1] ) {
				$replaced[] = self::mega_menu( $block, (int) ( $found[2] ?? 0 ) );
				continue;
			}
			// A menu button: its links stand in the menu, which opens as an overlay.
			if ( 'menu_button' === $found[1] ) {
				array_push( $replaced, ...self::replace( (array) $block['innerBlocks'] ) );
				continue;
			}
			$other      = self::other_block( $found[1], (array) $block['attrs'] );
			$replaced[] = null !== $other ? $other : $block;
		}
		return $replaced;
	}

	/**
	 * A block with new inner blocks; where their number changed, the
	 * placeholders of its content are made again so every one is written.
	 *
	 * @param array<string, mixed>             $block Parsed block.
	 * @param array<int, array<string, mixed>> $inner Inner blocks.
	 * @return array<string, mixed>
	 */
	private static function with_inner( array $block, array $inner ): array {
		$is_same              = count( $inner ) === count( (array) $block['innerBlocks'] );
		$block['innerBlocks'] = $inner;
		if ( ! $is_same ) {
			$block['innerContent'] = array_fill( 0, count( $inner ), null );
		}
		return $block;
	}

	/**
	 * Whether the site has the block that stands beside a menu for a role.
	 *
	 * @param string $role search, cart or account.
	 */
	private static function has_beside_block( string $role ): bool {
		$names = array(
			'search'  => 'core/search',
			'cart'    => 'woocommerce/mini-cart',
			'account' => 'woocommerce/customer-account',
		);
		$name  = $names[ $role ] ?? '';
		return '' !== $name && \WP_Block_Type_Registry::get_instance()->is_registered( $name );
	}

	/**
	 * An item that opens a mega menu: a submenu of the panel's links, after
	 * the item's own children.
	 *
	 * @param array<string, mixed> $block   Parsed link or submenu.
	 * @param int                  $item_id Menu item ID.
	 * @return array<string, mixed>
	 */
	private static function mega_menu( array $block, int $item_id ): array {
		$inner = self::replace( (array) $block['innerBlocks'] );
		foreach ( AvadaMegaMenu::links( $item_id ) as $link ) {
			$inner[] = array(
				'blockName'    => 'core/navigation-link',
				'attrs'        => array(
					'label' => esc_html( $link['label'] ),
					'url'   => esc_url_raw( $link['url'] ),
					'kind'  => 'custom',
				),
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			);
		}
		$attrs = (array) $block['attrs'];
		if ( '' === ( $attrs['className'] ?? null ) ) {
			unset( $attrs['className'] );
		}
		return array(
			'blockName'    => 'core/navigation-submenu',
			'attrs'        => $attrs,
			'innerBlocks'  => $inner,
			'innerHTML'    => '',
			'innerContent' => array_fill( 0, count( $inner ), null ),
		);
	}

	/**
	 * The block for an item, or null when the site has none.
	 *
	 * @param string               $role  cart, account, search or button (menu_button is unwrapped before).
	 * @param array<string, mixed> $attrs Attributes of the link.
	 * @return array<string, mixed>|null
	 */
	private static function other_block( string $role, array $attrs ): ?array {
		$names = array(
			'cart'    => 'woocommerce/mini-cart',
			'account' => 'woocommerce/customer-account',
			'search'  => 'core/search',
			'button'  => 'core/buttons',
		);
		$name  = $names[ $role ] ?? '';
		if ( ! self::can_hold( $name ) ) {
			return null;
		}
		$markup = match ( $role ) {
			'cart'    => '<!-- wp:woocommerce/mini-cart /-->',
			'account' => '<!-- wp:woocommerce/customer-account {"displayStyle":"icon_only"} /-->',
			'search'  => '<!-- wp:search {"label":' . wp_json_encode( __( 'Search', 'byebyebuilder-builder-to-blocks-migrator' ) ) . ',"showLabel":false,"buttonPosition":"button-only","buttonUseIcon":true} /-->',
			default   => sprintf(
				'<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="%1$s">%2$s</a></div><!-- /wp:button --></div><!-- /wp:buttons -->',
				esc_url( (string) ( $attrs['url'] ?? '' ) ),
				wp_kses_post( (string) ( $attrs['label'] ?? '' ) )
			),
		};
		return parse_blocks( $markup )[0];
	}

	/**
	 * Whether the site has the block and may put it in a navigation.
	 *
	 * @param string $name Block name.
	 */
	private static function can_hold( string $name ): bool {
		$registry   = \WP_Block_Type_Registry::get_instance();
		$navigation = $registry->get_registered( 'core/navigation' );
		$is_known   = '' !== $name && $registry->is_registered( $name );
		$is_core    = str_starts_with( $name, 'core/' );
		$allowed    = (array) ( $navigation->allowed_blocks ?? array() );
		return $is_known && ( ! $is_core || in_array( $name, $allowed, true ) );
	}
}
