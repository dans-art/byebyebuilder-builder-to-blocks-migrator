<?php
/**
 * Builder themes are matched exactly: folder and name of the theme or its parent.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Scan\Environment;
use PHPUnit\Framework\TestCase;

final class BuilderThemeTest extends TestCase {

	/**
	 * Theme from the fixtures.
	 *
	 * @param string $stylesheet Folder.
	 * @param string $root       Fixture root.
	 */
	private function theme( string $stylesheet, string $root = 'themes' ): \WP_Theme {
		// A cached theme looks for its parent in the site's theme folders, not in the fixtures.
		wp_cache_flush_group( 'themes' );
		return new \WP_Theme( $stylesheet, dirname( __DIR__ ) . '/fixtures/' . $root );
	}

	public function test_the_builder_themes_and_their_children_match(): void {
		$this->assertTrue( Environment::is_theme_of( $this->theme( 'avada' ), Environment::LINKED_THEMES ) );
		$this->assertTrue( Environment::is_theme_of( $this->theme( 'avada-child' ), Environment::LINKED_THEMES ) );
		$this->assertTrue( Environment::is_theme_of( $this->theme( 'hello-elementor' ), Environment::LINKED_THEMES ) );
		$this->assertTrue( Environment::is_theme_of( $this->theme( 'hello-child' ), Environment::LINKED_THEMES ) );
	}

	public function test_only_avada_is_never_a_target(): void {
		$this->assertTrue( Environment::is_theme_of( $this->theme( 'avada-child' ), Environment::BUILDER_THEMES ) );
		$this->assertFalse( Environment::is_theme_of( $this->theme( 'hello-child' ), Environment::BUILDER_THEMES ) );
	}

	public function test_a_similar_name_or_folder_alone_does_not_match(): void {
		$this->assertFalse( Environment::is_theme_of( $this->theme( 'twentyish' ), Environment::LINKED_THEMES ), 'name mentions Avada' );
		$this->assertFalse( Environment::is_theme_of( $this->theme( 'avada', 'themes-renamed' ), Environment::LINKED_THEMES ), 'folder avada, other theme' );
	}

	public function test_every_theme_is_allowed_on_a_single_site(): void {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Single site only.' );
		}
		$this->assertTrue( Environment::is_theme_allowed( $this->theme( 'twentyish' ) ) );
	}
}
