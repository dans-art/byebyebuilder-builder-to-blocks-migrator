<?php
/**
 * Phase B of Remove Dependency: theme switch, builder deactivation, shortcode self-check.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Finalise;

use ByeByeBuilder\Convert\ConvertRun;
use ByeByeBuilder\Data\Items;
use ByeByeBuilder\Data\Runs;
use ByeByeBuilder\Detect\Detector;
use ByeByeBuilder\Freeze\Freezer;
use ByeByeBuilder\Jobs\SteppedRun;
use ByeByeBuilder\Log\Logger;
use ByeByeBuilder\Scan\Environment;
use ByeByeBuilder\Source\Avada\AvadaAdapter;

defined( 'ABSPATH' ) || exit;

/**
 * Two steps in two requests: the first switches the theme and deactivates
 * the builder plugins; the second renders converted and frozen posts and
 * looks for builder shortcodes shown as raw text. It runs in its own request
 * because the builder code is still loaded in the one that deactivated it.
 * Nothing is deleted; the previous theme is kept in the run options.
 */
final class FinaliseRun implements SteppedRun {

	/**
	 * Run type.
	 */
	public const TYPE = 'finalise';

	/**
	 * Posts rendered by the self-check.
	 */
	private const CHECK_POSTS = 20;

	/**
	 * Item statuses of posts that should render without the builder.
	 */
	private const CHECKED_STATUSES = array( 'converted', 'applied', 'frozen' );

	/**
	 * Creates a run handler.
	 *
	 * @param int                  $run_id  Run ID.
	 * @param array<string, mixed> $options Run options (theme, previous_theme, plugins).
	 */
	public function __construct(
		public readonly int $run_id,
		private readonly array $options,
	) {}

	/**
	 * What finalising would do: the theme choice and the plugins to deactivate.
	 *
	 * @return array<string, mixed>
	 */
	public static function plan(): array {
		$plugins = array_values(
			array_filter(
				Deactivation::items(),
				static fn( array $item ): bool => 'plugin' === $item['type']
			)
		);
		$current = wp_get_theme();
		return array(
			'current_theme' => array(
				'stylesheet' => get_stylesheet(),
				'name'       => (string) $current->get( 'Name' ),
				'is_builder' => '' !== Environment::builder_theme(),
			),
			'target_theme'  => self::target_theme(),
			'plugins'       => $plugins,
			'warnings'      => array(
				__( 'The builder theme becomes inactive, and so does its child theme. Customizer and theme-option settings do not carry over.', 'byebyebuilder-builder-to-blocks-migrator' ),
				__( 'Classic widget areas may not appear in a block theme.', 'byebyebuilder-builder-to-blocks-migrator' ),
				__( 'Classic menus may need to be assigned again. Block themes fall back to them through the Navigation block.', 'byebyebuilder-builder-to-blocks-migrator' ),
				__( 'Until the cleanup runs, you can switch back under Appearance → Themes.', 'byebyebuilder-builder-to-blocks-migrator' ),
			),
		);
	}

	/**
	 * Theme chosen in the wizard's theme step (the newest convert run), else the default target theme.
	 */
	public static function target_theme(): string {
		$latest = Runs::latest( 'convert' );
		$chosen = (string) ( ( (array) ( $latest['options'] ?? array() ) )['target_theme'] ?? '' );
		if ( '' !== $chosen && null === self::theme_error( $chosen ) ) {
			return $chosen;
		}
		return Environment::default_target_theme();
	}

	/**
	 * Why a theme cannot be the target, null when it can.
	 *
	 * @param string $stylesheet Theme stylesheet.
	 */
	public static function theme_error( string $stylesheet ): ?string {
		$theme = wp_get_theme( $stylesheet );
		if ( ! $theme->exists() ) {
			/* translators: %s: theme stylesheet. */
			return sprintf( __( 'Theme "%s" is not installed.', 'byebyebuilder-builder-to-blocks-migrator' ), $stylesheet );
		}
		$is_builder = Environment::is_theme_of( $theme, Environment::LINKED_THEMES );
		if ( $is_builder ) {
			/* translators: %s: theme name. */
			return sprintf( __( '%s is made for a page builder. Choose another theme.', 'byebyebuilder-builder-to-blocks-migrator' ), (string) $theme->get( 'Name' ) );
		}
		if ( ! Environment::is_theme_allowed( $theme ) ) {
			/* translators: %s: theme name. */
			return sprintf( __( '%s is not enabled for this site. A network administrator can enable it in Network Admin → Themes.', 'byebyebuilder-builder-to-blocks-migrator' ), (string) $theme->get( 'Name' ) );
		}
		return null;
	}

	/**
	 * Validates the request and creates the run.
	 *
	 * @param string             $theme   Theme to activate ('' keeps the current theme).
	 * @param array<int, string> $plugins Plugin item IDs from Deactivation::items() to deactivate.
	 * @return int|\WP_Error Run ID.
	 */
	public static function start( string $theme, array $plugins ) {
		$switches = '' !== $theme && get_stylesheet() !== $theme;
		if ( $switches ) {
			$error = self::theme_error( $theme );
			if ( null !== $error ) {
				return new \WP_Error( 'byebyebuilder_theme', $error, array( 'status' => 400 ) );
			}
			if ( ! current_user_can( 'switch_themes' ) ) {
				return new \WP_Error( 'byebyebuilder_forbidden', __( 'You are not allowed to switch themes.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 403 ) );
			}
		}
		$has_plugins = array() !== $plugins;
		if ( $has_plugins && ! current_user_can( 'activate_plugins' ) ) {
			return new \WP_Error( 'byebyebuilder_forbidden', __( 'You are not allowed to deactivate plugins.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 403 ) );
		}
		if ( ! $switches && ! $has_plugins ) {
			return new \WP_Error( 'byebyebuilder_nothing', __( 'Choose a theme to switch to or plugins to deactivate.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 400 ) );
		}
		$running = Runs::active( ConvertRun::LOCKING_TYPES );
		if ( null !== $running ) {
			/* translators: %d: run ID. */
			return new \WP_Error( 'byebyebuilder_busy', sprintf( __( 'Run %d is still in progress. Wait for it to finish.', 'byebyebuilder-builder-to-blocks-migrator' ), (int) $running['id'] ), array( 'status' => 409 ) );
		}
		return Runs::start(
			self::TYPE,
			array(
				'theme'          => $switches ? $theme : '',
				'previous_theme' => get_stylesheet(),
				'plugins'        => array_values( array_map( 'strval', $plugins ) ),
			),
			array(
				'wp_version' => (string) get_bloginfo( 'version' ),
				'builders'   => ( new Detector() )->builders(),
			)
		);
	}

	/**
	 * One step: 'switch' first, then 'check' (each in its own request).
	 *
	 * @param array<string, mixed> $counts Progress counts.
	 * @param float                $budget Seconds (unused: each step is short).
	 * @return array{counts: array<string, mixed>, finished: bool}
	 */
	public function step( array $counts, float $budget ): array {
		unset( $budget );
		$stage = (string) ( $counts['stage'] ?? 'switch' );
		if ( 'switch' === $stage ) {
			$counts           = $this->switch_and_deactivate( $counts );
			$counts['stage']  = 'check';
			$counts['offset'] = 1;
			Runs::progress( $this->run_id, $counts );
			return array(
				'counts'   => $counts,
				'finished' => false,
			);
		}
		$counts['raw_shortcodes'] = self::self_check();
		$counts['offset']         = 2;
		Runs::progress( $this->run_id, $counts );
		return array(
			'counts'   => $counts,
			'finished' => true,
		);
	}

	/**
	 * Closes the run.
	 *
	 * @param array<string, mixed> $counts Counts.
	 */
	public function finish( array $counts ): void {
		unset( $counts['stage'], $counts['offset'] );
		$errors = (array) ( $counts['errors'] ?? array() );
		Runs::finish( $this->run_id, array() === $errors ? 'done' : 'failed', $counts );
	}

	/**
	 * Switches the theme, then deactivates the plugins.
	 *
	 * @param array<string, mixed> $counts Counts.
	 * @return array<string, mixed>
	 */
	private function switch_and_deactivate( array $counts ): array {
		$errors = array();
		$theme  = (string) ( $this->options['theme'] ?? '' );
		if ( '' !== $theme ) {
			$error = self::theme_error( $theme );
			if ( null === $error ) {
				$previous = get_stylesheet();
				switch_theme( $theme );
				Logger::change(
					'theme.switch',
					array(
						'run_id'  => $this->run_id,
						'details' => array(
							'from' => $previous,
							'to'   => $theme,
						),
					)
				);
				$counts['theme'] = $theme;
			} else {
				$errors[] = $error;
			}
		}
		$plugins = array_values( array_map( 'strval', (array) ( $this->options['plugins'] ?? array() ) ) );
		if ( array() !== $plugins ) {
			$result                = Deactivation::run( $plugins );
			$counts['deactivated'] = $result['done'];
			$errors                = array_merge( $errors, $result['errors'] );
		}
		$counts['errors'] = $errors;
		return $counts;
	}

	/**
	 * Renders up to 20 converted and frozen posts in post context and lists the
	 * ones that show builder shortcodes as raw text (no HTTP requests).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function self_check(): array {
		$items = Items::query(
			array(
				'object_type' => 'post',
				'statuses'    => self::CHECKED_STATUSES,
				'limit'       => self::CHECK_POSTS * 3,
			)
		);
		$seen  = array();
		$hits  = array();
		foreach ( $items as $item ) {
			$post_id   = (int) $item['object_id'];
			$is_seen   = isset( $seen[ $post_id ] );
			$has_quota = count( $seen ) < self::CHECK_POSTS;
			if ( $is_seen || ! $has_quota ) {
				continue;
			}
			$seen[ $post_id ] = true;
			$post             = get_post( $post_id );
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			$content = (string) $post->post_content;
			$html    = AvadaAdapter::with_global_post( $post, static fn(): string => (string) apply_filters( 'the_content', $content ) );
			$is_hit  = Freezer::has_builder_shortcodes( $html ) || str_contains( $html, '[elementor' );
			if ( $is_hit ) {
				$hits[] = array(
					'post_id' => $post_id,
					'title'   => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
				);
			}
		}
		return $hits;
	}
}
