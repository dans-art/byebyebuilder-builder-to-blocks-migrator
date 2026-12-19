<?php
/**
 * Background runs on Action Scheduler (§13 Background processing).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Jobs;

use ByeByeBuilder\Cleanup\CleanupRun;
use ByeByeBuilder\Convert\ConvertRun;
use ByeByeBuilder\Data\Runs;
use ByeByeBuilder\Finalise\FinaliseRun;
use ByeByeBuilder\Freeze\FreezeRun;
use ByeByeBuilder\Log\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * A run is a chain of actions in group `byebyebuilder`: the first converts the
 * patterns, the second the theme templates (D50), each next one converts posts
 * until its time budget is used and then queues the following step. The chain keeps one run strictly sequential.
 */
final class JobRunner {

	/**
	 * Action hook.
	 */
	public const HOOK = 'byebyebuilder_run_step';

	/**
	 * Action group.
	 */
	public const GROUP = 'byebyebuilder';

	/**
	 * Seconds of work per action (each action stays under 30 s).
	 */
	private const BUDGET = 20;

	/**
	 * Option that holds the step lock (one step at a time per site).
	 */
	private const LOCK = 'byebyebuilder_step_lock';

	/**
	 * Seconds after which a step lock counts as abandoned. Longer than one
	 * step can take, including an extension's single slow request (Pro's AI
	 * requests wait up to 170 s).
	 */
	private const LOCK_TTL = 240;

	/**
	 * Seconds before a step that found the lock taken runs again.
	 */
	private const RETRY_DELAY = 30;

	/**
	 * Hooks the step handler.
	 */
	public static function register(): void {
		add_action( self::HOOK, array( self::class, 'step' ) );
	}

	/**
	 * Whether Action Scheduler is loaded.
	 */
	public static function is_available(): bool {
		return function_exists( 'as_enqueue_async_action' );
	}

	/**
	 * Starts a convert run and queues its first step.
	 *
	 * @param array<string, mixed> $options    Normalized convert options.
	 * @param array<int, int>      $posts      Post IDs.
	 * @param int                  $batch_size Max posts per step.
	 * @return int Run ID.
	 */
	public static function queue_convert( array $options, array $posts, int $batch_size ): int {
		$options['posts']      = array_values( array_map( 'intval', $posts ) );
		$options['batch_size'] = max( 1, $batch_size );
		$run                   = ConvertRun::start( $options );
		Runs::progress(
			$run->run_id,
			array(
				'stage'  => 'fonts',
				'offset' => 0,
				'total'  => count( $posts ),
			)
		);
		self::enqueue( $run->run_id );
		return $run->run_id;
	}

	/**
	 * Queues the first step of a run that was started by its own class
	 * (CleanupRun, FreezeRun or FinaliseRun ::start()).
	 *
	 * @param int $run_id Run ID.
	 */
	public static function queue( int $run_id ): void {
		self::enqueue( $run_id );
	}

	/**
	 * Runs one step of a run.
	 *
	 * @param int $run_id Run ID.
	 */
	public static function step( int $run_id ): void {
		$is_busy = ! self::locked_step( $run_id );
		if ( $is_busy ) {
			// Another step holds the lock (a wizard tick, another run, or a
			// step that died before releasing it): try again later instead of
			// ending the chain of actions.
			self::retry_later( $run_id );
		}
	}

	/**
	 * Runs a step now if no other step is working. Called by the wizard while it
	 * polls, so a run moves on even where WP-Cron and Action Scheduler's async
	 * runner fire rarely; Action Scheduler still finishes it when the tab is closed.
	 *
	 * @param int $run_id Run ID.
	 */
	public static function tick( int $run_id ): void {
		self::locked_step( $run_id );
	}

	/**
	 * Runs one step of an active run under the step lock.
	 *
	 * @param int $run_id Run ID.
	 * @return bool False when the lock was held by another step.
	 */
	private static function locked_step( int $run_id ): bool {
		$run       = Runs::get( $run_id );
		$is_active = null !== $run && 'running' === $run['status'];
		if ( ! $is_active ) {
			return true;
		}
		if ( ! self::lock() ) {
			return false;
		}
		try {
			self::run_step( $run_id, $run );
		} finally {
			delete_option( self::LOCK );
		}
		return true;
	}

	/**
	 * Queues the step again after a short delay, unless one is pending.
	 *
	 * @param int $run_id Run ID.
	 */
	private static function retry_later( int $run_id ): void {
		if ( ! self::is_available() ) {
			return;
		}
		$pending = as_get_scheduled_actions(
			array(
				'hook'     => self::HOOK,
				'args'     => array( $run_id ),
				'group'    => self::GROUP,
				'status'   => 'pending',
				'per_page' => 1,
			),
			'ids'
		);
		if ( array() !== $pending ) {
			return;
		}
		as_schedule_single_action( time() + self::RETRY_DELAY, self::HOOK, array( $run_id ), self::GROUP );
	}

	/**
	 * Cancels a running run and its pending actions.
	 *
	 * @param int $run_id Run ID.
	 * @return bool Whether the run was running.
	 */
	public static function cancel( int $run_id ): bool {
		$run        = Runs::get( $run_id );
		$is_running = null !== $run && 'running' === $run['status'];
		if ( ! $is_running ) {
			return false;
		}
		if ( self::is_available() ) {
			as_unschedule_all_actions( self::HOOK, array( $run_id ), self::GROUP );
		}
		$counts = (array) $run['counts'];
		unset( $counts['stage'], $counts['offset'] );
		Runs::finish( $run_id, 'cancelled', $counts );
		return true;
	}

	/**
	 * Takes the step lock; a stale lock is taken over.
	 */
	private static function lock(): bool {
		$now = time();
		if ( add_option( self::LOCK, $now, '', false ) ) {
			return true;
		}
		$held_since = (int) get_option( self::LOCK, 0 );
		$is_stale   = $now - $held_since > self::LOCK_TTL;
		if ( ! $is_stale ) {
			return false;
		}
		update_option( self::LOCK, $now, false );
		return true;
	}

	/**
	 * One step of an active run.
	 *
	 * @param int                  $run_id Run ID.
	 * @param array<string, mixed> $run    Run row.
	 */
	private static function run_step( int $run_id, array $run ): void {
		wp_set_current_user( (int) $run['user_id'] );
		$counts  = (array) $run['counts'];
		$options = (array) $run['options'];
		$stepped = match ( $run['type'] ) {
			CleanupRun::TYPE  => new CleanupRun( $run_id, $options ),
			FreezeRun::TYPE   => new FreezeRun( $run_id, $options ),
			FinaliseRun::TYPE => new FinaliseRun( $run_id, $options ),
			default           => null,
		};
		if ( null === $stepped ) {
			/**
			 * Handler for a run type an extension added (e.g. Pro's `ai` run).
			 * Without one, the run is a convert run.
			 *
			 * @param SteppedRun|null      $handler Handler, null if the type is not the extension's.
			 * @param string               $type    Run type.
			 * @param int                  $run_id  Run ID.
			 * @param array<string, mixed> $options Run options.
			 */
			$extension = apply_filters( 'byebyebuilder_stepped_run', null, (string) $run['type'], $run_id, $options );
			$stepped   = $extension instanceof SteppedRun ? $extension : null;
		}
		if ( null !== $stepped ) {
			self::stepped( $stepped, $run_id, $counts );
			return;
		}
		$handler = new ConvertRun( $run_id, $options );
		try {
			$stage = (string) ( $counts['stage'] ?? 'patterns' );
			if ( 'fonts' === $stage ) {
				$handler->prepare( (array) ( $options['posts'] ?? array() ) );
				$counts['fonts'] = $handler->fonts( (array) ( $options['posts'] ?? array() ), (array) ( $counts['fonts'] ?? array() ) );
				$counts['stage'] = $counts['fonts']['finished'] ? 'patterns' : 'fonts';
				Runs::progress( $run_id, $counts );
				self::enqueue( $run_id );
				return;
			}
			if ( 'patterns' === $stage ) {
				$counts['patterns'] = $handler->patterns();
				$counts['stage']    = 'theme';
				Runs::progress( $run_id, $counts );
				self::enqueue( $run_id );
				return;
			}
			if ( 'theme' === $stage ) {
				$counts['theme'] = $handler->theme();
				$counts['stage'] = 'posts';
				Runs::progress( $run_id, $counts );
				self::enqueue( $run_id );
				return;
			}
			$counts = self::posts( $handler, $options, $counts );
		} catch ( \Throwable $error ) {
			Logger::error( 'run.step', $error, array( 'run_id' => $run_id ) );
			Runs::finish( $run_id, 'failed', $counts + array( 'error' => $error->getMessage() ) );
			return;
		}
		$posts = (array) ( $options['posts'] ?? array() );
		if ( (int) $counts['offset'] >= count( $posts ) ) {
			unset( $counts['stage'], $counts['offset'] );
			$handler->finish( $counts );
			as_unschedule_all_actions( self::HOOK, array( $run_id ), self::GROUP );
			return;
		}
		Runs::progress( $run_id, $counts );
		self::enqueue( $run_id );
	}

	/**
	 * One step of a run that steps itself (cleanup, freeze, finalise); a step
	 * that throws outside a single row or post fails the run.
	 *
	 * @param SteppedRun           $handler Run handler.
	 * @param int                  $run_id  Run ID.
	 * @param array<string, mixed> $counts  Progress counts.
	 */
	private static function stepped( SteppedRun $handler, int $run_id, array $counts ): void {
		try {
			$result = $handler->step( $counts, self::BUDGET );
		} catch ( \Throwable $error ) {
			Logger::error( 'run.step', $error, array( 'run_id' => $run_id ) );
			Runs::finish( $run_id, 'failed', $counts + array( 'error' => $error->getMessage() ) );
			return;
		}
		if ( $result['finished'] ) {
			$handler->finish( $result['counts'] );
			as_unschedule_all_actions( self::HOOK, array( $run_id ), self::GROUP );
			return;
		}
		if ( ! empty( $result['wait'] ) ) {
			return;
		}
		self::enqueue( $run_id );
	}

	/**
	 * Converts posts from the offset until the batch or time budget is used.
	 *
	 * @param ConvertRun           $handler Run handler.
	 * @param array<string, mixed> $options Run options.
	 * @param array<string, mixed> $counts  Progress counts.
	 * @return array<string, mixed>
	 */
	private static function posts( ConvertRun $handler, array $options, array $counts ): array {
		$posts   = array_values( (array) ( $options['posts'] ?? array() ) );
		$limit   = (int) ( $options['batch_size'] ?? 25 );
		$started = microtime( true );
		$done    = 0;
		$total   = count( $posts );
		while ( (int) $counts['offset'] < $total ) {
			$within_batch  = $done < $limit;
			$within_budget = microtime( true ) - $started < self::BUDGET;
			if ( ! $within_batch || ! $within_budget ) {
				break;
			}
			$outcome = $handler->convert_post( (int) $posts[ (int) $counts['offset'] ] );
			$status  = $outcome['status'];

			$counts['posts'][ $status ] = ( $counts['posts'][ $status ] ?? 0 ) + 1;
			++$counts['offset'];
			++$done;
			Runs::progress( $handler->run_id, $counts );
		}
		return $counts;
	}

	/**
	 * Queues the next step.
	 *
	 * @param int $run_id Run ID.
	 */
	private static function enqueue( int $run_id ): void {
		$pending = as_get_scheduled_actions(
			array(
				'hook'     => self::HOOK,
				'args'     => array( $run_id ),
				'group'    => self::GROUP,
				'status'   => 'pending',
				'per_page' => 1,
			),
			'ids'
		);
		if ( array() !== $pending ) {
			return;
		}
		as_enqueue_async_action( self::HOOK, array( $run_id ), self::GROUP );
	}
}
