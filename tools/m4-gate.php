<?php
/**
 * M4 gate check (read-only): "Corpus sites clean (zero inventory rows) and
 * still render with the plugin deleted". Run it after Complete removal, with
 * ByeByeBuilder deactivated (deleting only removes the files and the run
 * tables, so the front end renders the same):
 *
 *   wp eval-file tools/m4-gate.php [<max pages>] --user=<admin>
 *
 * It changes nothing. Exit code 1 when a check fails. Dev tooling only,
 * never shipped.
 *
 * @package ByeByeBuilder
 */

use ByeByeBuilder\Cleanup\InventoryScanner;
use ByeByeBuilder\Detect\Detector;
use ByeByeBuilder\Scan\Environment;

defined( 'ABSPATH' ) || exit;

// The plugin is meant to be inactive here; load its classes from this copy.
if ( ! class_exists( Detector::class ) ) {
	require_once dirname( __DIR__ ) . '/src/Autoloader.php';
	ByeByeBuilder\Autoloader::register( dirname( __DIR__ ) . '/src' );
}

/**
 * Builder shortcodes that would show as plain text.
 */
const BBB_GATE_SHORTCODES = '/\[\/?(?:fusion_|awb_|elementor)[a-z0-9_-]*/i';

/**
 * Files that are gone once the builder plugins, theme and upload folders are deleted.
 */
const BBB_GATE_BUILDER_FILES = '#wp-content/(?:plugins/(?:elementor|elementor-pro|fusion-builder|fusion-core)/|themes/avada/|uploads/(?:elementor|fusion-[a-z-]+|avada-[a-z-]+)/)[^"\'\s)]*#i';

/**
 * Signs of a PHP error in the page.
 */
const BBB_GATE_ERRORS = '/(?:<b>(?:Fatal error|Warning|Parse error)<\/b>:|There has been a critical error on this website|class="wp-die-message")/i';

$bbb_failures = 0;
$bbb_limit    = isset( $args[0] ) ? max( 1, (int) $args[0] ) : 500;

// 1. ByeByeBuilder itself.
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$bbb_self_active = is_plugin_active( plugin_basename( dirname( __DIR__ ) . '/byebyebuilder.php' ) );
if ( $bbb_self_active ) {
	WP_CLI::warning( 'ByeByeBuilder is still active. Deactivate it so the pages below render without it.' );
}

// 2. Builder plugins and theme.
WP_CLI::log( '== Builder plugins and theme' );
$bbb_detector = new Detector();
foreach ( $bbb_detector->adapters() as $bbb_adapter ) {
	$bbb_is_active = $bbb_adapter->is_available();
	if ( $bbb_is_active ) {
		++$bbb_failures;
		WP_CLI::log( sprintf( 'FAIL  %s is still active.', $bbb_adapter->label() ) );
		continue;
	}
	WP_CLI::log( sprintf( 'ok    %s is not active.', $bbb_adapter->label() ) );
}
$bbb_builder_theme = Environment::builder_theme();
if ( '' !== $bbb_builder_theme ) {
	++$bbb_failures;
	WP_CLI::log( sprintf( 'FAIL  The builder theme %s is still active.', $bbb_builder_theme ) );
} else {
	WP_CLI::log( sprintf( 'ok    Active theme: %s.', wp_get_theme()->get( 'Name' ) ) );
}

// 3. Inventory rows.
WP_CLI::log( '' );
WP_CLI::log( '== Inventory rows' );
$bbb_scanner = new InventoryScanner();
foreach ( $bbb_detector->adapters() as $bbb_adapter ) {
	$bbb_rows     = $bbb_scanner->rows( InventoryScanner::inventory( $bbb_adapter ), true );
	$bbb_required = array_filter( $bbb_rows, static fn( array $row ): bool => ! $row['optional'] );
	$bbb_optional = array_filter( $bbb_rows, static fn( array $row ): bool => $row['optional'] );
	if ( array() === $bbb_rows ) {
		WP_CLI::log( sprintf( 'ok    %s: 0 rows.', $bbb_adapter->label() ) );
		continue;
	}
	foreach ( $bbb_required as $bbb_row ) {
		++$bbb_failures;
		$bbb_flag = $bbb_row['known'] ? '' : ' (not in the inventory)';
		WP_CLI::log( sprintf( 'FAIL  %s: %s %s, %d%s', $bbb_adapter->label(), $bbb_row['category'], $bbb_row['name'], $bbb_row['count'], $bbb_flag ) );
	}
	foreach ( $bbb_optional as $bbb_row ) {
		WP_CLI::log( sprintf( 'note  %s: %s %s, %d (opt-in, kept on purpose?)', $bbb_adapter->label(), $bbb_row['category'], $bbb_row['name'], $bbb_row['count'] ) );
	}
}

// 4. Front end.
WP_CLI::log( '' );
WP_CLI::log( '== Front end' );
$bbb_types = get_post_types( array( 'public' => true ) );
unset( $bbb_types['attachment'] );
$bbb_ids  = get_posts(
	array(
		'post_type'      => array_values( $bbb_types ),
		'post_status'    => 'publish',
		'posts_per_page' => $bbb_limit,
		'fields'         => 'ids',
		'orderby'        => 'ID',
		'order'          => 'ASC',
	)
);
$bbb_urls = array( home_url( '/' ) => 'Home' );
foreach ( $bbb_ids as $bbb_id ) {
	$bbb_urls[ (string) get_permalink( $bbb_id ) ] = sprintf( '#%d %s', $bbb_id, html_entity_decode( get_the_title( $bbb_id ), ENT_QUOTES ) );
}

$bbb_page_failures = 0;
foreach ( $bbb_urls as $bbb_url => $bbb_label ) {
	$bbb_response = wp_remote_get(
		$bbb_url,
		array(
			'timeout'   => 30,
			'sslverify' => false,
		)
	);
	if ( is_wp_error( $bbb_response ) ) {
		++$bbb_page_failures;
		WP_CLI::log( sprintf( 'FAIL  %s: %s', $bbb_label, $bbb_response->get_error_message() ) );
		continue;
	}
	$bbb_code = (int) wp_remote_retrieve_response_code( $bbb_response );
	$bbb_html = (string) wp_remote_retrieve_body( $bbb_response );

	$bbb_problems = array();
	if ( 200 !== $bbb_code ) {
		$bbb_problems[] = sprintf( 'HTTP %d', $bbb_code );
	}
	if ( preg_match( BBB_GATE_ERRORS, $bbb_html, $bbb_found ) ) {
		$bbb_problems[] = 'PHP error: ' . wp_strip_all_tags( $bbb_found[0] );
	}
	if ( preg_match_all( BBB_GATE_SHORTCODES, $bbb_html, $bbb_found ) ) {
		$bbb_problems[] = 'raw shortcodes: ' . implode( ', ', array_slice( array_unique( $bbb_found[0] ), 0, 5 ) );
	}
	if ( preg_match_all( BBB_GATE_BUILDER_FILES, $bbb_html, $bbb_found ) ) {
		$bbb_problems[] = 'builder files: ' . implode( ', ', array_slice( array_unique( $bbb_found[0] ), 0, 3 ) );
	}

	if ( array() === $bbb_problems ) {
		WP_CLI::log( sprintf( 'ok    %s', $bbb_label ) );
		continue;
	}
	++$bbb_page_failures;
	WP_CLI::log( sprintf( 'FAIL  %s (%s): %s', $bbb_label, $bbb_url, implode( '; ', $bbb_problems ) ) );
}
$bbb_failures += $bbb_page_failures;
WP_CLI::log( sprintf( '%d of %d pages OK.', count( $bbb_urls ) - $bbb_page_failures, count( $bbb_urls ) ) );

WP_CLI::log( '' );
if ( $bbb_failures > 0 ) {
	WP_CLI::error( sprintf( 'M4 gate: %d problems.', $bbb_failures ) );
}
if ( $bbb_self_active ) {
	WP_CLI::warning( 'M4 gate passed, but with ByeByeBuilder active. Deactivate it and run the check again.' );
	return;
}
WP_CLI::success( 'M4 gate passed: no inventory rows, and every page renders without the builder and ByeByeBuilder.' );
