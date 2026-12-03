<?php
/**
 * Presets of the target theme (§7: target theme first).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Convert;

defined( 'ABSPATH' ) || exit;

/**
 * Reads palette, font sizes, font families and spacing sizes from the target
 * theme's theme.json (child over parent) plus Font Library families, and
 * matches literal values to preset slugs. Only exact matches count.
 */
final class ThemePresets {

	/**
	 * Normalized color → slug.
	 *
	 * @var array<string, string>
	 */
	private array $colors = array();

	/**
	 * Font size value → slug.
	 *
	 * @var array<string, string>
	 */
	private array $font_sizes = array();

	/**
	 * Lowercase family name → slug.
	 *
	 * @var array<string, string>
	 */
	private array $font_families = array();

	/**
	 * Spacing size value → slug.
	 *
	 * @var array<string, string>
	 */
	private array $spacing = array();

	/**
	 * Builds the preset index.
	 *
	 * @param array<string, mixed>  $settings theme.json "settings" (merged).
	 * @param array<string, string> $library Font Library families: name → slug.
	 */
	public function __construct( array $settings = array(), array $library = array() ) {
		foreach ( (array) ( $settings['color']['palette'] ?? array() ) as $entry ) {
			$color = self::normalize_color( (string) ( $entry['color'] ?? '' ) );
			if ( '' !== $color && ! isset( $this->colors[ $color ] ) ) {
				$this->colors[ $color ] = (string) $entry['slug'];
			}
		}
		foreach ( (array) ( $settings['typography']['fontSizes'] ?? array() ) as $entry ) {
			$size = strtolower( trim( (string) ( $entry['size'] ?? '' ) ) );
			if ( '' !== $size && ! isset( $this->font_sizes[ $size ] ) ) {
				$this->font_sizes[ $size ] = (string) $entry['slug'];
			}
		}
		foreach ( (array) ( $settings['typography']['fontFamilies'] ?? array() ) as $entry ) {
			$name = self::first_family( (string) ( $entry['fontFamily'] ?? '' ) );
			if ( '' !== $name ) {
				$this->font_families[ $name ] = (string) $entry['slug'];
			}
		}
		foreach ( $library as $name => $slug ) {
			$key = self::first_family( $name );
			if ( '' !== $key && ! isset( $this->font_families[ $key ] ) ) {
				$this->font_families[ $key ] = $slug;
			}
		}
		foreach ( (array) ( $settings['spacing']['spacingSizes'] ?? array() ) as $entry ) {
			$size = strtolower( trim( (string) ( $entry['size'] ?? '' ) ) );
			if ( '' !== $size && ! isset( $this->spacing[ $size ] ) ) {
				$this->spacing[ $size ] = (string) $entry['slug'];
			}
		}
	}

	/**
	 * Presets of an installed theme (stylesheet), without activating it.
	 *
	 * @param string $stylesheet Theme stylesheet.
	 */
	public static function for_theme( string $stylesheet ): self {
		$theme    = wp_get_theme( $stylesheet );
		$settings = array();
		if ( $theme->exists() ) {
			$parent   = $theme->parent();
			$settings = $parent instanceof \WP_Theme ? self::read_settings( $parent->get_stylesheet_directory() ) : array();
			$settings = self::merge( $settings, self::read_settings( $theme->get_stylesheet_directory() ) );
		}
		return new self( $settings, self::font_library() );
	}

	/**
	 * Preset slug for a color, or null.
	 *
	 * @param string $value CSS color.
	 */
	public function color( string $value ): ?string {
		return $this->colors[ self::normalize_color( $value ) ] ?? null;
	}

	/**
	 * Preset slug for a font size, or null.
	 *
	 * @param string $value CSS length.
	 */
	public function font_size( string $value ): ?string {
		return $this->font_sizes[ strtolower( trim( $value ) ) ] ?? null;
	}

	/**
	 * Preset slug for a font family, or null.
	 *
	 * @param string $value Family name or stack.
	 */
	public function font_family( string $value ): ?string {
		return $this->font_families[ self::first_family( $value ) ] ?? null;
	}

	/**
	 * Spacing value as preset reference (var:preset|spacing|slug), or the value itself.
	 *
	 * @param string $value CSS length.
	 */
	public function spacing( string $value ): string {
		$slug = $this->spacing[ strtolower( trim( $value ) ) ] ?? null;
		return null !== $slug ? 'var:preset|spacing|' . $slug : $value;
	}

	/**
	 * Lowercase hex (6 or 8 digits) for hex colors; other formats lowercased without spaces.
	 *
	 * @param string $value Color.
	 */
	public static function normalize_color( string $value ): string {
		$value    = strtolower( str_replace( ' ', '', trim( $value ) ) );
		$is_short = (bool) preg_match( '/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $value, $parts );
		if ( $is_short ) {
			return '#' . $parts[1] . $parts[1] . $parts[2] . $parts[2] . $parts[3] . $parts[3];
		}
		return $value;
	}

	/**
	 * First family of a font stack, lowercase and unquoted.
	 *
	 * @param string $stack Font stack.
	 */
	private static function first_family( string $stack ): string {
		$first = explode( ',', $stack )[0];
		return strtolower( trim( $first, " \t\n\"'" ) );
	}

	/**
	 * "settings" of a theme.json file.
	 *
	 * @param string $dir Theme directory.
	 * @return array<string, mixed>
	 */
	private static function read_settings( string $dir ): array {
		$file = $dir . '/theme.json';
		if ( ! is_readable( $file ) ) {
			return array();
		}
		$data = wp_json_file_decode( $file, array( 'associative' => true ) );
		return is_array( $data ) ? (array) ( $data['settings'] ?? array() ) : array();
	}

	/**
	 * Child settings override parent preset lists.
	 *
	 * @param array<string, mixed> $base  Parent settings.
	 * @param array<string, mixed> $child Child settings.
	 * @return array<string, mixed>
	 */
	private static function merge( array $base, array $child ): array {
		foreach ( $child as $key => $value ) {
			$both_arrays    = is_array( $value ) && is_array( $base[ $key ] ?? null );
			$is_preset_list = array_is_list( (array) $value );
			$base[ $key ]   = $both_arrays && ! $is_preset_list ? self::merge( $base[ $key ], $value ) : $value;
		}
		return $base;
	}

	/**
	 * Font Library families (WP 6.5+): name → slug.
	 *
	 * @return array<string, string>
	 */
	private static function font_library(): array {
		$families = array();
		$posts    = get_posts(
			array(
				'post_type'   => 'wp_font_family',
				'post_status' => 'publish',
				'numberposts' => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_numberposts -- Installed font families, a short list.
			)
		);
		foreach ( $posts as $post ) {
			$settings          = json_decode( $post->post_content, true );
			$name              = is_array( $settings ) ? (string) ( $settings['fontFamily'] ?? $post->post_title ) : $post->post_title;
			$slug              = is_array( $settings ) ? (string) ( $settings['slug'] ?? $post->post_name ) : $post->post_name;
			$families[ $name ] = $slug;
		}
		return $families;
	}
}
