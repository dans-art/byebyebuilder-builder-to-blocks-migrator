<?php
/**
 * Menu items that are more than a link in Avada.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

defined( 'ABSPATH' ) || exit;

/**
 * Avada stores what a menu item shows (shop icons, search, a button) in post
 * meta of the item; core's menu converter does not know it.
 */
final class AvadaMenuItems {

	/**
	 * Post meta with Avada's settings of a menu item.
	 */
	private const META = '_menu_item_fusion_megamenu';

	/**
	 * Roles of items that stand beside a menu button.
	 */
	public const BESIDE = array( 'search', 'cart', 'account' );

	/**
	 * What an item shows instead of a link: cart, account, search, button,
	 * mega_menu (a panel whose links become its submenu), or '' for a link.
	 *
	 * @param int $item_id Menu item ID.
	 */
	public static function role( int $item_id ): string {
		$settings = get_post_meta( $item_id, self::META, true );
		$settings = is_array( $settings ) ? $settings : array();
		$special  = (string) ( $settings['special_link'] ?? '' );
		$style    = (string) ( $settings['style'] ?? '' );
		$role     = match ( $special ) {
			'fusion-woo-cart'       => 'cart',
			'fusion-woo-my-account' => 'account',
			'fusion-search'         => 'search',
			default                 => '',
		};
		$is_button = '' === $role && str_starts_with( $style, 'fusion-button' );
		if ( $is_button ) {
			return 'button';
		}
		if ( '' !== $role ) {
			return $role;
		}
		if ( self::is_menu_button( $item_id, $settings ) ) {
			return 'menu_button';
		}
		return array() !== AvadaMegaMenu::links( $item_id ) ? 'mega_menu' : '';
	}

	/**
	 * Whether a menu has an item that only opens the other links (an icon
	 * with a submenu, e.g. Avada's flyout menu): in core that is the button
	 * of a menu that always opens as an overlay.
	 *
	 * @param string $menu Menu slug or ID.
	 */
	public static function has_menu_button( string $menu ): bool {
		$items = '' !== $menu ? wp_get_nav_menu_items( $menu ) : false;
		foreach ( is_array( $items ) ? $items : array() as $item ) {
			$is_top_level = 0 === (int) $item->menu_item_parent;
			if ( $is_top_level && 'menu_button' === self::role( (int) $item->ID ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Icon items (search, cart, account) that stand beside the menu button:
	 * top-level items of a menu whose links open from a button. In core they
	 * stand next to the navigation, not inside its overlay.
	 *
	 * @param string $menu Menu slug or ID.
	 * @return array<int, string> Their roles, in menu order.
	 */
	public static function beside_button( string $menu ): array {
		if ( ! self::has_menu_button( $menu ) ) {
			return array();
		}
		$roles = array();
		foreach ( (array) wp_get_nav_menu_items( $menu ) as $item ) {
			$is_top_level = 0 === (int) $item->menu_item_parent;
			$role         = $is_top_level ? self::role( (int) $item->ID ) : '';
			if ( in_array( $role, self::BESIDE, true ) ) {
				$roles[] = $role;
			}
		}
		return $roles;
	}

	/**
	 * An item that shows only its icon and has a submenu.
	 *
	 * @param int                  $item_id  Menu item ID.
	 * @param array<string, mixed> $settings Avada's settings of the item.
	 */
	private static function is_menu_button( int $item_id, array $settings ): bool {
		$is_icon_only = 'icononly' === ( $settings['icononly'] ?? '' ) && '' !== (string) ( $settings['icon'] ?? '' );
		if ( ! $is_icon_only ) {
			return false;
		}
		$children = get_posts(
			array(
				'post_type'   => 'nav_menu_item',
				'post_status' => 'any',
				'numberposts' => 1,
				'fields'      => 'ids',
				'meta_key'    => '_menu_item_menu_item_parent', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Few menu items.
				'meta_value'  => (string) $item_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Few menu items.
			)
		);
		return array() !== $children;
	}
}
