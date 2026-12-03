<?php
/**
 * Result of builder detection for one post.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Detect;

defined( 'ABSPATH' ) || exit;

/**
 * Which builder wrote a post, and with which version.
 */
final class DetectResult {

	/**
	 * Creates the result.
	 *
	 * @param string $builder Adapter ID.
	 * @param string $version Builder version that wrote the content ('' if unknown).
	 */
	public function __construct(
		public readonly string $builder,
		public readonly string $version,
	) {}
}
