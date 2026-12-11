<?php
/**
 * One convert run: patterns, then theme templates, then one post at a time (§9, §13).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Convert;

use ByeByeBuilder\Capabilities\Capabilities;
use ByeByeBuilder\Data\Items;
use ByeByeBuilder\Data\Runs;
use ByeByeBuilder\Detect\Detector;
use ByeByeBuilder\Log\Logger;
use ByeByeBuilder\Patterns\PatternConverter;
use ByeByeBuilder\Scan\Environment;
use ByeByeBuilder\Scan\PostReport;
use ByeByeBuilder\Scan\Scanner;
use ByeByeBuilder\Theme\Menus;
use ByeByeBuilder\Theme\ThemeConverter;
use ByeByeBuilder\Write\Writer;

defined( 'ABSPATH' ) || exit;

/**
 * Used by the CLI (synchronously) and the job runner (one action per post).
 * Holds no state between requests beyond the run row and its options.
 */
final class ConvertRun {

	/**
	 * Run types that hold the site lock (one at a time, §13).
	 */
	public const LOCKING_TYPES = array( 'convert', 'theme', 'apply', 'restore', 'freeze', 'finalise', 'cleanup' );

	/**
	 * Scan statuses that may be converted.
	 */
	private const CONVERTIBLE = array( PostReport::READY, PostReport::PARTIAL, PostReport::HAS_FORM, PostReport::NEEDS_BUILDER );

	/**
	 * Converters per builder (reused across posts of one request).
	 *
	 * @var array<string, Converter>
	 */
	private array $converters = array();

	/**
	 * Pattern map for this run.
	 *
	 * @var array<int, int>|null
	 */
	private ?array $patterns = null;

	/**
	 * Menu service.
	 *
	 * @var Menus|null
	 */
	private ?Menus $menus = null;

	/**
	 * Detector.
	 *
	 * @var Detector
	 */
	private readonly Detector $detector;

	/**
	 * Creates the run handler.
	 *
	 * @param int                  $run_id  Run ID.
	 * @param array<string, mixed> $options Normalized options (see normalize()).
	 */
	public function __construct( public readonly int $run_id, public readonly array $options ) {
		$this->detector = new Detector();
	}

	/**
	 * Validates and completes run options.
	 *
	 * @param array<string, mixed> $options mode, custom_css, target_theme, target_wp, post__in, post_type, status, builder, rescan, dry_run, scan_run, wizard_mode (convert or removal, D59).
	 * @return array<string, mixed>
	 * @throws \InvalidArgumentException On invalid options.
	 */
	public static function normalize( array $options ): array {
		$mode = (string) ( $options['mode'] ?? '' );
		if ( ! in_array( $mode, array( 'overwrite', 'copy' ), true ) ) {
			throw new \InvalidArgumentException( 'mode must be overwrite or copy.' );
		}
		$css = (string) ( $options['custom_css'] ?? 'migrate' );
		if ( ! in_array( $css, array( 'migrate', 'report' ), true ) ) {
			throw new \InvalidArgumentException( 'custom_css must be migrate or report.' );
		}
		$theme = (string) ( $options['target_theme'] ?? '' );
		$theme = '' !== $theme ? $theme : Environment::default_target_theme();
		if ( ! wp_get_theme( $theme )->exists() ) {
			throw new \InvalidArgumentException( sprintf( 'Theme "%s" is not installed.', esc_html( $theme ) ) );
		}
		return array(
			'mode'         => $mode,
			'custom_css'   => $css,
			'target_theme' => $theme,
			'target_wp'    => '' !== (string) ( $options['target_wp'] ?? '' ) ? (string) $options['target_wp'] : null,
			'post__in'     => array_values( array_filter( array_map( 'intval', (array) ( $options['post__in'] ?? array() ) ) ) ),
			'post_type'    => array_values( array_filter( array_map( 'strval', (array) ( $options['post_type'] ?? array() ) ) ) ),
			'status'       => array_values( array_filter( array_map( 'strval', (array) ( $options['status'] ?? array() ) ) ) ),
			'builder'      => (string) ( $options['builder'] ?? '' ),
			'rescan'       => ! empty( $options['rescan'] ),
			'dry_run'      => ! empty( $options['dry_run'] ),
			'scan_run'     => max( 0, (int) ( $options['scan_run'] ?? 0 ) ),
			'wizard_mode'  => 'removal' === ( $options['wizard_mode'] ?? '' ) ? 'removal' : 'convert',
		);
	}

	/**
	 * Creates the run row, unless another locking run is alive.
	 *
	 * @param array<string, mixed> $options Normalized options.
	 * @throws \RuntimeException When another run holds the lock.
	 */
	public static function start( array $options ): self {
		$active = Runs::active( self::LOCKING_TYPES );
		if ( null !== $active ) {
			throw new \RuntimeException( sprintf( 'Run %d (%s) is still running.', (int) $active['id'], esc_html( (string) $active['type'] ) ) );
		}
		$caps   = Capabilities::for_site( $options['target_wp'] );
		$env    = Environment::collect( $caps, new Detector(), (string) $options['target_theme'] );
		$run_id = Runs::start( 'convert', $options, $env );
		return new self( $run_id, $options );
	}

	/**
	 * Posts to convert from a fresh scan (or a new scan with rescan), and the ones skipped.
	 *
	 * @return array{posts: array<int, int>, skipped: array<int, string>, scan_run: int}
	 * @throws \RuntimeException When there is no scan.
	 */
	public function select(): array {
		$scan_run = $this->scan_run();
		$items    = Items::for_run( $scan_run, 'post' );
		$posts    = array();
		$skipped  = array();
		foreach ( $items as $item ) {
			$post_id = (int) $item['object_id'];
			$report  = (array) $item['report'];
			if ( ! $this->matches( $post_id, $report ) ) {
				continue;
			}
			$post     = get_post( $post_id );
			$is_fresh = $post instanceof \WP_Post && $post->post_modified_gmt === $item['snapshot_modified_gmt'];
			$status   = (string) ( $report['status'] ?? '' );
			if ( ! $is_fresh ) {
				$skipped[ $post_id ] = 'skipped – edited since the scan (use --rescan)';
				continue;
			}
			if ( ! in_array( $status, self::CONVERTIBLE, true ) ) {
				$skipped[ $post_id ] = 'skipped – scan status ' . $status;
				continue;
			}
			$posts[] = $post_id;
		}
		$missing = array_diff( $this->options['post__in'], $posts, array_keys( $skipped ) );
		foreach ( $missing as $post_id ) {
			$active              = Items::latest( 'post', (int) $post_id, Items::ACTIVE );
			$skipped[ $post_id ] = null !== $active
				? sprintf( 'skipped – already converted (item %d); restore it first', (int) $active['id'] )
				: 'skipped – not in the scan (use --rescan)';
		}
		return array(
			'posts'    => $posts,
			'skipped'  => $skipped,
			'scan_run' => $scan_run,
		);
	}

	/**
	 * Scan run to convert from.
	 *
	 * @throws \RuntimeException When there is no scan.
	 */
	private function scan_run(): int {
		if ( $this->options['rescan'] ) {
			$scanner = new Scanner( $this->detector );
			return $scanner->run(
				array(
					'post_type'    => $this->options['post_type'],
					'status'       => $this->options['status'],
					'builder'      => $this->options['builder'],
					'post__in'     => $this->options['post__in'],
					'target_theme' => $this->options['target_theme'],
					'target_wp'    => $this->options['target_wp'],
				)
			);
		}
		$given = (int) ( $this->options['scan_run'] ?? 0 );
		if ( $given > 0 ) {
			$run     = Runs::get( $given );
			$is_scan = null !== $run && 'scan' === $run['type'] && 'done' === $run['status'];
			if ( ! $is_scan ) {
				throw new \RuntimeException( sprintf( 'Run %d is not a finished scan.', $given ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Integer.
			}
			return $given;
		}
		$latest = Runs::latest( 'scan' );
		if ( null === $latest ) {
			throw new \RuntimeException( 'No scan found. Run a scan first, or convert with --rescan.' );
		}
		return (int) $latest['id'];
	}

	/**
	 * Whether a scanned post matches the run's selection.
	 *
	 * @param int                  $post_id Post ID.
	 * @param array<string, mixed> $report  Scan report.
	 */
	private function matches( int $post_id, array $report ): bool {
		$options    = $this->options;
		$by_id      = array() === $options['post__in'] || in_array( $post_id, $options['post__in'], true );
		$by_type    = array() === $options['post_type'] || in_array( (string) ( $report['post_type'] ?? '' ), $options['post_type'], true );
		$by_status  = array() === $options['status'] || in_array( (string) ( $report['post_status'] ?? '' ), $options['status'], true );
		$by_builder = '' === $options['builder'] || ( $report['builder'] ?? '' ) === $options['builder'];
		return $by_id && $by_type && $by_status && $by_builder;
	}

	/**
	 * Converts saved templates and global elements into patterns (before any page).
	 *
	 * @return array{created: int, failed: int}
	 */
	public function patterns(): array {
		$created = 0;
		$failed  = 0;
		$map     = array();
		if ( $this->options['dry_run'] ) {
			$this->patterns = PatternConverter::existing_map();
			return array(
				'created' => 0,
				'failed'  => 0,
			);
		}
		foreach ( $this->detector->adapters() as $adapter ) {
			$converter = new PatternConverter( $adapter, $this->run_id, (string) $this->options['target_theme'], $this->migrates_css() );
			$result    = $converter->convert_all();
			$map       = $map + $result['map'];
			$created  += $result['created'];
			$failed   += $result['failed'];
		}
		$this->patterns = $map;
		return array(
			'created' => $created,
			'failed'  => $failed,
		);
	}

	/**
	 * Converts Theme Builder parts and Avada Layouts into template parts and
	 * templates of the target theme (D50), after the patterns and before any
	 * page. A failure here is reported and never stops the posts.
	 *
	 * @return array{created: int, skipped: int, failed: int, notes: array<int, string>}
	 */
	public function theme(): array {
		$patterns  = $this->patterns ?? PatternConverter::existing_map();
		$converter = new ThemeConverter(
			$this->detector->adapters(),
			$this->run_id,
			(string) $this->options['target_theme'],
			$this->migrates_css(),
			$patterns,
			$this->options['target_wp']
		);
		try {
			return $converter->convert_all( (bool) $this->options['dry_run'] );
		} catch ( \Throwable $error ) {
			Logger::error( 'theme.convert', $error, array( 'run_id' => $this->run_id ) );
			return array(
				'created' => 0,
				'skipped' => 0,
				'failed'  => 1,
				'notes'   => array( 'Theme templates: ' . $error->getMessage() ),
			);
		} finally {
			wp_cache_flush_runtime();
		}
	}

	/**
	 * Converts and writes one post.
	 *
	 * @param int $post_id Post ID.
	 * @return array{status: string, message: string, item_id: int, counts: array<string, int>}
	 */
	public function convert_post( int $post_id ): array {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return self::outcome( 'skipped', 'skipped – post not found' );
		}
		$blocker = Writer::blocker( $post );
		if ( null !== $blocker ) {
			return $this->skip( $post_id, $blocker );
		}
		$detected = $this->detector->detect( $post, '' !== $this->options['builder'] ? $this->options['builder'] : null );
		if ( null === $detected ) {
			return $this->skip( $post_id, 'skipped – no builder content' );
		}
		$adapter = $detected[0];
		try {
			$result = $this->converter( $adapter )->convert( $adapter->parse( $post ), $post );
			if ( $this->options['dry_run'] ) {
				$status = $result->is_valid() ? 'dry_run' : 'failed';
				return self::outcome( $status, implode( '; ', array_slice( $result->errors, 0, 3 ) ), 0, $result->counts() );
			}
			$writer  = new Writer( $adapter, $this->run_id );
			$item_id = 'copy' === $this->options['mode'] ? $writer->copy( $post, $result ) : $writer->overwrite( $post, $result );
		} catch ( \Throwable $error ) {
			Logger::error(
				'post.convert',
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
		$counts  = $result->counts();
		$partial = ( $counts['html'] ?? 0 ) + ( $counts['degraded'] ?? 0 ) + ( $counts['placeholder'] ?? 0 ) + ( $counts['omitted'] ?? 0 );
		return self::outcome( $partial > 0 ? 'partial' : 'converted', '', $item_id, $counts );
	}

	/**
	 * Finishes the run with totals.
	 *
	 * @param array<string, mixed> $counts Totals.
	 * @param bool                 $failed Whether the run failed as a whole.
	 */
	public function finish( array $counts, bool $failed = false ): void {
		Runs::finish( $this->run_id, $failed ? 'failed' : 'done', $counts );
	}

	/**
	 * Converter for an adapter.
	 *
	 * @param \ByeByeBuilder\Source\SourceAdapter $adapter Adapter.
	 */
	private function converter( \ByeByeBuilder\Source\SourceAdapter $adapter ): Converter {
		$id = $adapter->id();
		if ( ! isset( $this->converters[ $id ] ) ) {
			$patterns                = $this->patterns ?? PatternConverter::existing_map();
			$this->converters[ $id ] = Converter::create( $adapter, (string) $this->options['target_theme'], $this->migrates_css(), $patterns, $this->options['target_wp'], $this->menus() );
		}
		return $this->converters[ $id ];
	}

	/**
	 * Menu service shared by this request's converters (writes nothing in dry runs).
	 */
	private function menus(): Menus {
		$this->menus ??= new Menus( $this->run_id, ! $this->options['dry_run'] );
		return $this->menus;
	}

	/**
	 * Custom CSS mode (D48).
	 */
	private function migrates_css(): bool {
		return 'migrate' === $this->options['custom_css'];
	}

	/**
	 * Records a skipped post.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $reason  Reason.
	 * @return array{status: string, message: string, item_id: int, counts: array<string, int>}
	 */
	private function skip( int $post_id, string $reason ): array {
		if ( ! $this->options['dry_run'] ) {
			Items::add( $this->run_id, 'post', $post_id, 'skipped', array(), array( 'error' => $reason ) );
		}
		Logger::debug(
			'post.skip',
			array(
				'run_id'      => $this->run_id,
				'object_type' => 'post',
				'object_id'   => $post_id,
				'details'     => array( 'reason' => $reason ),
			)
		);
		return self::outcome( 'skipped', $reason );
	}

	/**
	 * Outcome array.
	 *
	 * @param string             $status  Status.
	 * @param string             $message Message.
	 * @param int                $item_id Item ID.
	 * @param array<string, int> $counts  Element counts.
	 * @return array{status: string, message: string, item_id: int, counts: array<string, int>}
	 */
	private static function outcome( string $status, string $message, int $item_id = 0, array $counts = array() ): array {
		return array(
			'status'  => $status,
			'message' => $message,
			'item_id' => $item_id,
			'counts'  => $counts,
		);
	}
}
