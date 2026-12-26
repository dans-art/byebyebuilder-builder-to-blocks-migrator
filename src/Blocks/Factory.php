<?php
/**
 * Builds core blocks for the targeted WordPress version.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Blocks;

use ByeByeBuilder\Capabilities\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Entry point for mappers: make( 'core/paragraph', [ 'content' => … ] ).
 *
 * Attributes use the newest format (e.g. style.typography.textAlign); markup
 * classes convert them for older targets.
 */
final class Factory {

	/**
	 * Block name → markup class.
	 */
	private const MARKUP = array(
		'core/paragraph'         => Markup\Paragraph::class,
		'core/heading'           => Markup\Heading::class,
		'core/list'              => Markup\ListBlock::class,
		'core/list-item'         => Markup\ListItem::class,
		'core/quote'             => Markup\Quote::class,
		'core/image'             => Markup\Image::class,
		'core/buttons'           => Markup\Buttons::class,
		'core/button'            => Markup\Button::class,
		'core/separator'         => Markup\Separator::class,
		'core/spacer'            => Markup\Spacer::class,
		'core/group'             => Markup\Group::class,
		'core/columns'           => Markup\Columns::class,
		'core/column'            => Markup\Column::class,
		'core/table'             => Markup\Table::class,
		'core/html'              => Markup\HtmlBlock::class,
		'core/shortcode'         => Markup\Shortcode::class,
		'core/embed'             => Markup\Embed::class,
		'core/video'             => Markup\Video::class,
		'core/gallery'           => Markup\Gallery::class,
		'core/cover'             => Markup\Cover::class,
		'core/details'           => Markup\Details::class,
		'core/preformatted'      => Markup\Preformatted::class,
		'core/code'              => Markup\Code::class,
		'core/social-links'      => Markup\SocialLinks::class,
		'core/social-link'       => Markup\SocialLink::class,
		'core/accordion'         => Markup\Accordion::class,
		'core/accordion-item'    => Markup\AccordionItem::class,
		'core/accordion-heading' => Markup\AccordionHeading::class,
		'core/accordion-panel'   => Markup\AccordionPanel::class,
		'core/tabs'              => Markup\Tabs::class,
		'core/tab-list'          => Markup\TabList::class,
		'core/tab-panels'        => Markup\TabPanels::class,
		'core/tab-panel'         => Markup\TabPanel::class,
		'core/icon'              => Markup\Icon::class,
		'core/breadcrumbs'       => Markup\Breadcrumbs::class,
		'core/block'             => Markup\BlockReference::class,
		'core/query'             => Markup\Query::class,
		'core/post-template'     => Markup\PostTemplate::class,
		'core/comments'          => Markup\Comments::class,
	);

	/**
	 * Dynamic blocks that save only their inner blocks.
	 */
	private const INNER_ONLY = array(
		'core/query-pagination',
		'core/comment-template',
		'core/comments-pagination',
		'core/query-no-results',
		'core/navigation-submenu',
	);

	/**
	 * Dynamic blocks saved as a self-closing comment (attributes only).
	 */
	private const DYNAMIC = array(
		'core/site-logo',
		'core/site-title',
		'core/site-tagline',
		'core/post-title',
		'core/post-content',
		'core/post-excerpt',
		'core/read-more',
		'core/post-featured-image',
		'core/post-date',
		'core/post-author-name',
		'core/post-terms',
		'core/search',
		'core/query-title',
		'core/template-part',
		'core/navigation',
		'core/navigation-link',
		'core/term-description',
		'core/post-navigation-link',
		'core/avatar',
		'core/post-author',
		'core/post-author-biography',
		'core/query-pagination-previous',
		'core/query-pagination-numbers',
		'core/query-pagination-next',
		'core/comments-title',
		'core/comment-author-name',
		'core/comment-date',
		'core/comment-content',
		'core/comment-reply-link',
		'core/comment-edit-link',
		'core/comments-pagination-previous',
		'core/comments-pagination-numbers',
		'core/comments-pagination-next',
		'core/post-comments-form',
		'core/post-comments-count',
		'core/post-comments-link',
		'core/post-time-to-read',
		'core/query-total',
		'core/latest-posts',
		'core/latest-comments',
		'core/tag-cloud',
		'core/categories',
		'core/archives',
		'core/page-list',
		'woocommerce/mini-cart',
		'woocommerce/customer-account',
		'woocommerce/product-price',
		'woocommerce/product-rating',
	);

	/**
	 * Markup instances.
	 *
	 * @var array<string, Markup\BlockMarkup>
	 */
	private array $instances = array();

	/**
	 * Creates a factory for a capability set.
	 *
	 * @param Capabilities $caps Target capabilities.
	 */
	public function __construct( private readonly Capabilities $caps ) {}

	/**
	 * The capability set this factory builds for.
	 */
	public function caps(): Capabilities {
		return $this->caps;
	}

	/**
	 * Whether the factory can build this block for the target.
	 *
	 * @param string $name Block name.
	 */
	public function can_make( string $name ): bool {
		$is_static     = isset( self::MARKUP[ $name ] );
		$is_dynamic    = in_array( $name, self::DYNAMIC, true );
		$is_inner_only = in_array( $name, self::INNER_ONLY, true );
		$has_markup    = $is_static || $is_dynamic || $is_inner_only;
		return $has_markup && $this->caps->has_block( $name );
	}

	/**
	 * Builds one block.
	 *
	 * @param string               $name  Block name.
	 * @param array<string, mixed> $attrs Attributes, including sourced ones.
	 * @param array<int, Block>    $inner Inner blocks.
	 * @throws \InvalidArgumentException When the block cannot be built for this target.
	 */
	public function make( string $name, array $attrs = array(), array $inner = array() ): Block {
		if ( ! $this->can_make( $name ) ) {
			throw new \InvalidArgumentException( esc_html( sprintf( 'Block %s is not available for WordPress %s.', $name, $this->caps->effective_version() ) ) );
		}
		$attrs = $this->apply_capabilities( $attrs );
		$attrs = $this->bind_post_date( $name, $attrs );
		if ( ! $this->caps->supports_anchor( $name ) ) {
			unset( $attrs['anchor'] );
		}
		return $this->markup( $name )->build( $attrs, $inner, $this->caps );
	}

	/**
	 * Drops attribute features the target does not have (responsive styles,
	 * viewport visibility, hide-everywhere, custom CSS).
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @return array<string, mixed>
	 */
	private function apply_capabilities( array $attrs ): array {
		if ( ! $this->caps->has_feature( 'responsive_styles' ) ) {
			unset( $attrs['style']['@tablet'], $attrs['style']['@mobile'] );
		}
		if ( ! $this->caps->has_feature( 'block_custom_css' ) ) {
			unset( $attrs['style']['css'] );
		}
		$visibility    = $attrs['metadata']['blockVisibility'] ?? null;
		$is_viewport   = is_array( $visibility );
		$drop_viewport = $is_viewport && ! $this->caps->has_feature( 'viewport_visibility' );
		$drop_hidden   = false === $visibility && ! $this->caps->has_feature( 'block_hidden' );
		if ( $drop_viewport || $drop_hidden ) {
			unset( $attrs['metadata']['blockVisibility'] );
		}
		$metadata_is_empty = isset( $attrs['metadata'] ) && array() === $attrs['metadata'];
		if ( $metadata_is_empty ) {
			unset( $attrs['metadata'] );
		}
		return $attrs;
	}

	/**
	 * From 6.9 the editor binds core/post-date to the post's date and saves the
	 * binding; add it so the saved markup matches.
	 *
	 * @param string               $name  Block name.
	 * @param array<string, mixed> $attrs Attributes.
	 * @return array<string, mixed>
	 */
	private function bind_post_date( string $name, array $attrs ): array {
		$is_post_date = 'core/post-date' === $name;
		$has_binding  = isset( $attrs['metadata']['bindings']['datetime'] );
		$can_bind     = $this->caps->has_feature( 'post_date_binding' );
		if ( ! $is_post_date || $has_binding || ! $can_bind ) {
			return $attrs;
		}
		$attrs['metadata']['bindings']['datetime'] = array(
			'source' => 'core/post-data',
			'args'   => array( 'field' => 'date' ),
		);
		return $attrs;
	}

	/**
	 * Lazily creates a markup instance.
	 *
	 * @param string $name Block name.
	 */
	private function markup( string $name ): Markup\BlockMarkup {
		if ( ! isset( $this->instances[ $name ] ) ) {
			$class         = self::MARKUP[ $name ] ?? null;
			$is_inner_only = in_array( $name, self::INNER_ONLY, true );
			$instance      = new Markup\DynamicLeaf( $name );
			if ( null !== $class ) {
				$instance = new $class();
			} elseif ( $is_inner_only ) {
				$instance = new Markup\InnerOnly( $name );
			}
			$this->instances[ $name ] = $instance;
		}
		return $this->instances[ $name ];
	}

	/**
	 * Names of all blocks with a markup class.
	 *
	 * @return array<int, string>
	 */
	public static function known_blocks(): array {
		return array_merge( array_keys( self::MARKUP ), self::DYNAMIC, self::INNER_ONLY );
	}
}
