<?php
/**
 * Optional part of a source adapter: the builder theme's own templates.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source;

defined( 'ABSPATH' ) || exit;

/**
 * For builders whose theme shows posts without a builder template in a design
 * of its own (title bar, post details, author box, …).
 */
interface PlainTemplates {

	/**
	 * Content between header and footer, written with the builder's elements, as a section that is not saved.
	 *
	 * @param string $slug Template slug: single or page.
	 * @return \WP_Post|null Null when the builder's theme has no such template.
	 */
	public function plain_template( string $slug ): ?\WP_Post;
}
