<?php
/**
 * Avada (Fusion Builder) source adapter (§4).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

use ByeByeBuilder\Detect\DetectResult;
use ByeByeBuilder\IR\Document;
use ByeByeBuilder\IR\Node;
use ByeByeBuilder\IR\SourceInfo;
use ByeByeBuilder\IR\StyleSet;
use ByeByeBuilder\IR\Visibility;
use ByeByeBuilder\Source\SourceAdapter;

defined( 'ABSPATH' ) || exit;

/**
 * Reads Avada shortcode content into IR. Works with Avada active, inactive or deleted.
 */
final class AvadaAdapter implements SourceAdapter {

	/**
	 * Social networks core/social-link supports, keyed by Avada attribute.
	 */
	private const SOCIAL_NETWORKS = array(
		'facebook',
		'twitter',
		'instagram',
		'linkedin',
		'youtube',
		'pinterest',
		'tumblr',
		'vimeo',
		'flickr',
		'dribbble',
		'reddit',
		'skype',
		'soundcloud',
		'spotify',
		'tiktok',
		'twitch',
		'whatsapp',
		'telegram',
		'mail',
		'email',
		'github',
		'mastodon',
		'snapchat',
		'yelp',
		'vk',
		'xing',
		'behance',
		'deviantart',
		'rss',
	);

	/**
	 * Global color resolver (lazy).
	 *
	 * @var AvadaColors|null
	 */
	private ?AvadaColors $colors = null;

	/**
	 * Avada version of the post being parsed.
	 *
	 * @var string
	 */
	private string $version = '';

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'avada';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'Avada';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return defined( 'FUSION_BUILDER_VERSION' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function installed_version(): ?string {
		$option = (string) get_option( 'avada_version', '' );
		if ( '' !== $option ) {
			return $option;
		}
		$theme = wp_get_theme( 'Avada' );
		return $theme->exists() ? (string) $theme->get( 'Version' ) : null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function min_version(): string {
		return '7.0';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param \WP_Post $post Post.
	 */
	public function detect( \WP_Post $post ): ?DetectResult {
		$has_container = str_contains( $post->post_content, '[fusion_builder_container' );
		$status        = (string) get_post_meta( $post->ID, 'fusion_builder_status', true );
		$is_active     = 'active' === $status && str_contains( $post->post_content, '[fusion_' );
		if ( ! $has_container && ! $is_active ) {
			return null;
		}
		return new DetectResult( $this->id(), (string) $this->installed_version() );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param \WP_Post $post Post.
	 */
	public function parse( \WP_Post $post ): Document {
		$this->colors  = $this->colors ?? new AvadaColors();
		$this->version = (string) $this->installed_version();
		$parser        = new ShortcodeParser( \Closure::fromCallable( array( AvadaElements::class, 'is_builder_tag' ) ) );
		$tree          = $parser->parse( $post->post_content );
		$nodes         = $this->nodes( $tree, '' );
		$document      = new Document( $post->ID, $this->id(), $this->version, $nodes, $this->page_settings( $post ) );
		foreach ( $parser->warnings() as $warning ) {
			$document->add_warning( $warning );
		}
		return $document;
	}

	/**
	 * {@inheritDoc}
	 */
	public function template_post_types(): array {
		return array( 'fusion_template', 'fusion_element', 'fusion_tb_layout', 'fusion_tb_section', 'fusion_form', 'awb_off_canvas', 'slide' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $tag Shortcode tag.
	 */
	public function owns_shortcode( string $tag ): bool {
		return AvadaElements::is_builder_tag( $tag );
	}

	/**
	 * Converts tree nodes to IR nodes.
	 *
	 * @param array<int, array<string, mixed>> $tree Tree nodes.
	 * @param string                           $path Parent path.
	 * @return array<int, Node>
	 */
	private function nodes( array $tree, string $path ): array {
		$nodes = array();
		foreach ( array_values( $tree ) as $index => $item ) {
			$here    = '' === $path ? (string) $index : $path . '/' . $index;
			$is_text = '#text' === $item['tag'];
			$node    = $is_text ? $this->text_node( $item, $here ) : $this->element_node( $item, $here );
			$nodes[] = apply_filters( 'byebyebuilder_ir_node', $node, 'avada' );
		}
		return $nodes;
	}

	/**
	 * Free text between builder tags: a lone shortcode, or HTML text.
	 *
	 * @param array<string, mixed> $item Tree node.
	 * @param string               $path Path.
	 */
	private function text_node( array $item, string $path ): Node {
		$text      = trim( (string) $item['raw'] );
		$source    = new SourceInfo( 'avada', '#text', 'avada-' . $path, $this->version );
		$is_single = (bool) preg_match( '/^\[([a-zA-Z0-9_\-]+)[^\]]*\](?:.*\[\/\1\])?$/s', $text, $match );
		if ( $is_single ) {
			return new Node(
				'shortcode',
				$source,
				array(
					'text' => $text,
					'tag'  => $match[1],
				),
				raw: $item,
				path: $path
			);
		}
		return new Node( 'text', $source, array( 'html' => $text ), raw: $item, path: $path );
	}

	/**
	 * One builder element.
	 *
	 * @param array<string, mixed> $item Tree node.
	 * @param string               $path Path.
	 */
	private function element_node( array $item, string $path ): Node {
		$tag    = (string) $item['tag'];
		$atts   = (array) $item['atts'];
		$type   = AvadaElements::type( $tag );
		$source = new SourceInfo( 'avada', $tag, 'avada-' . $path, $this->version );
		$styles = AvadaStyles::styles( $atts, $this->colors ?? new AvadaColors() );
		$vis    = AvadaStyles::visibility( $atts );
		$props  = $this->props( $type, $tag, $atts, $item );
		$this->user_attributes( $atts, $props, $styles );

		$is_separator = 'divider' === $type && 'fusion_separator' === $tag;
		$is_spacer    = $is_separator && $this->is_spacer( $atts );
		if ( $is_spacer ) {
			$type = 'spacer';
		}
		$has_dynamic = '' !== trim( (string) ( $atts['dynamic_params'] ?? '' ) );
		if ( $has_dynamic ) {
			$props['element_type'] = $type;
			$type                  = 'dynamic';
		}
		if ( in_array( $tag, AvadaElements::NEEDS_JS, true ) ) {
			$props['needs_js'] = true;
		}
		$is_layout = in_array( $type, array( 'container', 'columns', 'column' ), true );
		$children  = $is_layout ? $this->nodes( (array) $item['children'], $path ) : array();
		$node      = new Node( $type, $source, $props, $styles, $vis, $children, $item, $path );
		if ( $has_dynamic ) {
			$node->add_note( 'dynamic content frozen' );
		}
		return $node;
	}

	/**
	 * Separators with no line act as spacers.
	 *
	 * @param array<string, string> $atts Attributes.
	 */
	private function is_spacer( array $atts ): bool {
		$style = (string) ( $atts['style_type'] ?? '' );
		return '' === $style || 'none' === $style;
	}

	/**
	 * User-entered class and ID, plus element custom CSS.
	 *
	 * @param array<string, string> $atts   Attributes.
	 * @param array<string, mixed>  $props  Props (by reference).
	 * @param StyleSet              $styles Styles.
	 */
	private function user_attributes( array $atts, array &$props, StyleSet $styles ): void {
		$class = trim( (string) ( $atts['class'] ?? '' ) );
		$id    = trim( (string) ( $atts['id'] ?? '' ) );
		if ( '' !== $class ) {
			$props['className'] = $class;
		}
		if ( '' !== $id ) {
			$props['anchor'] = $id;
		}
		$css = trim( (string) ( $atts['custom_css'] ?? '' ) );
		if ( '' !== $css ) {
			$styles->set_custom_css( $css );
		}
	}

	/**
	 * Normalized content values per IR type.
	 *
	 * @param string                $type IR type.
	 * @param string                $tag  Shortcode tag.
	 * @param array<string, string> $atts Attributes.
	 * @param array<string, mixed>  $item Tree node.
	 * @return array<string, mixed>
	 */
	private function props( string $type, string $tag, array $atts, array $item ): array {
		$inner    = (string) ( $item['inner'] ?? '' );
		$children = (array) ( $item['children'] ?? array() );
		switch ( $type ) {
			case 'container':
				return array(
					'label'      => (string) ( $atts['admin_label'] ?? '' ),
					'full_width' => 'yes' === ( $atts['hundred_percent'] ?? '' ),
					'layout'     => (string) ( $atts['type'] ?? 'legacy' ),
				);
			case 'column':
				return array( 'width' => self::fraction_to_percent( (string) ( $atts['type'] ?? $atts['layout'] ?? '1_1' ) ) );
			case 'heading':
				return array(
					'text'  => trim( $inner ),
					'level' => max( 1, min( 6, (int) ( $atts['size'] ?? 1 ) ) ),
				);
			case 'text':
				return array( 'html' => $inner );
			case 'image':
				[ $id, $size ] = array_pad( explode( '|', (string) ( $atts['image_id'] ?? '' ) ), 2, '' );
				return array(
					'id'   => (int) $id,
					'size' => $size,
					'url'  => trim( wp_strip_all_tags( $inner ) ),
					'alt'  => (string) ( $atts['alt'] ?? '' ),
					'link' => (string) ( $atts['link'] ?? '' ),
				);
			case 'button':
				return array(
					'text' => trim( wp_strip_all_tags( $inner ) ),
					'url'  => (string) ( $atts['link'] ?? '' ),
				);
			case 'icon':
				return array( 'icon' => (string) ( $atts['icon'] ?? '' ) );
			case 'list':
				return array( 'items' => $this->child_texts( $children ) );
			case 'video':
				return $this->video_props( $tag, $atts, $inner );
			case 'gallery':
				return array( 'count' => count( $this->child_elements( $children ) ) );
			case 'tabs':
			case 'accordion':
			case 'quote':
			case 'feature_box':
				return array( 'items' => $this->child_items( $children ) );
			case 'table':
				return array( 'html' => $inner );
			case 'alert':
				return array( 'text' => trim( wp_strip_all_tags( $inner ) ) );
			case 'social_links':
				return $this->social_props( $atts );
			case 'post_grid':
				return array( 'query' => array_intersect_key( $atts, array_flip( array( 'number_posts', 'cat_slug', 'exclude_cats', 'tag_slug', 'exclude_tags', 'offset', 'orderby', 'order', 'post_type', 'pull_by' ) ) ) );
			case 'raw_html':
				return array( 'html' => self::maybe_base64( $inner ) );
			case 'global':
				return array( 'ref' => (int) ( $atts['id'] ?? 0 ) );
			case 'form':
				$form_id = (int) ( $atts['form_post_id'] ?? 0 );
				return array(
					'form_id' => $form_id,
					'label'   => $form_id > 0 ? get_the_title( $form_id ) : '',
				);
			default:
				return array( 'html' => $inner );
		}
	}

	/**
	 * Video host and ID.
	 *
	 * @param string                $tag   Tag.
	 * @param array<string, string> $atts  Attributes.
	 * @param string                $inner Inner content.
	 * @return array<string, mixed>
	 */
	private function video_props( string $tag, array $atts, string $inner ): array {
		if ( 'fusion_youtube' === $tag ) {
			return array(
				'host' => 'youtube',
				'id'   => (string) ( $atts['id'] ?? '' ),
			);
		}
		if ( 'fusion_vimeo' === $tag ) {
			return array(
				'host' => 'vimeo',
				'id'   => (string) ( $atts['id'] ?? '' ),
			);
		}
		$src = (string) ( $atts['video'] ?? $atts['video_webm'] ?? trim( $inner ) );
		return array(
			'host' => '' !== $src ? 'self' : '',
			'src'  => $src,
		);
	}

	/**
	 * Social networks used by fusion_social_links.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, mixed>
	 */
	private function social_props( array $atts ): array {
		$known   = array();
		$unknown = array();
		foreach ( $atts as $key => $value ) {
			$has_value  = '' !== trim( $value );
			$is_network = in_array( $key, self::SOCIAL_NETWORKS, true );
			$is_custom  = str_starts_with( $key, 'custom_' ) && ! str_contains( $key, 'color' );
			if ( $has_value && $is_network ) {
				$known[] = $key;
			}
			if ( $has_value && $is_custom ) {
				$unknown[] = $key;
			}
		}
		return array(
			'networks' => $known,
			'unknown'  => $unknown,
		);
	}

	/**
	 * Element children (no text nodes).
	 *
	 * @param array<int, array<string, mixed>> $children Tree children.
	 * @return array<int, array<string, mixed>>
	 */
	private function child_elements( array $children ): array {
		return array_values( array_filter( $children, static fn( array $child ): bool => '#text' !== $child['tag'] ) );
	}

	/**
	 * Plain texts of child elements (list items).
	 *
	 * @param array<int, array<string, mixed>> $children Tree children.
	 * @return array<int, string>
	 */
	private function child_texts( array $children ): array {
		return array_map( static fn( array $child ): string => trim( wp_strip_all_tags( (string) ( $child['inner'] ?? '' ) ) ), $this->child_elements( $children ) );
	}

	/**
	 * Title + content of child items (tabs, toggles, testimonials, content boxes).
	 *
	 * @param array<int, array<string, mixed>> $children Tree children.
	 * @return array<int, array<string, string>>
	 */
	private function child_items( array $children ): array {
		$items = array();
		foreach ( $this->child_elements( $children ) as $child ) {
			$items[] = array(
				'title'   => (string) ( $child['atts']['title'] ?? $child['atts']['name'] ?? '' ),
				'content' => (string) ( $child['inner'] ?? '' ),
			);
		}
		return $items;
	}

	/**
	 * Page-level settings (D24).
	 *
	 * @param \WP_Post $post Post.
	 * @return array<string, mixed>
	 */
	private function page_settings( \WP_Post $post ): array {
		$options   = (array) get_post_meta( $post->ID, '_fusion', true );
		$template  = (string) get_post_meta( $post->ID, '_wp_page_template', true );
		$css       = (string) get_post_meta( $post->ID, '_fusion_builder_custom_css', true );
		$settings  = array(
			'template'   => $template,
			'custom_css' => trim( $css ),
		);
		$title_bar = (string) ( $options['page_title_bar'] ?? '' );
		if ( 'no' === $title_bar || 'hide' === $title_bar ) {
			$settings['hide_title'] = true;
		}
		foreach ( array( 'sidebar_position', 'main_padding', 'display_header', 'display_footer', 'page_bg_color', 'page_bg' ) as $key ) {
			$value  = $options[ $key ] ?? '';
			$is_set = is_scalar( $value ) && '' !== (string) $value && 'default' !== $value;
			if ( $is_set ) {
				$settings['other'][ $key ] = $value;
			}
		}
		return $settings;
	}

	/**
	 * '1_3' → '33.33%'.
	 *
	 * @param string $fraction Avada column type.
	 */
	public static function fraction_to_percent( string $fraction ): string {
		$matched = preg_match( '/^(\d+)_(\d+)$/', $fraction, $parts );
		if ( ! $matched || 0 === (int) $parts[2] ) {
			return '';
		}
		$percent = round( (int) $parts[1] / (int) $parts[2] * 100, 2 );
		return rtrim( rtrim( number_format( $percent, 2, '.', '' ), '0' ), '.' ) . '%';
	}

	/**
	 * Decodes base64 fusion_code content when it is valid base64 and valid UTF-8.
	 *
	 * @param string $content Content.
	 */
	public static function maybe_base64( string $content ): string {
		$trimmed   = trim( $content );
		$looks_b64 = '' !== $trimmed && (bool) preg_match( '/^[A-Za-z0-9+\/=\s]+$/', $trimmed );
		if ( ! $looks_b64 ) {
			return $content;
		}
		$decoded  = base64_decode( $trimmed, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Avada stores fusion_code as base64.
		$is_valid = false !== $decoded && mb_check_encoding( $decoded, 'UTF-8' );
		return $is_valid ? $decoded : $content;
	}
}
