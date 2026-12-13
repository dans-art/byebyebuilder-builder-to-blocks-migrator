<?php
/**
 * Builder breakpoints and site styles → the target theme's user global styles (D83, D85).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Theme;

use ByeByeBuilder\Data\Items;
use ByeByeBuilder\Log\Logger;
use ByeByeBuilder\Source\SiteStyles;

defined( 'ABSPATH' ) || exit;

/**
 * Writes to the user global styles of the target theme:
 * - the builder's mobile/tablet breakpoints (settings.viewport, WP 7.1+),
 *   only when neither the theme nor the user set breakpoints (D83);
 * - the builder's site styles (background, text, links, buttons, headings)
 *   into styles, over the theme's own values; values the user already set
 *   in Styles are kept (D85).
 * One created item per run records what was written; restore takes out
 * every value that is still as written.
 */
final class GlobalStyles {

	/**
	 * Item object type.
	 */
	public const OBJECT_TYPE = 'global_styles';

	/**
	 * Writes breakpoints and site styles. Returns notes for the run.
	 *
	 * @param array{mobile: int, tablet: int}|null $breakpoints Builder breakpoints in px; null = not on this target.
	 * @param array<string, array<string, string>> $site_styles Site styles (SiteStyles format).
	 * @param string                               $stylesheet  Target theme.
	 * @param int                                  $run_id      Convert run.
	 * @param bool                                 $dry_run     Check only.
	 * @return array<int, string>
	 */
	public static function apply( ?array $breakpoints, array $site_styles, string $stylesheet, int $run_id, bool $dry_run ): array {
		$theme = wp_get_theme( $stylesheet );
		if ( ! $theme->exists() ) {
			return array();
		}
		$notes       = array();
		$existing    = \WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( $theme, false );
		$existing_id = (int) ( $existing['ID'] ?? 0 );
		$content     = $existing_id > 0 ? self::decode( (string) $existing['post_content'] ) : array();
		$viewport    = null === $breakpoints ? array() : self::wanted_viewport( $breakpoints, $theme, $content, $notes );
		$styles      = self::wanted_styles( $site_styles, $theme, $content, $notes );
		$has_changes = array() !== $viewport || array() !== $styles;
		if ( ! $has_changes || $dry_run ) {
			return $notes;
		}
		$report = array_filter(
			array(
				'viewport' => $viewport,
				'styles'   => $styles,
			)
		);
		$error  = self::write(
			$theme,
			static function ( array $content ) use ( $viewport, $styles ): array {
				if ( array() !== $viewport ) {
					$content['settings']['viewport'] = $viewport;
				}
				foreach ( $styles as $path => $value ) {
					self::set( $content, explode( '.', $path ), $value );
				}
				return $content;
			},
			$report,
			$run_id
		);
		if ( '' !== $error ) {
			$notes[] = $error;
			return $notes;
		}
		if ( array() !== $viewport ) {
			$notes[] = sprintf( 'Breakpoints set to %s (mobile) and %s (tablet), as in the builder.', $viewport['mobile'], $viewport['tablet'] );
		}
		if ( array() !== $styles ) {
			$notes[] = sprintf( 'Site styles of the builder written to the theme\'s styles: %s.', implode( ', ', self::labels( $styles ) ) );
		}
		return $notes;
	}

	/**
	 * Adds the old theme's CSS for the converted content to the theme's
	 * custom CSS (styles.css), as one marked block (D86).
	 *
	 * @param string $css        CSS rules.
	 * @param string $source     Name of the old theme.
	 * @param string $stylesheet Target theme.
	 * @param int    $run_id     Convert run.
	 * @return array<int, string> Notes.
	 */
	public static function apply_css( string $css, string $source, string $stylesheet, int $run_id ): array {
		$theme = wp_get_theme( $stylesheet );
		$css   = trim( $css );
		if ( ! $theme->exists() || '' === $css ) {
			return array();
		}
		// Written directly, so the global styles REST validation (no HTML markup) is repeated here.
		$has_markup = (bool) preg_match( '#</?\w+#', $css );
		if ( $has_markup ) {
			return array( sprintf( 'CSS of %s was not carried over: it contains HTML markup.', $source ) );
		}
		$block    = sprintf( "/* ByeByeBuilder: CSS of %s for the converted content */\n%s\n/* End ByeByeBuilder */", str_replace( '*/', '', $source ), $css );
		$existing = \WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( $theme, false );
		$current  = (string) ( self::decode( (string) ( $existing['post_content'] ?? '' ) )['styles']['css'] ?? '' );
		if ( str_contains( $current, $block ) ) {
			return array();
		}
		$error = self::write(
			$theme,
			static function ( array $content ) use ( $block ): array {
				$before                   = trim( (string) ( $content['styles']['css'] ?? '' ) );
				$content['styles']['css'] = '' === $before ? $block : $before . "\n\n" . $block;
				return $content;
			},
			array(
				'css'    => $block,
				'source' => $source,
			),
			$run_id
		);
		if ( '' !== $error ) {
			return array( $error );
		}
		return array( sprintf( 'CSS of %s for classes used in the content added to the theme\'s custom CSS.', $source ) );
	}

	/**
	 * Writes the user global styles of a theme (creating them if needed) and
	 * records a created item. Returns an error note, '' on success.
	 *
	 * @param \WP_Theme            $theme  Target theme.
	 * @param \Closure             $change Gets and returns the content (array).
	 * @param array<string, mixed> $report What was written.
	 * @param int                  $run_id Convert run.
	 */
	private static function write( \WP_Theme $theme, \Closure $change, array $report, int $run_id ): string {
		$existing = \WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( $theme, false );
		$created  = 0 === (int) ( $existing['ID'] ?? 0 );
		$post     = $created ? \WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( $theme, true ) : $existing;
		$post_id  = (int) ( $post['ID'] ?? 0 );
		if ( $post_id <= 0 ) {
			return 'Global styles were not changed: they could not be created.';
		}
		$content = (array) $change( self::decode( (string) $post['post_content'] ) );
		$saved   = self::save( $post_id, $content );
		if ( ! $saved ) {
			return 'Global styles were not changed: they could not be saved.';
		}
		Items::add( $run_id, self::OBJECT_TYPE, $post_id, 'converted', $report + array( 'created_post' => $created ), array( 'target_id' => $post_id ) );
		Logger::change(
			'global_styles.write',
			array(
				'run_id'      => $run_id,
				'object_type' => self::OBJECT_TYPE,
				'object_id'   => $post_id,
				'details'     => array_keys( $report ),
			)
		);
		return '';
	}

	/**
	 * Takes the written values back out unless they were changed since.
	 * Deletes the global styles post when the run created it and nothing else is in it.
	 *
	 * @param array<int, array<string, mixed>> $items  global_styles items with status converted.
	 * @param int                              $run_id Restore run.
	 * @return array{removed: int, kept: array<int, string>}
	 */
	public static function restore( array $items, int $run_id ): array {
		$removed = 0;
		$kept    = array();
		// Posts one of the items created (several items of a run can share the post).
		$created_posts = array();
		foreach ( $items as $item ) {
			if ( ! empty( $item['report']['created_post'] ) ) {
				$created_posts[ (int) $item['target_id'] ] = true;
			}
		}
		foreach ( $items as $item ) {
			$post_id = (int) $item['target_id'];
			$post    = get_post( $post_id );
			if ( ! $post instanceof \WP_Post ) {
				Items::update( (int) $item['id'], array( 'status' => 'restored' ) );
				continue;
			}
			$report   = (array) ( $item['report'] ?? array() );
			$content  = self::decode( (string) $post->post_content );
			$changed  = 0;
			$viewport = (array) ( $report['viewport'] ?? array() );
			if ( array() !== $viewport ) {
				$is_same = ( $content['settings']['viewport'] ?? null ) === $viewport;
				if ( $is_same ) {
					self::remove( $content, array( 'settings', 'viewport' ) );
				} else {
					++$changed;
				}
			}
			foreach ( (array) ( $report['styles'] ?? array() ) as $path => $value ) {
				$keys    = explode( '.', (string) $path );
				$is_same = self::get( $content, $keys ) === $value;
				if ( $is_same ) {
					self::remove( $content, $keys );
				} else {
					++$changed;
				}
			}
			$css = (string) ( $report['css'] ?? '' );
			if ( '' !== $css ) {
				$current = (string) ( $content['styles']['css'] ?? '' );
				if ( str_contains( $current, $css ) ) {
					$rest = trim( str_replace( $css, '', $current ) );
					if ( '' === $rest ) {
						self::remove( $content, array( 'styles', 'css' ) );
					} else {
						$content['styles']['css'] = $rest;
					}
				} else {
					++$changed;
				}
			}
			if ( $changed > 0 ) {
				$kept[ $post_id ] = 'global styles changed after conversion';
			}
			$only_markers = array() === array_diff_key( $content, array_flip( array( 'version', 'isGlobalStylesUserThemeJSON' ) ) );
			$delete_post  = isset( $created_posts[ $post_id ] ) && $only_markers;
			if ( $delete_post ) {
				wp_delete_post( $post_id, true );
			} else {
				self::save( $post_id, $content );
			}
			Items::update( (int) $item['id'], array( 'status' => 'restored' ) );
			Logger::change(
				'global_styles.restore',
				array(
					'run_id'      => $run_id,
					'item_id'     => (int) $item['id'],
					'object_type' => self::OBJECT_TYPE,
					'object_id'   => $post_id,
				)
			);
			++$removed;
		}
		\WP_Theme_JSON_Resolver::clean_cached_data();
		return array(
			'removed' => $removed,
			'kept'    => $kept,
		);
	}

	/**
	 * Viewport settings from breakpoints; empty when they are not usable.
	 *
	 * @param array{mobile: int, tablet: int} $breakpoints Breakpoints in px.
	 * @return array{mobile?: string, tablet?: string}
	 */
	public static function viewport( array $breakpoints ): array {
		$mobile   = (int) $breakpoints['mobile'];
		$tablet   = (int) $breakpoints['tablet'];
		$is_order = $mobile > 0 && $tablet > $mobile;
		if ( ! $is_order ) {
			return array();
		}
		return array(
			'mobile' => $mobile . 'px',
			'tablet' => $tablet . 'px',
		);
	}

	/**
	 * Site styles as theme.json paths (styles.…) with values; font families
	 * become the theme's presets (or Font Library fonts), others are reported.
	 *
	 * @param array<string, array<string, string>> $site_styles Site styles.
	 * @param \WP_Theme                            $theme       Target theme.
	 * @param array<int, string>                   $notes       Notes (appended).
	 * @return array<string, string>
	 */
	public static function style_paths( array $site_styles, \WP_Theme $theme, array &$notes ): array {
		$fonts   = self::font_presets( $theme );
		$missing = array();
		$paths   = array();
		foreach ( SiteStyles::clean( $site_styles ) as $element => $values ) {
			$prefix = array_merge( array( 'styles' ), SiteStyles::ELEMENTS[ $element ] );
			foreach ( $values as $property => $value ) {
				if ( 'typography.fontFamily' === $property ) {
					$name   = self::first_family( $value );
					$preset = $fonts[ strtolower( $name ) ] ?? '';
					if ( '' === $preset ) {
						$missing[ $name ] = true;
						continue;
					}
					$value = 'var:preset|font-family|' . $preset;
				}
				$paths[ implode( '.', array_merge( $prefix, explode( '.', $property ) ) ) ] = $value;
			}
		}
		if ( array() !== $missing ) {
			$notes[] = sprintf( 'Fonts not carried over, %s does not offer them (install them with the Font Library): %s.', $theme->get( 'Name' ), implode( ', ', array_keys( $missing ) ) );
		}
		return $paths;
	}

	/**
	 * Viewport to write, or empty (with a note why not).
	 *
	 * @param array{mobile: int, tablet: int} $breakpoints Breakpoints.
	 * @param \WP_Theme                       $theme       Target theme.
	 * @param array<string, mixed>            $content     Current user global styles.
	 * @param array<int, string>              $notes       Notes (appended).
	 * @return array{mobile?: string, tablet?: string}
	 */
	private static function wanted_viewport( array $breakpoints, \WP_Theme $theme, array $content, array &$notes ): array {
		$viewport = self::viewport( $breakpoints );
		if ( array() === $viewport ) {
			return array();
		}
		$theme_values = self::from_files( $theme, array( 'settings', 'viewport' ) );
		if ( ! empty( $theme_values ) ) {
			$notes[] = sprintf( 'Breakpoints were not changed: %s sets its own.', $theme->get( 'Name' ) );
			return array();
		}
		$user_values = $content['settings']['viewport'] ?? null;
		if ( $user_values === $viewport ) {
			return array();
		}
		if ( ! empty( $user_values ) ) {
			$notes[] = 'Breakpoints were not changed: the site already sets its own.';
			return array();
		}
		return $viewport;
	}

	/**
	 * Style values to write: those the user has not set differently in Styles.
	 *
	 * @param array<string, array<string, string>> $site_styles Site styles.
	 * @param \WP_Theme                            $theme       Target theme.
	 * @param array<string, mixed>                 $content     Current user global styles.
	 * @param array<int, string>                   $notes       Notes (appended).
	 * @return array<string, string>
	 */
	private static function wanted_styles( array $site_styles, \WP_Theme $theme, array $content, array &$notes ): array {
		$wanted = array();
		$kept   = 0;
		foreach ( self::style_paths( $site_styles, $theme, $notes ) as $path => $value ) {
			$current  = self::get( $content, explode( '.', $path ) );
			$is_same  = $current === $value;
			$is_users = null !== $current && ! $is_same;
			if ( $is_users ) {
				++$kept;
			}
			if ( null === $current ) {
				$wanted[ $path ] = $value;
			}
		}
		if ( $kept > 0 ) {
			$notes[] = sprintf( 'Site styles: %d value(s) the site already sets in Styles were kept.', $kept );
		}
		return $wanted;
	}

	/**
	 * Readable labels of the written style paths.
	 *
	 * @param array<string, string> $styles Paths and values.
	 * @return array<int, string>
	 */
	public static function labels( array $styles ): array {
		$labels = array();
		foreach ( array_keys( $styles ) as $path ) {
			$keys       = explode( '.', $path );
			$element    = 'elements' === ( $keys[1] ?? '' ) ? (string) $keys[2] : 'body';
			$is_heading = 'heading' === $element || (bool) preg_match( '/^h[1-6]$/', $element );
			$label      = match ( true ) {
				$is_heading           => 'headings',
				'link' === $element   => 'links',
				'button' === $element => 'buttons',
				default               => 'page',
			};
			$labels[ $label ] = true;
		}
		return array_keys( $labels );
	}

	/**
	 * Font families the theme offers (theme.json presets, plus fonts the user
	 * activated with the Font Library), by lower-case family name → slug.
	 *
	 * @param \WP_Theme $theme Theme.
	 * @return array<string, string>
	 */
	private static function font_presets( \WP_Theme $theme ): array {
		$families = (array) self::from_files( $theme, array( 'settings', 'typography', 'fontFamilies' ) );
		$user     = \WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( $theme, false );
		$content  = self::decode( (string) ( $user['post_content'] ?? '' ) );
		foreach ( (array) ( $content['settings']['typography']['fontFamilies'] ?? array() ) as $entry ) {
			// Stored per origin (theme, custom) or as a plain list.
			$is_family = is_array( $entry ) && isset( $entry['slug'] );
			$families  = array_merge( $families, $is_family ? array( $entry ) : (array) $entry );
		}
		$presets = array();
		foreach ( $families as $family ) {
			$slug = (string) ( $family['slug'] ?? '' );
			if ( '' === $slug ) {
				continue;
			}
			$names = array( (string) ( $family['name'] ?? '' ), self::first_family( (string) ( $family['fontFamily'] ?? '' ) ) );
			foreach ( $names as $name ) {
				if ( '' !== $name ) {
					$presets[ strtolower( $name ) ] ??= $slug;
				}
			}
		}
		return $presets;
	}

	/**
	 * First family of a font-family value, without quotes.
	 *
	 * @param string $value CSS font-family.
	 */
	private static function first_family( string $value ): string {
		$first = explode( ',', $value )[0];
		return trim( $first, " \t\"'" );
	}

	/**
	 * A value from the theme's theme.json file, else its parent's.
	 *
	 * @param \WP_Theme          $theme Theme.
	 * @param array<int, string> $keys  Path.
	 * @return mixed
	 */
	private static function from_files( \WP_Theme $theme, array $keys ) {
		$files = array( $theme->get_file_path( 'theme.json' ) );
		if ( $theme->parent() ) {
			$files[] = $theme->parent()->get_file_path( 'theme.json' );
		}
		foreach ( $files as $file ) {
			$data  = is_readable( $file ) ? self::decode( (string) file_get_contents( $file ) ) : array(); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local theme file.
			$value = self::get( $data, $keys );
			if ( ! empty( $value ) ) {
				return $value;
			}
		}
		return null;
	}

	/**
	 * Nested value.
	 *
	 * @param array<string, mixed> $data Data.
	 * @param array<int, string>   $keys Path.
	 * @return mixed
	 */
	private static function get( array $data, array $keys ) {
		$value = $data;
		foreach ( $keys as $key ) {
			if ( ! is_array( $value ) || ! array_key_exists( $key, $value ) ) {
				return null;
			}
			$value = $value[ $key ];
		}
		return $value;
	}

	/**
	 * Sets a nested value.
	 *
	 * @param array<string, mixed> $data  Data.
	 * @param array<int, string>   $keys  Path.
	 * @param mixed                $value Value.
	 */
	private static function set( array &$data, array $keys, $value ): void {
		$key = (string) array_shift( $keys );
		if ( array() === $keys ) {
			$data[ $key ] = $value;
			return;
		}
		$child = isset( $data[ $key ] ) && is_array( $data[ $key ] ) ? $data[ $key ] : array();
		self::set( $child, $keys, $value );
		$data[ $key ] = $child;
	}

	/**
	 * Removes a nested value and the arrays it leaves empty.
	 *
	 * @param array<string, mixed> $data Data.
	 * @param array<int, string>   $keys Path.
	 */
	private static function remove( array &$data, array $keys ): void {
		$key = (string) array_shift( $keys );
		if ( ! array_key_exists( $key, $data ) ) {
			return;
		}
		if ( array() === $keys ) {
			unset( $data[ $key ] );
			return;
		}
		if ( ! is_array( $data[ $key ] ) ) {
			return;
		}
		$child = $data[ $key ];
		self::remove( $child, $keys );
		if ( array() === $child ) {
			unset( $data[ $key ] );
		} else {
			$data[ $key ] = $child;
		}
	}

	/**
	 * Decodes theme.json content.
	 *
	 * @param string $json JSON.
	 * @return array<string, mixed>
	 */
	private static function decode( string $json ): array {
		$data = json_decode( $json, true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Saves global styles content.
	 *
	 * @param int                  $post_id Post ID.
	 * @param array<string, mixed> $content Content.
	 */
	private static function save( int $post_id, array $content ): bool {
		$json    = (string) wp_json_encode( $content );
		$updated = wp_update_post(
			wp_slash(
				array(
					'ID'           => $post_id,
					'post_content' => $json,
				)
			),
			true
		);
		\WP_Theme_JSON_Resolver::clean_cached_data();
		return ! is_wp_error( $updated );
	}
}
