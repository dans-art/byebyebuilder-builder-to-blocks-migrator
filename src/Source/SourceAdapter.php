<?php
/**
 * Contract for builder-specific readers (§3).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source;

use ByeByeBuilder\Detect\DetectResult;
use ByeByeBuilder\IR\Document;

defined( 'ABSPATH' ) || exit;

/**
 * One adapter per builder. Later milestones add render_fallback() (M2),
 * freeze() and inventory() (M4).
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
	 * Oldest supported builder version (D47).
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
	 * Whether a shortcode tag belongs to this builder (D38).
	 *
	 * @param string $tag Shortcode tag.
	 */
	public function owns_shortcode( string $tag ): bool;
}
