<?php
/**
 * Cleanup inventory rules (§10): only builder data may ever match.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Cleanup\Inventory;
use ByeByeBuilder\Cleanup\InventoryScanner;
use ByeByeBuilder\Source\Avada\AvadaAdapter;
use ByeByeBuilder\Source\Elementor\ElementorAdapter;
use PHPUnit\Framework\TestCase;

final class InventoryTest extends TestCase {

	public function test_elementor_owns_builder_data(): void {
		$inventory = ( new ElementorAdapter() )->inventory();
		$this->assertTrue( $inventory->owns( Inventory::POST_META, '_elementor_data' ) );
		$this->assertTrue( $inventory->owns( Inventory::POST_META, '__elementor_forms_snapshot' ) );
		$this->assertTrue( $inventory->owns( Inventory::OPTIONS, 'elementor_active_kit' ) );
		$this->assertTrue( $inventory->owns( Inventory::OPTIONS, 'e_editor_counter' ) );
		$this->assertTrue( $inventory->owns( Inventory::OPTIONS, '_transient_timeout_elementor_rollback_versions_4.4.2' ) );
		$this->assertTrue( $inventory->owns( Inventory::TABLES, 'e_submissions' ) );
		$this->assertTrue( $inventory->owns( Inventory::CRON, 'elementor/tracker/send_event' ) );
		$this->assertContains( 'e_submissions', $inventory->forms );
	}

	public function test_elementor_never_owns_other_data(): void {
		$inventory = ( new ElementorAdapter() )->inventory();
		// Landing pages are converted to pages first, never deleted (§10).
		$this->assertFalse( $inventory->owns( Inventory::POST_TYPES, 'e-landing-page' ) );
		// Add-ons and look-alike names stay.
		$this->assertFalse( $inventory->owns( Inventory::POST_TYPES, 'wpr_submissions' ) );
		$this->assertFalse( $inventory->owns( Inventory::OPTIONS, 'e_other_plugin_setting' ) );
		$this->assertFalse( $inventory->owns( Inventory::TABLES, 'e_unknown' ) );
		$this->assertFalse( $inventory->owns( Inventory::POST_META, '_thumbnail_id' ) );
		$this->assertFalse( $inventory->owns( Inventory::FILES, 'wpr-addons' ) );
		// … but discovery still shows look-alikes for review.
		$this->assertTrue( $inventory->is_candidate( Inventory::TABLES, 'e_unknown' ) );
		$this->assertTrue( $inventory->is_candidate( Inventory::POST_TYPES, 'e-landing-page' ) );
	}

	public function test_avada_owns_builder_data_and_optional_content(): void {
		$inventory = ( new AvadaAdapter() )->inventory();
		$this->assertTrue( $inventory->owns( Inventory::POST_META, '_fusion' ) );
		$this->assertTrue( $inventory->owns( Inventory::POST_META, 'pyre_page_title' ) );
		$this->assertTrue( $inventory->owns( Inventory::POST_META, 'sbg_selected_sidebar_2' ) );
		$this->assertTrue( $inventory->owns( Inventory::OPTIONS, 'fusion_options' ) );
		$this->assertTrue( $inventory->owns( Inventory::OPTIONS, '_transient_avada_dashboard_data' ) );
		$this->assertTrue( $inventory->owns( Inventory::TABLES, 'awb_critical_css' ) );
		$this->assertTrue( $inventory->owns( Inventory::TAXONOMIES, 'fusion_tb_category' ) );
		$this->assertTrue( $inventory->is_optional( Inventory::POST_TYPES, 'avada_portfolio' ) );
		$this->assertFalse( $inventory->is_optional( Inventory::POST_TYPES, 'fusion_element' ) );
		$this->assertFalse( $inventory->owns( Inventory::POST_TYPES, 'tribe_events' ) );
		$this->assertFalse( $inventory->owns( Inventory::FILES, 'burst' ) );
	}

	public function test_option_base_strips_transient_prefixes(): void {
		$this->assertSame( 'x', Inventory::option_base( '_site_transient_timeout_x' ) );
		$this->assertSame( 'x', Inventory::option_base( '_transient_x' ) );
		$this->assertSame( 'elementor_version', Inventory::option_base( 'elementor_version' ) );
	}

	public function test_scan_lists_only_owned_rows(): void {
		$inventory = ( new ElementorAdapter() )->inventory();
		$rows      = ( new InventoryScanner() )->rows( $inventory );
		if ( array() === $rows ) {
			$this->markTestSkipped( 'The test site is already cleaned up; restore the snapshot.' );
		}
		foreach ( $rows as $row ) {
			$this->assertTrue( $row['known'], $row['category'] . ': ' . $row['name'] );
			$this->assertTrue( $inventory->owns( $row['category'], $row['name'] ), $row['name'] );
		}
		$own_tables = array_filter( $rows, static fn( array $row ): bool => Inventory::TABLES === $row['category'] && str_starts_with( $row['name'], 'byebyebuilder' ) );
		$this->assertSame( array(), $own_tables );
	}
}
