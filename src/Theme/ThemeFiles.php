<?php
/**
 * Templates and parts of the target theme, read from its files (D50).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Theme;

defined( 'ABSPATH' ) || exit;

/**
 * The target theme is not active yet, so core's template functions (which
 * read the active theme) cannot be used. Child theme files win over the parent's.
 */
final class ThemeFiles {

	/**
	 * Theme.
	 *
	 * @var \WP_Theme
	 */
	private readonly \WP_Theme $theme;

	/**
	 * Creates the reader.
	 *
	 * @param string $stylesheet Theme stylesheet.
	 */
	public function __construct( public readonly string $stylesheet ) {
		$this->theme = wp_get_theme( $stylesheet );
	}

	/**
	 * Whether the theme exists and is a block theme.
	 */
	public function is_block_theme(): bool {
		return $this->theme->exists() && $this->theme->is_block_theme();
	}

	/**
	 * Theme name.
	 */
	public function name(): string {
		return (string) $this->theme->get( 'Name' );
	}

	/**
	 * Template slugs.
	 *
	 * @return array<int, string>
	 */
	public function template_slugs(): array {
		return $this->slugs( array( 'templates', 'block-templates' ) );
	}

	/**
	 * Template file content, or null.
	 *
	 * @param string $slug Slug.
	 */
	public function template( string $slug ): ?string {
		return $this->read( array( 'templates', 'block-templates' ), $slug );
	}

	/**
	 * Template part file content, or null.
	 *
	 * @param string $slug Slug.
	 */
	public function part( string $slug ): ?string {
		return $this->read( array( 'parts', 'block-template-parts' ), $slug );
	}

	/**
	 * Slugs of .html files in the folders of the theme and its parent.
	 *
	 * @param array<int, string> $folders Folder names.
	 * @return array<int, string>
	 */
	private function slugs( array $folders ): array {
		$slugs = array();
		foreach ( $this->roots() as $root ) {
			foreach ( $folders as $folder ) {
				$files = glob( $root . '/' . $folder . '/*.html' );
				foreach ( false !== $files ? $files : array() as $file ) {
					$slugs[] = basename( $file, '.html' );
				}
			}
		}
		$slugs = array_values( array_unique( $slugs ) );
		sort( $slugs );
		return $slugs;
	}

	/**
	 * Reads the first matching file.
	 *
	 * @param array<int, string> $folders Folder names.
	 * @param string             $slug    Slug.
	 */
	private function read( array $folders, string $slug ): ?string {
		$is_safe = (bool) preg_match( '/^[a-z0-9_-]+$/', $slug );
		if ( ! $is_safe ) {
			return null;
		}
		foreach ( $this->roots() as $root ) {
			foreach ( $folders as $folder ) {
				$file = $root . '/' . $folder . '/' . $slug . '.html';
				if ( is_readable( $file ) ) {
					return (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local theme file.
				}
			}
		}
		return null;
	}

	/**
	 * Theme folder, then the parent's.
	 *
	 * @return array<int, string>
	 */
	private function roots(): array {
		if ( ! $this->theme->exists() ) {
			return array();
		}
		return array_values( array_unique( array( $this->theme->get_stylesheet_directory(), $this->theme->get_template_directory() ) ) );
	}
}
