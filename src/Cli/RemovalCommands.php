<?php
/**
 * WP-CLI commands for Phases A and B of Remove Dependency: freeze, finalise (§10, §11, §12).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Cli;

use ByeByeBuilder\Data\Runs;
use ByeByeBuilder\Finalise\FinaliseRun;
use ByeByeBuilder\Freeze\FreezeRun;
use ByeByeBuilder\Jobs\JobRunner;
use WP_CLI;
use WP_CLI\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Same services and safety gates as the wizard.
 */
final class RemovalCommands {

	/**
	 * Registers the commands under both roots.
	 */
	public static function register(): void {
		$commands = new self();
		foreach ( array( 'byebyebuilder', 'bbb' ) as $root ) {
			WP_CLI::add_command( $root . ' freeze', array( $commands, 'freeze' ) );
			WP_CLI::add_command( $root . ' finalise', array( $commands, 'finalise' ) );
		}
	}

	/**
	 * Phase A: freezes builder content to static HTML (needs the builder active).
	 *
	 * Targets every post the builder still renders (detected, not converted)
	 * and every post or synced pattern with builder shortcodes in its content.
	 * Each post is rendered by the builder (content area only), cleaned of
	 * scripts, styles and data attributes and stored as one Custom HTML block.
	 * Other plugins' shortcodes stay as written. Snapshots are kept: undo
	 * with `wp byebyebuilder restore --run=<id>` until the cleanup purges them.
	 *
	 * Exit codes: 0 done, 1 error or blocked, 2 finished with failed posts.
	 *
	 * ## OPTIONS
	 *
	 * [--post__in=<ids>]
	 * : Comma-separated post IDs (default: every target).
	 *
	 * [--dry-run]
	 * : List the targets, the widgets and options that are only listed, and the checks.
	 *
	 * [--async]
	 * : Queue the run in Action Scheduler instead of running it now.
	 *
	 * [--yes]
	 * : Skip the confirmation.
	 *
	 * ## EXAMPLES
	 *
	 *     wp byebyebuilder freeze --dry-run --user=admin
	 *     wp byebyebuilder freeze --post__in=12,40 --user=admin
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function freeze( array $args, array $assoc_args ): void {
		unset( $args );
		self::require_user();
		$post_ids = array_values( array_filter( array_map( 'intval', explode( ',', (string) ( $assoc_args['post__in'] ?? '' ) ) ) ) );
		$plan     = ( new FreezeRun() )->plan( $post_ids );

		if ( (bool) Utils\get_flag_value( $assoc_args, 'dry-run', false ) ) {
			if ( array() !== $plan['targets'] ) {
				Utils\format_items( 'table', $plan['targets'], array( 'post_id', 'post_type', 'status', 'builder', 'reason', 'title' ) );
			}
			WP_CLI::log( sprintf( '%d posts to freeze.', count( $plan['targets'] ) ) );
			foreach ( $plan['listed'] as $line ) {
				WP_CLI::log( sprintf( 'Listed only (%s): %s', $line['type'], $line['name'] ) );
			}
			foreach ( $plan['checks'] as $check ) {
				WP_CLI::log( ( $check['ok'] ? '[ok]      ' : '[BLOCKED] ' ) . $check['message'] );
			}
			return;
		}

		WP_CLI::confirm( sprintf( 'Freeze %d posts to static HTML (snapshots are kept)?', count( $plan['targets'] ) ), $assoc_args );
		// The confirmation above is the CLI's backup confirmation.
		$run_id = FreezeRun::start( $post_ids, true );
		if ( is_wp_error( $run_id ) ) {
			WP_CLI::error( $run_id->get_error_message() );
		}
		WP_CLI::log( sprintf( 'Freeze run %d started.', $run_id ) );
		if ( (bool) Utils\get_flag_value( $assoc_args, 'async', false ) ) {
			JobRunner::queue( $run_id );
			WP_CLI::success( 'Queued. Follow it with: wp byebyebuilder log --run=' . $run_id );
			return;
		}

		$run     = (array) Runs::get( $run_id );
		$handler = new FreezeRun( $run_id, (array) $run['options'] );
		$total   = count( (array) $run['options']['posts'] );
		$counts  = array();
		do {
			$result = $handler->step( $counts, 20.0 );
			$counts = $result['counts'];
			WP_CLI::log( sprintf( '  %d / %d posts', (int) $counts['offset'], $total ) );
		} while ( ! $result['finished'] );
		$handler->finish( $counts );

		foreach ( (array) $counts['posts'] as $status => $count ) {
			WP_CLI::log( sprintf( '  %-8s %d', $status, (int) $count ) );
		}
		$failed = (array) $counts['failed'];
		if ( array() !== $failed ) {
			foreach ( $failed as $line ) {
				WP_CLI::warning( (string) $line );
			}
			WP_CLI::halt( 2 );
		}
		WP_CLI::success( sprintf( 'Freeze run %d finished. Undo with: wp byebyebuilder restore --run=%d', $run_id, $run_id ) );
	}

	/**
	 * Phase B: switches the theme and deactivates the builder plugins.
	 *
	 * Afterwards up to 20 converted and frozen posts are rendered in a new
	 * process (without the builder code) and checked for builder shortcodes
	 * shown as raw text. Nothing is deleted: switch back under
	 * Appearance → Themes and reactivate the plugins until the cleanup runs.
	 *
	 * Exit codes: 0 done, 1 error, 2 the self-check found raw shortcodes.
	 *
	 * ## OPTIONS
	 *
	 * [--theme=<stylesheet>]
	 * : Theme to activate. Default: the theme chosen for the conversion, else WordPress's default theme.
	 *
	 * [--deactivate-builders]
	 * : Also deactivate the builder plugins and the add-ons that depend on them.
	 *
	 * [--yes]
	 * : Skip the confirmation.
	 *
	 * [--check-run=<id>]
	 * : Internal: runs the self-check step of a finalise run.
	 *
	 * ## EXAMPLES
	 *
	 *     wp byebyebuilder finalise --deactivate-builders --user=admin
	 *     wp byebyebuilder finalise --theme=twentytwentyfive --deactivate-builders --yes --user=admin
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function finalise( array $args, array $assoc_args ): void {
		unset( $args );
		$check_run = (int) ( $assoc_args['check-run'] ?? 0 );
		if ( $check_run > 0 ) {
			self::self_check( $check_run );
			return;
		}
		self::require_user();
		$plan    = FinaliseRun::plan();
		$theme   = (string) ( $assoc_args['theme'] ?? $plan['target_theme'] );
		$plugins = array();
		if ( (bool) Utils\get_flag_value( $assoc_args, 'deactivate-builders', false ) ) {
			$plugins = array_column( $plan['plugins'], 'id' );
		}

		$switches = get_stylesheet() !== $theme;
		WP_CLI::log( $switches ? sprintf( 'Theme: %s → %s', get_stylesheet(), $theme ) : sprintf( 'Theme: %s stays active.', $theme ) );
		foreach ( $plan['plugins'] as $plugin ) {
			$action = in_array( $plugin['id'], $plugins, true ) ? 'deactivate' : 'keep (add --deactivate-builders)';
			WP_CLI::log( sprintf( 'Plugin: %s – %s', $plugin['label'], $action ) );
		}
		foreach ( $plan['warnings'] as $warning ) {
			WP_CLI::log( '  ! ' . $warning );
		}
		WP_CLI::confirm( 'Finalise now?', $assoc_args );

		$run_id = FinaliseRun::start( $switches ? $theme : '', $plugins );
		if ( is_wp_error( $run_id ) ) {
			WP_CLI::error( $run_id->get_error_message() );
		}
		$run     = (array) Runs::get( $run_id );
		$handler = new FinaliseRun( $run_id, (array) $run['options'] );
		$result  = $handler->step( array(), 20.0 );
		foreach ( (array) ( $result['counts']['errors'] ?? array() ) as $error ) {
			WP_CLI::warning( (string) $error );
		}
		foreach ( (array) ( $result['counts']['deactivated'] ?? array() ) as $label ) {
			WP_CLI::log( 'Deactivated: ' . $label );
		}

		// The builder code is still loaded in this process: check in a new one (§11).
		$command = sprintf( 'byebyebuilder finalise --check-run=%d --url=%s', $run_id, home_url() );
		$check   = WP_CLI::runcommand(
			$command,
			array(
				'launch'     => true,
				'return'     => 'all',
				'exit_error' => false,
			)
		);
		if ( '' !== trim( (string) $check->stdout ) ) {
			WP_CLI::log( trim( (string) $check->stdout ) );
		}
		if ( 0 !== (int) $check->return_code ) {
			WP_CLI::warning( trim( (string) $check->stderr ) );
			WP_CLI::halt( 2 );
		}
		WP_CLI::success( sprintf( 'Finalise run %d finished.', $run_id ) );
	}

	/**
	 * Runs the self-check step and closes the run.
	 *
	 * @param int $run_id Run ID.
	 */
	private static function self_check( int $run_id ): void {
		$run        = Runs::get( $run_id );
		$is_pending = null !== $run && FinaliseRun::TYPE === $run['type'] && 'running' === $run['status'];
		if ( ! $is_pending ) {
			WP_CLI::error( sprintf( 'Run %d is not a running finalise run.', $run_id ) );
		}
		$handler = new FinaliseRun( $run_id, (array) $run['options'] );
		$counts  = (array) $run['counts'];
		$result  = $handler->step( $counts, 20.0 );
		$handler->finish( $result['counts'] );
		$hits = (array) ( $result['counts']['raw_shortcodes'] ?? array() );
		if ( array() === $hits ) {
			WP_CLI::log( 'Self-check: no builder shortcodes shown as raw text.' );
			return;
		}
		foreach ( $hits as $hit ) {
			WP_CLI::log( sprintf( 'Raw builder shortcodes on post %d: %s', (int) $hit['post_id'], (string) $hit['title'] ) );
		}
		WP_CLI::halt( 2 );
	}

	/**
	 * Fails without an administrator (--user).
	 */
	private static function require_user(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			WP_CLI::error( 'Run this command as an administrator, e.g. --user=admin.' );
		}
	}
}
