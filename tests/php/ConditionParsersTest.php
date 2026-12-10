<?php
/**
 * Avada display conditions → template slugs (D50). Elementor Pro conditions
 * are tested in ByeByeBuilder Pro (D64).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Source\Avada\AvadaThemeParts;
use ByeByeBuilder\Theme\Condition;
use PHPUnit\Framework\TestCase;

/**
 * Runs against the test site's posts, terms and users.
 */
final class ConditionParsersTest extends TestCase {

	/**
	 * A published page.
	 *
	 * @var \WP_Post
	 */
	private \WP_Post $page;

	/**
	 * A category.
	 *
	 * @var \WP_Term
	 */
	private \WP_Term $category;

	/**
	 * A user.
	 *
	 * @var \WP_User
	 */
	private \WP_User $user;

	/**
	 * Picks existing objects of the test site.
	 */
	protected function setUp(): void {
		$pages    = get_posts(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'numberposts' => 1,
			)
		);
		$category = get_term( (int) get_option( 'default_category' ), 'category' );
		$users    = get_users( array( 'number' => 1 ) );
		$missing  = array() === $pages || ! $category instanceof \WP_Term || array() === $users;
		if ( $missing ) {
			$this->markTestSkipped( 'The test site needs a page, a category and a user.' );
		}
		$this->page     = $pages[0];
		$this->category = $category;
		$this->user     = $users[0];
	}

	/**
	 * Avada layout conditions.
	 */
	public function test_avada_conditions(): void {
		$page = $this->page;
		$cat  = $this->category;
		$user = $this->user;
		$map  = array(
			array( 'singular', 'front_page', 'front_page', 'front-page' ),
			array( 'singular', 'not_found', '404', '404' ),
			array( 'singular', 'singular_page', 'singular:page', 'page' ),
			array( 'singular', 'singular_post', 'singular:post', 'single-post' ),
			array( 'singular', 'specific_page|' . $page->ID, 'singular:page:' . $page->ID, 'page-' . $page->post_name ),
			array( 'singular', 'specific_page|0', Condition::UNSUPPORTED, null ),
			array( 'archives', 'all_archives', 'archive', 'archive' ),
			array( 'archives', 'author_archive', 'author', 'author' ),
			array( 'archives', 'author_archive|' . $user->ID, 'author:' . $user->ID, 'author-' . $user->user_nicename ),
			array( 'archives', 'date_archive', 'date', 'date' ),
			array( 'archives', 'search_results', 'search', 'search' ),
			array( 'archives', 'category', 'tax:category', 'category' ),
			array( 'archives', 'category|' . $cat->term_id, 'tax:category:' . $cat->term_id, 'category-' . $cat->slug ),
			array( 'archives', 'archive_of_no_such_type', Condition::UNSUPPORTED, null ),
		);
		foreach ( $map as [ $type, $value, $scope, $slug ] ) {
			$condition = AvadaThemeParts::condition(
				$value,
				array(
					'type'  => $type,
					'mode'  => 'include',
					$type   => $value,
					'label' => 'Test',
				)
			);
			$this->assertSame( $scope, $condition->scope, $value );
			$this->assertSame( $slug, $condition->slug, $value );
		}
		$exclude = AvadaThemeParts::condition(
			'search_results',
			array(
				'type'     => 'archives',
				'mode'     => 'exclude',
				'archives' => 'search_results',
			)
		);
		$this->assertFalse( $exclude->is_include );
		$this->assertSame( 'search', $exclude->slug );
	}

	/**
	 * The slug filter can rename or drop a slug.
	 */
	public function test_slug_filter(): void {
		$rename = static fn( $slug, string $scope ): ?string => 'search' === $scope ? 'search-results-custom' : $slug;
		add_filter( 'byebyebuilder_template_slug_for_condition', $rename, 10, 2 );
		try {
			$this->assertSame( 'search-results-custom', self::avada( 'search_results' )->slug );
			$this->assertSame( 'date', self::avada( 'date_archive' )->slug );
		} finally {
			remove_filter( 'byebyebuilder_template_slug_for_condition', $rename, 10 );
		}
	}

	/**
	 * One included Avada archive condition.
	 *
	 * @param string $value Condition value.
	 */
	private static function avada( string $value ): Condition {
		return AvadaThemeParts::condition(
			$value,
			array(
				'type'     => 'archives',
				'mode'     => 'include',
				'archives' => $value,
			)
		);
	}
}
