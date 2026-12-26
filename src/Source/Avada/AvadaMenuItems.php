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
	 * What an item shows instead of a link: cart, account, search, button, or '' for a link.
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
		return $is_button ? 'button' : $role;
	}
}
