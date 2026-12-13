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
	 * Pattern files by slug (lazy).
	 *
	 * @var array<string, string>|null
	 */
	private ?array $patterns = null;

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
		$markup = $this->read( array( 'templates', 'block-templates' ), $slug );
		return null === $markup ? null : $this->expand_patterns( $markup );
	}

	/**
	 * Replaces references to the theme's own patterns (wp:pattern) with their
	 * content, so templates built from patterns (e.g. a page.html that only
	 * holds a pattern) can be changed like any other template. Other patterns
	 * are left as references.
	 *
	 * @param string $markup Block markup.
	 * @param int    $depth  Nesting depth.
	 */
	public function expand_patterns( string $markup, int $depth = 0 ): string {
		if ( $depth > 4 || ! str_contains( $markup, '<!-- wp:pattern ' ) ) {
			return $markup;
		}
		return (string) preg_replace_callback(
			'/<!-- wp:pattern (\{.*?\}) \/-->/',
			function ( array $found ) use ( $depth ): string {
				$attrs   = json_decode( $found[1], true );
				$slug    = is_array( $attrs ) ? (string) ( $attrs['slug'] ?? '' ) : '';
				$content = '' === $slug ? null : $this->pattern( $slug );
				return null === $content ? $found[0] : $this->expand_patterns( trim( $content ), $depth + 1 );
			},
			$markup
		);
	}

	/**
	 * Content of one of the theme's patterns (patterns/*.php, by its Slug
	 * header), or null. The theme is not active, so its folder URLs are
	 * pointed at it while the file runs.
	 *
	 * @param string $slug Pattern slug.
	 */
	public function pattern( string $slug ): ?string {
		$file = $this->pattern_files()[ $slug ] ?? '';
		if ( '' === $file ) {
			return null;
		}
		$theme      = $this->theme;
		$stylesheet = static fn(): string => $theme->get_stylesheet_directory_uri();
		$template   = static fn(): string => $theme->get_template_directory_uri();
		add_filter( 'stylesheet_directory_uri', $stylesheet );
		add_filter( 'template_directory_uri', $template );
		ob_start();
		try {
			include $file;
		} finally {
			$content = (string) ob_get_clean();
			remove_filter( 'stylesheet_directory_uri', $stylesheet );
			remove_filter( 'template_directory_uri', $template );
		}
		return $content;
	}

	/**
	 * Pattern files of the theme and its parent by slug.
	 *
	 * @return array<string, string>
	 */
	private function pattern_files(): array {
		if ( null !== $this->patterns ) {
			return $this->patterns;
		}
		$this->patterns = array();
		foreach ( $this->roots() as $root ) {
			$files = glob( $root . '/patterns/*.php' );
			foreach ( false !== $files ? $files : array() as $file ) {
				$slug = (string) get_file_data( $file, array( 'slug' => 'Slug' ) )['slug'];
				if ( '' !== $slug && ! isset( $this->patterns[ $slug ] ) ) {
					$this->patterns[ $slug ] = $file;
				}
			}
		}
		return $this->patterns;
	}

	/**
	 * Whether the theme has a template: a file of the theme (or its parent)
	 * or a saved customisation (wp_template tagged with the theme).
	 *
	 * @param string $slug Slug.
	 */
	public function has_template( string $slug ): bool {
		$has_file = in_array( $slug, $this->template_slugs(), true );
		if ( $has_file ) {
			return true;
		}
		$saved = get_posts(
			array(
				'post_type'      => 'wp_template',
				'post_status'    => array( 'publish', 'draft', 'auto-draft' ),
				'name'           => $slug,
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- One template lookup.
					array(
						'taxonomy' => 'wp_theme',
						'field'    => 'name',
						'terms'    => $this->stylesheet,
					),
				),
			)
		);
		return array() !== $saved;
	}

	/**
	 * Custom templates (theme.json customTemplates) offered for a post type,
	 * the theme's own before its parent's.
	 *
	 * @param string $post_type Post type.
	 * @return array<int, string> Template slugs.
	 */
	public function custom_templates( string $post_type ): array {
		$names = array();
		foreach ( $this->roots() as $root ) {
			$file = $root . '/theme.json';
			$json = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local theme file.
			$list = is_array( $json ) ? (array) ( $json['customTemplates'] ?? array() ) : array();
			foreach ( $list as $template ) {
				$name       = (string) ( $template['name'] ?? '' );
				$post_types = (array) ( $template['postTypes'] ?? array( 'page' ) );
				if ( '' !== $name && in_array( $post_type, $post_types, true ) ) {
					$names[] = $name;
				}
			}
		}
		return array_values( array_unique( $names ) );
	}

	/**
	 * A custom template that shows the content without the post title and
	 * the other hidden blocks (D24), or null.
	 *
	 * @param string             $post_type Post type.
	 * @param array<int, string> $hidden    Block names the template must not show.
	 */
	public function untitled_template( string $post_type, array $hidden = array( 'core/post-title' ) ): ?string {
		foreach ( $this->custom_templates( $post_type ) as $slug ) {
			$markup      = (string) $this->template( $slug );
			$has_content = str_contains( $markup, '<!-- wp:post-content' );
			$shows       = array_filter( $hidden, static fn( string $name ): bool => self::has_block( $markup, $name ) );
			if ( $has_content && array() === $shows ) {
				return $slug;
			}
		}
		return null;
	}

	/**
	 * Whether markup holds a core block, e.g. core/post-title.
	 *
	 * @param string $markup Block markup.
	 * @param string $name   Block name.
	 */
	private static function has_block( string $markup, string $name ): bool {
		$short = str_starts_with( $name, 'core/' ) ? substr( $name, strlen( 'core/' ) ) : $name;
		return 1 === preg_match( '/<!-- wp:' . preg_quote( $short, '/' ) . '[\s\/]/', $markup );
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
