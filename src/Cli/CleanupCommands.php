<?php
/**
 * WP-CLI commands for Remove Dependency: inventory, cleanup (§10, §12).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Cli;

use ByeByeBuilder\Cleanup\CleanupPlan;
use ByeByeBuilder\Cleanup\CleanupRun;
use ByeByeBuilder\Cleanup\InventoryScanner;
use ByeByeBuilder\Data\Runs;
use ByeByeBuilder\Jobs\JobRunner;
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
			WP_CLI::add_command( $root . ' cleanup', array( $commands, 'cleanup' ) );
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

	/**
	 * Deletes the builder's leftover data (Phase C of Remove Dependency).
	 *
	 * Use --dry-run first: it lists every item that would be deleted and the
	 * pre-flight checks. Only the listed items are ever deleted. Without
	 * --dry-run this is irreversible and needs --confirm=<host>.
	 *
	 * Exit codes: 0 done, 1 error or blocked, 2 finished with failed items.
	 *
	 * ## OPTIONS
	 *
	 * [--categories=<list>]
	 * : Comma-separated: meta, options, cron, posttypes, taxonomies, tables,
	 * files, usermeta, content, revisions, snapshots. Default: all except the
	 * opt-in content and revisions.
	 *
	 * [--dry-run]
	 * : List what would be deleted; change nothing.
	 *
	 * [--custom-code-moved]
	 * : Confirms that Elementor Pro Custom Code was copied elsewhere (needed when snippets exist and posttypes is selected).
	 *
	 * [--confirm=<host>]
	 * : The site's host name (as in home_url()); required without --dry-run.
	 *
	 * [--async]
	 * : Queue the run in Action Scheduler instead of running it now.
	 *
	 * [--format=<format>]
	 * : Output format of the dry-run list.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp byebyebuilder cleanup --dry-run
	 *     wp byebyebuilder cleanup --dry-run --categories=meta,options --format=csv > cleanup.csv
	 *     wp byebyebuilder cleanup --confirm=example.com
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function cleanup( array $args, array $assoc_args ): void {
		unset( $args );
		if ( ! current_user_can( 'manage_options' ) ) {
			WP_CLI::error( 'Run this command as an administrator, e.g. --user=admin.' );
		}
		$is_dry_run = (bool) Utils\get_flag_value( $assoc_args, 'dry-run', false );
		$categories = array_filter( array_map( 'trim', explode( ',', (string) ( $assoc_args['categories'] ?? '' ) ) ) );
		$moved      = (bool) Utils\get_flag_value( $assoc_args, 'custom-code-moved', false );
		if ( ! $is_dry_run ) {
			$this->run_cleanup( $categories, $moved, (string) ( $assoc_args['confirm'] ?? '' ), (bool) Utils\get_flag_value( $assoc_args, 'async', false ) );
			return;
		}
		$plan   = ( new CleanupPlan() )->build( $categories, $moved );
		$format = (string) ( $assoc_args['format'] ?? 'table' );

		$items = array();
		foreach ( $plan['rows'] as $row ) {
			$items[] = array(
				'category' => $row['category'],
				'builder'  => $row['builder'],
				'name'     => $row['name'],
				'count'    => $row['count'],
				'size'     => $row['size'] > 0 ? size_format( $row['size'] ) : '',
				'note'     => $row['form'] ? 'form submissions' : '',
			);
		}
		Utils\format_items( $format, $items, array( 'category', 'builder', 'name', 'count', 'size', 'note' ) );

		// Machine formats get the list only; checks would break the CSV/JSON.
		if ( 'table' !== $format ) {
			return;
		}
		WP_CLI::log( '' );
		WP_CLI::log( 'Categories: ' . implode( ', ', $plan['categories'] ) );
		foreach ( $plan['checks'] as $check ) {
			WP_CLI::log( ( $check['ok'] ? '[ok]      ' : '[BLOCKED] ' ) . $check['message'] );
		}
	}

	/**
	 * Starts the cleanup run and works through it (or queues it with --async).
	 *
	 * @param array<int, string> $categories Categories.
	 * @param bool               $moved      Custom code moved.
	 * @param string             $confirm    Typed host.
	 * @param bool               $is_async   Queue instead of running now.
	 */
	private function run_cleanup( array $categories, bool $moved, string $confirm, bool $is_async ): void {
		if ( '' === $confirm ) {
			WP_CLI::error( sprintf( 'This deletes builder data for good. Run --dry-run first, then add --confirm=%s.', CleanupRun::confirm_host() ) );
		}
		// Typing the host on the command line is the backup confirmation of the CLI.
		$run_id = CleanupRun::start( $categories, $moved, $confirm, true );
		if ( is_wp_error( $run_id ) ) {
			WP_CLI::error( $run_id->get_error_message() );
		}
		WP_CLI::log( sprintf( 'Cleanup run %d started.', $run_id ) );
		if ( $is_async ) {
			JobRunner::queue( $run_id );
			WP_CLI::success( 'Queued. Follow it with: wp byebyebuilder log --run=' . $run_id );
			return;
		}

		$run     = (array) Runs::get( $run_id );
		$handler = new CleanupRun( $run_id, (array) $run['options'] );
		$counts  = array();
		do {
			$result = $handler->step( $counts, 20.0 );
			$counts = $result['counts'];
			WP_CLI::log( sprintf( '  %d / %d rows', (int) $counts['offset'], count( (array) $run['options']['rows'] ) ) );
		} while ( ! $result['finished'] );
		$handler->finish( $counts );

		foreach ( (array) $counts['deleted'] as $category => $count ) {
			WP_CLI::log( sprintf( '  %-11s %d', $category, (int) $count ) );
		}
		WP_CLI::log( 'Clear your page cache and CDN cache so visitors see the current pages.' );
		$failed = (array) $counts['failed'];
		if ( array() !== $failed ) {
			foreach ( $failed as $line ) {
				WP_CLI::warning( (string) $line );
			}
			WP_CLI::halt( 2 );
		}
		WP_CLI::success( sprintf( 'Cleanup run %d finished.', $run_id ) );
	}
}
