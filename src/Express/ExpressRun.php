<?php
/**
 * “Just do it!”: the whole Complete removal in one go.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Express;

use ByeByeBuilder\Capabilities\Capabilities;
use ByeByeBuilder\Cleanup\CleanupPlan;
use ByeByeBuilder\Cleanup\CleanupRun;
use ByeByeBuilder\Convert\ConvertRun;
use ByeByeBuilder\Data\Items;
use ByeByeBuilder\Data\Runs;
use ByeByeBuilder\Detect\Detector;
use ByeByeBuilder\Finalise\FinaliseRun;
use ByeByeBuilder\Freeze\FreezeRun;
use ByeByeBuilder\Jobs\JobRunner;
use ByeByeBuilder\Log\Logger;
use ByeByeBuilder\Scan\Environment;
use ByeByeBuilder\Scan\ReportExporter;
use ByeByeBuilder\Scan\Scanner;

defined( 'ABSPATH' ) || exit;

/**
 * A run of type `express` that goes through the phases of a Complete removal:
 * scan, convert, freeze, switch theme, delete builder data. Each phase is the
 * wizard's own run; this run only starts the next one when the previous one
 * is done, so it goes on when the tab is closed.
 *
 * Before the builder is deactivated and the theme switched, the run waits
 * (`waiting` in its counts) until the user clicks the button that names the
 * plugins and the theme (deactivate()), or ends it there (stop()).
 */
final class ExpressRun {

	/**
	 * Run type.
	 */
	public const TYPE = 'express';

	/**
	 * Action that moves the run on in the background.
	 */
	public const HOOK = 'byebyebuilder_express_step';

	/**
	 * Phases in order, with the run type each starts.
	 */
	public const PHASES = array(
		'scan'     => 'scan',
		'convert'  => 'convert',
		'freeze'   => FreezeRun::TYPE,
		'finalise' => FinaliseRun::TYPE,
		'cleanup'  => CleanupRun::TYPE,
	);

	/**
	 * Share of the progress bar each phase ends at (percent).
	 */
	private const PROGRESS_END = array(
		'scan'     => 10,
		'convert'  => 70,
		'freeze'   => 80,
		'finalise' => 85,
		'cleanup'  => 100,
	);

	/**
	 * Option that keeps two requests from starting the same phase.
	 */
	private const LOCK = 'byebyebuilder_express_lock';

	/**
	 * Seconds after which the lock counts as abandoned (a scan can take minutes).
	 */
	private const LOCK_TTL = 900;

	/**
	 * Hooks the background step and the end of the phase runs.
	 */
	public static function register(): void {
		add_action( self::HOOK, array( self::class, 'advance' ) );
		add_action( 'byebyebuilder_run_finished', array( self::class, 'phase_finished' ), 10, 3 );
	}

	/**
	 * Whether the button can be offered: a builder is active and runs can be queued.
	 */
	public static function is_available(): bool {
		$has_builder = array() !== array_filter( ( new Detector() )->builders(), static fn( array $builder ): bool => ! empty( $builder['active'] ) );
		return $has_builder && JobRunner::is_available();
	}

	/**
	 * The express run in progress, or null.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function running(): ?array {
		// Runs::latest() only returns finished runs.
		$run = Runs::recent( self::TYPE, 1 )[0] ?? null;
		return null !== $run && 'running' === $run['status'] ? $run : null;
	}

	/**
	 * Starts the run. The scan and everything after it happen in later requests.
	 *
	 * @param bool $backup         "I have a current backup" ticked.
	 * @param bool $theme_css      "Carry the custom CSS" ticked.
	 * @param bool $download_fonts "Download missing Google Fonts" ticked.
	 * @return int|\WP_Error Run ID.
	 */
	public static function start( bool $backup, bool $theme_css = false, bool $download_fonts = false ) {
		if ( ! $backup ) {
			return new \WP_Error( 'byebyebuilder_backup', __( 'Confirm that you have a current backup.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 400 ) );
		}
		if ( ! self::is_available() ) {
			return new \WP_Error( 'byebyebuilder_express', __( 'No active page builder was found, or background runs are not available.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 400 ) );
		}
		$busy = Runs::active( ConvertRun::LOCKING_TYPES );
		if ( null !== $busy || null !== self::running() ) {
			return new \WP_Error( 'byebyebuilder_busy', __( 'Another run is still in progress. Wait for it to finish.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 409 ) );
		}
		$run_id = Runs::start(
			self::TYPE,
			array(
				'theme'          => Environment::default_target_theme(),
				'theme_css'      => $theme_css && ConvertRun::can_edit_css(),
				'download_fonts' => $download_fonts,
			),
			array(
				'wp_version' => (string) get_bloginfo( 'version' ),
				'builders'   => ( new Detector() )->builders(),
			)
		);
		Runs::progress( $run_id, array( 'phase' => 'scan' ) );
		self::schedule( $run_id );
		return $run_id;
	}

	/**
	 * A phase run ended: move the express run on in its own request.
	 *
	 * @param int    $run_id Ended run.
	 * @param string $type   Its type.
	 * @param string $status Its status.
	 */
	public static function phase_finished( int $run_id, string $type, string $status ): void {
		unset( $status );
		$express  = self::running();
		$is_phase = null !== $express && self::TYPE !== $type;
		if ( ! $is_phase ) {
			return;
		}
		$current = (int) ( $express['counts']['child'] ?? 0 );
		if ( $current === $run_id ) {
			self::schedule( (int) $express['id'] );
		}
	}

	/**
	 * Moves the run on: starts the next phase when the current one is done.
	 * Called in the background and by the welcome screen while it polls.
	 *
	 * @param int $run_id Express run.
	 */
	public static function advance( int $run_id ): void {
		$run        = Runs::get( $run_id );
		$is_running = null !== $run && self::TYPE === $run['type'] && 'running' === $run['status'];
		if ( ! $is_running || ! self::lock() ) {
			return;
		}
		try {
			wp_set_current_user( (int) $run['user_id'] );
			Runs::heartbeat( $run_id );
			self::next( $run_id, (array) $run['counts'], (array) $run['options'] );
		} catch ( \Throwable $error ) {
			Logger::error( 'express.step', $error, array( 'run_id' => $run_id ) );
			self::fail( $run_id, (array) $run['counts'], $error->getMessage() );
		} finally {
			delete_option( self::LOCK );
		}
	}

	/**
	 * The user's click on “Deactivate and finish”: the run goes on with the
	 * plugins and the theme the button named.
	 *
	 * @param int $run_id Express run.
	 * @return true|\WP_Error
	 */
	public static function deactivate( int $run_id ) {
		$run = self::waiting_run( $run_id );
		if ( $run instanceof \WP_Error ) {
			return $run;
		}
		$can_switch     = current_user_can( 'switch_themes' );
		$can_deactivate = current_user_can( 'activate_plugins' );
		if ( ! $can_switch || ! $can_deactivate ) {
			return new \WP_Error( 'byebyebuilder_forbidden', __( 'You are not allowed to switch themes and deactivate plugins.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 403 ) );
		}
		$counts             = (array) $run['counts'];
		$counts['approved'] = self::deactivation( (array) $run['options'] );
		unset( $counts['waiting'] );
		Runs::progress( $run_id, $counts );
		Logger::change(
			'express.deactivate',
			array(
				'run_id'  => $run_id,
				'details' => $counts['approved'],
			)
		);
		self::schedule( $run_id );
		return true;
	}

	/**
	 * Ends the run where it waits: the pages stay converted, the builder and
	 * its theme stay active, and its data stays.
	 *
	 * @param int $run_id Express run.
	 * @return true|\WP_Error
	 */
	public static function stop( int $run_id ) {
		$run = self::waiting_run( $run_id );
		if ( $run instanceof \WP_Error ) {
			return $run;
		}
		$counts = (array) $run['counts'];
		unset( $counts['waiting'], $counts['child'] );
		$counts['stopped'] = true;
		Runs::finish( $run_id, 'cancelled', $counts );
		return true;
	}

	/**
	 * The express run, when it waits for the user's click.
	 *
	 * @param int $run_id Express run.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function waiting_run( int $run_id ) {
		$run        = Runs::get( $run_id );
		$is_express = null !== $run && self::TYPE === $run['type'];
		$is_waiting = $is_express && 'running' === $run['status'] && ! empty( $run['counts']['waiting'] );
		if ( ! $is_waiting ) {
			return new \WP_Error( 'byebyebuilder_express', __( 'This run is not waiting for the builder to be deactivated.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 409 ) );
		}
		return $run;
	}

	/**
	 * What the button deactivates: the builder plugins (exact plugin files and
	 * the plugins that declare them as required) and the theme to switch to
	 * ('' when the theme stays).
	 *
	 * @param array<string, mixed> $options Express run options.
	 * @return array{plugins: array<int, string>, theme: string}
	 */
	public static function deactivation( array $options ): array {
		$target  = (string) ( $options['theme'] ?? '' );
		$plugins = array_values( array_map( 'strval', array_column( FinaliseRun::plan()['plugins'], 'id' ) ) );
		return array(
			'plugins' => $plugins,
			'theme'   => get_stylesheet() !== $target ? $target : '',
		);
	}

	/**
	 * Names for the button: plugin names, the current theme and the new one.
	 *
	 * @param array<string, mixed> $options Express run options.
	 * @return array{plugins: array<int, string>, from: string, to: string}
	 */
	public static function deactivation_labels( array $options ): array {
		$plan    = self::deactivation( $options );
		$plugins = array_values( array_map( 'strval', array_column( FinaliseRun::plan()['plugins'], 'label' ) ) );
		$is_kept = '' === $plan['theme'];
		return array(
			'plugins' => $plugins,
			'from'    => $is_kept ? '' : (string) wp_get_theme()->get( 'Name' ),
			'to'      => $is_kept ? '' : (string) wp_get_theme( $plan['theme'] )->get( 'Name' ),
		);
	}

	/**
	 * State for the welcome screen: phase, progress, what is being worked on
	 * (done, total, current) and the message of a failed run.
	 *
	 * @param array<string, mixed>      $run   Express run.
	 * @param array<string, mixed>|null $child Run of the current phase, if any.
	 * @return array<string, mixed>
	 */
	public static function summary( array $run, ?array $child ): array {
		$counts     = (array) $run['counts'];
		$phase      = (string) ( $counts['phase'] ?? 'scan' );
		$is_done    = 'done' === $run['status'];
		$is_waiting = 'running' === $run['status'] && ! empty( $counts['waiting'] );
		$work       = self::work( $phase, $counts, $child );
		$share      = $work['total'] > 0 ? $work['done'] / $work['total'] : 0.0;
		return array(
			'id'         => (int) $run['id'],
			'status'     => (string) $run['status'],
			'phase'      => $phase,
			'progress'   => $is_done ? 100 : self::percent( $phase, $share ),
			'done'       => $work['done'],
			'total'      => $work['total'],
			'current'    => $work['current'],
			'message'    => (string) ( $counts['message'] ?? '' ),
			'theme'      => (string) wp_get_theme( (string) ( $run['options']['theme'] ?? '' ) )->get( 'Name' ),
			'waiting'    => $is_waiting,
			'stopped'    => ! empty( $counts['stopped'] ),
			'deactivate' => $is_waiting ? self::deactivation_labels( (array) $run['options'] ) : null,
		);
	}

	/**
	 * What the current phase is working on: units done, units in all, and the
	 * current one (a post title, a cleanup category or a finalise stage).
	 *
	 * @param string                    $phase  Phase.
	 * @param array<string, mixed>      $counts Express run counts.
	 * @param array<string, mixed>|null $child  Run of the phase, if any.
	 * @return array{done: int, total: int, current: string}
	 */
	public static function work( string $phase, array $counts, ?array $child ): array {
		if ( 'scan' === $phase ) {
			return array(
				'done'    => (int) ( $counts['scan_done'] ?? 0 ),
				'total'   => (int) ( $counts['scan_total'] ?? 0 ),
				'current' => '',
			);
		}
		$is_child_running = null !== $child && 'running' === $child['status'];
		if ( ! $is_child_running ) {
			return array(
				'done'    => 0,
				'total'   => 0,
				'current' => '',
			);
		}
		$options = (array) $child['options'];
		$state   = (array) $child['counts'];
		$offset  = (int) ( $state['offset'] ?? 0 );
		if ( 'finalise' === $phase ) {
			$stage = (string) ( $state['stage'] ?? 'switch' );
			return array(
				'done'    => 'check' === $stage ? 1 : 0,
				'total'   => 2,
				'current' => $stage,
			);
		}
		if ( 'cleanup' === $phase ) {
			$rows = array_values( (array) ( $options['rows'] ?? array() ) );
			$row  = (array) ( $rows[ $offset ] ?? array() );
			return array(
				'done'    => min( $offset, count( $rows ) ),
				'total'   => count( $rows ),
				'current' => (string) ( $row['category'] ?? '' ),
			);
		}
		$posts   = array_values( array_map( 'intval', (array) ( $options['posts'] ?? array() ) ) );
		$post_id = (int) ( $posts[ $offset ] ?? 0 );
		// get_the_title() returns HTML (– as &#8211;); the screen shows the title as text.
		$title = $post_id > 0 ? html_entity_decode( wp_strip_all_tags( get_the_title( $post_id ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '';
		return array(
			'done'    => min( $offset, count( $posts ) ),
			'total'   => count( $posts ),
			'current' => $title,
		);
	}

	/**
	 * Overall progress in percent: where the phase starts plus its own share.
	 *
	 * @param string $phase Phase.
	 * @param float  $share Done part of the phase (0–1).
	 */
	public static function percent( string $phase, float $share ): int {
		$phases = array_keys( self::PROGRESS_END );
		$index  = array_search( $phase, $phases, true );
		if ( false === $index ) {
			return 0;
		}
		$start = 0 === $index ? 0 : self::PROGRESS_END[ $phases[ $index - 1 ] ];
		$end   = self::PROGRESS_END[ $phase ];
		return (int) round( $start + ( $end - $start ) * max( 0.0, min( 1.0, $share ) ) );
	}

	/**
	 * One state change.
	 *
	 * @param int                  $run_id  Express run.
	 * @param array<string, mixed> $counts  Its counts.
	 * @param array<string, mixed> $options Its options.
	 */
	private static function next( int $run_id, array $counts, array $options ): void {
		$phase = (string) ( $counts['phase'] ?? 'scan' );
		$child = (int) ( $counts['child'] ?? 0 );
		if ( $child > 0 ) {
			$current    = Runs::get( $child );
			$status     = null !== $current ? (string) $current['status'] : 'failed';
			$is_waiting = 'running' === $status;
			if ( $is_waiting ) {
				JobRunner::tick( $child );
				return;
			}
			if ( 'done' !== $status ) {
				$error = (string) ( $current['counts']['error'] ?? '' );
				self::fail( $run_id, $counts, '' !== $error ? $error : __( 'A step of the removal did not finish.', 'byebyebuilder-builder-to-blocks-migrator' ) );
				return;
			}
			$phase = self::following( $phase );
		}
		while ( '' !== $phase ) {
			$needs_click = 'finalise' === $phase && ! isset( $counts['approved'] ) && self::has_deactivation( $options );
			if ( $needs_click ) {
				// The builder is deactivated only by the user's click (deactivate()).
				unset( $counts['child'] );
				$counts['phase']   = 'finalise';
				$counts['waiting'] = true;
				Runs::progress( $run_id, $counts );
				return;
			}
			$started = self::start_phase( $phase, $run_id, $counts, $options );
			if ( $started instanceof \WP_Error ) {
				self::fail( $run_id, $counts, $started->get_error_message() );
				return;
			}
			if ( $started > 0 ) {
				Runs::progress(
					$run_id,
					array(
						'phase' => $phase,
						'child' => $started,
					)
				);
				return;
			}
			// Nothing to do in this phase: on to the next one.
			$phase = self::following( $phase );
		}
		$counts['phase'] = 'cleanup';
		unset( $counts['child'] );
		Runs::finish( $run_id, 'done', $counts );
	}

	/**
	 * Starts a phase run. 0 when the phase has nothing to do (the scan returns 0
	 * after it is done, because it runs in this request).
	 *
	 * @param string               $phase   Phase.
	 * @param int                  $run_id  Express run.
	 * @param array<string, mixed> $counts  Its counts (the scan's ID is added).
	 * @param array<string, mixed> $options Its options.
	 * @return int|\WP_Error Phase run ID, 0, or an error.
	 */
	private static function start_phase( string $phase, int $run_id, array &$counts, array $options ) {
		$theme = (string) ( $options['theme'] ?? '' );
		switch ( $phase ) {
			case 'scan':
				$counts['scan'] = self::scan( $run_id, $counts, $theme );
				Runs::progress(
					$run_id,
					array(
						'phase' => 'scan',
						'scan'  => $counts['scan'],
					)
				);
				return 0;
			case 'convert':
				return self::convert( (int) ( $counts['scan'] ?? 0 ), $options );
			case 'freeze':
				return self::skip_nothing( FreezeRun::start( array(), true ) );
			case 'finalise':
				// Only what the user's click approved (see deactivate()).
				$approved = (array) ( $counts['approved'] ?? array() );
				$plugins  = array_values( array_map( 'strval', (array) ( $approved['plugins'] ?? array() ) ) );
				return self::skip_nothing( FinaliseRun::start( (string) ( $approved['theme'] ?? '' ), $plugins ) );
			case 'cleanup':
				$categories = array_keys( CleanupPlan::CATEGORIES );
				return self::skip_nothing( CleanupRun::start( $categories, true, CleanupRun::confirm_host(), true ) );
		}
		return 0;
	}

	/**
	 * Whether the finalise phase has something to deactivate or switch.
	 *
	 * @param array<string, mixed> $options Express run options.
	 */
	private static function has_deactivation( array $options ): bool {
		$plan = self::deactivation( $options );
		return array() !== $plan['plugins'] || '' !== $plan['theme'];
	}

	/**
	 * Scans all builder content for the theme (in this request). The pages
	 * scanned so far go into the express run, about once a second, so the
	 * welcome screen can count along.
	 *
	 * @param int                  $run_id Express run.
	 * @param array<string, mixed> $counts Its counts.
	 * @param string               $theme  Target theme.
	 * @return int Scan run ID.
	 */
	private static function scan( int $run_id, array $counts, string $theme ): int {
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 600 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Scans of large sites need more than the default limit.
		}
		$last_write = 0.0;
		$progress   = static function ( int $done, int $total ) use ( $run_id, $counts, &$last_write ): void {
			$now        = microtime( true );
			$is_last    = $done >= $total;
			$is_due     = $now - $last_write >= 1.0;
			$is_writing = $is_last || $is_due;
			if ( ! $is_writing ) {
				return;
			}
			$last_write           = $now;
			$counts['phase']      = 'scan';
			$counts['scan_done']  = $done;
			$counts['scan_total'] = $total;
			Runs::progress( $run_id, $counts );
		};
		return ( new Scanner() )->run( array( 'target_theme' => $theme ), $progress );
	}

	/**
	 * Starts the convert run: every post the scan can convert that is not
	 * converted yet, with the options ticked in the dialog. 0 when there is none.
	 *
	 * @param int                  $scan_id Scan run.
	 * @param array<string, mixed> $express Express run options: theme, theme_css, download_fonts.
	 * @return int|\WP_Error Run ID, 0 or an error.
	 */
	private static function convert( int $scan_id, array $express ) {
		$theme = (string) ( $express['theme'] ?? '' );
		$posts = array();
		foreach ( ReportExporter::post_rows( $scan_id ) as $row ) {
			$post_id      = (int) $row['id'];
			$is_converted = null !== Items::latest( 'post', $post_id, Items::ACTIVE );
			if ( ! $is_converted ) {
				$posts[] = $post_id;
			}
		}
		if ( array() === $posts ) {
			return 0;
		}
		$scan       = Runs::get( $scan_id );
		$downloads  = (array) ( $scan['report']['font_downloads'] ?? array() );
		$wants_css  = ! empty( $express['theme_css'] );
		$has_css    = Capabilities::for_site()->has_feature( 'block_custom_css' );
		$wants_font = ! empty( $express['download_fonts'] );
		$options    = ConvertRun::normalize(
			array(
				'mode'           => 'overwrite',
				'custom_css'     => $wants_css && $has_css ? 'migrate' : 'report',
				'theme_css'      => $wants_css,
				'target_theme'   => $theme,
				'post__in'       => $posts,
				'scan_run'       => $scan_id,
				'wizard_mode'    => 'removal',
				'site_parts'     => true,
				// Google is contacted only when the user ticked it in the dialog.
				'download_fonts' => $wants_font && array() !== $downloads,
			)
		);
		$selection  = ( new ConvertRun( 0, $options ) )->select();
		if ( array() === $selection['posts'] ) {
			return 0;
		}
		/**
		 * Settings of extension steps for “Just do it!”, in the shape
		 * the wizard sends them with a convert run (`extensions`). Pro turns
		 * its form conversion on here. Return a WP_Error to stop the run.
		 *
		 * @param array<string, mixed>|\WP_Error $settings Settings by step ID.
		 */
		$raw = apply_filters( 'byebyebuilder_express_extensions', array() );
		if ( $raw instanceof \WP_Error ) {
			return $raw;
		}
		/** This filter is documented in src/Rest/Controller.php */
		$extensions = apply_filters( 'byebyebuilder_run_extensions', array(), (array) $raw );
		if ( $extensions instanceof \WP_Error ) {
			return $extensions;
		}
		if ( is_array( $extensions ) && array() !== $extensions ) {
			$options['extensions'] = $extensions;
		}
		// One page per step, so the welcome screen can show each page.
		return JobRunner::queue_convert( $options, $selection['posts'], 1 );
	}

	/**
	 * A phase start that found nothing to do counts as done; other errors stay.
	 *
	 * @param int|\WP_Error $started Run ID or error.
	 * @return int|\WP_Error
	 */
	private static function skip_nothing( $started ) {
		$is_nothing = $started instanceof \WP_Error && 'byebyebuilder_nothing' === $started->get_error_code();
		if ( $is_nothing ) {
			return 0;
		}
		if ( ! $started instanceof \WP_Error ) {
			JobRunner::queue( $started );
		}
		return $started;
	}

	/**
	 * The phase after this one ('' after the last).
	 *
	 * @param string $phase Phase.
	 */
	private static function following( string $phase ): string {
		$phases = array_keys( self::PHASES );
		$index  = array_search( $phase, $phases, true );
		return false === $index ? '' : (string) ( $phases[ $index + 1 ] ?? '' );
	}

	/**
	 * Ends the run as failed with a message for the welcome screen.
	 *
	 * @param int                  $run_id  Express run.
	 * @param array<string, mixed> $counts  Its counts.
	 * @param string               $message Message.
	 */
	private static function fail( int $run_id, array $counts, string $message ): void {
		$counts['message'] = $message;
		Runs::finish( $run_id, 'failed', $counts );
	}

	/**
	 * Queues a background step of the run.
	 *
	 * @param int $run_id Express run.
	 */
	private static function schedule( int $run_id ): void {
		if ( JobRunner::is_available() ) {
			as_enqueue_async_action( self::HOOK, array( $run_id ), JobRunner::GROUP );
		}
	}

	/**
	 * Takes the lock; false when another request holds it.
	 */
	private static function lock(): bool {
		$now = time();
		if ( add_option( self::LOCK, $now, '', false ) ) {
			return true;
		}
		$held_since   = (int) get_option( self::LOCK, 0 );
		$is_abandoned = $now - $held_since > self::LOCK_TTL;
		if ( ! $is_abandoned ) {
			return false;
		}
		update_option( self::LOCK, $now, false );
		return true;
	}
}
