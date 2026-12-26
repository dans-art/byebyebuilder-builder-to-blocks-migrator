<?php
/**
 * Phase A of Remove Dependency: freezes builder content to static HTML.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Freeze;

use ByeByeBuilder\Convert\ConvertRun;
use ByeByeBuilder\Data\Runs;
use ByeByeBuilder\Detect\Detector;
use ByeByeBuilder\Jobs\SteppedRun;
use ByeByeBuilder\Log\Logger;
use ByeByeBuilder\Source\SourceAdapter;
use ByeByeBuilder\Write\Writer;

defined( 'ABSPATH' ) || exit;

/**
 * Targets: posts a builder still renders (detected, not converted) and posts
 * or synced patterns whose content holds builder shortcodes. Each target is
 * snapshotted before it is written, so `restore --run=<id>` undoes it.
 * Text widgets and options with builder shortcodes are only listed.
 */
final class FreezeRun implements SteppedRun {

	/**
	 * Run type.
	 */
	public const TYPE = 'freeze';

	/**
	 * Post types never frozen: WordPress internals and the theme files the
	 * converter wrote. Builder template types are added from the adapters.
	 */
	private const SKIPPED_TYPES = array( 'revision', 'attachment', 'nav_menu_item', 'customize_changeset', 'oembed_cache', 'user_request', 'custom_css', 'wp_global_styles', 'wp_template', 'wp_template_part', 'wp_navigation', 'wp_font_family', 'wp_font_face' );

	/**
	 * Detector.
	 *
	 * @var Detector
	 */
	private readonly Detector $detector;

	/**
	 * Creates a run handler.
	 *
	 * @param int                  $run_id  Run ID (0 for the dry run).
	 * @param array<string, mixed> $options Run options (posts).
	 */
	public function __construct(
		public readonly int $run_id = 0,
		private readonly array $options = array(),
	) {
		$this->detector = new Detector();
	}

	/**
	 * Dry run: targets, listed leftovers and pre-flight checks. Changes nothing.
	 *
	 * @param array<int, int> $post_ids Limit to these posts (empty: all).
	 * @return array{targets: array<int, array<string, mixed>>, listed: array<int, array<string, string>>, checks: array<int, array<string, mixed>>}
	 */
	public function plan( array $post_ids = array() ): array {
		$targets = $this->targets( $post_ids );
		return array(
			'targets' => $targets,
			'listed'  => self::listed(),
			'checks'  => $this->checks( $targets ),
		);
	}

	/**
	 * Validates the request and creates the run.
	 *
	 * @param array<int, int> $post_ids Limit to these posts (empty: all).
	 * @param bool            $backup   "I have a current backup" ticked.
	 * @return int|\WP_Error Run ID.
	 */
	public static function start( array $post_ids, bool $backup ) {
		if ( ! $backup ) {
			return new \WP_Error( 'byebyebuilder_backup', __( 'Confirm that you have a current backup.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 400 ) );
		}
		$plan          = ( new self() )->plan( $post_ids );
		$failed_checks = array_filter( $plan['checks'], static fn( array $check ): bool => ! $check['ok'] );
		if ( array() !== $failed_checks ) {
			return new \WP_Error( 'byebyebuilder_preflight', implode( ' ', array_column( $failed_checks, 'message' ) ), array( 'status' => 409 ) );
		}
		if ( array() === $plan['targets'] ) {
			return new \WP_Error( 'byebyebuilder_nothing', __( 'There is nothing to freeze.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 400 ) );
		}
		return Runs::start(
			self::TYPE,
			array( 'posts' => array_column( $plan['targets'], 'post_id' ) ),
			array(
				'wp_version' => (string) get_bloginfo( 'version' ),
				'builders'   => ( new Detector() )->builders(),
			)
		);
	}

	/**
	 * Works through the posts until the time budget is used.
	 *
	 * @param array<string, mixed> $counts Progress: offset, posts per outcome, failed lines.
	 * @param float                $budget Seconds.
	 * @return array{counts: array<string, mixed>, finished: bool}
	 */
	public function step( array $counts, float $budget ): array {
		$posts   = array_values( array_map( 'intval', (array) ( $this->options['posts'] ?? array() ) ) );
		$total   = count( $posts );
		$started = microtime( true );
		$counts += array(
			'offset' => 0,
			'posts'  => array(),
			'failed' => array(),
		);
		while ( (int) $counts['offset'] < $total ) {
			$has_time = microtime( true ) - $started < $budget;
			if ( ! $has_time ) {
				break;
			}
			$post_id = $posts[ (int) $counts['offset'] ];
			$outcome = $this->freeze_post( $post_id );
			$status  = $outcome['status'];

			$counts['posts'][ $status ] = (int) ( $counts['posts'][ $status ] ?? 0 ) + 1;
			if ( 'failed' === $status ) {
				$counts['failed'][] = sprintf( '%d: %s', $post_id, $outcome['message'] );
			}
			++$counts['offset'];
			Runs::progress( $this->run_id, $counts );
		}
		return array(
			'counts'   => $counts,
			'finished' => (int) $counts['offset'] >= $total,
		);
	}

	/**
	 * Closes the run.
	 *
	 * @param array<string, mixed> $counts Counts.
	 */
	public function finish( array $counts ): void {
		unset( $counts['offset'] );
		Runs::finish( $this->run_id, 'done', $counts );
	}

	/**
	 * Freezes one post.
	 *
	 * @param int $post_id Post ID.
	 * @return array{status: string, message: string}
	 */
	public function freeze_post( int $post_id ): array {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return self::outcome( 'skipped', 'post not found' );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return self::outcome( 'skipped', 'no permission to edit' );
		}
		if ( ! function_exists( 'wp_check_post_lock' ) ) {
			require_once ABSPATH . 'wp-admin/includes/post.php'; // REST requests and cron jobs do not load admin includes.
		}
		$locked_by = wp_check_post_lock( $post_id );
		if ( false !== $locked_by ) {
			return self::outcome( 'skipped', 'being edited' );
		}
		$interrupted = Writer::interrupted( $post_id );
		if ( null !== $interrupted ) {
			return self::outcome( 'skipped', sprintf( 'an earlier write was interrupted (item %d); restore it first', $interrupted ) );
		}
		$target = $this->target( $post );
		if ( null === $target ) {
			return self::outcome( 'skipped', 'nothing left to freeze' );
		}
		[ $adapter, $reason ] = $target;
		try {
			$freezer = new Freezer( $this->detector );
			$markup  = 'builder' === $reason ? $freezer->builder_page( $adapter, $post ) : $freezer->stray_shortcodes( $post );
			( new Writer( $adapter, $this->run_id ) )->freeze( $post, $markup, $reason );
		} catch ( \Throwable $error ) {
			Logger::error(
				'post.freeze',
				$error,
				array(
					'run_id'      => $this->run_id,
					'object_type' => 'post',
					'object_id'   => $post_id,
				)
			);
			return self::outcome( 'failed', $error->getMessage() );
		} finally {
			wp_cache_flush_runtime();
		}
		return self::outcome( 'frozen', '' );
	}

	/**
	 * Posts to freeze, with the reason and the builder that renders them.
	 *
	 * @param array<int, int> $post_ids Limit to these posts (empty: all).
	 * @return array<int, array<string, mixed>>
	 */
	public function targets( array $post_ids = array() ): array {
		$targets = array();
		foreach ( $this->candidate_ids( $post_ids ) as $post_id ) {
			$post   = get_post( $post_id );
			$target = $post instanceof \WP_Post ? $this->target( $post ) : null;
			if ( null === $target ) {
				continue;
			}
			$targets[] = array(
				'post_id'   => $post_id,
				'title'     => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
				'post_type' => $post->post_type,
				'status'    => $post->post_status,
				'reason'    => $target[1],
				'builder'   => $target[0]->id(),
			);
		}
		return $targets;
	}

	/**
	 * Builder and reason for one post, null when there is nothing to freeze.
	 *
	 * @param \WP_Post $post Post.
	 * @return array{0: SourceAdapter, 1: string}|null
	 */
	private function target( \WP_Post $post ): ?array {
		$detected = $this->detector->detect( $post );
		if ( null !== $detected ) {
			return array( $detected[0], 'builder' );
		}
		$content = (string) $post->post_content;
		if ( ! Freezer::has_builder_shortcodes( $content ) ) {
			return null;
		}
		$is_elementor = str_contains( $content, '[elementor-template' );
		$adapter      = $this->detector->adapter( $is_elementor ? 'elementor' : 'avada' );
		return null !== $adapter ? array( $adapter, 'shortcodes' ) : null;
	}

	/**
	 * IDs of posts that may need freezing: builder flags or builder shortcodes.
	 *
	 * @param array<int, int> $post_ids Limit to these posts (empty: all).
	 * @return array<int, int>
	 */
	private function candidate_ids( array $post_ids ): array {
		global $wpdb;
		$skipped = self::SKIPPED_TYPES;
		foreach ( $this->detector->adapters() as $adapter ) {
			$skipped = array_merge( $skipped, $adapter->template_post_types() );
		}
		$skipped      = array_values( array_unique( $skipped ) );
		$placeholders = implode( ',', array_fill( 0, count( $skipped ), '%s' ) );
		$ids          = array_values( array_filter( array_map( 'intval', $post_ids ) ) );
		// No ID filter: a condition that is always true keeps one query shape.
		$by_id = '1=1';
		if ( array() !== $ids ) {
			$by_id = 'p.ID IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')';
		}
		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Placeholders built above.
		$found = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
			WHERE p.post_type NOT IN ({$placeholders})
			AND p.post_status NOT IN ('auto-draft','trash','inherit') AND {$by_id}
			AND (
				p.post_content LIKE %s OR p.post_content LIKE %s OR p.post_content LIKE %s
				OR EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_elementor_edit_mode' AND m.meta_value = 'builder')
			)
			ORDER BY p.ID",
				array_merge(
					$skipped,
					$ids,
					array(
						'%' . $wpdb->esc_like( '[fusion_' ) . '%',
						'%' . $wpdb->esc_like( '[awb_' ) . '%',
						'%' . $wpdb->esc_like( '[elementor-template' ) . '%',
					)
				)
			)
		);
		// phpcs:enable
		return array_map( 'intval', (array) $found );
	}

	/**
	 * Text widgets and options holding builder shortcodes: listed, not rewritten.
	 * Builder-owned options are left out; the cleanup deletes them.
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function listed(): array {
		global $wpdb;
		$like = array(
			'%' . $wpdb->esc_like( '[fusion_' ) . '%',
			'%' . $wpdb->esc_like( '[awb_' ) . '%',
			'%' . $wpdb->esc_like( '[elementor-template' ) . '%',
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read-only search across options.
		$names  = (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_value LIKE %s OR option_value LIKE %s OR option_value LIKE %s ORDER BY option_name", $like[0], $like[1], $like[2] ) );
		$owned  = static function ( string $name ): bool {
			$builder_prefixes = array( 'fusion', 'avada', 'awb', 'elementor', '_elementor', '_transient', '_site_transient' );
			foreach ( $builder_prefixes as $prefix ) {
				if ( str_starts_with( $name, $prefix ) ) {
					return true;
				}
			}
			return false;
		};
		$listed = array();
		foreach ( $names as $name ) {
			$name = (string) $name;
			if ( $owned( $name ) ) {
				continue;
			}
			$is_widget = str_starts_with( $name, 'widget_' );
			$listed[]  = array(
				'type' => $is_widget ? 'widget' : 'option',
				'name' => $name,
			);
		}
		return $listed;
	}

	/**
	 * Pre-flight checks of the freeze.
	 *
	 * @param array<int, array<string, mixed>> $targets Targets.
	 * @return array<int, array<string, mixed>>
	 */
	private function checks( array $targets ): array {
		$running  = Runs::active( ConvertRun::LOCKING_TYPES );
		$checks   = array();
		$checks[] = array(
			'id'      => 'no_running_job',
			'ok'      => null === $running,
			/* translators: %d: run ID. */
			'message' => null === $running ? __( 'No other run is in progress.', 'byebyebuilder-builder-to-blocks-migrator' ) : sprintf( __( 'Run %d is still in progress. Wait for it to finish.', 'byebyebuilder-builder-to-blocks-migrator' ), (int) ( $running['id'] ?? 0 ) ),
		);

		$inactive = array();
		foreach ( array_unique( array_column( $targets, 'builder' ) ) as $builder ) {
			$adapter = $this->detector->adapter( (string) $builder );
			if ( null !== $adapter && ! $adapter->is_available() ) {
				$inactive[] = $adapter->label();
			}
		}
		$checks[] = array(
			'id'      => 'builder_active',
			'ok'      => array() === $inactive,
			/* translators: %s: builder names. */
			'message' => array() === $inactive ? __( 'The builders that render these posts are active.', 'byebyebuilder-builder-to-blocks-migrator' ) : sprintf( __( 'Activate %s first: freezing needs the builder to render the pages.', 'byebyebuilder-builder-to-blocks-migrator' ), implode( ', ', $inactive ) ),
		);
		return $checks;
	}

	/**
	 * Outcome array.
	 *
	 * @param string $status  Status.
	 * @param string $message Message.
	 * @return array{status: string, message: string}
	 */
	private static function outcome( string $status, string $message ): array {
		return array(
			'status'  => $status,
			'message' => $message,
		);
	}
}
