<?php
/**
 * Cleanup run gates (§10, D15). Only the refusals are tested here: they
 * return before a run is created, so nothing on the test site changes.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Cleanup\CleanupRun;
use PHPUnit\Framework\TestCase;

final class CleanupRunTest extends TestCase {

	public function test_confirm_host_is_the_home_url_host(): void {
		$this->assertSame( (string) wp_parse_url( home_url(), PHP_URL_HOST ), CleanupRun::confirm_host() );
		$this->assertNotSame( '', CleanupRun::confirm_host() );
	}

	public function test_refuses_without_backup_confirmation(): void {
		$result = CleanupRun::start( array(), false, CleanupRun::confirm_host(), false );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'byebyebuilder_backup', $result->get_error_code() );
	}

	public function test_refuses_a_wrong_host(): void {
		$result = CleanupRun::start( array(), false, 'wrong.example', true );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'byebyebuilder_confirm', $result->get_error_code() );
	}
}
