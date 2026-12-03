<?php
/**
 * Environment section of the scan report (§8).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Scan;

use ByeByeBuilder\Capabilities\Capabilities;
use ByeByeBuilder\Detect\Detector;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress/PHP versions, capabilities, builders, multilingual plugins.
 */
final class Environment {

	/**
	 * Parent themes that need a builder; they and their child themes are never a target (D19).
	 */
	public const BUILDER_THEMES = array( 'avada' );

	/**
	 * Collects the environment.
	 *
	 * @param Capabilities $caps         Capabilities used for the scan.
	 * @param Detector     $detector     Detector.
	 * @param string       $target_theme Target theme stylesheet.
	 * @return array<string, mixed>
	 */
	public static function collect( Capabilities $caps, Detector $detector, string $target_theme ): array {
		$theme = wp_get_theme( $target_theme );
		return array(
			'wp_version'      => (string) get_bloginfo( 'version' ),
			'php_version'     => PHP_VERSION,
			'capabilities'    => $caps->to_array(),
			'builders'        => $detector->builders(),
			'target_theme'    => array(
				'stylesheet'  => $target_theme,
				'name'        => $theme->exists() ? (string) $theme->get( 'Name' ) : '',
				'block_theme' => $theme->exists() && $theme->is_block_theme(),
			),
			'multilingual'    => self::multilingual(),
			'unfiltered_html' => current_user_can( 'unfiltered_html' ),
		);
	}

	/**
	 * Active multilingual plugins (D43).
	 *
	 * @return array<int, string>
	 */
	public static function multilingual(): array {
		$found = array();
		if ( class_exists( 'TRP_Translate_Press' ) ) {
			$found[] = 'TranslatePress';
		}
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$found[] = 'WPML';
		}
		if ( defined( 'POLYLANG_VERSION' ) ) {
			$found[] = 'Polylang';
		}
		return $found;
	}

	/**
	 * Default target theme (D19): current WP default theme if installed, else the first block theme.
	 */
	public static function default_target_theme(): string {
		$default        = \WP_Theme::get_core_default_theme();
		$has_default    = false !== $default;
		$default_exists = $has_default && $default->exists();
		if ( $default_exists ) {
			return $default->get_stylesheet();
		}
		foreach ( wp_get_themes() as $stylesheet => $theme ) {
			$is_builder_theme = in_array( strtolower( (string) $theme->get_template() ), self::BUILDER_THEMES, true );
			if ( ! $is_builder_theme && $theme->is_block_theme() ) {
				return (string) $stylesheet;
			}
		}
		return get_stylesheet();
	}
}
