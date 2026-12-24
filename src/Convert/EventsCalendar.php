<?php
/**
 * Events of The Events Calendar keep their details (D102).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Convert;

use ByeByeBuilder\Blocks\Block;

defined( 'ABSPATH' ) || exit;

/**
 * The Events Calendar prints the date, cost, venue and the other details of an
 * event around its classic content. Content with blocks gets its block layout
 * instead (a block theme always has it), which shows only the content: the
 * details have to be blocks in it. The converted content goes into the plugin's
 * own template for events moved from the classic editor.
 */
final class EventsCalendar {

	public const POST_TYPE = 'tribe_events';

	/**
	 * The plugin's template for classic events (Tribe__Events__Editor::get_classic_template()).
	 * The paragraph is the place of the content.
	 */
	private const CLASSIC_TEMPLATE = array(
		array( 'tribe/event-datetime' ),
		array( 'tribe/featured-image' ),
		array( 'core/paragraph' ),
		array( 'tribe/event-links' ),
		array( 'tribe/classic-event-details' ),
		array( 'tribe/event-venue' ),
	);

	/**
	 * The converted blocks of an event inside the event blocks; other posts unchanged.
	 *
	 * @param Block[]  $blocks Converted blocks.
	 * @param \WP_Post $post   Post.
	 * @return Block[]
	 */
	public static function wrap( array $blocks, \WP_Post $post ): array {
		$is_event      = self::POST_TYPE === $post->post_type;
		$plugin_exists = class_exists( 'Tribe__Events__Main' );
		$has_details   = $is_event && self::has_event_blocks( $blocks );
		if ( ! $is_event || ! $plugin_exists || $has_details ) {
			return $blocks;
		}
		/** This filter is documented in the-events-calendar/src/Tribe/Editor.php. */
		$template = (array) apply_filters( 'tribe_events_editor_default_classic_template', self::CLASSIC_TEMPLATE ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The Events Calendar's own filter.
		$out      = array();
		$placed   = false;
		foreach ( $template as $entry ) {
			$name        = is_array( $entry ) ? (string) ( $entry[0] ?? '' ) : '';
			$is_content  = 'core/paragraph' === $name && ! $placed;
			$is_tribe    = str_starts_with( $name, 'tribe/' );
			$placed      = $placed || $is_content;
			$event_block = $is_tribe ? array( new Block( $name ) ) : array();
			$out         = array_merge( $out, $is_content ? $blocks : $event_block );
		}
		return $placed ? $out : array_merge( $out, $blocks );
	}

	/**
	 * Whether the content already has event blocks of the plugin.
	 *
	 * @param Block[] $blocks Blocks.
	 */
	private static function has_event_blocks( array $blocks ): bool {
		foreach ( $blocks as $block ) {
			$is_tribe = str_starts_with( $block->name, 'tribe/' );
			if ( $is_tribe || self::has_event_blocks( $block->inner_blocks ) ) {
				return true;
			}
		}
		return false;
	}
}
