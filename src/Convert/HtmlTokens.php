<?php
/**
 * Token stream with source offsets, on top of the core HTML API.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Convert;

defined( 'ABSPATH' ) || exit;

/**
 * WP_HTML_Tag_Processor that also reports where each token sits in the source,
 * so unknown elements can be kept byte for byte.
 */
final class HtmlTokens extends \WP_HTML_Tag_Processor {

	/**
	 * Start offset and length of the current token, or null.
	 *
	 * @return array{0: int, 1: int}|null
	 */
	public function span(): ?array {
		if ( ! $this->set_bookmark( 'byebyebuilder' ) ) {
			return null;
		}
		$bookmark = $this->bookmarks['byebyebuilder'];
		$this->release_bookmark( 'byebyebuilder' );
		return array( (int) $bookmark->start, (int) $bookmark->length );
	}
}
