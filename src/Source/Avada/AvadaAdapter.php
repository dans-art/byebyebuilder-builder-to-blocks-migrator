<?php
/**
 * Avada (Fusion Builder) source adapter (§4).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

use ByeByeBuilder\Cleanup\Inventory;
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
	/**
	 * Elements whose `id` attribute holds content (the video ID), not an element ID.
	 */
	private const ID_IS_CONTENT = array( 'fusion_youtube', 'fusion_vimeo' );

	/**
	 * Social networks core/social-link knows (Avada attribute names).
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
	 * Global value resolver (lazy).
	 *
	 * @var AvadaGlobals|null
	 */
	private ?AvadaGlobals $globals = null;

	/**
	 * Custom icon set resolver (lazy).
	 *
	 * @var AvadaIcons|null
	 */
	private ?AvadaIcons $icons = null;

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
		$this->globals = $this->globals ?? new AvadaGlobals();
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
	 * {@inheritDoc}
	 *
	 * Runs the node's own shortcode with the post set up as the global post.
	 *
	 * @param Node     $node    Node.
	 * @param \WP_Post $subject Post.
	 */
	public function render_fallback( Node $node, \WP_Post $subject ): string {
		$shortcode = (string) ( $node->raw['raw'] ?? '' );
		if ( '' === trim( $shortcode ) ) {
			return '';
		}
		return AvadaRuntime::without_lazy_loading( static fn(): string => self::with_global_post( $subject, static fn(): string => (string) do_shortcode( $shortcode ) ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * The builder shortcodes of post_content, run in post context (§10).
	 *
	 * @param \WP_Post $post Post.
	 */
	public function freeze( \WP_Post $post ): string {
		if ( ! $this->is_available() ) {
			return '';
		}
		$content = (string) $post->post_content;
		return AvadaRuntime::without_lazy_loading( static fn(): string => self::with_global_post( $post, static fn(): string => (string) do_shortcode( $content ) ) );
	}

	/**
	 * Runs a callback with $subject as the global post, then restores it.
	 *
	 * @param \WP_Post $subject  Post.
	 * @param \Closure $callback Callback returning HTML.
	 */
	public static function with_global_post( \WP_Post $subject, \Closure $callback ): string {
		global $post;
		$previous = $post;
		$post     = $subject; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Builder output reads the global post.
		setup_postdata( $subject );
		try {
			return (string) $callback();
		} finally {
			$post = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the global post.
			if ( $previous instanceof \WP_Post ) {
				setup_postdata( $previous );
			}
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function edit_mode_meta(): array {
		return array( 'fusion_builder_status' => 'off' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $key Meta key.
	 */
	public function owns_meta( string $key ): bool {
		foreach ( array( 'fusion_', '_fusion', 'avada_', 'pyre_', 'sbg_selected_sidebar' ) as $prefix ) {
			if ( str_starts_with( $key, $prefix ) ) {
				return true;
			}
		}
		return false;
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
		$item                            = self::resolve_site_data( $item );
		$tag                             = (string) $item['tag'];
		$atts                            = (array) $item['atts'];
		$type                            = AvadaElements::type( $tag );
		$source                          = new SourceInfo( 'avada', $tag, 'avada-' . $path, $this->version );
		$styles                          = AvadaStyles::styles( $atts, $this->globals ?? new AvadaGlobals() );
		$vis                             = AvadaStyles::visibility( $atts );
		[ $is_published, $publish_note ] = AvadaStyles::publish_state( $atts, time() );
		if ( ! $is_published ) {
			$vis = new Visibility( false, false, false );
		}
		$props = $this->props( $type, $tag, $atts, $item );
		$this->user_attributes( $tag, $atts, $props, $styles );

		$is_separator = 'divider' === $type && 'fusion_separator' === $tag;
		$is_spacer    = $is_separator && $this->is_spacer( $atts );
		if ( $is_spacer ) {
			$type = 'spacer';
		}
		$has_dynamic = '' !== trim( (string) ( $atts['dynamic_params'] ?? '' ) );
		$is_layout   = in_array( $type, array( 'container', 'columns', 'column' ), true );
		if ( $has_dynamic && ! $is_layout ) {
			$props['element_type'] = $type;
			$type                  = 'dynamic';
		}
		if ( in_array( $tag, AvadaElements::NEEDS_JS, true ) ) {
			$props['needs_js'] = true;
		}
		$is_unmapped   = 'unknown' === $type;
		$needs_bbb_pro = $is_unmapped && in_array( $tag, AvadaElements::PRO_CONVERTED, true );
		if ( $needs_bbb_pro ) {
			$props['needs_bbb_pro'] = true;
		}
		$children = $is_layout ? $this->nodes( (array) $item['children'], $path ) : array();
		$node     = new Node( $type, $source, $props, $styles, $vis, $children, $item, $path );
		if ( $has_dynamic ) {
			$node->add_note( $is_layout ? 'dynamic setting dropped' : 'dynamic content frozen' );
		}
		if ( '' !== $publish_note ) {
			$node->add_note( $publish_note );
		}
		$prop_note = (string) ( $props['note'] ?? '' );
		if ( '' !== $prop_note ) {
			$node->add_note( $prop_note );
		}
		$logics     = json_decode( (string) base64_decode( (string) ( $atts['render_logics'] ?? '' ), true ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Avada stores rendering logics base64-encoded.
		$has_logics = is_array( $logics ) && array() !== $logics;
		if ( $has_logics ) {
			$node->add_note( 'rendering logics (display conditions) dropped' );
		}
		return $node;
	}

	/**
	 * Icon: class, and for custom icon sets the inline SVG with size, color and alignment.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, mixed>
	 */
	private function icon_props( array $atts ): array {
		$icon          = (string) ( $atts['icon'] ?? '' );
		$this->icons ??= new AvadaIcons();
		$svg           = $this->icons->svg( $icon );
		if ( '' === $svg ) {
			return array( 'icon' => $icon );
		}
		$globals  = $this->globals ?? new AvadaGlobals();
		$defaults = $globals->icon_defaults();
		$size     = (int) ( $atts['size'] ?? 0 );
		$color    = $globals->resolve( (string) ( $atts['iconcolor'] ?? '' ) );
		return array(
			'icon'  => $icon,
			'svg'   => $svg,
			'size'  => ( $size > 0 ? $size : $defaults['size'] ) . 'px',
			'color' => '' !== $color ? $color : $defaults['color'],
			'align' => (string) ( $atts['alignment'] ?? '' ),
		);
	}

	/**
	 * Column width on tablet ('medium') or phone ('small'): the column's own
	 * type_medium / type_small, else the global default (full width unless set
	 * to inherit the desktop width).
	 *
	 * @param array<string, string> $atts    Column attributes.
	 * @param string                $size    medium or small.
	 * @param string                $desktop Desktop width (percent).
	 */
	private function viewport_width( array $atts, string $size, string $desktop ): string {
		$fraction = trim( (string) ( $atts[ 'type_' . $size ] ?? '' ) );
		if ( '' === $fraction ) {
			$fraction = ( $this->globals ?? new AvadaGlobals() )->column_width( $size );
		}
		if ( 'inherit_from_large' === $fraction ) {
			return $desktop;
		}
		return self::fraction_to_percent( $fraction );
	}

	/**
	 * Separators with no line act as spacers.
	 *
	 * @param array<string, string> $atts Attributes.
	 */
	private function is_spacer( array $atts ): bool {
		$style = self::separator_style( $atts );
		return '' === $style || 'none' === $style;
	}

	/**
	 * Separator style; unset or default follows Global Options → Separator.
	 *
	 * @param array<string, string> $atts Attributes.
	 */
	private static function separator_style( array $atts ): string {
		$style      = (string) ( $atts['style_type'] ?? '' );
		$is_default = in_array( $style, array( '', 'default' ), true );
		if ( ! $is_default ) {
			return $style;
		}
		return (string) ( ( (array) get_option( 'fusion_options', array() ) )['separator_style_type'] ?? '' );
	}

	/**
	 * User-entered class and ID, plus element custom CSS.
	 *
	 * @param string                $tag    Shortcode tag.
	 * @param array<string, string> $atts   Attributes.
	 * @param array<string, mixed>  $props  Props (by reference).
	 * @param StyleSet              $styles Styles.
	 */
	private function user_attributes( string $tag, array $atts, array &$props, StyleSet $styles ): void {
		$class    = trim( (string) ( $atts['class'] ?? '' ) );
		$is_video = in_array( $tag, self::ID_IS_CONTENT, true );
		$id       = $is_video ? '' : trim( (string) ( $atts['id'] ?? '' ) );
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
	 * Normalized content values per IR type (the contract mappers read).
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
				return $this->container_props( $atts );
			case 'column':
				$width = self::fraction_to_percent( (string) ( $atts['type'] ?? $atts['layout'] ?? '1_1' ) );
				return array(
					'width'        => $width,
					'valign'       => self::flex_to_valign( (string) ( $atts['align_self'] ?? '' ) ),
					'tablet_width' => $this->viewport_width( $atts, 'medium', $width ),
					'mobile_width' => $this->viewport_width( $atts, 'small', $width ),
				);
			case 'heading':
				$has_link = 'on' === ( $atts['title_link'] ?? '' );
				return array(
					'text'   => trim( $inner ),
					'level'  => max( 1, min( 6, (int) ( $atts['size'] ?? 1 ) ) ),
					'link'   => $has_link ? (string) ( $atts['link_url'] ?? '' ) : '',
					'target' => (string) ( $atts['link_target'] ?? '' ),
				);
			case 'text':
				// Avada keeps its 20px paragraph margin after the last paragraph unless the
				// element sets its own bottom margin (fusion-text-no-margin).
				$has_margin = '' !== trim( (string) ( $atts['margin_bottom'] ?? '' ) );
				return array(
					'html'            => $inner,
					'trailing_margin' => $has_margin ? '' : '20px',
				);
			case 'image':
				return $this->image_props( $atts, $inner );
			case 'button':
				return array(
					'text'   => trim( wp_strip_all_tags( $inner ) ),
					'url'    => (string) ( $atts['link'] ?? '' ),
					'target' => (string) ( $atts['target'] ?? '' ),
					'align'  => (string) ( $atts['alignment'] ?? '' ),
				);
			case 'icon':
				return $this->icon_props( $atts );
			case 'list':
				return array( 'items' => $this->child_htmls( $children ) );
			case 'spacer':
			case 'divider':
				return $this->separator_props( $atts );
			case 'video':
				return $this->video_props( $tag, $atts, $inner );
			case 'gallery':
				return array(
					'columns'      => (int) ( $atts['columns'] ?? 0 ),
					'images'       => $this->gallery_images( $children ),
					'aspect_ratio' => self::aspect_ratio( (string) ( $atts['aspect_ratio'] ?? '' ), (string) ( $atts['custom_aspect_ratio'] ?? '' ) ),
				);
			case 'tabs':
			case 'accordion':
				return array( 'items' => $this->child_items( $children ) );
			case 'quote':
				return array( 'items' => $this->testimonials( $children ) );
			case 'feature_box':
				return array(
					'columns' => (int) ( $atts['columns'] ?? 1 ),
					'level'   => max( 1, min( 6, (int) ( $atts['heading_size'] ?? 2 ) ) ),
					'items'   => $this->content_boxes( $children ),
				);
			case 'table':
				return array( 'html' => $inner );
			case 'alert':
				return array(
					'html' => trim( $inner ),
					'kind' => (string) ( $atts['type'] ?? 'general' ),
				);
			case 'social_links':
				return $this->social_props( $atts );
			case 'post_grid':
				return $this->blog_props( $atts );
			case 'theme_element':
				return AvadaTheme::props( $tag, $atts );
			case 'raw_html':
				if ( 'fusion_openstreetmap' === $tag ) {
					return AvadaMaps::openstreetmap( $atts, $children );
				}
				return array( 'html' => self::maybe_base64( $inner ) );
			case 'global':
				return array( 'ref' => (int) ( $atts['id'] ?? 0 ) );
			case 'form':
				$form_id = (int) ( $atts['form_post_id'] ?? 0 );
				return array(
					'form_id' => $form_id,
					'label'   => $form_id > 0 ? html_entity_decode( get_the_title( $form_id ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '',
				);
			default:
				return array( 'html' => $inner );
		}
	}

	/**
	 * Dynamic data that is the same on every page of the site (site URL,
	 * title, tagline) is written into the element, so it converts like a
	 * static one; other dynamic data stays (the element is frozen).
	 *
	 * @param array<string, mixed> $item Tree node.
	 * @return array<string, mixed>
	 */
	private static function resolve_site_data( array $item ): array {
		$encoded = trim( (string) ( $item['atts']['dynamic_params'] ?? '' ) );
		$params  = '' !== $encoded ? json_decode( (string) base64_decode( $encoded, true ), true ) : null; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Avada stores dynamic data base64-encoded.
		if ( ! is_array( $params ) ) {
			return $item;
		}
		$values = array(
			'site_url'     => home_url( '/' ),
			'site_title'   => (string) get_bloginfo( 'name' ),
			'site_tagline' => (string) get_bloginfo( 'description' ),
		);
		$left   = array();
		foreach ( $params as $param => $setting ) {
			$source    = is_array( $setting ) ? (string) ( $setting['data'] ?? '' ) : '';
			$is_static = isset( $values[ $source ] );
			if ( ! $is_static ) {
				$left[ $param ] = $setting;
				continue;
			}
			$value      = (string) ( $setting['before'] ?? '' ) . $values[ $source ] . (string) ( $setting['after'] ?? '' );
			$is_content = 'element_content' === $param;
			if ( $is_content ) {
				$item['inner'] = esc_html( $value );
				continue;
			}
			$item['atts'][ (string) $param ] = $value;
		}
		$item['atts']['dynamic_params'] = array() === $left ? '' : base64_encode( (string) wp_json_encode( $left ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Avada's format.
		return $item;
	}

	/**
	 * Avada image aspect ratio ('1-1', '16-9', custom: height in % of the
	 * width) → CSS aspect ratio ('1', '16/9'); '' for none.
	 *
	 * @param string $ratio  Avada aspect_ratio.
	 * @param string $custom Avada custom_aspect_ratio.
	 */
	private static function aspect_ratio( string $ratio, string $custom ): string {
		$is_pair = (bool) preg_match( '/^(\d+)-(\d+)$/', $ratio, $found );
		if ( $is_pair ) {
			return $found[1] === $found[2] ? '1' : $found[1] . '/' . $found[2];
		}
		$is_custom = 'custom' === $ratio && is_numeric( $custom ) && (float) $custom > 0;
		if ( ! $is_custom ) {
			return '';
		}
		$share = round( 100 / (float) $custom, 3 );
		return 1.0 === $share ? '1' : (string) $share;
	}

	/**
	 * Container layout.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, mixed>
	 */
	private function container_props( array $atts ): array {
		// type="flex" only makes the row inside lay out its columns with flexbox (core/columns
		// does that); the container itself stacks its rows at full width, like a plain group.
		return array(
			'label'      => (string) ( $atts['admin_label'] ?? '' ),
			'full_width' => 'yes' === ( $atts['hundred_percent'] ?? '' ),
			'layout'     => 'legacy',
			'tag'        => (string) ( $atts['container_tag'] ?? 'div' ),
			'valign'     => self::container_valign( $atts ),
		);
	}

	/**
	 * Vertical placement of a container's content when it is taller than the
	 * content: the row's align_content, else (stretch) the columns' flex_align_items.
	 *
	 * @param array<string, string> $atts Attributes.
	 */
	private static function container_valign( array $atts ): string {
		$content = self::flex_to_valign( (string) ( $atts['align_content'] ?? '' ) );
		return '' !== $content ? $content : self::flex_to_valign( (string) ( $atts['flex_align_items'] ?? '' ) );
	}

	/**
	 * Image source, size and link.
	 *
	 * @param array<string, string> $atts  Attributes.
	 * @param string                $inner Inner content (the image URL).
	 * @return array<string, mixed>
	 */
	private function image_props( array $atts, string $inner ): array {
		[ $id, $size ] = array_pad( explode( '|', (string) ( $atts['image_id'] ?? '' ) ), 2, '' );
		$lightbox      = 'yes' === ( $atts['lightbox'] ?? '' );
		return array(
			'id'        => (int) $id,
			'size'      => $size,
			'url'       => trim( wp_strip_all_tags( $inner ) ),
			'alt'       => (string) ( $atts['alt'] ?? '' ),
			'caption'   => (string) ( $atts['caption_text'] ?? '' ),
			'link'      => $lightbox ? 'media' : (string) ( $atts['link'] ?? '' ),
			'target'    => (string) ( $atts['linktarget'] ?? '' ),
			'align'     => (string) ( $atts['align'] ?? '' ),
			'max_width' => (string) ( $atts['max_width'] ?? '' ),
		);
	}

	/**
	 * Separator/spacer height and look.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, mixed>
	 */
	private function separator_props( array $atts ): array {
		$top    = (string) ( $atts['top_margin'] ?? '' );
		$bottom = (string) ( $atts['bottom_margin'] ?? '' );
		$height = '' !== $top ? $top : $bottom;
		$color  = (string) ( $atts['sep_color'] ?? $atts['backgroundcolor'] ?? '' );
		return array(
			'height' => '' !== $height ? self::with_unit( $height ) : '',
			'color'  => ( $this->globals ?? new AvadaGlobals() )->resolve( $color ),
			'style'  => self::separator_style( $atts ),
		);
	}

	/**
	 * Blog query and display options.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, mixed>
	 */
	private function blog_props( array $atts ): array {
		$query   = array_intersect_key( $atts, array_flip( array( 'number_posts', 'cat_slug', 'exclude_cats', 'tag_slug', 'exclude_tags', 'offset', 'orderby', 'order', 'post_type' ) ) );
		$excerpt = (string) ( $atts['excerpt'] ?? '' );
		return array(
			'query'   => array_filter( $query, static fn( string $value ): bool => '' !== $value && '0' !== $value ),
			'columns' => (int) ( $atts['blog_grid_columns'] ?? 1 ),
			'layout'  => (string) ( $atts['layout'] ?? '' ),
			'image'   => 'no' !== ( $atts['thumbnail'] ?? 'yes' ),
			'title'   => 'no' !== ( $atts['title'] ?? 'yes' ),
			'excerpt' => ! in_array( $excerpt, array( 'hide', 'no' ), true ),
		);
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
		$hosts = array(
			'fusion_youtube' => 'youtube',
			'fusion_vimeo'   => 'vimeo',
		);
		$host  = $hosts[ $tag ] ?? null;
		if ( null !== $host ) {
			return array(
				'host' => $host,
				'url'  => self::video_url( $host, trim( (string) ( $atts['id'] ?? '' ) ) ),
			);
		}
		$src = (string) ( $atts['video'] ?? $atts['video_webm'] ?? trim( $inner ) );
		return array(
			'host' => '' !== $src ? 'self' : '',
			'url'  => $src,
		);
	}

	/**
	 * Full watch URL from an Avada video ID or URL.
	 *
	 * @param string $host youtube or vimeo.
	 * @param string $id   ID or URL.
	 */
	private static function video_url( string $host, string $id ): string {
		$is_url = str_starts_with( $id, 'http' );
		if ( $is_url || '' === $id ) {
			return $id;
		}
		return 'youtube' === $host ? 'https://www.youtube.com/watch?v=' . $id : 'https://vimeo.com/' . $id;
	}

	/**
	 * Social networks used by fusion_social_links.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, mixed>
	 */
	private function social_props( array $atts ): array {
		$links   = array();
		$unknown = array();
		foreach ( $atts as $key => $value ) {
			$value      = trim( $value );
			$has_value  = '' !== $value;
			$is_network = in_array( $key, self::SOCIAL_NETWORKS, true );
			$is_custom  = str_starts_with( $key, 'custom_' ) && ! str_contains( $key, 'color' );
			$is_phone   = 'phone' === $key;
			if ( $has_value && $is_network ) {
				$links[] = self::social_link( $key, $value );
			}
			$is_unmapped = $is_custom || $is_phone;
			if ( $has_value && $is_unmapped ) {
				$unknown[] = $key;
			}
		}
		return array(
			'links'   => $links,
			'unknown' => $unknown,
		);
	}

	/**
	 * One social link; e-mail addresses get mailto:.
	 *
	 * @param string $network Avada network key.
	 * @param string $value   URL or address.
	 * @return array{service: string, url: string}
	 */
	private static function social_link( string $network, string $value ): array {
		$is_mail = in_array( $network, array( 'email', 'mail' ), true );
		if ( ! $is_mail ) {
			return array(
				'service' => $network,
				'url'     => $value,
			);
		}
		$has_scheme = str_starts_with( $value, 'mailto:' );
		return array(
			'service' => 'mail',
			'url'     => $has_scheme ? $value : 'mailto:' . $value,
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
	 * Inner HTML of child elements (list items).
	 *
	 * @param array<int, array<string, mixed>> $children Tree children.
	 * @return array<int, string>
	 */
	private function child_htmls( array $children ): array {
		return array_map( static fn( array $child ): string => trim( (string) ( $child['inner'] ?? '' ) ), $this->child_elements( $children ) );
	}

	/**
	 * Title + content of child items (tabs, toggles).
	 *
	 * @param array<int, array<string, mixed>> $children Tree children.
	 * @return array<int, array<string, mixed>>
	 */
	private function child_items( array $children ): array {
		$items = array();
		foreach ( $this->child_elements( $children ) as $child ) {
			$items[] = array(
				'title' => (string) ( $child['atts']['title'] ?? $child['atts']['name'] ?? '' ),
				'html'  => (string) ( $child['inner'] ?? '' ),
				'open'  => 'yes' === ( $child['atts']['open'] ?? '' ),
			);
		}
		return $items;
	}

	/**
	 * Testimonials: text and citation (name, company).
	 *
	 * @param array<int, array<string, mixed>> $children Tree children.
	 * @return array<int, array<string, string>>
	 */
	private function testimonials( array $children ): array {
		$items = array();
		foreach ( $this->child_elements( $children ) as $child ) {
			$atts    = (array) $child['atts'];
			$parts   = array_filter( array( (string) ( $atts['name'] ?? '' ), (string) ( $atts['company'] ?? '' ) ) );
			$items[] = array(
				'html' => (string) ( $child['inner'] ?? '' ),
				'cite' => implode( ', ', $parts ),
			);
		}
		return $items;
	}

	/**
	 * Content boxes: title, text, image, link.
	 *
	 * @param array<int, array<string, mixed>> $children Tree children.
	 * @return array<int, array<string, mixed>>
	 */
	private function content_boxes( array $children ): array {
		$items = array();
		foreach ( $this->child_elements( $children ) as $child ) {
			$atts         = (array) $child['atts'];
			[ $image_id ] = explode( '|', (string) ( $atts['image_id'] ?? '' ) );
			$link         = (string) ( $atts['link'] ?? '' );
			$items[]      = array(
				'title'     => (string) ( $atts['title'] ?? '' ),
				'html'      => (string) ( $child['inner'] ?? '' ),
				'image_id'  => (int) $image_id,
				'image_url' => (string) ( $atts['image'] ?? '' ),
				'icon'      => (string) ( $atts['icon'] ?? '' ),
				'link'      => $link,
				'link_text' => '' !== $link ? (string) ( $atts['linktext'] ?? '' ) : '',
				'target'    => (string) ( $atts['linktarget'] ?? '' ),
			);
		}
		return $items;
	}

	/**
	 * Gallery images.
	 *
	 * @param array<int, array<string, mixed>> $children Tree children.
	 * @return array<int, array<string, mixed>>
	 */
	private function gallery_images( array $children ): array {
		$images = array();
		foreach ( $this->child_elements( $children ) as $child ) {
			$atts = (array) $child['atts'];
			// The size saved with the image (often "medium") is only the picker's choice: Avada's gallery
			// fills its column and loads a fitting file (sizes="auto"), so the large size matches best.
			$id       = (int) explode( '|', (string) ( $atts['image_id'] ?? '' ) )[0];
			$images[] = array(
				'id'     => $id,
				'size'   => 'large',
				'url'    => (string) ( $atts['image'] ?? '' ),
				'alt'    => (string) ( $atts['alt'] ?? '' ),
				'link'   => (string) ( $atts['link'] ?? '' ),
				'target' => (string) ( $atts['linktarget'] ?? '' ),
			);
		}
		return $images;
	}

	/**
	 * Flex alignment → core vertical alignment (top, center, bottom).
	 *
	 * @param string $value Avada align value.
	 */
	private static function flex_to_valign( string $value ): string {
		return match ( $value ) {
			'flex-start' => 'top',
			'center'     => 'center',
			'flex-end'   => 'bottom',
			default      => '',
		};
	}

	/**
	 * Adds px to unitless numbers.
	 *
	 * @param string $value Value.
	 */
	private static function with_unit( string $value ): string {
		$value       = trim( $value );
		$is_unitless = (bool) preg_match( '/^-?\d+(\.\d+)?$/', $value );
		return $is_unitless ? $value . 'px' : $value;
	}

	/**
	 * Whether Avada shows no page title: the title bar is off or hidden, or
	 * its text is off. The page's options win over Global Options unless set
	 * to default.
	 *
	 * @param array<string, mixed> $options Page options (_fusion).
	 * @param array<string, mixed> $site  Global Options (fusion_options).
	 */
	public static function hides_title( array $options, array $site ): bool {
		$title_bar   = (string) ( $options['page_title_bar'] ?? '' );
		$bar_default = in_array( $title_bar, array( '', 'default' ), true );
		$title_bar   = $bar_default ? (string) ( $site['page_title_bar'] ?? '' ) : $title_bar;
		$text        = (string) ( $options['page_title_bar_text'] ?? '' );
		$text_global = in_array( $text, array( '', 'default' ), true );
		$site_text   = (string) ( $site['page_title_bar_text'] ?? '1' );
		$text_on     = $text_global ? ! in_array( $site_text, array( '0', '' ), true ) : 'no' !== $text;
		$bar_off     = in_array( $title_bar, array( 'no', 'hide' ), true );
		return $bar_off || ! $text_on;
	}

	/**
	 * Page-level settings (D24).
	 *
	 * @param \WP_Post $post Post.
	 * @return array<string, mixed>
	 */
	private function page_settings( \WP_Post $post ): array {
		$options  = (array) get_post_meta( $post->ID, '_fusion', true );
		$template = (string) get_post_meta( $post->ID, '_wp_page_template', true );
		$css      = (string) get_post_meta( $post->ID, '_fusion_builder_custom_css', true );
		$settings = array(
			'template'   => $template,
			'custom_css' => trim( $css ),
		);
		if ( self::hides_title( $options, (array) get_option( 'fusion_options', array() ) ) ) {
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

	/**
	 * {@inheritDoc}
	 *
	 * Spec list (§4) checked with `inventory avada --discover` on Avada 7.17
	 * (adds awb_critical_css, fusion_tb_category and fusionredux).
	 */
	public function inventory(): Inventory {
		return new Inventory(
			'avada',
			array(
				Inventory::POST_META  => array( 'prefixes' => array( '_fusion', 'fusion_', 'avada_', '_avada', 'awb_', '_awb', 'pyre_', 'sbg_selected_sidebar' ) ),
				Inventory::OPTIONS    => array( 'prefixes' => array( 'fusion_', 'fusion-', '_fusion', 'avada_', 'avada-', '_avada', 'awb_', '_awb' ) ),
				Inventory::USER_META  => array( 'prefixes' => array( 'fusion_', '_fusion', 'avada_', '_avada', 'awb_', '_awb' ) ),
				Inventory::CRON       => array( 'prefixes' => array( 'fusion_', 'avada_', 'awb_' ) ),
				Inventory::POST_TYPES => array( 'exact' => array( 'fusion_template', 'fusion_element', 'fusion_tb_layout', 'fusion_tb_section', 'fusion_form', 'awb_off_canvas', 'slide', 'fusion_icons' ) ),
				Inventory::TAXONOMIES => array( 'exact' => array( 'element_category', 'template_category', 'slide-page', 'fusion_tb_category' ) ),
				Inventory::TABLES     => array( 'exact' => array( 'fusion_forms', 'fusion_form_submissions', 'fusion_form_entries', 'fusion_form_fields', 'awb_critical_css' ) ),
				Inventory::FILES      => array( 'exact' => array( 'fusion-styles', 'fusion-scripts', 'fusion-icons', 'fusion-gfonts', 'fusionredux' ) ),
			),
			array(
				Inventory::POST_META  => array( 'fusion', 'avada', 'awb', 'pyre', 'sbg_' ),
				Inventory::OPTIONS    => array( 'fusion', 'avada', 'awb', '_fusion', '_avada', '_awb' ),
				Inventory::USER_META  => array( 'fusion', 'avada', 'awb' ),
				Inventory::CRON       => array( 'fusion', 'avada', 'awb' ),
				Inventory::POST_TYPES => array( 'fusion', 'avada', 'awb' ),
				Inventory::TAXONOMIES => array( 'fusion', 'avada', 'awb', 'portfolio_', 'faq_' ),
				Inventory::TABLES     => array( 'fusion', 'avada', 'awb' ),
				Inventory::FILES      => array( 'fusion', 'avada', 'awb' ),
			),
			array(
				Inventory::POST_TYPES => array( 'avada_portfolio', 'avada_faq' ),
				Inventory::TAXONOMIES => array( 'portfolio_category', 'portfolio_skills', 'portfolio_tags', 'faq_category' ),
			),
			array(),
			array( 'fusion_forms', 'fusion_form_submissions', 'fusion_form_entries', 'fusion_form_fields' )
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function breakpoints(): array {
		return ( $this->globals ?? new AvadaGlobals() )->breakpoints();
	}

	/**
	 * {@inheritDoc}
	 */
	public function css_variables(): array {
		return ( $this->globals ?? new AvadaGlobals() )->variables();
	}

	/**
	 * {@inheritDoc}
	 *
	 * Global Options → Custom CSS.
	 */
	public function site_css(): array {
		$options = (array) get_option( 'fusion_options', array() );
		$css     = trim( (string) ( $options['custom_css'] ?? '' ) );
		return '' !== $css ? array( $css ) : array();
	}

	/**
	 * {@inheritDoc}
	 *
	 * From Avada's Global Options (palette and typography sets resolved).
	 */
	public function site_styles(): array {
		return AvadaSiteStyles::from_options( (array) get_option( 'fusion_options', array() ), $this->globals ?? new AvadaGlobals() );
	}

	/**
	 * {@inheritDoc}
	 */
	public function theme_parts(): array {
		return AvadaThemeParts::collect();
	}
}
