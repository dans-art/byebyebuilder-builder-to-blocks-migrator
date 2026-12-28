<?php
/**
 * Avada dynamic data → core's own dynamic blocks.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

defined( 'ABSPATH' ) || exit;

/**
 * Most dynamic data has a core block that shows the same (post title, date,
 * terms, author, featured image, …); values that are the same on the whole
 * site are put in once. What is left stays dynamic and is frozen.
 */
final class AvadaDynamic {

	/**
	 * Text data with a core block.
	 */
	private const TEXT_BLOCKS = array(
		'post_title'         => 'core/post-title',
		'post_excerpt'       => 'core/post-excerpt',
		'post_date'          => 'core/post-date',
		'post_terms'         => 'core/post-terms',
		'post_reading_time'  => 'core/post-time-to-read',
		'post_comments'      => 'core/post-comments-count',
		'author_name'        => 'core/post-author-name',
		'author_description' => 'core/post-author-biography',
		'search_count'       => 'core/query-total',
	);

	/**
	 * Image data with a core block.
	 */
	private const IMAGE_BLOCKS = array(
		'post_featured_image' => 'core/post-featured-image',
		'author_avatar'       => 'core/avatar',
	);

	/**
	 * Decodes the dynamic settings of an element.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, array<string, mixed>> Attribute → setting.
	 */
	public static function params( array $atts ): array {
		$encoded = trim( (string) ( $atts['dynamic_params'] ?? '' ) );
		$params  = '' !== $encoded ? json_decode( (string) base64_decode( $encoded, true ), true ) : null; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Avada stores dynamic data base64-encoded.
		return is_array( $params ) ? array_filter( $params, 'is_array' ) : array();
	}

	/**
	 * Puts in data that is the same for the whole site (address, name, logo, year).
	 *
	 * @param array<string, mixed> $item    Parsed shortcode.
	 * @param AvadaOptions         $options Global Options.
	 * @return array<string, mixed>
	 */
	public static function resolve_site_data( array $item, AvadaOptions $options ): array {
		$params = self::params( (array) $item['atts'] );
		if ( array() === $params ) {
			return $item;
		}
		$left = array();
		foreach ( $params as $param => $setting ) {
			$source = (string) ( $setting['data'] ?? '' );
			if ( 'site_logo' === $source ) {
				$item = self::with_logo( $item, $options );
				continue;
			}
			$value = self::site_value( $source, $setting );
			if ( null === $value ) {
				$left[ $param ] = $setting;
				continue;
			}
			$value      = (string) ( $setting['before'] ?? '' ) . $value . (string) ( $setting['after'] ?? '' );
			$is_content = 'element_content' === $param;
			if ( $is_content ) {
				$item['inner'] = 'fusion_text' === $item['tag'] ? '<p>' . wp_kses_post( $value ) . '</p>' : wp_kses_post( $value );
				continue;
			}
			$item['atts'][ (string) $param ] = $value;
		}
		$item['atts']['dynamic_params'] = array() === $left ? '' : base64_encode( (string) wp_json_encode( $left ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Avada's format.
		return $item;
	}

	/**
	 * A site-wide value, or null when the data depends on the page.
	 *
	 * @param string               $source  Data source.
	 * @param array<string, mixed> $setting Dynamic setting.
	 */
	private static function site_value( string $source, array $setting ): ?string {
		$format = (string) ( $setting['format'] ?? '' );
		return match ( $source ) {
			'site_url'     => home_url( '/' ),
			'site_title'   => (string) get_bloginfo( 'name' ),
			'woo_shop_page_url'      => self::shop_page( 'shop' ),
			'woo_cart_page_url'      => self::shop_page( 'cart' ),
			'woo_checkout_page_url'  => self::shop_page( 'checkout' ),
			'woo_myaccount_page_url' => self::shop_page( 'myaccount' ),
			'site_tagline' => (string) get_bloginfo( 'description' ),
			'date'         => (string) wp_date( '' !== $format ? $format : (string) get_option( 'date_format', 'Y' ) ),
			default        => null,
		};
	}

	/**
	 * Address of a WooCommerce page.
	 *
	 * @param string $page shop, cart, checkout or myaccount.
	 */
	private static function shop_page( string $page ): ?string {
		$url = function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( $page ) : '';
		return '' !== $url ? $url : null;
	}

	/**
	 * Turns a dynamic logo into the image set as logo in the Global Options,
	 * at the size Avada shows it.
	 *
	 * @param array<string, mixed> $item    Parsed shortcode.
	 * @param AvadaOptions         $options Global Options.
	 * @return array<string, mixed>
	 */
	private static function with_logo( array $item, AvadaOptions $options ): array {
		$width      = (int) $options->value( 'logo', 'width' );
		$retina_id  = (int) $options->value( 'logo_retina', 'id' );
		$logo_id    = (int) $options->value( 'logo', 'id' );
		$has_retina = $retina_id > 0 && false !== wp_get_attachment_url( $retina_id );
		$id         = $has_retina ? $retina_id : $logo_id;
		$url        = $id > 0 ? (string) wp_get_attachment_url( $id ) : '';
		if ( '' === $url ) {
			$id  = 0;
			$url = $options->value( 'logo', 'url' );
		}
		$item['inner']            = $url;
		$item['atts']['image_id'] = $id > 0 ? $id . '|full' : '';
		// Avada writes the logo width onto the <img>; the element's maximum only caps it.
		$own_width        = trim( (string) ( $item['atts']['max_width'] ?? '' ) );
		$is_pixels        = 1 === preg_match( '/^\d+(\.\d+)?(px)?$/', $own_width );
		$own_pixels       = $is_pixels ? (float) $own_width : 0.0;
		$own_is_narrower  = $own_pixels > 0 && $own_pixels < $width;
		$takes_logo_width = $width > 0 && ! $own_is_narrower;
		if ( $takes_logo_width ) {
			$item['atts']['max_width'] = $width . 'px';
		}
		$has_alt = '' !== trim( (string) ( $item['atts']['alt'] ?? '' ) );
		if ( ! $has_alt ) {
			$item['atts']['alt'] = (string) get_bloginfo( 'name' );
		}
		return $item;
	}

	/**
	 * The core block for an element's dynamic data.
	 *
	 * @param string                              $type   Element type (heading, text, image, button).
	 * @param array<string, string>               $atts   Attributes.
	 * @param array<string, array<string, mixed>> $params Dynamic settings.
	 * @return array<string, mixed>|null Props of a theme element, or null when the data has no core block.
	 */
	public static function props( string $type, array $atts, array $params ): ?array {
		$setting = $params['element_content'] ?? array();
		$source  = (string) ( $setting['data'] ?? '' );
		$is_text = in_array( $type, array( 'heading', 'text', 'button' ), true );
		$is_link = 'post_permalink' === ( $params['link_url']['data'] ?? $params['link']['data'] ?? '' );
		if ( $is_text && 'page_title_custom_subheader' === $source ) {
			// A text of one page; the template it sits in has no place for it.
			return array(
				'kind' => 'omit',
				'note' => 'custom subtitle of the page title bar left out',
			);
		}
		$block = $is_text ? ( self::TEXT_BLOCKS[ $source ] ?? '' ) : '';
		$block = 'image' === $type ? ( self::IMAGE_BLOCKS[ $source ] ?? '' ) : $block;
		if ( '' === $block ) {
			return null;
		}
		if ( 'core/post-title' === $block ) {
			$is_heading = 'heading' === $type;
			return array(
				'kind'  => 'title',
				'block' => $block,
				'level' => $is_heading ? AvadaAdapter::title_level( $atts ) : 0,
				'link'  => $is_link && 'off' !== ( $atts['title_link'] ?? 'on' ),
			);
		}
		return array(
			'kind'  => 'simple',
			'block' => $block,
			'attrs' => self::block_attrs( $block, $atts, $setting, $is_link ),
		);
	}

	/**
	 * Attributes of the core block.
	 *
	 * @param string                $block   Block name.
	 * @param array<string, string> $atts    Element attributes.
	 * @param array<string, mixed>  $setting Dynamic setting of the content.
	 * @param bool                  $is_link Links to the post.
	 * @return array<string, mixed>
	 */
	private static function block_attrs( string $block, array $atts, array $setting, bool $is_link ): array {
		$before = (string) ( $setting['before'] ?? '' );
		$after  = (string) ( $setting['after'] ?? '' );
		switch ( $block ) {
			case 'core/post-featured-image':
				$width = trim( (string) ( $atts['max_width'] ?? '' ) );
				$ratio = AvadaAdapter::aspect_ratio( (string) ( $atts['aspect_ratio'] ?? '' ), (string) ( $atts['custom_aspect_ratio'] ?? '' ) );
				return array_filter(
					array(
						'isLink'      => $is_link,
						'width'       => $width,
						'aspectRatio' => $ratio,
						'natural'     => '' === $width && '' === $ratio,
					)
				);
			case 'core/avatar':
				return array_filter( array( 'size' => (int) ( $atts['max_width'] ?? 0 ) ) );
			case 'core/post-terms':
				$taxonomy = (string) ( $setting['type'] ?? '' );
				$taxonomy = taxonomy_exists( $taxonomy ) ? $taxonomy : 'category';
				$moved    = \ByeByeBuilder\Types\BuilderTypes::taxonomy( $taxonomy );
				return array_filter(
					array(
						'term'   => '' !== $moved ? $moved : $taxonomy,
						'prefix' => $before,
						'suffix' => $after,
					)
				);
			case 'core/post-date':
				$format = (string) ( $setting['format'] ?? '' );
				return array_filter(
					array(
						'format'   => $format,
						'isLink'   => $is_link,
						'modified' => 'modified' === ( $setting['type'] ?? '' ),
					)
				);
			case 'core/post-time-to-read':
				return array( 'displayAsRange' => false );
			default:
				return array();
		}
	}
}
