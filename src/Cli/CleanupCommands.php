<?php
/**
 * WP-CLI commands for Remove Dependency: inventory (§10, §12).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Cli;

use ByeByeBuilder\Cleanup\InventoryScanner;
use ByeByeBuilder\Detect\Detector;
use WP_CLI;
use WP_CLI\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Same services and safety gates as the wizard.
 */
final class CleanupCommands {

	/**
	 * Registers the commands under both roots.
	 */
	public static function register(): void {
		$commands = new self();
		foreach ( array( 'byebyebuilder', 'bbb' ) as $root ) {
			WP_CLI::add_command( $root . ' inventory', array( $commands, 'inventory' ) );
		}
	}

	/**
	 * Shows what a builder left on this site (read-only).
	 *
	 * Lists every meta key, option, cron hook, post type, taxonomy, table and
	 * uploads folder of the builder's cleanup inventory that exists here.
	 * With --discover it also lists items that only match the builder's
	 * prefixes, so the inventory can be checked after a builder update; the
	 * command then exits with code 1 when it finds any.
	 *
	 * ## OPTIONS
	 *
	 * <builder>
	 * : Builder ID.
	 * ---
	 * options:
	 *   - elementor
	 *   - avada
	 * ---
	 *
	 * [--discover]
	 * : Also list prefix matches the inventory does not know.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - count
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp byebyebuilder inventory elementor
	 *     wp byebyebuilder inventory avada --discover
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function inventory( array $args, array $assoc_args ): void {
		$adapter = ( new Detector() )->adapter( (string) $args[0] );
		if ( null === $adapter ) {
			WP_CLI::error( 'Unknown builder: ' . $args[0] );
		}
		$discover = (bool) Utils\get_flag_value( $assoc_args, 'discover', false );
		$rows     = ( new InventoryScanner() )->rows( InventoryScanner::inventory( $adapter ), $discover );

		$items = array();
		foreach ( $rows as $row ) {
			$flags = array();
			if ( ! $row['known'] ) {
				$flags[] = 'UNKNOWN';
			}
			if ( $row['optional'] ) {
				$flags[] = 'opt-in';
			}
			if ( $row['form'] ) {
				$flags[] = 'form submissions';
			}
			$items[] = array(
				'category' => $row['category'],
				'name'     => $row['name'],
				'count'    => $row['count'],
				'size'     => $row['size'] > 0 ? size_format( $row['size'] ) : '',
				'flags'    => implode( ', ', $flags ),
			);
		}
		Utils\format_items( (string) ( $assoc_args['format'] ?? 'table' ), $items, array( 'category', 'name', 'count', 'size', 'flags' ) );

		$unknown     = count( array_filter( $rows, static fn( array $row ): bool => ! $row['known'] ) );
		$has_unknown = $discover && $unknown > 0;
		if ( $has_unknown ) {
			WP_CLI::warning( sprintf( '%d items match the builder prefixes but are not in the inventory. Check them and extend the inventory.', $unknown ) );
			WP_CLI::halt( 1 );
		}
	}
}
