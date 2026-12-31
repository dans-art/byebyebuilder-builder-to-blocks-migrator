<?php
/**
 * REST API `byebyebuilder/v1` for the wizard.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Rest;

use ByeByeBuilder\Capabilities\Capabilities;
use ByeByeBuilder\Cleanup\CleanupPlan;
use ByeByeBuilder\Cleanup\CleanupRun;
use ByeByeBuilder\Cleanup\InventoryScanner;
use ByeByeBuilder\Convert\ConvertRun;
use ByeByeBuilder\Data\Items;
use ByeByeBuilder\Data\Runs;
use ByeByeBuilder\Express\ExpressRun;
use ByeByeBuilder\Detect\Detector;
use ByeByeBuilder\Finalise\Deactivation;
use ByeByeBuilder\Finalise\FinaliseRun;
use ByeByeBuilder\Freeze\FreezeRun;
use ByeByeBuilder\Jobs\JobRunner;
use ByeByeBuilder\Log\Logger;
use ByeByeBuilder\Scan\Environment;
use ByeByeBuilder\Scan\ReportExporter;
use ByeByeBuilder\Scan\Scanner;
use ByeByeBuilder\Write\ItemActions;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Cookie auth with the `wp_rest` nonce; every route needs `manage_options`,
 * write routes also check `edit_post` per item (in ItemActions / Writer).
 */
final class Controller {

	/**
	 * Namespace.
	 */
	public const NAMESPACE = 'byebyebuilder/v1';

	/**
	 * Hooks route registration.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Registers the routes.
	 */
	public static function routes(): void {
		$read  = WP_REST_Server::READABLE;
		$write = WP_REST_Server::CREATABLE;
		$id    = array(
			'id' => array(
				'type'     => 'integer',
				'minimum'  => 1,
				'required' => true,
			),
		);
		self::route( '/status', $read, 'status' );
		self::route( '/themes', $read, 'themes' );
		self::route(
			'/cleanup',
			$write,
			'cleanup',
			array(
				'categories'        => array(
					'type'    => 'array',
					'items'   => array(
						'type' => 'string',
						'enum' => array_keys( CleanupPlan::CATEGORIES ),
					),
					'default' => array(),
				),
				'custom_code_moved' => array(
					'type'    => 'boolean',
					'default' => false,
				),
				'confirm'           => array(
					'type'     => 'string',
					'required' => true,
				),
				'backup'            => array(
					'type'     => 'boolean',
					'required' => true,
				),
			)
		);
		self::route(
			'/cleanup/dry-run',
			$write,
			'cleanup_dry_run',
			array(
				'categories'        => array(
					'type'    => 'array',
					'items'   => array(
						'type' => 'string',
						'enum' => array_keys( CleanupPlan::CATEGORIES ),
					),
					'default' => array(),
				),
				'custom_code_moved' => array(
					'type'    => 'boolean',
					'default' => false,
				),
			)
		);
		$post_ids = array(
			'type'    => 'array',
			'items'   => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			'default' => array(),
		);
		self::route( '/freeze/dry-run', $write, 'freeze_dry_run', array( 'post__in' => $post_ids ) );
		self::route(
			'/freeze',
			$write,
			'freeze',
			array(
				'post__in' => $post_ids,
				'backup'   => array(
					'type'     => 'boolean',
					'required' => true,
				),
			)
		);
		self::route( '/finalise', $read, 'finalise_plan' );
		self::route(
			'/finalise',
			$write,
			'finalise',
			array(
				'theme'   => array(
					'type'    => 'string',
					'default' => '',
				),
				'plugins' => array(
					'type'    => 'array',
					'items'   => array( 'type' => 'string' ),
					'default' => array(),
				),
			)
		);
		self::route(
			'/inventory/(?P<builder>[a-z_-]+)',
			$read,
			'inventory',
			array(
				'builder' => array(
					'type'     => 'string',
					'required' => true,
				),
			)
		);
		self::route(
			'/deactivate',
			$write,
			'deactivate',
			array(
				'items' => array(
					'type'     => 'array',
					'items'    => array( 'type' => 'string' ),
					'required' => true,
					'minItems' => 1,
				),
			)
		);
		self::route( '/scans', $write, 'create_scan', self::scan_args() );
		self::route(
			'/scans/(?P<id>\d+)',
			$read,
			'get_scan',
			$id + array(
				'page'     => array(
					'type'    => 'integer',
					'minimum' => 1,
					'default' => 1,
				),
				'per_page' => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 5000,
					'default' => 1000,
				),
			)
		);
		self::route(
			'/scans/(?P<id>\d+)/posts/(?P<post>\d+)',
			$read,
			'get_scan_post',
			$id + array(
				'post' => array(
					'type'     => 'integer',
					'minimum'  => 1,
					'required' => true,
				),
			)
		);
		self::route(
			'/scans/(?P<id>\d+)/export',
			$read,
			'export_scan',
			$id + array(
				'format' => array(
					'type'    => 'string',
					'enum'    => array( 'csv', 'json' ),
					'default' => 'csv',
				),
			)
		);
		self::route( '/runs', $write, 'create_run', self::run_args() );
		self::route( '/runs/(?P<id>\d+)', $read, 'get_run', $id );
		self::route( '/runs/(?P<id>\d+)/tick', $write, 'tick_run', $id );
		self::route( '/runs/(?P<id>\d+)/cancel', $write, 'cancel_run', $id );
		self::route( '/items/(?P<id>\d+)/original', $read, 'original', $id );
		self::route(
			'/express',
			$write,
			'start_express',
			array(
				'backup'         => array(
					'type'    => 'boolean',
					'default' => false,
				),
				'theme_css'      => array(
					'type'    => 'boolean',
					'default' => false,
				),
				'download_fonts' => array(
					'type'    => 'boolean',
					'default' => false,
				),
			)
		);
		self::route( '/express/(?P<id>\d+)', $read, 'express_state', $id );
		self::route( '/express/(?P<id>\d+)', $write, 'express_status', $id );
		self::route(
			'/express/(?P<id>\d+)/deactivate',
			$write,
			'express_deactivate',
			$id + array(
				'item' => array(
					'type'     => 'string',
					'required' => true,
				),
			)
		);
		self::route(
			'/express/(?P<id>\d+)/stop',
			$write,
			'express_stop',
			$id + array(
				'remove_data' => array(
					'type'    => 'boolean',
					'default' => false,
				),
			)
		);
		self::route( '/restore', $write, 'restore', self::selection_args( true ) );
		self::route( '/apply', $write, 'apply', self::selection_args( false ) );
	}

	/**
	 * Registers one route.
	 *
	 * @param string                              $path     Path.
	 * @param string                              $methods  Methods.
	 * @param string                              $callback Method of this class.
	 * @param array<string, array<string, mixed>> $args     Argument schema.
	 */
	private static function route( string $path, string $methods, string $callback, array $args = array() ): void {
		register_rest_route(
			self::NAMESPACE,
			$path,
			array(
				'methods'             => $methods,
				'callback'            => array( self::class, $callback ),
				'permission_callback' => array( self::class, 'can_manage' ),
				'args'                => $args,
			)
		);
	}

	/**
	 * Wizard, scan and report need `manage_options`.
	 */
	public static function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Environment for step 1 plus what the later steps need to resume.
	 */
	public static function status(): WP_REST_Response {
		$caps      = Capabilities::for_site();
		$detector  = new Detector();
		$scanner   = new Scanner( $detector );
		$last_scan = Runs::latest( 'scan' );
		$active    = Runs::active( ConvertRun::LOCKING_TYPES );
		$types     = array();
		foreach ( $scanner->default_post_types() as $type ) {
			$object  = get_post_type_object( $type );
			$types[] = array(
				'value' => $type,
				'label' => null !== $object ? (string) $object->labels->name : $type,
			);
		}
		$statuses = array();
		foreach ( array( 'publish', 'draft', 'pending', 'private', 'future' ) as $status ) {
			$object     = get_post_status_object( $status );
			$statuses[] = array(
				'value' => $status,
				'label' => null !== $object ? (string) $object->label : $status,
			);
		}
		return new WP_REST_Response(
			array(
				'wordpress'       => (string) get_bloginfo( 'version' ),
				'php'             => PHP_VERSION,
				'target_version'  => $caps->effective_version(),
				'builders'        => self::builders_with_icons( $detector->builders() ),
				'builder_theme'   => Environment::builder_theme(),
				'deactivatable'   => Deactivation::items(),
				'site_host'       => CleanupRun::confirm_host(),
				'capabilities'    => self::capability_rows( $caps ),
				'multilingual'    => Environment::multilingual(),
				'unfiltered_html' => current_user_can( 'unfiltered_html' ),
				'jobs'            => JobRunner::is_available(),
				'post_types'      => $types,
				'post_statuses'   => $statuses,
				'custom_css'      => $caps->has_feature( 'block_custom_css' ) && ConvertRun::can_edit_css(),
				'edit_css'        => ConvertRun::can_edit_css(),
				'last_scan'       => null !== $last_scan ? self::run_summary( $last_scan ) : null,
				'active_run'      => null !== $active ? self::run_summary( $active ) : null,
				'latest_convert'  => self::latest_convert(),
			)
		);
	}

	/**
	 * Builders plus the wordpress.org icon URL of each.
	 *
	 * @param array<string, array<string, mixed>> $builders Detector::builders().
	 * @return array<string, array<string, mixed>>
	 */
	private static function builders_with_icons( array $builders ): array {
		foreach ( array_keys( $builders ) as $id ) {
			$builders[ $id ]['icon'] = Environment::builder_icon( (string) $id );
		}
		return $builders;
	}

	/**
	 * Deactivates builder plugins and switches away from the builder theme (Cleanup).
	 * The changes take effect on the next request, so the wizard reloads /status afterwards.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function deactivate( WP_REST_Request $request ): WP_REST_Response {
		$ids = array_map( 'strval', (array) $request['items'] );
		return new WP_REST_Response( Deactivation::run( $ids ) );
	}

	/**
	 * What a builder left on this site (read-only).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function inventory( WP_REST_Request $request ) {
		$adapter = ( new Detector() )->adapter( (string) $request['builder'] );
		if ( null === $adapter ) {
			return new WP_Error( 'byebyebuilder_builder', __( 'Unknown builder.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 404 ) );
		}
		$rows = ( new InventoryScanner() )->rows( InventoryScanner::inventory( $adapter ) );
		return new WP_REST_Response( array( 'items' => $rows ) );
	}

	/**
	 * Cleanup dry run: rows, category summary and pre-flight checks. Changes nothing.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function cleanup_dry_run( WP_REST_Request $request ): WP_REST_Response {
		$plan = ( new CleanupPlan() )->build( (array) $request['categories'], (bool) $request['custom_code_moved'] );
		return new WP_REST_Response( $plan );
	}

	/**
	 * Starts the irreversible cleanup run (Phase C). Needs the typed host,
	 * the backup confirmation and passing pre-flight checks.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function cleanup( WP_REST_Request $request ) {
		if ( ! JobRunner::is_available() ) {
			return new WP_Error( 'byebyebuilder_jobs', __( 'Action Scheduler is not available, so runs cannot be queued.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 500 ) );
		}
		$run_id = CleanupRun::start(
			(array) $request['categories'],
			(bool) $request['custom_code_moved'],
			(string) $request['confirm'],
			(bool) $request['backup']
		);
		if ( is_wp_error( $run_id ) ) {
			return $run_id;
		}
		JobRunner::queue( $run_id );
		return new WP_REST_Response( array( 'run' => self::run_summary( (array) Runs::get( $run_id ) ) ), 201 );
	}

	/**
	 * Freeze dry run: posts to freeze, listed widgets/options, pre-flight checks. Changes nothing.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function freeze_dry_run( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( ( new FreezeRun() )->plan( array_map( 'intval', (array) $request['post__in'] ) ) );
	}

	/**
	 * Starts Phase A – Freeze.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function freeze( WP_REST_Request $request ) {
		if ( ! JobRunner::is_available() ) {
			return new WP_Error( 'byebyebuilder_jobs', __( 'Action Scheduler is not available, so runs cannot be queued.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 500 ) );
		}
		$run_id = FreezeRun::start( array_map( 'intval', (array) $request['post__in'] ), (bool) $request['backup'] );
		if ( is_wp_error( $run_id ) ) {
			return $run_id;
		}
		JobRunner::queue( $run_id );
		return new WP_REST_Response( array( 'run' => self::run_summary( (array) Runs::get( $run_id ) ) ), 201 );
	}

	/**
	 * What finalising would do: theme choice, plugins, warnings.
	 */
	public static function finalise_plan(): WP_REST_Response {
		return new WP_REST_Response( FinaliseRun::plan() );
	}

	/**
	 * Starts Phase B – Finalise.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function finalise( WP_REST_Request $request ) {
		if ( ! JobRunner::is_available() ) {
			return new WP_Error( 'byebyebuilder_jobs', __( 'Action Scheduler is not available, so runs cannot be queued.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 500 ) );
		}
		$run_id = FinaliseRun::start( (string) $request['theme'], array_map( 'strval', (array) $request['plugins'] ) );
		if ( is_wp_error( $run_id ) ) {
			return $run_id;
		}
		JobRunner::queue( $run_id );
		return new WP_REST_Response( array( 'run' => self::run_summary( (array) Runs::get( $run_id ) ) ), 201 );
	}

	/**
	 * Starts “Just do it!”: the whole Complete removal with every option on.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function start_express( WP_REST_Request $request ) {
		$run_id = ExpressRun::start( (bool) $request['backup'], (bool) $request['theme_css'], (bool) $request['download_fonts'] );
		if ( is_wp_error( $run_id ) ) {
			return $run_id;
		}
		return new WP_REST_Response( self::express_summary( (array) Runs::get( $run_id ) ), 201 );
	}

	/**
	 * A click at the end of “Just do it!”: turns off one plugin or switches
	 * the theme. After the last one the run deletes the builder's data.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function express_deactivate( WP_REST_Request $request ) {
		$run_id = (int) $request['id'];
		$result = ExpressRun::deactivate( $run_id, (string) $request['item'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new WP_REST_Response( self::express_summary( (array) Runs::get( $run_id ) ) );
	}

	/**
	 * “Not now” on the end screen of “Just do it!”: the rows left open stay
	 * as they are. With remove_data the builder's data is deleted anyway
	 * (the builder must be off), else the run ends and the data stays.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function express_stop( WP_REST_Request $request ) {
		$run_id = (int) $request['id'];
		$result = ExpressRun::stop( $run_id, (bool) $request['remove_data'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new WP_REST_Response( self::express_summary( (array) Runs::get( $run_id ) ) );
	}

	/**
	 * Moves “Just do it!” on (like a wizard tick) and returns where it is.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function express_status( WP_REST_Request $request ) {
		$run_id = (int) $request['id'];
		ExpressRun::advance( $run_id );
		$run      = Runs::get( $run_id );
		$is_found = null !== $run && ExpressRun::TYPE === $run['type'];
		if ( ! $is_found ) {
			return self::not_found();
		}
		return new WP_REST_Response( self::express_summary( $run ) );
	}

	/**
	 * Where “Just do it!” is, without moving it on: the welcome screen reads
	 * this while another request does the work.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function express_state( WP_REST_Request $request ) {
		$run      = Runs::get( (int) $request['id'] );
		$is_found = null !== $run && ExpressRun::TYPE === $run['type'];
		if ( ! $is_found ) {
			return self::not_found();
		}
		return new WP_REST_Response( self::express_summary( $run ) );
	}

	/**
	 * Welcome-screen state of an express run, with its current phase run.
	 *
	 * @param array<string, mixed> $run Express run.
	 * @return array<string, mixed>
	 */
	private static function express_summary( array $run ): array {
		$child = (int) ( $run['counts']['child'] ?? 0 );
		return ExpressRun::summary( $run, $child > 0 ? Runs::get( $child ) : null );
	}

	/**
	 * Installed themes for the theme step; builder themes are left out.
	 */
	public static function themes(): WP_REST_Response {
		$default = Environment::default_target_theme();
		$themes  = array();
		foreach ( wp_get_themes() as $stylesheet => $theme ) {
			$is_builder_theme = Environment::is_theme_of( $theme, Environment::BUILDER_THEMES );
			$is_allowed       = Environment::is_theme_allowed( $theme );
			if ( $is_builder_theme || ! $is_allowed ) {
				continue;
			}
			$themes[] = array(
				'stylesheet'  => (string) $stylesheet,
				'name'        => (string) $theme->get( 'Name' ),
				'version'     => (string) $theme->get( 'Version' ),
				'block_theme' => $theme->is_block_theme(),
				'active'      => get_stylesheet() === $stylesheet,
				'default'     => $default === $stylesheet,
			);
		}
		return new WP_REST_Response(
			array(
				'themes'      => $themes,
				'default'     => $default,
				'install_url' => admin_url( 'theme-install.php?browse=block-themes' ),
			)
		);
	}

	/**
	 * Runs a scan in this request (step 4).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_scan( WP_REST_Request $request ) {
		$active = Runs::active( array( 'scan' ), 2 );
		if ( null !== $active ) {
			return new WP_Error( 'byebyebuilder_busy', __( 'A scan is already running. Wait for it to finish.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 409 ) );
		}
		$theme         = (string) $request['target_theme'];
		$has_theme     = '' !== $theme;
		$theme_missing = $has_theme && ! wp_get_theme( $theme )->exists();
		if ( $theme_missing ) {
			return new WP_Error( 'byebyebuilder_theme', __( 'The target theme is not installed.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 400 ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 600 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Scans of large sites need more than the default limit.
		}
		try {
			$run_id = ( new Scanner() )->run(
				array(
					'post_type'    => (array) $request['post_type'],
					'status'       => (array) $request['status'],
					'builder'      => (string) $request['builder'],
					'post__in'     => (array) $request['post__in'],
					'target_theme' => $theme,
					'date_after'   => (string) $request['date_after'],
					'date_before'  => (string) $request['date_before'],
				)
			);
		} catch ( \Throwable $error ) {
			return new WP_Error( 'byebyebuilder_scan', $error->getMessage(), array( 'status' => 500 ) );
		}
		return new WP_REST_Response( array( 'id' => $run_id ), 201 );
	}

	/**
	 * Scan report: summary plus paged post rows.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_scan( WP_REST_Request $request ) {
		$run = ReportExporter::load( (int) $request['id'] );
		if ( null === $run ) {
			return self::not_found();
		}
		$posts    = ReportExporter::post_rows( (int) $run['id'] );
		$per_page = (int) $request['per_page'];
		$offset   = ( (int) $request['page'] - 1 ) * $per_page;
		$active   = self::active_posts( array_column( $posts, 'id' ) );
		$page     = array();
		foreach ( array_slice( $posts, $offset, $per_page ) as $row ) {
			$row['title']     = html_entity_decode( (string) $row['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$row['converted'] = $active[ (int) $row['id'] ] ?? 0;
			$row['edit_url']  = (string) get_edit_post_link( (int) $row['id'], 'raw' );
			$row['view_url']  = (string) get_permalink( (int) $row['id'] );
			$page[]           = $row;
		}
		$response = new WP_REST_Response(
			array(
				'run'         => self::run_summary( $run ),
				'environment' => $run['environment'],
				'summary'     => $run['report'],
				'elements'    => ReportExporter::element_rows( $run ),
				'by_post'     => ReportExporter::post_elements( (int) $run['id'] ),
				'posts'       => $page,
			)
		);
		$response->header( 'X-WP-Total', (string) count( $posts ) );
		return $response;
	}

	/**
	 * Full scan report of one post (details modal).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_scan_post( WP_REST_Request $request ) {
		$items = Items::query(
			array(
				'run_id'      => (int) $request['id'],
				'object_type' => 'post',
				'object_ids'  => array( (int) $request['post'] ),
				'limit'       => 1,
			)
		);
		if ( array() === $items ) {
			return self::not_found();
		}
		return new WP_REST_Response( array( 'id' => (int) $request['post'] ) + (array) $items[0]['report'] );
	}

	/**
	 * Streams the CSV or JSON export and ends the request; nothing is written to disk.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function export_scan( WP_REST_Request $request ): WP_Error {
		$run = ReportExporter::load( (int) $request['id'] );
		if ( null === $run ) {
			return self::not_found();
		}
		$format = (string) $request['format'];
		$name   = sprintf( 'byebyebuilder-scan-%d.%s', (int) $run['id'], $format );
		nocache_headers();
		header( 'Content-Type: ' . ( 'csv' === $format ? 'text/csv' : 'application/json' ) . '; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		$stream = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streams the export to the browser.
		if ( 'csv' === $format ) {
			ReportExporter::write_csv( $run, $stream );
		} else {
			fwrite( $stream, (string) wp_json_encode( ReportExporter::document( $run ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Output stream.
		}
		fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Output stream.
		exit;
	}

	/**
	 * Starts a convert run in the background (steps 5–6).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_run( WP_REST_Request $request ) {
		if ( ! JobRunner::is_available() ) {
			return new WP_Error( 'byebyebuilder_jobs', __( 'Action Scheduler is not available, so runs cannot be queued.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 500 ) );
		}
		try {
			$options   = ConvertRun::normalize(
				array(
					'mode'           => (string) $request['mode'],
					'custom_css'     => (string) $request['custom_css'],
					'target_theme'   => (string) $request['target_theme'],
					'post__in'       => (array) $request['post__in'],
					'scan_run'       => (int) $request['scan_run'],
					'wizard_mode'    => (string) $request['wizard_mode'],
					'site_parts'     => (bool) $request['site_parts'],
					'download_fonts' => (bool) $request['download_fonts'],
					'theme_css'      => (bool) $request['theme_css'],
				)
			);
			$selection = ( new ConvertRun( 0, $options ) )->select();
		} catch ( \InvalidArgumentException | \RuntimeException $error ) {
			return new WP_Error( 'byebyebuilder_options', $error->getMessage(), array( 'status' => 400 ) );
		}
		$extensions = self::run_extensions( (array) $request['extensions'] );
		if ( $extensions instanceof WP_Error ) {
			return $extensions;
		}
		if ( array() !== $extensions ) {
			$options['extensions'] = $extensions;
		}
		$skipped = self::skipped_rows( $selection['skipped'] );
		if ( array() === $selection['posts'] ) {
			return new WP_Error(
				'byebyebuilder_nothing',
				__( 'None of the selected posts can be converted.', 'byebyebuilder-builder-to-blocks-migrator' ),
				array(
					'status'  => 400,
					'skipped' => $skipped,
				)
			);
		}
		try {
			$run_id = JobRunner::queue_convert( $options, $selection['posts'], 25 );
		} catch ( \RuntimeException $error ) {
			return new WP_Error( 'byebyebuilder_busy', $error->getMessage(), array( 'status' => 409 ) );
		}
		return new WP_REST_Response(
			array(
				'id'      => $run_id,
				'skipped' => $skipped,
			),
			201
		);
	}

	/**
	 * Run progress, its posts and the newest log entries.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_run( WP_REST_Request $request ) {
		$run = Runs::get( (int) $request['id'] );
		if ( null === $run ) {
			return self::not_found();
		}
		$log     = Logger::query(
			array(
				'run_id' => $run['id'],
				'newest' => true,
				'limit'  => 100,
			)
		);
		$created = ItemActions::run_created( (int) $run['id'] );
		$preview = self::preview_theme( $run );
		return new WP_REST_Response(
			array(
				'run'           => self::run_summary( $run ),
				'preview_theme' => $preview,
				'preview_name'  => '' !== $preview ? (string) wp_get_theme( $preview )->get( 'Name' ) : '',
				'items'         => self::run_items( (int) $run['id'], $preview ),
				'created'       => ItemActions::created_counts( $created ),
				'created_items' => ItemActions::created_summary( $created ),
				'log'           => array_map( array( self::class, 'log_row' ), $log ),
			)
		);
	}

	/**
	 * Works on a run while the wizard is open (see JobRunner::tick()).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function tick_run( WP_REST_Request $request ) {
		$run = Runs::get( (int) $request['id'] );
		if ( null === $run ) {
			return self::not_found();
		}
		/**
		 * Run types that work in steps and may be ticked from the wizard;
		 * extensions add theirs (Pro: the AI run).
		 *
		 * @param string[] $types Run types.
		 */
		$stepped_types = (array) apply_filters( 'byebyebuilder_stepped_run_types', array( 'convert', CleanupRun::TYPE, FreezeRun::TYPE, FinaliseRun::TYPE ) );
		$is_background = in_array( $run['type'], $stepped_types, true );
		if ( $is_background ) {
			JobRunner::tick( (int) $run['id'] );
		}
		return new WP_REST_Response( array( 'run' => self::run_summary( (array) Runs::get( (int) $run['id'] ) ) ) );
	}

	/**
	 * Cancels a run; posts already converted stay converted.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function cancel_run( WP_REST_Request $request ) {
		$cancelled = JobRunner::cancel( (int) $request['id'] );
		if ( ! $cancelled ) {
			return new WP_Error( 'byebyebuilder_not_running', __( 'This run is not running.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 409 ) );
		}
		return new WP_REST_Response( array( 'run' => self::run_summary( (array) Runs::get( (int) $request['id'] ) ) ) );
	}

	/**
	 * Snapshot content of an item ("Original" in the review step).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function original( WP_REST_Request $request ) {
		$item    = Items::get( (int) $request['id'] );
		$is_post = null !== $item && 'post' === $item['object_type'];
		if ( ! $is_post ) {
			return self::not_found();
		}
		$post_id = (int) $item['object_id'];
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'rest_forbidden', __( 'You cannot edit this post.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 403 ) );
		}
		$content = $item['snapshot_content'];
		return new WP_REST_Response(
			array(
				'post_id'  => $post_id,
				'title'    => html_entity_decode( get_the_title( $post_id ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'content'  => null !== $content ? (string) $content : null,
				'modified' => (string) $item['snapshot_modified_gmt'],
			)
		);
	}

	/**
	 * Restores posts (per post or a whole run). Posts edited after conversion
	 * come back as `conflict` until the request is repeated with `force`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function restore( WP_REST_Request $request ) {
		$post_ids = array_map( 'intval', (array) $request['post_ids'] );
		$from_run = (int) $request['run'];
		if ( array() === $post_ids && 0 === $from_run ) {
			return new WP_Error( 'byebyebuilder_selection', __( 'Give post IDs or a run.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 400 ) );
		}
		$items   = ItemActions::select( $post_ids, $from_run, Items::RESTORABLE );
		$created = array() === $post_ids ? ItemActions::run_created( $from_run ) : array();
		if ( array() === $items && array() === $created ) {
			return new WP_Error( 'byebyebuilder_nothing', __( 'Nothing to restore.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 400 ) );
		}
		try {
			$result = ItemActions::restore( $items, $created, $from_run, (bool) $request['force'] );
		} catch ( \RuntimeException $error ) {
			return new WP_Error( 'byebyebuilder_busy', $error->getMessage(), array( 'status' => 409 ) );
		}
		return new WP_REST_Response( self::batch_result( $result ) );
	}

	/**
	 * Applies block copies to their originals.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function apply( WP_REST_Request $request ) {
		$post_ids = array_map( 'intval', (array) $request['post_ids'] );
		$from_run = (int) $request['run'];
		if ( array() === $post_ids && 0 === $from_run ) {
			return new WP_Error( 'byebyebuilder_selection', __( 'Give post IDs or a run.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 400 ) );
		}
		$items = ItemActions::select( $post_ids, $from_run, array( 'copied' ) );
		if ( array() === $items ) {
			return new WP_Error( 'byebyebuilder_nothing', __( 'No block copies to apply.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 400 ) );
		}
		try {
			$result = ItemActions::apply( $items );
		} catch ( \RuntimeException $error ) {
			return new WP_Error( 'byebyebuilder_busy', $error->getMessage(), array( 'status' => 409 ) );
		}
		return new WP_REST_Response( self::batch_result( $result ) );
	}

	/**
	 * Arguments of POST /scans.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function scan_args(): array {
		$strings = array(
			'type'    => 'array',
			'items'   => array( 'type' => 'string' ),
			'default' => array(),
		);
		$date    = array(
			'type'    => 'string',
			'pattern' => '^(\d{4}-\d{2}-\d{2})?$',
			'default' => '',
		);
		return array(
			'post_type'    => $strings,
			'status'       => $strings,
			'builder'      => array(
				'type'    => 'string',
				'enum'    => array( '', 'avada', 'elementor' ),
				'default' => '',
			),
			'post__in'     => array(
				'type'    => 'array',
				'items'   => array( 'type' => 'integer' ),
				'default' => array(),
			),
			'target_theme' => array(
				'type'    => 'string',
				'default' => '',
			),
			'date_after'   => $date,
			'date_before'  => $date,
		);
	}

	/**
	 * Settings of extension steps for the run options.
	 *
	 * @param array<string, mixed> $raw Settings as sent by the wizard.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function run_extensions( array $raw ) {
		/**
		 * Validates the settings extension steps sent with a convert run.
		 * Only keys an extension returns are stored in the run options; the
		 * rest is dropped. Return a WP_Error to refuse the run.
		 *
		 * @param array<string, mixed>|WP_Error $extensions Accepted settings, by step ID, or an error.
		 * @param array<string, mixed>          $raw        Settings as sent by the wizard.
		 */
		$extensions = apply_filters( 'byebyebuilder_run_extensions', array(), $raw );
		if ( $extensions instanceof WP_Error ) {
			return $extensions;
		}
		return is_array( $extensions ) ? $extensions : array();
	}

	/**
	 * Arguments of POST /runs.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function run_args(): array {
		return array(
			'type'           => array(
				'type'    => 'string',
				'enum'    => array( 'convert' ),
				'default' => 'convert',
			),
			'mode'           => array(
				'type'     => 'string',
				'enum'     => array( 'overwrite', 'copy' ),
				'required' => true,
			),
			'custom_css'     => array(
				'type'    => 'string',
				'enum'    => array( 'migrate', 'report' ),
				'default' => 'migrate',
			),
			'target_theme'   => array(
				'type'    => 'string',
				'default' => '',
			),
			'scan_run'       => array(
				'type'     => 'integer',
				'minimum'  => 1,
				'required' => true,
			),
			'post__in'       => array(
				'type'     => 'array',
				'items'    => array( 'type' => 'integer' ),
				'minItems' => 1,
				'required' => true,
			),
			'wizard_mode'    => array(
				'type'    => 'string',
				'enum'    => array( 'convert', 'removal' ),
				'default' => 'convert',
			),
			'site_parts'     => array(
				'type'    => 'boolean',
				'default' => true,
			),
			'download_fonts' => array(
				'type'    => 'boolean',
				'default' => false,
			),
			'theme_css'      => array(
				'type'    => 'boolean',
				'default' => true,
			),
			'extensions'     => array(
				'type'    => 'object',
				'default' => array(),
			),
		);
	}

	/**
	 * Arguments of POST /restore and /apply.
	 *
	 * @param bool $with_force Whether `force` is accepted.
	 * @return array<string, array<string, mixed>>
	 */
	private static function selection_args( bool $with_force ): array {
		$args = array(
			'post_ids' => array(
				'type'    => 'array',
				'items'   => array( 'type' => 'integer' ),
				'default' => array(),
			),
			'run'      => array(
				'type'    => 'integer',
				'minimum' => 0,
				'default' => 0,
			),
		);
		if ( $with_force ) {
			$args['force'] = array(
				'type'    => 'boolean',
				'default' => false,
			);
		}
		return $args;
	}

	/**
	 * Capability rows: name, since, available.
	 *
	 * @param Capabilities $caps Capabilities.
	 * @return array<int, array<string, mixed>>
	 */
	private static function capability_rows( Capabilities $caps ): array {
		$all  = $caps->to_array();
		$rows = array();
		foreach ( array(
			'blocks'   => 'block',
			'features' => 'feature',
		) as $group => $prefix ) {
			foreach ( (array) ( $all[ $group ] ?? array() ) as $name => $has ) {
				$rows[] = array(
					'id'        => $prefix . ':' . $name,
					'name'      => (string) $name,
					'kind'      => $prefix,
					'since'     => (string) Capabilities::since( $prefix . ':' . $name ),
					'available' => (bool) $has,
				);
			}
		}
		return $rows;
	}

	/**
	 * Public fields of a run.
	 *
	 * @param array<string, mixed> $run Run row.
	 * @return array<string, mixed>
	 */
	private static function run_summary( array $run ): array {
		$counts     = (array) ( $run['counts'] ?? array() );
		$options    = (array) ( $run['options'] ?? array() );
		$is_scan    = 'scan' === ( $run['type'] ?? '' );
		$is_cleanup = CleanupRun::TYPE === ( $run['type'] ?? '' );
		// A cleanup run's units are its dry-run rows, a convert run's its posts.
		$posts = (array) ( $is_cleanup ? ( $options['rows'] ?? array() ) : ( $options['posts'] ?? array() ) );
		$stage = (string) ( $counts['stage'] ?? '' );
		if ( $is_cleanup ) {
			// The category of the row being worked on.
			$current = (array) ( $posts[ (int) ( $counts['offset'] ?? 0 ) ] ?? array() );
			$stage   = (string) ( $current['category'] ?? '' );
		}
		$is_finalise = FinaliseRun::TYPE === ( $run['type'] ?? '' );
		if ( $is_finalise ) {
			// Two steps: switch and deactivate, then the self-check.
			$posts = array( 'switch', 'check' );
			$stage = '' !== $stage ? $stage : 'switch';
		}
		// A run that has not done its first step yet has no offset.
		$is_running = 'running' === ( $run['status'] ?? '' );
		$done       = (int) ( $counts['offset'] ?? ( $is_running ? 0 : count( $posts ) ) );
		return array(
			'id'          => (int) $run['id'],
			'type'        => (string) $run['type'],
			'status'      => (string) $run['status'],
			'stage'       => $stage,
			'done'        => $is_scan ? (int) ( $counts['posts'] ?? 0 ) : $done,
			'total'       => $is_scan ? (int) ( $counts['posts'] ?? 0 ) : count( $posts ),
			'counts'      => $counts,
			'options'     => array_diff_key(
				$options,
				array(
					'posts' => true,
					'rows'  => true,
				)
			),
			'created_at'  => (string) $run['created_at'],
			'finished_at' => (string) ( $run['finished_at'] ?? '' ),
			'heartbeat'   => (string) ( $run['heartbeat_at'] ?? '' ),
		);
	}

	/**
	 * The newest convert run of any status, so the review step can be reopened.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function latest_convert(): ?array {
		$items = Items::query(
			array(
				'object_type' => 'post',
				'statuses'    => Items::ACTIVE,
				'limit'       => 1,
			)
		);
		if ( array() === $items ) {
			return null;
		}
		$run = Runs::get( (int) $items[0]['run_id'] );
		return null !== $run ? self::run_summary( $run ) : null;
	}

	/**
	 * Notes of a converted post, with its new address when its type changed.
	 *
	 * @param array<string, mixed> $report Item report.
	 * @return array<int, string>
	 */
	private static function item_notes( array $report ): array {
		$notes  = (array) ( $report['notes'] ?? array() );
		$before = (string) ( $report['url_before'] ?? '' );
		$after  = (string) ( $report['url_after'] ?? '' );
		if ( '' !== $before && $before !== $after ) {
			/* translators: 1: old address, 2: new address. */
			$notes[] = sprintf( __( 'The address changed from %1$s to %2$s. Add a redirect if it is linked from outside.', 'byebyebuilder-builder-to-blocks-migrator' ), $before, $after );
		}
		return $notes;
	}

	/**
	 * Review rows for a run's posts.
	 *
	 * @param int    $run_id  Run ID.
	 * @param string $preview Theme the converted posts are viewed with ('' = the active one).
	 * @return array<int, array<string, mixed>>
	 */
	private static function run_items( int $run_id, string $preview = '' ): array {
		$rows = array();
		foreach ( Items::for_run( $run_id, 'post' ) as $item ) {
			$post_id   = (int) $item['object_id'];
			$target_id = (int) $item['target_id'];
			$status    = (string) $item['status'];
			$newest    = Items::latest( 'post', $post_id, Items::ACTIVE );
			$is_newest = null !== $newest && (int) $newest['id'] === (int) $item['id'];
			$is_copy   = 'copied' === $status;
			$shown_id  = $is_copy && $target_id > 0 ? $target_id : $post_id;
			$report    = (array) $item['report'];
			$rows[]    = array(
				'id'           => (int) $item['id'],
				'post_id'      => $post_id,
				'target_id'    => $target_id,
				'title'        => html_entity_decode( get_the_title( $post_id ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'post_type'    => (string) get_post_type( $post_id ),
				'status'       => $status,
				'current'      => $is_newest,
				'counts'       => (array) ( $report['counts'] ?? array() ),
				'notes'        => self::item_notes( $report ),
				'dropped'      => (array) ( $report['dropped'] ?? array() ),
				'page_css'     => (string) ( $report['page_css_reported'] ?? '' ),
				'error'        => (string) ( $item['error'] ?? '' ),
				'view_url'     => self::with_preview( self::view_url( $shown_id ), $preview ),
				'edit_url'     => (string) get_edit_post_link( $shown_id, 'raw' ),
				'original_url' => $is_copy ? (string) get_permalink( $post_id ) : '',
				'has_snapshot' => null !== $item['snapshot_content'],
			);
		}
		return $rows;
	}

	/**
	 * The target theme of a convert run when it is not the active theme: the
	 * converted posts use its presets and templates, so they are viewed with
	 * WordPress's theme preview (`wp_theme_preview`) until it is activated.
	 *
	 * @param array<string, mixed> $run Run.
	 */
	private static function preview_theme( array $run ): string {
		$target       = (string) ( $run['options']['target_theme'] ?? '' );
		$is_installed = '' !== $target && wp_get_theme( $target )->exists();
		$is_active    = get_stylesheet() === $target;
		$can_preview  = current_user_can( 'switch_themes' );
		return $is_installed && ! $is_active && $can_preview ? $target : '';
	}

	/**
	 * A front-end URL shown with the theme preview.
	 *
	 * @param string $url     URL ('' stays '').
	 * @param string $preview Theme ('' = none).
	 */
	private static function with_preview( string $url, string $preview ): string {
		$has_both = '' !== $url && '' !== $preview;
		return $has_both ? add_query_arg( 'wp_theme_preview', $preview, $url ) : $url;
	}

	/**
	 * Permalink, or the preview link for drafts.
	 *
	 * @param int $post_id Post ID.
	 */
	private static function view_url( int $post_id ): string {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return '';
		}
		$is_public = 'publish' === $post->post_status;
		return $is_public ? (string) get_permalink( $post ) : (string) get_preview_post_link( $post );
	}

	/**
	 * Active item ID per post (already converted).
	 *
	 * @param array<int, mixed> $post_ids Post IDs.
	 * @return array<int, int>
	 */
	private static function active_posts( array $post_ids ): array {
		if ( array() === $post_ids ) {
			return array();
		}
		$items  = Items::query(
			array(
				'object_type' => 'post',
				'object_ids'  => array_map( 'intval', $post_ids ),
				'limit'       => 100000,
			)
		);
		$latest = array();
		foreach ( $items as $item ) {
			$post_id = (int) $item['object_id'];
			if ( isset( $latest[ $post_id ] ) ) {
				continue;
			}
			$latest[ $post_id ] = $item;
		}
		$active = array();
		foreach ( $latest as $post_id => $item ) {
			$is_active = in_array( $item['status'], Items::ACTIVE, true );
			if ( $is_active ) {
				$active[ $post_id ] = (int) $item['id'];
			}
		}
		return $active;
	}

	/**
	 * Skipped posts as rows.
	 *
	 * @param array<int, string> $skipped Post ID → reason.
	 * @return array<int, array<string, mixed>>
	 */
	private static function skipped_rows( array $skipped ): array {
		$rows = array();
		foreach ( $skipped as $post_id => $reason ) {
			$rows[] = array(
				'post_id' => (int) $post_id,
				'title'   => html_entity_decode( get_the_title( (int) $post_id ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'message' => str_replace( ' (use --rescan)', '', $reason ),
			);
		}
		return $rows;
	}

	/**
	 * Batch result with titles.
	 *
	 * @param array<string, mixed> $result ItemActions result.
	 * @return array<string, mixed>
	 */
	private static function batch_result( array $result ): array {
		$result['rows'] = array_map(
			static fn( array $row ): array => $row + array( 'title' => html_entity_decode( get_the_title( (int) $row['post_id'] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ),
			(array) $result['rows']
		);
		return $result;
	}

	/**
	 * Log entry for the live log.
	 *
	 * @param array<string, mixed> $entry Log row.
	 * @return array<string, mixed>
	 */
	public static function log_row( array $entry ): array {
		return array(
			'id'          => (int) $entry['id'],
			'created_at'  => (string) $entry['created_at'],
			'level'       => (string) $entry['level'],
			'action'      => (string) $entry['action'],
			'object_type' => (string) ( $entry['object_type'] ?? '' ),
			'object_id'   => (int) ( $entry['object_id'] ?? 0 ),
			'details'     => (string) ( $entry['details'] ?? '' ),
		);
	}

	/**
	 * 404 error.
	 */
	private static function not_found(): WP_Error {
		return new WP_Error( 'byebyebuilder_not_found', __( 'Not found.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 404 ) );
	}
}
