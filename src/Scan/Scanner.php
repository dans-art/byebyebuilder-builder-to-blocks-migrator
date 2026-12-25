<?php
/**
 * Pre-conversion scan (§8): read-only run of the pipeline up to Map.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Scan;

use ByeByeBuilder\Fonts\FontInstaller;
use ByeByeBuilder\Capabilities\Capabilities;
use ByeByeBuilder\Data\Items;
use ByeByeBuilder\Data\Runs;
use ByeByeBuilder\Detect\Detector;
use ByeByeBuilder\Log\Logger;
use ByeByeBuilder\Theme\PlanSummary;
use ByeByeBuilder\Map\MapperRegistry;
use ByeByeBuilder\Map\Planner;
use ByeByeBuilder\Source\Elementor\ElementorAdapter;

defined( 'ABSPATH' ) || exit;

/**
 * Scans the selected posts and stores one item per post plus the site summary.
 */
final class Scanner {

	/**
	 * Library post types without a layout to parse.
	 */
	private const NO_LAYOUT_TYPES = array( 'fusion_tb_layout', 'elementor_snippet', 'elementor_font', 'elementor_icons' );

	private const BATCH = 100;

	/**
	 * Builder detection.
	 *
	 * @var Detector
	 */
	private Detector $detector;

	/**
	 * Creates a scanner.
	 *
	 * @param Detector|null $detector Detector (default: all registered adapters).
	 */
	public function __construct( ?Detector $detector = null ) {
		$this->detector = $detector ?? new Detector();
	}

	/**
	 * Default post types: all public types except attachments and builder library types (D18).
	 *
	 * @return array<int, string>
	 */
	public function default_post_types(): array {
		$excluded = array( 'attachment' );
		foreach ( $this->detector->adapters() as $adapter ) {
			$excluded = array_merge( $excluded, $adapter->template_post_types() );
		}
		$types = array_diff( array_values( get_post_types( array( 'public' => true ) ) ), $excluded );
		return array_values( $types );
	}

	/**
	 * Runs a scan.
	 *
	 * @param array<string, mixed>          $options   post_type (array), status (array), builder, post__in (array),
	 *                                                 target_theme, target_wp.
	 * @param callable(int, int): void|null $progress Called with (done, total).
	 * @return int Run ID.
	 * @throws \Throwable Any failure; the run is marked failed and the error logged first.
	 */
	public function run( array $options, ?callable $progress = null ): int {
		$options = $this->normalize_options( $options );
		$caps    = Capabilities::for_site( $options['target_wp'] );
		$all     = Capabilities::all_known();
		$env     = Environment::collect( $caps, $this->detector, $options['target_theme'] );
		$run_id  = Runs::start( 'scan', $options, $env );
		$started = microtime( true );

		try {
			$registry = MapperRegistry::create();
			$planner  = new Planner( $registry, $caps );
			$upgrade  = new Planner( $registry, $all );
			$ids      = $this->candidate_ids( $options );
			$summary  = new SiteSummary();
			$total    = count( $ids );
			foreach ( $ids as $index => $post_id ) {
				$this->scan_post( $run_id, (int) $post_id, $options, $caps, $planner, $upgrade, $summary );
				if ( 0 === $index % 25 ) {
					Runs::heartbeat( $run_id );
				}
				if ( null !== $progress ) {
					$progress( $index + 1, $total );
				}
				if ( function_exists( 'wp_cache_flush_runtime' ) ) {
					wp_cache_flush_runtime();
				}
			}
			$this->scan_global_items( $run_id, $summary, (string) $options['target_theme'] );
			$report                   = $summary->report( $caps );
			$report['custom_code']    = GlobalItems::custom_code();
			$report['font_downloads'] = $this->font_downloads( array_map( 'intval', $ids ), $options, $caps );
			Runs::finish( $run_id, 'done', $summary->counts( $total, microtime( true ) - $started ), $report );
		} catch ( \Throwable $error ) {
			Logger::error( 'scan.run', $error, array( 'run_id' => $run_id ) );
			Runs::finish( $run_id, 'failed', array( 'error' => $error->getMessage() ) );
			throw $error;
		}
		return $run_id;
	}

	/**
	 * Fonts the run could only bring by downloading them (D93): the download
	 * switch is shown only when there are some. Nothing is fetched here.
	 *
	 * @param array<int, int>      $post_ids Scanned posts.
	 * @param array<string, mixed> $options  Scan options.
	 * @param Capabilities         $caps     Capabilities used.
	 * @return array<int, string>
	 */
	private function font_downloads( array $post_ids, array $options, Capabilities $caps ): array {
		$adapters = $this->detector->adapters();
		$adapter  = $adapters[ (string) ( $options['builder'] ?? '' ) ] ?? null;
		foreach ( $adapters as $candidate ) {
			$adapter = $adapter ?? ( $candidate->is_available() ? $candidate : null );
		}
		$theme       = wp_get_theme( (string) $options['target_theme'] );
		$has_library = $caps->has_feature( 'font_library' );
		$can_install = null !== $adapter && $has_library && $theme->is_block_theme();
		if ( ! $can_install ) {
			return array();
		}
		$installer = new FontInstaller( $theme, $adapter->fonts( $post_ids ), $adapter->local_fonts(), null, 0 );
		return $installer->downloads();
	}

	/**
	 * Scans one post.
	 *
	 * @param int                  $run_id  Run ID.
	 * @param int                  $post_id Post ID.
	 * @param array<string, mixed> $options Options.
	 * @param Capabilities         $caps    Site capabilities.
	 * @param Planner              $planner Planner (site capabilities).
	 * @param Planner              $upgrade Planner (all capabilities).
	 * @param SiteSummary          $summary Summary collector.
	 * @throws \RuntimeException Caught here: unsupported builder version becomes an error report.
	 */
	private function scan_post( int $run_id, int $post_id, array $options, Capabilities $caps, Planner $planner, Planner $upgrade, SiteSummary $summary ): void {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return;
		}
		$detected = $this->detector->detect( $post, $options['builder'] );
		if ( null === $detected ) {
			return;
		}
		[ $adapter, $result ] = $detected;
		$started              = microtime( true );
		$installed            = $adapter->installed_version();
		$unsupported          = null !== $installed && version_compare( $installed, $adapter->min_version(), '<' );
		try {
			if ( $unsupported ) {
				throw new \RuntimeException( sprintf( 'Error: builder version not supported (%s %s, needs %s+).', $adapter->label(), $installed, $adapter->min_version() ) );
			}
			$document = $adapter->parse( $post );
			$rows     = $planner->plan( $document );
			$better   = $upgrade->plan( $document );
			$pro      = $adapter instanceof ElementorAdapter ? $adapter->is_pro_available() : true;
			$report   = PostReport::build( $post, $document, $rows, $better, $caps, $adapter->is_available(), $pro );
		} catch ( \Throwable $error ) {
			$report = PostReport::error( $post, $adapter->id(), $result->version, $error->getMessage() );
			Logger::error(
				'scan.post',
				$error,
				array(
					'run_id'      => $run_id,
					'object_type' => 'post',
					'object_id'   => $post_id,
				)
			);
		}
		$summary->add_post( $report );
		Items::add(
			$run_id,
			'post',
			$post_id,
			'scanned',
			$report,
			array( 'snapshot_modified_gmt' => $post->post_modified_gmt )
		);
		Logger::debug(
			'scan.post',
			array(
				'run_id'      => $run_id,
				'object_type' => 'post',
				'object_id'   => $post_id,
				'details'     => array(
					'status' => $report['status'],
					'nodes'  => $report['counts']['nodes'] ?? 0,
					'ms'     => (int) round( ( microtime( true ) - $started ) * 1000 ),
				),
			)
		);
	}

	/**
	 * Lists builder library posts (templates, global elements, theme parts, …).
	 * Uses SQL because the post types are unregistered when the builder is inactive.
	 *
	 * @param int         $run_id       Run ID.
	 * @param SiteSummary $summary      Summary collector.
	 * @param string      $target_theme Target theme (template planning, D50).
	 */
	private function scan_global_items( int $run_id, SiteSummary $summary, string $target_theme ): void {
		$theme = $this->theme_plan( $run_id, $target_theme );
		$types = array();
		foreach ( $this->detector->adapters() as $adapter ) {
			$types = array_merge( $types, $adapter->template_post_types() );
		}
		foreach ( $this->library_ids( array_values( array_unique( $types ) ) ) as $post_id ) {
			$post = get_post( $post_id );
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			$references = $summary->referenced_globals()[ $post->ID ] ?? 0;
			$item       = GlobalItems::describe( $post, $references, $theme[ $post->ID ] ?? null ) + $this->parse_global_item( $run_id, $post );
			$summary->add_global( $item );
			Items::add( $run_id, 'source_template', $post->ID, 'scanned', $item, array( 'snapshot_modified_gmt' => $post->post_modified_gmt ) );
		}
	}

	/**
	 * Planned templates per Theme Builder part / Layout section; empty on failure
	 * (the scan never fails because of the plan).
	 *
	 * @param int    $run_id       Run ID.
	 * @param string $target_theme Target theme.
	 * @return array<int, array<string, mixed>>
	 */
	private function theme_plan( int $run_id, string $target_theme ): array {
		$has_theme = '' !== $target_theme && wp_get_theme( $target_theme )->exists();
		if ( ! $has_theme ) {
			return array();
		}
		try {
			return PlanSummary::for_site( $this->detector->adapters(), $target_theme );
		} catch ( \Throwable $error ) {
			Logger::error( 'scan.theme_plan', $error, array( 'run_id' => $run_id ) );
			return array();
		}
	}

	/**
	 * Parses a library item so broken templates show up in the scan.
	 * Kits, display-condition layouts and code/font/icon posts hold no layout.
	 *
	 * @param int      $run_id Run ID.
	 * @param \WP_Post $post   Library post.
	 * @return array{nodes: int, error: string}
	 */
	private function parse_global_item( int $run_id, \WP_Post $post ): array {
		$result        = array(
			'nodes' => 0,
			'error' => '',
		);
		$template_type = (string) get_post_meta( $post->ID, '_elementor_template_type', true );
		$holds_layout  = ! in_array( $post->post_type, self::NO_LAYOUT_TYPES, true );
		$is_kit        = 'kit' === $template_type;
		if ( ! $holds_layout || $is_kit ) {
			return $result;
		}
		foreach ( $this->detector->adapters() as $adapter ) {
			$owns_type = in_array( $post->post_type, $adapter->template_post_types(), true );
			if ( ! $owns_type ) {
				continue;
			}
			try {
				$document = $adapter->parse( $post );
				$document->walk(
					static function () use ( &$result ): void {
						++$result['nodes'];
					}
				);
			} catch ( \Throwable $error ) {
				$result['error'] = $error->getMessage();
				Logger::error(
					'scan.template',
					$error,
					array(
						'run_id'      => $run_id,
						'object_type' => 'source_template',
						'object_id'   => $post->ID,
					)
				);
			}
			break;
		}
		return $result;
	}

	/**
	 * IDs of library posts of the given types, registered or not.
	 *
	 * @param array<int, string> $types Post types.
	 * @return array<int, int>
	 */
	private function library_ids( array $types ): array {
		global $wpdb;
		if ( array() === $types ) {
			return array();
		}
		$placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders generated above.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ({$placeholders}) AND post_status NOT IN ('auto-draft','trash','inherit') ORDER BY ID", $types ) );
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * IDs of posts to scan.
	 *
	 * @param array<string, mixed> $options Options.
	 * @return array<int, int>
	 */
	private function candidate_ids( array $options ): array {
		return $this->query_ids( $options['post_type'], $options['status'], $options['post__in'], self::date_query( $options ) );
	}

	/**
	 * Date range of the selection (wizard step 3), inclusive.
	 *
	 * @param array<string, mixed> $options Options.
	 * @return array<int|string, mixed>
	 */
	private static function date_query( array $options ): array {
		$range = array();
		$after = (string) ( $options['date_after'] ?? '' );
		$until = (string) ( $options['date_before'] ?? '' );
		if ( '' !== $after ) {
			$range['after'] = $after;
		}
		if ( '' !== $until ) {
			$range['before'] = $until;
		}
		if ( array() === $range ) {
			return array();
		}
		$range['inclusive'] = true;
		return array( $range );
	}

	/**
	 * Batched ID query (low memory).
	 *
	 * @param array<int, string>       $types    Post types.
	 * @param array<int, string>       $statuses Statuses.
	 * @param array<int, int>          $post_ids Restrict to IDs.
	 * @param array<int|string, mixed> $dates    Date query.
	 * @return array<int, int>
	 */
	private function query_ids( array $types, array $statuses, array $post_ids, array $dates = array() ): array {
		$ids  = array();
		$page = 1;
		// Every language: WPML limits queries to the current language unless
		// switched to all (Polylang: 'lang' => '' below).
		$language = apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own hook.
		if ( null !== $language ) {
			do_action( 'wpml_switch_language', 'all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own hook.
		}
		do {
			$query   = new \WP_Query(
				array(
					'post_type'              => $types,
					'post_status'            => $statuses,
					'post__in'               => $post_ids,
					'date_query'             => $dates,
					'fields'                 => 'ids',
					'posts_per_page'         => self::BATCH,
					'paged'                  => $page,
					'orderby'                => 'ID',
					'order'                  => 'ASC',
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
					'lang'                   => '',
				)
			);
			$batch   = array_map( 'intval', $query->posts );
			$ids     = array_merge( $ids, $batch );
			$is_full = count( $batch ) === self::BATCH;
			++$page;
		} while ( $is_full );
		if ( null !== $language ) {
			do_action( 'wpml_switch_language', $language ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own hook.
		}
		return $ids;
	}

	/**
	 * Fills defaults and validates options.
	 *
	 * @param array<string, mixed> $options Raw options.
	 * @return array<string, mixed>
	 */
	public function normalize_options( array $options ): array {
		$types    = array_filter( (array) ( $options['post_type'] ?? array() ) );
		$statuses = array_filter( (array) ( $options['status'] ?? array() ) );
		$builder  = (string) ( $options['builder'] ?? '' );
		$theme    = (string) ( $options['target_theme'] ?? '' );
		return array(
			'post_type'    => array() !== $types ? array_values( $types ) : $this->default_post_types(),
			'status'       => array() !== $statuses ? array_values( $statuses ) : array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'builder'      => '' !== $builder ? $builder : null,
			'post__in'     => array_values( array_filter( array_map( 'intval', (array) ( $options['post__in'] ?? array() ) ) ) ),
			'target_theme' => '' !== $theme ? $theme : Environment::default_target_theme(),
			'target_wp'    => isset( $options['target_wp'] ) && '' !== $options['target_wp'] ? (string) $options['target_wp'] : null,
			'date_after'   => self::date_option( $options['date_after'] ?? '' ),
			'date_before'  => self::date_option( $options['date_before'] ?? '' ),
		);
	}

	/**
	 * A Y-m-d date or ''.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function date_option( mixed $value ): string {
		$value    = is_string( $value ) ? trim( $value ) : '';
		$is_valid = (bool) preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value );
		return $is_valid ? $value : '';
	}
}
