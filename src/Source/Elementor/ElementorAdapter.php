<?php
/**
 * Elementor source adapter (§5). M1 reads classic (V3) elements; atomic (V4)
 * elements are recognised and fall back to HTML until the V4 reader (M3).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Elementor;

use ByeByeBuilder\Detect\DetectResult;
use ByeByeBuilder\IR\Document;
use ByeByeBuilder\IR\Node;
use ByeByeBuilder\IR\SourceInfo;
use ByeByeBuilder\Source\ParseException;
use ByeByeBuilder\Source\SourceAdapter;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the _elementor_data JSON tree into IR.
 */
final class ElementorAdapter implements SourceAdapter {

	/**
	 * Font Awesome brand → core/social-link service.
	 */
	private const SOCIAL_SERVICES = array(
		'facebook',
		'twitter',
		'x-twitter',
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
		'envelope',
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
	 * Kit colors by global ID.
	 *
	 * @var array<string, string>|null
	 */
	private ?array $kit_colors = null;

	/**
	 * Elementor version of the post being parsed.
	 *
	 * @var string
	 */
	private string $version = '';

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'elementor';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'Elementor';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return defined( 'ELEMENTOR_VERSION' );
	}

	/**
	 * Elementor Pro is loaded (needed to render Pro widgets).
	 */
	public function is_pro_available(): bool {
		return defined( 'ELEMENTOR_PRO_VERSION' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function installed_version(): ?string {
		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			return (string) ELEMENTOR_VERSION;
		}
		return self::plugin_version( 'elementor/elementor.php' );
	}

	/**
	 * Installed Elementor Pro version, null when not installed.
	 */
	public function installed_pro_version(): ?string {
		if ( defined( 'ELEMENTOR_PRO_VERSION' ) ) {
			return (string) ELEMENTOR_PRO_VERSION;
		}
		return self::plugin_version( 'elementor-pro/elementor-pro.php' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function min_version(): string {
		return '3.6';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param \WP_Post $post Post.
	 */
	public function detect( \WP_Post $post ): ?DetectResult {
		$mode     = (string) get_post_meta( $post->ID, '_elementor_edit_mode', true );
		$data     = get_post_meta( $post->ID, '_elementor_data', true );
		$has_data = ! empty( $data ) && '[]' !== $data;
		if ( 'builder' !== $mode || ! $has_data ) {
			return null;
		}
		return new DetectResult( $this->id(), (string) get_post_meta( $post->ID, '_elementor_version', true ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param \WP_Post $post Post.
	 */
	public function parse( \WP_Post $post ): Document {
		$this->version = (string) get_post_meta( $post->ID, '_elementor_version', true );
		$elements      = self::decode( get_post_meta( $post->ID, '_elementor_data', true ) );
		$nodes         = $this->nodes( $elements, '' );
		return new Document( $post->ID, $this->id(), $this->version, $nodes, $this->page_settings( $post ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function template_post_types(): array {
		return array( 'elementor_library', 'elementor_snippet', 'elementor_font', 'elementor_icons', 'e-floating-buttons' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $tag Shortcode tag.
	 */
	public function owns_shortcode( string $tag ): bool {
		return 'elementor-template' === $tag;
	}

	/**
	 * Decodes _elementor_data (JSON string, or the old array format).
	 *
	 * @param mixed $raw Meta value.
	 * @return array<int, array<string, mixed>>
	 * @throws ParseException On invalid JSON.
	 */
	public static function decode( mixed $raw ): array {
		if ( is_array( $raw ) ) {
			return $raw;
		}
		$decoded = json_decode( (string) $raw, true );
		if ( ! is_array( $decoded ) ) {
			throw new ParseException( 'Invalid _elementor_data JSON: ' . esc_html( json_last_error_msg() ) );
		}
		return $decoded;
	}

	/**
	 * Converts an element list.
	 *
	 * @param array<int, mixed> $elements Elements.
	 * @param string            $path     Parent path.
	 * @return array<int, Node>
	 */
	private function nodes( array $elements, string $path ): array {
		$nodes = array();
		foreach ( array_values( $elements ) as $index => $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			$here    = '' === $path ? (string) $index : $path . '/' . $index;
			$node    = $this->node( $element, $here );
			$nodes[] = apply_filters( 'byebyebuilder_ir_node', $node, 'elementor' );
		}
		return $nodes;
	}

	/**
	 * Converts one element.
	 *
	 * @param array<string, mixed> $element Element.
	 * @param string               $path    Path.
	 */
	private function node( array $element, string $path ): Node {
		$el_type  = (string) ( $element['elType'] ?? '' );
		$widget   = (string) ( $element['widgetType'] ?? '' );
		$name     = 'widget' === $el_type ? $widget : $el_type;
		$settings = $this->resolve_globals( (array) ( $element['settings'] ?? array() ) );
		$source   = new SourceInfo( 'elementor', $name, (string) ( $element['id'] ?? '' ), $this->version );
		$styles   = ElementorStyles::styles( $settings );
		$vis      = ElementorStyles::visibility( $settings );
		$children = (array) ( $element['elements'] ?? array() );

		$is_atomic = str_starts_with( $name, 'e-' );
		if ( $is_atomic ) {
			$node = new Node( 'unknown', $source, array( 'atomic' => true ), $styles, $vis, array(), $element, $path );
			return $node->add_note( 'Atomic (V4) element; converted from M3, HTML fallback for now.' );
		}

		$type  = $this->type( $el_type, $widget );
		$props = $this->props( $type, $widget, $settings );
		if ( 'global' === $widget ) {
			$props['ref'] = (int) ( $element['templateID'] ?? 0 );
		}
		$this->user_attributes( $settings, $props );

		if ( in_array( $widget, ElementorElements::NEEDS_JS, true ) ) {
			$props['needs_js'] = true;
		}
		if ( in_array( $widget, ElementorElements::PRO_WIDGETS, true ) ) {
			$props['requires_pro'] = true;
		}
		$has_dynamic = ! empty( $settings['__dynamic__'] );
		if ( $has_dynamic ) {
			$props['element_type'] = $type;
			$type                  = 'dynamic';
		}

		$child_nodes = $this->child_nodes( $type, $el_type, $children, $path, $source );
		$node        = new Node( $type, $source, $props, $styles, $vis, $child_nodes, $element, $path );
		if ( $has_dynamic ) {
			$node->add_note( 'dynamic content frozen' );
		}
		if ( 'unknown' === $type && '' !== $widget ) {
			$plugin = $this->widget_plugin( $widget );
			if ( '' !== $plugin ) {
				$node->add_note( 'Add-on widget from ' . $plugin );
			}
		}
		return $node;
	}

	/**
	 * Children per element kind. A classic section becomes container > columns > column.
	 *
	 * @param string            $type     IR type.
	 * @param string            $el_type  elType.
	 * @param array<int, mixed> $children Child elements.
	 * @param string            $path     Path.
	 * @param SourceInfo        $source   Source of the parent.
	 * @return array<int, Node>
	 */
	private function child_nodes( string $type, string $el_type, array $children, string $path, SourceInfo $source ): array {
		$walks_children = in_array( $type, array( 'container', 'column', 'tabs', 'accordion' ), true );
		if ( ! $walks_children ) {
			return array();
		}
		$nodes = $this->nodes( $children, $path );
		if ( 'section' === $el_type ) {
			$row   = new SourceInfo( 'elementor', 'section', $source->id . '-row', $this->version );
			$nodes = array( new Node( 'columns', $row, array(), children: $nodes, path: $path . '/row' ) );
		}
		return $nodes;
	}

	/**
	 * IR type of an element.
	 *
	 * @param string $el_type elType.
	 * @param string $widget  widgetType.
	 */
	private function type( string $el_type, string $widget ): string {
		return match ( $el_type ) {
			'section', 'container' => 'container',
			'column'               => 'column',
			'widget'               => ElementorElements::type( $widget ),
			default                => 'unknown',
		};
	}

	/**
	 * User-entered class and ID (never builder-generated classes).
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @param array<string, mixed> $props    Props (by reference).
	 */
	private function user_attributes( array $settings, array &$props ): void {
		$class = trim( (string) ( $settings['_css_classes'] ?? $settings['css_classes'] ?? '' ) );
		$id    = trim( (string) ( $settings['_element_id'] ?? $settings['element_id'] ?? '' ) );
		if ( '' !== $class ) {
			$props['className'] = $class;
		}
		if ( '' !== $id ) {
			$props['anchor'] = $id;
		}
	}

	/**
	 * Normalized content values per IR type.
	 *
	 * @param string               $type     IR type.
	 * @param string               $widget   Widget type.
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private function props( string $type, string $widget, array $settings ): array {
		switch ( $type ) {
			case 'container':
				$is_full_content = 'full' === ( $settings['content_width'] ?? '' );
				$is_full_layout  = 'full_width' === ( $settings['layout'] ?? '' );
				return array(
					'full_width' => $is_full_content || $is_full_layout,
					'layout'     => (string) ( $settings['container_type'] ?? 'flex' ),
					'direction'  => (string) ( $settings['flex_direction'] ?? '' ),
				);
			case 'column':
				$size = $settings['_inline_size'] ?? $settings['_column_size'] ?? '';
				return array( 'width' => is_numeric( $size ) ? round( (float) $size, 2 ) . '%' : '' );
			case 'heading':
				$level          = (int) ltrim( (string) ( $settings['header_size'] ?? 'h2' ), 'h' );
				$is_valid_level = $level >= 1 && $level <= 6;
				return array(
					'text'  => (string) ( $settings['title'] ?? '' ),
					'level' => $is_valid_level ? $level : 2,
				);
			case 'text':
				return array( 'html' => (string) ( $settings['editor'] ?? '' ) );
			case 'image':
				$image = (array) ( $settings['image'] ?? array() );
				return array(
					'id'   => (int) ( $image['id'] ?? 0 ),
					'url'  => (string) ( $image['url'] ?? '' ),
					'size' => (string) ( $settings['image_size'] ?? '' ),
					'link' => (string) ( $settings['link']['url'] ?? '' ),
				);
			case 'button':
				return array(
					'text' => (string) ( $settings['text'] ?? '' ),
					'url'  => (string) ( $settings['link']['url'] ?? '' ),
				);
			case 'icon':
				return array( 'icon' => (string) ( $settings['selected_icon']['value'] ?? $settings['icon'] ?? '' ) );
			case 'list':
				return array( 'items' => array_map( static fn( $item ): string => (string) ( $item['text'] ?? '' ), (array) ( $settings['icon_list'] ?? array() ) ) );
			case 'video':
				return $this->video_props( $settings );
			case 'gallery':
				return array( 'count' => count( (array) ( $settings['wp_gallery'] ?? $settings['gallery'] ?? array() ) ) );
			case 'tabs':
			case 'accordion':
				return array( 'items' => array_map( static fn( $tab ): array => array( 'title' => (string) ( $tab['tab_title'] ?? $tab['item_title'] ?? '' ) ), (array) ( $settings['tabs'] ?? $settings['items'] ?? array() ) ) );
			case 'quote':
				return array( 'text' => (string) ( $settings['testimonial_content'] ?? $settings['blockquote_content'] ?? '' ) );
			case 'alert':
				return array( 'text' => (string) ( $settings['alert_title'] ?? '' ) );
			case 'feature_box':
				return array( 'title' => (string) ( $settings['title_text'] ?? '' ) );
			case 'social_links':
				return $this->social_props( $settings );
			case 'post_grid':
				return array( 'query' => array_filter( array_intersect_key( $settings, array_flip( array( 'posts_post_type', 'posts_posts_per_page', 'posts_include', 'posts_exclude', 'posts_orderby', 'posts_order', 'posts_offset' ) ) ) ) );
			case 'raw_html':
				return array( 'html' => (string) ( $settings['html'] ?? '' ) );
			case 'shortcode':
				$text = trim( (string) ( $settings['shortcode'] ?? '' ) );
				return array(
					'text' => $text,
					'tag'  => preg_match( '/^\[([a-zA-Z0-9_\-]+)/', $text, $m ) ? $m[1] : '',
				);
			case 'global':
				return array( 'ref' => (int) ( $settings['template_id'] ?? 0 ) );
			case 'form':
				return array(
					'label'  => (string) ( $settings['form_name'] ?? '' ),
					'fields' => count( (array) ( $settings['form_fields'] ?? array() ) ),
				);
			default:
				return array( 'widget' => $widget );
		}
	}

	/**
	 * Video host and source.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private function video_props( array $settings ): array {
		$host = (string) ( $settings['video_type'] ?? 'youtube' );
		$url  = match ( $host ) {
			'youtube'     => (string) ( $settings['youtube_url'] ?? '' ),
			'vimeo'       => (string) ( $settings['vimeo_url'] ?? '' ),
			'dailymotion' => (string) ( $settings['dailymotion_url'] ?? '' ),
			'hosted'      => (string) ( $settings['hosted_url']['url'] ?? $settings['external_url']['url'] ?? '' ),
			default       => '',
		};
		return array(
			'host' => 'hosted' === $host ? 'self' : $host,
			'src'  => $url,
		);
	}

	/**
	 * Social networks of the social-icons widget.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private function social_props( array $settings ): array {
		$known   = array();
		$unknown = array();
		foreach ( (array) ( $settings['social_icon_list'] ?? array() ) as $item ) {
			$icon    = (string) ( $item['social_icon']['value'] ?? $item['social'] ?? '' );
			$network = (string) preg_replace( '/^(fab|fas|far|fa) fa-/', '', $icon );
			$network = (string) preg_replace( '/-(square|f|alt|circle)$/', '', $network );
			if ( in_array( $network, self::SOCIAL_SERVICES, true ) ) {
				$known[] = $network;
			} else {
				$unknown[] = $network;
			}
		}
		return array(
			'networks' => $known,
			'unknown'  => $unknown,
		);
	}

	/**
	 * Replaces __globals__ references with kit color values.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private function resolve_globals( array $settings ): array {
		$globals = (array) ( $settings['__globals__'] ?? array() );
		foreach ( $globals as $key => $reference ) {
			$is_color = is_string( $reference ) && str_starts_with( $reference, 'globals/colors?id=' );
			if ( ! $is_color ) {
				continue;
			}
			$id    = substr( $reference, strlen( 'globals/colors?id=' ) );
			$color = $this->kit_colors()[ $id ] ?? '';
			if ( '' !== $color ) {
				$settings[ $key ] = $color;
			}
		}
		return $settings;
	}

	/**
	 * Colors of the active kit (system + custom).
	 *
	 * @return array<string, string>
	 */
	private function kit_colors(): array {
		if ( null !== $this->kit_colors ) {
			return $this->kit_colors;
		}
		$this->kit_colors = array();
		$kit_id           = (int) get_option( 'elementor_active_kit', 0 );
		$kit              = $kit_id > 0 ? (array) get_post_meta( $kit_id, '_elementor_page_settings', true ) : array();
		foreach ( array( 'system_colors', 'custom_colors' ) as $group ) {
			foreach ( (array) ( $kit[ $group ] ?? array() ) as $entry ) {
				$id = (string) ( $entry['_id'] ?? '' );
				if ( '' !== $id ) {
					$this->kit_colors[ $id ] = (string) ( $entry['color'] ?? '' );
				}
			}
		}
		return $this->kit_colors;
	}

	/**
	 * Page-level settings (D24).
	 *
	 * @param \WP_Post $post Post.
	 * @return array<string, mixed>
	 */
	private function page_settings( \WP_Post $post ): array {
		$settings = (array) get_post_meta( $post->ID, '_elementor_page_settings', true );
		$page     = array(
			'template'   => (string) get_post_meta( $post->ID, '_wp_page_template', true ),
			'custom_css' => trim( (string) ( $settings['custom_css'] ?? '' ) ),
		);
		if ( 'yes' === ( $settings['hide_title'] ?? '' ) ) {
			$page['hide_title'] = true;
		}
		$has_background = ! empty( $settings['background_background'] );
		if ( $has_background ) {
			$page['other']['page_background'] = (string) $settings['background_background'];
		}
		return $page;
	}

	/**
	 * Plugin that registers an add-on widget (best effort, by widget prefix).
	 *
	 * @param string $widget Widget type.
	 */
	private function widget_plugin( string $widget ): string {
		$prefixes = array(
			'wpr-'     => 'Royal Elementor Addons',
			'eael-'    => 'Essential Addons',
			'ha-'      => 'Happy Addons',
			'uael-'    => 'Ultimate Addons',
			'premium-' => 'Premium Addons',
			'jet-'     => 'JetElements',
			'ekit'     => 'ElementsKit',
		);
		foreach ( $prefixes as $prefix => $plugin ) {
			if ( str_starts_with( $widget, $prefix ) ) {
				return $plugin;
			}
		}
		return '';
	}

	/**
	 * Version from a plugin header (plugin installed but inactive).
	 *
	 * @param string $file Plugin file relative to the plugins dir.
	 */
	private static function plugin_version( string $file ): ?string {
		$path = WP_PLUGIN_DIR . '/' . $file;
		if ( ! is_readable( $path ) ) {
			return null;
		}
		$data = get_file_data( $path, array( 'Version' => 'Version' ) );
		return '' !== $data['Version'] ? $data['Version'] : null;
	}
}
