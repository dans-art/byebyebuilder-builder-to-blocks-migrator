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
 * - fonts of the builder, activated for the theme (D42).
 * Created items record what was written; restore takes out
 * every value that is still as written.
 */
final class GlobalStyles {

	/**
	 * Item object type.
	 */
	public const OBJECT_TYPE = 'global_styles';

	/**
	 * Blocks the converter writes whose theme defaults would change the builder's look.
	 */
	private const RESET_BLOCKS = array(
		'core/accordion-heading',
		'core/accordion-item',
		'core/accordion-panel',
		'core/button',
		'core/gallery',
		'core/heading',
		'core/image',
		'core/navigation',
		'core/post-author-name',
		'core/post-comments-link',
		'core/post-date',
		'core/post-excerpt',
		'core/post-featured-image',
		'core/post-navigation-link',
		'core/post-terms',
		'core/post-title',
		'core/query-pagination',
		'core/query-title',
		'core/quote',
		'core/separator',
		'core/social-links',
	);

	/**
	 * Blocks whose links look like the block's own text.
	 */
	private const OWN_LINKS = array( 'core/heading', 'core/navigation', 'core/post-title', 'core/site-title' );

	private const RESET_TYPOGRAPHY = array( 'fontFamily', 'fontSize', 'fontStyle', 'fontWeight', 'letterSpacing', 'lineHeight', 'textTransform' );

	/**
	 * Blocks whose extra CSS in the theme draws things the builder does not have
	 * (quote marks, boxes around tags).
	 */
	private const RESET_CSS = array( 'core/quote', 'core/post-terms' );

	/**
	 * Where the Font Library activates fonts for a theme.
	 */
	private const CUSTOM_FONTS = array( 'settings', 'typography', 'fontFamilies', 'custom' );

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
	 * Activates a font for the theme, like the Font Library does (D42).
	 *
	 * @param array<string, mixed> $family  Family: name, slug, fontFamily, fontFace.
	 * @param int                  $post_id Font Library post the run created for it (0 = it was there before).
	 * @param \WP_Theme            $theme   Target theme.
	 * @param int                  $run_id  Convert run.
	 * @return string Error note, '' on success.
	 */
	public static function add_font( array $family, int $post_id, \WP_Theme $theme, int $run_id ): string {
		return self::write(
			$theme,
			static function ( array $content ) use ( $family ): array {
				$fonts   = (array) self::get( $content, self::CUSTOM_FONTS );
				$fonts[] = $family;
				self::set( $content, self::CUSTOM_FONTS, $fonts );
				return $content;
			},
			array(
				'font'      => $family,
				'font_post' => $post_id,
			),
			$run_id
		);
	}

	/**
	 * Takes a font back out: its activation, and the Font Library post (with
	 * its files) when the run created it. A font that is still used, or was
	 * changed since, stays.
	 *
	 * @param array<string, mixed> $content Global styles content (changed).
	 * @param array<string, mixed> $report  Item report.
	 * @return string Why the font was kept, '' when it was removed.
	 */
	private static function remove_font( array &$content, array $report ): string {
		$family  = (array) $report['font'];
		$slug    = (string) ( $family['slug'] ?? '' );
		$fonts   = array_values( (array) self::get( $content, self::CUSTOM_FONTS ) );
		$index   = array_search( $slug, array_column( $fonts, 'slug' ), true );
		$is_same = false === $index || $fonts[ $index ] == $family; // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- The editor may reorder the keys.
		$is_used = self::uses_font( $slug, (string) wp_json_encode( $content['styles'] ?? array() ) );
		if ( ! $is_same || $is_used ) {
			return sprintf( 'font %s is still used or was changed', (string) ( $family['name'] ?? $slug ) );
		}
		if ( false !== $index ) {
			unset( $fonts[ $index ] );
			if ( array() === $fonts ) {
				self::remove( $content, self::CUSTOM_FONTS );
			} else {
				self::set( $content, self::CUSTOM_FONTS, array_values( $fonts ) );
			}
		}
		$post_id   = (int) ( $report['font_post'] ?? 0 );
		$is_family = $post_id > 0 && 'wp_font_family' === get_post_type( $post_id );
		if ( $is_family ) {
			wp_delete_post( $post_id, true );
		}
		return '';
	}

	/**
	 * Whether the styles or any content use a font preset.
	 *
	 * @param string $slug   Font slug.
	 * @param string $styles Styles of the theme (JSON).
	 */
	private static function uses_font( string $slug, string $styles ): bool {
		global $wpdb;
		$in_styles = str_contains( $styles, 'font-family|' . $slug . '"' ) || str_contains( $styles, 'font-family--' . $slug . ')' );
		if ( $in_styles ) {
			return true;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time check on restore.
		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type NOT IN ('revision','wp_global_styles','wp_font_family','wp_font_face') AND post_status NOT IN ('trash','auto-draft') AND ( post_content LIKE %s OR post_content LIKE %s ) LIMIT 1",
				'%' . $wpdb->esc_like( '"fontFamily":"' . $slug . '"' ) . '%',
				'%' . $wpdb->esc_like( 'has-' . $slug . '-font-family' ) . '%'
			)
		);
		return null !== $found;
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
		// Latest first: the styles that use a font go before the font.
		usort( $items, static fn( array $a, array $b ): int => (int) $b['id'] <=> (int) $a['id'] );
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
			$font_kept = isset( $report['font'] ) ? self::remove_font( $content, $report ) : '';
			if ( '' !== $font_kept ) {
				$kept[ $post_id ] = isset( $kept[ $post_id ] ) ? $kept[ $post_id ] . '; ' . $font_kept : $font_kept;
			}
			if ( $changed > 0 ) {
				$reason           = 'global styles changed after conversion';
				$kept[ $post_id ] = isset( $kept[ $post_id ] ) ? $kept[ $post_id ] . '; ' . $reason : $reason;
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
			$has_input = is_wp_version_compatible( '6.9' );
			if ( 'input' === $element && ! $has_input ) {
				continue;
			}
			$prefix = match ( $element ) {
				SiteStyles::LAYOUT  => array( 'settings', 'layout' ),
				SiteStyles::SCALING => array( 'settings', 'typography' ),
				default             => array_merge( array( 'styles' ), SiteStyles::ELEMENTS[ $element ] ),
			};
			foreach ( $values as $property => $value ) {
				if ( 'typography.fontFamily' === $property ) {
					$name      = self::first_family( $value );
					$preset    = $fonts[ strtolower( $name ) ] ?? '';
					$is_system = str_starts_with( $value, '-apple-system' ) || str_starts_with( $value, 'system-ui' );
					if ( $is_system ) {
						// Fonts of the visitor's device need no font of the theme.
						$paths[ implode( '.', array_merge( $prefix, explode( '.', $property ) ) ) ] = $value;
						continue;
					}
					if ( '' === $preset ) {
						$missing[ $name ] = true;
						continue;
					}
					$value = 'var:preset|font-family|' . $preset;
				}
				$is_switch = SiteStyles::SCALING === $element && 'false' === $value;
				$value     = $is_switch ? false : $value;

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
	 * Takes back what the target theme adds to single blocks (own fonts, rounded
	 * images, margins): the builder's elements start without it and bring their
	 * own values. Only values the theme really sets are touched.
	 *
	 * @param \WP_Theme             $theme Target theme.
	 * @param array<string, string> $paths Builder values to write; they win.
	 * @return array<string, string> Path → neutral value.
	 */
	private static function theme_resets( \WP_Theme $theme, array $paths ): array {
		$blocks = (array) self::from_files( $theme, array( 'styles', 'blocks' ) );
		$resets = array();
		// The builder's link typography is for links in text: menus and titles keep their own.
		foreach ( self::RESET_TYPOGRAPHY as $field ) {
			if ( ! isset( $paths[ 'styles.elements.link.typography.' . $field ] ) ) {
				continue;
			}
			foreach ( self::OWN_LINKS as $name ) {
				$resets[ 'styles.blocks.' . $name . '.elements.link.typography.' . $field ] = 'inherit';
			}
		}
		foreach ( self::RESET_BLOCKS as $name ) {
			$prefix = 'styles.blocks.' . $name . '.';
			foreach ( self::RESET_TYPOGRAPHY as $field ) {
				if ( isset( $blocks[ $name ]['typography'][ $field ] ) ) {
					$resets[ $prefix . 'typography.' . $field ] = 'inherit';
				}
			}
			foreach ( array( 'top', 'bottom' ) as $side ) {
				if ( isset( $blocks[ $name ]['spacing']['margin'][ $side ] ) ) {
					$resets[ $prefix . 'spacing.margin.' . $side ] = '0px';
				}
			}
			foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
				if ( isset( $blocks[ $name ]['spacing']['padding'][ $side ] ) ) {
					$resets[ $prefix . 'spacing.padding.' . $side ] = '0px';
				}
				if ( isset( $blocks[ $name ]['border'][ $side ]['width'] ) ) {
					$resets[ $prefix . 'border.' . $side . '.width' ] = '0px';
				}
			}
			if ( isset( $blocks[ $name ]['color']['background'] ) ) {
				$resets[ $prefix . 'color.background' ] = 'transparent';
			}
			foreach ( (array) ( $blocks[ $name ]['elements'] ?? array() ) as $element => $values ) {
				foreach ( self::RESET_TYPOGRAPHY as $field ) {
					if ( isset( $values['typography'][ $field ] ) ) {
						$resets[ $prefix . 'elements.' . $element . '.typography.' . $field ] = 'inherit';
					}
				}
			}
			foreach ( (array) ( $blocks[ $name ]['variations'] ?? array() ) as $variation => $values ) {
				$is_line_css = 'core/separator' === $name && isset( $values['css'] );
				if ( $is_line_css ) {
					$resets[ $prefix . 'variations.' . $variation . '.css' ] = '';
				}
			}
			$has_css = in_array( $name, self::RESET_CSS, true ) && isset( $blocks[ $name ]['css'] );
			if ( $has_css ) {
				$resets[ $prefix . 'css' ] = '';
			}
			// The space between menu items comes from the builder, also in vertical menus.
			$menu_css = 'core/navigation' === $name ? (string) ( $blocks[ $name ]['css'] ?? '' ) : '';
			$no_gap   = (string) preg_replace( '/(?<=__container\{)row-gap:[^;}]*;?/', '', $menu_css );
			if ( $no_gap !== $menu_css ) {
				$resets[ $prefix . 'css' ] = $no_gap;
			}
			$radius = $blocks[ $name ]['border']['radius'] ?? null;
			if ( is_string( $radius ) && ! isset( $paths[ $prefix . 'border.radius.topLeft' ] ) ) {
				$resets[ $prefix . 'border.radius' ] = '0px';
			}
		}
		return $resets;
	}

	/**
	 * Themes may style the button block on top of the button element; the block
	 * then gets the builder's button values too, or they would not show.
	 *
	 * @param array<string, string> $paths Paths to write.
	 * @param \WP_Theme             $theme Target theme.
	 * @return array<string, string>
	 */
	private static function button_block( array $paths, \WP_Theme $theme ): array {
		$element  = 'styles.elements.button.';
		$is_block = array() !== (array) self::from_files( $theme, array( 'styles', 'blocks', 'core/button' ) );
		$values   = array();
		foreach ( $is_block ? $paths : array() as $path => $value ) {
			$is_button = str_starts_with( $path, $element ) && ! str_contains( $path, ':' );
			if ( $is_button ) {
				$values[ 'styles.blocks.core/button.' . substr( $path, strlen( $element ) ) ] = $value;
			}
		}
		return $values;
	}

	/**
	 * The same for form fields a theme styles in single blocks (comments, search).
	 *
	 * @param array<string, string> $paths Paths to write.
	 * @param \WP_Theme             $theme Target theme.
	 * @return array<string, string>
	 */
	private static function form_blocks( array $paths, \WP_Theme $theme ): array {
		$element = 'styles.elements.textInput.';
		$values  = array();
		foreach ( (array) self::from_files( $theme, array( 'styles', 'blocks' ) ) as $name => $block ) {
			if ( ! isset( $block['elements']['textInput'] ) ) {
				continue;
			}
			foreach ( $paths as $path => $value ) {
				if ( str_starts_with( $path, $element ) ) {
					$values[ 'styles.blocks.' . $name . '.elements.textInput.' . substr( $path, strlen( $element ) ) ] = $value;
				}
			}
		}
		return $values;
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
		$paths  = self::style_paths( $site_styles, $theme, $notes );
		$paths += array() === $paths ? array() : self::button_block( $paths, $theme );
		$paths += array() === $paths ? array() : self::form_blocks( $paths, $theme );
		$paths += array() === $paths ? array() : self::theme_resets( $theme, $paths );
		foreach ( $paths as $path => $value ) {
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
			$is_reset   = 'blocks' === ( $keys[1] ?? '' );
			$label      = match ( true ) {
				'typography' === ( $keys[1] ?? '' ) && 'settings' === $keys[0] => 'font scaling',
				'settings' === $keys[0] => 'content width',
				$is_reset             => 'block defaults',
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
	public static function font_presets( \WP_Theme $theme ): array {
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
