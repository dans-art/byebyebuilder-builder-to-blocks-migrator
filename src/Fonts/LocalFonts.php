<?php
/**
 * Font files a builder stored on the site (D42).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Fonts;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the font faces of locally hosted fonts from the builder's generated
 * CSS and from uploaded custom fonts. Face: weight, style, file (path) and
 * range (unicode-range, '' = all).
 */
final class LocalFonts {

	/**
	 * File types the Font Library takes, best first.
	 */
	public const TYPES = array( 'woff2', 'woff', 'ttf', 'otf' );

	/**
	 * Faces per lowercase family name, from @font-face rules whose files are
	 * in a folder. Only the file name of the URL counts: the CSS may come from
	 * another domain (moved sites).
	 *
	 * @param array<int, string> $sheets CSS texts.
	 * @param string             $dir    Folder with the font files.
	 * @return array<string, array<int, array{weight: string, style: string, file: string, range: string}>>
	 */
	public static function from_css( array $sheets, string $dir ): array {
		$found = array();
		foreach ( $sheets as $css ) {
			preg_match_all( '/@font-face\s*\{([^}]*)\}/i', $css, $rules );
			foreach ( $rules[1] as $rule ) {
				$family = strtolower( FontUsage::first_family( self::declaration( $rule, 'font-family' ) ) );
				$file   = self::file_in( $rule, $dir );
				if ( '' === $family || '' === $file ) {
					continue;
				}
				$weight = self::declaration( $rule, 'font-weight' );
				$style  = self::declaration( $rule, 'font-style' );
				$face   = array(
					'weight' => '' !== $weight ? $weight : '400',
					'style'  => '' !== $style ? $style : 'normal',
					'file'   => $file,
					'range'  => self::declaration( $rule, 'unicode-range' ),
				);

				$found[ $family ][ implode( '|', $face ) ] = $face;
			}
		}
		return array_map( array( self::class, 'join_weights' ), $found );
	}

	/**
	 * CSS files of a folder that name a text.
	 *
	 * @param string $pattern Glob pattern.
	 * @param string $needle  Text the file must contain.
	 * @return array<int, string>
	 */
	public static function sheets( string $pattern, string $needle ): array {
		$sheets = array();
		foreach ( (array) glob( $pattern ) as $file ) {
			$css = is_readable( (string) $file ) ? (string) file_get_contents( (string) $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
			if ( str_contains( $css, $needle ) ) {
				$sheets[] = $css;
			}
		}
		return $sheets;
	}

	/**
	 * Path of an uploaded file from its URL or attachment ID, '' when missing.
	 *
	 * @param mixed $upload Upload: {url, id}.
	 */
	public static function upload_path( mixed $upload ): string {
		if ( ! is_array( $upload ) ) {
			return '';
		}
		$id      = (int) ( $upload['id'] ?? 0 );
		$path    = $id > 0 ? (string) get_attached_file( $id ) : '';
		$parts   = explode( '/uploads/', (string) ( $upload['url'] ?? '' ), 2 );
		$is_safe = isset( $parts[1] ) && 0 === validate_file( $parts[1] );
		if ( '' === $path && $is_safe ) {
			$path = wp_get_upload_dir()['basedir'] . '/' . strtok( $parts[1], '?#' );
		}
		return self::is_font( $path ) ? $path : '';
	}

	/**
	 * One face per file: a variable font is listed once per weight in the
	 * builder's CSS, all with the same file. Those become one weight range.
	 *
	 * @param array<string, array{weight: string, style: string, file: string, range: string}> $faces Faces.
	 * @return array<int, array{weight: string, style: string, file: string, range: string}>
	 */
	private static function join_weights( array $faces ): array {
		$joined = array();
		foreach ( $faces as $face ) {
			$key     = $face['file'] . '|' . $face['style'];
			$weights = array_merge( explode( ' ', $joined[ $key ]['weight'] ?? $face['weight'] ), explode( ' ', $face['weight'] ) );
			$weights = array_map( static fn( string $weight ): int => 'bold' === $weight ? 700 : max( (int) $weight, 'normal' === $weight ? 400 : 1 ), $weights );
			$lowest  = min( $weights );
			$highest = max( $weights );

			$face['weight'] = $lowest === $highest ? (string) $lowest : $lowest . ' ' . $highest;
			$joined[ $key ] = $face;
		}
		return array_values( $joined );
	}

	/**
	 * The best font file of a rule that exists in the folder.
	 *
	 * @param string $rule @font-face declarations.
	 * @param string $dir  Folder.
	 */
	private static function file_in( string $rule, string $dir ): string {
		preg_match_all( '/url\(\s*["\']?([^"\')]+)/i', $rule, $urls );
		$files = array();
		foreach ( $urls[1] as $url ) {
			$path = $dir . '/' . basename( (string) strtok( $url, '?#' ) );
			if ( self::is_font( $path ) ) {
				$files[ strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) ] = $path;
			}
		}
		foreach ( self::TYPES as $type ) {
			if ( isset( $files[ $type ] ) ) {
				return $files[ $type ];
			}
		}
		return '';
	}

	/**
	 * Whether a path is an existing font file of a known type.
	 *
	 * @param string $path Path.
	 */
	private static function is_font( string $path ): bool {
		$is_type = in_array( strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ), self::TYPES, true );
		return $is_type && is_readable( $path );
	}

	/**
	 * Value of a declaration.
	 *
	 * @param string $rule     Declarations.
	 * @param string $property Property.
	 */
	private static function declaration( string $rule, string $property ): string {
		$found = (bool) preg_match( '/(?:^|[;\s])' . preg_quote( $property, '/' ) . '\s*:\s*([^;]+)/i', $rule, $match );
		return $found ? trim( $match[1], " \t\r\n\"'" ) : '';
	}
}
