<?php
/**
 * Looks of Avada elements made of several parts.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

use ByeByeBuilder\IR\Color;

defined( 'ABSPATH' ) || exit;

/**
 * Colors, sizes and layout of testimonials, content boxes, accordions and
 * separators: the element's own setting, else the Global Option.
 */
final class AvadaLook {

	/**
	 * Image captions that lie on the image, and where they are.
	 */
	private const CAPTION_POSITIONS = array(
		'dario'    => 'top left',
		'schantel' => 'top left',
		'navin'    => 'bottom left',
		'dany'     => 'bottom left',
		'resa'     => 'center center',
	);

	/**
	 * Testimonials do not look like the quotes in texts.
	 */
	public const NO_QUOTE_LOOK = array(
		'color.background'       => 'transparent',
		'border.left.width'      => '0px',
		'typography.fontStyle'   => 'normal',
		'spacing.padding.top'    => '0px',
		'spacing.padding.right'  => '0px',
		'spacing.padding.bottom' => '0px',
		'spacing.padding.left'   => '0px',
		'spacing.margin.top'     => '0px',
		'spacing.margin.bottom'  => '0px',
	);

	/**
	 * Text of testimonials in the clean design.
	 */
	/**
	 * Fixed sizes of buttons; without one a button has the size of the Global Options.
	 */
	private const BUTTON_SIZES = array(
		'small'  => array(
			'spacing.padding.top'    => '9px',
			'spacing.padding.right'  => '20px',
			'spacing.padding.bottom' => '9px',
			'spacing.padding.left'   => '20px',
			'typography.fontSize'    => '12px',
		),
		'medium' => array(
			'spacing.padding.top'    => '11px',
			'spacing.padding.right'  => '23px',
			'spacing.padding.bottom' => '11px',
			'spacing.padding.left'   => '23px',
			'typography.fontSize'    => '13px',
		),
		'large'  => array(
			'spacing.padding.top'    => '13px',
			'spacing.padding.right'  => '29px',
			'spacing.padding.bottom' => '13px',
			'spacing.padding.left'   => '29px',
			'typography.fontSize'    => '14px',
		),
		'xlarge' => array(
			'spacing.padding.top'    => '17px',
			'spacing.padding.right'  => '40px',
			'spacing.padding.bottom' => '17px',
			'spacing.padding.left'   => '40px',
			'typography.fontSize'    => '18px',
		),
	);

	private const CLEAN_TEXT = array(
		'typography.fontSize'      => '18px',
		'typography.lineHeight'    => '30px',
		'typography.letterSpacing' => '2px',
		'typography.fontStyle'     => 'italic',
	);

	/**
	 * Creates the reader.
	 *
	 * @param AvadaOptions $options Global Options.
	 */
	public function __construct( private readonly AvadaOptions $options ) {}

	/**
	 * Width and alignment of a separator line.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, string>
	 */
	public function separator( array $atts ): array {
		$align = (string) ( $atts['alignment'] ?? '' );
		return array(
			'width' => self::length( (string) ( $atts['width'] ?? '' ) ),
			'align' => '' !== $align ? $align : 'center',
		);
	}

	/**
	 * Own look of a button; the Global Options' look is a site style.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, string> Style properties.
	 */
	public function button( array $atts ): array {
		$value  = fn( string $key ): string => $this->options->resolve( trim( (string) ( $atts[ $key ] ?? '' ) ) );
		$top    = $value( 'button_gradient_top_color' );
		$bottom = $value( 'button_gradient_bottom_color' );
		$look   = array(
			'color.text'   => $value( 'accent_color' ),
			'border.color' => $value( 'border_color' ),
		);
		if ( '' !== $top ) {
			$is_flat = '' === $bottom || $top === $bottom;
			$look   += $is_flat
				? array( 'color.background' => $top )
				: array( 'color.gradient' => sprintf( 'linear-gradient(180deg,%s,%s)', $top, $bottom ) );
		}
		// Without "custom" the saved colors are leftovers, the button looks like all others.
		$is_custom = 'custom' === ( $atts['color'] ?? '' );
		$look      = $is_custom ? $look : array();
		$widths    = array();
		foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
			$look[ 'spacing.padding.' . $side ] = self::length( $value( 'padding_' . $side ) );
			$width                              = self::length( $value( 'border_' . $side ) );
			$has_width                          = $is_custom && (float) $width > 0;
			if ( $has_width ) {
				$widths[ 'border.' . $side . '.width' ] = $width;
				$widths[ 'border.' . $side . '.style' ] = 'solid';
				$widths[ 'border.' . $side . '.color' ] = $look['border.color'];
			}
		}
		unset( $look['border.color'] );
		foreach ( self::BUTTON_SIZES[ (string) ( $atts['size'] ?? '' ) ] ?? array() as $property => $size ) {
			$look[ $property ] = '' !== ( $look[ $property ] ?? '' ) ? $look[ $property ] : $size;
		}
		return array_filter( $look + $widths, static fn( string $item ): bool => '' !== $item );
	}

	/**
	 * Accordion: boxes or lines, title and icon.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, mixed>
	 */
	public function accordion( array $atts ): array {
		$is_boxed = in_array( $this->setting( $atts, 'boxed_mode', 'accordion_boxed_mode' ), array( '1', 'yes' ), true );
		$is_left  = 'right' !== $this->setting( $atts, 'icon_alignment', 'accordion_icon_align' );
		$spacing  = self::length( (string) ( $atts['item_spacing'] ?? '' ) );
		$border   = (int) $this->setting( $atts, 'border_size', 'accordion_border_size' );
		$title    = array(
			'color.text'            => $this->title_value( $atts, 'title_color', 'color' ),
			'typography.fontFamily' => $this->title_value( $atts, 'fusion_font_family_title_font', 'font-family' ),
			'typography.fontSize'   => self::length( $this->title_value( $atts, 'title_font_size', 'font-size' ) ),
			'typography.fontWeight' => $this->title_value( $atts, 'fusion_font_variant_title_font', 'font-weight' ),
			'typography.lineHeight' => $this->options->resolve( (string) ( $atts['title_line_height'] ?? '' ) ),
		);
		$item     = array( 'color.background' => $is_boxed ? $this->color( $atts, 'background_color', 'accordian_background_color' ) : '' );
		if ( $is_boxed && $border > 0 ) {
			$item += array(
				'border.width' => $border . 'px',
				'border.style' => 'solid',
				'border.color' => $this->color( $atts, 'border_color', 'accordian_border_color' ),
			);
		}
		$line      = $this->color( $atts, 'divider_color', 'accordion_divider_color' );
		$has_lines = ! in_array( $this->setting( $atts, 'divider_line', 'accordion_divider_line' ), array( '', '0', 'no' ), true );
		if ( ! $is_boxed && $has_lines && '' !== $line ) {
			$item += array(
				'border.bottom.width' => '1px',
				'border.bottom.style' => 'solid',
				'border.bottom.color' => $line,
			);
		}
		foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
			$item[ 'spacing.padding.' . $side ] = self::length( (string) ( $atts[ 'padding_' . $side ] ?? '' ) );
		}
		$text  = $is_boxed ? array() : array(
			'color.text'             => $this->options->resolve( (string) ( $atts['content_color'] ?? '' ) ),
			'spacing.padding.top'    => '10px',
			'spacing.padding.bottom' => '15px',
		);
		$inset = $is_boxed ? '15px' : '';
		return array(
			'icon_box'    => $this->icon_box( $atts ),
			'title'       => array_filter( $title ),
			'title_level' => max( 1, min( 6, (int) substr( (string) ( $atts['title_tag'] ?? 'h4' ), 1 ) ) ),
			'icon_left'   => $is_left,
			'item'        => array_filter( $item ),
			'text'        => array_filter( $text ),
			'inset'       => $inset,
			'gap'         => '' !== $spacing ? $spacing : ( $is_boxed ? '10px' : '0px' ),
		);
	}

	/**
	 * The box around an accordion's icon (Avada's boxed icons): its color,
	 * the icon's color and size, and the box color of an open item.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, string> Empty when the icons have no box.
	 */
	private function icon_box( array $atts ): array {
		$is_boxed   = in_array( $this->setting( $atts, 'icon_boxed_mode', 'accordion_icon_boxed' ), array( '1', 'yes' ), true );
		$background = $is_boxed ? $this->color( $atts, 'icon_box_color', 'accordian_inactive_color' ) : '';
		if ( '' === $background ) {
			return array();
		}
		$size = self::length( $this->setting( $atts, 'icon_size', 'accordion_icon_size' ) );
		return array(
			'background' => $background,
			'color'      => $this->color( $atts, 'icon_color', 'accordian_icon_color' ),
			'size'       => '' !== $size ? $size : '13px',
			'active'     => $this->color( $atts, 'toggle_active_accent_color', 'accordian_active_color' ),
		);
	}

	/**
	 * One value of the accordion title typography.
	 *
	 * @param array<string, string> $atts  Attributes.
	 * @param string                $key   Attribute.
	 * @param string                $field Field of the Global Option.
	 */
	private function title_value( array $atts, string $key, string $field ): string {
		$own = trim( (string) ( $atts[ $key ] ?? '' ) );
		return $this->options->resolve( '' !== $own ? $own : $this->options->value( 'accordion_title_typography', $field ) );
	}

	/**
	 * Testimonials: text color, background and alignment.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, string> Style properties.
	 */
	public function testimonials( array $atts ): array {
		return array_filter(
			array(
				'color.text'           => $this->color( $atts, 'textcolor', 'testimonial_text_color' ),
				'color.background'     => $this->color( $atts, 'backgroundcolor', 'testimonial_bg_color' ),
				'typography.textAlign' => 'clean' === ( $atts['design'] ?? 'classic' ) ? 'center' : '',
				'typography.fontSize'  => self::length( (string) ( $atts['testimonial_text_font_size'] ?? '' ) ),
			)
		) + ( 'clean' === ( $atts['design'] ?? 'classic' ) ? self::CLEAN_TEXT : array() );
	}

	/**
	 * Content boxes: title, text and icon.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, mixed>
	 */
	public function boxes( array $atts ): array {
		$align    = (string) ( $atts['icon_align'] ?? '' );
		$layout   = (string) ( $atts['layout'] ?? 'icon-with-title' );
		$is_top   = in_array( $layout, array( 'icon-on-top', 'icon-boxed', 'clean-vertical', 'timeline-horizontal' ), true );
		$is_side  = in_array( $layout, array( 'icon-on-side', 'clean-horizontal', 'timeline-vertical' ), true );
		$is_clean = str_starts_with( $layout, 'clean-' );
		if ( $is_top ) {
			$layout = 'icon-on-top';
		} elseif ( $is_side ) {
			$layout = 'right' === $align ? 'side-right' : 'side-left';
		}
		return array(
			'layout'         => $layout,
			'side_gap'       => '20px',
			'icon_space'     => $is_top ? '15px' : '',
			'circle'         => $this->box_circle( $atts ),
			'box'            => $this->box_frame( $atts, (string) ( $atts['layout'] ?? '' ) ),
			'column_gap'     => $is_clean ? '0px' : '30px',
			'tablet_columns' => (int) ( $atts['columns'] ?? 1 ) > 3 ? 2 : 3,
			'align'          => '' !== $align ? $align : 'left',
			'title'          => array_filter(
				array(
					'typography.fontSize'   => self::length( $this->setting( $atts, 'title_size', 'content_box_title_size' ) ),
					'color.text'            => $this->color( $atts, 'title_color', 'content_box_title_color' ),
					'spacing.margin.bottom' => '15px',
				)
			),
			'text_color'     => $this->color( $atts, 'body_color', 'content_box_body_color' ),
			'icon_size'      => self::length( $this->setting( $atts, 'icon_size', 'content_box_icon_size' ) ),
			'icon_color'     => $this->color( $atts, 'iconcolor', 'content_box_icon_color' ),
			'box_margin'     => '40px',
		);
	}

	/**
	 * The circle behind the icons of content boxes, twice as large as the icon.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, string> Empty when there is nothing to see.
	 */
	private function box_circle( array $atts ): array {
		$is_on = 'yes' === $this->setting( $atts, 'icon_circle', 'content_box_icon_circle' );
		return $is_on ? self::circle(
			0.5,
			$this->color( $atts, 'circlecolor', 'content_box_icon_bg_color' ),
			$this->color( $atts, 'circlebordercolor', 'content_box_icon_bg_inner_border_color' ),
			$this->setting( $atts, 'circlebordersize', 'content_box_icon_bg_inner_border_size' ),
			$this->setting( $atts, 'icon_circle_radius', 'content_box_icon_circle_radius' )
		) : array();
	}

	/**
	 * The circle behind an icon element.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, string> Empty when the icon has none.
	 */
	public function icon_circle( array $atts ): array {
		$is_on  = 'yes' === $this->setting( $atts, 'circle', 'icon_circle' );
		$radius = trim( (string) ( $atts['border_radius_top_left'] ?? '' ) );
		return $is_on ? self::circle(
			0.5,
			$this->color( $atts, 'circlecolor', 'icon_circle_color' ),
			$this->color( $atts, 'circlebordercolor', 'icon_border_color' ),
			$this->setting( $atts, 'circlebordersize', 'icon_border_size' ),
			'' !== $radius ? $radius : $this->options->value( 'icon_border_radius', 'top_left' )
		) : array();
	}

	/**
	 * A circle.
	 *
	 * @param float  $space      Space around the icon, as a share of its size.
	 * @param string $background Background color.
	 * @param string $border     Border color.
	 * @param string $width      Border width.
	 * @param string $radius     Corner radius.
	 * @return array<string, string>
	 */
	private static function circle( float $space, string $background, string $border, string $width, string $radius ): array {
		$has_border = '' !== $border && (float) $width > 0;
		$is_seen    = $has_border || '' !== $background;
		return array(
			'space'      => (string) $space,
			'background' => $background,
			'border'     => $has_border ? (float) $width . 'px solid ' . $border : '',
			'radius'     => $is_seen && 'round' !== $radius ? self::length( $radius ) : '50%',
		);
	}

	/**
	 * Background, space and lines of every content box.
	 *
	 * @param array<string, string> $atts   Attributes.
	 * @param string                $layout Avada layout.
	 * @return array<string, string> Style properties.
	 */
	private function box_frame( array $atts, string $layout ): array {
		$background = $this->color( $atts, 'backgroundcolor', 'content_box_bg_color' );
		$is_clean   = str_starts_with( $layout, 'clean-' );
		$padding    = '' !== $background ? array( '35px', '35px' ) : array( '', '' );
		$padding    = $is_clean ? array( '30px', '30px' ) : $padding;
		$padding    = 'icon-boxed' === $layout ? array( '50px', '35px' ) : $padding;
		$outer      = $this->setting( $atts, 'outercirclebordercolor', 'content_box_icon_bg_outer_border_color' );
		$line       = '' !== $outer ? $this->color( $atts, 'outercirclebordercolor', 'content_box_icon_bg_outer_border_color' ) : $this->color( $atts, 'circlebordercolor', 'content_box_icon_bg_inner_border_color' );
		$has_line   = $is_clean && '' !== $line;
		$frame      = array(
			'color.background'       => $background,
			'spacing.padding.top'    => $padding[0],
			'spacing.padding.right'  => $padding[1],
			'spacing.padding.bottom' => $padding[1],
			'spacing.padding.left'   => $padding[1],
			'border.width'           => $has_line ? '1px' : '',
			'border.style'           => $has_line ? 'solid' : '',
			'border.color'           => $has_line ? $line : '',
		);
		return array_filter( $frame );
	}

	/**
	 * The title of a post on top of its image (image captions filled with the post title).
	 *
	 * @param array<string, string>               $atts    Attributes.
	 * @param array<string, array<string, mixed>> $dynamic Dynamic settings.
	 * @return array<string, mixed>|null Null when the image has no such title.
	 */
	public function post_caption( array $atts, array $dynamic ): ?array {
		$position  = self::CAPTION_POSITIONS[ (string) ( $atts['caption_style'] ?? '' ) ] ?? '';
		$is_image  = 'post_featured_image' === ( $dynamic['element_content']['data'] ?? '' );
		$has_title = 'post_title' === ( $dynamic['caption_title']['data'] ?? '' );
		if ( '' === $position || ! $is_image || ! $has_title ) {
			return null;
		}
		$ratio = AvadaAdapter::aspect_ratio( (string) ( $atts['aspect_ratio'] ?? '' ), (string) ( $atts['custom_aspect_ratio'] ?? '' ) );
		$color = $this->options->resolve( (string) ( $atts['caption_title_color'] ?? '' ) );
		return array(
			'kind'     => 'image_title',
			'block'    => 'core/cover',
			'position' => $position,
			'ratio'    => '' !== $ratio ? $ratio : '4/3',
			'level'    => max( 1, min( 6, (int) ( $atts['caption_title_tag'] ?? 2 ) ) ),
			'color'    => '' !== $color ? $color : '#ffffff',
			'overlay'  => $this->options->resolve( (string) ( $atts['caption_overlay_color'] ?? '' ) ),
			'style'    => array_filter(
				array(
					'typography.fontSize'      => self::length( $this->options->resolve( (string) ( $atts['caption_title_size'] ?? '' ) ) ),
					'typography.fontFamily'    => $this->options->resolve( (string) ( $atts['fusion_font_family_caption_title_font'] ?? '' ) ),
					'typography.fontWeight'    => $this->options->resolve( (string) ( $atts['fusion_font_variant_caption_title_font'] ?? '' ) ),
					'typography.lineHeight'    => $this->options->resolve( (string) ( $atts['caption_title_line_height'] ?? '' ) ),
					'typography.letterSpacing' => self::length( $this->options->resolve( (string) ( $atts['caption_title_letter_spacing'] ?? '' ) ) ),
					'typography.textTransform' => $this->options->resolve( (string) ( $atts['caption_title_transform'] ?? '' ) ),
				)
			),
			'link'     => 'post_permalink' === ( $dynamic['link']['data'] ?? '' ),
		);
	}

	/**
	 * Screen sizes a rendering logic limits an element to: [ desktop, tablet, phone ],
	 * or null when it depends on something else.
	 *
	 * @param array<int, mixed> $logics Decoded rendering logics.
	 * @return array{0: bool, 1: bool, 2: bool}|null
	 */
	public static function devices( array $logics ): ?array {
		$rule      = is_array( $logics[0] ?? null ) ? $logics[0] : array();
		$is_single = 1 === count( $logics );
		$is_device = 'device_type' === ( $rule['field'] ?? '' );
		if ( ! $is_single || ! $is_device ) {
			return null;
		}
		$devices = match ( (string) ( $rule['value'] ?? '' ) ) {
			'desktop'       => array( true, false, false ),
			'tablet'        => array( false, true, false ),
			'mobile'        => array( false, false, true ),
			'mobile_tablet' => array( false, true, true ),
			default         => null,
		};
		$is_not = 'not-equal' === ( $rule['comparison'] ?? 'equal' );
		return null !== $devices && $is_not ? array( ! $devices[0], ! $devices[1], ! $devices[2] ) : $devices;
	}

	/**
	 * An attribute, else the Global Option.
	 *
	 * @param array<string, string> $atts   Attributes.
	 * @param string                $key    Attribute.
	 * @param string                $option Option.
	 */
	private function setting( array $atts, string $key, string $option ): string {
		$own = trim( (string) ( $atts[ $key ] ?? '' ) );
		return '' !== $own ? $own : $this->options->value( $option );
	}

	/**
	 * A color setting, '' when it is see-through.
	 *
	 * @param array<string, string> $atts   Attributes.
	 * @param string                $key    Attribute.
	 * @param string                $option Option.
	 */
	private function color( array $atts, string $key, string $option ): string {
		$color = $this->options->resolve( $this->setting( $atts, $key, $option ) );
		return self::is_clear( $color ) ? '' : $color;
	}

	/**
	 * Whether a color cannot be seen.
	 *
	 * @param string $color Color.
	 */
	public static function is_clear( string $color ): bool {
		$channels = Color::channels( $color );
		return 'transparent' === $color || ( null !== $channels && 0.0 === $channels[3] );
	}

	/**
	 * A length with its unit.
	 *
	 * @param string $value Value.
	 */
	private static function length( string $value ): string {
		$value = trim( $value );
		return is_numeric( $value ) ? $value . 'px' : $value;
	}
}
