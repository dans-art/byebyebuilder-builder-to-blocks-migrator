<?php
/**
 * Run option `site_parts`: header, footer and global elements optional.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Convert\ConvertRun;
use PHPUnit\Framework\TestCase;

/**
 * Normalizing and skipping the site parts.
 */
final class SitePartsTest extends TestCase {

	public function test_default_is_on(): void {
		$options = ConvertRun::normalize( array( 'mode' => 'copy' ) );
		$this->assertTrue( $options['site_parts'] );
	}

	public function test_the_old_themes_css_is_carried_unless_switched_off(): void {
		$this->assertTrue( ConvertRun::normalize( array( 'mode' => 'copy' ) )['theme_css'] );
		$options = ConvertRun::normalize(
			array(
				'mode'      => 'copy',
				'theme_css' => false,
			)
		);
		$this->assertFalse( $options['theme_css'] );
	}

	public function test_css_needs_the_edit_css_capability(): void {
		wp_set_current_user( 0 );
		$this->assertFalse( ConvertRun::can_edit_css() );
	}

	public function test_a_request_cannot_claim_to_come_from_wp_cli(): void {
		$options = ConvertRun::normalize(
			array(
				'mode'     => 'copy',
				'from_cli' => true,
			)
		);
		$this->assertFalse( $options['from_cli'] );
	}

	public function test_files_are_read_without_a_filesystem_set_up(): void {
		global $wp_filesystem;
		$saved         = $wp_filesystem;
		$wp_filesystem = null;
		try {
			$this->assertStringContainsString( 'Plugin Name:', \ByeByeBuilder\Data\LocalFiles::read( dirname( __DIR__, 2 ) . '/byebyebuilder.php' ) );
			$this->assertSame( '', \ByeByeBuilder\Data\LocalFiles::read( '/nonexistent/file.txt' ) );
		} finally {
			$wp_filesystem = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the test's change.
		}
	}

	public function test_can_be_switched_off(): void {
		$options = ConvertRun::normalize(
			array(
				'mode'       => 'copy',
				'site_parts' => false,
			)
		);
		$this->assertFalse( $options['site_parts'] );
	}

	public function test_complete_removal_always_converts_them(): void {
		$options = ConvertRun::normalize(
			array(
				'mode'        => 'overwrite',
				'wizard_mode' => 'removal',
				'site_parts'  => false,
			)
		);
		$this->assertTrue( $options['site_parts'] );
	}

	public function test_switched_off_creates_nothing(): void {
		$options = ConvertRun::normalize(
			array(
				'mode'       => 'copy',
				'site_parts' => false,
			)
		);
		$run     = new ConvertRun( 0, $options );
		$this->assertFalse( $run->converts_site_parts() );
		$this->assertSame(
			array(
				'created' => 0,
				'failed'  => 0,
			),
			$run->patterns()
		);
		$this->assertSame( 0, $run->theme()['created'] );
	}
}
