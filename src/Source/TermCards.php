<?php
/**
 * Adapters whose lists can show terms (categories, tags, brands) as cards.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source;

use ByeByeBuilder\IR\Document;

defined( 'ABSPATH' ) || exit;

/**
 * Reads a card with the data of one term put in.
 */
interface TermCards {

	/**
	 * A card document for one term.
	 *
	 * @param \WP_Post $card Card template.
	 * @param \WP_Term $term Term it shows.
	 */
	public function parse_for_term( \WP_Post $card, \WP_Term $term ): Document;
}
