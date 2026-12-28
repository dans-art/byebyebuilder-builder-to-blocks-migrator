<?php
/**
 * WP-CLI commands that change content: convert, convert-templates, convert-theme, apply, restore, snapshots.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Cli;

use ByeByeBuilder\Convert\ConvertRun;
use ByeByeBuilder\Data\Items;
use ByeByeBuilder\Data\Runs;
use ByeByeBuilder\Detect\Detector;
use ByeByeBuilder\Jobs\JobRunner;
use ByeByeBuilder\Log\Logger;
use ByeByeBuilder\Patterns\PatternConverter;
use ByeByeBuilder\Scan\Environment;
use ByeByeBuilder\Theme\ThemeConverter;
use ByeByeBuilder\Theme\TemplatePlan;
use ByeByeBuilder\Write\ItemActions;
use WP_CLI;
use WP_CLI\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Same services and safety gates as the wizard. Exit codes: 0 success,
 * 1 error, 2 finished with warnings (partial, skipped or failed posts).
 */
final class WriteCommands {

	/**
	 * Cache notice shown after every write run.
	 */
	private const CACHE_NOTICE = 'Clear your page cache and CDN cache so visitors see the converted pages.';

	/**
	 * Registers the commands under both roots.
	 */
	public static function register(): void {
		$commands = new self();
		foreach ( array( 'byebyebuilder', 'bbb' ) as $root ) {
			WP_CLI::add_command( $root . ' convert', array( $commands, 'convert' ) );
			WP_CLI::add_command( $root . ' convert-templates', array( $commands, 'convert_templates' ) );
			WP_CLI::add_command( $root . ' convert-theme', array( $commands, 'convert_theme' ) );
			WP_CLI::add_command( $root . ' apply', array( $commands, 'apply' ) );
			WP_CLI::add_command( $root . ' restore', array( $commands, 'restore' ) );
			WP_CLI::add_command( $root . ' snapshots', array( $commands, 'snapshots' ) );
		}
	}

	/**
	 * Converts builder posts to blocks.
	 *
	 * Converts saved templates to patterns first, then each post. Posts need a
	 * fresh scan (`wp byebyebuilder scan`) unless --rescan is given.
	 *
	 * ## OPTIONS
	 *
	 * --mode=<mode>
	 * : overwrite (snapshot, then replace the content) or copy (draft "{title} (Blocks)").
	 * ---
	 * options:
	 *   - overwrite
	 *   - copy
	 * ---
	 *
	 * [--post__in=<ids>]
	 * : Comma-separated post IDs.
	 *
	 * [--post_type=<types>]
	 * : Comma-separated post types.
	 *
	 * [--status=<statuses>]
	 * : Comma-separated post statuses.
	 *
	 * [--builder=<builder>]
	 * : avada or elementor.
	 *
	 * [--custom-css=<mode>]
	 * : migrate (block custom CSS, WP 7.0+) or report.
	 * ---
	 * default: migrate
	 * options:
	 *   - migrate
	 *   - report
	 * ---
	 *
	 * [--target-theme=<stylesheet>]
	 * : Theme whose presets are matched (default: the core default theme).
	 *
	 * [--target-wp=<version>]
	 * : Convert for this WordPress version (testing).
	 *
	 * [--batch-size=<number>]
	 * : Posts per background action with --async.
	 * ---
	 * default: 25
	 * ---
	 *
	 * [--rescan]
	 * : Scan the selected posts right before converting.
	 *
	 * [--dry-run]
	 * : Convert without writing anything; prints what would happen.
	 *
	 * [--content-only]
	 * : Only convert the selected posts: no patterns from saved templates and no
	 * theme templates (header, footer). Patterns from earlier runs are still
	 * used.
	 *
	 * [--download-fonts]
	 * : Download Google Fonts the site uses and the target theme does not offer,
	 * once, and store them in the Font Library. Without it only font files
	 * the builder keeps on the site are used.
	 *
	 * [--async]
	 * : Queue the run in Action Scheduler instead of running it now.
	 *
	 * [--yes]
	 * : Do not ask for confirmation.
	 *
	 * ## EXAMPLES
	 *
	 *     wp byebyebuilder convert --mode=copy --post__in=12,14 --user=admin
	 *     wp byebyebuilder convert --mode=overwrite --post_type=page --rescan --yes --user=admin
	 *     wp byebyebuilder convert --mode=copy --post__in=12 --rescan --content-only --user=admin
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function convert( array $args, array $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- WP-CLI signature.
		$this->require_user();
		try {
			$options = ConvertRun::normalize(
				array(
					'mode'           => $assoc_args['mode'] ?? '',
					'custom_css'     => $assoc_args['custom-css'] ?? 'migrate',
					'target_theme'   => $assoc_args['target-theme'] ?? '',
					'target_wp'      => $assoc_args['target-wp'] ?? '',
					'post__in'       => self::csv( $assoc_args['post__in'] ?? '' ),
					'post_type'      => self::csv( $assoc_args['post_type'] ?? '' ),
					'status'         => self::csv( $assoc_args['status'] ?? '' ),
					'builder'        => $assoc_args['builder'] ?? '',
					'rescan'         => Utils\get_flag_value( $assoc_args, 'rescan', false ),
					'dry_run'        => Utils\get_flag_value( $assoc_args, 'dry-run', false ),
					'download_fonts' => Utils\get_flag_value( $assoc_args, 'download-fonts', false ),
					'site_parts'     => ! Utils\get_flag_value( $assoc_args, 'content-only', false ),
				)
			);
		} catch ( \InvalidArgumentException $error ) {
			WP_CLI::error( $error->getMessage() );
		}
		$dry_run   = (bool) $options['dry_run'];
		$selection = ( new ConvertRun( 0, $options ) )->select();
		$posts     = $selection['posts'];
		WP_CLI::log( sprintf( 'Scan %d: %d posts to convert, %d skipped. Mode: %s. Target theme: %s.', $selection['scan_run'], count( $posts ), count( $selection['skipped'] ), $options['mode'], $options['target_theme'] ) );
		if ( array() === $posts ) {
			$this->print_skipped( $selection['skipped'] );
			WP_CLI::warning( 'Nothing to convert.' );
			WP_CLI::halt( array() !== $selection['skipped'] ? 2 : 0 );
		}
		if ( ! $dry_run ) {
			$question = 'overwrite' === $options['mode'] ? 'Overwrite %d posts (snapshots are kept for restore)?' : 'Create a block copy of %d posts?';
			WP_CLI::confirm( sprintf( $question, count( $posts ) ), $assoc_args );
		}
		$async = (bool) Utils\get_flag_value( $assoc_args, 'async', false );
		if ( $async ) {
			$this->queue( $options, $posts, max( 1, (int) ( $assoc_args['batch-size'] ?? 25 ) ) );
			return;
		}
		$this->run_now( $options, $posts, $selection['skipped'] );
	}

	/**
	 * Runs a conversion synchronously.
	 *
	 * @param array<string, mixed> $options Options.
	 * @param array<int, int>      $posts   Post IDs.
	 * @param array<int, string>   $skipped Skipped post ID → reason.
	 */
	private function run_now( array $options, array $posts, array $skipped ): void {
		$dry_run = (bool) $options['dry_run'];
		try {
			$run = $dry_run ? new ConvertRun( 0, $options ) : ConvertRun::start( $options );
		} catch ( \RuntimeException $error ) {
			WP_CLI::error( $error->getMessage() );
		}
		$patterns = array(
			'created' => 0,
			'failed'  => 0,
		);
		$theme    = array(
			'created' => 0,
			'skipped' => 0,
			'failed'  => 0,
			'notes'   => array(),
		);
		$run->prepare( $posts );
		$fonts = $run->fonts( $posts );
		while ( ! $fonts['finished'] ) {
			$fonts = $run->fonts( $posts, $fonts );
		}
		if ( array() !== $fonts['installed'] ) {
			WP_CLI::log( sprintf( 'Fonts added to the theme: %s.', implode( ', ', $fonts['installed'] ) ) );
		}
		foreach ( $fonts['notes'] as $note ) {
			WP_CLI::log( '  ' . $note );
		}
		if ( ! $run->converts_site_parts() ) {
			WP_CLI::log( 'Content only: patterns and theme templates are left out.' );
		} else {
			$patterns = $run->patterns();
			if ( $patterns['created'] + $patterns['failed'] > 0 ) {
				WP_CLI::log( sprintf( 'Patterns: %d created, %d failed.', $patterns['created'], $patterns['failed'] ) );
			}
			$theme = $run->theme();
			$this->print_theme( $theme, $dry_run );
		}
		$bar    = Utils\make_progress_bar( $dry_run ? 'Converting (dry run)' : 'Converting', count( $posts ) );
		$rows   = array();
		$totals = array(
			'fonts'    => $fonts,
			'patterns' => $patterns,
			'theme'    => $theme,
		);
		foreach ( $posts as $post_id ) {
			$outcome = $run->convert_post( $post_id );
			$status  = $outcome['status'];

			$totals['posts'][ $status ] = ( $totals['posts'][ $status ] ?? 0 ) + 1;
			foreach ( $outcome['counts'] as $result => $count ) {
				$totals['elements'][ $result ] = ( $totals['elements'][ $result ] ?? 0 ) + $count;
			}
			$rows[] = array(
				'post'     => $post_id,
				'title'    => html_entity_decode( get_the_title( $post_id ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'status'   => $status,
				'elements' => self::counts_line( $outcome['counts'] ),
				'item'     => $outcome['item_id'] > 0 ? $outcome['item_id'] : '',
				'message'  => $outcome['message'],
			);
			if ( ! $dry_run ) {
				Runs::progress( $run->run_id, $totals );
			}
			$bar->tick();
		}
		$bar->finish();
		foreach ( $skipped as $post_id => $reason ) {
			$rows[]                     = array(
				'post'     => $post_id,
				'title'    => html_entity_decode( get_the_title( $post_id ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'status'   => 'skipped',
				'elements' => '',
				'item'     => '',
				'message'  => $reason,
			);
			$totals['posts']['skipped'] = ( $totals['posts']['skipped'] ?? 0 ) + 1;
		}
		Utils\format_items( 'table', $rows, array( 'post', 'title', 'status', 'elements', 'item', 'message' ) );
		if ( ! $dry_run ) {
			$run->finish( $totals );
		}
		$this->summary( $dry_run ? 'Dry run' : sprintf( 'Run %d', $run->run_id ), (array) ( $totals['posts'] ?? array() ), ! $dry_run );
	}

	/**
	 * Queues the run in Action Scheduler.
	 *
	 * @param array<string, mixed> $options    Options.
	 * @param array<int, int>      $posts      Post IDs.
	 * @param int                  $batch_size Posts per action.
	 */
	private function queue( array $options, array $posts, int $batch_size ): void {
		if ( ! JobRunner::is_available() ) {
			WP_CLI::error( 'Action Scheduler is not available.' );
		}
		try {
			$run_id = JobRunner::queue_convert( $options, $posts, $batch_size );
		} catch ( \RuntimeException $error ) {
			WP_CLI::error( $error->getMessage() );
		}
		WP_CLI::success( sprintf( 'Run %d queued (%d posts). Progress: wp byebyebuilder log --run=%d', $run_id, count( $posts ), $run_id ) );
	}

	/**
	 * Converts saved templates and global elements to patterns.
	 *
	 * ## OPTIONS
	 *
	 * [--builder=<builder>]
	 * : avada or elementor.
	 *
	 * [--target-theme=<stylesheet>]
	 * : Theme whose presets are matched.
	 *
	 * [--custom-css=<mode>]
	 * : migrate or report.
	 * ---
	 * default: migrate
	 * ---
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function convert_templates( array $args, array $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- WP-CLI signature.
		$this->require_user();
		$theme   = (string) ( $assoc_args['target-theme'] ?? '' );
		$theme   = '' !== $theme ? $theme : Environment::default_target_theme();
		$builder = (string) ( $assoc_args['builder'] ?? '' );
		$css     = 'report' !== ( $assoc_args['custom-css'] ?? 'migrate' );
		$active  = Runs::active( ConvertRun::LOCKING_TYPES );
		if ( null !== $active ) {
			WP_CLI::error( sprintf( 'Run %d (%s) is still running.', (int) $active['id'], (string) $active['type'] ) );
		}
		$run_id  = Runs::start(
			'templates',
			array(
				'builder'      => $builder,
				'target_theme' => $theme,
			),
			array()
		);
		$created = 0;
		$failed  = 0;
		foreach ( ( new Detector() )->adapters() as $id => $adapter ) {
			if ( '' !== $builder && $builder !== $id ) {
				continue;
			}
			$result   = ( new PatternConverter( $adapter, $run_id, $theme, $css ) )->convert_all();
			$created += $result['created'];
			$failed  += $result['failed'];
		}
		Runs::finish(
			$run_id,
			'done',
			array(
				'created' => $created,
				'failed'  => $failed,
			)
		);
		$items = Items::for_run( $run_id, 'source_template' );
		$rows  = array_map(
			static fn( array $item ): array => array(
				'source'  => $item['object_id'],
				'title'   => html_entity_decode( get_the_title( $item['object_id'] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'pattern' => $item['target_id'] > 0 ? $item['target_id'] : '',
				'synced'  => ! empty( $item['report']['synced'] ) ? 'yes' : 'no',
				'status'  => $item['status'],
				'error'   => (string) ( $item['error'] ?? '' ),
			),
			$items
		);
		if ( array() !== $rows ) {
			Utils\format_items( 'table', $rows, array( 'source', 'title', 'pattern', 'synced', 'status', 'error' ) );
		}
		WP_CLI::success( sprintf( 'Run %d: %d patterns created, %d failed (templates converted earlier are kept).', $run_id, $created, $failed ) );
		WP_CLI::halt( $failed > 0 ? 2 : 0 );
	}

	/**
	 * Converts Theme Builder parts / Avada Layouts into templates and template
	 * parts of the target theme.
	 *
	 * Templates and parts that already exist for the theme are kept. Created
	 * ones are restored (deleted) with `wp byebyebuilder restore --run=<id>`.
	 *
	 * ## OPTIONS
	 *
	 * --target-theme=<stylesheet>
	 * : Block theme that gets the templates.
	 *
	 * [--builder=<builder>]
	 * : avada or elementor.
	 *
	 * [--custom-css=<mode>]
	 * : migrate or report.
	 * ---
	 * default: migrate
	 * ---
	 *
	 * [--target-wp=<version>]
	 * : Convert for this WordPress version (testing).
	 *
	 * [--dry-run]
	 * : Print the plan (parts, templates, lost conditions) without writing.
	 *
	 * [--yes]
	 * : Do not ask for confirmation.
	 *
	 * ## EXAMPLES
	 *
	 *     wp byebyebuilder convert-theme --target-theme=twentytwentyfive --dry-run --user=admin
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function convert_theme( array $args, array $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- WP-CLI signature.
		$this->require_user();
		$theme       = (string) ( $assoc_args['target-theme'] ?? '' );
		$builder     = (string) ( $assoc_args['builder'] ?? '' );
		$css         = 'report' !== ( $assoc_args['custom-css'] ?? 'migrate' );
		$target_wp   = (string) ( $assoc_args['target-wp'] ?? '' );
		$dry_run     = (bool) Utils\get_flag_value( $assoc_args, 'dry-run', false );
		$is_block    = wp_get_theme( $theme )->exists() && wp_get_theme( $theme )->is_block_theme();
		$adapters    = array_filter(
			( new Detector() )->adapters(),
			static fn( string $id ): bool => '' === $builder || $builder === $id,
			ARRAY_FILTER_USE_KEY
		);
		$no_adapters = array() === $adapters;
		if ( ! $is_block ) {
			WP_CLI::error( sprintf( '"%s" is not an installed block theme.', $theme ) );
		}
		if ( $no_adapters ) {
			WP_CLI::error( 'No supported builder is active.' );
		}
		$preview = new ThemeConverter( $adapters, 0, $theme, $css, PatternConverter::existing_map(), '' !== $target_wp ? $target_wp : null );
		$plan    = $preview->plan();
		$built   = $preview->build( $plan );
		// Saved templates that posts use go along (ThemeConverter::convert_all()): shown and counted here too.
		$carried = $preview->carried_templates( array_keys( $built['templates'] ) );
		$this->print_plan( $plan, $built, $carried );
		$nothing = array() === $plan->parts && array() === $plan->templates && array() === $carried;
		if ( $dry_run || $nothing ) {
			WP_CLI::success( $nothing ? 'No Theme Builder parts or Layouts found.' : 'Dry run: nothing was written.' );
			return;
		}
		WP_CLI::confirm( sprintf( 'Create %d template parts and %d templates for %s?', count( $plan->parts ), count( $plan->templates ) + count( $carried ), $theme ), $assoc_args );
		$active = Runs::active( ConvertRun::LOCKING_TYPES );
		if ( null !== $active ) {
			WP_CLI::error( sprintf( 'Run %d (%s) is still running.', (int) $active['id'], (string) $active['type'] ) );
		}
		$run_id    = Runs::start(
			'theme',
			array(
				'builder'      => $builder,
				'target_theme' => $theme,
			),
			array()
		);
		$converter = new ThemeConverter( $adapters, $run_id, $theme, $css, PatternConverter::existing_map(), '' !== $target_wp ? $target_wp : null );
		$counts    = $converter->convert_all();
		Runs::finish( $run_id, 'done', array( 'theme' => $counts ) );
		$this->print_theme( $counts, false );
		WP_CLI::success( sprintf( 'Run %d finished. Undo with: wp byebyebuilder restore --run=%d', $run_id, $run_id ) );
		WP_CLI::halt( $counts['failed'] > 0 ? 2 : 0 );
	}

	/**
	 * Prints planned template parts and templates.
	 *
	 * @param TemplatePlan                                                                                      $plan  Plan.
	 * @param array{parts: array<string, array<string, mixed>>, templates: array<string, array<string, mixed>>} $built   Built markup.
	 * @param array<int, array<string, mixed>>                                                                  $carried Saved templates that go along.
	 */
	private function print_plan( TemplatePlan $plan, array $built, array $carried = array() ): void {
		$parts = array();
		foreach ( $built['parts'] as $slug => $part ) {
			$parts[] = array(
				'part'   => $slug,
				'area'   => $part['area'],
				'source' => sprintf( '%d %s', $part['source'], $part['title'] ),
				'errors' => implode( '; ', array_slice( (array) $part['errors'], 0, 2 ) ),
			);
		}
		if ( array() !== $parts ) {
			Utils\format_items( 'table', $parts, array( 'part', 'area', 'source', 'errors' ) );
		}
		$templates = array();
		foreach ( $built['templates'] as $slug => $template ) {
			$planned     = $plan->templates[ $slug ];
			$templates[] = array(
				'template'  => $slug,
				'header'    => '' !== $planned['header'] ? $planned['header'] : '–',
				'footer'    => '' !== $planned['footer'] ? $planned['footer'] : '–',
				'body'      => null !== $planned['body'] ? (string) $planned['body']->id : ( '' !== $template['base'] ? 'theme ' . $template['base'] : '' ),
				'title_bar' => null !== $planned['title_bar'] ? (string) $planned['title_bar']->id : '',
				'errors'    => implode( '; ', array_slice( (array) $template['errors'], 0, 2 ) ),
			);
		}
		foreach ( $carried as $template ) {
			$templates[] = array(
				'template'  => (string) $template['slug'],
				'header'    => '–',
				'footer'    => '–',
				'body'      => sprintf( 'saved template %d', (int) $template['source'] ),
				'title_bar' => '',
				'errors'    => '',
			);
		}
		if ( array() !== $templates ) {
			Utils\format_items( 'table', $templates, array( 'template', 'header', 'footer', 'body', 'title_bar', 'errors' ) );
		}
		foreach ( $plan->notes as $note ) {
			WP_CLI::log( '  Note: ' . $note );
		}
	}

	/**
	 * Prints the theme stage result.
	 *
	 * @param array{created: int, skipped: int, failed: int, notes: array<int, string>} $counts  Counts.
	 * @param bool                                                                      $dry_run Dry run.
	 */
	private function print_theme( array $counts, bool $dry_run ): void {
		$total = $counts['created'] + $counts['skipped'] + $counts['failed'];
		if ( 0 === $total && array() === $counts['notes'] ) {
			return;
		}
		$verb = $dry_run ? 'would be created' : 'created';
		WP_CLI::log( sprintf( 'Theme templates: %d %s, %d kept, %d failed.', $counts['created'], $verb, $counts['skipped'], $counts['failed'] ) );
		foreach ( $counts['notes'] as $note ) {
			WP_CLI::log( '  ' . $note );
		}
	}

	/**
	 * Applies reviewed block copies to their originals and trashes the copies.
	 *
	 * ## OPTIONS
	 *
	 * [--post__in=<ids>]
	 * : Original post IDs.
	 *
	 * [--all]
	 * : Every copy that was not applied or restored yet.
	 *
	 * [--yes]
	 * : Do not ask for confirmation.
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function apply( array $args, array $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- WP-CLI signature.
		$this->require_user();
		$items = $this->select_items( $assoc_args, array( 'copied' ) );
		if ( array() === $items ) {
			WP_CLI::error( 'No block copies to apply.' );
		}
		WP_CLI::confirm( sprintf( 'Apply %d copies to their originals (snapshots are kept)?', count( $items ) ), $assoc_args );
		try {
			$result = ItemActions::apply( $items );
		} catch ( \RuntimeException $error ) {
			WP_CLI::error( $error->getMessage() );
		}
		Utils\format_items( 'table', $result['rows'], array( 'post_id', 'status', 'message' ) );
		$this->summary( sprintf( 'Run %d', $result['run_id'] ), $result['counts'], true );
	}

	/**
	 * Restores posts from their snapshots (or removes block copies).
	 *
	 * Restoring a whole run also deletes the templates, template parts and
	 * patterns it created, if they were not edited (and, for patterns, no
	 * remaining post references them).
	 *
	 * ## OPTIONS
	 *
	 * [--post__in=<ids>]
	 * : Post IDs.
	 *
	 * [--run=<id>]
	 * : Every post, template and pattern of a convert or convert-theme run.
	 *
	 * [--force]
	 * : Also restore posts edited after conversion (those edits are lost).
	 *
	 * [--yes]
	 * : Do not ask for confirmation.
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function restore( array $args, array $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- WP-CLI signature.
		$this->require_user();
		$force    = (bool) Utils\get_flag_value( $assoc_args, 'force', false );
		$from_run = (int) ( $assoc_args['run'] ?? 0 );
		$items    = $this->select_items( $assoc_args, Items::RESTORABLE );
		$created  = ItemActions::run_created( $from_run );
		if ( array() === $items && array() === $created ) {
			WP_CLI::error( 'Nothing to restore.' );
		}
		$amounts = ItemActions::created_counts( $created );
		$extra   = array();
		if ( $amounts['templates'] > 0 ) {
			$extra[] = sprintf( '%d templates, template parts and navigation menus', $amounts['templates'] );
		}
		if ( $amounts['patterns'] > 0 ) {
			$extra[] = sprintf( '%d patterns', $amounts['patterns'] );
		}
		$question = array() !== $extra ? sprintf( 'Restore %d posts and remove up to %s?', count( $items ), implode( ' and ', $extra ) ) : sprintf( 'Restore %d posts?', count( $items ) );
		WP_CLI::confirm( $question, $assoc_args );
		try {
			$result = ItemActions::restore( $items, $created, $from_run, $force );
		} catch ( \RuntimeException $error ) {
			WP_CLI::error( $error->getMessage() );
		}
		$rows = array_map(
			static function ( array $row ): array {
				if ( 'conflict' === $row['status'] ) {
					$row['status']  = 'skipped';
					$row['message'] = $row['message'] . ' Use --force.';
				}
				return $row;
			},
			$result['rows']
		);
		if ( array() !== $rows ) {
			Utils\format_items( 'table', $rows, array( 'post_id', 'status', 'message' ) );
		}
		$counts = $result['counts'];
		if ( $amounts['templates'] > 0 ) {
			WP_CLI::log( sprintf( 'Templates, template parts and navigation menus: %d removed, %d kept (edited or still used).', (int) ( $counts['templates_removed'] ?? 0 ), (int) ( $counts['templates_kept'] ?? 0 ) ) );
		}
		if ( $amounts['patterns'] > 0 ) {
			WP_CLI::log( sprintf( 'Patterns: %d removed, %d kept (edited or still referenced).', (int) ( $counts['patterns_removed'] ?? 0 ), (int) ( $counts['patterns_kept'] ?? 0 ) ) );
		}
		foreach ( $result['kept'] as $object_id => $reason ) {
			WP_CLI::log( sprintf( '  kept %d: %s', $object_id, $reason ) );
		}
		$counts['skipped'] = ( $counts['skipped'] ?? 0 ) + ( $counts['conflict'] ?? 0 );
		$counts['removed'] = (int) ( $counts['templates_removed'] ?? 0 ) + (int) ( $counts['patterns_removed'] ?? 0 );
		$counts['kept']    = count( $result['kept'] );
		$counts            = array_filter( array_intersect_key( $counts, array_flip( array( 'restored', 'removed', 'kept', 'skipped', 'failed' ) ) ) );
		$this->summary( sprintf( 'Run %d', $result['run_id'] ), $counts, true );
	}

	/**
	 * Lists or purges snapshots.
	 *
	 * ## OPTIONS
	 *
	 * [<action>]
	 * : list or purge.
	 * ---
	 * default: list
	 * options:
	 *   - list
	 *   - purge
	 * ---
	 *
	 * [--run=<id>]
	 * : Only this run.
	 *
	 * [--all]
	 * : Purge every snapshot.
	 *
	 * [--format=<format>]
	 * : table, json or csv.
	 * ---
	 * default: table
	 * ---
	 *
	 * [--yes]
	 * : Do not ask for confirmation.
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function snapshots( array $args, array $assoc_args ): void {
		$this->require_user();
		$action = $args[0] ?? 'list';
		$run_id = (int) ( $assoc_args['run'] ?? 0 );
		$items  = array_filter(
			Items::query(
				array(
					'run_id'      => $run_id,
					'object_type' => 'post',
					'limit'       => 100000,
				)
			),
			static fn( array $item ): bool => null !== $item['snapshot_content']
		);
		if ( 'purge' === $action ) {
			$all = Utils\get_flag_value( $assoc_args, 'all', false );
			if ( 0 === $run_id && ! $all ) {
				WP_CLI::error( 'Give --run=<id> or --all.' );
			}
			WP_CLI::confirm( sprintf( 'Purge %d snapshots? Posts can no longer be restored from them.', count( $items ) ), $assoc_args );
			$purged = Items::purge_snapshots( array_column( $items, 'id' ) );
			foreach ( $items as $item ) {
				Logger::change(
					'snapshot.purge',
					array(
						'run_id'      => $item['run_id'],
						'item_id'     => $item['id'],
						'object_type' => 'post',
						'object_id'   => $item['object_id'],
					)
				);
			}
			WP_CLI::success( sprintf( 'Purged %d snapshots.', $purged ) );
			return;
		}
		$rows = array_map(
			static fn( array $item ): array => array(
				'item'     => $item['id'],
				'run'      => $item['run_id'],
				'post'     => $item['object_id'],
				'title'    => html_entity_decode( get_the_title( $item['object_id'] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'status'   => $item['status'],
				'bytes'    => strlen( (string) $item['snapshot_content'] ),
				'modified' => $item['snapshot_modified_gmt'],
			),
			array_values( $items )
		);
		Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array( 'item', 'run', 'post', 'title', 'status', 'bytes', 'modified' ) );
	}

	/**
	 * Latest item per post with one of the statuses, from --post__in, --run or --all.
	 *
	 * @param array<string, string> $assoc_args Options.
	 * @param array<int, string>    $statuses   Statuses.
	 * @return array<int, array<string, mixed>>
	 */
	private function select_items( array $assoc_args, array $statuses ): array {
		$ids    = array_map( 'intval', self::csv( $assoc_args['post__in'] ?? '' ) );
		$run_id = (int) ( $assoc_args['run'] ?? 0 );
		$all    = Utils\get_flag_value( $assoc_args, 'all', false );
		if ( array() === $ids && 0 === $run_id && ! $all ) {
			WP_CLI::error( 'Give --post__in=<ids>, --run=<id> or --all.' );
		}
		return ItemActions::select( $ids, $run_id, $statuses );
	}

	/**
	 * Prints skipped posts.
	 *
	 * @param array<int, string> $skipped Post ID → reason.
	 */
	private function print_skipped( array $skipped ): void {
		foreach ( $skipped as $post_id => $reason ) {
			WP_CLI::log( sprintf( '  %d: %s', $post_id, $reason ) );
		}
	}

	/**
	 * Final line, cache notice and exit code 2 on warnings.
	 *
	 * @param string             $label        Run label.
	 * @param array<string, int> $counts       Status → count.
	 * @param bool               $cache_notice Show the cache notice.
	 */
	private function summary( string $label, array $counts, bool $cache_notice ): void {
		$parts = array();
		foreach ( $counts as $status => $count ) {
			$parts[] = $count . ' ' . $status;
		}
		$line         = sprintf( '%s finished: %s.', $label, array() !== $parts ? implode( ', ', $parts ) : 'nothing done' );
		$has_warnings = ( $counts['failed'] ?? 0 ) + ( $counts['skipped'] ?? 0 ) + ( $counts['partial'] ?? 0 ) + ( $counts['kept'] ?? 0 ) > 0;
		if ( $cache_notice ) {
			WP_CLI::log( self::CACHE_NOTICE );
		}
		if ( $has_warnings ) {
			WP_CLI::warning( $line );
			WP_CLI::halt( 2 );
		}
		WP_CLI::success( $line );
	}

	/**
	 * "12 mapped, 3 html".
	 *
	 * @param array<string, int> $counts Counts.
	 */
	private static function counts_line( array $counts ): string {
		$parts = array();
		foreach ( $counts as $result => $count ) {
			$parts[] = $count . ' ' . $result;
		}
		return implode( ', ', $parts );
	}

	/**
	 * CLI runs need a user with manage_options.
	 */
	private function require_user(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			WP_CLI::error( 'Run this command as an administrator, e.g. --user=admin.' );
		}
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
}
