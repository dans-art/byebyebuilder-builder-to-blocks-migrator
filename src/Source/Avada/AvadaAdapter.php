<?php
/**
 * Avada (Fusion Builder) source adapter.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

use ByeByeBuilder\Convert\Media;
use ByeByeBuilder\Cleanup\Inventory;
use ByeByeBuilder\Detect\DetectResult;
use ByeByeBuilder\Fonts\AvadaFonts;
use ByeByeBuilder\Fonts\FontUsage;
use ByeByeBuilder\Fonts\TemplatePosts;
use ByeByeBuilder\IR\Document;
use ByeByeBuilder\IR\Node;
use ByeByeBuilder\IR\SourceInfo;
use ByeByeBuilder\IR\StyleSet;
use ByeByeBuilder\IR\Visibility;
use ByeByeBuilder\Source\PlainTemplates;
use ByeByeBuilder\Source\SliderPlugins;
use ByeByeBuilder\Source\SourceAdapter;
use ByeByeBuilder\Source\TermCards;
use ByeByeBuilder\Types\BuilderTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Reads Avada shortcode content into IR. Works with Avada active, inactive or deleted.
 */
final class AvadaAdapter implements SourceAdapter, PlainTemplates, TermCards {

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
	public const SOCIAL_NETWORKS = array(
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
		'threads',
		'bluesky',
		'discord',
		'patreon',
	);

	/**
	 * Avada's page template without content padding.
	 */
	public const FULL_WIDTH_TEMPLATE = '100-width.php';

	/**
	 * Space at the sides of Avada's other page templates.
	 */
	private const PAGE_SIDE = '30px';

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
	 * Global Options (lazy).
	 *
	 * @var AvadaOptions|null
	 */
	private ?AvadaOptions $options = null;

	/**
	 * Why parts of the document were left out (reason → true).
	 *
	 * @var array<string, true>
	 */
	private array $left_out = array();

	/**
	 * Term a post card shows, null for posts.
	 *
	 * @var \WP_Term|null
	 */
	private ?\WP_Term $term = null;

	/**
	 * Whether the document is a post card: shown for many posts.
	 *
	 * @var bool
	 */
	private bool $is_card = false;

	/**
	 * Whether the card around links to the post as a whole.
	 *
	 * @var bool
	 */
	private bool $card_links = false;

	/**
	 * Whether the post being parsed is shown at 100% width (its template, or a layout section).
	 *
	 * @var bool
	 */
	private bool $is_full_width = false;

	/**
	 * Whether containers of the parsed post touch the sides of the page.
	 *
	 * @var bool
	 */
	private bool $is_flush = false;

	/**
	 * Post type the layout section being parsed is for ('' = any, or no section).
	 *
	 * @var string
	 */
	private string $subject = '';

	/**
	 * The layout section being parsed shows outside the post content (header, footer, title bar).
	 *
	 * @var bool
	 */
	private bool $is_outside = false;

	/**
	 * The elements being parsed sit in a flex container's column, where Avada
	 * aligns images without floating them.
	 *
	 * @var bool
	 */
	private bool $in_flex = false;

	/**
	 * FAQ posts whose answers are being parsed: an answer that shows the
	 * FAQ again is not parsed a second time.
	 *
	 * @var array<int, bool>
	 */
	private array $faq_active = array();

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
		// Portfolio and FAQ items are Avada's even without its elements.
		$is_own_type = '' !== BuilderTypes::template( $post->post_type );
		if ( ! $has_container && ! $is_active && ! $is_own_type ) {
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
		$is_section    = 'fusion_tb_section' === $post->post_type;
		$page_template = (string) get_post_meta( $post->ID, '_wp_page_template', true );

		$this->is_full_width = $is_section || self::FULL_WIDTH_TEMPLATE === $page_template || $this->is_wide_post( $post );
		$this->subject       = $is_section ? AvadaThemeParts::post_type_of( $post->ID ) : '';
		$this->is_outside    = $is_section && AvadaThemeParts::is_outside_content( $post->ID );
		$this->is_card       = 'fusion_element' === $post->post_type && has_term( 'post_cards', 'element_category', $post );

		// Containers of pages with a 100% width template or a layout section for the content
		// have no space at the sides but their own.
		$this->is_flush = $this->is_full_width || AvadaThemeParts::has_content_section( $post->post_type );

		$parser   = new ShortcodeParser( \Closure::fromCallable( array( AvadaElements::class, 'is_builder_tag' ) ) );
		$bar      = new AvadaTitleBar( $post, $this->options() );
		$content  = AvadaInlineTags::convert(
			BuilderTypes::update_links( $post->post_content ),
			fn( string $color ): string => $this->options()->resolve( $color ),
			$this->options()->value( 'primary_color' )
		);
		$content  = $this->resolve_inline_styles( $content );
		$tree     = $this->page_frame( $parser->parse( $content ), $post );
		$tree     = $bar->is_shown() ? array_merge( $parser->parse( $bar->shortcodes() ), $tree ) : $tree;
		$slider   = $is_section ? '' : AvadaPageSlider::shortcodes( $post );
		$tree     = '' !== $slider ? array_merge( $parser->parse( $slider ), $tree ) : $tree;
		$details  = AvadaProjectInfo::shortcodes( $post, $this->options()->is_on( 'portfolio_link_icon_target' ) );
		$tree     = '' !== $details ? array_merge( $tree, $parser->parse( $details ) ) : $tree;
		$nodes    = $this->nodes( $tree, '' );
		$nodes    = $is_section ? $nodes : $this->with_content_background( $nodes, $post );
		$document = new Document( $post->ID, $this->id(), $this->version, $nodes, $this->page_settings( $post ) );
		foreach ( $parser->warnings() as $warning ) {
			$document->add_warning( $warning );
		}
		foreach ( array_keys( $this->left_out ) as $reason ) {
			$document->add_warning( 'left out: elements ' . $reason );
		}
		$this->left_out = array();
		return $document;
	}

	/**
	 * The page's own content background image (Avada page options, on #main): a
	 * full-width group with that background around the content.
	 *
	 * @param array<int, Node> $nodes Content.
	 * @param \WP_Post         $post  Post.
	 * @return array<int, Node>
	 */
	private function with_content_background( array $nodes, \WP_Post $post ): array {
		$options = (array) get_post_meta( $post->ID, '_fusion', true );
		$image   = (array) ( $options['content_bg_image'] ?? array() );
		$url     = (string) ( $image['url'] ?? '' );
		$id      = (int) ( $image['id'] ?? 0 );
		// Imported demos keep the address of the demo site; the old option has the local copy.
		$local = (string) get_post_meta( $post->ID, 'pyre_wide_page_bg', true );
		$url   = $id > 0 ? (string) wp_get_attachment_url( $id ) : $url;
		$url   = '' !== $local && ! str_starts_with( $url, home_url() ) ? $local : $url;
		// Only images of this site: a demo site's address would load from that site.
		$is_local = '' !== $url && str_starts_with( $url, home_url() );
		if ( ! $is_local || array() === $nodes ) {
			return $nodes;
		}
		$is_full = 'yes' === ( $options['content_bg_full'] ?? '' );
		$repeat  = (string) ( $options['content_bg_repeat'] ?? '' );
		$atts    = array(
			'background_image' => $url,
			'hundred_percent'  => 'yes',
			'admin_label'      => 'Page background',
		);
		$source  = new SourceInfo( 'avada', 'content_bg_image', 'avada-page-background', $this->version );
		$styles  = AvadaStyles::styles( $atts, $this->globals ?? new AvadaGlobals() );
		// Avada: natural size from the top left corner, or fixed and covering the page.
		$styles->set( 'base', 'background.size', $is_full ? 'cover' : 'auto' );
		$styles->set( 'base', 'background.position', $is_full ? '50% 50%' : '0% 0%' );
		$styles->set( 'base', 'background.repeat', '' !== $repeat && 'default' !== $repeat ? $repeat : 'repeat' );
		if ( $is_full ) {
			$styles->set( 'base', 'background.attachment', 'fixed' );
		}
		return array( new Node( 'container', $source, $this->container_props( $atts ), $styles, children: $nodes, path: 'page-background' ) );
	}

	/**
	 * A post card with the data of a term.
	 *
	 * @param \WP_Post $card Card template.
	 * @param \WP_Term $term Term.
	 */
	public function parse_for_term( \WP_Post $card, \WP_Term $term ): Document {
		$this->term = $term;
		try {
			return $this->parse( $card );
		} finally {
			$this->term = null;
		}
	}

	/**
	 * Whether a blog post or portfolio item is set to 100% width.
	 *
	 * @param \WP_Post $post Post.
	 */
	private function is_wide_post( \WP_Post $post ): bool {
		$key = array(
			'post'            => 'blog_width_100',
			'avada_portfolio' => 'portfolio_width_100',
		)[ $post->post_type ] ?? '';
		if ( '' === $key ) {
			return false;
		}
		$own    = (string) ( ( (array) get_post_meta( $post->ID, '_fusion', true ) )[ $key ] ?? '' );
		$is_own = ! in_array( $own, array( '', 'default' ), true );
		return $is_own ? 'yes' === $own : $this->options()->is_on( $key );
	}

	/**
	 * Space Avada's theme puts around the containers of a page: above and below
	 * the content, and at the sides of pages without the 100% width template.
	 * Sections and posts in a content section get it from their template.
	 *
	 * @param array<int, array<string, mixed>> $tree Parsed content.
	 * @param \WP_Post                         $post Post.
	 * @return array<int, array<string, mixed>>
	 */
	private function page_frame( array $tree, \WP_Post $post ): array {
		$is_page     = 'page' === $post->post_type;
		$has_section = $is_page && ( AvadaThemeParts::section_for( $post, 'content' ) > 0 || AvadaThemeParts::section_for( $post, 'page_title_bar' ) > 0 );
		$containers  = array_keys( array_filter( $tree, static fn( array $item ): bool => 'fusion_builder_container' === $item['tag'] ) );
		if ( ! $is_page || $has_section || array() === $containers ) {
			return $tree;
		}
		foreach ( $this->content_padding( $post ) as $side => $space ) {
			$index    = 'top' === $side ? $containers[0] : end( $containers );
			$own      = trim( (string) ( $tree[ $index ]['atts'][ 'margin_' . $side ] ?? '' ) );
			$is_added = self::is_pixels( '' !== $own ? $own : '0' ) && self::is_pixels( $space );

			$tree[ $index ]['atts'][ 'margin_' . $side ] = $is_added ? ( (float) $own + (float) $space ) . 'px' : $space;
		}
		if ( $this->is_full_width ) {
			return $tree;
		}
		foreach ( $containers as $index ) {
			$tree[ $index ]['atts']['hundred_percent'] = 'no';
			foreach ( array( 'padding_left', 'padding_right' ) as $side ) {
				$own = trim( (string) ( $tree[ $index ]['atts'][ $side ] ?? '' ) );

				$tree[ $index ]['atts'][ $side ] = 0.0 === (float) $own ? self::PAGE_SIDE : $own;
			}
		}
		return $tree;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $slug Template slug.
	 */
	public function plain_template( string $slug ): ?\WP_Post {
		$content = 'Avada' === get_template() ? ( new AvadaPlainTemplate( $this->options() ) )->shortcodes( $slug ) : '';
		$section = new \stdClass();

		$section->ID           = 0;
		$section->post_type    = 'fusion_tb_section';
		$section->post_content = $content;
		return '' !== $content ? new \WP_Post( $section ) : null;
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
	 * The builder shortcodes of post_content, run in post context.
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
			// Avada shows some parts only once the header sticks to the top; the page starts without them.
			$is_sticky_only = 'sticky' === ( $item['atts']['sticky_display'] ?? '' );
			$reason         = AvadaLogics::of( (string) ( $item['atts']['render_logics'] ?? '' ) )->left_out();
			$reason         = $is_sticky_only ? 'shown only while the header sticks to the top' : $reason;
			if ( '' !== $reason ) {
				$this->left_out[ $reason ] = true;
				continue;
			}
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
		$item = null !== $this->term ? AvadaTerms::resolve( $item, $this->term ) : $item;
		$item = AvadaDynamic::resolve_site_data( $item, $this->options() );
		$item = AvadaInline::has_data( $item ) ? AvadaInline::expand( $item ) : $item;
		$item = 'fusion_checklist' === $item['tag'] ? AvadaInline::without_data( $item ) : $item;
		$tag  = (string) $item['tag'];
		// A slider plugin's own Avada element keeps using that plugin.
		$slider = SliderPlugins::avada_shortcode( $tag, (array) $item['atts'] );
		if ( '' !== $slider ) {
			return new Node(
				'shortcode',
				new SourceInfo( 'avada', $tag, 'avada-' . $path, $this->version ),
				array(
					'text' => $slider,
					'tag'  => SliderPlugins::tag( $slider ),
				),
				raw: $item,
				path: $path
			);
		}
		$is_card = in_array( $tag, AvadaCards::TAGS, true );
		$item    = $is_card ? ( new AvadaCards( $this->options() ) )->expand( $item ) : $item;
		$atts    = AvadaDefaults::fill( $tag, (array) $item['atts'], $this->options(), $this->is_flush );
		// The cards set the space below their columns by the space between them.
		$is_card_column = $this->is_card && 'fusion_builder_column' === $tag;
		if ( $is_card_column ) {
			$own  = (array) $item['atts'];
			$atts = array(
				'margin_top'    => (string) ( $own['margin_top'] ?? '' ),
				'margin_bottom' => (string) ( $own['margin_bottom'] ?? '' ),
			) + $atts;
		}
		$first_slide = AvadaStyles::first_slide( $atts );
		if ( '' !== $first_slide ) {
			$atts['background_image'] = $first_slide;
		}
		$item['atts']                    = $atts;
		$type                            = isset( $item['box'] ) ? 'container' : AvadaElements::type( $tag );
		$source                          = new SourceInfo( 'avada', $tag, 'avada-' . $path, $this->version );
		$styles                          = AvadaStyles::styles( $atts, $this->globals ?? new AvadaGlobals() );
		$vis                             = AvadaStyles::visibility( $atts );
		[ $is_published, $publish_note ] = AvadaStyles::publish_state( $atts, time() );
		if ( ! $is_published ) {
			$vis = new Visibility( false, false, false );
		}
		$logics  = AvadaLogics::of( (string) ( $atts['render_logics'] ?? '' ) );
		$devices = $logics->devices();
		if ( null !== $devices ) {
			$vis = new Visibility( $vis->desktop && $devices[0], $vis->tablet && $devices[1], $vis->mobile && $devices[2] );
		}
		$props = $this->props( $type, $tag, $atts, $item );
		$this->user_attributes( $tag, $atts, $props, $styles );
		if ( 'fusion_button' === $tag ) {
			foreach ( $this->look()->button( $atts ) as $property => $value ) {
				$styles->set( 'base', $property, $value );
			}
		}
		$is_accordion = in_array( $tag, array( 'fusion_accordion', 'fusion_faq' ), true );
		if ( $is_accordion ) {
			// Borders and spaces belong to the single items.
			foreach ( array_keys( $styles->get( 'base' ) ) as $property ) {
				$is_item_style = str_starts_with( $property, 'border.' ) || str_starts_with( $property, 'spacing.padding.' );
				if ( $is_item_style ) {
					$styles->remove( 'base', $property );
				}
			}
		}
		if ( 'heading' === $type ) {
			$this->scale_heading( $styles );
			$this->title_gradient( $atts, $styles );
		}
		if ( 'fusion_syntax_highlighter' === $tag ) {
			$styles->set( 'base', 'color.text', 'hopscotch' === ( $atts['theme'] ?? '' ) ? '#d5d3d5' : '#000000' );
		}
		$is_section = 'fusion_builder_container' === $tag && ! str_contains( $path, '/' );
		if ( $is_section ) {
			$props += self::floating( $atts );
			$this->section_styles( $atts, $styles, (array) ( $props['floats'] ?? array() ) );
		}

		$is_separator = 'divider' === $type && 'fusion_separator' === $tag;
		$is_spacer    = $is_separator && $this->is_spacer( $atts );
		if ( $is_spacer ) {
			$type = 'spacer';
		}
		$is_layout = in_array( $type, array( 'container', 'columns', 'column' ), true );
		$dynamic   = AvadaDynamic::params( $atts );
		// A link that opens an off-canvas is its trigger; the off-canvas becomes a pattern without it.
		$opens_panel = 'open_off_canvas' === ( $dynamic['link']['data'] ?? '' );
		if ( $opens_panel ) {
			unset( $dynamic['link'] );
		}
		// Theme elements show the post by themselves; the rest are fallbacks.
		$dynamic        = 'theme_element' === $type ? array() : $dynamic;
		$core           = array() !== $dynamic && ! $is_layout ? $this->dynamic_props( $type, $atts, $dynamic ) : null;
		$has_other_data = array() !== array_diff( array_keys( $dynamic ), array( 'link', 'title', 'aria_label', 'link_description' ) );
		$links_post     = 'button' === $type && ! $has_other_data && 'post_permalink' === ( $dynamic['link']['data'] ?? '' );
		$is_rating      = 'fusion_star_rating' === $tag && 'woo_rating' === ( $dynamic['rating']['data'] ?? '' );
		$core           = $is_rating ? AvadaTheme::props( 'fusion_tb_woo_rating', $atts ) : $core;
		$is_unknown     = null === $core && array() !== $dynamic && ! $is_layout && ! $links_post;
		if ( $this->is_card && $is_unknown && isset( $dynamic['element_content'] ) ) {
			// Frozen data would show the same for every post of the list.
			$core = array(
				'kind' => 'omit',
				'note' => 'data without a block left out of the post card: ' . (string) ( $dynamic['element_content']['data'] ?? '' ),
			);
		}
		if ( null !== $core ) {
			if ( 'title' === ( $core['kind'] ?? '' ) && $this->card_links ) {
				$core['link'] = true;
			}
			$props = $core + array_intersect_key( $props, array_flip( array( 'className', 'anchor', 'link_color' ) ) );
			if ( ! empty( $core['link'] ) ) {
				$props['link_color'] = $this->title_link_color( array( 'title_link' => 'on' ) + $atts, '' );
			}
			$type    = 'theme_element';
			$dynamic = array();
		} elseif ( $links_post ) {
			$props['post_link'] = true;
			$dynamic            = array();
		}
		$is_featured = $is_layout && 'post_featured_image' === ( $dynamic['background_image']['data'] ?? '' );
		if ( $is_featured ) {
			$props['featured_background'] = true;
			AvadaStyles::color_overlay( $atts, $styles, true );
			unset( $dynamic['background_image'] );
		}
		$has_dynamic = array() !== $dynamic;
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
		$has_nodes        = $is_layout || 'popup' === $type;
		$outer_links      = $this->card_links;
		$is_whole_link    = 'column' === $type && 'post_permalink' === ( $dynamic['link']['data'] ?? '' );
		$this->card_links = $outer_links || $is_whole_link;
		$was_flex         = $this->in_flex;
		$this->in_flex    = $this->flex_rendering( $tag, $atts );
		$children         = $has_nodes ? $this->nodes( self::with_spacing( $tag, $atts, (array) $item['children'] ), $path ) : array();
		$this->in_flex    = $was_flex;
		$is_nested        = in_array( $type, array( 'tabs', 'accordion', 'feature_box' ), true ) && $this->has_nested_elements( (array) $item['children'] );
		if ( $is_nested ) {
			$props['nested'] = true;
			$children        = $this->item_nodes( (array) $item['children'], $source, $path );
		}
		if ( 'fusion_faq' === $tag ) {
			$props['nested'] = true;
			$children        = $this->faq_nodes( AvadaFaq::posts( $atts ), $source, $path );
		}
		$this->card_links = $outer_links;
		$is_line          = 'column' === $type && 'row' === ( $atts['content_layout'] ?? '' ) && count( $children ) > 1;
		if ( $is_line ) {
			$children = array( new Node( 'container', $source, self::content_row( $atts ), children: $children, path: $path . '/row' ) );
		}
		$node = new Node( $type, $source, $props, $styles, $vis, $children, $item, $path );
		if ( $has_dynamic ) {
			$node->add_note( $is_layout ? 'dynamic setting dropped' : 'dynamic content frozen' );
		}
		if ( '' !== $publish_note ) {
			$node->add_note( $publish_note );
		}
		if ( '' !== $first_slide ) {
			$node->add_note( 'background slideshow shows its first image' );
		}
		$prop_note = (string) ( $props['note'] ?? '' );
		if ( '' !== $prop_note ) {
			$node->add_note( $prop_note );
		}
		if ( $logics->is_dropped() ) {
			$node->add_note( 'rendering logics (display conditions) dropped' );
		}
		if ( $opens_panel ) {
			$node->add_note( 'off-canvas link dropped' );
		}
		return $node;
	}

	/**
	 * Layout of a column whose elements stand side by side.
	 *
	 * @param array<string, string> $atts Column attributes.
	 * @return array<string, mixed>
	 */
	private static function content_row( array $atts ): array {
		$gap = trim( (string) ( $atts['column_gap'] ?? '' ) );
		return array(
			'layout'    => 'flex',
			'direction' => 'row',
			'justify'   => (string) ( $atts['align_content'] ?? 'flex-start' ),
			'align'     => (string) ( $atts['valign_content'] ?? 'flex-start' ),
			'wrap'      => (string) ( $atts['content_wrap'] ?? 'wrap' ),
			'gap'       => self::with_unit( '' !== $gap ? $gap : '0' ),
		);
	}

	/**
	 * Level of a title: 0 for titles that are no headings (div, p, span).
	 *
	 * @param array<string, string> $atts Title attributes.
	 */
	public static function title_level( array $atts ): int {
		$size = trim( (string) ( $atts['size'] ?? '1' ) );
		return in_array( $size, array( 'div', 'p', 'span' ), true ) ? 0 : max( 1, min( 6, (int) $size ) );
	}

	/**
	 * Line of a title (Avada's title separator): single or double beside the
	 * text, or a line under it, with its style and color. Unset follows Global
	 * Options → Title. Empty when the title has none.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, string>
	 */
	private function title_line( array $atts ): array {
		$type       = trim( (string) ( $atts['style_type'] ?? '' ) );
		$is_default = in_array( $type, array( '', 'default' ), true );
		$type       = $is_default ? trim( $this->options()->value( 'title_style_type' ) ) : $type;
		$parts      = explode( ' ', $type );
		$kind       = $parts[0];
		$style      = $parts[1] ?? 'solid';
		$is_line    = in_array( $kind, array( 'single', 'double', 'underline' ), true );
		$is_border  = in_array( $style, array( 'solid', 'dashed', 'dotted' ), true );
		$is_text    = in_array( (string) ( $atts['title_type'] ?? 'text' ), array( '', 'text' ), true );
		if ( ! $is_line || ! $is_border || ! $is_text ) {
			return array();
		}
		$color = (string) ( $atts['sep_color'] ?? '' );
		$color = '' !== $color ? $color : $this->options()->value( 'title_border_color' );
		$align = (string) ( $atts['content_align'] ?? 'left' );
		return array(
			'kind'  => $kind,
			'style' => $style,
			'color' => $this->options()->resolve( $color ),
			'align' => in_array( $align, array( 'left', 'center', 'right' ), true ) ? $align : 'left',
		);
	}

	/**
	 * Color of the links in a title: their own, else the color of the title.
	 *
	 * @param array<string, string> $atts  Title attributes.
	 * @param string                $inner Content.
	 */
	private function title_link_color( array $atts, string $inner ): string {
		$has_link = 'on' === ( $atts['title_link'] ?? '' ) || str_contains( $inner, '<a ' );
		$own      = trim( (string) ( $atts['link_color'] ?? '' ) );
		$color    = '' !== $own ? $own : trim( (string) ( $atts['text_color'] ?? '' ) );
		// Texts that are no headings: not in the site's color for links.
		$color = '' === $color && 0 === self::title_level( $atts ) ? $this->options()->value( 'body_typography', 'color' ) : $color;
		return $has_link && '' !== $color ? $this->options()->resolve( $color ) : '';
	}

	/**
	 * A gradient of a title colors its letters, and only when it is turned on.
	 * Core has no such setting: the letters get its first color.
	 *
	 * @param array<string, string> $atts   Title attributes.
	 * @param StyleSet              $styles Styles.
	 */
	private function title_gradient( array $atts, StyleSet $styles ): void {
		$styles->remove( 'base', 'color.gradient' );
		$start = trim( (string) ( $atts['gradient_start_color'] ?? '' ) );
		$is_on = 'yes' === ( $atts['gradient_font'] ?? '' );
		if ( $is_on && '' !== $start ) {
			$styles->set( 'base', 'color.text', $this->options()->resolve( $start ) );
			$styles->add_effect( 'gradient', 'gradient on the letters' );
		}
	}

	/**
	 * A title with a size of its own shrinks on small screens like all titles in
	 * Avada, unless it has own sizes there.
	 *
	 * @param StyleSet $styles Styles of the title.
	 */
	private function scale_heading( StyleSet $styles ): void {
		$size     = (string) ( $styles->get( 'base' )['typography.fontSize'] ?? '' );
		$has_more = isset( $styles->get( 'tablet' )['typography.fontSize'] ) || isset( $styles->get( 'mobile' )['typography.fontSize'] );
		if ( '' === $size || $has_more ) {
			return;
		}
		$options  = $this->options();
		$smallest = (float) $options->value( 'typography_factor' ) * (float) $options->resolve( $options->value( 'body_typography', 'font-size' ) );
		$styles->set( 'base', 'typography.fontSize', AvadaSiteStyles::responsive_size( $size, (float) $options->value( 'typography_sensitivity' ), $smallest, (float) $options->value( 'content_break_point' ) ) );
	}

	/**
	 * Palette colors and text options in the style attributes of texts: WordPress
	 * would strip the variables, and nothing defines them once Avada is gone.
	 *
	 * @param string $content Post content.
	 */
	private function resolve_inline_styles( string $content ): string {
		$resolve = function ( array $found ): string {
			$is_option = isset( $found[2] );
			$value     = $this->options()->resolve( $is_option ? $this->options()->value( $found[1], $found[2] ) : $found[0] );
			return str_replace( '"', "'", $value );
		};
		return (string) preg_replace_callback(
			'/<[a-z][a-z0-9]*\s[^>]*style="[^"]*var\([^>]*>/i',
			static fn( array $tag ): string => (string) preg_replace_callback( '/var\(\s*--(?:awb-color\d+|([a-z0-9_]+_typography)-([a-z-]+))\s*(?:,[^()]*)?\)/', $resolve, $tag[0] ),
			$content
		);
	}

	/**
	 * Props of the core block that shows an element's dynamic data.
	 *
	 * @param string                              $type    Element type.
	 * @param array<string, string>               $atts    Attributes.
	 * @param array<string, array<string, mixed>> $dynamic Dynamic settings.
	 * @return array<string, mixed>|null
	 */
	private function dynamic_props( string $type, array $atts, array $dynamic ): ?array {
		$caption = 'image' === $type ? $this->look()->post_caption( $atts, $dynamic ) : null;
		return $caption ?? AvadaDynamic::props( $type, $atts, $dynamic );
	}

	/**
	 * Icon of a button: its SVG (Font Awesome or a custom icon set), on which
	 * side, and Avada's gap of 0.7em to the text.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, mixed>
	 */
	private function button_icon( array $atts ): array {
		$icon          = trim( (string) ( $atts['icon'] ?? '' ) );
		$this->icons ??= new AvadaIcons();
		$svg           = '' !== $icon ? $this->icons->svg( $icon ) : '';
		if ( '' === $svg ) {
			return array();
		}
		return array(
			'icon_svg'   => $svg,
			'icon_after' => 'right' === ( $atts['icon_position'] ?? '' ),
			'icon_gap'   => '0.7em',
		);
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
		$size     = $size > 0 ? $size : $defaults['size'];
		$color    = $globals->resolve( (string) ( $atts['iconcolor'] ?? '' ) );
		$circle   = $this->look()->icon_circle( $atts );
		// A circle of its own size keeps the icon size; else Avada makes icons in a circle a little smaller.
		$box_size = (float) ( $atts['bg_size'] ?? 0 );
		$has_box  = array() !== $circle && $box_size > $size;
		if ( $has_box ) {
			$circle['space'] = (string) round( ( $box_size - $size ) / ( 2 * $size ), 4 );
		}
		$shown = array() !== $circle && ! $has_box ? round( $size * 0.88, 1 ) : $size;
		return array(
			'icon'   => $icon,
			'svg'    => $svg,
			'size'   => $shown . 'px',
			'color'  => '' !== $color ? $color : $defaults['color'],
			'circle' => $circle,
			'align'  => (string) ( $atts['alignment'] ?? '' ),
			'margin' => array_filter(
				array(
					'top'    => self::with_unit( (string) ( $atts['margin_top'] ?? '' ) ),
					'right'  => self::with_unit( (string) ( $atts['margin_right'] ?? '' ) ),
					'bottom' => self::with_unit( (string) ( $atts['margin_bottom'] ?? '' ) ),
					'left'   => self::with_unit( (string) ( $atts['margin_left'] ?? '' ) ),
				)
			),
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
		if ( (float) ( $atts[ 'flex_grow_' . $size ] ?? 0 ) > 0 ) {
			return '';
		}
		if ( '' === $fraction ) {
			$fraction = ( $this->globals ?? new AvadaGlobals() )->column_width( $size );
		}
		if ( 'inherit_from_large' === $fraction ) {
			return $desktop;
		}
		return $this->column_size( $atts, $fraction );
	}

	/**
	 * Width of a column: a part of the row, or its size in px without the space
	 * between the columns, which Avada counts in. '' where it takes what is left.
	 *
	 * @param array<string, string> $atts Column attributes.
	 * @param string                $size Avada column type.
	 */
	private function column_size( array $atts, string $size ): string {
		$is_pixels = (bool) preg_match( '/^\d+(\.\d+)?px$/', trim( $size ) );
		if ( ! $is_pixels ) {
			return self::fraction_to_percent( $size );
		}
		$spacing = trim( (string) ( $atts['flex_column_spacing'] ?? '' ) );
		$spacing = '' !== $spacing ? $spacing : $this->options()->value( 'col_spacing' );
		$counted = str_ends_with( $spacing, '%' ) ? 0.0 : (float) $spacing;
		return max( 1.0, (float) $size - $counted ) . 'px';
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
				return (array) ( $item['box'] ?? array() ) + $this->container_props( $atts );
			case 'columns':
				return array(
					'gap'        => $this->column_gap( $atts, $children ),
					'justify'    => self::row_justify( (string) ( $atts['row_justify'] ?? '' ) ),
					'content_px' => (float) $this->options()->value( 'site_width' ),
				);
			case 'column':
				$grows = (float) ( $atts['flex_grow'] ?? 0 ) > 0;
				$width = $grows ? '' : $this->column_size( $atts, (string) ( $atts['type'] ?? $atts['layout'] ?? '1_1' ) );
				return array(
					'width'         => $width,
					'valign'        => $this->column_valign( $atts ),
					'inner_valign'  => $this->content_valign( $atts ),
					'tablet_width'  => $this->viewport_width( $atts, 'medium', $width ),
					'mobile_width'  => $this->viewport_width( $atts, 'small', $width ),
					'picture_ratio' => array() === $children ? self::picture_ratio( (string) ( $atts['background_image'] ?? '' ) ) : '',
				);
			case 'heading':
				$has_link = 'on' === ( $atts['title_link'] ?? '' );
				return array(
					'text'       => trim( $inner ),
					'level'      => self::title_level( $atts ),
					'link_color' => $this->title_link_color( $atts, $inner ),
					'link'       => $has_link ? (string) ( $atts['link_url'] ?? '' ) : '',
					'target'     => (string) ( $atts['link_target'] ?? '' ),
					'title_line' => $this->title_line( $atts ),
				);
			case 'text':
				if ( 'fusion_star_rating' === $tag ) {
					$most = max( 1, min( 10, (int) ( $atts['maximum_rating'] ?? 5 ) ) );
					$full = max( 0, min( $most, (int) round( (float) ( $atts['rating'] ?? 0 ) ) ) );
					return array( 'html' => '<p>' . str_repeat( '★', $full ) . str_repeat( '☆', $most - $full ) . '</p>' );
				}
				if ( 'fusion_syntax_highlighter' === $tag ) {
					return array( 'html' => '<pre><code>' . esc_html( html_entity_decode( self::maybe_base64( $inner ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) . '</code></pre>' );
				}
				// Avada keeps its 20px paragraph margin after the last paragraph unless the
				// element sets its own bottom margin (fusion-text-no-margin: none above the
				// first and below the last). Outside the post content (headers, footers)
				// paragraphs keep the browser's 1em above and below; in Avada's flex
				// columns these never collapse, so they become padding.
				$has_margin = '' !== trim( (string) ( $atts['margin_bottom'] ?? '' ) );
				$has_em     = $this->is_outside && ! $has_margin;
				return array(
					'html'            => $inner,
					'leading_margin'  => $has_margin || $has_em ? '0' : '',
					'trailing_margin' => $has_margin || $has_em ? '0' : '20px',
					'edge_padding'    => $has_em ? '1em' : '',
				);
			case 'image':
				if ( 'fusion_image_before_after' === $tag ) {
					// The slider needs a script: its first image.
					$first = array(
						'image_id' => (string) ( $atts['before_image_id'] ?? '' ),
						'alt'      => (string) ( $atts['before_alt'] ?? '' ),
					);
					return array( 'note' => 'before/after slider: shows its first image' ) + $this->image_props( $first, (string) ( $atts['before_image'] ?? '' ) );
				}
				// Avada floats an aligned image only outside flex columns, and then clears it.
				return $this->image_props( $atts, $inner ) + array( 'no_float' => $this->in_flex );
			case 'button':
				$is_wide = 'yes' === ( $atts['stretch'] ?? '' );
				return array(
					'text'   => trim( wp_strip_all_tags( $inner ) ),
					'url'    => (string) ( $atts['link'] ?? '' ),
					'target' => (string) ( $atts['target'] ?? '' ),
					'align'  => $is_wide ? 'justify' : (string) ( $atts['alignment'] ?? '' ),
				) + $this->button_icon( $atts );
			case 'icon':
				return $this->icon_props( $atts );
			case 'list':
				$items = array( 'items' => $this->child_htmls( $children ) );
				return 'fusion_checklist' === $tag ? $items + $this->checklist( $atts, $children ) : $items;
			case 'spacer':
			case 'divider':
				return 'fusion_menu_anchor' === $tag ? array( 'height' => '0px' ) : $this->separator_props( $atts );
			case 'popup':
				return array( 'title' => (string) ( $atts['title'] ?? '' ) );
			case 'video':
				return $this->video_props( $tag, $atts, $inner );
			case 'gallery':
				$columns = (int) ( $atts['columns'] ?? 0 );
				// Without own numbers Avada shows two columns on tablets and one on phones (three and two of six).
				$is_six = 6 === $columns;
				return array(
					'columns'        => $columns,
					'columns_tablet' => self::or_number( (int) ( $atts['columns_medium'] ?? 0 ), $is_six ? 3 : 2 ),
					'columns_mobile' => self::or_number( (int) ( $atts['columns_small'] ?? 0 ), $is_six ? 2 : 1 ),
					'images'         => $this->gallery_images( $children ),
					'aspect_ratio'   => self::aspect_ratio( (string) ( $atts['aspect_ratio'] ?? '' ), (string) ( $atts['custom_aspect_ratio'] ?? '' ) ),
				);
			case 'tabs':
			case 'accordion':
				$is_faq = 'fusion_faq' === $tag;
				$props  = array( 'items' => $is_faq ? self::faq_items( AvadaFaq::posts( $atts ) ) : $this->child_items( $children ) );
				if ( $is_faq ) {
					$has_filters    = 'no' !== ( $atts['filters'] ?? 'yes' );
					$props['note']  = 'FAQ posts copied as accordion items (later FAQ posts are not added)';
					$props['note'] .= $has_filters ? '; category filter dropped' : '';
				}
				return $is_faq || 'fusion_accordion' === $tag ? $props + array( 'look' => $this->look()->accordion( $atts ) ) : $props;
			case 'quote':
				return array(
					'items' => $this->testimonials( $children ),
					'look'  => $this->look()->testimonials( $atts ),
					'plain' => AvadaLook::NO_QUOTE_LOOK,
				);
			case 'feature_box':
				return array(
					'columns' => (int) ( $atts['columns'] ?? 1 ),
					'level'   => max( 1, min( 6, (int) ( $atts['heading_size'] ?? 2 ) ) ),
					'items'   => $this->content_boxes( $children, (string) ( $atts['icon'] ?? '' ) ),
					'look'    => $this->look()->boxes( $atts ),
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
			case 'breadcrumbs':
				return array( 'align' => (string) ( $atts['alignment'] ?? '' ) );
			case 'post_grid':
				if ( 'fusion_events' === $tag ) {
					return self::events_props( $atts );
				}
				return 'fusion_portfolio' === $tag ? self::portfolio_props( $atts ) : $this->blog_props( $atts );
			case 'theme_element':
				return AvadaTheme::props( $tag, $atts, $this->options(), $this->subject );
			case 'raw_html':
				if ( 'fusion_openstreetmap' === $tag ) {
					return AvadaMaps::openstreetmap( $atts, $children );
				}
				if ( 'fusion_map' === $tag ) {
					return AvadaMaps::google( $atts, $this->options() );
				}
				return array( 'html' => self::maybe_base64( $inner ) );
			case 'global':
				return array( 'ref' => (int) ( $atts['id'] ?? 0 ) );
			case 'form':
				$form_id = (int) ( $atts['form_post_id'] ?? 0 );
				return array(
					'form_id'    => $form_id,
					'label'      => $form_id > 0 ? html_entity_decode( get_the_title( $form_id ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '',
					'definition' => AvadaForm::definition( $form_id ),
				);
			default:
				return array( 'html' => $inner );
		}
	}

	/**
	 * Proportions of a background picture: on small screens Avada makes a
	 * column without content as high as its picture.
	 *
	 * @param string $url Address of the picture.
	 * @return string E.g. '1200/800', '' without a known picture.
	 */
	private static function picture_ratio( string $url ): string {
		$id     = '' !== $url ? Media::id_for_url( $url ) : 0;
		$data   = $id > 0 ? wp_get_attachment_metadata( $id ) : array();
		$width  = (int) ( $data['width'] ?? 0 );
		$height = (int) ( $data['height'] ?? 0 );
		return $width > 0 && $height > 0 ? $width . '/' . $height : '';
	}

	/**
	 * Avada image aspect ratio ('1-1', '16-9', custom: height in % of the
	 * width) → CSS aspect ratio ('1', '16/9'); '' for none.
	 *
	 * @param string $ratio  Avada aspect_ratio.
	 * @param string $custom Avada custom_aspect_ratio.
	 */
	public static function aspect_ratio( string $ratio, string $custom ): string {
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
	 * Whether the children of an element render as Avada's flex layout: inside a
	 * flex container, except in columns with the block content layout.
	 *
	 * @param string                $tag  Shortcode tag.
	 * @param array<string, string> $atts Attributes.
	 */
	private function flex_rendering( string $tag, array $atts ): bool {
		if ( 'fusion_builder_container' === $tag ) {
			return 'flex' === ( $atts['type'] ?? '' );
		}
		$is_column       = in_array( $tag, array( 'fusion_builder_column', 'fusion_builder_column_inner' ), true );
		$is_block_layout = $is_column && 'block' === ( $atts['content_layout'] ?? '' );
		return $this->in_flex && ! $is_block_layout;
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
			'link_color' => $this->options()->resolve( (string) ( $atts['link_color'] ?? '' ) ),
		);
	}

	/**
	 * Styles a top-level container needs besides its own settings: no side
	 * padding where Avada has none (the block theme would add its own), and
	 * the header background on the screens where a floating header is
	 * part of the page: there Avada shows the header area behind it.
	 *
	 * @param array<string, string> $atts   Attributes.
	 * @param StyleSet              $styles Styles.
	 * @param array<string, bool>   $floats Screens (base, tablet, mobile) the container floats on.
	 */
	private function section_styles( array $atts, StyleSet $styles, array $floats ): void {
		$base = $styles->get( 'base' );
		foreach ( array( 'left', 'right' ) as $side ) {
			$property = 'spacing.padding.' . $side;
			if ( $this->is_flush && ! isset( $base[ $property ] ) ) {
				$styles->set( 'base', $property, '0px' );
			}
		}
		// Full height: as high as the window, or at least that.
		$height    = (string) ( $atts['hundred_percent_height'] ?? '' );
		$own       = trim( (string) ( $atts['min_height'] ?? '' ) );
		$is_window = 'yes' === $height || ( 'min' === $height && '100%' === $own );
		if ( $is_window ) {
			$styles->set( 'base', 'dimensions.minHeight', '100vh' );
		} elseif ( 'min' !== $height ) {
			$styles->remove( 'base', 'dimensions.minHeight' );
		}
		$has_background = isset( $base['color.background'] ) || isset( $base['color.gradient'] ) || isset( $base['background.image'] );
		$color          = $this->options()->color( 'header_bg_color' );
		$floats_partly  = in_array( true, $floats, true ) && in_array( false, $floats, true );
		if ( ! $floats_partly || $has_background || '' === $color ) {
			return;
		}
		foreach ( $floats as $state => $floats_here ) {
			$styles->set( $state, 'color.background', $floats_here ? 'transparent' : $color );
		}
	}

	/**
	 * Screens a container with absolute position floats on, over what follows
	 * it: Avada's large, medium and small screens are the block
	 * editor's desktop, tablet and phone.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array{floats?: array<string, bool>, z_index?: string}
	 */
	private static function floating( array $atts ): array {
		$is_absolute = 'on' === ( $atts['absolute'] ?? '' );
		if ( ! $is_absolute ) {
			return array();
		}
		$devices = (string) ( $atts['absolute_devices'] ?? 'small,medium,large' );
		$devices = array_map( 'trim', explode( ',', $devices ) );
		$floats  = array(
			'base'   => in_array( 'large', $devices, true ),
			'tablet' => in_array( 'medium', $devices, true ),
			'mobile' => in_array( 'small', $devices, true ),
		);
		if ( ! in_array( true, $floats, true ) ) {
			return array();
		}
		$z_index = trim( (string) ( $atts['z_index'] ?? '' ) );
		$has_z   = (bool) preg_match( '/^-?\d+$/', $z_index );
		$props   = array( 'floats' => $floats );
		if ( $has_z ) {
			$props['z_index'] = $z_index;
		}
		return $props;
	}

	/**
	 * Global Options.
	 */
	private function options(): AvadaOptions {
		$this->globals = $this->globals ?? new AvadaGlobals();
		$this->options = $this->options ?? AvadaOptions::load( $this->globals );
		return $this->options;
	}

	/**
	 * Looks of elements made of several parts.
	 */
	private function look(): AvadaLook {
		return new AvadaLook( $this->options() );
	}

	/**
	 * Hands the column spacing of a container down to its rows, and their
	 * vertical placement on to the columns.
	 *
	 * @param string                           $tag      Shortcode tag.
	 * @param array<string, string>            $atts     Attributes.
	 * @param array<int, array<string, mixed>> $children Parsed children.
	 * @return array<int, array<string, mixed>>
	 */
	private static function with_spacing( string $tag, array $atts, array $children ): array {
		$handed = match ( $tag ) {
			'fusion_builder_container' => array(
				'flex_column_spacing' => trim( (string) ( $atts['flex_column_spacing'] ?? '' ) ),
				'row_align'           => (string) ( $atts['flex_align_items'] ?? '' ),
				'row_justify'         => (string) ( $atts['flex_justify_content'] ?? '' ),
			),
			'fusion_builder_row'       => array(
				'row_align'           => (string) ( $atts['row_align'] ?? '' ),
				'flex_column_spacing' => trim( (string) ( $atts['flex_column_spacing'] ?? '' ) ),
			),
			default                    => array(),
		};
		if ( 'fusion_builder_row' === $tag && self::has_collapsed_menu( $children ) ) {
			// Core menus collapse on phones only. On tablets the links are still
			// there and need the room they have on the desktop.
			foreach ( $children as $index => $child ) {
				$children[ $index ]['atts']['type_medium'] = 'inherit_from_large';
			}
		}
		foreach ( $children as $index => $child ) {
			if ( '#text' !== $child['tag'] ) {
				$children[ $index ]['atts'] = array_filter( $handed, static fn( string $value ): bool => '' !== $value ) + (array) $child['atts'];
			}
		}
		return $children;
	}

	/**
	 * Window width of a tablet in px, held upright.
	 */
	private const TABLET = 782;

	/**
	 * Whether one of several columns holds a horizontal menu that Avada already
	 * collapses on tablets.
	 *
	 * @param array<int, array<string, mixed>> $columns Parsed columns.
	 */
	private static function has_collapsed_menu( array $columns ): bool {
		$menus = array();
		foreach ( $columns as $column ) {
			foreach ( (array) ( $column['children'] ?? array() ) as $element ) {
				$atts         = (array) ( $element['atts'] ?? array() );
				$is_menu      = 'fusion_menu' === $element['tag'];
				$is_row       = 'column' !== ( $atts['direction'] ?? 'row' );
				$is_custom    = 'custom' === ( $atts['breakpoint'] ?? '' ) && (int) ( $atts['custom_breakpoint'] ?? 0 ) >= self::TABLET;
				$is_collapsed = $is_custom || in_array( $atts['breakpoint'] ?? 'medium', array( 'medium', 'large' ), true );
				if ( $is_menu && $is_row && $is_collapsed ) {
					$menus[] = $element;
				}
			}
		}
		return array() !== $menus && count( $columns ) > 1;
	}

	/**
	 * Where columns narrower than their row stand ('' = at its start).
	 *
	 * @param string $value Avada flex_justify_content.
	 */
	private static function row_justify( string $value ): string {
		return match ( $value ) {
			'center', 'space-around', 'space-evenly' => 'center',
			'flex-end'                               => 'right',
			'space-between'                          => 'space-between',
			default                                  => '',
		};
	}

	/**
	 * Space between the columns of a row: the container's setting, none when
	 * all columns turn it off, or the Global Option.
	 *
	 * @param array<string, string>            $atts    Row attributes.
	 * @param array<int, array<string, mixed>> $columns Parsed columns.
	 */
	private function column_gap( array $atts, array $columns ): string {
		$spacing = trim( (string) ( $atts['flex_column_spacing'] ?? '' ) );
		$own     = self::own_gap( $columns );
		if ( '' !== $own ) {
			return $own;
		}
		if ( '' !== $spacing ) {
			return self::with_unit( $spacing );
		}
		$spaced  = array_filter(
			$columns,
			static function ( array $column ): bool {
				$is_last = 'true' === ( $column['atts']['last'] ?? '' );
				$is_off  = in_array( (string) ( $column['atts']['spacing'] ?? '' ), array( 'no', '0' ), true );
				return ! $is_last && ! $is_off;
			}
		);
		$default = $this->options()->value( 'col_spacing' );
		return array() === $spaced && count( $columns ) > 1 ? '0px' : self::with_unit( '' !== $default ? $default : '4%' );
	}

	/**
	 * Space between columns that set the space at their sides themselves, if it
	 * is the same between all of them.
	 *
	 * @param array<int, array<string, mixed>> $columns Parsed columns.
	 */
	private static function own_gap( array $columns ): string {
		$columns = array_values( array_filter( $columns, static fn( array $column ): bool => '#text' !== $column['tag'] ) );
		$gaps    = array();
		foreach ( array_slice( $columns, 1 ) as $index => $column ) {
			$before = self::side_space( (array) $columns[ $index ]['atts'], 'right' );
			$after  = self::side_space( (array) $column['atts'], 'left' );
			$unit   = 0.0 === (float) $before ? self::unit_of( $after ) : self::unit_of( $before );
			$is_sum = null !== $before && null !== $after && in_array( self::unit_of( $after ), array( '', $unit ), true );
			$gaps[] = $is_sum ? max( 0.0, (float) $before + (float) $after ) . ( '' !== $unit ? $unit : 'px' ) : '';
		}
		return 1 === count( array_unique( $gaps ) ) ? $gaps[0] : '';
	}

	/**
	 * Own space at one side of a column, null when it has none.
	 *
	 * @param array<string, string> $atts Column attributes.
	 * @param string                $side left or right.
	 */
	private static function side_space( array $atts, string $side ): ?string {
		$value = trim( (string) ( $atts[ 'spacing_' . $side ] ?? '' ) );
		return (bool) preg_match( '/^-?\d*\.?\d+(px|%)?$/', $value ) ? $value : null;
	}

	/**
	 * Unit of a length ('' for plain numbers and zeros).
	 *
	 * @param string|null $value Length.
	 */
	private static function unit_of( ?string $value ): string {
		return 0.0 === (float) $value ? '' : (string) preg_replace( '/^-?[\d.]+/', '', (string) $value );
	}

	/**
	 * Vertical place of a column in its row. Content placed inside a stretched
	 * column looks the same as a placed column, as long as the column has no background.
	 *
	 * @param array<string, string> $atts Column attributes.
	 */
	private function column_valign( array $atts ): string {
		$own     = (string) ( $atts['align_self'] ?? '' );
		$own     = in_array( $own, array( '', 'auto' ), true ) ? (string) ( $atts['row_align'] ?? '' ) : $own;
		$placed  = self::flex_to_valign( $own );
		$is_bare = ! self::has_box( $atts );
		$is_lane = 'column' === ( $atts['content_layout'] ?? 'column' );
		return '' === $placed && $is_bare && $is_lane ? self::flex_to_valign( (string) ( $atts['align_content'] ?? '' ) ) : $placed;
	}

	/**
	 * Whether a column has a background or a border that shows how high it is.
	 *
	 * @param array<string, string> $atts Column attributes.
	 */
	private static function has_box( array $atts ): bool {
		$lines = array_filter( array( 'top', 'right', 'bottom', 'left' ), static fn( string $side ): bool => (float) ( $atts[ 'border_sizes_' . $side ] ?? 0 ) > 0 );
		return array() !== $lines || '' !== trim( (string) ( $atts['background_color'] ?? '' ) ) || '' !== trim( (string) ( $atts['background_image'] ?? '' ) );
	}

	/**
	 * Vertical placement of the content inside a stretched column with a box.
	 *
	 * @param array<string, string> $atts Column attributes.
	 */
	private function content_valign( array $atts ): string {
		$is_lane   = 'column' === ( $atts['content_layout'] ?? 'column' );
		$is_placed = in_array( $this->column_valign( $atts ), array( 'top', 'center', 'bottom' ), true );
		$is_center = 'yes' === ( $atts['center_content'] ?? '' );
		$place     = $is_center ? 'center' : self::flex_to_valign( (string) ( $atts['align_content'] ?? '' ) );
		$is_moved  = in_array( $place, array( 'center', 'bottom' ), true );
		return $is_lane && $is_moved && ! $is_placed && self::has_box( $atts ) ? $place : '';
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
		// Old contents hold a whole image tag instead of the address.
		$tag      = new \WP_HTML_Tag_Processor( $inner );
		$inner    = $tag->next_tag( array( 'tag_name' => 'img' ) ) ? (string) $tag->get_attribute( 'src' ) : $inner;
		$lightbox = 'yes' === ( $atts['lightbox'] ?? '' );
		$has_text = ! in_array( $atts['caption_style'] ?? 'off', array( '', 'off' ), true );
		$captions = $has_text ? array( (string) ( $atts['caption_title'] ?? '' ), (string) ( $atts['caption_text'] ?? '' ) ) : array();
		return array(
			'id'        => (int) $id,
			'size'      => $size,
			'url'       => trim( wp_strip_all_tags( $inner ) ),
			'alt'       => (string) ( $atts['alt'] ?? '' ),
			'caption'   => implode( '<br>', array_filter( array_map( 'trim', $captions ) ) ),
			'ratio'     => self::aspect_ratio( (string) ( $atts['aspect_ratio'] ?? '' ), (string) ( $atts['custom_aspect_ratio'] ?? '' ) ),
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
		// Two margins of an invisible line add up to one empty space.
		$is_pair = self::is_pixels( $top ) && self::is_pixels( $bottom );
		$height  = $is_pair ? (string) ( (float) $top + (float) $bottom ) : $height;
		return array(
			'margin_top'    => '' !== $top ? self::with_unit( $top ) : '',
			'margin_bottom' => '' !== $bottom ? self::with_unit( $bottom ) : '',
			'height'        => '' !== $height ? self::with_unit( $height ) : '',
			'color'         => ( $this->globals ?? new AvadaGlobals() )->resolve( $color ),
			'style'         => self::separator_style( $atts ),
			'thickness'     => self::is_pixels( (string) ( $atts['border_size'] ?? '' ) ) ? self::with_unit( (string) $atts['border_size'] ) : '',
		) + $this->look()->separator( $atts );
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
	 * Portfolio element: portfolio items with their own categories and columns.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, mixed>
	 */
	private static function portfolio_props( array $atts ): array {
		$query       = array_intersect_key( $atts, array_flip( array( 'number_posts', 'cat_slug', 'exclude_cats', 'tag_slug', 'exclude_tags', 'offset', 'orderby', 'order' ) ) );
		$query       = array_filter( $query, static fn( string $value ): bool => '' !== $value && '0' !== $value );
		$text        = (string) ( $atts['content_length'] ?? 'excerpt' );
		$no_words    = 'excerpt' === $text && '0' === trim( (string) ( $atts['excerpt_length'] ?? '' ) );
		$shows_title = in_array( (string) ( $atts['portfolio_title_display'] ?? 'all' ), array( 'all', 'title' ), true );
		$is_grid     = in_array( (string) ( $atts['layout'] ?? 'grid' ), array( 'grid', 'masonry' ), true );
		$columns     = $is_grid ? max( 1, (int) ( $atts['columns'] ?? 3 ) ) : 1;
		return array(
			'query'   => $query + array(
				'post_type'    => 'avada_portfolio',
				'cat_taxonomy' => 'portfolio_category',
				'tag_taxonomy' => 'portfolio_tags',
			),
			'columns' => $columns,
			'layout'  => (string) ( $atts['layout'] ?? '' ),
			'image'   => true,
			'title'   => $shows_title,
			'excerpt' => 'no_text' !== $text && ! $no_words,
		);
	}

	/**
	 * Events list (The Events Calendar): a query loop of the events. Core can
	 * only sort them by publish date, not by the event date, and has no block
	 * for the event date.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, mixed>
	 */
	private static function events_props( array $atts ): array {
		$query = array_intersect_key( $atts, array_flip( array( 'number_posts', 'cat_slug' ) ) );
		$query = array_filter( $query, static fn( string $value ): bool => '' !== $value && '0' !== $value && '-1' !== $value );
		$text  = (string) ( $atts['content_length'] ?? 'no_text' );
		return array(
			'query'    => $query + array(
				'post_type'    => 'tribe_events',
				'cat_taxonomy' => 'tribe_events_cat',
				'order'        => 'desc' === strtolower( (string) ( $atts['order'] ?? 'ASC' ) ) ? 'desc' : 'asc',
			),
			'columns'  => max( 1, (int) ( $atts['columns'] ?? 4 ) ),
			'image'    => true,
			'title'    => true,
			'excerpt'  => '' !== $text && 'no_text' !== $text,
			'note'     => 'events list: sorted by publish date, not by event date; event dates left out',
			'own_type' => true,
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
			// Avada shows hosted videos at most 600px wide unless the element sets its own width.
			$width = (int) ( $atts['width'] ?? 0 );
			return array(
				'host'      => $host,
				'url'       => self::video_url( $host, trim( (string) ( $atts['id'] ?? '' ) ) ),
				'max_width' => ( $width > 0 ? $width : 600 ) . 'px',
				'align'     => (string) ( $atts['alignment'] ?? '' ),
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
		// Avada shows the icons in its own order, whatever the order of the settings.
		$first = array_flip( array( 'facebook', 'twitch', 'twitter', 'bluesky', 'threads', 'mastodon', 'instagram', 'tiktok', 'youtube', 'linkedin', 'dribbble', 'rss', 'pinterest', 'flickr', 'vimeo', 'tumblr' ) );
		$atts  = array_replace( array_intersect_key( $first, $atts ), $atts );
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
		) + $this->social_look( $atts );
	}

	/**
	 * Colors, size and alignment of social icons.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, mixed>
	 */
	private function social_look( array $atts ): array {
		$options  = $this->options();
		$setting  = static fn( string $key, string $option ): string => '' !== trim( (string) ( $atts[ $key ] ?? '' ) ) ? trim( (string) $atts[ $key ] ) : $options->value( $option );
		$box      = $options->resolve( $setting( 'box_colors', 'social_links_box_color' ) );
		$is_clear = in_array( $box, array( '', 'transparent', 'rgba(255,255,255,0)' ), true );
		// Without an own setting the Global Option turns boxes on; see-through ones then take no space.
		$own      = (string) ( $atts['icons_boxed'] ?? '' );
		$is_boxed = '' !== $own ? 'yes' === $own : ! $is_clear && in_array( $options->value( 'social_links_boxed' ), array( '1', 'yes' ), true );
		$is_brand = 'brand' === $setting( 'color_type', 'social_links_color_type' );
		$size     = (int) $setting( 'font_size', 'social_links_font_size' );
		$has_box  = $is_boxed && ! $is_clear;
		$padding  = $is_boxed ? (int) $setting( 'box_padding_top', 'social_links_boxed_padding' ) : 0;
		// Several colors (one per icon) have no counterpart; the first one is used.
		$icon      = $options->resolve( explode( '|', $setting( 'icon_colors', 'social_links_icon_color' ) )[0] );
		$at_tablet = (string) ( $atts['alignment_medium'] ?? '' );
		$at_mobile = (string) ( $atts['alignment_small'] ?? '' );
		return array(
			'look'         => $is_boxed && ! $is_clear ? 'boxed' : 'plain',
			'align_tablet' => $at_tablet,
			'align_mobile' => $at_mobile,
			'glyph'        => $size,
			'icon'         => $is_brand ? '' : $icon,
			'box'          => $is_brand || ! $has_box ? '' : $options->resolve( explode( '|', $box )[0] ),
			'size'         => $size > 0 ? $size + ( $has_box ? 2 * $padding : 0 ) : 0,
			'radius'       => $has_box ? self::corner( $setting( 'icons_boxed_radius', 'social_links_boxed_radius' ) ) : '',
			// Icons have 10px around them, boxes 5px, plus the padding of a box that cannot be seen.
			'gap'          => ( $is_boxed ? 10 + ( $has_box ? 0 : 2 * $padding ) : 20 ) . 'px',
			'align'        => (string) ( $atts['alignment'] ?? '' ),
		);
	}

	/**
	 * Icons of a checklist: each item's own icon or the list's, in a
	 * box as high as a line (1.7 times the item size), with a circle behind
	 * it when the list has one; the text starts 0.7 sizes after the box.
	 * Numbered lists keep their numbers.
	 *
	 * @param array<string, string>            $atts     Attributes.
	 * @param array<int, array<string, mixed>> $children Tree children.
	 * @return array<string, mixed>
	 */
	private function checklist( array $atts, array $children ): array {
		if ( 'numbered' === ( $atts['type'] ?? '' ) ) {
			return array( 'ordered' => true );
		}
		$options       = $this->options();
		$setting       = static fn( string $key, string $option ): string => '' !== trim( (string) ( $atts[ $key ] ?? '' ) ) ? trim( (string) $atts[ $key ] ) : $options->value( $option );
		$this->icons ??= new AvadaIcons();
		$own           = (string) ( $atts['icon'] ?? '' );
		$own           = '' !== $own ? $own : 'awb-icon-check';
		$icons         = array();
		foreach ( $this->child_elements( $children ) as $child ) {
			$icon = trim( (string) ( $child['atts']['icon'] ?? '' ) );
			$icon = '' !== $icon ? $icon : $own;
			$svg  = $this->icons->svg( $icon );
			// Avada's own check mark comes from its icon font.
			$icons[] = '' === $svg && str_contains( $icon, 'awb-icon-check' ) ? $this->icons->svg( 'fa-check fas' ) : $svg;
		}
		$size = strtolower( $setting( 'size', 'checklist_item_size' ) );
		$size = match ( $size ) {
			''       => '16px',
			'small'  => '13px',
			'medium' => '18px',
			'large'  => '40px',
			default  => is_numeric( $size ) ? $size . 'px' : $size,
		};
		$is_px  = str_ends_with( $size, 'px' );
		$times  = static fn( float $factor ): string => $is_px ? round( (float) $size * $factor, 2 ) . 'px' : 'calc(' . $size . ' * ' . $factor . ')';
		$circle = in_array( $setting( 'circle', 'checklist_circle' ), array( '1', 'yes' ), true );
		return array(
			'icons'     => $icons,
			'icon_look' => array(
				'size'   => $circle ? $times( 0.88 ) : $size,
				'box'    => $times( 1.7 ),
				'gap'    => $times( 0.7 ),
				'color'  => $options->resolve( $setting( 'iconcolor', 'checklist_icons_color' ) ),
				'circle' => $circle ? $options->resolve( $setting( 'circlecolor', 'checklist_circle_color' ) ) : '',
				'valign' => 'top',
			),
		);
	}

	/**
	 * A number, or the fallback when it is not set (0).
	 *
	 * @param int $value    Number.
	 * @param int $fallback Fallback.
	 */
	private static function or_number( int $value, int $fallback ): int {
		return $value > 0 ? $value : $fallback;
	}

	/**
	 * A corner radius as CSS: "round" is a circle, a bare number pixels.
	 *
	 * @param string $radius Avada radius.
	 */
	private static function corner( string $radius ): string {
		$radius = trim( $radius );
		if ( 'round' === $radius ) {
			return '50%';
		}
		return is_numeric( $radius ) ? $radius . 'px' : $radius;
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
				'service' => 'twitter' === $network ? 'x' : $network,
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
	 * Whether tabs, toggles or boxes hold elements of their own, not just text.
	 *
	 * @param array<int, array<string, mixed>> $children Tree children.
	 */
	private function has_nested_elements( array $children ): bool {
		foreach ( $this->child_elements( $children ) as $child ) {
			if ( array() !== $this->child_elements( (array) ( $child['children'] ?? array() ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The contents of tabs, toggles or boxes, one plain container each.
	 *
	 * @param array<int, array<string, mixed>> $children Tree children.
	 * @param SourceInfo                       $source   Source of the element.
	 * @param string                           $path     Path of the element.
	 * @return array<int, Node>
	 */
	private function item_nodes( array $children, SourceInfo $source, string $path ): array {
		$nodes = array();
		foreach ( $this->child_elements( $children ) as $index => $child ) {
			$here    = $path . '/' . $index;
			$nodes[] = new Node( 'container', $source, array( 'layout' => 'legacy' ), children: $this->nodes( (array) ( $child['children'] ?? array() ), $here ), raw: $child, path: $here );
		}
		return $nodes;
	}

	/**
	 * Answers of FAQ posts: their content, converted like a page.
	 *
	 * @param array<int, \WP_Post> $posts  FAQ posts.
	 * @param SourceInfo           $source Source.
	 * @param string               $path   Path of the FAQ element.
	 * @return array<int, Node>
	 */
	private function faq_nodes( array $posts, SourceInfo $source, string $path ): array {
		$parser = new ShortcodeParser( \Closure::fromCallable( array( AvadaElements::class, 'is_builder_tag' ) ) );
		$nodes  = array();
		foreach ( $posts as $index => $post ) {
			$here      = $path . '/' . $index;
			$is_active = isset( $this->faq_active[ $post->ID ] );
			if ( $is_active ) {
				$nodes[] = ( new Node( 'container', $source, array( 'layout' => 'legacy' ), path: $here ) )->add_note( 'FAQ answer that shows the FAQ again left out' );
				continue;
			}
			$this->faq_active[ $post->ID ] = true;
			try {
				$content  = AvadaInlineTags::convert(
					BuilderTypes::update_links( $post->post_content ),
					fn( string $color ): string => $this->options()->resolve( $color ),
					$this->options()->value( 'primary_color' )
				);
				$tree     = $parser->parse( $this->resolve_inline_styles( $content ) );
				$children = $this->nodes( $tree, $here );
			} finally {
				unset( $this->faq_active[ $post->ID ] );
			}
			$nodes[] = new Node( 'container', $source, array( 'layout' => 'legacy' ), children: $children, path: $here );
		}
		return $nodes;
	}

	/**
	 * Questions of FAQ posts, all closed.
	 *
	 * @param array<int, \WP_Post> $posts FAQ posts.
	 * @return array<int, array<string, mixed>>
	 */
	private static function faq_items( array $posts ): array {
		return array_map(
			static fn( \WP_Post $post ): array => array(
				'title' => get_the_title( $post ),
				'html'  => '',
				'open'  => false,
			),
			$posts
		);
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
			$name    = (string) ( $atts['name'] ?? '' );
			$parts   = array_filter( array( '' !== $name ? '<strong>' . $name . '</strong>' : '', (string) ( $atts['company'] ?? '' ) ) );
			$image   = 'image' === ( $atts['avatar'] ?? '' ) ? (string) ( $atts['image'] ?? '' ) : '';
			$items[] = array(
				'html'         => (string) ( $child['inner'] ?? '' ),
				'cite'         => implode( ', ', $parts ),
				'image_url'    => $image,
				'image_id'     => '' !== $image ? explode( '|', (string) ( $atts['image_id'] ?? '' ) )[0] : '',
				'image_width'  => self::with_unit( (string) ( $atts['avatar_size'] ?? '' ) ),
				'image_radius' => 'round' === ( $atts['image_border_radius'] ?? '' ) ? '50%' : self::with_unit( (string) ( $atts['image_border_radius'] ?? '' ) ),
			);
		}
		return $items;
	}

	/**
	 * Content boxes: title, text, image, link.
	 *
	 * @param array<int, array<string, mixed>> $children Tree children.
	 * @param string                           $icon     Icon of boxes without an own one.
	 * @return array<int, array<string, mixed>>
	 */
	private function content_boxes( array $children, string $icon = '' ): array {
		$items         = array();
		$this->icons ??= new AvadaIcons();
		foreach ( $this->child_elements( $children ) as $child ) {
			$atts         = (array) $child['atts'];
			[ $image_id ] = explode( '|', (string) ( $atts['image_id'] ?? '' ) );
			$link         = (string) ( $atts['link'] ?? '' );
			$own_icon     = (string) ( $atts['icon'] ?? '' );
			$own_icon     = '' !== $own_icon ? $own_icon : $icon;
			$items[]      = array(
				'title'     => (string) ( $atts['title'] ?? '' ),
				'html'      => (string) ( $child['inner'] ?? '' ),
				'image_id'  => (int) $image_id,
				'image_url' => (string) ( $atts['image'] ?? '' ),
				'icon'      => $own_icon,
				'icon_svg'  => $this->icons->svg( $own_icon ),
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
	private static function is_pixels( string $value ): bool {
		return (bool) preg_match( '/^-?\d+(\.\d+)?(px)?$/', trim( $value ) );
	}

	/**
	 * Adds px to a plain number.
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
	 * Page-level settings.
	 *
	 * @param \WP_Post $post Post.
	 * @return array<string, mixed>
	 */
	private function page_settings( \WP_Post $post ): array {
		$options     = (array) get_post_meta( $post->ID, '_fusion', true );
		$template    = (string) get_post_meta( $post->ID, '_wp_page_template', true );
		$css         = (string) get_post_meta( $post->ID, '_fusion_builder_custom_css', true );
		$settings    = array(
			'template'   => $template,
			'custom_css' => trim( $css ),
		);
		$has_own_bar = ( new AvadaTitleBar( $post, $this->options() ) )->is_shown();
		if ( $has_own_bar || self::hides_title( $options, (array) get_option( 'fusion_options', array() ) ) ) {
			$settings['hide_title'] = true;
		}
		// Avada never shows the featured image above the content of a 100% width page.
		if ( self::FULL_WIDTH_TEMPLATE === $template ) {
			$settings['full_width']          = true;
			$settings['hide_featured_image'] = true;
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
		$is_percent = (bool) preg_match( '/^\d+(\.\d+)?%?$/', trim( $fraction ) );
		if ( $is_percent ) {
			return (float) $fraction . '%';
		}
		// "calc( 12.54% - … )": the width less the space around the column.
		$is_sum = 1 === preg_match( '/^calc\(\s*(\d+(?:\.\d+)?)%/', trim( $fraction ), $sum );
		if ( $is_sum ) {
			return (float) $sum[1] . '%';
		}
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
	 * Spec list checked with `inventory avada --discover` on Avada 7.17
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
	 *
	 * @param array<int, int> $post_ids Post IDs.
	 */
	public function fonts( array $post_ids ): FontUsage {
		$usage = new FontUsage();
		AvadaFonts::collect_options( (array) get_option( 'fusion_options', array() ), $usage );
		foreach ( TemplatePosts::with( $this->template_post_types(), $post_ids ) as $post_id ) {
			$post = get_post( $post_id );
			if ( $post instanceof \WP_Post ) {
				AvadaFonts::collect_content( $post->post_content, $usage );
			}
		}
		return $usage;
	}

	/**
	 * {@inheritDoc}
	 */
	public function local_fonts(): array {
		return AvadaFonts::local( (array) get_option( 'fusion_options', array() ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * Global Options → Page Content Padding; a page can set its own.
	 *
	 * @param \WP_Post|null $post Page, or null for the site's value.
	 */
	public function content_padding( ?\WP_Post $post = null ): array {
		$own     = null !== $post ? (array) ( ( (array) get_post_meta( $post->ID, '_fusion', true ) )['main_padding'] ?? array() ) : array();
		$padding = array();
		foreach ( array( 'top', 'bottom' ) as $side ) {
			$value            = trim( (string) ( $own[ $side ] ?? '' ) );
			$value            = '' !== $value ? $value : $this->options()->value( 'main_padding', $side );
			$padding[ $side ] = self::with_unit( '' !== $value ? $value : '0' );
		}
		$is_empty = array() === array_filter( $padding, static fn( string $value ): bool => 0.0 !== (float) $value );
		return $is_empty ? array() : $padding;
	}

	/**
	 * {@inheritDoc}
	 *
	 * The header section's Position (Layout section options): left or right
	 * puts it beside the page, with its Side Header Width.
	 *
	 * @param \ByeByeBuilder\Theme\ThemePart $part Header part.
	 */
	public function side_header( \ByeByeBuilder\Theme\ThemePart $part ): array {
		$options  = (array) get_post_meta( $part->id, '_fusion', true );
		$position = (string) ( $options['position'] ?? '' );
		$is_side  = in_array( $position, array( 'left', 'right' ), true );
		if ( ! $is_side ) {
			return array();
		}
		$width = trim( (string) ( $options['side_header_width'] ?? '' ) );
		$width = '' !== $width ? $width : $this->options()->value( 'side_header_width' );
		return array(
			'side'  => $position,
			'width' => self::with_unit( '' !== $width ? $width : '280' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function theme_parts(): array {
		return AvadaThemeParts::collect();
	}
}
