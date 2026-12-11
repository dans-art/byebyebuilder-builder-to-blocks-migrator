<?php
/**
 * WP-CLI commands (§12).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Cli;

use ByeByeBuilder\Capabilities\Capabilities;
use ByeByeBuilder\Data\Items;
use ByeByeBuilder\Data\Json;
use ByeByeBuilder\Data\Runs;
use ByeByeBuilder\Detect\Detector;
use ByeByeBuilder\Log\Logger;
use ByeByeBuilder\Scan\Environment;
use ByeByeBuilder\Scan\ReportExporter;
use ByeByeBuilder\Scan\Scanner;
use WP_CLI;
use WP_CLI\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Converts Avada and Elementor content into core blocks.
 */
final class Command {

	/**
	 * Registers `wp byebyebuilder` and the `wp bbb` alias.
	 */
	public static function register(): void {
		WP_CLI::add_command( 'byebyebuilder', self::class );
		WP_CLI::add_command( 'bbb', self::class );
		WriteCommands::register();
		CleanupCommands::register();
		RemovalCommands::register();
	}

	/**
	 * Shows builders, versions, capabilities and the last scan's counts per status.
	 *
	 * ## OPTIONS
	 *
	 * [--target-wp=<version>]
	 * : Show capabilities as if running this WordPress version.
	 *
	 * [--format=<format>]
	 * : table or json.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 * ---
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function status( array $args, array $assoc_args ): void {
		$this->require_user();
		$caps     = Capabilities::for_site( $assoc_args['target-wp'] ?? null );
		$detector = new Detector();
		$last     = Runs::latest( 'scan' );
		$status   = array(
			'wordpress'    => get_bloginfo( 'version' ),
			'php'          => PHP_VERSION,
			'builders'     => $detector->builders(),
			'capabilities' => $caps->to_array(),
			'multilingual' => Environment::multilingual(),
			'last_scan'    => null !== $last ? array(
				'run'      => $last['id'],
				'finished' => $last['finished_at'],
				'statuses' => $last['counts']['statuses'] ?? array(),
			) : null,
		);
		if ( 'json' === ( $assoc_args['format'] ?? 'table' ) ) {
			WP_CLI::line( Json::encode( $status ) );
			return;
		}
		WP_CLI::line( sprintf( 'WordPress %s (markup target %s) · PHP %s', $status['wordpress'], $caps->effective_version(), $status['php'] ) );
		$rows = array();
		foreach ( $status['builders'] as $builder ) {
			$rows[] = array(
				'builder'   => $builder['label'],
				'installed' => $builder['installed'] ? 'yes' : 'no',
				'active'    => $builder['active'] ? 'yes' : 'no',
				'version'   => self::version_label( $builder ),
				'supported' => self::supported_label( $builder['supported'] ),
			);
		}
		Utils\format_items( 'table', $rows, array( 'builder', 'installed', 'active', 'version', 'supported' ) );
		$caps_rows = array();
		foreach ( $status['capabilities']['blocks'] as $name => $has ) {
			$caps_rows[] = array(
				'capability' => $name,
				'since'      => Capabilities::since( 'block:' . $name ),
				'available'  => $has ? 'yes' : 'no',
			);
		}
		foreach ( $status['capabilities']['features'] as $name => $has ) {
			$caps_rows[] = array(
				'capability' => $name,
				'since'      => Capabilities::since( 'feature:' . $name ),
				'available'  => $has ? 'yes' : 'no',
			);
		}
		Utils\format_items( 'table', $caps_rows, array( 'capability', 'since', 'available' ) );
		if ( array() !== $status['multilingual'] ) {
			WP_CLI::warning( 'Multilingual plugin active: ' . implode( ', ', $status['multilingual'] ) . '. See the scan report.' );
		}
		if ( null === $last ) {
			WP_CLI::line( 'No scan yet. Run: wp byebyebuilder scan' );
			return;
		}
		WP_CLI::line( sprintf( 'Last scan: run %d, finished %s UTC', $last['id'], $last['finished_at'] ) );
		foreach ( (array) ( $last['counts']['statuses'] ?? array() ) as $name => $count ) {
			WP_CLI::line( sprintf( '  %-14s %d', $name, $count ) );
		}
	}

	/**
	 * Scans builder content (read-only) and stores the report.
	 *
	 * ## OPTIONS
	 *
	 * [--post_type=<types>]
	 * : Comma-separated post types. Default: all public post types.
	 *
	 * [--status=<statuses>]
	 * : Comma-separated post statuses. Default: publish,draft,pending,private,future.
	 *
	 * [--builder=<builder>]
	 * : avada or elementor.
	 *
	 * [--post__in=<ids>]
	 * : Comma-separated post IDs.
	 *
	 * [--target-theme=<stylesheet>]
	 * : Theme used for preset matching later. Default: the WordPress default theme.
	 *
	 * [--target-wp=<version>]
	 * : Plan for an older WordPress feature set (e.g. 6.6).
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function scan( array $args, array $assoc_args ): void {
		$this->require_user();
		$theme         = (string) ( $assoc_args['target-theme'] ?? '' );
		$theme_given   = '' !== $theme;
		$theme_missing = $theme_given && ! wp_get_theme( $theme )->exists();
		if ( $theme_missing ) {
			WP_CLI::error( sprintf( 'Theme "%s" is not installed.', $theme ) );
		}
		$scanner  = new Scanner();
		$options  = array(
			'post_type'    => self::csv( $assoc_args['post_type'] ?? '' ),
			'status'       => self::csv( $assoc_args['status'] ?? '' ),
			'builder'      => $assoc_args['builder'] ?? '',
			'post__in'     => self::csv( $assoc_args['post__in'] ?? '' ),
			'target_theme' => $theme,
			'target_wp'    => $assoc_args['target-wp'] ?? '',
		);
		$bar      = null;
		$progress = static function ( int $done, int $total ) use ( &$bar ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- Progress callback signature.
			if ( null === $bar ) {
				$bar = Utils\make_progress_bar( 'Scanning', $total );
			}
			$bar->tick();
		};
		try {
			$run_id = $scanner->run( $options, $progress );
		} catch ( \Throwable $error ) {
			WP_CLI::error( sprintf( 'Scan failed: %s (details: wp byebyebuilder log --level=error)', $error->getMessage() ) );
		}
		if ( null !== $bar ) {
			$bar->finish();
		}
		$run = (array) Runs::get( $run_id );
		WP_CLI::success( sprintf( 'Scan %d finished: %d builder posts (%s).', $run_id, (int) ( $run['counts']['posts'] ?? 0 ), self::status_line( (array) ( $run['counts']['statuses'] ?? array() ) ) ) );
		WP_CLI::line( 'Report: wp byebyebuilder report' );
		$broken = array_filter( (array) ( $run['report']['globals'] ?? array() ), static fn( array $item ): bool => '' !== ( $item['error'] ?? '' ) );
		foreach ( $broken as $item ) {
			WP_CLI::warning( sprintf( 'Template %d (%s) could not be read: %s', $item['id'], $item['title'], $item['error'] ) );
		}
		$post_errors = ! empty( $run['counts']['statuses']['error'] );
		$has_errors  = $post_errors || array() !== $broken;
		if ( $has_errors ) {
			WP_CLI::halt( 2 );
		}
	}

	/**
	 * Prints or exports a scan report.
	 *
	 * ## OPTIONS
	 *
	 * [--run=<id>]
	 * : Scan run ID. Default: the latest scan.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 * ---
	 *
	 * [--output=<file>]
	 * : Write to a file instead of the terminal.
	 *
	 * [--details=<post_id>]
	 * : Show the full report of one post.
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function report( array $args, array $assoc_args ): void {
		$this->require_user();
		$run = ReportExporter::load( isset( $assoc_args['run'] ) ? (int) $assoc_args['run'] : null );
		if ( null === $run ) {
			WP_CLI::error( 'No finished scan found. Run: wp byebyebuilder scan' );
		}
		$format = $assoc_args['format'] ?? 'table';
		$output = $assoc_args['output'] ?? '';
		if ( isset( $assoc_args['details'] ) ) {
			$this->details( (int) $run['id'], (int) $assoc_args['details'] );
			return;
		}
		if ( 'json' === $format ) {
			$this->write( $output, Json::encode( ReportExporter::document( $run ) ) . "\n" );
			return;
		}
		if ( 'csv' === $format ) {
			$stream = fopen( 'php://temp', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-memory stream for fputcsv().
			ReportExporter::write_csv( $run, $stream );
			rewind( $stream );
			$this->write( $output, (string) stream_get_contents( $stream ) );
			fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- In-memory stream.
			return;
		}
		$this->print_table( $run );
	}

	/**
	 * Shows, exports or clears the change log (D57).
	 *
	 * ## OPTIONS
	 *
	 * [<action>]
	 * : list (default) or clear.
	 *
	 * [--run=<id>]
	 * : Only entries of this run.
	 *
	 * [--level=<level>]
	 * : info, warning, error or debug.
	 *
	 * [--action=<action>]
	 * : e.g. run.start, post.update.
	 *
	 * [--object=<object>]
	 * : Object as type:id, e.g. post:42.
	 *
	 * [--limit=<number>]
	 * : Maximum entries.
	 * ---
	 * default: 200
	 * ---
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - count
	 * ---
	 *
	 * [--yes]
	 * : Confirm clear.
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function log( array $args, array $assoc_args ): void {
		$this->require_user();
		$action = $args[0] ?? 'list';
		if ( 'clear' === $action ) {
			WP_CLI::confirm( 'Delete the whole ByeByeBuilder change log?', $assoc_args );
			$count = Logger::clear();
			WP_CLI::success( sprintf( 'Deleted %d log entries.', $count ) );
			return;
		}
		[ $object_type, $object_id ] = array_pad( explode( ':', (string) ( $assoc_args['object'] ?? '' ), 2 ), 2, '' );
		$entries                     = Logger::query(
			array(
				'run_id'      => $assoc_args['run'] ?? '',
				'level'       => $assoc_args['level'] ?? '',
				'action'      => $assoc_args['action'] ?? '',
				'object_type' => $object_type,
				'object_id'   => $object_id,
				'limit'       => (int) ( $assoc_args['limit'] ?? 200 ),
			)
		);
		Utils\format_items( $assoc_args['format'] ?? 'table', $entries, array( 'id', 'created_at', 'run_id', 'level', 'action', 'object_type', 'object_id', 'details' ) );
	}

	/**
	 * Prints the table report plus the summary notices.
	 *
	 * @param array<string, mixed> $run Run.
	 */
	private function print_table( array $run ): void {
		$report = (array) $run['report'];
		$env    = (array) $run['environment'];
		WP_CLI::line( sprintf( 'Scan %d · %s UTC · WordPress %s (markup target %s) · target theme %s', $run['id'], $run['finished_at'], $env['wp_version'] ?? '', $env['capabilities']['effective_version'] ?? '', $env['target_theme']['stylesheet'] ?? '' ) );
		Utils\format_items( 'table', ReportExporter::post_rows( (int) $run['id'] ), array( 'id', 'title', 'post_type', 'builder', 'status', 'mapped', 'degraded', 'html', 'placeholder', 'dropped', 'needs_js' ) );

		WP_CLI::line( "\nSite-wide summary (by uses):" );
		Utils\format_items( 'table', ReportExporter::element_rows( $run ), array( 'builder', 'element', 'uses', 'posts', 'result', 'blocks', 'needs_js' ) );

		if ( ! empty( $report['needs_js'] ) ) {
			WP_CLI::warning( sprintf( '%d fallback elements need JavaScript and will not work after conversion (needs JS – will not work).', $report['needs_js'] ) );
		}
		if ( ! empty( $report['forms'] ) ) {
			WP_CLI::warning( sprintf( '%d forms will be replaced by a placeholder; their definitions are exported as JSON at conversion.', $report['forms'] ) );
		}
		foreach ( (array) ( $report['upgrade']['gains'] ?? array() ) as $version => $gain ) {
			$elements = array();
			foreach ( (array) ( $gain['elements'] ?? array() ) as $block => $count ) {
				$elements[] = $count . ' × ' . $block;
			}
			WP_CLI::line(
				sprintf(
					'Info: WordPress %s would convert %d more elements to native blocks%s and keep %d more settings. You are running %s.',
					$version,
					array_sum( (array) ( $gain['elements'] ?? array() ) ),
					array() !== $elements ? ' (' . implode( ', ', $elements ) . ')' : '',
					(int) ( $gain['settings'] ?? 0 ),
					$report['upgrade']['current'] ?? ''
				)
			);
		}
		$shortcodes = (array) ( $report['shortcodes'] ?? array() );
		if ( array() !== $shortcodes ) {
			WP_CLI::line( "\nKept shortcodes (left as written):" );
			foreach ( $shortcodes as $shortcode ) {
				$line = sprintf( '  [%s] × %d in %d posts – %s', $shortcode['tag'], $shortcode['count'], $shortcode['posts'], $shortcode['registered'] ? ( '' !== $shortcode['owner'] ? $shortcode['owner'] : 'registered' ) : 'not registered' );
				if ( $shortcode['registered'] ) {
					WP_CLI::line( $line );
				} else {
					WP_CLI::warning( sprintf( '[%s] is not registered by any active plugin and will show as raw text.', $shortcode['tag'] ) );
				}
			}
		}
		$globals = (array) ( $report['globals'] ?? array() );
		if ( array() !== $globals ) {
			WP_CLI::line( "\nGlobal items:" );
			$rows = array_map(
				static fn( array $item ): array => array_merge(
					$item,
					array(
						'templates' => implode( ', ', (array) ( $item['templates'] ?? array() ) ),
						'lost'      => implode( '; ', (array) ( $item['lost'] ?? array() ) ),
					)
				),
				$globals
			);
			Utils\format_items( 'table', $rows, array( 'id', 'title', 'post_type', 'kind', 'becomes', 'templates', 'lost', 'referenced', 'nodes', 'error' ) );
		}
		$code = (array) ( $report['custom_code'] ?? array() );
		if ( array() !== $code ) {
			WP_CLI::warning( sprintf( '%d Elementor Pro Custom Code snippets stop loading after cleanup. Copy them first (wp byebyebuilder report --format=json).', count( $code ) ) );
		}
		$multilingual = (array) ( $env['multilingual'] ?? array() );
		if ( array() !== $multilingual ) {
			WP_CLI::warning( implode( ', ', $multilingual ) . ' is active. TranslatePress matches translations by string, so some may need re-translating after conversion. WPML/Polylang translations are separate posts and are converted on their own.' );
		}
		WP_CLI::line( $report['viewport_note'] ?? '' );
	}

	/**
	 * Prints one post's full report.
	 *
	 * @param int $run_id  Run ID.
	 * @param int $post_id Post ID.
	 */
	private function details( int $run_id, int $post_id ): void {
		foreach ( Items::for_run( $run_id, 'post' ) as $item ) {
			if ( $item['object_id'] === $post_id ) {
				WP_CLI::line( (string) wp_json_encode( $item['report'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
				return;
			}
		}
		WP_CLI::error( sprintf( 'Post %d is not in scan %d.', $post_id, $run_id ) );
	}

	/**
	 * Writes to a file or STDOUT.
	 *
	 * @param string $file    File path or ''.
	 * @param string $content Content.
	 */
	private function write( string $file, string $content ): void {
		if ( '' === $file ) {
			WP_CLI::out( $content );
			return;
		}
		$written = file_put_contents( $file, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- CLI export to a user-chosen path.
		if ( false === $written ) {
			WP_CLI::error( sprintf( 'Could not write %s.', $file ) );
		}
		WP_CLI::success( sprintf( 'Wrote %s (%d bytes).', $file, $written ) );
	}

	/**
	 * CLI runs need a user with manage_options (§12).
	 */
	private function require_user(): void {
		$can_manage = current_user_can( 'manage_options' );
		if ( ! $can_manage ) {
			WP_CLI::error( 'Run this command as an administrator, e.g. --user=admin.' );
		}
	}

	/**
	 * "4.4.2 (Pro 4.4.2)" or "4.4.2 (Pro 4.4.2, inactive)".
	 *
	 * @param array<string, mixed> $builder Builder entry from Detector::builders().
	 */
	private static function version_label( array $builder ): string {
		$label       = (string) $builder['version'];
		$pro_version = $builder['pro_version'] ?? null;
		if ( null === $pro_version ) {
			return $label;
		}
		$pro_state = ! empty( $builder['pro_active'] ) ? '' : ', inactive';
		return sprintf( '%s (Pro %s%s)', $label, $pro_version, $pro_state );
	}

	/**
	 * Supported column: – when not installed.
	 *
	 * @param bool|null $supported Version check result.
	 */
	private static function supported_label( ?bool $supported ): string {
		if ( null === $supported ) {
			return '–';
		}
		return $supported ? 'yes' : 'Error: builder version not supported';
	}

	/**
	 * Splits a comma-separated option.
	 *
	 * @param string $value Option value.
	 * @return array<int, string>
	 */
	private static function csv( string $value ): array {
		return array_values( array_filter( array_map( 'trim', explode( ',', $value ) ) ) );
	}

	/**
	 * "3 ready, 2 partial".
	 *
	 * @param array<string, int> $statuses Status counts.
	 */
	private static function status_line( array $statuses ): string {
		$parts = array();
		foreach ( $statuses as $name => $count ) {
			$parts[] = $count . ' ' . $name;
		}
		return array() !== $parts ? implode( ', ', $parts ) : 'none';
	}
}
