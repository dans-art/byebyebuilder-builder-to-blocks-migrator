<?php
/**
 * Per-device visibility of an IR node.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\IR;

defined( 'ABSPATH' ) || exit;

/**
 * Visible on desktop / tablet / mobile.
 */
final class Visibility {

	/**
	 * Creates a visibility value.
	 *
	 * @param bool $desktop Visible on desktop.
	 * @param bool $tablet  Visible on tablet.
	 * @param bool $mobile  Visible on mobile.
	 */
	public function __construct(
		public readonly bool $desktop = true,
		public readonly bool $tablet = true,
		public readonly bool $mobile = true,
	) {}

	/**
	 * Visible everywhere.
	 */
	public function is_default(): bool {
		return $this->desktop && $this->tablet && $this->mobile;
	}

	/**
	 * Hidden on every device.
	 */
	public function is_hidden_everywhere(): bool {
		return ! $this->desktop && ! $this->tablet && ! $this->mobile;
	}

	/**
	 * Devices the node is hidden on.
	 *
	 * @return array<int, string>
	 */
	public function hidden_on(): array {
		$hidden = array();
		foreach ( array( 'desktop', 'tablet', 'mobile' ) as $device ) {
			if ( ! $this->{$device} ) {
				$hidden[] = $device;
			}
		}
		return $hidden;
	}

	/**
	 * Array form for reports.
	 *
	 * @return array<string, bool>
	 */
	public function to_array(): array {
		return array(
			'desktop' => $this->desktop,
			'tablet'  => $this->tablet,
			'mobile'  => $this->mobile,
		);
	}
}
