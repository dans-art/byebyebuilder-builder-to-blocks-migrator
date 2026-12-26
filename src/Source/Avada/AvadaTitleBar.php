<?php
/**
 * Avada's page title bar of a single page.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

defined( 'ABSPATH' ) || exit;

/**
 * Pages set the texts and the picture of their title bar themselves, which a
 * template for all pages cannot show. So the bar becomes the first section of
 * the page: the same container, title and text elements the builder has.
 */
final class AvadaTitleBar {

	/**
	 * Page options (_fusion).
	 *
	 * @var array<string, mixed>
	 */
	private array $page;

	/**
	 * Takes the page.
	 *
	 * @param \WP_Post     $post    Page.
	 * @param AvadaOptions $options Global Options.
	 */
	public function __construct( private readonly \WP_Post $post, private readonly AvadaOptions $options ) {
		$this->page = (array) get_post_meta( $post->ID, '_fusion', true );
	}

	/**
	 * Whether the page shows Avada's own title bar (and not a layout section).
	 */
	public function is_shown(): bool {
		$is_page     = 'page' === $this->post->post_type;
		$has_section = AvadaThemeParts::section_for( $this->post, 'page_title_bar' ) > 0;
		return $is_page && $this->is_on() && ! $has_section;
	}

	/**
	 * Whether the title bar is turned on.
	 */
	public function is_on(): bool {
		$bar = $this->setting( 'post' === $this->post->post_type ? 'blog_page_title_bar' : 'page_title_bar' );
		return ! in_array( $bar, array( '', 'no', 'hide' ), true );
	}

	/**
	 * The bar as builder elements.
	 */
	public function shortcodes(): string {
		$align     = $this->setting( 'page_title_alignment' );
		$align     = '' !== $align ? $align : 'left';
		$shows     = ! in_array( $this->setting( 'page_title_bar_text' ), array( '', '0', 'no' ), true );
		$has_trail = 'breadcrumbs' === $this->setting( 'page_title_bar_bs' );
		$parts     = $shows ? $this->title( $align ) . $this->subtitle( $align ) : '';
		if ( $has_trail ) {
			$parts .= self::tag( 'fusion_breadcrumbs', array( 'alignment' => $align ) );
		}
		$small  = $this->setting( 'page_title_mobile_height' );
		$space  = $this->space( $this->setting( 'page_title_height' ), $shows, $has_trail );
		$narrow = $this->space( $small, $shows, $has_trail );
		$box    = array(
			'type'                  => 'flex',
			'hundred_percent'       => 'yes' === $this->setting( 'page_title_100_width' ) ? 'yes' : 'no',
			'padding_top'           => $space,
			'padding_bottom'        => $space,
			'padding_top_medium'    => $narrow,
			'padding_bottom_medium' => $narrow,
			'padding_top_small'     => $narrow,
			'padding_bottom_small'  => $narrow,
			'background_color'      => $this->setting( 'page_title_bg_color' ),
			'background_image'      => $this->picture(),
			'background_position'   => 'center center',
			'padding_left'          => '30px',
			'padding_right'         => '30px',
			'admin_label'           => __( 'Page title', 'byebyebuilder-builder-to-blocks-migrator' ),
		);
		$column = array(
			'type'          => '1_1',
			'margin_top'    => '0px',
			'margin_bottom' => '0px',
		);
		return self::tag( 'fusion_builder_container', $box )
			. '[fusion_builder_row]' . self::tag( 'fusion_builder_column', $column ) . $parts
			. '[/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
	}

	/**
	 * Space above and below the texts that gives the bar its height.
	 *
	 * @param string $height    Height of the bar.
	 * @param bool   $shows     Shows the title.
	 * @param bool   $has_trail Shows breadcrumbs.
	 */
	private function space( string $height, bool $shows, bool $has_trail ): string {
		$line     = (float) $this->setting( 'page_title_line_height' );
		$title    = (float) $this->setting( 'page_title_font_size' ) * ( $line > 0 ? $line : 1.2 );
		$has_sub  = '' !== trim( (string) ( $this->page['page_title_custom_subheader'] ?? '' ) );
		$subtitle = $has_sub ? (float) $this->setting( 'page_title_subheader_font_size' ) * 1.7 : 0.0;
		$trail    = $has_trail ? (float) $this->setting( 'breadcrumbs_font_size' ) * 1.7 : 0.0;
		$inside   = ( $shows ? $title + $subtitle : 0.0 ) + $trail;
		return round( max( 10.0, ( (float) $height - $inside ) / 2 ) ) . 'px';
	}

	/**
	 * The title: an own text, or the title of the page.
	 *
	 * @param string $align Alignment.
	 */
	private function title( string $align ): string {
		$text = trim( (string) ( $this->page['page_title_custom_text'] ?? '' ) );
		$atts = array(
			'size'          => '1',
			'content_align' => $align,
			'font_size'     => $this->setting( 'page_title_font_size' ),
			'line_height'   => $this->setting( 'page_title_line_height' ),
			'text_color'    => $this->setting( 'page_title_color' ),
			'margin_top'    => '0px',
			'margin_bottom' => '0px',
		);
		if ( '' === $text ) {
			$atts['dynamic_params'] = base64_encode( (string) wp_json_encode( array( 'element_content' => array( 'data' => 'post_title' ) ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Avada's format.
		}
		return self::tag( 'fusion_title', $atts ) . $text . '[/fusion_title]';
	}

	/**
	 * The line below the title, '' when there is none.
	 *
	 * @param string $align Alignment.
	 */
	private function subtitle( string $align ): string {
		$text = trim( (string) ( $this->page['page_title_custom_subheader'] ?? '' ) );
		if ( '' === $text ) {
			return '';
		}
		$atts = array(
			'content_alignment' => $align,
			'font_size'         => $this->setting( 'page_title_subheader_font_size' ),
			'text_color'        => $this->setting( 'page_title_subheader_color' ),
			'margin_bottom'     => '0px',
		);
		return self::tag( 'fusion_text', $atts ) . '<p>' . $text . '</p>[/fusion_text]';
	}

	/**
	 * Address of the picture, from this site when it is in the media library.
	 */
	private function picture(): string {
		$own    = (array) ( $this->page['page_title_bg'] ?? array() );
		$has    = '' !== trim( (string) ( $own['url'] ?? '' ) );
		$id     = (int) ( $has ? ( $own['id'] ?? $this->page['page_title_bar_bg_id'] ?? 0 ) : $this->options->value( 'page_title_bg', 'id' ) );
		$local  = $id > 0 ? (string) wp_get_attachment_url( $id ) : '';
		$stored = $has ? (string) $own['url'] : $this->options->value( 'page_title_bg', 'url' );
		return '' !== $local ? $local : $stored;
	}

	/**
	 * A page's setting, else the Global Option.
	 *
	 * @param string $key Key.
	 */
	private function setting( string $key ): string {
		$own    = $this->page[ $key ] ?? '';
		$own    = is_scalar( $own ) ? trim( (string) $own ) : '';
		$is_own = ! in_array( $own, array( '', 'default' ), true );
		return $is_own ? $own : $this->options->value( $key );
	}

	/**
	 * Opening tag with its attributes.
	 *
	 * @param string                $name Tag.
	 * @param array<string, string> $atts Attributes.
	 */
	public static function tag( string $name, array $atts ): string {
		$out = '';
		foreach ( array_filter( $atts, static fn( string $value ): bool => '' !== $value ) as $key => $value ) {
			$out .= ' ' . $key . '="' . esc_attr( $value ) . '"';
		}
		return '[' . $name . $out . ']';
	}
}
