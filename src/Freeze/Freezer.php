<?php
/**
 * Renders a post's builder content to static HTML for Phase A – Freeze (§10, D14, D39).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Freeze;

use ByeByeBuilder\Convert\HtmlSanitizer;
use ByeByeBuilder\Detect\Detector;
use ByeByeBuilder\Source\Avada\AvadaAdapter;
use ByeByeBuilder\Source\SourceAdapter;

defined( 'ABSPATH' ) || exit;

/**
 * Builder shortcodes are rendered by the builder; every other shortcode is
 * protected with a placeholder while rendering and put back as written
 * afterwards, so WordPress still runs it when the page is shown (D38).
 */
final class Freezer {

	/**
	 * Builder shortcodes in content (§10: fusion_*, awb_*, elementor-template).
	 */
	public const SHORTCODE_PATTERN = '/\[(?:fusion_|awb_|elementor-template)/';

	/**
	 * Protected shortcodes of the current render, by placeholder.
	 *
	 * @var array<string, string>
	 */
	private array $protected = array();

	/**
	 * Creates the freezer.
	 *
	 * @param Detector $detector Detector (decides which shortcodes belong to a builder).
	 */
	public function __construct( private readonly Detector $detector ) {}

	/**
	 * Whether content holds builder shortcodes.
	 *
	 * @param string $content Content.
	 */
	public static function has_builder_shortcodes( string $content ): bool {
		return 1 === preg_match( self::SHORTCODE_PATTERN, $content );
	}

	/**
	 * Block markup that replaces a builder page: its content area as one core/html block.
	 *
	 * @param SourceAdapter $adapter Builder that wrote the page.
	 * @param \WP_Post      $post    Post.
	 * @throws \RuntimeException When the builder renders nothing.
	 */
	public function builder_page( SourceAdapter $adapter, \WP_Post $post ): string {
		$html = $this->protected_render( static fn(): string => $adapter->freeze( $post ) );
		if ( '' === trim( $html ) ) {
			throw new \RuntimeException( 'The builder rendered no content.' );
		}
		return self::html_block( $html );
	}

	/**
	 * Content with its stray builder shortcodes rendered. Classic content
	 * becomes one core/html block; block content keeps its blocks and only the
	 * shortcodes are replaced (a core/shortcode block that holds one becomes core/html).
	 *
	 * @param \WP_Post $post Post.
	 */
	public function stray_shortcodes( \WP_Post $post ): string {
		$content = (string) $post->post_content;
		if ( ! has_blocks( $content ) ) {
			$html = $this->protected_render(
				static fn(): string => AvadaAdapter::with_global_post(
					$post,
					static fn(): string => do_shortcode( shortcode_unautop( wpautop( $content ) ) )
				)
			);
			return self::html_block( $html );
		}

		$blocks = array_map(
			fn( array $block ): array => $this->freeze_block( $block, $post ),
			parse_blocks( $content )
		);
		return serialize_blocks( $blocks );
	}

	/**
	 * One parsed block with its builder shortcodes rendered, inner blocks included.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 * @param \WP_Post             $post  Post.
	 * @return array<string, mixed>
	 */
	private function freeze_block( array $block, \WP_Post $post ): array {
		$is_shortcode = 'core/shortcode' === ( $block['blockName'] ?? '' );
		$inner_html   = (string) ( $block['innerHTML'] ?? '' );
		if ( $is_shortcode && self::has_builder_shortcodes( $inner_html ) ) {
			$html = trim( $this->render_shortcodes( $inner_html, $post ) );
			return array(
				'blockName'    => 'core/html',
				'attrs'        => array(),
				'innerBlocks'  => array(),
				'innerHTML'    => $html,
				'innerContent' => array( $html ),
			);
		}
		$block['innerBlocks'] = array_map(
			fn( array $inner ): array => $this->freeze_block( $inner, $post ),
			(array) ( $block['innerBlocks'] ?? array() )
		);
		// Inline occurrences in the block's own HTML: only the builder shortcodes are replaced.
		$block['innerContent'] = array_map(
			fn( $chunk ) => is_string( $chunk ) ? $this->replace_inline( $chunk, $post ) : $chunk,
			(array) ( $block['innerContent'] ?? array() )
		);
		$block['innerHTML']    = $this->replace_inline( $inner_html, $post );
		return $block;
	}

	/**
	 * Replaces the builder shortcodes in a piece of HTML with their rendered output.
	 *
	 * @param string   $html HTML.
	 * @param \WP_Post $post Post.
	 */
	private function replace_inline( string $html, \WP_Post $post ): string {
		if ( ! self::has_builder_shortcodes( $html ) ) {
			return $html;
		}
		$tags = array_values(
			array_filter(
				array_keys( (array) ( $GLOBALS['shortcode_tags'] ?? array() ) ),
				fn( $tag ): bool => $this->detector->is_builder_shortcode( (string) $tag )
			)
		);
		if ( array() === $tags ) {
			return $html;
		}
		return (string) preg_replace_callback(
			'/' . get_shortcode_regex( $tags ) . '/',
			fn( array $found ): string => $this->render_shortcodes( $found[0], $post ),
			$html
		);
	}

	/**
	 * Renders shortcodes in post context with the protection on, sanitised.
	 *
	 * @param string   $text Text with shortcodes.
	 * @param \WP_Post $post Post.
	 */
	private function render_shortcodes( string $text, \WP_Post $post ): string {
		return $this->protected_render(
			static fn(): string => AvadaAdapter::with_global_post( $post, static fn(): string => do_shortcode( $text ) )
		);
	}

	/**
	 * Runs a render with third-party shortcodes protected, then sanitises the
	 * HTML (scripts, styles, data-*; §10) and puts the protected shortcodes back.
	 *
	 * @param \Closure $render Returns HTML.
	 */
	public function protected_render( \Closure $render ): string {
		$this->protected = array();
		$filter          = array( $this, 'protect' );
		add_filter( 'pre_do_shortcode_tag', $filter, 1, 4 );
		try {
			$html = (string) $render();
		} finally {
			remove_filter( 'pre_do_shortcode_tag', $filter, 1 );
		}
		$html = HtmlSanitizer::clean( $html );
		return strtr( $html, $this->protected );
	}

	/**
	 * Filter: a placeholder instead of a third-party shortcode's output.
	 *
	 * @param false|string         $output Short-circuit output.
	 * @param string               $tag    Shortcode tag.
	 * @param array<string, mixed> $attrs  Attributes.
	 * @param array<int, string>   $found  Regex match; [0] is the shortcode as written.
	 * @return false|string
	 */
	public function protect( $output, string $tag, $attrs, array $found ) {
		unset( $attrs );
		$is_builder = $this->detector->is_builder_shortcode( $tag );
		if ( false !== $output || $is_builder ) {
			return $output;
		}
		$placeholder                     = 'BBBFREEZE' . count( $this->protected ) . 'X' . wp_generate_password( 8, false );
		$this->protected[ $placeholder ] = (string) $found[0];
		return $placeholder;
	}

	/**
	 * One core/html block.
	 *
	 * @param string $html HTML.
	 */
	public static function html_block( string $html ): string {
		return serialize_block(
			array(
				'blockName'    => 'core/html',
				'attrs'        => array(),
				'innerBlocks'  => array(),
				'innerHTML'    => trim( $html ),
				'innerContent' => array( trim( $html ) ),
			)
		);
	}
}
