<?php
/**
 * Minimal php-cli-tools stub for static analysis (not in wp-cli-stubs).
 *
 * @package ByeByeBuilder
 */

namespace cli\progress;

/**
 * Progress bar returned by WP_CLI\Utils\make_progress_bar().
 */
class Bar {
	/**
	 * Advances the bar.
	 *
	 * @param int $increment Steps.
	 */
	public function tick( $increment = 1 ) {}

	/**
	 * Completes the bar.
	 */
	public function finish() {}
}
