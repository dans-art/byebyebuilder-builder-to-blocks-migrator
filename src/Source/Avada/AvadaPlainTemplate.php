<?php
/**
 * Avada's own templates for posts and pages without a layout section.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

defined( 'ABSPATH' ) || exit;

/**
 * Avada's theme files put the parts of a post in a fixed order and the Global
 * Options turn them on or off (single.php, page.php). The same parts exist as
 * Layout elements, so the template is written with those.
 */
final class AvadaPlainTemplate {

	/**
	 * Takes the Global Options.
	 *
	 * @param AvadaOptions $options Global Options.
	 */
	public function __construct( private readonly AvadaOptions $options ) {}

	/**
	 * Content of a template as shortcodes.
	 *
	 * @param string $slug single or page.
	 */
	public function shortcodes( string $slug ): string {
		$type = array(
			'single' => 'post',
			'page'   => 'page',
		)[ $slug ] ?? '';
		if ( '' === $type ) {
			return '';
		}
		$sample = new \WP_Post(
			(object) array(
				'ID'        => 0,
				'post_type' => $type,
			)
		);
		$bar    = new AvadaTitleBar( $sample, $this->options );
		$parts  = 'single' === $slug ? $this->post( $bar->is_on() ) : self::tag( 'fusion_tb_content' ) . ( $this->options->is_on( 'comments_pages' ) ? $this->comments() : '' );
		$box    = array(
			'type'            => 'flex',
			'hundred_percent' => 'single' === $slug && $this->options->is_on( 'blog_width_100' ) ? 'yes' : 'no',
			'padding_top'     => $this->options->value( 'main_padding', 'top' ),
			'padding_bottom'  => $this->options->value( 'main_padding', 'bottom' ),
			'padding_left'    => '30px',
			'padding_right'   => '30px',
		);
		$column = array(
			'type'          => '1_1',
			'margin_top'    => '0px',
			'margin_bottom' => '0px',
		);
		return ( $bar->is_on() ? $bar->shortcodes() : '' )
			. self::tag( 'fusion_builder_container', $box ) . '[fusion_builder_row]' . self::tag( 'fusion_builder_column', $column )
			. $parts . '[/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
	}

	/**
	 * The parts of a blog post in the order of Avada's single.php.
	 *
	 * @param bool $has_bar The page title bar is shown.
	 */
	private function post( bool $has_bar ): string {
		$place    = $this->options->value( 'blog_post_title' );
		$title    = 'disabled' === $place ? '' : $this->title( $has_bar ? '2' : '1' );
		$is_below = 'below_title' === $this->options->value( 'blog_post_meta_position' ) && '' !== $title;
		$title    = $is_below ? $title . $this->meta() : $title;
		$image    = $this->options->is_on( 'featured_images_single' ) ? self::tag( 'fusion_tb_featured_slider', array( 'margin_bottom' => '30px' ) ) : '';
		$nav      = array(
			'layout'        => 'text',
			'margin_bottom' => '60px',
			'height'        => '34',
		);
		$out      = $this->options->is_on( 'blog_pn_nav' ) ? self::tag( 'fusion_tb_pagination', $nav ) : '';
		$out     .= 'above' === $place ? $title . $image : $image . $title;
		$out     .= self::tag( 'fusion_tb_content' ) . ( $is_below ? '' : $this->meta() );
		if ( $this->options->is_on( 'author_info' ) ) {
			$out .= $this->heading( __( 'About the Author', 'byebyebuilder-builder-to-blocks-migrator' ), $has_bar ? '3' : '2' );
			$out .= self::tag( 'fusion_tb_author', array( 'margin_top' => '15px' ) );
		}
		return $out . ( $this->options->is_on( 'blog_comments' ) ? $this->comments() : '' );
	}

	/**
	 * Title of the post.
	 *
	 * @param string $level Heading level.
	 */
	private function title( string $level ): string {
		$atts = array(
			'size'           => $level,
			'font_size'      => $this->options->value( 'post_title_typography', 'font-size' ),
			'line_height'    => $this->options->value( 'post_title_typography', 'line-height' ),
			'text_color'     => $this->options->value( 'post_title_typography', 'color' ),
			'margin_top'     => '0px',
			'margin_bottom'  => '18px',
			'dynamic_params' => base64_encode( (string) wp_json_encode( array( 'element_content' => array( 'data' => 'post_title' ) ) ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Avada's format.
		);
		return self::tag( 'fusion_title', $atts ) . '[/fusion_title]';
	}

	/**
	 * A heading of the parts below the post.
	 *
	 * @param string $text  Text.
	 * @param string $level Heading level.
	 */
	private function heading( string $text, string $level ): string {
		$atts = array(
			'size'          => $level,
			'font_size'     => $this->options->value( 'post_titles_extras_typography', 'font-size' ),
			'line_height'   => $this->options->value( 'post_titles_extras_typography', 'line-height' ),
			'margin_top'    => '55px',
			'margin_bottom' => '0px',
		);
		return self::tag( 'fusion_title', $atts ) . $text . '[/fusion_title]';
	}

	/**
	 * Details of the post, '' when none are shown.
	 */
	private function meta(): string {
		$parts = array(
			'author'         => 'post_meta_author',
			'published_date' => 'post_meta_date',
			'categories'     => 'post_meta_cats',
			'comments'       => 'post_meta_comments',
			'tags'           => 'post_meta_tags',
		);
		$shown = array_keys( array_filter( $parts, fn( string $option ): bool => $this->options->is_on( $option ) ) );
		$is_on = $this->options->is_on( 'post_meta' ) && array() !== $shown;
		return $is_on ? self::tag(
			'fusion_tb_meta',
			array(
				'meta'                   => implode( ',', $shown ),
				'separator'              => '|',
				'display_element_labels' => 'no',
				'author_label'           => __( 'By', 'byebyebuilder-builder-to-blocks-migrator' ),
				'margin_top'             => '20px',
			)
		) : '';
	}

	/**
	 * Comments.
	 */
	private function comments(): string {
		return self::tag(
			'fusion_tb_comments',
			array(
				'margin_top'   => '55px',
				'heading_size' => '2',
				'title_size'   => $this->options->value( 'post_titles_extras_typography', 'font-size' ),
			)
		);
	}

	/**
	 * Opening tag with its attributes.
	 *
	 * @param string                $name Tag.
	 * @param array<string, string> $atts Attributes.
	 */
	private static function tag( string $name, array $atts = array() ): string {
		return AvadaTitleBar::tag( $name, $atts );
	}
}
