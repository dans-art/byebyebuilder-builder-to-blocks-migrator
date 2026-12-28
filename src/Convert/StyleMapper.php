<?php
/**
 * StyleSet → block attributes.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Convert;

use ByeByeBuilder\Capabilities\Capabilities;
use ByeByeBuilder\IR\Color;
use ByeByeBuilder\IR\Node;
use ByeByeBuilder\Map\StyleAnalyzer;

defined( 'ABSPATH' ) || exit;

/**
 * Writes a node's styles onto the attributes of its target block. A value is
 * kept only if the block supports it; everything else is reported as dropped.
 */
final class StyleMapper {

	/**
	 * Responsive state → style key (WP 7.1).
	 */
	private const RESPONSIVE = array(
		'tablet' => '@tablet',
		'mobile' => '@mobile',
	);

	/**
	 * Text alignments core supports.
	 */
	private const TEXT_ALIGN = array( 'left', 'center', 'right' );

	/**
	 * Creates the mapper.
	 *
	 * @param Capabilities       $caps        Target capabilities.
	 * @param ThemePresets       $presets     Target theme presets.
	 * @param bool               $migrate_css Migrate custom CSS to block custom CSS.
	 * @param array<string, int> $breakpoints The builder's largest phone and tablet widths in px (mobile, tablet).
	 */
	public function __construct(
		private readonly Capabilities $caps,
		private readonly ThemePresets $presets,
		private readonly bool $migrate_css = true,
		private readonly array $breakpoints = array(
			'mobile' => 767,
			'tablet' => 1024,
		),
	) {}

	/**
	 * Adds the node's styles, visibility, custom CSS, class and anchor to $attrs.
	 *
	 * @param Node                 $node    Source node.
	 * @param string               $block   Target block.
	 * @param array<string, mixed> $attrs   Attributes so far.
	 * @param array<string, mixed> $options skip (property prefixes to ignore), only (property prefixes to keep;
	 *                                      others are ignored), user (class/anchor, default true),
	 *                                      visibility (default true), css (default true), effects (default true).
	 */
	public function apply( Node $node, string $block, array $attrs, array $options = array() ): StyleResult {
		$result = new StyleResult( $attrs );
		$skip   = (array) ( $options['skip'] ?? array() );
		$only   = isset( $options['only'] ) ? (array) $options['only'] : null;
		foreach ( $node->styles->get( 'base' ) as $property => $value ) {
			if ( self::skipped( $property, $skip, $only ) ) {
				continue;
			}
			// Preset classes are !important: a value that changes per screen is written out.
			$changes = isset( $node->styles->get( 'tablet' )[ $property ] ) || isset( $node->styles->get( 'mobile' )[ $property ] );
			$this->base_value( $result, $block, $property, $value, ! $changes );
		}
		foreach ( self::RESPONSIVE as $state => $key ) {
			foreach ( self::screen_values( $node, $state ) as $property => $value ) {
				if ( self::skipped( $property, $skip, $only ) ) {
					continue;
				}
				$this->responsive_value( $result, $block, $state, $key, $property, $value );
			}
		}
		$wants_effects = (bool) ( $options['effects'] ?? true );
		$has_hover     = array() !== $node->styles->get( 'hover' );
		if ( $wants_effects && $has_hover ) {
			$result->drop( 'hover styles' );
		}
		$effects = $wants_effects ? $node->styles->effects() : array();
		foreach ( $effects as $label ) {
			$result->drop( $label );
		}
		$wants_css = (bool) ( $options['css'] ?? true );
		if ( $wants_css ) {
			$this->custom_css( $result, $node->styles->custom_css() );
		}
		$wants_visibility = (bool) ( $options['visibility'] ?? true );
		if ( $wants_visibility ) {
			$this->visibility( $result, $node );
		}
		$wants_user = (bool) ( $options['user'] ?? true );
		if ( $wants_user ) {
			$this->user_attributes( $result, $node, $block );
		}
		$is_full = 'full' === ( $result->attrs['align'] ?? '' );
		if ( $is_full ) {
			$result->attrs['style'] = self::without_side_margins( (array) ( $result->attrs['style'] ?? array() ) );
		}
		return $result;
	}

	/**
	 * Style of a full-width block without side margins of zero: the block
	 * reaches the edges with margins of its own, which a zero would undo.
	 *
	 * @param array<string, mixed> $style Style attribute.
	 * @return array<string, mixed>
	 */
	private static function without_side_margins( array $style ): array {
		foreach ( array( '@tablet', '@mobile' ) as $screen ) {
			if ( isset( $style[ $screen ] ) ) {
				$style[ $screen ] = self::without_side_margins( $style[ $screen ] );
			}
		}
		foreach ( array( 'left', 'right' ) as $side ) {
			$margin  = $style['spacing']['margin'][ $side ] ?? null;
			$is_zero = is_string( $margin ) && (bool) preg_match( '/^0(px|%|r?em)?$/', $margin );
			if ( $is_zero ) {
				unset( $style['spacing']['margin'][ $side ] );
			}
		}
		return $style;
	}

	/**
	 * Attributes for a color that comes from a prop instead of the StyleSet:
	 * a palette preset on exact match, else a literal. Builder variables are dropped.
	 *
	 * @param string $value Color.
	 * @param string $kind  text or background.
	 * @return array<string, mixed>
	 */
	public function color_attrs( string $value, string $kind ): array {
		$value      = trim( $value );
		$is_empty   = '' === $value;
		$is_invalid = null !== self::value_problem( $value );
		if ( $is_empty || $is_invalid ) {
			return array();
		}
		$slug = $this->presets->color( $value );
		if ( null !== $slug ) {
			return array( 'text' === $kind ? 'textColor' : 'backgroundColor' => $slug );
		}
		return array( 'style' => array( 'color' => array( $kind => $value ) ) );
	}

	/**
	 * One base value.
	 *
	 * @param StyleResult $result   Result.
	 * @param string      $block    Block.
	 * @param string      $property StyleSet property.
	 * @param string      $value    Value.
	 * @param bool        $may_use_preset Write a matching preset instead of the value.
	 */
	private function base_value( StyleResult $result, string $block, string $property, string $value, bool $may_use_preset = true ): void {
		[ $supported, $label ] = StyleAnalyzer::supports( $block, $property, $this->caps );
		if ( ! $supported ) {
			$result->drop( $label );
			return;
		}
		$problem = self::value_problem( $value );
		if ( null !== $problem ) {
			$result->drop( $label . ' (' . $problem . ')' );
			return;
		}
		$is_font = 'typography.fontFamily' === $property;
		$preset  = $may_use_preset || $is_font ? $this->preset( $property, $value ) : null;
		if ( null !== $preset ) {
			$result->attrs[ $preset[0] ] = $preset[1];
			return;
		}
		$type            = \WP_Block_Type_Registry::get_instance()->get_registered( $block );
		$color_attribute = StyleAnalyzer::color_attribute( $type, $property );
		if ( '' !== $color_attribute ) {
			// WordPress removes rgba() from this attribute, so see-through colors are written as hex.
			$channels                          = Color::channels( $value );
			$result->attrs[ $color_attribute ] = null !== $channels ? Color::hex_alpha( $channels ) : $value;
			return;
		}
		$this->literal( $result, $property, $value, $label, array( 'style' ) );
	}

	/**
	 * Values of one screen size. The builders' tablet values also apply to
	 * phones until those set their own; WordPress applies them to tablets only.
	 *
	 * @param Node   $node  Node.
	 * @param string $state tablet or mobile.
	 * @return array<string, string>
	 */
	private static function screen_values( Node $node, string $state ): array {
		$values = $node->styles->get( $state );
		return 'mobile' === $state ? $values + $node->styles->get( 'tablet' ) : $values;
	}

	/**
	 * One tablet/mobile value: style.@tablet / style.@mobile on WP 7.1+, else dropped.
	 *
	 * @param StyleResult $result   Result.
	 * @param string      $block    Block.
	 * @param string      $state    tablet or mobile.
	 * @param string      $key      @tablet or @mobile.
	 * @param string      $property StyleSet property.
	 * @param string      $value    Value.
	 */
	private function responsive_value( StyleResult $result, string $block, string $state, string $key, string $property, string $value ): void {
		[ $supported, $label ] = StyleAnalyzer::supports( $block, $property, $this->caps );
		$full_label            = $state . ' ' . $label;
		$has_feature           = $this->caps->has_feature( 'responsive_styles' );
		$problem               = self::value_problem( $value );
		$is_preset_only        = 'typography.fontFamily' === $property;
		$type                  = \WP_Block_Type_Registry::get_instance()->get_registered( $block );
		$is_attribute_color    = '' !== StyleAnalyzer::color_attribute( $type, $property );
		$can_keep              = $supported && $has_feature && null === $problem && ! $is_preset_only && ! $is_attribute_color;
		if ( ! $can_keep ) {
			$result->drop( $full_label );
			return;
		}
		$this->literal( $result, $property, $value, $full_label, array( 'style', $key ) );
	}

	/**
	 * Preset attribute for a value: [ attribute, slug ] or null.
	 *
	 * @param string $property StyleSet property.
	 * @param string $value    Value.
	 * @return array{0: string, 1: string}|null
	 */
	private function preset( string $property, string $value ): ?array {
		$slug = match ( $property ) {
			'color.text', 'color.background' => $this->presets->color( $value ),
			'typography.fontSize'           => $this->presets->font_size( $value ),
			'typography.fontFamily'         => $this->presets->font_family( $value ),
			default                         => null,
		};
		if ( null === $slug ) {
			return null;
		}
		$attribute = match ( $property ) {
			'color.text'            => 'textColor',
			'color.background'      => 'backgroundColor',
			'typography.fontSize'   => 'fontSize',
			'typography.fontFamily' => 'fontFamily',
		};
		return array( $attribute, $slug );
	}

	/**
	 * Writes a literal value into the style tree under $root.
	 *
	 * @param StyleResult        $result   Result.
	 * @param string             $property StyleSet property.
	 * @param string             $value    Value.
	 * @param string             $label    Report label.
	 * @param array<int, string> $root     Path of the style tree ('style' or 'style', '@tablet').
	 */
	private function literal( StyleResult $result, string $property, string $value, string $label, array $root ): void {
		$path = $this->style_path( $property, $value );
		if ( null === $path ) {
			$result->drop( $label );
			return;
		}
		[ $keys, $final ] = $path;
		$result->set( array_merge( $root, $keys ), $final );
	}

	/**
	 * Style tree path and value for a property, or null when it cannot be expressed.
	 *
	 * @param string $property StyleSet property.
	 * @param string $value    Value.
	 * @return array{0: array<int, string>, 1: mixed}|null
	 */
	private function style_path( string $property, string $value ): ?array {
		$parts = explode( '.', $property );
		switch ( $parts[0] ) {
			case 'color':
				$is_marker = 'gradient' === $parts[1] && ! str_contains( $value, '(' );
				return $is_marker ? null : array( array( 'color', $parts[1] ), $value );
			case 'typography':
				return $this->typography_path( $parts[1], $value );
			case 'spacing':
				$keys = array_slice( $parts, 0, 3 );
				return array( $keys, 'blockGap' === $parts[1] ? $value : $this->presets->spacing( $value ) );
			case 'border':
				return self::border_path( $parts, $value );
			case 'dimensions':
				return array( $parts, $value );
			case 'layout':
				$is_child = in_array( $parts[1] ?? '', array( 'selfStretch', 'flexSize' ), true );
				return $is_child ? array( array( 'layout', $parts[1] ), $value ) : null;
			case 'background':
				return self::background_path( $parts[1] ?? '', $value );
			case 'shadow':
				$is_marker = 'custom' === $value;
				return $is_marker ? null : array( array( 'shadow' ), $value );
		}
		return null;
	}

	/**
	 * Typography path; font family only as preset, text align only left/center/right.
	 *
	 * @param string $field Field.
	 * @param string $value Value.
	 * @return array{0: array<int, string>, 1: string}|null
	 */
	private function typography_path( string $field, string $value ): ?array {
		if ( 'fontFamily' === $field ) {
			return null;
		}
		$is_align    = 'textAlign' === $field;
		$valid_align = in_array( $value, self::TEXT_ALIGN, true );
		if ( $is_align && ! $valid_align ) {
			return null;
		}
		$is_weight    = 'fontWeight' === $field;
		$valid_weight = (bool) preg_match( '/^(\d{3}|normal|bold)$/', $value );
		if ( $is_weight && ! $valid_weight ) {
			return null;
		}
		return array( array( 'typography', $field ), $value );
	}

	/**
	 * Border path: width/color/style/radius, per side (border.top.width) or per corner.
	 *
	 * @param array<int, string> $parts Property parts.
	 * @param string             $value Value.
	 * @return array{0: array<int, string>, 1: string}
	 */
	private static function border_path( array $parts, string $value ): array {
		$is_radius_corner = 'radius' === ( $parts[1] ?? '' ) && isset( $parts[2] );
		if ( $is_radius_corner ) {
			return array( array( 'border', 'radius', $parts[2] ), $value );
		}
		$is_width_side = 'width' === ( $parts[1] ?? '' ) && isset( $parts[2] );
		if ( $is_width_side ) {
			return array( array( 'border', $parts[2], 'width' ), $value );
		}
		return array( $parts, $value );
	}

	/**
	 * Background image (with attachment ID when found), size and position.
	 *
	 * @param string $field Field.
	 * @param string $value Value.
	 * @return array{0: array<int, string>, 1: mixed}|null
	 */
	private static function background_path( string $field, string $value ): ?array {
		if ( 'image' === $field ) {
			$id    = attachment_url_to_postid( $value );
			$image = array(
				'url'    => $value,
				'id'     => $id,
				'source' => 'file',
				'title'  => $id > 0 ? get_the_title( $id ) : '',
			);
			return array( array( 'background', 'backgroundImage' ), array_filter( $image ) );
		}
		$key = match ( $field ) {
			'size'     => 'backgroundSize',
			'position' => 'backgroundPosition',
			'repeat'   => 'backgroundRepeat',
			'attachment' => 'backgroundAttachment',
			'gradient' => 'gradient',
			default    => null,
		};
		return null === $key ? null : array( array( 'background', $key ), $value );
	}

	/**
	 * Custom CSS: block custom CSS on WP 7.0+ when migrating, else reported.
	 *
	 * @param StyleResult $result Result.
	 * @param string      $css    CSS.
	 */
	private function custom_css( StyleResult $result, string $css ): void {
		if ( '' === $css ) {
			return;
		}
		$has_feature = $this->caps->has_feature( 'block_custom_css' );
		$is_safe     = BlockCss::is_safe( $css );
		$can_migrate = $this->migrate_css && $has_feature && $is_safe;
		if ( ! $can_migrate ) {
			$result->drop( 'custom CSS (reported)' );
			$result->css_reported[] = $css;
			return;
		}
		// Media queries on the screen width go to the tablet and phone CSS (WP 7.2+).
		$per_screen = $this->caps->has_feature( 'responsive_css' );
		$block_css  = $per_screen ? BlockCss::convert_screens( $css, $this->breakpoints ) : BlockCss::convert( $css );
		$block_css  = $this->with_overlay( $result, $block_css );
		foreach ( array( 'tablet', 'mobile' ) as $screen ) {
			$screen_css = (string) ( $block_css[ $screen ] ?? '' );
			if ( '' !== $screen_css ) {
				$result->set( array( 'style', '@' . $screen, 'css' ), $screen_css );
			}
		}
		if ( '' !== $block_css['rest'] ) {
			$result->drop( 'custom CSS that block CSS cannot hold (reported)' );
			$result->css_reported[] = $block_css['rest'];
		}
		if ( '' === $block_css['css'] ) {
			return;
		}
		$result->set( array( 'style', 'css' ), $block_css['css'] );
		$targets_builder = (bool) preg_match( '/[.#](elementor|fusion|awb)-/', $css );
		if ( $targets_builder ) {
			$result->note( 'custom CSS targets builder classes' );
		}
	}

	/**
	 * Block CSS of every screen with the builder's overlay over its own
	 * background image. The overlay is written inline and would hide those
	 * images, so it moves into the CSS once one of them has it: the
	 * desktop CSS keeps it as its own layer when it has no image.
	 *
	 * @param StyleResult           $result    Result.
	 * @param array<string, string> $block_css css, tablet, mobile, rest.
	 * @return array<string, string>
	 */
	private function with_overlay( StyleResult $result, array $block_css ): array {
		$gradient = (string) ( $result->attrs['style']['background']['gradient'] ?? '' );
		if ( '' === $gradient ) {
			return $block_css;
		}
		$layered = $block_css;
		foreach ( array( 'css', 'tablet', 'mobile' ) as $part ) {
			$own = (string) ( $block_css[ $part ] ?? '' );
			if ( '' !== $own ) {
				$layered[ $part ] = self::under_overlay( $own, $gradient );
			}
		}
		$has_layers = $layered !== $block_css;
		if ( ! $has_layers ) {
			return $block_css;
		}
		$base_layered = $layered['css'] !== $block_css['css'];
		$has_image    = isset( $result->attrs['style']['background']['backgroundImage'] );
		if ( ! $base_layered && $has_image ) {
			// The inline image of the block wins over the screens' CSS anyway.
			return $block_css;
		}
		if ( ! $base_layered ) {
			$layered['css'] = 'background-image:' . $gradient . ';' . $layered['css'];
		}
		unset( $result->attrs['style']['background']['gradient'] );
		return $layered;
	}

	/**
	 * Block CSS whose own background image (on the block itself, not in a
	 * nested rule) gets the overlay layer on top, as the builder lays its
	 * overlay over the element's background; unchanged without one. A later
	 * `background-image:none` removes the image, not the overlay.
	 *
	 * @param string $css      Block CSS.
	 * @param string $gradient Overlay layer, e.g. linear-gradient(...).
	 */
	private static function under_overlay( string $css, string $gradient ): string {
		$found = preg_match_all( '/(?<=^|[;\s])background-image\s*:\s*([^;{}]+)/', $css, $matches, PREG_OFFSET_CAPTURE );
		if ( ! $found ) {
			return $css;
		}
		$own = array();
		foreach ( $matches[1] as $match ) {
			$before = substr( $css, 0, (int) $match[1] );
			if ( substr_count( $before, '{' ) === substr_count( $before, '}' ) ) {
				$own[] = $match;
			}
		}
		$has_image = array() !== array_filter( $own, static fn( array $found ): bool => str_contains( (string) $found[0], 'url(' ) );
		if ( ! $has_image ) {
			return $css;
		}
		foreach ( array_reverse( $own ) as $match ) {
			$value    = trim( (string) $match[0] );
			$is_image = str_contains( $value, 'url(' );
			$is_reset = 'none' === strtolower( $value );
			$layer    = $is_image ? $gradient . ', ' . $value : $gradient;
			if ( $is_image || $is_reset ) {
				$css = substr_replace( $css, $layer, (int) $match[1], strlen( (string) $match[0] ) );
			}
		}
		return $css;
	}

	/**
	 * Visibility: hidden everywhere and per-device hiding.
	 *
	 * @param StyleResult $result Result.
	 * @param Node        $node   Node.
	 */
	private function visibility( StyleResult $result, Node $node ): void {
		$visibility = $node->visibility;
		if ( $visibility->is_default() ) {
			return;
		}
		if ( $visibility->is_hidden_everywhere() ) {
			$can_hide = $this->caps->has_feature( 'block_hidden' );
			if ( $can_hide ) {
				$result->set( array( 'metadata', 'blockVisibility' ), false );
				return;
			}
			$result->omit = true;
			$result->drop( 'hidden element (left out)' );
			return;
		}
		$has_viewport = $this->caps->has_feature( 'viewport_visibility' );
		foreach ( $visibility->hidden_on() as $device ) {
			if ( $has_viewport ) {
				$result->set( array( 'metadata', 'blockVisibility', 'viewport', $device ), false );
			} else {
				$result->drop( 'hide on ' . $device );
			}
		}
	}

	/**
	 * User-entered class and anchor (anchor only where the block supports it).
	 *
	 * @param StyleResult $result Result.
	 * @param Node        $node   Node.
	 * @param string      $block  Target block.
	 */
	private function user_attributes( StyleResult $result, Node $node, string $block ): void {
		$class  = trim( (string) ( $node->props['className'] ?? '' ) );
		$anchor = trim( (string) ( $node->props['anchor'] ?? '' ) );
		if ( '' !== $class ) {
			$existing                   = trim( (string) ( $result->attrs['className'] ?? '' ) );
			$result->attrs['className'] = trim( $existing . ' ' . $class );
		}
		$is_valid_anchor = (bool) preg_match( '/^[A-Za-z][A-Za-z0-9_:.-]*$/', $anchor );
		$supports_anchor = $this->caps->supports_anchor( $block );
		if ( $is_valid_anchor && $supports_anchor ) {
			$result->attrs['anchor'] = $anchor;
		}
		if ( $is_valid_anchor && ! $supports_anchor ) {
			$result->drop( 'HTML anchor' );
		}
	}

	/**
	 * Why a value cannot be written as is, or null.
	 *
	 * @param string $value Value.
	 */
	private static function value_problem( string $value ): ?string {
		$has_builder_var = str_contains( $value, 'var(--' ) && ! str_contains( $value, 'var(--wp--' );
		if ( $has_builder_var ) {
			return 'builder variable';
		}
		$is_important = str_contains( $value, '!important' );
		return $is_important ? '!important' : null;
	}

	/**
	 * Whether a property is excluded: in the skip list, or outside the only list.
	 *
	 * @param string                  $property Property.
	 * @param array<int, string>      $skip     Prefixes to ignore.
	 * @param array<int, string>|null $only     Prefixes to keep (null: all).
	 */
	private static function skipped( string $property, array $skip, ?array $only = null ): bool {
		$in_skip = self::matches_prefix( $property, $skip );
		$in_only = null === $only || self::matches_prefix( $property, $only );
		return $in_skip || ! $in_only;
	}

	/**
	 * Whether a property equals or starts with one of the prefixes.
	 *
	 * @param string             $property StyleSet property.
	 * @param array<int, string> $prefixes Prefixes.
	 */
	private static function matches_prefix( string $property, array $prefixes ): bool {
		foreach ( $prefixes as $prefix ) {
			$matches = $property === $prefix || str_starts_with( $property, $prefix . '.' );
			if ( $matches ) {
				return true;
			}
		}
		return false;
	}
}
