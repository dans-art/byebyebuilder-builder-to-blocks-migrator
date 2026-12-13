<?php
/**
 * Elementor source adapter (§5). Reads classic (V3) elements; atomic (V4)
 * elements go to ElementorAtomic.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Elementor;

use ByeByeBuilder\Cleanup\Inventory;
use ByeByeBuilder\Convert\HtmlTree;
use ByeByeBuilder\Detect\DetectResult;
use ByeByeBuilder\IR\Document;
use ByeByeBuilder\IR\Node;
use ByeByeBuilder\IR\SourceInfo;
use ByeByeBuilder\Pro;
use ByeByeBuilder\Source\ParseException;
use ByeByeBuilder\Source\SliderPlugins;
use ByeByeBuilder\Source\Avada\AvadaAdapter;
use ByeByeBuilder\Source\SourceAdapter;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the _elementor_data JSON tree into IR.
 */
final class ElementorAdapter implements SourceAdapter {

	/**
	 * Rendered builder HTML per post ID (rendered once per post, D9).
	 *
	 * @var array<int, string>
	 */
	private array $rendered = array();

	/**
	 * Font Awesome brand → core/social-link service.
	 */
	private const SOCIAL_SERVICES = array(
		'facebook',
		'twitter',
		'x',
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
	 * Kit typography presets by global ID.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private ?array $kit_typography = null;

	/**
	 * Atomic (V4) element reader.
	 *
	 * @var ElementorAtomic|null
	 */
	private ?ElementorAtomic $atomic = null;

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
	 * {@inheritDoc}
	 *
	 * Renders the whole document once, then cuts out the element by its data-id.
	 *
	 * @param Node     $node    Node.
	 * @param \WP_Post $subject Post.
	 */
	public function render_fallback( Node $node, \WP_Post $subject ): string {
		$id = $node->source->id;
		if ( '' === $id || ! class_exists( '\Elementor\Plugin' ) ) {
			return '';
		}
		if ( ! isset( $this->rendered[ $subject->ID ] ) ) {
			$this->rendered[ $subject->ID ] = AvadaAdapter::with_global_post(
				$subject,
				static fn(): string => (string) \Elementor\Plugin::$instance->frontend->get_builder_content( $subject->ID, false )
			);
		}
		return self::element_html( $this->rendered[ $subject->ID ], $id );
	}

	/**
	 * {@inheritDoc}
	 *
	 * Elementor's builder content for the post, without its CSS (§10).
	 *
	 * @param \WP_Post $post Post.
	 */
	public function freeze( \WP_Post $post ): string {
		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			return '';
		}
		$post_id = $post->ID;
		return AvadaAdapter::with_global_post(
			$post,
			static fn(): string => (string) \Elementor\Plugin::$instance->frontend->get_builder_content( $post_id, false )
		);
	}

	/**
	 * Outer HTML of the element with data-id="$id" (atomic widgets:
	 * data-interaction-id), '' if missing.
	 *
	 * @param string $html Rendered document.
	 * @param string $id   Element ID.
	 */
	public static function element_html( string $html, string $id ): string {
		$stack = HtmlTree::parse( $html );
		while ( array() !== $stack ) {
			$node       = array_shift( $stack );
			$is_element = 'element' === $node['type'];
			$element_id = (string) ( $node['attrs']['data-id'] ?? $node['attrs']['data-interaction-id'] ?? '' );
			$matches    = $is_element && $element_id === $id;
			if ( $matches ) {
				return substr( $html, (int) $node['start'], (int) $node['end'] - (int) $node['start'] );
			}
			$stack = array_merge( (array) ( $node['children'] ?? array() ), $stack );
		}
		return '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function edit_mode_meta(): array {
		return array( '_elementor_edit_mode' => null );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $key Meta key.
	 */
	public function owns_meta( string $key ): bool {
		return str_starts_with( $key, '_elementor_' ) || str_starts_with( $key, '__elementor_' );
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
		$el_type   = (string) ( $element['elType'] ?? '' );
		$widget    = (string) ( $element['widgetType'] ?? '' );
		$name      = 'widget' === $el_type ? $widget : $el_type;
		$is_atomic = str_starts_with( $name, 'e-' );
		if ( $is_atomic ) {
			return $this->atomic()->node( $element, $path, $this->version );
		}
		$settings = $this->resolve_globals( (array) ( $element['settings'] ?? array() ) );
		$source   = new SourceInfo( 'elementor', $name, (string) ( $element['id'] ?? '' ), $this->version );
		$styles   = ElementorStyles::styles( $settings );
		$vis      = ElementorStyles::visibility( $settings );
		$children = (array) ( $element['elements'] ?? array() );

		$type  = $this->type( $el_type, $widget );
		$props = $this->props( $type, $widget, $settings );
		// Containers are boxed unless set to full width; inside a narrower parent the box has no effect.
		$is_boxed = 'container' === $el_type && 'full' !== ( $settings['content_width'] ?? '' );
		if ( $is_boxed ) {
			$props['content_size'] = $this->boxed_width( $settings );
		}
		// A slider plugin's widget keeps using that plugin (D75).
		$slider          = 'unknown' === $type ? SliderPlugins::elementor_shortcode( $widget, $settings ) : '';
		$is_plugin_slide = '' !== $slider;
		if ( $is_plugin_slide ) {
			$type  = 'shortcode';
			$props = array(
				'text' => $slider,
				'tag'  => SliderPlugins::tag( $slider ),
			);
		}
		/**
		 * Filters the normalized props of a classic Elementor element.
		 * ByeByeBuilder Pro fills in the props of the Elementor Pro widgets (D64).
		 *
		 * @param array<string, mixed> $props    Props.
		 * @param string               $type     IR type.
		 * @param string               $widget   Widget type ('' for layout elements).
		 * @param array<string, mixed> $settings Settings with globals resolved.
		 * @param array<string, mixed> $element  Raw element.
		 */
		$props = (array) apply_filters( 'byebyebuilder_elementor_props', $props, $type, $widget, $settings, $element );
		$this->user_attributes( $settings, $props );

		if ( in_array( $widget, ElementorElements::NEEDS_JS, true ) ) {
			$props['needs_js'] = true;
		}
		if ( in_array( $widget, ElementorElements::PRO_WIDGETS, true ) ) {
			$props['requires_pro'] = true;
		}
		$is_unmapped   = 'unknown' === $type;
		$needs_bbb_pro = $is_unmapped && ElementorElements::is_pro_converted( $widget );
		if ( $needs_bbb_pro ) {
			$props['needs_bbb_pro'] = true;
		}
		$has_dynamic = ! empty( $settings['__dynamic__'] );
		$is_layout   = in_array( $type, array( 'container', 'columns', 'column' ), true );
		// Theme widgets read the current post by design; their dynamic tags are not frozen (D50).
		$is_theme = 'theme_element' === $type;
		if ( $is_theme ) {
			$has_dynamic = false;
		}
		if ( $has_dynamic && ! $is_layout ) {
			$props['element_type'] = $type;
			$type                  = 'dynamic';
		}

		$child_nodes  = $this->child_nodes( $type, $el_type, $children, $path, $source );
		$is_container = 'container' === $el_type;
		if ( $is_container ) {
			$child_nodes = self::child_widths( $settings, $child_nodes );
		}
		$node = new Node( $type, $source, $props, $styles, $vis, $child_nodes, $element, $path );
		if ( $has_dynamic ) {
			$node->add_note( $is_layout ? 'dynamic setting dropped' : 'dynamic content frozen' );
		}
		if ( $needs_bbb_pro ) {
			$node->add_note( Pro::NOTE );
		}
		$has_custom_css = '' !== trim( (string) ( $settings['custom_css'] ?? '' ) );
		$pro_is_active  = Pro::is_active();
		if ( $has_custom_css && ! $pro_is_active ) {
			$node->add_note( 'Elementor Pro custom CSS: ' . Pro::NOTE );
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
	 * Element widths (Advanced → Width: full, inline, custom) of a container's
	 * children. In a row they become the child's flex width (core child layout,
	 * per viewport); in a column a custom width becomes a box of that content
	 * width around the child, aligned like the child (D84).
	 *
	 * @param array<string, mixed> $settings    Container settings.
	 * @param array<int, Node>     $child_nodes Child nodes.
	 * @return array<int, Node>
	 */
	private static function child_widths( array $settings, array $child_nodes ): array {
		$is_row = in_array( (string) ( $settings['flex_direction'] ?? '' ), array( 'row', 'row-reverse' ), true );
		if ( ! $is_row ) {
			return array_map( static fn( Node $child ): Node => self::column_child_width( $settings, $child ), $child_nodes );
		}
		foreach ( $child_nodes as $child ) {
			$child_settings = (array) ( $child->raw['settings'] ?? array() );
			$mode           = '';
			foreach ( array(
				'base'   => '',
				'tablet' => '_tablet',
				'mobile' => '_mobile',
			) as $state => $suffix ) {
				$own_mode = (string) ( $child_settings[ '_element_width' . $suffix ] ?? '' );
				$mode     = '' !== $own_mode || 'base' === $state ? $own_mode : $mode;
				$size     = ElementorStyles::scalar( $child_settings[ '_element_custom_width' . $suffix ] ?? null );
				$width    = match ( $mode ) {
					'inherit' => '100%',
					'initial' => $size,
					default   => '',
				};
				$is_fit   = 'auto' === $mode;
				$has_size = '' !== $width && ( 'base' === $state || '' !== $own_mode || '' !== $size );
				if ( $has_size ) {
					$child->styles->set( $state, 'layout.selfStretch', 'fixed' );
					$child->styles->set( $state, 'layout.flexSize', $width );
				} elseif ( $is_fit && ( 'base' === $state || '' !== $own_mode ) ) {
					$child->styles->set( $state, 'layout.selfStretch', 'fit' );
				}
			}
		}
		return $child_nodes;
	}

	/**
	 * A custom-width child of a column container: wrapped in a box whose content
	 * width is the child's width, aligned by the child's (or the container's)
	 * cross-axis alignment. Core has no per-viewport content width, so tablet
	 * and mobile widths are reported; inline (auto) widths are reported too.
	 *
	 * @param array<string, mixed> $settings Container settings.
	 * @param Node                 $child    Child node.
	 */
	private static function column_child_width( array $settings, Node $child ): Node {
		$child_settings = (array) ( $child->raw['settings'] ?? array() );
		$mode           = (string) ( $child_settings['_element_width'] ?? '' );
		$width          = ElementorStyles::scalar( $child_settings['_element_custom_width'] ?? null );
		$is_custom      = 'initial' === $mode && '' !== $width;
		$is_fit         = 'auto' === $mode;
		$viewport_modes = array_filter( array( $child_settings['_element_width_tablet'] ?? '', $child_settings['_element_width_mobile'] ?? '' ) );
		$viewport_sizes = array_filter(
			array(
				ElementorStyles::scalar( $child_settings['_element_custom_width_tablet'] ?? null ),
				ElementorStyles::scalar( $child_settings['_element_custom_width_mobile'] ?? null ),
			)
		);
		$has_viewport   = array() !== $viewport_modes || array() !== $viewport_sizes;
		if ( $is_fit || $has_viewport ) {
			$child->styles->add_effect( 'element_width', $is_fit ? 'element width' : 'element width per viewport' );
		}
		if ( ! $is_custom ) {
			return $child;
		}
		$own_align = (string) ( $child_settings['_flex_align_self'] ?? '' );
		$align     = '' !== $own_align ? $own_align : (string) ( $settings['flex_align_items'] ?? '' );
		$justify   = match ( $align ) {
			'center'           => 'center',
			'flex-end', 'end'  => 'right',
			default            => 'left',
		};
		$source = new SourceInfo( $child->source->builder, $child->source->element, $child->source->id . '-box', $child->source->version );
		return new Node(
			'container',
			$source,
			array(
				'layout'          => 'flex',
				'direction'       => 'column',
				'content_size'    => $width,
				'content_justify' => $justify,
			),
			children: array( $child ),
			path: $child->path
		);
	}

	/**
	 * Displayed width of the site logo in px: its width setting, else the
	 * width of the chosen image size, limited by its max width (0 = natural
	 * size / not in px).
	 *
	 * @param array<string, mixed> $settings Widget settings.
	 */
	private static function logo_width( array $settings ): int {
		$width = self::px_setting( $settings['width'] ?? null );
		if ( $width > 0 ) {
			return $width;
		}
		$image_size = (string) ( $settings['image_size'] ?? 'full' );
		$subsizes   = wp_get_registered_image_subsizes();
		$size_width = (int) ( $subsizes[ $image_size ]['width'] ?? 0 );
		$max_width  = self::px_setting( $settings['space'] ?? null );
		$is_limited = $max_width > 0 && ( 0 === $size_width || $max_width < $size_width );
		return $is_limited ? $max_width : $size_width;
	}

	/**
	 * A slider setting in px, 0 when unset or in another unit.
	 *
	 * @param mixed $value Setting value.
	 */
	private static function px_setting( mixed $value ): int {
		$value = is_array( $value ) ? $value : array();
		$size  = (float) ( $value['size'] ?? 0 );
		$is_px = 'px' === ( $value['unit'] ?? 'px' );
		return $size > 0 && $is_px ? (int) round( $size ) : 0;
	}

	/**
	 * Atomic (V4) element reader, sharing this adapter's child walk.
	 */
	private function atomic(): ElementorAtomic {
		$this->atomic ??= new ElementorAtomic( \Closure::fromCallable( array( $this, 'nodes' ) ) );
		return $this->atomic;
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
	 * Normalized content values per IR type (the contract mappers read).
	 *
	 * @param string               $type     IR type.
	 * @param string               $widget   Widget type.
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private function props( string $type, string $widget, array $settings ): array {
		switch ( $type ) {
			case 'container':
				return $this->container_props( $settings );
			case 'column':
				$size = $settings['_inline_size'] ?? $settings['_column_size'] ?? '';
				return array(
					'width'  => is_numeric( $size ) ? round( (float) $size, 2 ) . '%' : '',
					'valign' => (string) ( $settings['content_position'] ?? '' ),
				);
			case 'heading':
				$level          = (int) ltrim( (string) ( $settings['header_size'] ?? 'h2' ), 'h' );
				$is_valid_level = $level >= 1 && $level <= 6;
				return array(
					'text'   => (string) ( $settings['title'] ?? '' ),
					'level'  => $is_valid_level ? $level : 2,
					'link'   => (string) ( $settings['link']['url'] ?? '' ),
					'target' => self::target( (array) ( $settings['link'] ?? array() ) ),
				);
			case 'text':
				return array( 'html' => (string) ( $settings['editor'] ?? '' ) );
			case 'image':
				return $this->image_props( $settings );
			case 'button':
				return array(
					'text'   => (string) ( $settings['text'] ?? '' ),
					'url'    => (string) ( $settings['link']['url'] ?? '' ),
					'target' => self::target( (array) ( $settings['link'] ?? array() ) ),
					'align'  => (string) ( $settings['align'] ?? '' ),
				);
			case 'icon':
				return array( 'icon' => (string) ( $settings['selected_icon']['value'] ?? $settings['icon'] ?? '' ) );
			case 'list':
				return array( 'items' => array_map( static fn( $item ): string => (string) ( $item['text'] ?? '' ), (array) ( $settings['icon_list'] ?? array() ) ) );
			case 'spacer':
				return array( 'height' => ElementorStyles::scalar( $settings['space'] ?? '' ) );
			case 'divider':
				return array(
					'color' => (string) ( $settings['color'] ?? '' ),
					'style' => (string) ( $settings['style'] ?? '' ),
				);
			case 'video':
				return $this->video_props( $settings );
			case 'gallery':
				return $this->gallery_props( $settings );
			case 'tabs':
			case 'accordion':
				return $this->item_props( $widget, $settings );
			case 'quote':
				return $this->quote_props( $widget, $settings );
			case 'alert':
				$title       = (string) ( $settings['alert_title'] ?? '' );
				$description = (string) ( $settings['alert_description'] ?? '' );
				return array(
					'html' => trim( ( '' !== $title ? '<strong>' . $title . '</strong> ' : '' ) . $description ),
					'kind' => (string) ( $settings['alert_type'] ?? 'info' ),
				);
			case 'feature_box':
				return $this->feature_props( $settings );
			case 'social_links':
				return $this->social_props( $settings );
			case 'raw_html':
				return array( 'html' => (string) ( $settings['html'] ?? '' ) );
			case 'shortcode':
				$text = trim( (string) ( $settings['shortcode'] ?? '' ) );
				return array(
					'text' => $text,
					'tag'  => preg_match( '/^\[([a-zA-Z0-9_\-]+)/', $text, $m ) ? $m[1] : '',
				);
			case 'form':
				return array(
					'label'      => (string) ( $settings['form_name'] ?? '' ),
					'fields'     => count( (array) ( $settings['form_fields'] ?? array() ) ),
					'definition' => self::form_definition( $settings ),
				);
			default:
				$props   = array( 'widget' => $widget );
				$is_logo = 'theme-site-logo' === $widget;
				if ( $is_logo ) {
					$props['logo_width'] = self::logo_width( $settings );
				}
				return $props;
		}
	}

	/**
	 * A slider value in percent ("50%"), or '' for other units.
	 *
	 * @param mixed $value Slider setting.
	 */
	private static function percent( mixed $value ): string {
		$scalar     = ElementorStyles::scalar( $value );
		$is_percent = str_ends_with( $scalar, '%' );
		return $is_percent ? $scalar : '';
	}

	/**
	 * Width of a boxed container's content: its own boxed width, else the kit's
	 * container width, else Elementor's default of 1140px.
	 *
	 * @param array<string, mixed> $settings Container settings.
	 */
	private function boxed_width( array $settings ): string {
		foreach ( array( $settings['boxed_width'] ?? null, $this->kit_settings()['container_width'] ?? null ) as $value ) {
			$width     = ElementorStyles::scalar( $value );
			$has_value = (bool) preg_match( '/^\d+(\.\d+)?(px|%|em|rem|vw)$/', $width );
			if ( $has_value ) {
				return $width;
			}
		}
		return '1140px';
	}

	/**
	 * Container layout (flexbox or grid; classic sections are plain containers).
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private function container_props( array $settings ): array {
		$is_full_content = 'full' === ( $settings['content_width'] ?? '' );
		$is_full_layout  = 'full_width' === ( $settings['layout'] ?? '' );
		$is_grid         = 'grid' === ( $settings['container_type'] ?? '' );
		$has_flex        = isset( $settings['flex_direction'] ) || isset( $settings['flex_justify_content'] ) || isset( $settings['flex_align_items'] );
		$layout          = $has_flex ? 'flex' : 'legacy';
		if ( $is_grid ) {
			$layout = 'grid';
		}
		return array(
			'full_width' => $is_full_content || $is_full_layout,
			'layout'     => $layout,
			'direction'  => (string) ( $settings['flex_direction'] ?? '' ),
			'justify'    => (string) ( $settings['flex_justify_content'] ?? '' ),
			'align'      => (string) ( $settings['flex_align_items'] ?? '' ),
			'wrap'       => (string) ( $settings['flex_wrap'] ?? '' ),
			'columns'    => (int) ( $settings['grid_columns_grid']['size'] ?? 0 ),
			'gap'        => ElementorStyles::scalar( $settings['flex_gap'] ?? $settings['grid_gaps'] ?? '' ),
			'tag'        => (string) ( $settings['html_tag'] ?? 'div' ),
			'width'      => self::percent( $settings['width'] ?? null ),
		);
	}

	/**
	 * Image source, size, caption and link.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private function image_props( array $settings ): array {
		$image   = (array) ( $settings['image'] ?? array() );
		$id      = (int) ( $image['id'] ?? 0 );
		$link_to = (string) ( $settings['link_to'] ?? 'none' );
		$caption = (string) ( $settings['caption_source'] ?? 'none' );
		$link    = match ( $link_to ) {
			'file'   => 'media',
			'custom' => (string) ( $settings['link']['url'] ?? '' ),
			default  => '',
		};
		$caption_text = match ( $caption ) {
			'attachment' => $id > 0 ? (string) wp_get_attachment_caption( $id ) : '',
			'custom'     => (string) ( $settings['caption'] ?? '' ),
			default      => '',
		};
		return array(
			'id'      => $id,
			'url'     => (string) ( $image['url'] ?? '' ),
			'size'    => (string) ( $settings['image_size'] ?? '' ),
			'alt'     => (string) ( $image['alt'] ?? '' ),
			'caption' => $caption_text,
			'link'    => $link,
			'target'  => self::target( (array) ( $settings['link'] ?? array() ) ),
			'align'   => (string) ( $settings['align'] ?? '' ),
		);
	}

	/**
	 * Gallery images (basic gallery and Pro gallery).
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private function gallery_props( array $settings ): array {
		$images = array();
		foreach ( (array) ( $settings['wp_gallery'] ?? $settings['gallery'] ?? array() ) as $image ) {
			$images[] = array(
				'id'  => (int) ( $image['id'] ?? 0 ),
				'url' => (string) ( $image['url'] ?? '' ),
			);
		}
		$link_to = (string) ( $settings['gallery_link'] ?? 'file' );
		return array(
			'columns' => (int) ( $settings['gallery_columns'] ?? $settings['columns'] ?? 0 ),
			'images'  => $images,
			'link'    => 'file' === $link_to ? 'media' : 'none',
		);
	}

	/**
	 * Tab/accordion items. Nested widgets keep their content in child containers.
	 *
	 * @param string               $widget   Widget type.
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private function item_props( string $widget, array $settings ): array {
		$is_nested = str_starts_with( $widget, 'nested-' );
		$items     = array();
		foreach ( (array) ( $settings['tabs'] ?? $settings['items'] ?? array() ) as $item ) {
			$items[] = array(
				'title' => (string) ( $item['tab_title'] ?? $item['item_title'] ?? '' ),
				'html'  => (string) ( $item['tab_content'] ?? '' ),
				'open'  => false,
			);
		}
		return array(
			'items'  => $items,
			'nested' => $is_nested,
		);
	}

	/**
	 * Blockquote and testimonial.
	 *
	 * @param string               $widget   Widget type.
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private function quote_props( string $widget, array $settings ): array {
		if ( 'testimonial' === $widget ) {
			$parts = array_filter( array( (string) ( $settings['testimonial_name'] ?? '' ), (string) ( $settings['testimonial_job'] ?? '' ) ) );
			$item  = array(
				'html' => (string) ( $settings['testimonial_content'] ?? '' ),
				'cite' => implode( ', ', $parts ),
			);
			return array( 'items' => array( $item ) );
		}
		$item = array(
			'html' => (string) ( $settings['blockquote_content'] ?? '' ),
			'cite' => (string) ( $settings['author_name'] ?? '' ),
		);
		return array( 'items' => array( $item ) );
	}

	/**
	 * Image box / icon box.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private function feature_props( array $settings ): array {
		$image = (array) ( $settings['image'] ?? array() );
		$level = (int) ltrim( (string) ( $settings['title_size'] ?? 'h3' ), 'h' );
		$item  = array(
			'title'     => (string) ( $settings['title_text'] ?? '' ),
			'html'      => (string) ( $settings['description_text'] ?? '' ),
			'image_id'  => (int) ( $image['id'] ?? 0 ),
			'image_url' => (string) ( $image['url'] ?? '' ),
			'icon'      => (string) ( $settings['selected_icon']['value'] ?? '' ),
			'link'      => (string) ( $settings['link']['url'] ?? '' ),
			'link_text' => '',
			'target'    => self::target( (array) ( $settings['link'] ?? array() ) ),
		);
		return array(
			'columns' => 1,
			'level'   => $level >= 1 && $level <= 6 ? $level : 3,
			'items'   => array( $item ),
		);
	}

	/**
	 * Form definition for the JSON export (D23): fields, labels, required flags, recipients.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private static function form_definition( array $settings ): array {
		$fields = array();
		foreach ( (array) ( $settings['form_fields'] ?? array() ) as $field ) {
			$fields[] = array(
				'id'       => (string) ( $field['custom_id'] ?? '' ),
				'type'     => (string) ( $field['field_type'] ?? 'text' ),
				'label'    => (string) ( $field['field_label'] ?? '' ),
				'required' => 'true' === ( $field['required'] ?? '' ) || 'yes' === ( $field['required'] ?? '' ),
				'options'  => (string) ( $field['field_options'] ?? '' ),
			);
		}
		return array(
			'name'            => (string) ( $settings['form_name'] ?? '' ),
			'fields'          => $fields,
			'email_to'        => (string) ( $settings['email_to'] ?? '' ),
			'email_subject'   => (string) ( $settings['email_subject'] ?? '' ),
			'success_message' => (string) ( $settings['success_message'] ?? '' ),
			'button_text'     => (string) ( $settings['button_text'] ?? '' ),
		);
	}

	/**
	 * '_blank' when a link setting opens in a new tab.
	 *
	 * @param array<string, mixed> $link Link setting.
	 */
	private static function target( array $link ): string {
		$is_external = in_array( $link['is_external'] ?? '', array( 'on', 'true', true, 'yes' ), true );
		return $is_external ? '_blank' : '';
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
			'url'  => $url,
		);
	}

	/**
	 * Social networks of the social-icons widget.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private function social_props( array $settings ): array {
		$links   = array();
		$unknown = array();
		foreach ( (array) ( $settings['social_icon_list'] ?? array() ) as $item ) {
			$icon    = (string) ( $item['social_icon']['value'] ?? $item['social'] ?? '' );
			$network = (string) preg_replace( '/^(fab|fas|far|fa) fa-/', '', $icon );
			$network = (string) preg_replace( '/-(square|f|alt|circle)$/', '', $network );
			$network = match ( $network ) {
				'envelope'  => 'mail',
				'x-twitter' => 'x',
				default     => $network,
			};
			$url = (string) ( $item['link']['url'] ?? '' );
			if ( in_array( $network, self::SOCIAL_SERVICES, true ) ) {
				$links[] = array(
					'service' => $network,
					'url'     => $url,
				);
			} else {
				$unknown[] = $network;
			}
		}
		return array(
			'links'   => $links,
			'unknown' => $unknown,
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
			$is_typography = is_string( $reference ) && str_starts_with( $reference, 'globals/typography?id=' );
			if ( $is_typography ) {
				$settings = $this->apply_kit_typography( $settings, (string) $key, substr( $reference, strlen( 'globals/typography?id=' ) ) );
				continue;
			}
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
	 * Copies a kit typography preset into the element's own typography fields
	 * (only fields the element does not set itself).
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @param string               $key      Global key, e.g. typography_typography or title_typography_typography.
	 * @param string               $id       Kit typography ID.
	 * @return array<string, mixed>
	 */
	private function apply_kit_typography( array $settings, string $key, string $id ): array {
		$preset    = $this->kit_typography()[ $id ] ?? array();
		$ends_well = str_ends_with( $key, '_typography' );
		if ( array() === $preset || ! $ends_well ) {
			return $settings;
		}
		$prefix = substr( $key, 0, -strlen( '_typography' ) );
		foreach ( $preset as $field => $value ) {
			$is_field = str_starts_with( (string) $field, 'typography_' ) && 'typography_typography' !== $field;
			if ( ! $is_field ) {
				continue;
			}
			$target = $prefix . substr( (string) $field, strlen( 'typography' ) );
			if ( ! isset( $settings[ $target ] ) ) {
				$settings[ $target ] = $value;
			}
		}
		return $settings;
	}

	/**
	 * Typography presets of the active kit (system + custom) by global ID.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function kit_typography(): array {
		if ( null !== $this->kit_typography ) {
			return $this->kit_typography;
		}
		$this->kit_typography = array();
		foreach ( array( 'system_typography', 'custom_typography' ) as $group ) {
			foreach ( (array) ( $this->kit_settings()[ $group ] ?? array() ) as $entry ) {
				$id = (string) ( $entry['_id'] ?? '' );
				if ( '' !== $id ) {
					$this->kit_typography[ $id ] = (array) $entry;
				}
			}
		}
		return $this->kit_typography;
	}

	/**
	 * {@inheritDoc}
	 *
	 * Elementor's defaults are 767px (mobile) and 1024px (tablet); the kit can change them.
	 */
	public function breakpoints(): array {
		$kit    = $this->kit_settings();
		$mobile = (int) ( $kit['viewport_mobile'] ?? 0 );
		$tablet = (int) ( $kit['viewport_tablet'] ?? 0 );
		return array(
			'mobile' => $mobile > 0 ? $mobile : 767,
			'tablet' => $tablet > 0 ? $tablet : 1024,
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * From the kit's Site Settings (global colors and fonts resolved).
	 */
	public function site_styles(): array {
		return ElementorSiteStyles::from_kit( $this->resolve_globals( $this->kit_settings() ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * Global colors (--e-global-color-{id}) and fonts (--e-global-typography-{id}-{field}) of the kit.
	 */
	public function css_variables(): array {
		$variables = array();
		foreach ( $this->kit_colors() as $id => $color ) {
			$variables[ '--e-global-color-' . $id ] = $color;
		}
		foreach ( $this->kit_typography() as $id => $preset ) {
			foreach ( $preset as $field => $value ) {
				$is_field = str_starts_with( (string) $field, 'typography_' ) && 'typography_typography' !== $field;
				$scalar   = $is_field ? ElementorStyles::scalar( $value ) : '';
				if ( '' === $scalar ) {
					continue;
				}
				$name   = str_replace( '_', '-', substr( (string) $field, strlen( 'typography_' ) ) );
				$scalar = 'font-family' === $name ? '"' . $scalar . '"' : $scalar;

				$variables[ '--e-global-typography-' . $id . '-' . $name ] = $scalar;
			}
		}
		return $variables;
	}

	/**
	 * Page settings of the active kit.
	 *
	 * @return array<string, mixed>
	 */
	private function kit_settings(): array {
		$kit_id = (int) get_option( 'elementor_active_kit', 0 );
		return $kit_id > 0 ? (array) get_post_meta( $kit_id, '_elementor_page_settings', true ) : array();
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
		$kit              = $this->kit_settings();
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
			'template' => (string) get_post_meta( $post->ID, '_wp_page_template', true ),
		);
		if ( 'yes' === ( $settings['hide_title'] ?? '' ) ) {
			$page['hide_title'] = true;
		}
		$has_background = ! empty( $settings['background_background'] );
		if ( $has_background ) {
			$page['other']['page_background'] = (string) $settings['background_background'];
		}
		$has_page_css = '' !== trim( (string) ( $settings['custom_css'] ?? '' ) );
		if ( $has_page_css && ! Pro::is_active() ) {
			$page['needs_bbb_pro'] = array( 'page custom CSS' );
		}
		/**
		 * Filters the normalized page settings of an Elementor post. ByeByeBuilder
		 * Pro adds the Elementor Pro page custom CSS here (D64).
		 *
		 * @param array<string, mixed> $page     Page settings.
		 * @param array<string, mixed> $settings Raw _elementor_page_settings.
		 * @param \WP_Post             $post     Post.
		 */
		return (array) apply_filters( 'byebyebuilder_elementor_page_settings', $page, $settings, $post );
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

	/**
	 * {@inheritDoc}
	 *
	 * Spec list (§5) checked with `inventory elementor --discover` on Elementor
	 * + Pro 4.4 (adds e_editor_counter and __elementor_* meta).
	 */
	public function inventory(): Inventory {
		return new Inventory(
			'elementor',
			array(
				Inventory::POST_META  => array( 'prefixes' => array( '_elementor_', '__elementor_' ) ),
				Inventory::OPTIONS    => array(
					'exact'    => array( 'e_editor_counter' ),
					'prefixes' => array( 'elementor_', 'elementor-', '_elementor_' ),
				),
				Inventory::USER_META  => array( 'prefixes' => array( 'elementor_', '_elementor_' ) ),
				Inventory::CRON       => array( 'prefixes' => array( 'elementor' ) ),
				Inventory::POST_TYPES => array( 'exact' => array( 'elementor_library', 'elementor_snippet', 'elementor_font', 'elementor_icons', 'e-floating-buttons' ) ),
				Inventory::TAXONOMIES => array( 'exact' => array( 'elementor_library_type', 'elementor_library_category', 'elementor_font_type' ) ),
				Inventory::TABLES     => array( 'exact' => array( 'e_events', 'e_submissions', 'e_submissions_values', 'e_submissions_actions_log', 'e_notes', 'e_notes_users_relations' ) ),
				Inventory::FILES      => array( 'exact' => array( 'elementor' ) ),
			),
			array(
				Inventory::POST_META  => array( 'elementor', '_elementor', '__elementor' ),
				Inventory::OPTIONS    => array( 'elementor', '_elementor', 'e_editor' ),
				Inventory::USER_META  => array( 'elementor', '_elementor' ),
				Inventory::CRON       => array( 'elementor' ),
				Inventory::POST_TYPES => array( 'elementor', 'e-' ),
				Inventory::TAXONOMIES => array( 'elementor' ),
				Inventory::TABLES     => array( 'e_', 'elementor' ),
				Inventory::FILES      => array( 'elementor' ),
			),
			array(),
			array( 'e-landing-page' ),
			array( 'e_submissions', 'e_submissions_values', 'e_submissions_actions_log' )
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function theme_parts(): array {
		/**
		 * Filters the Elementor Theme Builder parts. Theme Builder is an Elementor
		 * Pro feature, so ByeByeBuilder Pro supplies them (D64).
		 *
		 * @param array<int, \ByeByeBuilder\Theme\ThemePart> $parts Parts.
		 */
		return (array) apply_filters( 'byebyebuilder_elementor_theme_parts', array() );
	}
}
