<?php
/**
 * Restore refused: the post was edited after conversion (D11).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Write;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when restoring would lose edits made after the conversion; the caller
 * asks for a second confirmation and retries with force.
 */
final class RestoreConflict extends \RuntimeException {

	/**
	 * Creates the exception.
	 *
	 * @param int $post_id Post that was edited.
	 */
	public function __construct( public readonly int $post_id ) {
		parent::__construct( sprintf( 'Post %d was edited after conversion; restoring loses those edits.', $post_id ) );
	}
}
