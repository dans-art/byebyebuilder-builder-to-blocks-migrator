<?php
/**
 * Builder custom CSS rewritten for block custom CSS (D48).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Convert;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress nests block custom CSS (style.css) by splitting it at `&`: it
 * understands declarations for the block itself and flat `& <selector> { … }`
 * rules, nothing else. Builder CSS is rewritten into that form: `selector`
 * (Elementor's name for the element) becomes `&`, selector lists become one
 * rule per selector. What block CSS cannot hold is returned separately so it
 * can be reported for copying: at-rules (@media, @keyframes, …), rules that
 * do not target the element, and values containing `&`.
 */
final class BlockCss {

	/**
	 * Properties a desktop-only rule may set on the block itself: on tablets
	 * and phones they are set back to `initial`, which for these is what the
	 * block has without the rule (D100). Spacing is left out: core's layout
	 * classes set it on the same element, `initial` would wipe that.
	 */
	private const UNDO_SAFE = array( 'width', 'height', 'min-width', 'max-width', 'min-height', 'max-height' );

	/**
	 * Width a media query is checked at for desktops (px); tablets and phones
	 * use the middle of their range.
	 */
	private const DESKTOP_WIDTH = 1440;

	/**
	 * Rewrites CSS.
	 *
	 * @param string $css  Builder CSS.
	 * @param bool   $page Page CSS: rules without `selector` apply inside the
	 *                     page, so they are scoped to the block that wraps it.
	 * @return array{css: string, rest: string} Block CSS and the CSS it cannot hold.
	 */
	public static function convert( string $css, bool $page = false ): array {
		$css   = (string) preg_replace( '#/\*.*?\*/#s', '', $css );
		$root  = array();
		$rules = array();
		$rest  = array();
		foreach ( self::statements( $css ) as $statement ) {
			[ $prelude, $body ] = $statement;
			$is_at_rule         = str_starts_with( $prelude, '@' );
			$has_ampersand      = str_contains( $body, '&' ) || str_contains( $prelude, '&' );
			// Core reads a block's CSS as flat rules: a nested block in a body cannot be held.
			$has_nested_block = str_contains( $body, '{' );
			if ( $is_at_rule || $has_ampersand || $has_nested_block ) {
				$rest[] = $prelude . ' {' . $body . '}';
				continue;
			}
			foreach ( self::selectors( $prelude ) as $selector ) {
				$nested = self::nested( $selector, $page );
				if ( null === $nested ) {
					$rest[] = $selector . ' {' . $body . '}';
				} elseif ( '' === $nested ) {
					$root[] = self::declarations( $body );
				} else {
					$rules[] = '&' . $nested . ' {' . trim( $body ) . '}';
				}
			}
		}
		$block = array();
		$root  = array_filter( $root, static fn( string $part ): bool => '' !== $part );
		if ( array() !== $root ) {
			$block[] = implode( "\n", $root );
		}
		return array(
			'css'  => trim( implode( "\n", array_merge( $block, $rules ) ) ),
			'rest' => trim( implode( "\n", $rest ) ),
		);
	}

	/**
	 * Like convert(), with media queries on the screen width carried over to
	 * the per-screen CSS of tablets and phones (D100, WP 7.2+). A query counts
	 * for a screen when it holds at the screen's middle width (desktop:
	 * 1440px). Rules for tablets and/or phones go to their CSS; rules for all
	 * screens to the block CSS; rules that include desktops but not all
	 * screens go to the block CSS and are undone on the other screens, when
	 * they only size the block itself (UNDO_SAFE). Everything else is rest.
	 *
	 * @param string                          $css         Builder CSS.
	 * @param array{mobile: int, tablet: int} $breakpoints The builder's largest phone and tablet widths (px).
	 * @return array{css: string, rest: string, tablet: string, mobile: string}
	 */
	public static function convert_screens( string $css, array $breakpoints ): array {
		$css     = (string) preg_replace( '#/\*.*?\*/#s', '', $css );
		$plain   = array();
		$extra   = array();
		$rest    = array();
		$screens = array(
			'tablet' => array(),
			'mobile' => array(),
		);
		foreach ( self::statements( $css ) as $statement ) {
			[ $prelude, $body ] = $statement;
			$applies            = self::media_screens( $prelude, $breakpoints );
			$original           = $prelude . ' {' . $body . '}';
			if ( null === $applies ) {
				$plain[] = $original;
				continue;
			}
			// A query that holds at none of the screens' widths (e.g. only on wide desktops) is reported.
			if ( array() === $applies ) {
				$rest[] = $original;
				continue;
			}
			$inner = self::convert( $body );
			if ( '' !== $inner['rest'] ) {
				$rest[] = $prelude . ' {' . $inner['rest'] . '}';
			}
			if ( '' === $inner['css'] ) {
				continue;
			}
			$on_desktop = in_array( 'desktop', $applies, true );
			$off        = array_values( array_diff( array( 'tablet', 'mobile' ), $applies ) );
			if ( ! $on_desktop ) {
				foreach ( $applies as $screen ) {
					$screens[ $screen ][] = $inner['css'];
				}
				continue;
			}
			if ( array() === $off ) {
				$extra[] = $inner['css'];
				continue;
			}
			$undo = self::undo( $inner['css'] );
			if ( null === $undo ) {
				$rest[] = $original;
				continue;
			}
			$extra[] = $inner['css'];
			foreach ( $off as $screen ) {
				$screens[ $screen ][] = $undo;
			}
		}
		$main  = self::convert( implode( "\n", $plain ) );
		$block = $main['css'];
		foreach ( $extra as $part ) {
			$block = self::merge( $block, $part );
		}
		$per_screen = array();
		foreach ( $screens as $screen => $parts ) {
			$joined = '';
			foreach ( $parts as $part ) {
				$joined = self::merge( $joined, $part );
			}
			$per_screen[ $screen ] = $joined;
		}
		$all_rest = array_filter( array_merge( array( $main['rest'] ), $rest ), static fn( string $part ): bool => '' !== $part );
		return array(
			'css'    => $block,
			'rest'   => trim( implode( "\n", $all_rest ) ),
			'tablet' => $per_screen['tablet'],
			'mobile' => $per_screen['mobile'],
		);
	}

	/**
	 * Screens a media query on the screen width holds for (desktop, tablet,
	 * mobile), or null when the statement is not such a query: only `screen`
	 * or `all` with `min-width` / `max-width` in px are read.
	 *
	 * @param string                          $prelude     Statement prelude.
	 * @param array{mobile: int, tablet: int} $breakpoints Breakpoints (px).
	 * @return array<int, string>|null
	 */
	private static function media_screens( string $prelude, array $breakpoints ): ?array {
		$is_media = (bool) preg_match( '/^@media\s+(.+)$/is', $prelude, $found );
		if ( ! $is_media ) {
			return null;
		}
		$query = strtolower( trim( (string) $found[1] ) );
		$query = trim( (string) preg_replace( '/^(only\s+)?(screen|all)(\s+and\b|$)/', '', $query ) );
		$min   = 0.0;
		$max   = INF;
		$parts = '' === $query ? array() : preg_split( '/\s+and\s+/', $query );
		foreach ( (array) $parts as $condition ) {
			$is_width = (bool) preg_match( '/^\(\s*(min|max)-width\s*:\s*(\d+(?:\.\d+)?)px\s*\)$/', (string) $condition, $width );
			if ( ! $is_width ) {
				return null;
			}
			$value = (float) $width[2];
			if ( 'min' === $width[1] ) {
				$min = max( $min, $value );
			} else {
				$max = min( $max, $value );
			}
		}
		$mobile  = max( 1, (int) ( $breakpoints['mobile'] ?? 767 ) );
		$tablet  = max( $mobile + 1, (int) ( $breakpoints['tablet'] ?? 1024 ) );
		$middles = array(
			'desktop' => (float) max( $tablet + 1, self::DESKTOP_WIDTH ),
			'tablet'  => ( $mobile + 1 + $tablet ) / 2,
			'mobile'  => $mobile / 2,
		);
		$applies = array();
		foreach ( $middles as $screen => $width_at ) {
			$holds = $width_at >= $min && $width_at <= $max;
			if ( $holds ) {
				$applies[] = $screen;
			}
		}
		return $applies;
	}

	/**
	 * CSS that sets the block's own sizing back to `initial`, or null when the
	 * rules do more than size the block itself (UNDO_SAFE) or use !important.
	 *
	 * @param string $css Block CSS from convert().
	 */
	private static function undo( string $css ): ?string {
		[ $own, $rules ] = self::split( $css );
		$is_own_only     = '' === $rules && '' !== $own;
		if ( ! $is_own_only || str_contains( $own, '!important' ) ) {
			return null;
		}
		$undo = '';
		foreach ( explode( ';', $own ) as $declaration ) {
			if ( '' === trim( $declaration ) ) {
				continue;
			}
			$colon = strpos( $declaration, ':' );
			$name  = false === $colon ? '' : strtolower( trim( substr( $declaration, 0, $colon ) ) );
			if ( ! in_array( $name, self::UNDO_SAFE, true ) ) {
				return null;
			}
			$undo .= $name . ':initial;';
		}
		return '' !== $undo ? $undo : null;
	}

	/**
	 * Whether CSS can be stored as block or global styles CSS. Core skips CSS
	 * that looks like HTML markup (`</?\w+`, as the global styles REST API
	 * validates) when it renders, so it is reported instead of silently lost;
	 * the rest closes off script-like values.
	 *
	 * @param string $css CSS.
	 */
	public static function is_safe( string $css ): bool {
		$css        = (string) preg_replace( '#/\*.*?\*/#s', '', $css );
		$has_markup = (bool) preg_match( '#</?\w+#', $css );
		$has_script = (bool) preg_match( '#expression\s*\(|javascript:#i', $css );
		return ! $has_markup && ! $has_script;
	}

	/**
	 * Joins two block CSS strings. Core reads the declarations before the
	 * first `&` as the block's own, so those of both come first.
	 *
	 * @param string $first  Block CSS.
	 * @param string $second Block CSS added after it.
	 */
	public static function merge( string $first, string $second ): string {
		[ $first_root, $first_rules ]   = self::split( $first );
		[ $second_root, $second_rules ] = self::split( $second );
		$root                           = array_filter( array( $first_root, $second_root ), static fn( string $part ): bool => '' !== $part );
		$rules                          = array_filter( array( $first_rules, $second_rules ), static fn( string $part ): bool => '' !== $part );
		return trim( implode( "\n", array_merge( $root, $rules ) ) );
	}

	/**
	 * Block CSS as its own declarations (terminated) and its `&` rules.
	 *
	 * @param string $css Block CSS.
	 * @return array{0: string, 1: string}
	 */
	private static function split( string $css ): array {
		$css   = trim( $css );
		$at    = strpos( $css, '&' );
		$root  = false === $at ? $css : substr( $css, 0, $at );
		$rules = false === $at ? '' : substr( $css, $at );
		return array( self::declarations( $root ), trim( $rules ) );
	}

	/**
	 * Declarations ending with a semicolon, so more can follow ('' when none).
	 *
	 * @param string $body Declarations.
	 */
	private static function declarations( string $body ): string {
		$body = trim( $body );
		if ( '' === $body ) {
			return '';
		}
		return str_ends_with( $body, ';' ) ? $body : $body . ';';
	}

	/**
	 * The part of a selector after `&`: '' for the element itself, null when
	 * the selector does not target the element (or its page).
	 *
	 * @param string $selector One selector.
	 * @param bool   $page     Page CSS.
	 */
	private static function nested( string $selector, bool $page ): ?string {
		$matched = preg_match( '/^selector\b(.*)$/s', $selector, $parts );
		if ( $matched ) {
			$tail = (string) $parts[1];
			// `selector .x` stays a descendant; `selector:hover`, `selector.x` attach to the element.
			return str_contains( $tail, 'selector' ) ? null : $tail;
		}
		$names_document = (bool) preg_match( '/^(html|body|:root)\b/i', $selector );
		$is_scoped      = $page && ! $names_document && ! str_contains( $selector, 'selector' );
		return $is_scoped ? ' ' . $selector : null;
	}

	/**
	 * Top-level statements: [ prelude, body ] with nested blocks kept whole.
	 *
	 * @param string $css CSS without comments.
	 * @return array<int, array{0: string, 1: string}>
	 */
	private static function statements( string $css ): array {
		$statements = array();
		$length     = strlen( $css );
		$start      = 0;
		$open       = strpos( $css, '{' );
		while ( false !== $open ) {
			$depth = 0;
			$end   = $open;
			for ( $index = $open; $index < $length; $index++ ) {
				$char  = $css[ $index ];
				$depth = '{' === $char ? $depth + 1 : $depth;
				$depth = '}' === $char ? $depth - 1 : $depth;
				if ( 0 === $depth ) {
					$end = $index;
					break;
				}
			}
			$is_closed = $end > $open;
			if ( ! $is_closed ) {
				break;
			}
			$prelude = trim( substr( $css, $start, $open - $start ) );
			if ( '' !== $prelude ) {
				$statements[] = array( $prelude, substr( $css, $open + 1, $end - $open - 1 ) );
			}
			$start = $end + 1;
			$open  = strpos( $css, '{', $start );
		}
		return $statements;
	}

	/**
	 * Selectors of a selector list (commas inside parentheses kept).
	 *
	 * @param string $prelude Selector list.
	 * @return array<int, string>
	 */
	private static function selectors( string $prelude ): array {
		$selectors = array();
		$current   = '';
		$depth     = 0;
		foreach ( str_split( $prelude ) as $char ) {
			$depth = '(' === $char ? $depth + 1 : $depth;
			$depth = ')' === $char ? $depth - 1 : $depth;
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
}
