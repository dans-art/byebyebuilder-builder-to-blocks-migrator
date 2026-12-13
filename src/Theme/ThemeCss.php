<?php
/**
 * The old theme's CSS for the converted content (D86).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Theme;

defined( 'ABSPATH' ) || exit;

/**
 * Finds the stylesheets the active (old) theme enqueues on the front end and
 * its Additional CSS, and keeps only the rules whose selectors use classes
 * and IDs that occur in the converted content (with their media queries,
 * the keyframes and theme fonts those rules use). Relative URLs are made absolute.
 */
final class ThemeCss {

	/**
	 * Prefixes of class names WordPress and the blocks add themselves; the old
	 * theme's rules for them would fight the new theme's layout.
	 */
	private const CORE_PREFIXES = array( 'wp-', 'has-', 'is-', 'align', 'screen-reader', 'bbb-' );

	/**
	 * Classes and IDs the author gave the converted content: the className
	 * and anchor block attributes (the builder's CSS classes and IDs), without
	 * names WordPress generates.
	 *
	 * @param array<int, string> $contents Post contents.
	 * @return array{classes: array<string, true>, ids: array<string, true>}
	 */
	public static function used_names( array $contents ): array {
		$classes = array();
		$ids     = array();
		foreach ( $contents as $content ) {
			preg_match_all( '/"className":"([^"]*)"/', $content, $class_matches );
			foreach ( $class_matches[1] as $list ) {
				foreach ( preg_split( '/\s+/', $list, -1, PREG_SPLIT_NO_EMPTY ) as $name ) {
					$is_core = self::is_core_name( $name );
					if ( ! $is_core ) {
						$classes[ $name ] = true;
					}
				}
			}
			// Anchors, and IDs inside HTML the content keeps as is (custom HTML, frozen elements).
			preg_match_all( '/"anchor":"([^"]+)"|\sid="([A-Za-z][\w-]*)"/', $content, $id_matches );
			foreach ( array_filter( array_merge( $id_matches[1], $id_matches[2] ) ) as $name ) {
				$ids[ $name ] = true;
			}
		}
		return array(
			'classes' => $classes,
			'ids'     => $ids,
		);
	}

	/**
	 * CSS custom properties of the builder that the CSS uses, as a :root rule
	 * (they are gone once the builder is). Empty when none is used.
	 *
	 * @param string                $css       CSS.
	 * @param array<string, string> $variables Builder variables (name with --) → value.
	 */
	public static function variables_rule( string $css, array $variables ): string {
		$used = array();
		foreach ( $variables as $name => $value ) {
			$is_used = str_contains( $css, 'var(' . $name . ')' ) || str_contains( $css, 'var(' . $name . ',' );
			// A value that could end the rule (or the style element) is left out.
			$is_plain = '' !== $value && ! preg_match( '#[<>{};]#', $value );
			if ( $is_used && $is_plain ) {
				$used[] = '  ' . $name . ': ' . $value . ';';
			}
		}
		return array() === $used ? '' : ":root {\n" . implode( "\n", $used ) . "\n}";
	}

	/**
	 * Whether WordPress or this plugin generates the class name.
	 *
	 * @param string $name Class name.
	 */
	public static function is_core_name( string $name ): bool {
		foreach ( self::CORE_PREFIXES as $prefix ) {
			if ( str_starts_with( $name, $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Stylesheets of the active theme (and its parent) as enqueued on the
	 * front end: URL → file path. Falls back to style.css.
	 *
	 * @return array<string, string>
	 */
	public static function theme_files(): array {
		$files = array();
		foreach ( self::enqueued()['styles'] as $src ) {
			$found  = self::theme_file( $src );
			$is_css = null !== $found && str_ends_with( $found[1], '.css' );
			if ( $is_css ) {
				$files[ $found[0] ] = $found[1];
			}
		}
		if ( array() === $files ) {
			$style = get_stylesheet_directory() . '/style.css';
			if ( is_readable( $style ) ) {
				$files[ get_stylesheet_directory_uri() . '/style.css' ] = $style;
			}
		}
		return $files;
	}

	/**
	 * Scripts the active theme (and its parent) enqueues on the front end,
	 * by file name. They are not carried over; the run reports them.
	 *
	 * @return array<int, string>
	 */
	public static function theme_scripts(): array {
		$names = array();
		foreach ( self::enqueued()['scripts'] as $src ) {
			$found = self::theme_file( $src );
			if ( null !== $found ) {
				$names[] = wp_basename( $found[1] );
			}
		}
		return array_values( array_unique( $names ) );
	}

	/**
	 * URL and real path of a source inside the theme's (or parent's) folder.
	 *
	 * @param string $src Source URL.
	 * @return array{0: string, 1: string}|null
	 */
	private static function theme_file( string $src ): ?array {
		$roots = array(
			get_stylesheet_directory_uri() => get_stylesheet_directory(),
			get_template_directory_uri()   => get_template_directory(),
		);
		$path  = (string) wp_parse_url( $src, PHP_URL_PATH );
		foreach ( $roots as $uri => $dir ) {
			$root_path  = (string) wp_parse_url( $uri, PHP_URL_PATH );
			$is_in_root = '' !== $root_path && str_starts_with( $path, $root_path . '/' );
			if ( ! $is_in_root ) {
				continue;
			}
			$relative   = substr( $path, strlen( $root_path ) );
			$real_file  = (string) realpath( $dir . $relative );
			$real_dir   = (string) realpath( $dir );
			$is_in_tree = '' !== $real_dir && str_starts_with( $real_file, $real_dir . DIRECTORY_SEPARATOR );
			if ( $is_in_tree && is_readable( $real_file ) ) {
				return array( $uri . $relative, $real_file );
			}
		}
		return null;
	}

	/**
	 * The old theme's CSS for the given names.
	 *
	 * @param array{classes: array<string, true>, ids: array<string, true>} $names      Used classes and IDs.
	 * @param string                                                        $stylesheet Old theme (for its Additional CSS).
	 * @param array<string, string>                                         $variables  Builder CSS variables (see SourceAdapter::css_variables()).
	 * @param array<int, string>                                            $site_css   The builder's site-wide custom CSS (see SourceAdapter::site_css()).
	 * @param array<int, string>                                            $contents   Converted contents: their block CSS may use builder variables too.
	 */
	public static function for_names( array $names, string $stylesheet, array $variables = array(), array $site_css = array(), array $contents = array() ): string {
		$parts = array();
		foreach ( self::theme_files() as $url => $file ) {
			$css     = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local theme file.
			$parts[] = self::extract( $css, $names, $url );
		}
		$parts[] = self::extract( wp_get_custom_css( $stylesheet ), $names, home_url( '/' ) );
		foreach ( $site_css as $builder_css ) {
			$parts[] = self::extract( $builder_css, $names, home_url( '/' ) );
		}
		$css = trim( implode( "\n", array_filter( $parts ) ) );
		// Block attributes keep dashes JSON-escaped (\u002d).
		$content_css = str_replace( '\\u002d', '-', implode( "\n", $contents ) );
		return trim( self::variables_rule( $css . "\n" . $content_css, $variables ) . "\n" . $css );
	}

	/**
	 * Rules of $css whose selectors only use the given classes and IDs.
	 *
	 * @param string                                                        $css   CSS.
	 * @param array{classes: array<string, true>, ids: array<string, true>} $names Used classes and IDs.
	 * @param string                                                        $base  URL of the stylesheet (for relative URLs).
	 */
	public static function extract( string $css, array $names, string $base ): string {
		$css       = (string) preg_replace( '#/\*.*?\*/#s', '', $css );
		$blocks    = self::blocks( $css );
		$kept      = self::keep( $blocks, $names );
		$used_text = implode( "\n", $kept );
		$extras    = array();
		foreach ( $blocks as [ $prelude, $body ] ) {
			if ( self::has_markup( $body ) ) {
				continue;
			}
			$is_keyframes = (bool) preg_match( '/^@(?:-webkit-)?keyframes\s+([\w-]+)/i', $prelude, $frame );
			if ( $is_keyframes && preg_match( '/\b' . preg_quote( $frame[1], '/' ) . '\b/', $used_text ) ) {
				$extras[] = $prelude . ' {' . $body . '}';
			}
			$is_font = (bool) preg_match( '/^@font-face$/i', $prelude );
			$family  = $is_font && preg_match( '/font-family\s*:\s*["\']?([^;"\']+)/i', $body, $font ) ? trim( $font[1] ) : '';
			if ( '' !== $family && str_contains( $used_text, $family ) ) {
				$extras[] = '@font-face {' . $body . '}';
			}
		}
		$result = implode( "\n", array_merge( $extras, $kept ) );
		return self::absolute_urls( $result, $base );
	}

	/**
	 * Whether CSS text looks like HTML markup (`</style>`, `<script`), which
	 * must not reach a style element.
	 *
	 * @param string $css CSS.
	 */
	private static function has_markup( string $css ): bool {
		return (bool) preg_match( '#</?\w+#', $css );
	}

	/**
	 * Rules (and media / supports groups) to keep.
	 *
	 * @param array<int, array{0: string, 1: string}>                       $blocks Blocks.
	 * @param array{classes: array<string, true>, ids: array<string, true>} $names  Used names.
	 * @return array<int, string>
	 */
	private static function keep( array $blocks, array $names ): array {
		$kept = array();
		foreach ( $blocks as [ $prelude, $body ] ) {
			$is_group = (bool) preg_match( '/^@(media|supports|container|layer)\b/i', $prelude );
			if ( $is_group ) {
				$inner = self::keep( self::blocks( $body ), $names );
				if ( array() !== $inner ) {
					$kept[] = $prelude . " {\n" . implode( "\n", $inner ) . "\n}";
				}
				continue;
			}
			// Core does not print CSS that looks like HTML markup (global styles validation).
			$has_markup = self::has_markup( $prelude . $body );
			if ( str_starts_with( $prelude, '@' ) || $has_markup ) {
				continue;
			}
			$selectors = array_filter( self::split_selectors( $prelude ), static fn( string $selector ): bool => self::uses_only( $selector, $names ) );
			if ( array() !== $selectors ) {
				$kept[] = implode( ', ', $selectors ) . ' {' . $body . '}';
			}
		}
		return $kept;
	}

	/**
	 * Whether a selector names at least one class or ID, all of them used.
	 *
	 * @param string                                                        $selector Selector.
	 * @param array{classes: array<string, true>, ids: array<string, true>} $names    Used names.
	 */
	private static function uses_only( string $selector, array $names ): bool {
		$plain = (string) preg_replace( '/\[[^\]]*\]|"[^"]*"|\'[^\']*\'/', '', $selector );
		preg_match_all( '/([.#])(-?[_a-zA-Z][\w-]*)/', $plain, $tokens, PREG_SET_ORDER );
		if ( array() === $tokens ) {
			return false;
		}
		foreach ( $tokens as [ , $kind, $name ] ) {
			$set = '.' === $kind ? $names['classes'] : $names['ids'];
			if ( ! isset( $set[ $name ] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Top-level blocks: prelude and body.
	 *
	 * @param string $css CSS without comments.
	 * @return array<int, array{0: string, 1: string}>
	 */
	private static function blocks( string $css ): array {
		$blocks  = array();
		$depth   = 0;
		$start   = 0;
		$prelude = '';
		$length  = strlen( $css );
		for ( $i = 0; $i < $length; $i++ ) {
			$char = $css[ $i ];
			if ( '{' === $char ) {
				if ( 0 === $depth ) {
					$prelude = trim( substr( $css, $start, $i - $start ) );
					$start   = $i + 1;
				}
				++$depth;
				continue;
			}
			if ( '}' === $char && $depth > 0 ) {
				--$depth;
				if ( 0 === $depth ) {
					// Statements before the block without a body (@import …;) are dropped.
					$prelude  = trim( (string) preg_replace( '/^.*;/s', '', $prelude ) );
					$blocks[] = array( $prelude, substr( $css, $start, $i - $start ) );
					$start    = $i + 1;
				}
				continue;
			}
		}
		return $blocks;
	}

	/**
	 * Selector list split at top-level commas.
	 *
	 * @param string $prelude Selector list.
	 * @return array<int, string>
	 */
	private static function split_selectors( string $prelude ): array {
		$selectors = array();
		$depth     = 0;
		$current   = '';
		$length    = strlen( $prelude );
		for ( $i = 0; $i < $length; $i++ ) {
			$char   = $prelude[ $i ];
			$depth += '(' === $char ? 1 : ( ')' === $char ? -1 : 0 );
			if ( ',' === $char && 0 === $depth ) {
				$selectors[] = trim( $current );
				$current     = '';
				continue;
			}
			$current .= $char;
		}
		$selectors[] = trim( $current );
		return array_values( array_filter( $selectors, static fn( string $selector ): bool => '' !== $selector ) );
	}

	/**
	 * Relative url() references made absolute against the stylesheet URL.
	 *
	 * @param string $css  CSS.
	 * @param string $base Stylesheet URL.
	 */
	private static function absolute_urls( string $css, string $base ): string {
		$dir = substr( $base, 0, (int) strrpos( $base, '/' ) + 1 );
		return (string) preg_replace_callback(
			'/url\(\s*([\'"]?)([^\'")]+)\1\s*\)/i',
			static function ( array $found ) use ( $dir ): string {
				$url         = trim( $found[2] );
				$is_absolute = (bool) preg_match( '#^(?:[a-z][a-z0-9+.-]*:|/|\#)#i', $url );
				return $is_absolute ? $found[0] : 'url("' . $dir . $url . '")';
			},
			$css
		);
	}

	/**
	 * Style and script sources enqueued on the front end, collected in
	 * separate registries (the real ones are restored). Cached per request.
	 *
	 * @return array{styles: array<int, string>, scripts: array<int, string>}
	 */
	private static function enqueued(): array {
		global $wp_styles, $wp_scripts;
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$saved_styles  = $wp_styles;
		$saved_scripts = $wp_scripts;
		$wp_styles     = new \WP_Styles(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Temporary registry, restored below.
		$wp_scripts    = new \WP_Scripts(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Temporary registry, restored below.
		$found         = array(
			'styles'  => array(),
			'scripts' => array(),
		);
		try {
			do_action( 'wp_enqueue_scripts' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook, fired to see what the theme enqueues.
			$found['styles']  = self::sources( $wp_styles );
			$found['scripts'] = self::sources( $wp_scripts );
		} catch ( \Throwable $error ) {
			unset( $error );
		} finally {
			$wp_styles  = $saved_styles; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the registry.
			$wp_scripts = $saved_scripts; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the registry.
		}
		$cache = $found;
		return $cache;
	}

	/**
	 * Sources of the queued handles and their dependencies.
	 *
	 * @param \WP_Dependencies $registry Registry.
	 * @return array<int, string>
	 */
	private static function sources( \WP_Dependencies $registry ): array {
		$registry->all_deps( $registry->queue );
		$sources = array();
		foreach ( $registry->to_do as $handle ) {
			$dependency = $registry->registered[ $handle ] ?? null;
			$src        = null === $dependency ? '' : $dependency->src;
			if ( is_string( $src ) && '' !== $src ) {
				$sources[] = $src;
			}
		}
		return $sources;
	}
}
