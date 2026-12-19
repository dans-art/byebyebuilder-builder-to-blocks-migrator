<?php
/**
 * Classic menus → wp_navigation posts (§9 Theme templates, D50).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Theme;

use ByeByeBuilder\Data\Items;
use ByeByeBuilder\Log\Logger;
use ByeByeBuilder\Write\Writer;
use ByeByeBuilder\Types\BuilderTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Creates one `wp_navigation` post per classic menu with core's
 * `WP_Classic_To_Block_Menu_Converter`, the same way core builds its
 * navigation fallback. The classic menu stays. Nothing is written in dry runs;
 * a menu converted by an earlier run that was not restored is reused.
 */
final class Menus {

	/**
	 * Item object type.
	 */
	public const OBJECT_TYPE = 'navigation';

	/**
	 * Navigation post per menu term ID (this request).
	 *
	 * @var array<int, int>
	 */
	private array $created = array();

	/**
	 * Creates the service.
	 *
	 * @param int  $run_id Run that records created posts.
	 * @param bool $write  Whether posts may be created (false: dry run).
	 */
	public function __construct(
		private readonly int $run_id = 0,
		private readonly bool $write = false,
	) {}

	/**
	 * Classic menu term for a slug, name or ID.
	 *
	 * @param string|int $menu Menu reference.
	 */
	public static function find( string|int $menu ): ?\WP_Term {
		$is_empty = '' === $menu || 0 === $menu;
		if ( $is_empty ) {
			return null;
		}
		$term = wp_get_nav_menu_object( $menu );
		return $term instanceof \WP_Term ? $term : null;
	}

	/**
	 * First menu with items: what wp_nav_menu() shows for a menu that does not exist.
	 */
	public static function first(): ?\WP_Term {
		foreach ( wp_get_nav_menus() as $menu ) {
			$items = wp_get_nav_menu_items( $menu->term_id, array( 'update_post_term_cache' => false ) );
			if ( ! empty( $items ) ) {
				return $menu;
			}
		}
		return null;
	}

	/**
	 * Navigation post for a menu: existing, newly created, or 0 (dry run, failure).
	 *
	 * @param \WP_Term $menu Classic menu.
	 */
	public function navigation( \WP_Term $menu ): int {
		$menu_id = (int) $menu->term_id;
		if ( isset( $this->created[ $menu_id ] ) ) {
			return $this->created[ $menu_id ];
		}
		$existing = self::existing( $menu_id );
		if ( $existing > 0 ) {
			$this->created[ $menu_id ] = $existing;
			return $existing;
		}
		$can_create = $this->write && $this->run_id > 0;
		if ( ! $can_create ) {
			return 0;
		}
		$this->created[ $menu_id ] = $this->create( $menu );
		return $this->created[ $menu_id ];
	}

	/**
	 * Navigation post an earlier run made for the menu, if still in place.
	 *
	 * @param int $menu_id Menu term ID.
	 */
	private static function existing( int $menu_id ): int {
		$item = Items::latest( self::OBJECT_TYPE, $menu_id, Items::ACTIVE );
		if ( null === $item ) {
			return 0;
		}
		$post_id  = (int) $item['target_id'];
		$post     = get_post( $post_id );
		$is_alive = $post instanceof \WP_Post && 'wp_navigation' === $post->post_type && 'trash' !== $post->post_status;
		return $is_alive ? $post_id : 0;
	}

	/**
	 * Creates the navigation post and records it.
	 *
	 * @param \WP_Term $menu Classic menu.
	 */
	private function create( \WP_Term $menu ): int {
		$has_converter = class_exists( 'WP_Classic_To_Block_Menu_Converter' );
		$content       = $has_converter ? MenuItems::convert( $menu ) : '';
		$content       = BuilderTypes::update_links( $content );
		$is_usable     = '' !== $content;
		if ( ! $is_usable ) {
			return 0;
		}
		$post_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'wp_navigation',
					'post_status'  => 'publish',
					'post_title'   => $menu->name,
					'post_content' => $content,
				)
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			Logger::warning(
				'navigation.create',
				array(
					'run_id'      => $this->run_id,
					'object_type' => self::OBJECT_TYPE,
					'object_id'   => (int) $menu->term_id,
					'details'     => array( 'error' => $post_id->get_error_message() ),
				)
			);
			return 0;
		}
		$item_id = Items::add(
			$this->run_id,
			self::OBJECT_TYPE,
			(int) $menu->term_id,
			'converted',
			array( 'menu' => $menu->name ),
			array(
				'target_id'    => $post_id,
				'written_hash' => Writer::hash( (string) get_post_field( 'post_content', $post_id, 'raw' ) ),
			)
		);
		Logger::change(
			'navigation.create',
			array(
				'run_id'      => $this->run_id,
				'item_id'     => $item_id,
				'object_type' => self::OBJECT_TYPE,
				'object_id'   => $post_id,
				'details'     => array( 'menu' => $menu->name ),
			)
		);
		return $post_id;
	}
}
