<?php
/**
 * One element of the builder-neutral tree.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\IR;

defined( 'ABSPATH' ) || exit;

/**
 * IR node (§3).
 */
final class Node {

	/**
	 * Normalized IR types; one per row of the §6 mapping table.
	 */
	public const TYPES = array(
		'container',
		'columns',
		'column',
		'heading',
		'text',
		'image',
		'button',
		'icon',
		'list',
		'divider',
		'spacer',
		'video',
		'gallery',
		'tabs',
		'accordion',
		'quote',
		'table',
		'alert',
		'feature_box',
		'social_links',
		'breadcrumbs',
		'post_grid',
		'raw_html',
		'shortcode',
		'global',
		'theme_element',
		'form',
		'slider',
		'dynamic',
		'unknown',
	);

	/**
	 * Report notes.
	 *
	 * @var array<int, string>
	 */
	private array $notes = array();

	/**
	 * Creates a node.
	 *
	 * @param string               $type       IR type (self::TYPES).
	 * @param SourceInfo           $source     Origin.
	 * @param array<string, mixed> $props      Normalized content values.
	 * @param StyleSet             $styles     Styles.
	 * @param Visibility           $visibility Per-device visibility.
	 * @param array<int, Node>     $children   Child nodes.
	 * @param array<string, mixed> $raw        Original data, kept for fallback rendering.
	 * @param string               $path       Node path for errors ('0/2/1').
	 */
	public function __construct(
		public readonly string $type,
		public readonly SourceInfo $source,
		public readonly array $props = array(),
		public readonly StyleSet $styles = new StyleSet(),
		public readonly Visibility $visibility = new Visibility(),
		public readonly array $children = array(),
		public readonly array $raw = array(),
		public readonly string $path = '',
	) {}

	/**
	 * The same node as a part of another document, so it is no longer a
	 * section of its own page.
	 *
	 * @param string $prefix Path it stands in.
	 */
	public function inside( string $prefix ): self {
		$children = array_map( static fn( Node $child ): Node => $child->inside( $prefix ), $this->children );
		$copy     = new self( $this->type, $this->source, $this->props, $this->styles, $this->visibility, $children, $this->raw, $prefix . '/' . $this->path );
		foreach ( $this->notes as $note ) {
			$copy->add_note( $note );
		}
		return $copy;
	}

	/**
	 * Adds a report note.
	 *
	 * @param string $note Note.
	 */
	public function add_note( string $note ): self {
		$this->notes[] = $note;
		return $this;
	}

	/**
	 * Report notes.
	 *
	 * @return array<int, string>
	 */
	public function notes(): array {
		return $this->notes;
	}

	/**
	 * Short human label for reports: element name plus a text excerpt.
	 */
	public function label(): string {
		$text = (string) ( $this->props['label'] ?? $this->props['text'] ?? $this->props['title'] ?? '' );
		if ( '' === $text && isset( $this->props['html'] ) ) {
			$text = (string) $this->props['html'];
		}
		$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) ) );
		return '' === $text ? $this->source->element : $this->source->element . ': ' . mb_strimwidth( $text, 0, 60, '…' );
	}
}
