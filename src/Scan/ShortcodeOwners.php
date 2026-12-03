<?php
/**
 * Finds which plugin registers a shortcode (D38).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Scan;

defined( 'ABSPATH' ) || exit;

/**
 * Shortcode tag → owning plugin, from the registered callback's file path.
 */
final class ShortcodeOwners {

	/**
	 * Cache.
	 *
	 * @var array<string, array{registered: bool, owner: string}>
	 */
	private array $cache = array();

	/**
	 * Owner info for a tag.
	 *
	 * @param string $tag Shortcode tag.
	 * @return array{registered: bool, owner: string}
	 */
	public function lookup( string $tag ): array {
		if ( isset( $this->cache[ $tag ] ) ) {
			return $this->cache[ $tag ];
		}
		global $shortcode_tags;
		$callback            = $shortcode_tags[ $tag ] ?? null;
		$info                = array(
			'registered' => null !== $callback,
			'owner'      => null !== $callback ? $this->owner( $callback ) : '',
		);
		$this->cache[ $tag ] = $info;
		return $info;
	}

	/**
	 * Plugin or theme name for a callback.
	 *
	 * @param mixed $callback Shortcode callback.
	 */
	private function owner( mixed $callback ): string {
		try {
			$reflection = match ( true ) {
				is_array( $callback )                                   => new \ReflectionMethod( $callback[0], (string) $callback[1] ),
				is_string( $callback ) && str_contains( $callback, '::' ) => new \ReflectionMethod( $callback ),
				$callback instanceof \Closure, is_string( $callback )   => new \ReflectionFunction( $callback ),
				default                                                 => null,
			};
		} catch ( \ReflectionException $e ) {
			return '';
		}
		$file = null !== $reflection ? (string) $reflection->getFileName() : '';
		return $this->name_for_file( $file );
	}

	/**
	 * Maps a file path to "WordPress", a plugin name or a theme name.
	 *
	 * @param string $file Absolute file path.
	 */
	private function name_for_file( string $file ): string {
		$file        = wp_normalize_path( $file );
		$plugins_dir = wp_normalize_path( WP_PLUGIN_DIR ) . '/';
		$themes_dir  = wp_normalize_path( get_theme_root() ) . '/';
		if ( str_starts_with( $file, wp_normalize_path( ABSPATH . WPINC ) ) ) {
			return 'WordPress';
		}
		if ( str_starts_with( $file, $plugins_dir ) ) {
			$folder = strtok( substr( $file, strlen( $plugins_dir ) ), '/' );
			return $this->plugin_name( (string) $folder );
		}
		if ( str_starts_with( $file, $themes_dir ) ) {
			$folder = (string) strtok( substr( $file, strlen( $themes_dir ) ), '/' );
			$theme  = wp_get_theme( $folder );
			return $theme->exists() ? (string) $theme->get( 'Name' ) : $folder;
		}
		return '';
	}

	/**
	 * Plugin name from its folder.
	 *
	 * @param string $folder Plugin folder.
	 */
	private function plugin_name( string $folder ): string {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( get_plugins() as $file => $data ) {
			if ( str_starts_with( $file, $folder . '/' ) ) {
				return (string) $data['Name'];
			}
		}
		return $folder;
	}
}
