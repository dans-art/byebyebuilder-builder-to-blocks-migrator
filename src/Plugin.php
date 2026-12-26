<?php
/**
 * Plugin bootstrap.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder;

use ByeByeBuilder\Data\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin into WordPress.
 */
final class Plugin {

	/**
	 * Registers hooks. Called once from the main plugin file.
	 *
	 * @param string $plugin_file Absolute path of byebyebuilder.php.
	 */
	public static function boot( string $plugin_file ): void {
		register_activation_hook( $plugin_file, array( Schema::class, 'install' ) );
		add_action( 'plugins_loaded', array( Schema::class, 'maybe_upgrade' ) );
		Jobs\JobRunner::register();
		Express\ExpressRun::register();
		Rest\Controller::register();
		Source\Avada\AvadaRuntime::register();
		if ( is_admin() ) {
			Admin\Page::register( $plugin_file );
		}

		$is_cli = defined( 'WP_CLI' ) && WP_CLI;
		if ( $is_cli ) {
			Cli\Command::register();
		}
	}
}
