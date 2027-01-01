<?php
/**
 * Composes template markup from planned parts.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Theme;

use ByeByeBuilder\Blocks\Block;
use ByeByeBuilder\Blocks\Factory;
use ByeByeBuilder\Blocks\Serializer;

defined( 'ABSPATH' ) || exit;

/**
 * A template with a converted body is header part + `main` group + footer
 * part. Without a body, the theme's own template (or the next one in the
 * hierarchy) is reused and only its header/footer parts are swapped, so the
 * theme's design stays.
 */
final class TemplateBuilder {

	/**
	 * Creates the builder.
	 *
	 * @param Factory    $factory      Block factory for the target version.
	 * @param ThemeFiles $theme        Target theme.
	 * @param bool       $static_front Whether the front page shows a static page.
	 */
	public function __construct(
		private readonly Factory $factory,
		private readonly ThemeFiles $theme,
		private readonly bool $static_front = true,
	) {}

	/**
	 * Template markup.
	 *
	 * @param array{slug: string, header: string, footer: string, title_bar: ThemePart|null, body: ThemePart|null} $template  Planned template.
	 * @param array<int, array<int, Block>>                                                                        $converted Source part ID → converted blocks.
	 * @param array<int, string>                                                                                   $hidden    Blocks the pages it shows hide, e.g. core/post-title: left out of the theme's template.
	 * @param array<string, string>                                                                                $padding Space above and below the content (keys top, bottom).
	 * @param bool                                                                                                 $owns_frame Header and footer both come from the builder.
	 * @param array<int, Block>                                                                                    $plain     Content in the design of the builder's theme, for templates without one from the builder.
	 * @return array{markup: string, base: string, errors: array<int, string>}
	 */
	public function build( array $template, array $converted, array $hidden = array(), array $padding = array(), bool $owns_frame = false, array $plain = array() ): array {
		$title_bar = null !== $template['title_bar'] ? ( $converted[ $template['title_bar']->id ] ?? array() ) : array();
		if ( null !== $template['body'] ) {
			return $this->with_body( $template, $title_bar, $converted[ $template['body']->id ] ?? array(), $padding );
		}
		if ( array() !== $plain ) {
			return $this->with_body( $template, array(), $plain );
		}
		$is_plain = null === $template['title_bar'] && PlainTemplate::has( $template['slug'] );
		if ( $is_plain ) {
			return $this->with_body( $template, array(), PlainTemplate::blocks( $template['slug'], $this->factory, $hidden ) );
		}
		$base = $this->base( $template['slug'] );
		if ( null === $base ) {
			return array(
				'markup' => '',
				'base'   => '',
				'errors' => array( 'the target theme has no template to start from' ),
			);
		}
		return array(
			'markup' => $this->swap_parts( (string) $this->theme->template( $base ), $template, $title_bar, $hidden, $padding, $owns_frame ),
			'base'   => $base,
			'errors' => array(),
		);
	}

	/**
	 * Puts the header part in a column beside the rest of the template, as a
	 * builder's side header: core/columns, so it stacks above the page on
	 * small screens like the builder's header does.
	 *
	 * @param string                               $markup      Template markup.
	 * @param array{side?: string, width?: string} $side_header Keys side (left or right) and width; empty for a header on top.
	 */
	public function beside_header( string $markup, array $side_header ): string {
		$side    = (string) ( $side_header['side'] ?? '' );
		$is_side = in_array( $side, array( 'left', 'right' ), true );
		if ( ! $is_side || '' === $markup ) {
			return $markup;
		}
		$blocks = array_values( array_filter( parse_blocks( $markup ), static fn( array $block ): bool => ! self::is_whitespace( $block ) ) );
		$at     = null;
		foreach ( $blocks as $index => $block ) {
			$is_part   = 'core/template-part' === $block['blockName'];
			$by_tag    = 'header' === ( $block['attrs']['tagName'] ?? '' );
			$is_header = $by_tag || ThemePart::HEADER === self::part_role( (array) $block['attrs'] );
			if ( $is_part && $is_header ) {
				$at = $index;
				break;
			}
		}
		$rest = null !== $at ? array_slice( $blocks, $at + 1 ) : array();
		if ( array() === $rest ) {
			return $markup;
		}
		$header_column = self::filled( $this->column( (string) ( $side_header['width'] ?? '' ) ), array( $blocks[ $at ] ) );
		$page_column   = self::filled( $this->column( '' ), $rest );
		$columns       = 'left' === $side ? array( $header_column, $page_column ) : array( $page_column, $header_column );
		$shell         = parse_blocks(
			Serializer::serialize(
				array(
					$this->factory->make(
						'core/columns',
						array(
							'style' => array(
								'spacing' => array(
									'blockGap' => array( 'left' => '0' ),
									'margin'   => array(
										'top'    => '0',
										'bottom' => '0',
									),
								),
							),
						),
						array( $this->factory->make( 'core/column' ), $this->factory->make( 'core/column' ) )
					),
				)
			)
		)[0];
		$wrapper       = self::filled( $shell, $columns );
		return self::serialize( array_merge( array_slice( $blocks, 0, $at ), array( $wrapper ) ) );
	}

	/**
	 * An empty core/column, parsed; with a fixed width when one is given.
	 *
	 * @param string $width CSS length, or '' for the rest of the row.
	 * @return array<string, mixed>
	 */
	private function column( string $width ): array {
		$attrs = '' !== $width ? array( 'width' => $width ) : array();
		// A placeholder keeps the wrapper's opening and closing HTML apart.
		$block = $this->factory->make( 'core/column', $attrs, array( $this->factory->make( 'core/spacer' ) ) );
		return parse_blocks( Serializer::serialize( array( $block ) ) )[0];
	}

	/**
	 * A parsed wrapper block with other inner blocks: its first and last HTML
	 * chunks stay, the inner blocks go between them.
	 *
	 * @param array<string, mixed>             $wrapper Parsed block.
	 * @param array<int, array<string, mixed>> $inner   Parsed blocks.
	 * @return array<string, mixed>
	 */
	private static function filled( array $wrapper, array $inner ): array {
		$content = (array) $wrapper['innerContent'];
		$open    = (string) ( $content[0] ?? '' );
		$close   = (string) ( $content[ count( $content ) - 1 ] ?? '' );
		$middle  = array();
		foreach ( array_keys( $inner ) as $index ) {
			if ( $index > 0 ) {
				$middle[] = "\n\n";
			}
			$middle[] = null;
		}
		$wrapper['innerBlocks']  = array_values( $inner );
		$wrapper['innerContent'] = array_merge( array( $open ), $middle, array( $close ) );
		$wrapper['innerHTML']    = $open . $close;
		return $wrapper;
	}

	/**
	 * Header part + main (title bar + body) + footer part.
	 *
	 * @param array{slug: string, header: string, footer: string, title_bar: ThemePart|null, body: ThemePart|null} $template  Template.
	 * @param array<int, Block>                                                                                    $title_bar Title bar blocks.
	 * @param array<int, Block>                                                                                    $body      Body blocks.
	 * @param array<string, string>                                                                                $padding Space above and below the content (keys top, bottom).
	 * @return array{markup: string, base: string, errors: array<int, string>}
	 */
	private function with_body( array $template, array $title_bar, array $body, array $padding = array() ): array {
		// A body that places the header / footer itself (e.g. an Elementor template widget)
		// keeps those parts, moved out of <main>; the condition-based parts are not added again.
		$found  = array();
		$body   = $this->take_parts( $body, $found );
		$blocks = array();
		if ( isset( $found['header'] ) ) {
			$blocks[] = $found['header'];
		} elseif ( '' !== $template['header'] ) {
			$blocks[] = $this->part_block( $template['header'], 'header' );
		}
		if ( array() !== $padding && array() !== $body ) {
			$inner = array(
				'style'  => array( 'spacing' => array( 'padding' => $padding ) ),
				'layout' => array( 'type' => 'default' ),
			);
			$body  = array( $this->factory->make( 'core/group', $inner, $body ) );
		}
		// Builders put the content right below the header, without the block theme's gap.
		$blocks[] = $this->factory->make(
			'core/group',
			array(
				'tagName' => 'main',
				'style'   => array( 'spacing' => array( 'margin' => array( 'top' => '0' ) ) ),
				'layout'  => array( 'type' => 'default' ),
			),
			array_merge( $title_bar, $body )
		);
		if ( isset( $found['footer'] ) ) {
			$blocks[] = $found['footer'];
		} elseif ( '' !== $template['footer'] ) {
			$blocks[] = $this->part_block( $template['footer'], 'footer' );
		}
		$markup = Serializer::serialize( $blocks );
		return array(
			'markup' => $markup,
			'base'   => '',
			'errors' => Serializer::round_trip_errors( $markup, $blocks ),
		);
	}

	/**
	 * Removes header / footer template-part blocks from a block tree (first of
	 * each area wins) and empties wrappers left without content.
	 *
	 * @param array<int, Block>    $blocks Blocks.
	 * @param array<string, Block> $found  Area → part block (by reference).
	 * @return array<int, Block>
	 */
	private function take_parts( array $blocks, array &$found ): array {
		$kept = array();
		foreach ( $blocks as $block ) {
			$area     = (string) ( $block->attrs['tagName'] ?? '' );
			$is_area  = in_array( $area, array( 'header', 'footer' ), true );
			$is_part  = 'core/template-part' === $block->name;
			$is_frame = $is_part && $is_area;
			if ( $is_frame ) {
				$found[ $area ] ??= $block;
				continue;
			}
			if ( array() === $block->inner_blocks ) {
				$kept[] = $block;
				continue;
			}
			$inner = $this->take_parts( $block->inner_blocks, $found );
			if ( array() === $inner ) {
				continue;
			}
			$kept[] = count( $inner ) === count( $block->inner_blocks ) ? $block : $this->factory->make( $block->name, $block->input, $inner );
		}
		return $kept;
	}

	/**
	 * Template part block.
	 *
	 * @param string $slug Part slug.
	 * @param string $area header or footer.
	 */
	private function part_block( string $slug, string $area ): Block {
		return $this->factory->make(
			'core/template-part',
			array(
				'slug'    => $slug,
				'tagName' => $area,
			)
		);
	}

	/**
	 * First theme template for a slug or its fallbacks.
	 *
	 * @param string $slug Slug.
	 */
	public function base( string $slug ): ?string {
		$available = $this->theme->template_slugs();
		foreach ( array_merge( array( $slug ), Hierarchy::fallbacks( $slug, $this->static_front ) ) as $candidate ) {
			if ( in_array( $candidate, $available, true ) ) {
				return $candidate;
			}
		}
		return null;
	}

	/**
	 * Theme template with header/footer parts replaced or removed, and the
	 * title bar placed at the start of `main`.
	 *
	 * @param string                                                                                               $markup    Theme template.
	 * @param array{slug: string, header: string, footer: string, title_bar: ThemePart|null, body: ThemePart|null} $template  Template.
	 * @param array<int, Block>                                                                                    $title_bar Title bar blocks.
	 * @param array<int, string>                                                                                   $hidden    Blocks to leave out.
	 * @param array<string, string>                                                                                $padding Space above and below the content (keys top, bottom).
	 * @param bool                                                                                                 $owns_frame Header and footer both come from the builder.
	 */
	private function swap_parts( string $markup, array $template, array $title_bar, array $hidden = array(), array $padding = array(), bool $owns_frame = false ): string {
		$blocks = self::drop_removed( $this->replace_parts( parse_blocks( $markup ), $template ) );
		if ( array() !== $hidden ) {
			$blocks = self::drop_removed( self::mark_hidden( $blocks, $hidden ) );
		}
		if ( $owns_frame ) {
			$blocks = array_values( array_filter( $blocks, static fn( array $block ): bool => ! self::is_extra_part( $block ) ) );
		}
		if ( array() !== $padding ) {
			$blocks = self::pad_content( $blocks, $padding );
		}
		if ( array() !== $title_bar ) {
			$extra  = parse_blocks( Serializer::serialize( $title_bar ) );
			$extra  = array_values( array_filter( $extra, static fn( array $block ): bool => null !== $block['blockName'] ) );
			$placed = false;
			$blocks = $this->prepend_to_main( $blocks, $extra, $placed );
			if ( ! $placed ) {
				$blocks = array_merge( $extra, $blocks );
			}
		}
		return self::serialize( $blocks );
	}

	/**
	 * Whether a block is a template part of the theme next to the header and
	 * footer (e.g. a search bar); the builder's pages do not have it.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 */
	private static function is_extra_part( array $block ): bool {
		$is_part = 'core/template-part' === $block['blockName'];
		return $is_part && null === self::part_role( (array) $block['attrs'] );
	}

	/**
	 * Whether a template of the theme has such a part at its top level.
	 *
	 * @param string $markup Template markup.
	 */
	public static function has_extra_part( string $markup ): bool {
		return array() !== array_filter( parse_blocks( $markup ), static fn( array $block ): bool => self::is_extra_part( $block ) );
	}

	/**
	 * Gives the post content the space above and below the old theme put around it.
	 *
	 * @param array<int, array<string, mixed>> $blocks  Parsed blocks.
	 * @param array<string, string>            $padding Keys top and bottom.
	 * @return array<int, array<string, mixed>>
	 */
	private static function pad_content( array $blocks, array $padding ): array {
		foreach ( $blocks as $index => $block ) {
			$has_own = isset( $block['attrs']['style']['spacing']['padding'] );
			if ( 'core/post-content' === $block['blockName'] && ! $has_own ) {
				$blocks[ $index ]['attrs']['style']['spacing']['padding'] = $padding;
				continue;
			}
			$blocks[ $index ]['innerBlocks'] = self::pad_content( $block['innerBlocks'], $padding );
		}
		return $blocks;
	}

	/**
	 * Serializes parsed blocks with the editor's spacing: no whitespace inside
	 * wrappers around inner blocks, a blank line between blocks. Theme files
	 * are often indented; this keeps the Site Editor from re-saving them.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 */
	private static function serialize( array $blocks ): string {
		$blocks = array_filter( $blocks, static fn( array $block ): bool => ! self::is_whitespace( $block ) );
		$out    = array();
		foreach ( $blocks as $block ) {
			$out[] = serialize_block( self::tidy( $block ) );
		}
		return implode( "\n\n", $out );
	}

	/**
	 * Normalizes whitespace in a block's innerContent, recursively: the
	 * wrapper starts and ends on its own line, inner blocks touch the
	 * wrapper and are separated by a blank line.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 * @return array<string, mixed>
	 */
	private static function tidy( array $block ): array {
		$block['innerBlocks'] = array_map( array( self::class, 'tidy' ), $block['innerBlocks'] );
		$content              = $block['innerContent'];
		$count                = count( $content );
		$has_html             = '' !== trim( (string) ( $block['innerHTML'] ?? '' ) );
		if ( ! $has_html ) {
			return $block;
		}
		foreach ( $content as $index => $chunk ) {
			if ( null === $chunk ) {
				continue;
			}
			$before_block = $index + 1 < $count && null === $content[ $index + 1 ];
			$after_block  = $index > 0 && null === $content[ $index - 1 ];
			$is_blank     = '' === trim( $chunk );
			if ( $is_blank && $before_block && $after_block ) {
				$content[ $index ] = "\n\n";
				continue;
			}
			if ( $before_block ) {
				$chunk = rtrim( $chunk );
			}
			if ( $after_block ) {
				$chunk = ltrim( $chunk );
			}
			$content[ $index ] = $chunk;
		}
		// The editor puts the wrapper on its own lines: "-->\n<div>…</div>\n<!--".
		$last = $count - 1;
		if ( null !== $content[0] ) {
			$content[0] = "\n" . ltrim( $content[0] );
		}
		if ( null !== $content[ $last ] ) {
			$content[ $last ] = rtrim( $content[ $last ] ) . "\n";
		}
		$block['innerContent'] = $content;
		return $block;
	}

	/**
	 * Whether a parsed block is whitespace between blocks.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 */
	private static function is_whitespace( array $block ): bool {
		return null === $block['blockName'] && '' === trim( (string) $block['innerHTML'] );
	}

	/**
	 * Replaces header/footer template parts; '' marks them for removal (the
	 * caller drops the markers).
	 *
	 * @param array<int, array<string, mixed>>                                                                     $blocks   Parsed blocks.
	 * @param array{slug: string, header: string, footer: string, title_bar: ThemePart|null, body: ThemePart|null} $template Template.
	 * @return array<int, array<string, mixed>>
	 */
	private function replace_parts( array $blocks, array $template ): array {
		$out = array();
		foreach ( $blocks as $block ) {
			$is_part = 'core/template-part' === $block['blockName'];
			$role    = $is_part ? self::part_role( (array) $block['attrs'] ) : null;
			if ( null !== $role ) {
				$slug = $template[ $role ];
				if ( '' === $slug ) {
					$out[] = self::removed();
					continue;
				}
				$block['attrs']['slug'] = $slug;
				unset( $block['attrs']['theme'] );
			}
			if ( array() !== $block['innerBlocks'] ) {
				$block = self::without_removed( $block, $this->replace_parts( $block['innerBlocks'], $template ) );
			}
			$out[] = $block;
		}
		return $out;
	}

	/**
	 * Sets a block's inner blocks, dropping removed ones and their placeholders.
	 *
	 * @param array<string, mixed>             $block    Parent block.
	 * @param array<int, array<string, mixed>> $children Children with removal markers.
	 * @return array<string, mixed>
	 */
	private static function without_removed( array $block, array $children ): array {
		$content = array();
		$index   = 0;
		foreach ( $block['innerContent'] as $chunk ) {
			if ( null !== $chunk ) {
				$content[] = $chunk;
				continue;
			}
			$is_removed = '__removed' === ( $children[ $index ]['blockName'] ?? '' );
			if ( ! $is_removed ) {
				$content[] = null;
			}
			++$index;
		}
		$block['innerContent'] = $content;
		$block['innerBlocks']  = self::drop_removed( $children );
		return $block;
	}

	/**
	 * Which role a theme template part plays: by area, else by slug.
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private static function part_role( array $attrs ): ?string {
		$area = (string) ( $attrs['area'] ?? '' );
		$slug = (string) ( $attrs['slug'] ?? '' );
		foreach ( array( ThemePart::HEADER, ThemePart::FOOTER ) as $role ) {
			$by_area = $role === $area;
			$by_slug = '' === $area && ( $role === $slug || str_starts_with( $slug, $role . '-' ) );
			if ( $by_area || $by_slug ) {
				return $role;
			}
		}
		return null;
	}

	/**
	 * Inserts blocks at the start of the first `main` group.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 * @param array<int, array<string, mixed>> $extra  Blocks to insert.
	 * @param bool                             $placed Set once inserted.
	 * @return array<int, array<string, mixed>>
	 */
	private function prepend_to_main( array $blocks, array $extra, bool &$placed ): array {
		foreach ( $blocks as $index => $block ) {
			if ( $placed ) {
				break;
			}
			$is_main = 'main' === ( $block['attrs']['tagName'] ?? '' );
			if ( $is_main ) {
				$block['innerBlocks']  = array_merge( $extra, $block['innerBlocks'] );
				$opening               = array_shift( $block['innerContent'] );
				$block['innerContent'] = array_merge( array( $opening ), array_fill( 0, count( $extra ), null ), $block['innerContent'] );
				$blocks[ $index ]      = $block;
				$placed                = true;
				break;
			}
			if ( array() !== $block['innerBlocks'] ) {
				$block['innerBlocks'] = $this->prepend_to_main( $block['innerBlocks'], $extra, $placed );
				$blocks[ $index ]     = $block;
			}
		}
		return $blocks;
	}

	/**
	 * Marker for a removed block.
	 *
	 * @return array<string, mixed>
	 */
	private static function removed(): array {
		return array( 'blockName' => '__removed' );
	}

	/**
	 * Drops removal markers from a block list and from parents' innerContent.
	 *
	 * @param array<int, array<string, mixed>> $blocks Blocks.
	 * @return array<int, array<string, mixed>>
	 */
	/**
	 * Marks the hidden blocks (post title, featured image; outside query
	 * loops) as removed, keeping positions so the parents' inner content
	 * stays aligned.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 * @param array<int, string>               $hidden Block names.
	 * @return array<int, array<string, mixed>>
	 */
	private static function mark_hidden( array $blocks, array $hidden ): array {
		$marked = array();
		foreach ( $blocks as $block ) {
			$is_hidden = in_array( $block['blockName'], $hidden, true );
			if ( $is_hidden ) {
				$marked[] = array(
					'blockName'    => '__removed',
					'attrs'        => array(),
					'innerBlocks'  => array(),
					'innerHTML'    => '',
					'innerContent' => array(),
				);
				continue;
			}
			// Titles and images inside a query loop belong to the listed posts.
			$is_loop   = 'core/query' === $block['blockName'];
			$has_inner = array() !== $block['innerBlocks'];
			if ( ! $is_loop && $has_inner ) {
				$block = self::without_removed( $block, self::mark_hidden( $block['innerBlocks'], $hidden ) );
			}
			$marked[] = $block;
		}
		return $marked;
	}

	/**
	 * Blocks without the ones marked as removed.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 * @return array<int, array<string, mixed>>
	 */
	private static function drop_removed( array $blocks ): array {
		return array_values( array_filter( $blocks, static fn( array $block ): bool => '__removed' !== $block['blockName'] ) );
	}
}
