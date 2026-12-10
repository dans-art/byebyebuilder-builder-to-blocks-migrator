<?php
/**
 * ByeByeBuilder Pro presence and upsell link (D64).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * The free plugin contains no Pro code. It only asks whether an extension
 * says it is ByeByeBuilder Pro, so it can flag items that Pro would convert.
 */
final class Pro {

	/**
	 * Note added to elements that only ByeByeBuilder Pro converts.
	 */
	public const NOTE = 'Needs ByeByeBuilder Pro';

	/**
	 * Whether ByeByeBuilder Pro is active.
	 */
	public static function is_active(): bool {
		/**
		 * Filters whether ByeByeBuilder Pro is active. Pro returns true.
		 *
		 * @param bool $active Active.
		 */
		return (bool) apply_filters( 'byebyebuilder_pro_active', false );
	}

	/**
	 * Link to ByeByeBuilder Pro, '' when none is set.
	 */
	public static function url(): string {
		/**
		 * Filters the link of the Pro teaser and the limitation notices (D59, D64). Empty: no link.
		 *
		 * @param string $url URL.
		 */
		return (string) apply_filters( 'byebyebuilder_pro_url', '' );
	}
}
