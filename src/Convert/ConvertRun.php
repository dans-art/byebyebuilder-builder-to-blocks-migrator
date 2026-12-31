<?php
/**
 * One convert run: patterns, then theme templates, then one post at a time.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Convert;

use ByeByeBuilder\Capabilities\Capabilities;
use ByeByeBuilder\Data\Items;
use ByeByeBuilder\Data\Runs;
use ByeByeBuilder\Detect\Detector;
use ByeByeBuilder\Fonts\FontInstaller;
use ByeByeBuilder\Fonts\GoogleFonts;
use ByeByeBuilder\Log\Logger;
use ByeByeBuilder\Patterns\PatternConverter;
use ByeByeBuilder\Scan\Environment;
use ByeByeBuilder\Scan\PostReport;
use ByeByeBuilder\Scan\Scanner;
use ByeByeBuilder\Theme\GlobalStyles;
use ByeByeBuilder\Theme\ThemeCss;
use ByeByeBuilder\Theme\Menus;
use ByeByeBuilder\Theme\ThemeConverter;
use ByeByeBuilder\Theme\ThemeFiles;
use ByeByeBuilder\Write\Writer;
use ByeByeBuilder\Types\BuilderTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Used by the CLI (synchronously) and the job runner (one action per post).
 * Holds no state between requests beyond the run row and its options.
 */
final class ConvertRun {

	/**
	 * Run types that hold the site lock (one at a time).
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
		$elementor      = $this->detector->adapter( 'elementor' );
		if ( $elementor instanceof \ByeByeBuilder\Source\Elementor\ElementorAdapter ) {
			$elementor->set_carries_class_css( $this->carries_theme_css() );
		}
		/**
		 * A convert run is handled in this request (each queued step creates
		 * its handler again). Extensions read their settings from
		 * `$options['extensions']` here, e.g. Pro's form plugin choice.
		 * `$run_id` is 0 and nothing may be written for selections and dry runs.
		 *
		 * @param int                  $run_id  Run ID (0 when nothing is written).
		 * @param array<string, mixed> $options Normalized run options, plus `extensions`.
		 */
		do_action( 'byebyebuilder_convert_run', $run_id, $options );
	}

	/**
	 * Validates and completes run options.
	 *
	 * @param array<string, mixed> $options mode, custom_css, target_theme, target_wp, post__in, post_type, status, builder, rescan, dry_run, scan_run, wizard_mode (convert or removal), site_parts (patterns and theme templates first; default on), download_fonts (missing Google Fonts; default off), theme_css (the old theme's CSS to the target theme; default on). Adds from_cli (started in WP-CLI).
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
		// Complete removal always converts the site parts: the builder goes away.
		$is_removal = 'removal' === ( $options['wizard_mode'] ?? '' );
		$site_parts = $is_removal || ! array_key_exists( 'site_parts', $options ) || ! empty( $options['site_parts'] );
		return array(
			'mode'           => $mode,
			'custom_css'     => $css,
			'target_theme'   => $theme,
			'target_wp'      => '' !== (string) ( $options['target_wp'] ?? '' ) ? (string) $options['target_wp'] : null,
			'post__in'       => array_values( array_filter( array_map( 'intval', (array) ( $options['post__in'] ?? array() ) ) ) ),
			'post_type'      => array_values( array_filter( array_map( 'strval', (array) ( $options['post_type'] ?? array() ) ) ) ),
			'status'         => array_values( array_filter( array_map( 'strval', (array) ( $options['status'] ?? array() ) ) ) ),
			'builder'        => (string) ( $options['builder'] ?? '' ),
			'rescan'         => ! empty( $options['rescan'] ),
			'dry_run'        => ! empty( $options['dry_run'] ),
			'scan_run'       => max( 0, (int) ( $options['scan_run'] ?? 0 ) ),
			'wizard_mode'    => $is_removal ? 'removal' : 'convert',
			'site_parts'     => $site_parts,
			// Nothing is fetched from other servers unless the user asks for it.
			'download_fonts' => ! empty( $options['download_fonts'] ),
			// The old theme's CSS for the converted content (default on, as before the option).
			'theme_css'      => ! array_key_exists( 'theme_css', $options ) || ! empty( $options['theme_css'] ),
			// Set here, never taken from the options: a run queued in WP-CLI
			// has no user when Action Scheduler works on it.
			'from_cli'       => defined( 'WP_CLI' ) && WP_CLI,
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
	 * Prepares what the conversion refers to before it exists: categories of
	 * builder post types that become posts.
	 *
	 * @param array<int, int> $post_ids Posts of the run.
	 */
	public function prepare( array $post_ids ): void {
		if ( ! $this->options['dry_run'] ) {
			BuilderTypes::prepare( $post_ids, $this->run_id );
		}
	}

	/**
	 * Brings the builder's fonts into the Font Library and activates them for
	 * the target theme, before anything is converted: only fonts the
	 * theme offers become presets. Repeat with the result until `finished`.
	 *
	 * @param array<int, int>      $post_ids Posts of the run.
	 * @param array<string, mixed> $progress Result of the previous step.
	 * @return array{handled: array<int, string>, installed: array<int, string>, missing: array<int, string>, notes: array<int, string>, finished: bool}
	 */
	public function fonts( array $post_ids, array $progress = array() ): array {
		$nothing     = array(
			'handled'   => array(),
			'installed' => array(),
			'missing'   => array(),
			'notes'     => array(),
			'finished'  => true,
		);
		$adapter     = $this->site_adapter();
		$theme       = wp_get_theme( (string) $this->options['target_theme'] );
		$has_library = Capabilities::for_site( $this->options['target_wp'] )->has_feature( 'font_library' );
		$can_install = null !== $adapter && $has_library && $theme->is_block_theme();
		if ( ! $can_install ) {
			return $nothing;
		}
		$google    = ! empty( $this->options['download_fonts'] ) ? new GoogleFonts() : null;
		$installer = new FontInstaller( $theme, $adapter->fonts( $post_ids ), $adapter->local_fonts(), $google, $this->run_id );
		if ( $this->options['dry_run'] ) {
			$wanted = $installer->wanted();
			if ( array() !== $wanted ) {
				$nothing['notes'][] = sprintf( 'Fonts the theme does not offer: %s.', implode( ', ', $wanted ) );
			}
			return $nothing;
		}
		return $installer->install( $progress );
	}

	/**
	 * Converts saved templates and global elements into patterns (before any page).
	 *
	 * @return array{created: int, failed: int}
	 */
	public function patterns(): array {
		$created      = 0;
		$failed       = 0;
		$map          = array();
		$is_dry_run   = (bool) $this->options['dry_run'];
		$leaves_parts = ! $this->converts_site_parts();
		if ( $is_dry_run || $leaves_parts ) {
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
	 * templates of the target theme, after the patterns and before any
	 * page. A failure here is reported and never stops the posts.
	 *
	 * @return array{created: int, skipped: int, failed: int, notes: array<int, string>}
	 */
	public function theme(): array {
		if ( ! $this->converts_site_parts() ) {
			return array(
				'created' => 0,
				'skipped' => 0,
				'failed'  => 0,
				'notes'   => array(),
			);
		}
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
			$counts          = $converter->convert_all( (bool) $this->options['dry_run'] );
			$counts['notes'] = array_merge( (array) ( $counts['notes'] ?? array() ), $this->global_styles() );
			return $counts;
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
	 * Writes the builder's breakpoints (WP 7.1+) and site styles
	 * to the target theme's global styles.
	 *
	 * @return array<int, string> Notes.
	 */
	private function global_styles(): array {
		$adapter = $this->site_adapter();
		if ( null === $adapter ) {
			return array();
		}
		$has_viewports = Capabilities::for_site( $this->options['target_wp'] )->has_feature( 'responsive_styles' );
		$breakpoints   = $has_viewports ? $adapter->breakpoints() : null;
		return GlobalStyles::apply( $breakpoints, $adapter->site_styles(), (string) $this->options['target_theme'], $this->run_id, (bool) $this->options['dry_run'] );
	}

	/**
	 * Builder whose site-wide settings the run carries over: the run's
	 * builder, else the first available one.
	 */
	private function site_adapter(): ?\ByeByeBuilder\Source\SourceAdapter {
		$adapters = $this->detector->adapters();
		$adapter  = $adapters[ (string) $this->options['builder'] ] ?? null;
		foreach ( $adapters as $candidate ) {
			$adapter = $adapter ?? ( $candidate->is_available() ? $candidate : null );
		}
		return $adapter;
	}

	/**
	 * Whether the run converts the site parts (patterns, theme templates) before
	 * the posts.
	 */
	public function converts_site_parts(): bool {
		return (bool) ( $this->options['site_parts'] ?? true );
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
			$document = $adapter->parse( $post );
			$result   = $this->converter( $adapter )->convert( $document, $post );
			if ( $this->options['dry_run'] ) {
				$status = $result->is_valid() ? 'dry_run' : 'failed';
				return self::outcome( $status, implode( '; ', array_slice( $result->errors, 0, 3 ) ), 0, $result->counts() );
			}
			/**
			 * Fires before a converted post is written, while the builder still
			 * renders it (Pro renders the original for the AI compare).
			 *
			 * @param \WP_Post                                    $post    Post.
			 * @param \ByeByeBuilder\Source\SourceAdapter          $adapter Builder adapter.
			 * @param \ByeByeBuilder\Convert\ConversionResult      $result  Conversion.
			 * @param int                                         $run_id  Convert run.
			 */
			do_action( 'byebyebuilder_before_write', $post, $adapter, $result, $this->run_id );
			$writer  = new Writer( $adapter, $this->run_id );
			$item_id = 'copy' === $this->options['mode'] ? $writer->copy( $post, $result ) : $writer->overwrite( $post, $result );
			$written = (int) ( Items::get( $item_id )['target_id'] ?? 0 );
			$hides   = ! empty( $document->page_settings['hide_title'] );
			if ( '' !== BuilderTypes::template( $post->post_type ) ) {
				$this->item_template( $post, $written > 0 ? $written : $post->ID, $writer, $item_id );
			} elseif ( $hides ) {
				$this->untitled_template( $post, $written > 0 ? $written : $post->ID, $writer, $item_id, ThemeConverter::hidden_by( $document->page_settings ) );
			}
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
	 * Assigns the converted single template of a builder post type,
	 * unless the item has a template of its own.
	 *
	 * @param \WP_Post $post       Source post.
	 * @param int      $written_id Post that holds the converted content.
	 * @param Writer   $writer     Writer.
	 * @param int      $item_id    Item ID.
	 */
	private function item_template( \WP_Post $post, int $written_id, Writer $writer, int $item_id ): void {
		$theme    = new ThemeFiles( (string) $this->options['target_theme'] );
		$template = BuilderTypes::template( $post->post_type );
		$has_own  = $theme->has_template( 'single-post-' . $post->post_name );
		if ( ! $has_own && $theme->has_template( $template ) ) {
			$writer->page_template( $written_id, $template, $item_id );
		}
	}

	/**
	 * A page that hides its title in the builder gets the target theme's
	 * custom template without the post title, unless a template of its
	 * own (page-{slug}, page-{id}, front-page) decides that or it already
	 * uses one of the theme's custom templates.
	 *
	 * @param \WP_Post           $post       Source post.
	 * @param int                $written_id Post that holds the converted content.
	 * @param Writer             $writer     Writer.
	 * @param int                $item_id    Item ID.
	 * @param array<int, string> $hidden     Blocks the page hides (post title, featured image).
	 */
	private function untitled_template( \WP_Post $post, int $written_id, Writer $writer, int $item_id, array $hidden ): void {
		$theme      = new ThemeFiles( (string) $this->options['target_theme'] );
		$customs    = $theme->custom_templates( $post->post_type );
		$current    = (string) get_post_meta( $written_id, '_wp_page_template', true );
		$is_front   = (int) get_option( 'page_on_front' ) === $post->ID && 'page' === get_option( 'show_on_front' );
		$own        = array( $post->post_type . '-' . $post->post_name, $post->post_type . '-' . $post->ID );
		$own        = $is_front ? array_merge( $own, array( 'front-page' ) ) : $own;
		$has_own    = array() !== array_filter( $own, array( $theme, 'has_template' ) );
		$has_custom = in_array( $current, $customs, true );
		$untitled   = $theme->untitled_template( $post->post_type, $hidden );
		$can_assign = $theme->is_block_theme() && null !== $untitled && ! $has_own && ! $has_custom;
		if ( $can_assign ) {
			$writer->page_template( $written_id, (string) $untitled, $item_id );
		}
	}

	/**
	 * Finishes the run with totals.
	 *
	 * @param array<string, mixed> $counts Totals.
	 * @param bool                 $failed Whether the run failed as a whole.
	 */
	public function finish( array $counts, bool $failed = false ): void {
		// Also after a failed run: the posts it wrote leave their spacing to this CSS.
		$writes_css = ! $this->options['dry_run'];
		if ( $writes_css ) {
			$notes                    = $this->theme_css();
			$counts['theme']['notes'] = array_merge( (array) ( $counts['theme']['notes'] ?? array() ), $notes );
		}
		Runs::finish( $this->run_id, $failed ? 'failed' : 'done', $counts );
	}

	/**
	 * The old (active) theme's CSS rules for classes and IDs used in the
	 * content this run wrote, added to the target theme's custom CSS.
	 *
	 * @return array<int, string> Notes.
	 */
	private function theme_css(): array {
		$old_theme = get_stylesheet();
		if ( ! $this->carries_theme_css() ) {
			return array();
		}
		try {
			$contents = array();
			foreach ( Items::for_run( $this->run_id ) as $item ) {
				$post_id = (int) ( $item['target_id'] ?? 0 ) > 0 ? (int) $item['target_id'] : (int) $item['object_id'];
				$post    = GlobalStyles::OBJECT_TYPE === $item['object_type'] ? null : get_post( $post_id );
				if ( $post instanceof \WP_Post ) {
					$contents[] = $post->post_content;
				}
			}
			$adapter   = $this->site_adapter();
			$variables = null === $adapter ? array() : $adapter->css_variables();
			$site_css  = null === $adapter ? array() : $adapter->site_css();
			$css       = ThemeCss::for_names( ThemeCss::used_names( $contents ), $old_theme, $variables, $site_css, $contents );
			$name      = (string) wp_get_theme( $old_theme )->get( 'Name' );
			$notes     = GlobalStyles::apply_css( $css, $name, (string) $this->options['target_theme'], $this->run_id );
			$scripts   = ThemeCss::theme_scripts();
			if ( array() !== $scripts ) {
				$notes[] = sprintf( 'Scripts of %s are not carried over: %s.', $name, implode( ', ', $scripts ) );
			}
			return $notes;
		} catch ( \Throwable $error ) {
			Logger::error( 'theme.css', $error, array( 'run_id' => $this->run_id ) );
			return array( 'Theme CSS: ' . $error->getMessage() );
		}
	}

	/**
	 * Whether this run carries the old theme's CSS to the target theme
	 * (site parts on and a different target theme). Dry runs answer as the
	 * real run would, so their preview matches it.
	 */
	private function carries_theme_css(): bool {
		$has_site_parts = $this->converts_site_parts();
		$changes_theme  = get_stylesheet() !== (string) $this->options['target_theme'];
		$is_chosen      = ! empty( $this->options['theme_css'] ?? true );
		return $has_site_parts && $changes_theme && $is_chosen && $this->may_edit_css();
	}

	/**
	 * Whether the user of the run may write CSS: core's `edit_css`, which also
	 * guards Additional CSS and the custom CSS of blocks (on multisite only
	 * super admins have it). WP-CLI has full access to the site anyway.
	 * Without it, custom CSS is only reported.
	 */
	public static function can_edit_css(): bool {
		$is_cli = defined( 'WP_CLI' ) && WP_CLI;
		return $is_cli || current_user_can( 'edit_css' );
	}

	/**
	 * Whether this run may write CSS: its user has `edit_css`, or it was
	 * started in WP-CLI (also when Action Scheduler works on it later).
	 */
	private function may_edit_css(): bool {
		return self::can_edit_css() || ! empty( $this->options['from_cli'] );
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
	 * Custom CSS mode.
	 */
	private function migrates_css(): bool {
		$is_chosen = 'migrate' === $this->options['custom_css'];
		return $is_chosen && $this->may_edit_css();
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
