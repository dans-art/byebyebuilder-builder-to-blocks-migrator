<?php
/**
 * A run that does its work in time-boxed steps (§13 Background processing).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Jobs;

defined( 'ABSPATH' ) || exit;

/**
 * Cleanup, freeze and finalise runs, and run types added by extensions
 * (filter `byebyebuilder_stepped_run`, e.g. Pro's AI run).
 */
interface SteppedRun {

	/**
	 * Does work until the budget is used.
	 *
	 * Returns `finished` (call finish() next), `counts` (progress, stored on the
	 * run) and optionally `wait` (true: nothing to do yet, do not queue the next
	 * step; whoever the run waits for queues it with JobRunner::queue()).
	 *
	 * @param array<string, mixed> $counts Progress so far.
	 * @param float                $budget Seconds of work.
	 * @return array{finished: bool, counts: array<string, mixed>, wait?: bool}
	 */
	public function step( array $counts, float $budget ): array;

	/**
	 * Ends the run.
	 *
	 * @param array<string, mixed> $counts Final counts.
	 */
	public function finish( array $counts ): void;
}
