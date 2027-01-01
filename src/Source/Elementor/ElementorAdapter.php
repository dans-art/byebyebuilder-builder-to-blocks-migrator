<?php
/**
 * Elementor source adapter. Reads classic (V3) elements; atomic (V4)
 * elements go to ElementorAtomic.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Elementor;

use ByeByeBuilder\Cleanup\Inventory;
use ByeByeBuilder\Convert\HtmlTree;
use ByeByeBuilder\Detect\DetectResult;
use ByeByeBuilder\Fonts\ElementorFonts;
use ByeByeBuilder\Fonts\FontUsage;
use ByeByeBuilder\Fonts\TemplatePosts;
use ByeByeBuilder\IR\Document;
use ByeByeBuilder\IR\Node;
use ByeByeBuilder\IR\SourceInfo;
use ByeByeBuilder\IR\StyleSet;
use ByeByeBuilder\IR\Visibility;
use ByeByeBuilder\Pro;
use ByeByeBuilder\Source\FontAwesomeFont;
use ByeByeBuilder\Source\ParseException;
use ByeByeBuilder\Source\SliderPlugins;
use ByeByeBuilder\Source\Avada\AvadaAdapter;
use ByeByeBuilder\Source\SourceAdapter;
use ByeByeBuilder\Source\VirtualParts;
use ByeByeBuilder\Theme\Condition;
use ByeByeBuilder\Theme\ConditionMapper;
use ByeByeBuilder\Theme\ThemePart;
use ByeByeBuilder\Theme\ThemeCss;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the _elementor_data JSON tree into IR.
 */
final class ElementorAdapter implements SourceAdapter, VirtualParts {

	/**
	 * Rendered builder HTML per post ID (rendered once per post).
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
	 * Defaults of the widget types.
	 *
	 * @var ElementorDefaults|null
	 */
	private ?ElementorDefaults $defaults = null;

	/**
	 * Atomic (V4) element reader.
	 *
	 * @var ElementorAtomic|null
	 */
	private ?ElementorAtomic $atomic = null;

	/**
	 * Font Awesome glyphs from Elementor's own copy (lazy).
	 *
	 * @var FontAwesomeFont|null
	 */
	private ?FontAwesomeFont $font_awesome = null;

	/**
	 * Class → spacing groups set by site-wide custom CSS (lazy).
	 *
	 * @var array<string, array<int, string>>|null
	 */
	private ?array $class_spacing = null;

	/**
	 * Whether the run carries the old theme's and the kit's class CSS to the
	 * target theme, so containers may leave their spacing to it.
	 *
	 * @var bool
	 */
	private bool $carries_class_css = false;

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
		$html = self::element_html( $this->rendered[ $subject->ID ], $id );
		// Elementor's stylesheet gives its icons their size; without it they would fill the page.
		return (string) preg_replace( '/<svg(?![^>]*\swidth=)(?=[^>]*\be-font-icon-svg\b)/', '<svg width="1em" height="1em"', $html );
	}

	/**
	 * {@inheritDoc}
	 *
	 * Elementor's builder content for the post, without its CSS.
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
			$own          = (array) ( $element['settings'] ?? array() );
			$is_shape     = in_array( $element['widgetType'] ?? '', array( 'spacer', 'icon', 'divider' ), true ) && empty( $own['link']['url'] );
			$is_placed    = in_array( $own['_position'] ?? '', array( 'absolute', 'fixed' ), true );
			$takes_no_row = $is_shape && $is_placed;
			if ( $takes_no_row ) {
				// A decoration behind other elements: it takes no space of its own.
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
		$settings   = self::resolve_site_tags( $this->resolve_globals( (array) ( $element['settings'] ?? array() ) ) );
		$stands_for = $this->stands_for( $widget, $settings );
		if ( '' !== $stands_for ) {
			$widget                  = $stands_for;
			$name                    = $stands_for;
			$settings['__dynamic__'] = array();
		}
		// Elements the plugin writes itself (Hello's header and footer) set their whole look.
		$is_written   = isset( $element['theme_props'] );
		$settings     = $is_written ? $settings : $this->defaults()->apply( $widget, $settings );
		$source       = new SourceInfo( 'elementor', $name, (string) ( $element['id'] ?? '' ), $this->version );
		$is_container = 'container' === $el_type;
		$settings     = $is_container ? $this->defaults()->container( $settings ) : $settings;
		$styles       = ElementorStyles::styles( ElementorLook::own_settings( $widget, $settings ) );
		$vis          = ElementorStyles::visibility( $settings );
		if ( $is_container ) {
			ElementorStyles::drop_zero_padding( $styles );
		}
		$class_spacing = $is_container ? $this->yield_to_class_css( $settings, $styles ) : array();
		$children      = (array) ( $element['elements'] ?? array() );

		if ( 'counter' === $widget ) {
			return $this->counter( $settings, $element, $path, $source, $styles, $vis );
		}
		if ( 'star-rating' === $widget ) {
			$user = array();
			$this->user_attributes( $settings, $user );
			return self::star_rating( $settings, $element, $path, $source, $styles, $vis, $user );
		}
		if ( 'progress' === $widget ) {
			return $this->progress( $settings, $element, $path, $source, $styles, $vis );
		}
		$columns = 'text-editor' === $widget ? (int) ( $settings['text_columns'] ?? 0 ) : 0;
		if ( $columns > 1 ) {
			// Text columns are CSS columns; they travel as the element's CSS (block custom CSS).
			$gap = ElementorStyles::scalar( $settings['column_gap'] ?? null );
			$styles->set_custom_css( 'selector { columns: ' . $columns . ';' . ( '' !== $gap ? ' column-gap: ' . $gap . ';' : '' ) . ' }' );
		}
		$type = $this->type( $el_type, $widget );
		// A title with a text tag (p, div, span) is a paragraph.
		$is_text_tag = 'heading' === $type && in_array( $settings['header_size'] ?? '', array( 'p', 'div', 'span' ), true );
		if ( $is_text_tag ) {
			$type               = 'text';
			$settings['editor'] = self::title_text( $settings );
		}
		$props = $this->props( $type, $widget, $settings );
		// Containers are boxed unless set to full width; inside a narrower parent the box has no effect.
		$is_boxed = $is_container && 'full' !== ( $settings['content_width'] ?? '' );
		if ( $is_boxed ) {
			$props['content_size'] = $this->boxed_width( $settings );
		}
		// A slider plugin's widget keeps using that plugin.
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
		 * ByeByeBuilder Pro fills in the props of the Elementor Pro widgets.
		 *
		 * @param array<string, mixed> $props    Props.
		 * @param string               $type     IR type.
		 * @param string               $widget   Widget type ('' for layout elements).
		 * @param array<string, mixed> $settings Settings with globals resolved.
		 * @param array<string, mixed> $element  Raw element.
		 */
		$props = (array) apply_filters( 'byebyebuilder_elementor_props', $props, $type, $widget, $settings, $element );
		// Elements written by the plugin itself (Hello's header and footer) bring their props along; theme elements name their kind.
		$theme_props = (array) ( $element['theme_props'] ?? array() );
		$props       = array_merge( $props, $theme_props );
		$is_own      = isset( $theme_props['kind'] );
		if ( $is_own ) {
			$type = 'theme_element';
		}
		$this->user_attributes( $settings, $props );
		$is_built_box = 'container' === $type && 'widget' === $el_type;
		if ( $is_built_box ) {
			// A widget made of boxes is as wide as set under Advanced → Width.
			$props['width']        = self::element_width( $settings, '' );
			$props['tablet_width'] = self::element_width( $settings, '_tablet' );
			$props['mobile_width'] = self::element_width( $settings, '_mobile' );
		}
		if ( array() !== $class_spacing ) {
			$props['class_spacing'] = $class_spacing;
		}
		if ( in_array( $widget, ElementorElements::NEEDS_JS, true ) ) {
			$props['needs_js'] = true;
		}
		if ( in_array( $widget, ElementorElements::PRO_WIDGETS, true ) && ! $is_own ) {
			$props['requires_pro'] = true;
		}
		$is_unmapped   = 'unknown' === $type;
		$needs_bbb_pro = $is_unmapped && ElementorElements::is_pro_converted( $widget );
		if ( $needs_bbb_pro ) {
			$props['needs_bbb_pro'] = true;
		}
		$background   = (string) ( $settings['__dynamic__']['background_image'] ?? '' );
		$has_featured = $is_container && str_contains( $background, 'name="post-featured-image"' );
		if ( $has_featured ) {
			$props['featured_background'] = true;
			unset( $settings['__dynamic__']['background_image'] );
		}
		$has_dynamic = ! empty( $settings['__dynamic__'] );
		$is_layout   = in_array( $type, array( 'container', 'columns', 'column' ), true );
		// Theme widgets read the current post by design; their dynamic tags are not frozen.
		$is_theme = 'theme_element' === $type;
		if ( $is_theme ) {
			$has_dynamic = false;
		}
		if ( $has_dynamic && ! $is_layout ) {
			$props['element_type'] = $type;
			$type                  = 'dynamic';
		}

		$child_nodes = $this->child_nodes( $type, $el_type, $children, $path, $source );
		// Core flex layouts have no reverse direction: the children change places instead.
		$direction   = (string) ( $settings['flex_direction'] ?? '' );
		$is_reverse  = str_ends_with( $direction, '-reverse' );
		$is_grid     = 'grid' === ( $settings['container_type'] ?? '' );
		$is_reversed = $is_container && $is_reverse && ! $is_grid;
		if ( $is_container ) {
			$props      += self::viewport_order( $settings, $is_reversed );
			$child_nodes = self::ordered( $child_nodes, $props );
			$child_nodes = self::floating_child( $settings, $child_nodes, $props );
			$child_nodes = self::child_widths( $settings, $child_nodes );
		}
		if ( $is_reversed ) {
			// A reversed column does not wrap into lines: only a row reverses line by line.
			$is_row      = 'row-reverse' === $direction;
			$wraps       = 'wrap' === ( $settings['flex_wrap'] ?? '' );
			$child_nodes = self::reversed( $child_nodes, $is_row && $wraps );
			// The main start is the far end of a reversed axis: justification flips with the order.
			$props['justify'] = self::flipped_justify( (string) ( $props['justify'] ?? '' ) );
		}
		$node = new Node( $type, $source, $props, $styles, $vis, $child_nodes, $element, $path );
		if ( $is_reversed ) {
			$node->add_note( 'reversed direction shown by reversing the order of the elements' );
			$is_row_of_boxes = ! empty( $props['flip_tablet'] ) || ! empty( $props['flip_mobile'] );
			if ( $is_row_of_boxes ) {
				$node->add_note( 'order on tablets or phones differs from the desktop' );
			}
		}
		if ( $has_dynamic ) {
			$node->add_note( $is_layout ? 'dynamic setting dropped' : 'dynamic content frozen' );
		}
		$opened_popup = str_contains( (string) ( $element['settings']['__dynamic__']['link'] ?? '' ), 'name="popup"' );
		if ( $opened_popup ) {
			$node->add_note( 'opened a popup: blocks have none, add a link' );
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
	 * A plain widget filled with a detail of the post by a dynamic tag, and the
	 * theme widget that shows the same.
	 */
	private const STANDS_FOR = array(
		'heading'     => array(
			'post-title'    => 'theme-post-title',
			'page-title'    => 'theme-page-title',
			'archive-title' => 'theme-archive-title',
		),
		'image'       => array(
			'post-featured-image' => 'theme-post-featured-image',
			'site-logo'           => 'theme-site-logo',
		),
		'text-editor' => array(
			'archive-description' => 'theme-archive-description',
			'post-excerpt'        => 'theme-post-excerpt',
			'post-content'        => 'theme-post-content',
		),
	);

	/**
	 * The theme widget a widget stands for through its dynamic tag, or ''.
	 *
	 * @param string               $widget   Widget type.
	 * @param array<string, mixed> $settings Settings.
	 */
	private function stands_for( string $widget, array $settings ): string {
		$key  = array(
			'heading'     => 'title',
			'image'       => 'image',
			'text-editor' => 'editor',
		)[ $widget ] ?? '';
		$tag  = (string) ( $settings['__dynamic__'][ $key ] ?? '' );
		$name = preg_match( '/\bname="([^"]+)"/', $tag, $found ) ? $found[1] : '';
		// Words around the value have no place in the block.
		$options   = preg_match( '/\bsettings="([^"]*)"/', $tag, $encoded ) ? json_decode( urldecode( $encoded[1] ), true ) : array();
		$has_words = is_array( $options ) && '' !== trim( (string) ( $options['before'] ?? '' ) . (string) ( $options['after'] ?? '' ) );
		$theme     = self::STANDS_FOR[ $widget ][ $name ] ?? '';
		$is_known  = '' !== $theme && ! $has_words && 'unknown' !== $this->type( 'widget', $theme );
		return $is_known ? $theme : '';
	}

	/**
	 * A title as paragraph text, with its link.
	 *
	 * @param array<string, mixed> $settings Settings.
	 */
	private static function title_text( array $settings ): string {
		$text = trim( (string) ( $settings['title'] ?? '' ) );
		$url  = (string) ( $settings['link']['url'] ?? '' );
		$text = '' !== $url ? '<a href="' . esc_url( $url ) . '">' . $text . '</a>' : $text;
		return '' !== $text ? '<p>' . $text . '</p>' : '';
	}

	/**
	 * Star rating: a paragraph of star characters in the stars' color, the
	 * unmarked ones in theirs, with the rating for screen readers.
	 *
	 * @param array<string, mixed> $settings Settings with globals resolved.
	 * @param array<string, mixed> $element  Raw element.
	 * @param string               $path     Path.
	 * @param SourceInfo           $source   Source.
	 * @param StyleSet             $styles   Wrapper styles.
	 * @param Visibility           $vis      Visibility.
	 * @param array<string, mixed> $user     Class and anchor the user gave the widget.
	 */
	private static function star_rating( array $settings, array $element, string $path, SourceInfo $source, StyleSet $styles, Visibility $vis, array $user = array() ): Node {
		$scale    = max( 1, (int) ( $settings['rating_scale'] ?? 5 ) );
		$rating   = (float) ( $settings['rating'] ?? $scale );
		$marked   = (int) min( $scale, max( 0, round( $rating ) ) );
		$unmarked = $scale - $marked;
		// Elementor's own color of the unmarked stars.
		$color = self::or_default( ElementorStyles::scalar( $settings['stars_unmarked_color'] ?? null ), '#ccd6df' );
		$rest  = str_repeat( '&#9733;', $unmarked );
		$rest  = $unmarked > 0 ? '<span style="color:' . esc_attr( $color ) . '">' . $rest . '</span>' : $rest;
		/* translators: 1: rating, 2: highest rating. */
		$label = sprintf( __( 'Rated %1$s out of %2$s', 'byebyebuilder-builder-to-blocks-migrator' ), (string) ( $rating + 0 ), (string) $scale );
		$title = trim( (string) ( $settings['title'] ?? '' ) );
		$html  = '<p>' . ( '' !== $title ? esc_html( $title ) . ' ' : '' ) . '<span role="img" aria-label="' . esc_attr( $label ) . '">' . str_repeat( '&#9733;', $marked ) . $rest . '</span></p>';
		$looks = array(
			'typography.fontSize'      => ElementorStyles::scalar( $settings['icon_size'] ?? null ),
			'typography.letterSpacing' => ElementorStyles::scalar( $settings['icon_space'] ?? null ),
			'typography.lineHeight'    => '1',
			// Elementor's own star color.
			'color.text'               => self::or_default( ElementorStyles::scalar( $settings['stars_color'] ?? null ), '#f0ad4e' ),
		);
		foreach ( $looks as $property => $value ) {
			if ( '' !== $value ) {
				$styles->set( 'base', $property, $value );
			}
		}
		return new Node( 'text', $source, array( 'html' => $html ) + $user, $styles, $vis, array(), $element, $path );
	}

	/**
	 * Counter: a box with the final number and the title, each styled like
	 * Elementor's counter (its widget CSS defaults, then the settings). The
	 * count-up animation needs a script and is dropped.
	 *
	 * @param array<string, mixed> $settings Settings with globals resolved.
	 * @param array<string, mixed> $element  Raw element.
	 * @param string               $path     Path.
	 * @param SourceInfo           $source   Source.
	 * @param StyleSet             $styles   Wrapper styles.
	 * @param Visibility           $vis      Visibility.
	 */
	private function counter( array $settings, array $element, string $path, SourceInfo $source, StyleSet $styles, Visibility $vis ): Node {
		$prefix   = (string) ( $settings['prefix'] ?? '' );
		$suffix   = (string) ( $settings['suffix'] ?? '' );
		$number   = self::counter_number( $settings );
		$parts    = array(
			'number' => array(
				'text'     => $prefix . $number . $suffix,
				'settings' => self::part_settings( $settings, 'number' ),
				'defaults' => array(
					'typography.fontSize'   => '69px',
					'typography.fontWeight' => '600',
					'typography.lineHeight' => '1',
				),
			),
			'title'  => array(
				'text'     => (string) ( $settings['title'] ?? 'Cool Number' ),
				'settings' => self::part_settings( $settings, 'title' ),
				'defaults' => array(
					'typography.fontSize'   => '19px',
					'typography.fontWeight' => '400',
					'typography.lineHeight' => '2.5',
				),
			),
		);
		$children = array();
		foreach ( $parts as $name => $part ) {
			if ( '' === trim( $part['text'] ) ) {
				continue;
			}
			$part_styles = ElementorStyles::styles( $part['settings'] );
			$set         = $part_styles->get( 'base' );
			foreach ( $part['defaults'] + array( 'typography.textAlign' => 'center' ) as $property => $value ) {
				if ( ! isset( $set[ $property ] ) ) {
					$part_styles->set( 'base', $property, $value );
				}
			}
			$part_source = new SourceInfo( 'elementor', 'counter', $source->id . '-' . $name, $this->version );
			$children[]  = new Node( 'text', $part_source, array( 'html' => '<p>' . $part['text'] . '</p>' ), $part_styles, path: $path . '/' . $name );
		}
		$position = (string) ( $settings['title_position'] ?? 'after' );
		$is_row   = in_array( $position, array( 'start', 'end' ), true );
		$reversed = in_array( $position, array( 'before', 'end' ), true );
		$children = $reversed ? array_reverse( $children ) : $children;
		$props    = array(
			'layout'    => 'flex',
			'direction' => $is_row ? 'row' : 'column',
			'justify'   => 'center',
			'align'     => 'stretch',
			'wrap'      => '',
			'gap'       => '0px',
			'tag'       => 'div',
		);
		$this->user_attributes( $settings, $props );
		$node = new Node( 'container', $source, $props, $styles, $vis, $children, $element, $path );
		$node->add_note( 'counter animation dropped: the final number is shown' );
		return $node;
	}

	/**
	 * A container's own padding and margin are CSS variables in Elementor, so
	 * a site-wide rule for one of its classes (`.my-section { padding: … }` in
	 * the kit's or the theme's custom CSS) wins. That CSS is carried over with
	 * the theme CSS; the container leaves those values out so it still wins.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @param StyleSet             $styles   Styles, changed in place.
	 * @return array<int, string> The spacing groups left to the class CSS ('padding', or one side as 'padding.top').
	 */
	private function yield_to_class_css( array $settings, StyleSet $styles ): array {
		if ( ! $this->carries_class_css ) {
			return array();
		}
		$classes    = preg_split( '/\s+/', trim( (string) ( $settings['css_classes'] ?? '' ) ), -1, PREG_SPLIT_NO_EMPTY );
		$has_failed = false === $classes;
		$is_empty   = array() === $classes;
		if ( $has_failed || $is_empty ) {
			return array();
		}
		$overridden = array();
		foreach ( $classes as $class ) {
			// The theme CSS leaves out rules for class names WordPress generates: those stay with the container.
			$is_carried = ! ThemeCss::is_core_name( $class );
			$spacing    = $is_carried ? ( $this->class_spacing()[ $class ] ?? array() ) : array();
			$overridden = array_merge( $overridden, $spacing );
		}
		$overridden = array_values( array_unique( $overridden ) );
		foreach ( $overridden as $group ) {
			foreach ( array( 'base', 'tablet', 'mobile' ) as $state ) {
				foreach ( array_keys( $styles->get( $state ) ) as $property ) {
					if ( str_starts_with( $property, 'spacing.' . $group ) ) {
						$styles->remove( $state, $property );
					}
				}
			}
		}
		return $overridden;
	}

	/**
	 * Tells the adapter whether the run carries class CSS to the target
	 * theme. Without it, containers keep their own padding and margin.
	 *
	 * @param bool $carries Whether class CSS is carried.
	 */
	public function set_carries_class_css( bool $carries ): void {
		$this->carries_class_css = $carries;
	}

	/**
	 * Spacing groups (padding, margin) that site-wide custom CSS sets for a
	 * single class selector, outside media queries: class → groups. A
	 * shorthand gives the whole group ('padding'), a longhand one side
	 * ('padding.top').
	 *
	 * @return array<string, array<int, string>>
	 */
	private function class_spacing(): array {
		if ( null !== $this->class_spacing ) {
			return $this->class_spacing;
		}
		$css = implode( "\n", array_merge( $this->site_css(), array( wp_get_custom_css() ) ) );
		$css = (string) preg_replace( '#/\*.*?\*/#s', '', $css );
		// Statements without a block (@import …; @charset …;) first, or they swallow the next rule.
		$css = (string) preg_replace( '/@[^{};]+;/', '', $css );
		$css = (string) preg_replace( '/@[^{]+\{(?:[^{}]*\{[^{}]*\})*[^{}]*\}/', '', $css );
		$map = array();
		preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER );
		foreach ( $rules as $rule ) {
			$groups = array();
			foreach ( array( 'padding', 'margin' ) as $group ) {
				preg_match_all( '/(?:^|[;\s])' . $group . '(?:-(top|right|bottom|left))?\s*:/', $rule[2], $declared );
				foreach ( $declared[1] as $side ) {
					$groups[] = '' === $side ? $group : $group . '.' . $side;
				}
			}
			$has_groups = array() !== $groups;
			foreach ( explode( ',', $rule[1] ) as $selector ) {
				$is_class = (bool) preg_match( '/^\.([A-Za-z_][\w-]*)$/', trim( $selector ), $found );
				if ( $is_class && $has_groups ) {
					$map[ $found[1] ] = array_merge( $map[ $found[1] ] ?? array(), $groups );
				}
			}
		}
		$this->class_spacing = $map;
		return $map;
	}

	/**
	 * Justification of a reversed flex container once its children are in
	 * visual order: start and end swap (unset means flex-start).
	 *
	 * @param string $justify flex_justify_content.
	 */
	private static function flipped_justify( string $justify ): string {
		return match ( $justify ) {
			'', 'flex-start', 'start' => 'flex-end',
			'flex-end', 'end'         => 'flex-start',
			default                   => $justify,
		};
	}

	/**
	 * Direction of a container on tablets and phones (each takes over the
	 * larger screen's), and whether its order there differs from the desktop's.
	 *
	 * @param array<string, mixed> $settings    Settings.
	 * @param bool                 $is_reversed The children are written in reverse.
	 * @return array<string, mixed>
	 */
	private static function viewport_order( array $settings, bool $is_reversed ): array {
		$direction = (string) ( $settings['flex_direction'] ?? '' );
		$props     = array();
		foreach ( array( 'tablet', 'mobile' ) as $state ) {
			$own       = (string) ( $settings[ 'flex_direction_' . $state ] ?? '' );
			$direction = '' !== $own ? $own : $direction;
			$is_back   = str_ends_with( $direction, '-reverse' );

			$props[ 'direction_' . $state ] = $direction;
			$props[ 'flip_' . $state ]      = $is_back !== $is_reversed;
		}
		return $props;
	}

	/**
	 * Children in the order set under Advanced → Layout → Order. Rows can show
	 * them the other way round on small screens; other orders stay as they are.
	 *
	 * @param array<int, Node>     $children Child nodes.
	 * @param array<string, mixed> $props    Props of the container, gets flip_tablet and flip_mobile.
	 * @return array<int, Node>
	 */
	private static function ordered( array $children, array &$props ): array {
		$children = array_values( $children );
		$place    = static function ( Node $child, array $devices ): int {
			$place = 0;
			foreach ( $devices as $device ) {
				$own   = (string) ( $child->raw['settings'][ '_flex_order' . $device ] ?? '' );
				$place = array(
					'start' => -1,
					'end'   => 1,
				)[ $own ] ?? $place;
			}
			return $place;
		};
		$sorted   = static function ( array $nodes, array $devices ) use ( $place ): array {
			uasort( $nodes, static fn( Node $a, Node $b ): int => $place( $a, $devices ) <=> $place( $b, $devices ) );
			return $nodes;
		};
		$children = array_values( $sorted( $children, array( '' ) ) );
		$reverse  = array_reverse( array_keys( $children ) );
		foreach ( array(
			'tablet' => array( '', '_tablet' ),
			'mobile' => array( '', '_tablet', '_mobile' ),
		) as $state => $devices ) {
			$is_turned = count( $children ) > 1 && array_keys( $sorted( $children, $devices ) ) === $reverse;
			if ( $is_turned ) {
				$props[ 'flip_' . $state ] = empty( $props[ 'flip_' . $state ] );
			}
		}
		return $children;
	}

	/**
	 * A lone box placed freely over its container: blocks have no such place,
	 * but it can start at the same height.
	 *
	 * @param array<string, mixed> $settings Settings of the container.
	 * @param array<int, Node>     $children Child nodes.
	 * @param array<string, mixed> $props    Props of the container.
	 * @return array<int, Node>
	 */
	private static function floating_child( array $settings, array $children, array &$props ): array {
		$child       = 1 === count( $children ) ? reset( $children ) : null;
		$own         = (array) ( $child?->raw['settings'] ?? array() );
		$is_floating = null !== $child && 'container' === $child->type && 'absolute' === ( $own['position'] ?? '' );
		$from_top    = 'end' !== ( $own['_offset_orientation_v'] ?? 'start' );
		if ( ! $is_floating || ! $from_top ) {
			return $children;
		}
		$height = '';
		$offset = '';
		foreach ( array(
			'base'   => '',
			'tablet' => '_tablet',
			'mobile' => '_mobile',
		) as $state => $suffix ) {
			$height = self::or_default( ElementorStyles::scalar( $settings[ 'min_height' . $suffix ] ?? null ), $height );
			$offset = self::or_default( ElementorStyles::scalar( $own[ '_offset_y' . $suffix ] ?? null ), $offset );
			$is_px  = str_ends_with( $offset, 'px' );
			$is_of  = str_ends_with( $offset, '%' ) && str_ends_with( $height, 'px' );
			if ( ! $is_px && ! $is_of ) {
				return $children;
			}
			$space = $is_px ? (float) $offset : (float) $offset / 100 * (float) $height;
			// Inside the box: a margin would move the container itself.
			$child->styles->set( $state, 'spacing.padding.top', round( $space ) . 'px' );
		}
		$props['justify'] = 'flex-start';
		return $children;
	}

	/**
	 * Children of a reversed flex container in visual order. A wrapping row
	 * reverses each line (lines found from the children's percentage widths).
	 *
	 * @param array<int, Node> $children Child nodes.
	 * @param bool             $wraps    Whether the row wraps.
	 * @return array<int, Node>
	 */
	private static function reversed( array $children, bool $wraps ): array {
		if ( ! $wraps ) {
			return array_reverse( $children );
		}
		$lines = array();
		$line  = array();
		$total = 0.0;
		foreach ( $children as $child ) {
			$size    = (string) ( $child->styles->get( 'base' )['layout.flexSize'] ?? $child->props['width'] ?? '' );
			$width   = str_ends_with( $size, '%' ) ? (float) $size : 0.0;
			$is_full = array() !== $line && $total + $width > 100.5;
			if ( $is_full ) {
				$lines[] = $line;
				$line    = array();
				$total   = 0.0;
			}
			$line[] = $child;
			$total += $width;
		}
		$lines[] = $line;
		$ordered = array();
		foreach ( $lines as $line ) {
			$ordered = array_merge( $ordered, array_reverse( $line ) );
		}
		return $ordered;
	}

	/**
	 * Progress bar → a column of the title and a track box holding a bar box
	 * as wide as the percentage, with the inner text and the percentage in it
	 * (Elementor's defaults: 30px high, #eee track, primary bar, 11px white text).
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @param array<string, mixed> $element  Raw element.
	 * @param string               $path     Path.
	 * @param SourceInfo           $source   Source.
	 * @param StyleSet             $styles   Wrapper styles.
	 * @param Visibility           $vis      Visibility.
	 */
	private function progress( array $settings, array $element, string $path, SourceInfo $source, StyleSet $styles, Visibility $vis ): Node {
		$percent  = max( 0, min( 100, (float) ( $settings['percent']['size'] ?? 50 ) ) );
		$shows    = 'show' === ( $settings['display_percentage'] ?? 'show' );
		$children = array();
		$title    = trim( (string) ( $settings['title'] ?? '' ) );
		if ( '' !== $title ) {
			$children[] = $this->progress_text( $title, new StyleSet(), $source, $path, 'title' );
		}
		$text_styles = ElementorStyles::styles( self::prefixed_settings( $settings, 'bar_inner_' ) );
		$text_base   = $text_styles->get( 'base' );
		$text_color  = (string) ( $settings['bar_inline_color'] ?? '' );
		$text_styles->set( 'base', 'color.text', '' !== $text_color ? $text_color : '#ffffff' );
		if ( ! isset( $text_base['typography.fontSize'] ) ) {
			$text_styles->set( 'base', 'typography.fontSize', '11px' );
		}
		$bar_texts  = array();
		$inner_text = trim( (string) ( $settings['inner_text'] ?? '' ) );
		if ( '' !== $inner_text ) {
			$bar_texts[] = $this->progress_text( $inner_text, clone $text_styles, $source, $path, 'text' );
		}
		if ( $shows ) {
			$bar_texts[] = $this->progress_text( round( $percent ) . '%', clone $text_styles, $source, $path, 'percentage' );
		}
		$height     = ElementorStyles::scalar( $settings['bar_height'] ?? null );
		$radius     = ElementorStyles::scalar( $settings['bar_border_radius'] ?? null );
		$bar_color  = (string) ( $settings['bar_color'] ?? '' );
		$bar_styles = new StyleSet();
		$bar_styles->set( 'base', 'color.background', '' !== $bar_color ? $bar_color : (string) ( $this->kit_colors()['primary'] ?? '#6ec1e4' ) );
		$bar_styles->set( 'base', 'dimensions.minHeight', '' !== $height ? $height : '30px' );
		$bar_styles->set( 'base', 'spacing.padding.left', '15px' );
		$bar_styles->set( 'base', 'spacing.padding.right', '15px' );
		$bar_styles->set( 'base', 'layout.selfStretch', 'fixed' );
		$bar_styles->set( 'base', 'layout.flexSize', $percent . '%' );
		$track_styles = new StyleSet();
		$track_color  = (string) ( $settings['bar_bg_color'] ?? '' );
		$track_styles->set( 'base', 'color.background', '' !== $track_color ? $track_color : '#eeeeee' );
		if ( '' !== $radius ) {
			foreach ( array( $bar_styles, $track_styles ) as $set ) {
				foreach ( array( 'topLeft', 'topRight', 'bottomLeft', 'bottomRight' ) as $corner ) {
					$set->set( 'base', 'border.radius.' . $corner, $radius );
				}
			}
		}
		$row        = array(
			'layout'    => 'flex',
			'direction' => 'row',
			'justify'   => 'space-between',
			'align'     => 'center',
			'wrap'      => '',
			'gap'       => '0px',
			'tag'       => 'div',
		);
		$bar        = new Node( 'container', new SourceInfo( 'elementor', 'progress', $source->id . '-bar', $this->version ), $row, $bar_styles, children: $bar_texts, path: $path . '/bar' );
		$track      = new Node( 'container', new SourceInfo( 'elementor', 'progress', $source->id . '-track', $this->version ), array( 'justify' => 'flex-start' ) + $row, $track_styles, children: array( $bar ), path: $path . '/track' );
		$column     = array(
			'direction' => 'column',
			'justify'   => 'flex-start',
			'align'     => 'stretch',
			'gap'       => '0px',
		) + $row;
		$children[] = $track;
		$this->user_attributes( $settings, $column );
		$node = new Node( 'container', $source, $column, $styles, $vis, $children, $element, $path );
		$node->add_note( 'progress bar animation dropped: the bar is shown filled' );
		return $node;
	}

	/**
	 * One text of a progress bar.
	 *
	 * @param string     $text   Text.
	 * @param StyleSet   $styles Styles.
	 * @param SourceInfo $source Widget source.
	 * @param string     $path   Widget path.
	 * @param string     $part   Part name.
	 */
	private function progress_text( string $text, StyleSet $styles, SourceInfo $source, string $path, string $part ): Node {
		$part_source = new SourceInfo( 'elementor', 'progress', $source->id . '-' . $part, $this->version );
		return new Node( 'text', $part_source, array( 'html' => '<p>' . esc_html( $text ) . '</p>' ), $styles, path: $path . '/' . $part );
	}

	/**
	 * Settings of a prefixed control group as plain keys (bar_inner_typography_font_size → typography_font_size).
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @param string               $prefix   Prefix.
	 * @return array<string, mixed>
	 */
	private static function prefixed_settings( array $settings, string $prefix ): array {
		$plain = array();
		foreach ( $settings as $key => $value ) {
			$key = (string) $key;
			if ( str_starts_with( $key, $prefix ) ) {
				$plain[ substr( $key, strlen( $prefix ) ) ] = $value;
			}
		}
		return $plain;
	}

	/**
	 * Final counter number with Elementor's thousands separator.
	 *
	 * @param array<string, mixed> $settings Settings.
	 */
	private static function counter_number( array $settings ): string {
		$number = (string) ( $settings['ending_number'] ?? '100' );
		$uses   = ! empty( $settings['thousand_separator'] ?? 'yes' );
		if ( ! $uses || ! is_numeric( $number ) ) {
			return $number;
		}
		$char      = (string) ( $settings['thousand_separator_char'] ?? '' );
		$char      = '' === $char ? ',' : $char;
		$pieces    = explode( '.', $number, 2 );
		$pieces[0] = (string) preg_replace( '/\B(?=(\d{3})+(?!\d))/', $char, $pieces[0] );
		return implode( '.', $pieces );
	}

	/**
	 * Settings of one part of a composite widget (e.g. the number of a
	 * counter) under the plain keys: typography_number_font_size becomes
	 * typography_font_size, number_color becomes title_color.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @param string               $part     Part prefix.
	 * @return array<string, mixed>
	 */
	private static function part_settings( array $settings, string $part ): array {
		$plain = array();
		foreach ( $settings as $key => $value ) {
			$key         = (string) $key;
			$typo_prefix = 'typography_' . $part . '_';
			if ( str_starts_with( $key, $typo_prefix ) ) {
				$plain[ 'typography_' . substr( $key, strlen( $typo_prefix ) ) ] = $value;
			}
		}
		$color = $settings[ $part . '_color' ] ?? null;
		if ( null !== $color ) {
			$plain['title_color'] = $color;
		}
		return $plain;
	}

	/**
	 * Element widths (Advanced → Width: full, inline, custom) of a container's
	 * children. In a row they become the child's flex width (core child layout,
	 * per viewport); in a column a custom width becomes a box of that content
	 * width around the child, aligned like the child.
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
		$child_nodes = self::boxed_row( $child_nodes );
		// A row of two or more containers becomes columns, which read the container widths themselves.
		$has_several     = count( $child_nodes ) >= 2;
		$only_boxes      = array() === array_filter( $child_nodes, static fn( Node $child ): bool => 'container' !== $child->type );
		$becomes_columns = $has_several && $only_boxes;
		foreach ( $child_nodes as $child ) {
			$child_settings = (array) ( $child->raw['settings'] ?? array() );
			$is_box         = 'container' === $child->type && ! $becomes_columns;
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
				// A container's own width (Layout → Width) sizes it in the row too.
				$box_width = $is_box && '' === $own_mode ? ElementorStyles::scalar( $child_settings[ 'width' . $suffix ] ?? null ) : '';
				$uses_box  = ! $has_size && '' !== $box_width;
				$is_phone  = $is_box && 'mobile' === $state;
				if ( $uses_box || ( $is_phone && ! $has_size ) ) {
					// Containers are as wide as the row on phones, unless set.
					$width    = $uses_box ? $box_width : '100%';
					$has_size = true;
				}
				if ( $has_size ) {
					$child->styles->set( $state, 'layout.selfStretch', 'fixed' );
					$child->styles->set( $state, 'layout.flexSize', $width );
				} elseif ( 'base' === $state && ! $is_box && 'grow' === ( $child_settings['_flex_size'] ?? '' ) ) {
					$child->styles->set( $state, 'layout.selfStretch', 'fill' );
				} elseif ( $is_fit && ( 'base' === $state || '' !== $own_mode ) ) {
					$child->styles->set( $state, 'layout.selfStretch', 'fit' );
				}
			}
		}
		return $child_nodes;
	}

	/**
	 * A row of boxes and elements with a known width: the elements get a box
	 * too, so that the row becomes columns that stack on small screens.
	 *
	 * @param array<int, Node> $child_nodes Child nodes.
	 * @return array<int, Node>
	 */
	private static function boxed_row( array $child_nodes ): array {
		$boxes = array_filter( $child_nodes, static fn( Node $child ): bool => 'container' === $child->type );
		$count = count( $boxes );
		if ( 0 === $count || count( $child_nodes ) === $count ) {
			return $child_nodes;
		}
		$wrapped = array();
		foreach ( $child_nodes as $child ) {
			if ( 'container' === $child->type ) {
				$wrapped[] = $child;
				continue;
			}
			$settings = (array) ( $child->raw['settings'] ?? array() );
			$widths   = array(
				'width'        => self::element_width( $settings, '' ),
				'tablet_width' => self::element_width( $settings, '_tablet' ),
				'mobile_width' => self::element_width( $settings, '_mobile' ),
			);
			$is_image = 'image' === $child->type;
			foreach ( $widths as $key => $width ) {
				$own            = $is_image ? ElementorStyles::scalar(
					$settings[ 'width' . array(
						'width'        => '',
						'tablet_width' => '_tablet',
						'mobile_width' => '_mobile',
					)[ $key ] ] ?? null
				) : '';
				$uses_own       = '' === $width && ( str_ends_with( $own, 'px' ) || '100%' === $own );
				$widths[ $key ] = $uses_own ? $own : $width;
			}
			if ( '' === $widths['width'] ) {
				return $child_nodes;
			}
			$widths    = self::overlapping_widths( $settings, $widths );
			$z_index   = (string) ( $settings['_z_index'] ?? '' );
			$source    = new SourceInfo( $child->source->builder, $child->source->element, $child->source->id . '-box', $child->source->version );
			$wrapped[] = new Node(
				'container',
				$source,
				array(
					'layout'     => 'flex',
					'direction'  => 'column',
					'self_align' => (string) ( $settings['_flex_align_self'] ?? '' ),
					'no_shrink'  => in_array( $settings['_flex_size'] ?? '', array( 'none', 'grow' ), true ),
				) + ( is_numeric( $z_index ) ? array( 'z_index' => (string) (int) $z_index ) : array() ) + $widths,
				visibility: $child->visibility,
				children: array( $child ),
				path: $child->path
			);
		}
		return $wrapped;
	}

	/**
	 * Room an element takes in its row: a negative side margin in px lets the
	 * next element move under it (an image overlapping a box), so the box
	 * around it is that much narrower. The element keeps its own width.
	 * A screen without a width of its own takes the element's width of the
	 * larger screen, with its own margins: written out where that room is
	 * not the one it would take over.
	 *
	 * @param array<string, mixed>  $settings Settings.
	 * @param array<string, string> $widths   Widths: width, tablet_width, mobile_width.
	 * @return array<string, string>
	 */
	private static function overlapping_widths( array $settings, array $widths ): array {
		$margin    = array();
		$inherited = '';
		$shown     = '';
		foreach ( array(
			'width'        => '',
			'tablet_width' => '_tablet',
			'mobile_width' => '_mobile',
		) as $key => $suffix ) {
			$own       = (array) ( $settings[ '_margin' . $suffix ] ?? array() );
			$margin    = array() !== $own ? $own : $margin;
			$own_width = (string) ( $widths[ $key ] ?? '' );
			$width     = '' !== $own_width ? $own_width : $inherited;
			$inherited = $width;
			$is_px     = 'px' === ( $margin['unit'] ?? 'px' ) && str_ends_with( $width, 'px' );
			$taken     = 0.0;
			foreach ( array( 'left', 'right' ) as $side ) {
				$value  = (float) ( $margin[ $side ] ?? 0 );
				$taken += $value < 0 ? $value : 0.0;
			}
			$room        = (float) $width + $taken;
			$is_narrower = $is_px && $taken < 0 && $room > 0;
			$room_here   = $is_narrower ? $room . 'px' : $width;
			$is_taken    = '' === $own_width && $room_here === $shown;
			if ( '' !== $room_here && ! $is_taken ) {
				$widths[ $key ] = $room_here;
			}
			$shown = '' !== $room_here ? $room_here : $shown;
		}
		return $widths;
	}

	/**
	 * Width of an element set under Advanced → Width on one screen, '' when unset.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @param string               $suffix   '', _tablet or _mobile.
	 */
	private static function element_width( array $settings, string $suffix ): string {
		$mode = (string) ( $settings[ '_element_width' . $suffix ] ?? '' );
		$mode = '' !== $mode ? $mode : (string) ( $settings['_element_width'] ?? '' );
		return match ( $mode ) {
			'inherit' => '100%',
			'initial' => ElementorStyles::scalar( $settings[ '_element_custom_width' . $suffix ] ?? null ),
			default   => '',
		};
	}

	/**
	 * A custom-width child of a column container: wrapped in a box whose content
	 * width is the child's width, aligned by the child's (or the container's)
	 * cross-axis alignment, per screen size. Inline (auto) widths are reported.
	 *
	 * @param array<string, mixed> $settings Container settings.
	 * @param Node                 $child    Child node.
	 */
	private static function column_child_width( array $settings, Node $child ): Node {
		$child_settings = (array) ( $child->raw['settings'] ?? array() );
		$is_box         = 'container' === $child->type && 'container' === $child->source->element;
		$sizes          = array();
		$has_fit        = false;
		$mode           = '';
		foreach ( array(
			'content_size'        => '',
			'content_size_tablet' => '_tablet',
			'content_size_mobile' => '_mobile',
		) as $prop => $suffix ) {
			$own_mode = (string) ( $child_settings[ '_element_width' . $suffix ] ?? '' );
			$mode     = '' !== $own_mode ? $own_mode : $mode;
			$has_fit  = $has_fit || 'auto' === $mode;
			$width    = ElementorStyles::scalar( $child_settings[ ( $is_box ? 'width' : '_element_custom_width' ) . $suffix ] ?? null );
			$is_own   = $is_box || 'initial' === $mode;
			$size     = $is_own ? $width : '';
			$is_full  = 'inherit' === $own_mode || ( $is_box && '_mobile' === $suffix && '' === $width );
			$size     = $is_full && '' === $size ? '100%' : $size;
			if ( '' !== $size ) {
				$sizes[ $prop ] = $size;
			}
		}
		if ( $has_fit ) {
			$child->styles->add_effect( 'element_width', 'element width' );
		}
		$narrow    = array_filter( $sizes, static fn( string $size ): bool => '100%' !== $size );
		$is_custom = array() !== $narrow;
		if ( ! $is_custom ) {
			return $child;
		}
		$sizes     = array( 'content_size' => $sizes['content_size'] ?? '100%' ) + $sizes;
		$own_align = (string) ( $child_settings['_flex_align_self'] ?? '' );
		$place     = static fn( string $align ): string => match ( $align ) {
			'center'          => 'center',
			'flex-end', 'end' => 'right',
			default           => 'left',
		};
		$places    = array();
		$align     = '';
		foreach ( array( '', '_tablet', '_mobile' ) as $suffix ) {
			$own_align = self::or_default( (string) ( $child_settings[ '_flex_align_self' . $suffix ] ?? '' ), $own_align );
			$align     = self::or_default( (string) ( $settings[ 'flex_align_items' . $suffix ] ?? '' ), $align );

			$places[ 'content_justify' . $suffix ] = $place( self::or_default( $own_align, $align ) );
		}
		$source = new SourceInfo( $child->source->builder, $child->source->element, $child->source->id . '-box', $child->source->version );
		return new Node(
			'container',
			$source,
			array(
				'layout'    => 'flex',
				'direction' => 'column',
			) + $places + $sizes,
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
		// rem: the browser's root font size (16px).
		$own    = is_array( $settings['width'] ?? null ) ? $settings['width'] : array();
		$is_rem = 'rem' === ( $own['unit'] ?? '' ) && (float) ( $own['size'] ?? 0 ) > 0;
		if ( $is_rem ) {
			return (int) round( (float) $own['size'] * 16 );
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
		// Sliders: Elementor Pro's nested carousel holds its slides as containers.
		$walks_children = in_array( $type, array( 'container', 'column', 'tabs', 'accordion', 'slider' ), true );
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
				// Paragraphs of the Hello theme, or of any browser.
				$space   = 'hello-elementor' === get_template() ? '0.9rem' : '1em';
				$is_text = 'text-editor' === $widget;
				return array( 'html' => (string) ( $settings['editor'] ?? '' ) ) + ( $is_text ? array(
					'text_gap'        => $space,
					'trailing_margin' => $space,
				) : array() );
			case 'image':
				$is_comparison = ! isset( $settings['image'] ) && isset( $settings['image_upload_1'] );
				if ( $is_comparison ) {
					$settings['image'] = $settings['image_upload_1'];
					return array( 'note' => 'before/after slider: shows its first image' ) + $this->image_props( $settings );
				}
				return $this->image_props( $settings );
			case 'button':
				return array(
					'text'         => (string) ( $settings['text'] ?? '' ),
					'url'          => (string) ( $settings['link']['url'] ?? '' ),
					'target'       => self::target( (array) ( $settings['link'] ?? array() ) ),
					'align'        => (string) ( $settings['align'] ?? '' ),

					'align_tablet' => (string) ( $settings['align_tablet'] ?? '' ),
					'align_mobile' => (string) ( $settings['align_mobile'] ?? '' ),
				) + $this->button_icon( $settings );
			case 'icon':
				return $this->icon_props( $settings );
			case 'list':
				return $this->list_props( $settings );
			case 'spacer':
				return array( 'height' => ElementorStyles::scalar( $settings['space'] ?? '' ) );
			case 'divider':
				return ElementorLook::divider( $settings );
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
				return $this->feature_props( $widget, $settings );
			case 'social_links':
				return $this->social_props( $settings );
			case 'raw_html':
				$is_map = 'google_maps' === $widget;
				if ( $is_map ) {
					return array(
						'html'          => self::map_html( $settings ),
						'frame_heights' => array(
							'tablet' => ElementorStyles::scalar( $settings['height_tablet'] ?? null ),
							'mobile' => ElementorStyles::scalar( $settings['height_mobile'] ?? null ),
						),
					);
				}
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
				$props = array( 'widget' => $widget );
				if ( 'theme-post-content' === $widget ) {
					// Space between the paragraphs of a post without Elementor.
					$props['attrs']['style']['spacing']['blockGap'] = 'hello-elementor' === get_template() ? '0.9rem' : '1em';
				}
				$is_logo = 'theme-site-logo' === $widget;
				if ( $is_logo ) {
					$props['logo_width'] = self::logo_width( $settings );
				}
				return $props;
		}
	}

	/**
	 * Dynamic tags that are the same on every page of the site (site URL,
	 * title, tagline, links to one fixed page) are written into the settings,
	 * so the element converts like a static one; other dynamic tags stay (the
	 * element is frozen).
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private static function resolve_site_tags( array $settings ): array {
		$dynamic = (array) ( $settings['__dynamic__'] ?? array() );
		if ( array() === $dynamic ) {
			return $settings;
		}
		$values = array(
			'site-url'     => home_url( '/' ),
			'site-title'   => (string) get_bloginfo( 'name' ),
			'site-tagline' => (string) get_bloginfo( 'description' ),
		);
		foreach ( $dynamic as $key => $tag ) {
			$has_name = (bool) preg_match( '/\bname="([^"]+)"/', (string) $tag, $name );
			$source   = $has_name ? $name[1] : '';

			$has_options = (bool) preg_match( '/\bsettings="([^"]*)"/', (string) $tag, $encoded );
			$options     = $has_options ? json_decode( urldecode( $encoded[1] ), true ) : array();
			$options     = is_array( $options ) ? $options : array();
			if ( 'internal-url' === $source ) {
				$values[ $source ] = self::internal_url( $options );
			}
			if ( 'contact-url' === $source ) {
				$values[ $source ] = self::contact_url( $options );
			}
			$is_custom_date = 'current-date-time' === $source && 'custom' === ( $options['date_format'] ?? '' );
			if ( $is_custom_date ) {
				$values[ $source ] = (string) wp_date( (string) ( $options['custom_format'] ?? '' ) );
			}
			$is_empty = '' === ( $values[ $source ] ?? '' );
			// The page a link leads to is gone, or the link opens a popup: the element stays without a link.
			$is_dead = $is_empty && in_array( $source, array( 'internal-url', 'popup' ), true );
			if ( $is_dead ) {
				unset( $settings[ $key ], $dynamic[ $key ] );
			}
			if ( $is_empty ) {
				continue;
			}
			$is_link = is_array( $settings[ $key ] ?? null ) || str_ends_with( $source, '-url' );
			if ( $is_link ) {
				$settings[ $key ] = array( 'url' => $values[ $source ] ) + (array) ( $settings[ $key ] ?? array() );
			} else {
				$settings[ $key ] = (string) ( $options['before'] ?? '' ) . $values[ $source ] . (string) ( $options['after'] ?? '' );
			}
			unset( $dynamic[ $key ] );
		}
		$settings['__dynamic__'] = $dynamic;
		return $settings;
	}

	/**
	 * Address behind Elementor Pro's "Internal URL" tag (one post, term, file or author).
	 *
	 * @param array<string, mixed> $options Tag settings.
	 */
	private static function internal_url( array $options ): string {
		$url = match ( (string) ( $options['type'] ?? '' ) ) {
			'post'       => get_permalink( (int) ( $options['post_id'] ?? 0 ) ),
			'taxonomy'   => get_term_link( (int) ( $options['taxonomy_id'] ?? 0 ) ),
			'attachment' => get_attachment_link( (int) ( $options['attachment_id'] ?? 0 ) ),
			'author'     => get_author_posts_url( (int) ( $options['author_id'] ?? 0 ) ),
			default      => '',
		};
		return is_string( $url ) ? $url : '';
	}

	/**
	 * Address behind Elementor Pro's "Contact URL" tag: mail, phone, text message or WhatsApp.
	 *
	 * @param array<string, mixed> $options Tag settings.
	 */
	private static function contact_url( array $options ): string {
		$phone = (string) ( $options['tel_number'] ?? '' );
		$mail  = (string) ( $options['mail_to'] ?? '' );
		$parts = array_filter(
			array(
				'subject' => rawurlencode( (string) ( $options['mail_subject'] ?? '' ) ),
				'body'    => rawurlencode( (string) ( $options['mail_body'] ?? '' ) ),
			)
		);
		$type  = (string) ( $options['link_type'] ?? '' );
		$is_to = 'email' === $type ? '' !== $mail : '' !== $phone;
		if ( ! $is_to ) {
			return '';
		}
		return match ( $type ) {
			'email'    => add_query_arg( $parts, 'mailto:' . $mail ),
			'tel'      => 'tel:' . $phone,
			'sms'      => 'sms:' . $phone,
			'whatsapp' => 'https://api.whatsapp.com/send?phone=' . $phone,
			default    => '',
		};
	}

	/**
	 * Google Maps widget → the same embedded map, with its height.
	 *
	 * @param array<string, mixed> $settings Settings.
	 */
	private static function map_html( array $settings ): string {
		$address = trim( (string) ( $settings['address'] ?? 'London Eye, London, United Kingdom' ) );
		if ( '' === $address ) {
			return '';
		}
		$zoom   = (int) ( $settings['zoom']['size'] ?? 10 );
		$height = ElementorStyles::scalar( $settings['height'] ?? null );
		$height = '' !== $height ? $height : '300px';
		// Heights for small screens can only replace an attribute, not an inline style.
		$has_others = isset( $settings['height_tablet'] ) || isset( $settings['height_mobile'] );
		$by_screen  = $has_others && str_ends_with( $height, 'px' );
		$source     = 'https://maps.google.com/maps?q=' . rawurlencode( $address ) . '&t=m&z=' . ( $zoom > 0 ? $zoom : 10 ) . '&output=embed&iwloc=near';
		return sprintf(
			'<iframe loading="lazy" src="%1$s" title="%2$s"%3$s></iframe>',
			esc_url( $source ),
			esc_attr( $address ),
			$by_screen ? ' width="100%" height="' . (int) $height . '" frameborder="0"' : ' style="display:block;width:100%;height:' . esc_attr( $height ) . ';border:0"'
		);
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
		$has_flex        = isset( $settings['flex_direction'] ) || isset( $settings['flex_justify_content'] ) || isset( $settings['flex_align_items'] ) || ( isset( $settings['boxed_width'] ) && ! $is_full_content );
		$layout          = $has_flex ? 'flex' : 'legacy';
		if ( $is_grid ) {
			$layout = 'grid';
		}
		$is_row = str_starts_with( (string) ( $settings['flex_direction'] ?? '' ), 'row' );
		$props  = array(
			'full_width'   => $is_full_content || $is_full_layout,
			'layout'       => $layout,
			// Containers stack their content unless set otherwise.
			'direction'    => self::or_default( (string) ( $settings['flex_direction'] ?? '' ), $has_flex ? 'column' : '' ),
			'justify'      => (string) ( $settings['flex_justify_content'] ?? '' ),
			'align'        => (string) ( $settings['flex_align_items'] ?? '' ),
			'wrap'         => (string) ( $settings['flex_wrap'] ?? '' ),
			'columns'      => (int) ( $settings['grid_columns_grid']['size'] ?? 0 ),
			'gap'          => self::gap( $settings['flex_gap'] ?? $settings['grid_gaps'] ?? '', $is_row ),
			// Space between the lines of a row that wraps.
			'line_gap'     => $is_row ? self::gap( $settings['flex_gap'] ?? '', false ) : '',
			'tag'          => (string) ( $settings['html_tag'] ?? 'div' ),
			'width'        => ElementorStyles::scalar( $settings['width'] ?? null ),
			// Below tablet size every container is as wide as the row, unless set.
			'tablet_width' => ElementorStyles::scalar( $settings['width_tablet'] ?? null ),
			'mobile_width' => ElementorStyles::scalar( $settings['width_mobile'] ?? null ),
			'is_sticky'    => 'top' === ( $settings['sticky'] ?? '' ),
			'self_align'   => (string) ( $settings['_flex_align_self'] ?? '' ),
			'no_shrink'    => 'none' === ( $settings['_flex_size'] ?? '' ),
			// Content reaching out of the box is cut off at its edges.
			'overflow'     => 'hidden' === ( $settings['overflow'] ?? '' ) ? 'hidden' : '',
		);
		foreach ( array( 'tablet', 'mobile' ) as $state ) {
			$props[ 'justify_' . $state ] = (string) ( $settings[ 'flex_justify_content_' . $state ] ?? '' );
			$props[ 'align_' . $state ]   = (string) ( $settings[ 'flex_align_items_' . $state ] ?? '' );
			$props[ 'gap_' . $state ]     = self::gap( $settings[ 'flex_gap_' . $state ] ?? $settings[ 'grid_gaps_' . $state ] ?? '', $is_row );
			$props[ 'wrap_' . $state ]    = (string) ( $settings[ 'flex_wrap_' . $state ] ?? '' );
		}
		return $props;
	}

	/**
	 * A value, or another one where it is empty.
	 *
	 * @param string $value    Value.
	 * @param string $fallback Value where it is empty.
	 */
	private static function or_default( string $value, string $fallback ): string {
		return '' !== $value ? $value : $fallback;
	}

	/**
	 * Space between the elements of a container along its direction.
	 *
	 * @param mixed $value  Gap setting.
	 * @param bool  $is_row Elements stand side by side.
	 */
	private static function gap( mixed $value, bool $is_row ): string {
		$side    = is_array( $value ) ? (string) ( $value[ $is_row ? 'column' : 'row' ] ?? '' ) : '';
		$has_own = '' !== $side && is_array( $value );
		return $has_own ? ElementorStyles::with_unit( $side, (string) ( $value['unit'] ?? 'px' ) ) : ElementorStyles::scalar( $value );
	}

	/**
	 * Image source, size, caption and link.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private function image_props( array $settings ): array {
		$image   = (array) ( $settings['image'] ?? array() );
		$align   = (string) ( $settings['align'] ?? '' );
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
			'id'           => $id,
			'url'          => (string) ( $image['url'] ?? '' ),
			'size'         => (string) ( $settings['image_size'] ?? '' ),
			'alt'          => (string) ( $image['alt'] ?? '' ),
			'caption'      => $caption_text,
			'link'         => $link,
			'target'       => self::target( (array) ( $settings['link'] ?? array() ) ),
			// Elementor's images stand on a line of their own; core's aligned ones have text around them.
			'align'        => 'left' === $align ? '' : $align,
			'no_float'     => true,
			'width'        => ElementorStyles::scalar( $settings['width'] ?? null ),
			'max_width'    => ElementorStyles::scalar( $settings['space'] ?? null ),
			'height'       => ElementorStyles::scalar( $settings['height'] ?? null ),
			'object_fit'   => (string) ( $settings['object-fit'] ?? '' ),
			// The height stays the same on all screens unless set.
			'fixed_height' => ! array_filter( array( ElementorStyles::scalar( $settings['height_tablet'] ?? null ), ElementorStyles::scalar( $settings['height_mobile'] ?? null ) ) ),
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
		$is_pro  = isset( $settings['gallery'] );
		$link_to = (string) ( $settings['gallery_link'] ?? $settings['link_to'] ?? 'file' );
		$props   = array(
			'columns' => (int) ( $settings['gallery_columns'] ?? $settings['columns'] ?? 0 ),
			'images'  => $images,
			'link'    => 'file' === $link_to ? 'media' : 'none',
		);
		if ( ! $is_pro ) {
			// Elementor's basic gallery: its columns from 768px, two below, one below 480px.
			$columns = $props['columns'] > 0 ? $props['columns'] : 4;
			return array(
				'columns'        => $columns,
				'columns_tablet' => min( 2, $columns ),
				'columns_mobile' => 1,
			) + $props;
		}
		$gap   = ElementorStyles::scalar( $settings['gap'] ?? null );
		$ratio = (string) ( $settings['aspect_ratio'] ?? '3:2' );
		return array(
			'columns'        => (int) ( $settings['columns'] ?? 4 ),
			'columns_tablet' => (int) ( $settings['columns_tablet'] ?? 2 ),
			'columns_mobile' => (int) ( $settings['columns_mobile'] ?? 1 ),
			'gap'            => '' !== $gap ? $gap : '10px',
			'gap_tablet'     => self::or_default( ElementorStyles::scalar( $settings['gap_tablet'] ?? null ), '10px' ),
			'gap_mobile'     => self::or_default( ElementorStyles::scalar( $settings['gap_mobile'] ?? null ), '10px' ),
			'aspect_ratio'   => str_replace( ':', '/', $ratio ),
		) + $props;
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
		$is_accordion = ElementorElements::type( $widget ) === 'accordion';
		return array(
			'items'  => $items,
			'nested' => $is_nested,
			'look'   => $is_accordion ? ElementorLook::accordion( $widget, $settings ) : array(),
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
			$look  = ElementorLook::testimonial( $settings );
			return array(
				'items'     => array( $item ),
				'look'      => $look['quote'],
				'text_look' => $look['text'],
			);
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
	 * @param string               $widget   Widget type.
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private function feature_props( string $widget, array $settings ): array {
		$icon  = $settings['selected_icon']['value'] ?? '';
		$icon  = is_string( $icon ) ? $icon : '';
		$image = (array) ( $settings['image'] ?? array() );
		$level = (int) ltrim( (string) ( $settings['title_size'] ?? 'h3' ), 'h' );
		$item  = array(
			'title'     => (string) ( $settings['title_text'] ?? '' ),
			'html'      => (string) ( $settings['description_text'] ?? '' ),
			'image_id'  => (int) ( $image['id'] ?? 0 ),
			'image_url' => (string) ( $image['url'] ?? '' ),
			'icon'      => $icon,
			'icon_svg'  => '' !== $icon ? $this->font_awesome()->svg( $icon ) : '',
			'link'      => (string) ( $settings['link']['url'] ?? '' ),
			'link_text' => '',
			'target'    => self::target( (array) ( $settings['link'] ?? array() ) ),
		);
		return array(
			'columns' => 1,
			'level'   => $level >= 1 && $level <= 6 ? $level : 3,
			'items'   => array( $item ),
			'look'    => ElementorLook::feature_box( $widget, $settings ),
		);
	}

	/**
	 * Icon of a button: its SVG, on which side and how far from the text.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private function button_icon( array $settings ): array {
		$icon = $settings['selected_icon']['value'] ?? '';
		$svg  = is_string( $icon ) && '' !== $icon ? $this->font_awesome()->svg( $icon ) : '';
		if ( '' === $svg ) {
			return array();
		}
		$gap = ElementorStyles::scalar( $settings['icon_indent'] ?? null );
		return array(
			'icon_svg'   => $svg,
			'icon_after' => in_array( $settings['icon_align'] ?? '', array( 'row-reverse', 'right' ), true ),
			'icon_gap'   => '' !== $gap ? $gap : '5px',
		);
	}

	/**
	 * Icon list: texts with their links, their icons and their look.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private function list_props( array $settings ): array {
		$items     = array();
		$links     = array();
		$icons     = array();
		$has_icons = false;
		foreach ( (array) ( $settings['icon_list'] ?? array() ) as $item ) {
			$item      = (array) $item;
			$items[]   = (string) ( $item['text'] ?? '' );
			$links[]   = array(
				'url'    => (string) ( $item['link']['url'] ?? '' ),
				'target' => self::target( (array) ( $item['link'] ?? array() ) ),
			);
			$icon      = $item['selected_icon']['value'] ?? $item['icon'] ?? '';
			$has_icons = $has_icons || ! in_array( $icon, array( '', array() ), true );
			// Uploaded SVG files (an array) have no icon to draw.
			$icons[] = is_string( $icon ) && '' !== $icon ? $this->font_awesome()->svg( $icon ) : '';
		}
		$align = ElementorLook::align( (string) ( $settings['icon_align'] ?? '' ) );
		return array(
			'items'     => $items,
			'links'     => $links,
			'marker'    => $has_icons ? 'bullet' : 'none',
			'icons'     => $icons,
			'icon_look' => ElementorLook::list_icons( $settings ),
			'inline'    => 'inline' === ( $settings['view'] ?? '' ),
			'gap'       => ElementorStyles::scalar( $settings['space_between'] ?? null ),
			'align'     => $align,
			// A line between items that stand side by side.
			'line'      => 'yes' === ( $settings['divider'] ?? '' ) ? self::or_default( (string) ( $settings['divider_color'] ?? '' ), '#dddddd' ) : '',
		);
	}

	/**
	 * Form definition for the JSON export: fields, labels, required flags, recipients.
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
			$network = (string) preg_replace( '/-(square|f|p|in|v|alt|circle)$/', '', $network );
			$network = match ( $network ) {
				'envelope'  => 'mail',
				'x-twitter' => 'x',
				default     => $network,
			};
			$url = (string) ( $item['link']['url'] ?? '' );
			if ( in_array( $network, self::SOCIAL_SERVICES, true ) ) {
				$links[] = array(
					'service' => $network,
					// Core shows no icon without an address; Elementor does.
					'url'     => '' !== $url ? $url : '#',
				);
			} else {
				$unknown[] = $network;
			}
		}
		return array(
			'links'   => $links,
			'unknown' => $unknown,
		) + ElementorLook::social( $settings );
	}

	/**
	 * Icon widget: the class, and for plain Font Awesome icons (no stacked or
	 * framed shape) the inline SVG with size, color and alignment.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private function icon_props( array $settings ): array {
		$selected = $settings['selected_icon']['value'] ?? $settings['icon'] ?? '';
		$icon     = is_string( $selected ) ? $selected : '';
		$view     = (string) ( $settings['view'] ?? 'default' );
		$is_plain = '' === $view || 'default' === $view;
		$svg      = $is_plain && '' !== $icon ? $this->font_awesome()->svg( $icon ) : '';
		if ( '' === $svg ) {
			return array( 'icon' => $icon );
		}
		$size  = ElementorStyles::scalar( $settings['size'] ?? null );
		$color = (string) ( $settings['primary_color'] ?? '' );
		return array(
			'icon'  => $icon,
			'svg'   => $svg,
			'size'  => '' !== $size ? $size : '50px',
			'color' => '' !== $color ? $color : (string) ( $this->kit_colors()['primary'] ?? '' ),
			'align' => (string) ( $settings['align'] ?? 'center' ),
			'url'   => (string) ( $settings['link']['url'] ?? '' ),
		);
	}

	/**
	 * Font Awesome from Elementor's own copy of the SVG fonts.
	 */
	private function font_awesome(): FontAwesomeFont {
		if ( null === $this->font_awesome ) {
			$root  = WP_PLUGIN_DIR . '/elementor/assets/lib/font-awesome/webfonts/';
			$files = array();
			foreach ( array(
				'solid'   => 'fa-solid-900.svg',
				'regular' => 'fa-regular-400.svg',
				'brands'  => 'fa-brands-400.svg',
			) as $style => $file ) {
				if ( is_readable( $root . $file ) ) {
					$files[ $style ] = $root . $file;
				}
			}
			$this->font_awesome = new FontAwesomeFont( $files );
		}
		return $this->font_awesome;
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
	 * Copies a kit typography preset into the element's typography fields.
	 * While a group is linked to a preset Elementor prints only the preset,
	 * so values the element kept from before the link are dropped.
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
		$fields = '/^' . preg_quote( $prefix, '/' ) . '_(font_family|font_size|font_weight|text_transform|font_style|text_decoration|line_height|letter_spacing|word_spacing)(_tablet|_mobile)?$/';
		foreach ( array_keys( $settings ) as $own ) {
			if ( preg_match( $fields, (string) $own ) ) {
				unset( $settings[ $own ] );
			}
		}
		foreach ( $preset as $field => $value ) {
			$is_field = str_starts_with( (string) $field, 'typography_' ) && 'typography_typography' !== $field;
			if ( ! $is_field ) {
				continue;
			}
			$target              = $prefix . substr( (string) $field, strlen( 'typography' ) );
			$settings[ $target ] = $value;
		}
		$settings[ $key ] = 'custom';
		return $settings;
	}

	/**
	 * Defaults of the widget types (kit colors and fonts), as switched on in Elementor's settings.
	 */
	private function defaults(): ElementorDefaults {
		$this->defaults ??= new ElementorDefaults(
			$this->kit_typography(),
			$this->kit_colors(),
			$this->kit_settings(),
			! get_option( 'elementor_disable_typography_schemes' ),
			! get_option( 'elementor_disable_color_schemes' )
		);
		return $this->defaults;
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
	 * Elementor's sections reach the header and footer; the theme adds no space.
	 *
	 * @param \WP_Post|null $post Page, or null for the site's value.
	 */
	public function content_padding( ?\WP_Post $post = null ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Interface.
		return array();
	}

	/**
	 * {@inheritDoc}
	 *
	 * Elementor headers are always on top.
	 *
	 * @param \ByeByeBuilder\Theme\ThemePart $part Header part.
	 */
	public function side_header( \ByeByeBuilder\Theme\ThemePart $part ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Interface.
		return array();
	}

	/**
	 * Heading sizes of the Hello theme.
	 */
	private const HELLO_HEADINGS = array(
		'h1' => '2.5rem',
		'h2' => '2rem',
		'h3' => '1.75rem',
		'h4' => '1.5rem',
		'h5' => '1.25rem',
		'h6' => '1rem',
	);

	/**
	 * {@inheritDoc}
	 *
	 * From the kit's Site Settings (global colors and fonts resolved).
	 */
	public function site_styles(): array {
		// The Hello theme's body text, where the kit sets none.
		$is_hello = 'hello-elementor' === get_template();
		$body     = $is_hello ? array(
			'color.text'            => '#333333',
			'typography.fontFamily' => '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, "Noto Sans", sans-serif',
			'typography.fontSize'   => '16px',
			'typography.lineHeight' => '1.5',
		) : array();
		$styles   = ElementorSiteStyles::from_kit( $this->resolve_globals( $this->kit_settings() ), $this->defaults()->widget_space(), $body );
		foreach ( $is_hello ? self::HELLO_HEADINGS : array() as $level => $size ) {
			$styles[ $level ] = ( $styles[ $level ] ?? array() ) + array(
				'typography.fontSize'      => $size,
				'typography.fontWeight'    => '500',
				'typography.lineHeight'    => '1.2',
				'typography.letterSpacing' => 'normal',
			);
		}
		return $styles;
	}

	/**
	 * {@inheritDoc}
	 *
	 * Site Settings custom CSS is an Elementor Pro feature: ByeByeBuilder Pro
	 * adds it through the filter.
	 */
	public function site_css(): array {
		/**
		 * Filters the Elementor site-wide custom CSS carried over with the theme CSS.
		 *
		 * @param array<int, string> $css CSS strings.
		 */
		return array_values( array_filter( array_map( 'strval', (array) apply_filters( 'byebyebuilder_elementor_site_css', array() ) ) ) );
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
	 * {@inheritDoc}
	 *
	 * @param array<int, int> $post_ids Post IDs.
	 */
	public function fonts( array $post_ids ): FontUsage {
		$usage  = new FontUsage();
		$kit_id = (int) get_option( 'elementor_active_kit', 0 );
		ElementorFonts::collect( $this->kit_settings(), $usage );
		foreach ( array( '_elementor_global_classes', '_elementor_global_variables' ) as $key ) {
			$raw  = $kit_id > 0 ? get_post_meta( $kit_id, $key, true ) : '';
			$data = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
			if ( is_array( $data ) ) {
				ElementorFonts::collect( $data, $usage );
			}
		}
		foreach ( TemplatePosts::with( $this->template_post_types(), $post_ids ) as $post_id ) {
			try {
				ElementorFonts::collect( self::decode( get_post_meta( $post_id, '_elementor_data', true ) ), $usage );
			} catch ( ParseException $error ) {
				// Reported when the post itself is converted.
				continue;
			}
		}
		return $usage;
	}

	/**
	 * {@inheritDoc}
	 */
	public function local_fonts(): array {
		return ElementorFonts::local();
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
	 * Page-level settings.
	 *
	 * @param \WP_Post $post Post.
	 * @return array<string, mixed>
	 */
	private function page_settings( \WP_Post $post ): array {
		$settings = (array) get_post_meta( $post->ID, '_elementor_page_settings', true );
		$page     = array(
			'template' => (string) get_post_meta( $post->ID, '_wp_page_template', true ),
		);
		// Without a template of its own the page takes the one set for the whole site.
		$has_template = ! in_array( $page['template'], array( '', 'default' ), true );
		if ( ! $has_template ) {
			$page['template'] = (string) ( $this->kit_settings()['default_page_template'] ?? '' );
		}
		// Canvas and Full Width print the content without title or featured image.
		$is_bare    = in_array( $page['template'], array( 'elementor_canvas', 'elementor_header_footer' ), true );
		$hides_name = 'yes' === ( $settings['hide_title'] ?? '' );
		if ( $hides_name || $is_bare ) {
			$page['hide_title'] = true;
		}
		if ( $is_bare ) {
			$page['hide_featured_image'] = true;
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
		 * Pro adds the Elementor Pro page custom CSS here.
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
	 * Spec list checked with `inventory elementor --discover` on Elementor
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
		 * Pro feature, so ByeByeBuilder Pro supplies them.
		 *
		 * @param array<int, \ByeByeBuilder\Theme\ThemePart> $parts Parts.
		 */
		$parts = (array) apply_filters( 'byebyebuilder_elementor_theme_parts', array() );
		return array_merge( $parts, $this->hello_parts( $parts ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ThemePart $part Part.
	 */
	public function part_document( ThemePart $part ): ?Document {
		$is_hello = in_array( $part->id, array( HelloTheme::HEADER_ID, HelloTheme::FOOTER_ID ), true );
		if ( ! $is_hello ) {
			return null;
		}
		return new Document( 0, $this->id(), '', $this->nodes( $this->hello_elements( $part->role ), '' ) );
	}

	/**
	 * Header and footer of the Hello Elementor theme, for the whole site.
	 * Theme Builder parts with conditions of their own take their place there.
	 *
	 * @param array<int, mixed> $builder_parts Theme Builder parts.
	 * @return array<int, ThemePart>
	 */
	private function hello_parts( array $builder_parts ): array {
		if ( HelloTheme::TEMPLATE !== get_template() ) {
			return array();
		}
		$roles = array();
		foreach ( $builder_parts as $part ) {
			if ( $part instanceof ThemePart ) {
				$roles[] = $part->role;
			}
		}
		$titles = array(
			ThemePart::HEADER => __( 'Header (Hello Elementor)', 'byebyebuilder-builder-to-blocks-migrator' ),
			ThemePart::FOOTER => __( 'Footer (Hello Elementor)', 'byebyebuilder-builder-to-blocks-migrator' ),
		);
		$ids    = array(
			ThemePart::HEADER => HelloTheme::HEADER_ID,
			ThemePart::FOOTER => HelloTheme::FOOTER_ID,
		);
		$parts  = array();
		foreach ( $ids as $role => $id ) {
			$is_converted = in_array( $role, $roles, true );
			// Theme Builder parts that are not converted (no ByeByeBuilder Pro) still hide Hello's own.
			$is_hidden = ! $is_converted && self::theme_builder_covers( $role );
			if ( $is_hidden || array() === $this->hello_elements( $role ) ) {
				continue;
			}
			$conditions = array_merge( array( new Condition( true, 'site', 'Hello Elementor ' . $role ) ), $this->canvas_excludes() );
			$parts[]    = new ThemePart( $id, $this->id(), $role, $titles[ $role ], $conditions, -1 );
		}
		return $parts;
	}

	/**
	 * Posts on Elementor's Canvas page template: they show no header or footer.
	 * Posts built with Elementor without a template of their own are on it
	 * too when the site's default page layout is Canvas (see page_settings()).
	 *
	 * @return array<int, Condition>
	 */
	private function canvas_excludes(): array {
		$own        = array(
			'key'   => '_wp_page_template',
			'value' => 'elementor_canvas',
		);
		$is_default = 'elementor_canvas' === (string) ( $this->kit_settings()['default_page_template'] ?? '' );
		$inherited  = array(
			'relation' => 'AND',
			array(
				'key'   => '_elementor_edit_mode',
				'value' => 'builder',
			),
			array(
				'relation' => 'OR',
				array(
					'key'     => '_wp_page_template',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_wp_page_template',
					'value'   => array( '', 'default' ),
					'compare' => 'IN',
				),
			),
		);
		$ids        = get_posts(
			array(
				'post_type'      => 'any',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One lookup per theme conversion.
				'meta_query'     => $is_default ? array(
					'relation' => 'OR',
					$own,
					$inherited,
				) : array( $own ),
			)
		);
		$conditions = array();
		foreach ( $ids as $id ) {
			$type         = (string) get_post_type( (int) $id );
			$conditions[] = ConditionMapper::resolve( new Condition( false, 'singular:' . $type . ':' . $id, 'exclude/singular/' . $type . '/' . $id ) );
		}
		return $conditions;
	}

	/**
	 * Elements of Hello's header or footer.
	 *
	 * @param string $role Header or footer.
	 * @return array<int, array<string, mixed>>
	 */
	private function hello_elements( string $role ): array {
		$location  = ThemePart::HEADER === $role ? 'menu-1' : 'menu-2';
		$locations = get_nav_menu_locations();
		$menu      = wp_get_nav_menu_object( (int) ( $locations[ $location ] ?? 0 ) );
		$has_items = $menu instanceof \WP_Term && $menu->count > 0;
		$site      = array(
			'has_logo' => has_custom_logo(),
			'name'     => (string) get_bloginfo( 'name' ),
			'tagline'  => (string) get_bloginfo( 'description' ),
			'menu'     => $has_items ? $menu->term_id : 0,
			'dynamic'  => self::hello_header_footer_is_on(),
		);
		return HelloTheme::elements( $role, $this->kit_settings(), $site );
	}

	/**
	 * Whether Hello's Header & Footer feature (an Elementor experiment) is on.
	 */
	private static function hello_header_footer_is_on(): bool {
		$experiments = class_exists( '\Elementor\Plugin' ) ? ( \Elementor\Plugin::$instance->experiments ?? null ) : null;
		$can_ask     = is_object( $experiments ) && method_exists( $experiments, 'is_feature_active' );
		if ( $can_ask ) {
			return (bool) $experiments->is_feature_active( 'hello-theme-header-footer' );
		}
		return 'inactive' !== get_option( 'elementor_experiment-hello-theme-header-footer', 'default' );
	}

	/**
	 * Whether an Elementor Pro Theme Builder template shows on the whole site at this location.
	 *
	 * @param string $location Header or footer.
	 */
	private static function theme_builder_covers( string $location ): bool {
		$conditions = (array) get_option( 'elementor_pro_theme_builder_conditions', array() );
		foreach ( (array) ( $conditions[ $location ] ?? array() ) as $template_conditions ) {
			if ( in_array( 'include/general', (array) $template_conditions, true ) ) {
				return true;
			}
		}
		return false;
	}
}
