<?php
/**
 * Optional part of a source adapter: theme parts that are not saved as posts.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source;

use ByeByeBuilder\IR\Document;
use ByeByeBuilder\Theme\ThemePart;

defined( 'ABSPATH' ) || exit;

/**
 * For builders whose theme draws a header or footer from settings instead of
 * a template post (e.g. the Hello Elementor theme's header and footer). Such
 * parts have an ID below zero.
 */
interface VirtualParts {

	/**
	 * Content of a part that has no post of its own.
	 *
	 * @param ThemePart $part Part with an ID below zero.
	 * @return Document|null Null when the adapter does not know the part.
	 */
	public function part_document( ThemePart $part ): ?Document;
}
