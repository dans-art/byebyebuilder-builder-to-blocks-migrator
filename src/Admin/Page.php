<?php
/**
 * Tools → ByeByeBuilder and the plugin-row link (§9 Admin UI rules, D25).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Admin;

use ByeByeBuilder\Convert\ConvertRun;
use ByeByeBuilder\Data\Runs;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the mount point for the wizard and loads its script. The app uses
 * core components; the stylesheet loaded with it is DataViews' own plus the
 * small layout stylesheet (D25, §9 Loading).
 */
final class Page {

	/**
	 * Menu slug.
	 */
	public const SLUG = 'byebyebuilder';

	/**
	 * Script handle.
	 */
	private const HANDLE = 'byebyebuilder-wizard';

	/**
	 * Per-site user option: newest convert run the user was told about.
	 */
	public const SEEN_OPTION = 'byebyebuilder_seen_run';

	/**
	 * Hook suffix of the page.
	 *
	 * @var string
	 */
	private static string $hook = '';

	/**
	 * Plugin main file.
	 *
	 * @var string
	 */
	private static string $plugin_file = '';

	/**
	 * Registers hooks.
	 *
	 * @param string $plugin_file Absolute path of byebyebuilder.php.
	 */
	public static function register( string $plugin_file ): void {
		self::$plugin_file = $plugin_file;
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'admin_notices', array( self::class, 'finished_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( $plugin_file ), array( self::class, 'action_links' ) );
	}

	/**
	 * Adds the Tools page.
	 */
	public static function menu(): void {
		$hook       = add_management_page(
			__( 'ByeByeBuilder', 'byebyebuilder' ),
			__( 'ByeByeBuilder', 'byebyebuilder' ),
			'manage_options',
			self::SLUG,
			array( self::class, 'render' )
		);
		self::$hook = false !== $hook ? $hook : '';
	}

	/**
	 * Page markup: core admin wrapper plus the app root. The welcome screen
	 * (D62) is rendered here already, so it shows before the script loads;
	 * the app takes it over with the same markup.
	 */
	public static function render(): void {
		$logo         = plugin_dir_url( self::$plugin_file ) . 'assets/images/logo.svg';
		$show_welcome = self::shows_welcome();
		$wrap_class   = $show_welcome ? 'wrap byebyebuilder-wrap byebyebuilder-welcome-active' : 'wrap byebyebuilder-wrap';
		echo '<div class="' . esc_attr( $wrap_class ) . '">';
		echo '<h1 class="wp-heading-inline byebyebuilder-logo"><img src="' . esc_url( $logo ) . '" alt="' . esc_attr__( 'ByeByeBuilder', 'byebyebuilder' ) . '" width="240" height="43"></h1>';
		echo '<hr class="wp-header-end">';
		echo '<div id="byebyebuilder-app" data-start="' . esc_attr( $show_welcome ? 'welcome' : 'status' ) . '">';
		if ( $show_welcome ) {
			self::welcome( $logo );
		} else {
			echo '<p>' . esc_html__( 'Loading…', 'byebyebuilder' ) . '</p>';
		}
		echo '</div>';
		echo '<noscript><div class="notice notice-error"><p>' . esc_html__( 'The ByeByeBuilder wizard needs JavaScript.', 'byebyebuilder' ) . '</p></div></noscript>';
		echo '</div>';
	}

	/**
	 * Whether the app opens on the welcome screen: no run in progress and none opened by link (D62).
	 */
	private static function shows_welcome(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: which run to show.
		$opens_run = isset( $_GET['run'] ) && absint( wp_unslash( $_GET['run'] ) ) > 0;
		$active    = Runs::active( ConvertRun::LOCKING_TYPES );
		$is_busy   = null !== $active && 'convert' === $active['type'];
		return ! $opens_run && ! $is_busy;
	}

	/**
	 * Welcome markup; must match steps/Welcome.js.
	 *
	 * @param string $logo Logo URL.
	 */
	private static function welcome( string $logo ): void {
		echo '<div class="byebyebuilder-welcome">';
		echo '<img src="' . esc_url( $logo ) . '" alt="" width="360" height="64">';
		echo '<h2 class="byebyebuilder-welcome__title">' . esc_html__( 'Let’s make a change', 'byebyebuilder' ) . '</h2>';
		echo '<button type="button" class="components-button is-primary is-next-40px-default-size" disabled>' . esc_html__( 'Continue', 'byebyebuilder' ) . '</button>';
		echo '</div>';
	}

	/**
	 * Loads the wizard on its own page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public static function enqueue( string $hook_suffix ): void {
		$is_our_page = '' !== self::$hook && self::$hook === $hook_suffix;
		if ( ! $is_our_page ) {
			return;
		}
		$dir       = plugin_dir_path( self::$plugin_file ) . 'build/';
		$url       = plugin_dir_url( self::$plugin_file ) . 'build/';
		$asset     = $dir . 'index.asset.php';
		$has_build = is_readable( $asset );
		if ( ! $has_build ) {
			wp_admin_notice( esc_html__( 'The wizard is not built. Run npm run build in the plugin folder.', 'byebyebuilder' ), array( 'type' => 'error' ) );
			return;
		}
		$info = (array) require $asset;
		/**
		 * Script handles that must load before the wizard, e.g. an extension's
		 * script that adds wizard steps with the `byebyebuilder.wizardSteps`
		 * JS filter (D72). Register the handle before adding it here.
		 *
		 * @param string[] $dependencies Script handles.
		 */
		$dependencies = (array) apply_filters( 'byebyebuilder_wizard_script_dependencies', (array) ( $info['dependencies'] ?? array() ) );
		wp_enqueue_script( self::HANDLE, $url . 'index.js', $dependencies, (string) ( $info['version'] ?? '' ), true );
		wp_set_script_translations( self::HANDLE, 'byebyebuilder' );
		$styles = array( 'wp-components' );
		if ( is_readable( $dir . 'style-index.css' ) ) {
			wp_enqueue_style( self::HANDLE, $url . 'style-index.css', $styles, (string) ( $info['version'] ?? '' ) );
			wp_style_add_data( self::HANDLE, 'rtl', 'replace' );
		} else {
			wp_enqueue_style( 'wp-components' );
		}
		$settings = array(
			'pageUrl'    => admin_url( 'tools.php?page=' . self::SLUG ),
			'updatesUrl' => admin_url( 'update-core.php' ),
			'pluginsUrl' => admin_url( 'plugins.php' ),
			'siteName'   => (string) get_bloginfo( 'name' ),
			'exportBase' => rest_url( 'byebyebuilder/v1/scans/' ),
			'restNonce'  => wp_create_nonce( 'wp_rest' ),
			'homeUrl'    => home_url( '/' ),
			'logoUrl'    => plugin_dir_url( self::$plugin_file ) . 'assets/images/logo.svg',
			'proUrl'     => \ByeByeBuilder\Pro::url(),
			'proActive'  => \ByeByeBuilder\Pro::is_active(),
		);
		wp_add_inline_script( self::HANDLE, 'window.byebyebuilderSettings = ' . wp_json_encode( $settings ) . ';', 'before' );
	}

	/**
	 * Adds "Convert to blocks" to the plugin row.
	 *
	 * @param array<int|string, string> $links Links.
	 * @return array<int|string, string>
	 */
	public static function action_links( array $links ): array {
		if ( ! current_user_can( 'manage_options' ) ) {
			return $links;
		}
		$link = sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'tools.php?page=' . self::SLUG ) ), esc_html__( 'Convert to blocks', 'byebyebuilder' ) );
		array_unshift( $links, $link );
		return $links;
	}

	/**
	 * "Conversion finished" on other admin screens (§9 Messages), once per run and user.
	 */
	public static function finished_notice(): void {
		$screen      = get_current_screen();
		$is_our_page = null !== $screen && self::$hook === $screen->id;
		$can_manage  = current_user_can( 'manage_options' );
		if ( $is_our_page || ! $can_manage ) {
			return;
		}
		$run = Runs::latest( 'convert' );
		if ( null === $run ) {
			return;
		}
		$user_id   = get_current_user_id();
		$seen      = (int) get_user_option( self::SEEN_OPTION, $user_id );
		$is_mine   = (int) $run['user_id'] === $user_id;
		$is_unseen = (int) $run['id'] > $seen;
		if ( ! $is_mine || ! $is_unseen ) {
			return;
		}
		update_user_option( $user_id, self::SEEN_OPTION, (int) $run['id'] );
		$url     = add_query_arg( 'run', (int) $run['id'], admin_url( 'tools.php?page=' . self::SLUG ) );
		$message = sprintf(
			/* translators: 1: run ID, 2: link to the review step. */
			__( 'ByeByeBuilder run %1$d finished. <a href="%2$s">Review the converted posts</a>. Clear your page cache and CDN cache so visitors see the converted pages.', 'byebyebuilder' ),
			(int) $run['id'],
			esc_url( $url )
		);
		wp_admin_notice(
			$message,
			array(
				'type'        => 'success',
				'dismissible' => true,
			)
		);
	}
}
