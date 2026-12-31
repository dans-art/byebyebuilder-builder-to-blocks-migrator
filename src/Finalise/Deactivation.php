<?php
/**
 * What must be inactive before Cleanup, and deactivating it from the wizard.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Finalise;

use ByeByeBuilder\Log\Logger;
use ByeByeBuilder\Scan\Environment;

defined( 'ABSPATH' ) || exit;

/**
 * Lists the active builder plugins, the plugins that depend on them and the
 * builder theme, and deactivates the ones the user ticks. Nothing is deleted.
 */
final class Deactivation {

	/**
	 * Builder plugins per builder.
	 */
	private const BUILDER_PLUGINS = array(
		'elementor' => array( 'elementor/elementor.php', 'elementor-pro/elementor-pro.php' ),
		'avada'     => array( 'fusion-builder/fusion-builder.php', 'fusion-core/fusion-core.php' ),
	);

	/**
	 * Item ID of the builder theme.
	 */
	public const THEME_ID = 'theme';

	/**
	 * What is still active: one row per plugin, plus the theme.
	 *
	 * Theme row: 'switch_to' names the theme that replaces it ('' when no
	 * suitable theme is installed; the row then cannot be ticked).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function items(): array {
		self::load_plugin_api();
		$items   = array();
		$plugins = get_plugins();
		foreach ( self::active_plugin_files() as $file => $reason ) {
			$name    = (string) ( $plugins[ $file ]['Name'] ?? $file );
			$items[] = array(
				'id'     => 'plugin:' . $file,
				'type'   => 'plugin',
				'label'  => $name,
				'reason' => $reason,
			);
		}

		$theme_name = Environment::builder_theme();
		if ( '' !== $theme_name ) {
			$target  = self::switch_target();
			$items[] = array(
				'id'        => self::THEME_ID,
				'type'      => 'theme',
				'label'     => $theme_name,
				'reason'    => 'theme',
				'switch_to' => '' !== $target ? (string) wp_get_theme( $target )->get( 'Name' ) : '',
			);
		}
		return $items;
	}

	/**
	 * Deactivates the given items. Unknown IDs and items the user may not change are skipped.
	 *
	 * @param array<int, string> $ids Item IDs from items().
	 * @return array{done: array<int, string>, errors: array<int, string>}
	 */
	public static function run( array $ids ): array {
		self::load_plugin_api();
		$done   = array();
		$errors = array();
		$known  = array();
		foreach ( self::items() as $item ) {
			$known[ $item['id'] ] = $item;
		}

		foreach ( $ids as $id ) {
			$item      = $known[ $id ] ?? null;
			$is_plugin = null !== $item && 'plugin' === $item['type'];
			if ( ! $is_plugin ) {
				continue;
			}
			$file  = substr( (string) $id, strlen( 'plugin:' ) );
			$error = self::deactivate_plugin( $file, (string) $item['label'] );
			if ( null === $error ) {
				$done[] = (string) $item['label'];
			} else {
				$errors[] = $error;
			}
		}
		$errors = array_values( array_unique( $errors ) );

		$wants_theme = in_array( self::THEME_ID, $ids, true ) && isset( $known[ self::THEME_ID ] );
		if ( $wants_theme ) {
			$theme_error = self::switch_theme();
			if ( '' === $theme_error ) {
				$done[] = (string) $known[ self::THEME_ID ]['label'];
			} else {
				$errors[] = $theme_error;
			}
		}

		return array(
			'done'   => $done,
			'errors' => $errors,
		);
	}

	/**
	 * Deactivates one plugin for this site. Returns an error message, null
	 * when it is inactive afterwards.
	 *
	 * @param string $file  Plugin file, e.g. elementor/elementor.php.
	 * @param string $label Plugin name for the message.
	 */
	public static function deactivate_plugin( string $file, string $label ): ?string {
		self::load_plugin_api();
		if ( ! current_user_can( 'deactivate_plugin', $file ) ) {
			return __( 'You are not allowed to deactivate plugins.', 'byebyebuilder-builder-to-blocks-migrator' );
		}
		// The plugin works per site: a network-activated
		// plugin is left to the network admin, as other sites still use it.
		$is_network_active = is_multisite() && is_plugin_active_for_network( $file );
		if ( $is_network_active ) {
			/* translators: %s: plugin name. */
			return sprintf( __( '%s is network-activated. Deactivate it in Network Admin → Plugins.', 'byebyebuilder-builder-to-blocks-migrator' ), $label );
		}
		if ( ! is_plugin_active( $file ) ) {
			return null;
		}
		deactivate_plugins( array( $file ), false, false );
		Logger::change( 'plugins.deactivate', array( 'details' => array( 'plugins' => array( $file ) ) ) );
		return null;
	}

	/**
	 * Active builder plugins and their active dependents: file => 'builder' | 'dependent'.
	 *
	 * @return array<string, string>
	 */
	private static function active_plugin_files(): array {
		// Exact plugin files only: add-ons are never guessed from their folder name.
		$files = array();
		foreach ( self::BUILDER_PLUGINS as $builder_files ) {
			foreach ( $builder_files as $file ) {
				if ( is_plugin_active( $file ) ) {
					$files[ $file ] = 'builder';
				}
			}
		}

		// Plugins declaring "Requires Plugins: elementor" (WP 6.5+). WordPress
		// blocks them once their builder is inactive, so they go too.
		\WP_Plugin_Dependencies::initialize();
		foreach ( array_keys( $files ) as $builder_file ) {
			$slug = dirname( $builder_file );
			foreach ( \WP_Plugin_Dependencies::get_dependents( $slug ) as $dependent ) {
				$is_listed = isset( $files[ $dependent ] );
				$is_active = is_plugin_active( $dependent );
				if ( ! $is_listed && $is_active ) {
					$files[ $dependent ] = 'dependent';
				}
			}
		}
		return $files;
	}

	/**
	 * Theme that replaces the builder theme: the default target theme,
	 * '' when that is the active theme or itself made for a builder.
	 */
	private static function switch_target(): string {
		$target          = Environment::default_target_theme();
		$theme           = wp_get_theme( $target );
		$is_active       = get_stylesheet() === $target;
		$is_linked_theme = Environment::is_theme_of( $theme, Environment::LINKED_THEMES );
		$is_allowed      = Environment::is_theme_allowed( $theme );
		$is_usable       = $theme->exists() && ! $is_active && ! $is_linked_theme && $is_allowed;
		return $is_usable ? $target : '';
	}

	/**
	 * Switches away from the builder theme. Returns an error message, '' on success.
	 */
	private static function switch_theme(): string {
		if ( ! current_user_can( 'switch_themes' ) ) {
			return __( 'You are not allowed to switch themes.', 'byebyebuilder-builder-to-blocks-migrator' );
		}
		$target = self::switch_target();
		if ( '' === $target ) {
			return __( 'No other theme is installed to switch to. Install a block theme first.', 'byebyebuilder-builder-to-blocks-migrator' );
		}
		$previous = get_stylesheet();
		switch_theme( $target );
		Logger::change(
			'theme.switch',
			array(
				'details' => array(
					'from' => $previous,
					'to'   => $target,
				),
			)
		);
		return '';
	}

	/**
	 * Loads the plugin functions, which REST requests do not include.
	 */
	private static function load_plugin_api(): void {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
	}
}
