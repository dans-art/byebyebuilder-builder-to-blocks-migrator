<?php
/**
 * Contract for builder-specific readers.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source;

use ByeByeBuilder\Cleanup\Inventory;
use ByeByeBuilder\Detect\DetectResult;
use ByeByeBuilder\IR\Document;
use ByeByeBuilder\IR\Node;

defined( 'ABSPATH' ) || exit;

/**
 * One adapter per builder.
 */
interface SourceAdapter {

	/**
	 * 'avada' | 'elementor'.
	 */
	public function id(): string;

	/**
	 * Human name.
	 */
	public function label(): string;

	/**
	 * Builder code is loaded (needed for fallback rendering and freeze).
	 */
	public function is_available(): bool;

	/**
	 * Installed builder version, null when not installed.
	 */
	public function installed_version(): ?string;

	/**
	 * Oldest supported builder version.
	 */
	public function min_version(): string;

	/**
	 * Whether the post holds content of this builder, and which version wrote it.
	 *
	 * @param \WP_Post $post Post.
	 */
	public function detect( \WP_Post $post ): ?DetectResult;

	/**
	 * Parses the post into IR.
	 *
	 * @param \WP_Post $post Post.
	 * @throws ParseException When the builder data cannot be read.
	 */
	public function parse( \WP_Post $post ): Document;

	/**
	 * Builder post types holding saved templates, global elements and theme parts.
	 *
	 * @return array<int, string>
	 */
	public function template_post_types(): array;

	/**
	 * Whether a shortcode tag belongs to this builder.
	 *
	 * @param string $tag Shortcode tag.
	 */
	public function owns_shortcode( string $tag ): bool;

	/**
	 * The builder's own HTML for one node, unsanitised. '' when it cannot be rendered.
	 *
	 * @param Node     $node Node.
	 * @param \WP_Post $post Post the node belongs to.
	 */
	public function render_fallback( Node $node, \WP_Post $post ): string;

	/**
	 * The post's content area rendered by the builder, unsanitised (Phase A –
	 * Freeze). Never the theme header, footer or sidebars. '' when
	 * the builder code is not loaded.
	 *
	 * @param \WP_Post $post Post.
	 */
	public function freeze( \WP_Post $post ): string;

	/**
	 * Builder meta keys that switch a post to the builder (removed or reset on write).
	 *
	 * @return array<string, string|null> Meta key → value to write (null: delete).
	 */
	public function edit_mode_meta(): array;

	/**
	 * Whether a meta key belongs to the builder (not copied to second pages, kept in snapshots).
	 *
	 * @param string $key Meta key.
	 */
	public function owns_meta( string $key ): bool;

	/**
	 * Theme Builder parts (headers, footers, title bars, bodies) with their
	 * display conditions resolved to template slugs.
	 *
	 * @return array<int, \ByeByeBuilder\Theme\ThemePart>
	 */
	public function theme_parts(): array;

	/**
	 * Space the builder's theme puts above and below the content of a page.
	 *
	 * @param \WP_Post|null $post Page, or null for the site's value.
	 * @return array<string, string> Keys top and bottom, or an empty array for none.
	 */
	public function content_padding( ?\WP_Post $post = null ): array;

	/**
	 * Whether a header part is a side header (a column beside the page, not a
	 * bar above it), and how wide.
	 *
	 * @param \ByeByeBuilder\Theme\ThemePart $part Header part.
	 * @return array{side?: string, width?: string} Keys side (left or right) and width (CSS length), or an empty array for a header on top.
	 */
	public function side_header( \ByeByeBuilder\Theme\ThemePart $part ): array;

	/**
	 * The builder's responsive breakpoints in px (largest width of each
	 * viewport), written to the target theme's viewport settings.
	 *
	 * @return array{mobile: int, tablet: int}
	 */
	public function breakpoints(): array;

	/**
	 * Site-wide styles (background, text, links, buttons, headings) per
	 * element, see SiteStyles; written to the target theme's styles.
	 *
	 * @return array<string, array<string, string>>
	 */
	public function site_styles(): array;

	/**
	 * The builder's global CSS custom properties (name with -- → value), e.g.
	 * Elementor's --e-global-color-primary; theme CSS that is carried over
	 * may use them.
	 *
	 * @return array<string, string>
	 */
	public function css_variables(): array;

	/**
	 * Fonts used by the site styles, the saved templates and the given posts.
	 *
	 * @param array<int, int> $post_ids Post IDs.
	 */
	public function fonts( array $post_ids ): \ByeByeBuilder\Fonts\FontUsage;

	/**
	 * Fonts the builder keeps as files on the site (custom fonts, locally
	 * hosted Google Fonts): lowercase family name → faces.
	 *
	 * @return array<string, array<int, array{weight: string, style: string, file: string, range: string}>>
	 */
	public function local_fonts(): array;

	/**
	 * The builder's site-wide custom CSS (Elementor Pro Site Settings, Avada
	 * Global Options). Rules for classes and IDs of the converted content are
	 * carried over like the old theme's CSS.
	 *
	 * @return array<int, string>
	 */
	public function site_css(): array;

	/**
	 * What the builder leaves behind, for Remove Dependency.
	 */
	public function inventory(): Inventory;
}
