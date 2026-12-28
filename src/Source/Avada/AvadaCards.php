<?php
/**
 * Avada elements made of several parts, written as a box with simple elements.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

defined( 'ABSPATH' ) || exit;

/**
 * Person, pricing table, progress bar, countdown and flip boxes have no
 * block of their own. Each becomes a container holding the titles, texts, pictures, buttons
 * and social icons Avada shows, so all of it stays editable.
 *
 * The parts are tree items like the ones of the ShortcodeParser; `box` holds
 * layout settings of a container.
 */
final class AvadaCards {

	/**
	 * Elements this class knows.
	 */
	public const TAGS = array( 'fusion_person', 'fusion_pricing_table', 'fusion_progress', 'fusion_countdown', 'fusion_flip_boxes' );

	private const NO_PADDING = array(
		'padding_top'    => '0px',
		'padding_right'  => '0px',
		'padding_bottom' => '0px',
		'padding_left'   => '0px',
	);

	/**
	 * Takes the Global Options.
	 *
	 * @param AvadaOptions $options Global Options.
	 */
	public function __construct( private readonly AvadaOptions $options ) {}

	/**
	 * The element as a box: its attributes and layout replaced, its parts as children.
	 *
	 * @param array<string, mixed> $item Tree item.
	 * @return array<string, mixed>
	 */
	public function expand( array $item ): array {
		$atts     = (array) $item['atts'];
		$children = array_values( array_filter( (array) $item['children'], static fn( array $child ): bool => '#text' !== $child['tag'] ) );
		$parts    = match ( (string) $item['tag'] ) {
			'fusion_person'        => $this->person( $atts, (string) ( $item['inner'] ?? '' ) ),
			'fusion_pricing_table' => $this->pricing_table( $atts, $children ),
			'fusion_progress'      => $this->progress( $atts, (string) ( $item['inner'] ?? '' ) ),
			'fusion_flip_boxes'    => $this->flip_boxes( $atts, $children ),
			default                => $this->countdown( $atts ),
		};
		$around = array_intersect_key( $atts, array_flip( array( 'class', 'id', 'hide_on_mobile', 'animation_type' ) ) );
		foreach ( array( '', '_medium', '_small' ) as $screen ) {
			foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
				$key            = 'margin_' . $side . $screen;
				$around[ $key ] = (string) ( $atts[ $key ] ?? $atts[ 'element_' . $key ] ?? '' );
			}
		}
		$around           = array_filter( $around, static fn( string $value ): bool => '' !== $value );
		$item['atts']     = $around + $parts['atts'] + self::NO_PADDING;
		$item['children'] = $parts['children'];
		$item['box']      = $parts['box'] ?? array();
		return $item;
	}

	/**
	 * Person: picture, name and role, text, social icons.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @param string                $text Text.
	 * @return array<string, mixed>
	 */
	private function person( array $atts, string $text ): array {
		$align      = strtolower( $this->setting( $atts, 'content_alignment', 'person_alignment' ) );
		$background = $this->color( $atts, 'background_color', 'person_background_color' );
		$is_box     = '' !== $background;
		$name       = (string) ( $atts['name'] ?? '' );
		$role       = (string) ( $atts['title'] ?? '' );
		$lines      = array_filter( array( $name, $role ), static fn( string $line ): bool => '' !== $line );
		$texts      = array();
		if ( array() !== $lines ) {
			$texts[] = self::item(
				'fusion_title',
				array(
					'size'          => '4',
					'content_align' => $align,
					'margin_top'    => '0px',
					'margin_bottom' => '25px',
				),
				implode( '<br>', $lines )
			);
		}
		if ( '' !== trim( $text ) ) {
			$texts[] = self::text( $text, array( 'content_alignment' => $align ) );
		}
		$icons = $this->person_icons( $atts, $align );
		if ( null !== $icons ) {
			$is_top = 'top' === strtolower( $this->setting( $atts, 'icon_position', 'person_icon_position' ) );
			array_splice( $texts, $is_top ? 1 : count( $texts ), 0, array( $icons ) );
		}
		$children = array();
		$picture  = (string) ( $atts['picture'] ?? '' );
		if ( '' !== $picture ) {
			$radius     = $this->setting( $atts, 'pic_borderradius', 'person_border_radius' );
			$children[] = self::item(
				'fusion_imageframe',
				array(
					'image_id'      => (string) ( $atts['picture_id'] ?? '' ),
					'alt'           => $name,
					'align'         => 'center',
					'link'          => (string) ( $atts['pic_link'] ?? '' ),
					'linktarget'    => (string) ( $atts['linktarget'] ?? '' ),
					'lightbox'      => (string) ( $atts['lightbox'] ?? '' ),
					'border_radius' => 'round' === $radius ? '50%' : $radius,
				),
				$picture
			);
		}
		if ( array() !== $texts ) {
			$children[] = self::box( array( 'background_color' => $background ) + self::padding( $is_box ? '40px' : '0px' ) + array( 'margin_top' => $is_box ? '0px' : '25px' ), $texts );
		}
		return array(
			'atts'     => array(),
			'children' => $children,
		);
	}

	/**
	 * Flip boxes: a grid of cards. Nothing turns around in a core block, so
	 * each card shows its front with the content of its back below it, and
	 * no text gets lost.
	 *
	 * @param array<string, string>            $atts  Attributes.
	 * @param array<int, array<string, mixed>> $boxes Flip boxes.
	 * @return array<string, mixed>
	 */
	private function flip_boxes( array $atts, array $boxes ): array {
		$cards = array_map( fn( array $box ): array => $this->flip_box( (array) $box['atts'], (array) $box['children'] ), $boxes );
		$count = max( 1, min( 6, count( $cards ), (int) ( $atts['columns'] ?? 1 ) ) );
		return array(
			'atts'     => array( 'margin_bottom' => '20px' ),
			'children' => $cards,
			'box'      => $count > 1 ? array(
				'layout'  => 'grid',
				'columns' => $count,
				'gap'     => '30px',
			) : array(),
		);
	}

	/**
	 * One flip box: picture or icon, front title and text, back title and content.
	 *
	 * @param array<string, string>            $atts  Attributes.
	 * @param array<int, array<string, mixed>> $inner Content of the back (texts and elements).
	 * @return array<string, mixed>
	 */
	private function flip_box( array $atts, array $inner ): array {
		$heading  = $this->color( $atts, 'title_front_color', 'flip_boxes_front_heading' );
		$text     = $this->color( $atts, 'text_front_color', 'flip_boxes_front_text' );
		$children = array();
		$image    = (string) ( $atts['image'] ?? '' );
		$icon     = (string) ( $atts['icon'] ?? '' );
		if ( '' !== $image ) {
			$width      = (string) ( $atts['image_max_width'] ?? '' );
			$children[] = self::item(
				'fusion_imageframe',
				array(
					'image_id'  => (string) ( $atts['image_id'] ?? '' ),
					'align'     => 'center',
					'max_width' => is_numeric( $width ) ? $width . 'px' : $width,
				),
				$image
			);
		} elseif ( '' !== $icon ) {
			$children[] = self::item(
				'fusion_fontawesome',
				array(
					'icon'       => $icon,
					'alignment'  => 'center',
					'iconcolor'  => (string) ( $atts['icon_color'] ?? '' ),
					'size'       => (string) ( $atts['icon_size'] ?? '' ),
					'margin_top' => '0px',
				)
			);
		}
		$titles = array(
			'front' => array( (string) ( $atts['title_front'] ?? '' ), $heading ),
			'back'  => array( (string) ( $atts['title_back'] ?? '' ), $this->color( $atts, 'title_back_color', 'flip_boxes_front_heading' ) ),
		);
		$front  = trim( (string) ( $atts['text_front'] ?? '' ) );
		foreach ( $titles as $side => [ $title, $color ] ) {
			if ( '' !== trim( $title ) ) {
				$children[] = self::item(
					'fusion_title',
					array(
						'size'          => '2',
						'font_size'     => '18px',
						'content_align' => 'center',
						'text_color'    => $color,
						'margin_top'    => '0px',
						'margin_bottom' => '10px',
					),
					$title
				);
			}
			if ( 'front' === $side && '' !== $front ) {
				$children[] = self::text( $front, array( 'content_alignment' => 'center' ) );
			}
		}
		foreach ( $inner as $part ) {
			$is_text = '#text' === ( $part['tag'] ?? '' );
			$words   = $is_text ? trim( (string) ( $part['raw'] ?? '' ) ) : '';
			if ( $is_text && '' !== $words ) {
				$children[] = self::text( $words, array( 'content_alignment' => 'center' ) );
			} elseif ( ! $is_text ) {
				$children[] = $part;
			}
		}
		$radius = $this->setting( $atts, 'border_radius', 'flip_boxes_border_radius' );
		$size   = $this->setting( $atts, 'border_size', 'flip_boxes_border_size' );
		return self::box(
			array(
				'background_color' => $this->color( $atts, 'background_color_front', 'flip_boxes_front_bg' ),
				'text_color'       => $text,
				'border_size'      => is_numeric( $size ) ? $size . 'px' : $size,
				'border_color'     => $this->color( $atts, 'border_color', 'flip_boxes_border_color' ),
				'border_style'     => 'solid',
				'border_radius'    => $radius,
				'padding_top'      => '27px',
				'padding_right'    => '20px',
				'padding_bottom'   => '27px',
				'padding_left'     => '20px',
			),
			$children,
			array(
				'layout'    => 'flex',
				'direction' => 'column',
				'gap'       => '10px',
			)
		);
	}

	/**
	 * Social icons of a person, null without any.
	 *
	 * @param array<string, string> $atts  Attributes.
	 * @param string                $align Alignment.
	 * @return array<string, mixed>|null
	 */
	private function person_icons( array $atts, string $align ): ?array {
		$links = array_filter( array_intersect_key( $atts, array_flip( AvadaAdapter::SOCIAL_NETWORKS ) ), static fn( string $url ): bool => '' !== trim( $url ) );
		if ( array() === $links ) {
			return null;
		}
		$look = array(
			'icons_boxed'        => (string) ( $atts['social_icon_boxed'] ?? '' ),
			'box_padding_top'    => (string) ( $atts['social_icon_padding'] ?? '' ),
			'icons_boxed_radius' => (string) ( $atts['social_icon_boxed_radius'] ?? '' ),
			'box_colors'         => (string) ( $atts['social_icon_boxed_colors'] ?? '' ),
			'icon_colors'        => (string) ( $atts['social_icon_colors'] ?? '' ),
			'color_type'         => (string) ( $atts['social_icon_color_type'] ?? '' ),
			'font_size'          => (string) ( $atts['social_icon_font_size'] ?? '' ),
			'alignment'          => $align,
			'margin_top'         => '35px',
			'margin_bottom'      => '10px',
		);
		return self::item( 'fusion_social_links', $links + $look );
	}

	/**
	 * Pricing table: one box per column, next to each other.
	 *
	 * @param array<string, string>            $atts    Attributes.
	 * @param array<int, array<string, mixed>> $columns Pricing columns.
	 * @return array<string, mixed>
	 */
	private function pricing_table( array $atts, array $columns ): array {
		$boxes = array_map( fn( array $column ): array => $this->pricing_column( array_filter( (array) $column['atts'], static fn( string $value ): bool => '' !== $value ) + $atts, (array) $column['children'] ), $columns );
		$count = max( 1, min( 6, count( $boxes ), max( 1, (int) ( $atts['columns'] ?? 1 ) ) ) );
		$gap   = (string) ( $atts['column_gap'] ?? '' );
		return array(
			'atts'     => array( 'margin_bottom' => '20px' ),
			'children' => $boxes,
			'box'      => $count > 1 ? array(
				'layout'  => 'grid',
				'columns' => $count,
				'gap'     => '' !== $gap ? $gap : '0px',
			) : array(),
		);
	}

	/**
	 * One column of a pricing table: title, price, rows, button.
	 *
	 * @param array<string, string>            $atts  Attributes of the column, then of the table.
	 * @param array<int, array<string, mixed>> $parts Price, rows and footer.
	 * @return array<string, mixed>
	 */
	private function pricing_column( array $atts, array $parts ): array {
		$is_full  = '2' !== (string) ( $atts['type'] ?? '1' );
		$rows     = $this->color( $atts, 'backgroundcolor', 'pricing_bg_color' );
		$frame    = $this->color( $atts, 'bordercolor', 'pricing_border_color' );
		$line     = array(
			'border_color' => $this->color( $atts, 'dividercolor', 'pricing_divider_color' ),
			'border_style' => 'solid',
		);
		$title    = $this->color( $atts, 'heading_color', $is_full ? 'full_boxed_pricing_box_heading_color' : 'sep_pricing_box_heading_color' );
		$children = array(
			self::box(
				array(
					'background_color'    => $rows,
					'border_sizes_bottom' => '1px',
				) + $line + self::padding( '15px' ),
				array(
					self::item(
						'fusion_title',
						array(
							'size'          => (string) ( $atts['heading_size'] ?? '3' ),
							'content_align' => 'center',
							'text_color'    => $title,
							'font_size'     => (string) ( $atts['title_font_size'] ?? '' ),
							'margin_top'    => '0px',
							'margin_bottom' => '0px',
						),
						(string) ( $atts['title'] ?? '' )
					),
				)
			),
		);
		foreach ( $parts as $part ) {
			$own = (array) ( $part['atts'] ?? array() );
			switch ( $part['tag'] ) {
				case 'fusion_pricing_price':
					$children[] = self::box( array( 'background_color' => $frame ) + self::padding( '15px' ), array( $this->price( $own, $atts ) ) );
					break;
				case 'fusion_pricing_row':
					$children[] = self::text(
						(string) ( $part['inner'] ?? '' ),
						array(
							'content_alignment' => 'center',
							'background_color'  => $rows,
							'border_sizes_top'  => '1px',
							'text_color'        => (string) ( $atts['body_text_color'] ?? '' ),
						) + $line + self::padding( '15px' )
					);
					break;
				case 'fusion_pricing_footer':
					$children[] = self::box(
						array(
							'background_color' => $frame,
							'border_sizes_top' => '1px',
						) + $line + self::padding( '15px' ),
						(array) ( $part['children'] ?? array() )
					);
					break;
			}
		}
		$frame_width = $is_full ? '9px' : '1px';
		return self::box(
			array(
				'border_size'  => '' !== $frame ? $frame_width : '',
				'border_color' => $frame,
				'border_style' => 'solid',
			) + self::padding( '0px' ),
			$children
		);
	}

	/**
	 * The price of a pricing column, between its currency and period in small letters.
	 *
	 * @param array<string, string> $price Attributes of the price.
	 * @param array<string, string> $atts  Attributes of the column, then of the table.
	 * @return array<string, mixed>
	 */
	private function price( array $price, array $atts ): array {
		$currency = trim( (string) ( $price['currency'] ?? '' ) );
		$time     = trim( (string) ( $price['time'] ?? '' ) );
		$size     = (string) ( $atts['price_font_size'] ?? '' );
		$size     = '' !== $size ? $size : '55px';
		$parts    = array(
			self::text(
				'<strong>' . esc_html( (string) ( $price['price'] ?? '' ) ) . '</strong>',
				array(
					'font_size'   => $size,
					'line_height' => '1.36',
					'text_color'  => $this->color( $atts, 'pricing_color', 'pricing_box_color' ),
				)
			),
		);
		if ( '' !== $currency ) {
			$sign     = self::text(
				esc_html( $currency ),
				array(
					'font_size'  => 'calc(' . $size . ' * 0.382)',
					'text_color' => '#505050',
				)
			);
			$is_after = 'right' === ( $price['currency_position'] ?? 'left' );
			array_splice( $parts, $is_after ? 1 : 0, 0, array( $sign ) );
		}
		if ( '' !== $time ) {
			$parts[] = self::text(
				'<em>' . esc_html( $time ) . '</em>',
				array(
					'font_size'  => 'calc(' . $size . ' * 0.2)',
					'text_color' => '#888888',
				)
			);
		}
		return self::box(
			self::padding( '0px' ),
			$parts,
			array(
				'layout'    => 'flex',
				'direction' => 'row',
				'justify'   => 'center',
				'align'     => 'center',
				'gap'       => '0px',
			)
		);
	}

	/**
	 * Progress bar: a box in a box, with the text on it, above or below.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @param string                $text Text.
	 * @return array<string, mixed>
	 */
	private function progress( array $atts, string $text ): array {
		$share  = max( 0, min( 100, (float) ( $atts['percentage'] ?? 70 ) ) );
		$shows  = 'no' !== ( $atts['show_percentage'] ?? 'yes' );
		$unit   = (string) ( $atts['unit'] ?? '' );
		$value  = $shows ? round( $share, 2 ) . $unit : '';
		$label  = self::text(
			trim( wp_strip_all_tags( $text ) . ' ' . $value ),
			array(
				'text_color'    => $this->color( $atts, 'textcolor', 'progressbar_text_color' ),
				'font_size'     => (string) ( $atts['text_font_size'] ?? '' ),
				'line_height'   => '1',
				'padding_left'  => '15px',
				'padding_right' => '15px',
			)
		);
		$place  = $this->setting( $atts, 'text_position', 'progressbar_text_position' );
		$height = $this->setting( $atts, 'height', 'progressbar_height' );
		$line   = $this->setting( $atts, 'filledbordersize', 'progressbar_filled_border_size' );
		$is_on  = ! in_array( $place, array( 'above_bar', 'below_bar' ), true );
		$bar    = self::box(
			array(
				'background_color' => $this->color( $atts, 'filledcolor', 'progressbar_filled_color' ),
				'border_size'      => $line,
				'border_style'     => 'solid',
				'border_color'     => $this->color( $atts, 'filledbordercolor', 'progressbar_filled_border_color' ),
				'min_height'       => '' !== $height ? $height : '37px',
			) + self::padding( '0px' ),
			$is_on ? array( $label ) : array()
		);
		$track  = self::box(
			array( 'background_color' => $this->color( $atts, 'unfilledcolor', 'progressbar_unfilled_color' ) ) + self::padding( '0px' ),
			array( $bar ),
			array(
				'layout'          => 'flex',
				'direction'       => 'column',
				'content_size'    => $share . '%',
				'content_justify' => 'left',
			)
		);
		$parts  = $is_on ? array( $track ) : array( $label, $track );
		return array(
			'atts'     => array( 'margin_bottom' => '10px' ),
			'children' => 'below_bar' === $place ? array_reverse( $parts ) : $parts,
		);
	}

	/**
	 * Countdown: its texts and link. The clock itself needs a script.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, mixed>
	 */
	private function countdown( array $atts ): array {
		$texts = array();
		foreach ( array( 'subheading', 'heading' ) as $part ) {
			$text = (string) ( $atts[ $part . '_text' ] ?? '' );
			if ( '' === $text ) {
				continue;
			}
			$is_heading = 'heading' === $part;
			$texts[]    = self::text(
				$is_heading ? '<strong>' . $text . '</strong>' : $text,
				array(
					'font_size'      => $this->setting( $atts, $part . '_font_size', 'countdown_' . $part . '_font_size' ),
					'text_color'     => $this->color( $atts, $part . '_text_color', 'countdown_' . $part . '_text_color' ),
					'letter_spacing' => $is_heading ? '2px' : '1px',
					'line_height'    => '1.4',
				)
			);
		}
		$children = array( self::box( self::padding( '0px' ), $texts, array( 'label' => '' ) ) );
		$link     = (string) ( $atts['link_url'] ?? '' );
		$label    = (string) ( $atts['link_text'] ?? '' );
		$color    = $this->color( $atts, 'link_text_color', 'countdown_link_text_color' );
		if ( '' !== $link && '' !== $label ) {
			$children[] = self::box( self::padding( '0px' ), array( self::text( '<a href="' . esc_url( $link ) . '"><strong>' . $label . '</strong></a>' ) ), array( 'link_color' => $color ) );
		}
		$background = $this->color( $atts, 'background_color', 'countdown_background_color' );
		return array(
			'atts'     => array( 'background_color' => $background ) + self::padding( '' !== $background ? '30px' : '0px' ),
			'children' => $children,
			'box'      => array(
				'layout'    => 'flex',
				'direction' => 'row',
				'justify'   => 'space-between',
				'align'     => 'center',
				'wrap'      => 'wrap',
				'gap'       => '15px',
				'note'      => 'countdown clock left out (needs a script)',
			),
		);
	}

	/**
	 * A setting of the element, or the Global Option.
	 *
	 * @param array<string, string> $atts   Attributes.
	 * @param string                $key    Attribute.
	 * @param string                $option Option key.
	 */
	private function setting( array $atts, string $key, string $option ): string {
		$own = trim( (string) ( $atts[ $key ] ?? '' ) );
		return '' !== $own ? $own : $this->options->value( $option );
	}

	/**
	 * A color of the element or the Global Option; '' for none and see-through ones.
	 *
	 * @param array<string, string> $atts   Attributes.
	 * @param string                $key    Attribute.
	 * @param string                $option Option key.
	 */
	private function color( array $atts, string $key, string $option ): string {
		$color = $this->options->resolve( $this->setting( $atts, $key, $option ) );
		return AvadaLook::is_clear( $color ) ? '' : $color;
	}

	/**
	 * The same padding on all sides.
	 *
	 * @param string $size Padding.
	 * @return array<string, string>
	 */
	private static function padding( string $size ): array {
		return array_fill_keys( array_keys( self::NO_PADDING ), $size );
	}

	/**
	 * A box around other parts.
	 *
	 * @param array<string, string>            $atts     Attributes.
	 * @param array<int, array<string, mixed>> $children Parts.
	 * @param array<string, mixed>             $box      Layout settings.
	 * @return array<string, mixed>
	 */
	private static function box( array $atts, array $children, array $box = array() ): array {
		return self::item( 'fusion_builder_container', $atts, '', $children ) + array( 'box' => $box );
	}

	/**
	 * A text without space below.
	 *
	 * @param string                $html HTML.
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, mixed>
	 */
	private static function text( string $html, array $atts = array() ): array {
		return self::item( 'fusion_text', $atts + array( 'margin_bottom' => '0px' ), $html );
	}

	/**
	 * One tree item.
	 *
	 * @param string                           $tag      Shortcode tag.
	 * @param array<string, string>            $atts     Attributes.
	 * @param string                           $inner    Content.
	 * @param array<int, array<string, mixed>> $children Children.
	 * @return array<string, mixed>
	 */
	private static function item( string $tag, array $atts, string $inner = '', array $children = array() ): array {
		return array(
			'tag'      => $tag,
			'atts'     => array_filter( $atts, static fn( string $value ): bool => '' !== $value ),
			'inner'    => $inner,
			'children' => $children,
			'raw'      => '',
		);
	}
}
