<?php
/**
 * What an Elementor widget looks like when nothing is set on it.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Elementor;

defined( 'ABSPATH' ) || exit;

/**
 * Elementor prints a default rule per widget type that links its colors and
 * typography to the kit's global colors and fonts. A widget's own value or its
 * own global reference wins, property by property. Buttons also get the
 * look of their size.
 */
final class ElementorDefaults {

	/**
	 * Widget → typography group prefix → kit font.
	 */
	private const TYPOGRAPHY = array(
		'heading'              => array( 'typography' => 'primary' ),
		'theme-post-title'     => array( 'typography' => 'primary' ),
		'theme-page-title'     => array( 'typography' => 'primary' ),
		'theme-site-title'     => array( 'typography' => 'primary' ),
		'theme-archive-title'  => array( 'typography' => 'primary' ),
		'text-editor'          => array( 'typography' => 'text' ),
		'theme-post-content'   => array( 'typography' => 'text' ),
		'theme-post-excerpt'   => array( 'typography' => 'text' ),
		'button'               => array( 'typography' => 'accent' ),
		'stripe-button'        => array( 'typography' => 'accent' ),
		'paypal-button'        => array( 'typography' => 'accent' ),
		'icon-list'            => array( 'icon_typography' => 'text' ),
		'nav-menu'             => array( 'menu_typography' => 'primary' ),
		'mega-menu'            => array( 'menu_item_title_typography' => 'accent' ),
		'icon-box'             => array(
			'title_typography'       => 'primary',
			'description_typography' => 'text',
		),
		'image-box'            => array(
			'title_typography'       => 'primary',
			'description_typography' => 'text',
		),
		'testimonial'          => array(
			'content_typography' => 'text',
			'name_typography'    => 'primary',
		),
		'accordion'            => array(
			'title_typography'   => 'primary',
			'content_typography' => 'text',
		),
		'toggle'               => array(
			'title_typography'   => 'primary',
			'content_typography' => 'text',
		),
		'nested-accordion'     => array( 'title_typography' => 'accent' ),
		'animated-headline'    => array( 'title_typography' => 'primary' ),
		'call-to-action'       => array(
			'title_typography'       => 'primary',
			'description_typography' => 'text',
		),
		'price-list'           => array(
			'heading_typography'     => 'primary',
			'price_typography'       => 'primary',
			'description_typography' => 'text',
		),
		'flip-box'             => array(
			'title_typography_a'       => 'primary',
			'title_typography_b'       => 'primary',
			'description_typography_a' => 'text',
			'description_typography_b' => 'text',
		),
		'testimonial-carousel' => array(
			'content_typography' => 'text',
			'name_typography'    => 'primary',
		),
		'post-info'            => array( 'icon_typography' => 'text' ),
		'post-navigation'      => array( 'label_typography' => 'secondary' ),
		'search-form'          => array( 'input_typography' => 'text' ),
		'posts'                => self::POST_FONTS['classic'] + self::POST_FONTS['cards'],
		'archive-posts'        => self::POST_FONTS['archive_classic'] + self::POST_FONTS['archive_cards'],
	);

	/**
	 * Fonts of the skins of the post lists.
	 */
	private const POST_FONTS = array(
		'classic'         => array(
			'classic_title_typography'     => 'primary',
			'classic_meta_typography'      => 'secondary',
			'classic_excerpt_typography'   => 'text',
			'classic_read_more_typography' => 'accent',
		),
		'cards'           => array(
			'cards_title_typography'     => 'primary',
			'cards_meta_typography'      => 'secondary',
			'cards_excerpt_typography'   => 'text',
			'cards_read_more_typography' => 'accent',
			'cards_badge_typography'     => 'accent',
		),
		'archive_classic' => array(
			'archive_classic_title_typography'     => 'primary',
			'archive_classic_meta_typography'      => 'secondary',
			'archive_classic_excerpt_typography'   => 'text',
			'archive_classic_read_more_typography' => 'accent',
		),
		'archive_cards'   => array(
			'archive_cards_title_typography'     => 'primary',
			'archive_cards_meta_typography'      => 'secondary',
			'archive_cards_excerpt_typography'   => 'text',
			'archive_cards_read_more_typography' => 'accent',
			'archive_cards_badge_typography'     => 'accent',
		),
	);

	/**
	 * Widget → color setting → kit color.
	 */
	private const COLORS = array(
		'heading'              => array( 'title_color' => 'primary' ),
		'theme-post-title'     => array( 'title_color' => 'primary' ),
		'theme-page-title'     => array( 'title_color' => 'primary' ),
		'theme-site-title'     => array( 'title_color' => 'primary' ),
		'theme-archive-title'  => array( 'title_color' => 'primary' ),
		'text-editor'          => array( 'text_color' => 'text' ),
		'theme-post-content'   => array( 'text_color' => 'text' ),
		'theme-post-excerpt'   => array( 'title_color' => 'text' ),
		'button'               => array( 'background_color' => 'accent' ),
		'stripe-button'        => array( 'background_color' => 'accent' ),
		'paypal-button'        => array( 'background_color' => 'accent' ),
		'icon-list'            => array(
			'text_color' => 'secondary',
			'icon_color' => 'primary',
		),
		'nav-menu'             => array( 'color_menu_item' => 'text' ),
		'mega-menu'            => array( 'menu_divider_color' => 'text' ),
		'divider'              => array( 'color' => 'secondary' ),
		'icon-box'             => array(
			'primary_color'     => 'primary',
			'title_color'       => 'primary',
			'description_color' => 'text',
		),
		'image-box'            => array(
			'title_color'       => 'primary',
			'description_color' => 'text',
		),
		'testimonial'          => array(
			'content_content_color' => 'text',
			'name_text_color'       => 'primary',
		),
		'accordion'            => array(
			'title_color'   => 'primary',
			'content_color' => 'text',
		),
		'toggle'               => array(
			'title_color'   => 'primary',
			'content_color' => 'text',
		),
		'nested-accordion'     => array( 'normal_title_color' => 'primary' ),
		'animated-headline'    => array(
			'title_color' => 'secondary',
			'words_color' => 'secondary',
		),
		'price-list'           => array(
			'heading_color'     => 'primary',
			'price_color'       => 'primary',
			'description_color' => 'text',
		),
		'testimonial-carousel' => array(
			'content_color' => 'text',
			'name_color'    => 'text',
		),
		'post-info'            => array( 'text_color' => 'secondary' ),
		'post-navigation'      => array( 'label_color' => 'text' ),
		'posts'                => array(
			'classic_title_color'     => 'secondary',
			'classic_read_more_color' => 'accent',
			'cards_title_color'       => 'secondary',
			'cards_read_more_color'   => 'accent',
			'cards_badge_bg_color'    => 'accent',
		),
		'archive-posts'        => array(
			'archive_classic_title_color'     => 'secondary',
			'archive_classic_read_more_color' => 'accent',
			'archive_cards_title_color'       => 'secondary',
			'archive_cards_read_more_color'   => 'accent',
			'archive_cards_badge_bg_color'    => 'accent',
		),
	);

	/**
	 * Widgets that print a heading without line spacing of its own.
	 */
	private const TITLES = array( 'heading', 'theme-post-title', 'theme-page-title', 'theme-site-title', 'theme-archive-title' );

	/**
	 * Padding of a container and space between elements, unless the kit sets them.
	 */
	private const CONTAINER_PADDING = 10;
	private const WIDGET_SPACE      = '20px';

	/**
	 * Elementor's own kit fonts (family, weight), used while the site never saved its kit.
	 */
	private const KIT_FONTS = array(
		'primary'   => array( 'Roboto', '600' ),
		'secondary' => array( 'Roboto Slab', '400' ),
		'text'      => array( 'Roboto', '400' ),
		'accent'    => array( 'Roboto', '500' ),
	);

	/**
	 * Elementor's own kit colors.
	 */
	private const KIT_COLORS = array(
		'primary'   => '#6EC1E4',
		'secondary' => '#54595F',
		'text'      => '#7A7A7A',
		'accent'    => '#61CE70',
	);

	/**
	 * Button size → font size, vertical padding, horizontal padding, radius (px).
	 */
	private const BUTTON_SIZES = array(
		'xs' => array( 13, 10, 20, 2 ),
		'sm' => array( 15, 12, 24, 3 ),
		'md' => array( 16, 15, 30, 4 ),
		'lg' => array( 18, 20, 40, 5 ),
		'xl' => array( 20, 25, 50, 6 ),
	);

	/**
	 * Fields of a typography group.
	 */
	private const FIELDS = array( 'font_family', 'font_size', 'font_weight', 'text_transform', 'font_style', 'text_decoration', 'line_height', 'letter_spacing', 'word_spacing' );

	/**
	 * Creates the defaults.
	 *
	 * @param array<string, array<string, mixed>> $fonts      Kit typography presets by ID.
	 * @param array<string, string>               $colors     Kit colors by ID.
	 * @param array<string, mixed>                $kit        Kit settings (button styles).
	 * @param bool                                $use_fonts  Elementor's default fonts are on.
	 * @param bool                                $use_colors Elementor's default colors are on.
	 */
	public function __construct(
		private readonly array $fonts,
		private readonly array $colors,
		private readonly array $kit = array(),
		private readonly bool $use_fonts = true,
		private readonly bool $use_colors = true,
	) {}

	/**
	 * Widgets Elementor centers unless set (its widget CSS: text-align: center).
	 */
	private const CENTERED = array( 'theme-site-logo' );

	/**
	 * Settings with the widget's defaults filled in.
	 *
	 * @param string               $widget   Widget type.
	 * @param array<string, mixed> $settings Settings (own global references resolved).
	 * @return array<string, mixed>
	 */
	public function apply( string $widget, array $settings ): array {
		$is_button = in_array( $widget, array( 'button', 'stripe-button', 'paypal-button' ), true );
		if ( $is_button ) {
			$settings = self::button_group( $settings );
		}
		if ( $this->use_fonts ) {
			foreach ( self::TYPOGRAPHY[ $widget ] ?? array() as $prefix => $font ) {
				$settings = self::fill_typography( $settings, $prefix, $this->font( $font ) );
			}
		}
		if ( $this->use_colors ) {
			foreach ( self::COLORS[ $widget ] ?? array() as $key => $color ) {
				if ( ! self::is_set( $settings, $key ) ) {
					$settings[ $key ] = $this->colors[ $color ] ?? self::KIT_COLORS[ $color ];
				}
			}
		}
		$is_title = in_array( $widget, self::TITLES, true );
		if ( $is_title ) {
			$settings = $this->title_line_height( $settings );
		}
		$is_centered = in_array( $widget, self::CENTERED, true );
		if ( $is_centered && ! self::is_set( $settings, 'align' ) ) {
			$settings['align'] = 'center';
		}
		return $is_button ? $this->button_size( $settings ) : $settings;
	}

	/**
	 * Container settings with the padding every container has.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	public function container( array $settings ): array {
		if ( ! self::is_set( $settings, 'padding' ) ) {
			$has_own             = self::is_set( $this->kit, 'container_padding' );
			$settings['padding'] = $has_own ? $this->kit['container_padding'] : self::sides( self::CONTAINER_PADDING, self::CONTAINER_PADDING );
		}
		return $settings;
	}

	/**
	 * Space between the elements of a container, unless it sets its own.
	 */
	public function widget_space(): string {
		$space = ElementorStyles::scalar( $this->kit['space_between_widgets'] ?? null );
		return '' !== $space ? $space : self::WIDGET_SPACE;
	}

	/**
	 * Line height 1 for a title, unless it or the kit's heading style sets one.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private function title_line_height( array $settings ): array {
		$tag    = (string) ( $settings['header_size'] ?? 'h2' );
		$is_set = self::is_set( $settings, 'typography_line_height' ) || self::is_set( $this->kit, $tag . '_typography_line_height' );
		if ( ! $is_set ) {
			$settings['typography_line_height'] = array(
				'unit' => 'em',
				'size' => 1,
			);
		}
		return $settings;
	}

	/**
	 * Kit font by ID, else Elementor's own.
	 *
	 * @param string $id Kit font ID.
	 * @return array<string, mixed>
	 */
	private function font( string $id ): array {
		$preset = $this->fonts[ $id ] ?? array();
		if ( array() !== $preset ) {
			return $preset;
		}
		return array(
			'typography_font_family' => self::KIT_FONTS[ $id ][0],
			'typography_font_weight' => self::KIT_FONTS[ $id ][1],
		);
	}

	/**
	 * Fills the fields of a typography group the element does not set. An own
	 * desktop value also beats the kit font's tablet and mobile values.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @param string               $prefix   Group prefix, e.g. typography or menu_typography.
	 * @param array<string, mixed> $preset   Kit font (typography_* fields).
	 * @return array<string, mixed>
	 */
	private static function fill_typography( array $settings, string $prefix, array $preset ): array {
		foreach ( self::FIELDS as $field ) {
			if ( self::is_set( $settings, $prefix . '_' . $field ) ) {
				continue;
			}
			foreach ( array( '', '_tablet', '_mobile' ) as $device ) {
				$key     = $prefix . '_' . $field . $device;
				$source  = 'typography_' . $field . $device;
				$is_free = ! self::is_set( $settings, $key );
				if ( $is_free && self::is_set( $preset, $source ) ) {
					$settings[ $key ] = $preset[ $source ];
				}
			}
		}
		return $settings;
	}

	/**
	 * A button's background group is "classic" unless set, and its padding has
	 * a name of its own.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private static function button_group( array $settings ): array {
		if ( ! self::is_set( $settings, 'background_background' ) ) {
			$settings['background_background'] = 'classic';
		}
		foreach ( array( '', '_tablet', '_mobile' ) as $device ) {
			if ( self::is_set( $settings, 'text_padding' . $device ) ) {
				$settings[ 'padding' . $device ] = $settings[ 'text_padding' . $device ];
			}
		}
		return $settings;
	}

	/**
	 * Look of the button's size, where neither the button nor the kit sets it.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private function button_size( array $settings ): array {
		$size = (string) ( $settings['size'] ?? 'sm' );
		[ $font_size, $vertical, $horizontal, $radius ] = self::BUTTON_SIZES[ $size ] ?? self::BUTTON_SIZES['sm'];

		$defaults = array(
			'typography_font_size'   => array( 'button_typography_font_size', self::px( $font_size ) ),
			'typography_line_height' => array(
				'button_typography_line_height',
				array(
					'unit' => 'em',
					'size' => 1,
				),
			),
			'padding'                => array( 'button_padding', self::sides( $vertical, $horizontal ) ),
			'border_radius'          => array( 'button_border_radius', self::sides( $radius, $radius ) ),
			'button_text_color'      => array( 'button_text_color', '#FFFFFF' ),
		);
		foreach ( $defaults as $key => [ $kit_key, $value ] ) {
			$is_set = self::is_set( $settings, $key ) || self::is_set( $this->kit, $kit_key );
			if ( ! $is_set ) {
				$settings[ $key ] = $value;
			}
		}
		return $settings;
	}

	/**
	 * Slider value in pixels.
	 *
	 * @param int $size Size.
	 * @return array<string, mixed>
	 */
	private static function px( int $size ): array {
		return array(
			'unit' => 'px',
			'size' => $size,
		);
	}

	/**
	 * Dimensions value in pixels.
	 *
	 * @param int $vertical   Top and bottom.
	 * @param int $horizontal Right and left.
	 * @return array<string, mixed>
	 */
	private static function sides( int $vertical, int $horizontal ): array {
		return array(
			'unit'   => 'px',
			'top'    => (string) $vertical,
			'right'  => (string) $horizontal,
			'bottom' => (string) $vertical,
			'left'   => (string) $horizontal,
		);
	}

	/**
	 * Whether a setting has a value (sliders and dimensions may be saved empty).
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @param string               $key      Key.
	 */
	private static function is_set( array $settings, string $key ): bool {
		$value = $settings[ $key ] ?? '';
		if ( ! is_array( $value ) ) {
			return '' !== (string) $value;
		}
		foreach ( array( 'size', 'top', 'right', 'bottom', 'left' ) as $field ) {
			if ( '' !== (string) ( $value[ $field ] ?? '' ) ) {
				return true;
			}
		}
		return false;
	}
}
