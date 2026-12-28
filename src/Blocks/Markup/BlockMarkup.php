<?php
/**
 * Base class for the per-block markup builders (PHP serializer).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Blocks\Markup;

use ByeByeBuilder\Blocks\Block;
use ByeByeBuilder\Blocks\Html;
use ByeByeBuilder\Blocks\Supports;
use ByeByeBuilder\Capabilities\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * One subclass per core block. Builds the exact save() HTML of the WordPress
 * version the capability layer targets; core's serialize_block() writes the
 * comment delimiters. Version differences are handled inside each class with
 * $this->caps->wp_at_least() and are proven by the parity gate.
 */
abstract class BlockMarkup {

	/**
	 * Target capabilities of the current build() call.
	 *
	 * @var Capabilities
	 */
	protected Capabilities $caps;

	/**
	 * Builds the block for a target.
	 *
	 * @param array<string, mixed> $attrs Attributes, including sourced ones (content, url, …).
	 * @param array<int, Block>    $inner Inner blocks.
	 * @param Capabilities         $caps  Target capabilities (decides the markup version).
	 */
	final public function build( array $attrs, array $inner, Capabilities $caps ): Block {
		$this->caps = $caps;
		return $this->render( $attrs, $inner )->with_input( $attrs );
	}

	/**
	 * Block name, e.g. core/paragraph.
	 */
	abstract public function name(): string;

	/**
	 * Builds the block; $this->caps is set.
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param array<int, Block>    $inner Inner blocks.
	 */
	abstract protected function render( array $attrs, array $inner ): Block;

	/**
	 * Attributes that live in the HTML, not in the comment.
	 *
	 * @return array<int, string>
	 */
	protected function sourced(): array {
		return array();
	}

	/**
	 * HTML attributes of an element, in the order the editor's save filters add
	 * them: save() props, align, anchor, aria-label, custom class name, generated
	 * class name, border/color/font classes, custom CSS marker, inline style.
	 *
	 * @param array<string, mixed> $save  Props save() passes, in order ('class' may be a list).
	 * @param array<string, mixed> $attrs Block attributes.
	 * @param array<string, mixed> $opts  generated (string), groups (support groups on this element),
	 *                                    align/anchor/class_name (bool, default true),
	 *                                    after_align (classes added right after align).
	 * @return array<string, mixed>
	 */
	protected function props( array $save, array $attrs, array $opts = array() ): array {
		$groups = (array) ( $opts['groups'] ?? Supports::ALL );
		$props  = $save;
		if ( isset( $props['class'] ) ) {
			$props['class'] = is_array( $props['class'] ) ? $props['class'] : array( (string) $props['class'] );
		}
		$use_align  = (bool) ( $opts['align'] ?? true );
		$use_anchor = (bool) ( $opts['anchor'] ?? true );
		$use_class  = (bool) ( $opts['class_name'] ?? true );
		if ( $use_align && ! empty( $attrs['align'] ) ) {
			self::add_classes( $props, array( 'align' . $attrs['align'] ) );
		}
		self::add_classes( $props, (array) ( $opts['after_align'] ?? array() ) );
		if ( $use_anchor && ! empty( $attrs['anchor'] ) ) {
			$props['id'] = (string) $attrs['anchor'];
		}
		if ( ! empty( $attrs['ariaLabel'] ) ) {
			$props['aria-label'] = (string) $attrs['ariaLabel'];
		}
		if ( $use_class && ! empty( $attrs['className'] ) ) {
			self::add_classes( $props, explode( ' ', (string) $attrs['className'] ) );
		}
		if ( ! empty( $opts['generated'] ) ) {
			$props['class'] = array_merge( array( (string) $opts['generated'] ), $props['class'] ?? array() );
		}
		// The editor adds the custom CSS class before the style support classes.
		$has_css      = self::has_custom_css( (array) ( $attrs['style'] ?? array() ), $this->name(), $this->caps->has_feature( 'responsive_css' ) );
		$supports_css = $this->caps->has_feature( 'block_custom_css' );
		if ( $has_css && $supports_css ) {
			self::add_classes( $props, array( 'has-custom-css' ) );
		}
		if ( in_array( 'border', $groups, true ) ) {
			self::add_classes( $props, Supports::border_classes( $attrs ) );
		}
		if ( in_array( 'color', $groups, true ) ) {
			self::add_classes( $props, Supports::color_classes( $attrs ) );
		}
		if ( in_array( 'typography', $groups, true ) ) {
			self::add_classes( $props, array_merge( Supports::font_family_classes( $attrs ), Supports::font_size_classes( $attrs ) ) );
		}
		$css        = Supports::inline_style( $attrs, $groups );
		$save_style = (string) ( $props['style'] ?? '' );
		if ( '' !== $css ) {
			$props['style'] = '' !== $save_style ? $css . ';' . $save_style : $css;
		}
		if ( isset( $props['class'] ) ) {
			$props['class'] = Html::classes( $props['class'] );
		}
		return $props;
	}

	/**
	 * Whether the block has custom CSS the way the editor counts it (its
	 * custom CSS support adds has-custom-css then): style.css; since 7.2 also
	 * the CSS of a responsive viewport (@tablet, @mobile) and of a pseudo
	 * state the block supports (:hover of buttons and navigation links), also
	 * per viewport. 7.0 and 7.1 count style.css only.
	 *
	 * @param array<string, mixed> $style      Style attribute.
	 * @param string               $block_name Block name.
	 * @param bool                 $states     Whether viewport and pseudo state CSS count (7.2+).
	 */
	private static function has_custom_css( array $style, string $block_name, bool $states ): bool {
		if ( ! $states ) {
			return '' !== trim( (string) ( $style['css'] ?? '' ) );
		}
		$pseudo_states = in_array( $block_name, array( 'core/button', 'core/navigation-link' ), true ) ? array( ':hover', ':focus', ':focus-visible', ':active' ) : array();
		$scopes        = array( $style );
		foreach ( array( '@tablet', '@mobile' ) as $viewport ) {
			if ( is_array( $style[ $viewport ] ?? null ) ) {
				$scopes[] = $style[ $viewport ];
			}
		}
		foreach ( $scopes as $scope ) {
			$candidates = array( $scope['css'] ?? '' );
			foreach ( $pseudo_states as $state ) {
				$candidates[] = is_array( $scope[ $state ] ?? null ) ? ( $scope[ $state ]['css'] ?? '' ) : '';
			}
			foreach ( $candidates as $css ) {
				$is_css = is_string( $css ) && '' !== trim( $css );
				if ( $is_css ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Appends classes, creating the class key at the current position if needed.
	 *
	 * @param array<string, mixed> $props   Props.
	 * @param array<int, string>   $classes Classes.
	 */
	private static function add_classes( array &$props, array $classes ): void {
		if ( array() === $classes ) {
			return;
		}
		$props['class'] = array_merge( $props['class'] ?? array(), $classes );
	}

	/**
	 * Leaf block with HTML content.
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param string               $html  Saved HTML.
	 */
	protected function leaf( array $attrs, string $html ): Block {
		return new Block( $this->name(), $this->comment_attrs( $attrs ), array(), array( "\n" . $html . "\n" ) );
	}

	/**
	 * Block without saved HTML (dynamic blocks, self-closing comment).
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 */
	protected function dynamic( array $attrs ): Block {
		return new Block( $this->name(), $this->comment_attrs( $attrs ) );
	}

	/**
	 * Wrapper block: open HTML, inner blocks separated by blank lines, close HTML.
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param string               $open  HTML before the inner blocks.
	 * @param array<int, Block>    $inner Inner blocks.
	 * @param string               $close HTML after the inner blocks.
	 */
	protected function wrap( array $attrs, string $open, array $inner, string $close ): Block {
		if ( array() === $inner ) {
			return $this->leaf( $attrs, $open . $close );
		}
		$content = array( "\n" . $open );
		foreach ( array_keys( array_values( $inner ) ) as $index ) {
			if ( $index > 0 ) {
				$content[] = "\n\n";
			}
			$content[] = null;
		}
		$content[] = $close . "\n";
		return new Block( $this->name(), $this->comment_attrs( $attrs ), array_values( $inner ), $content );
	}

	/**
	 * Comment attributes: drops sourced, empty and default-valued attributes, like
	 * the editor's serializer does. Before 7.0 the anchor is sourced from the HTML id.
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @return array<string, mixed>
	 */
	protected function comment_attrs( array $attrs ): array {
		$type        = \WP_Block_Type_Registry::get_instance()->get_registered( $this->name() );
		$definitions = $type ? (array) $type->attributes : array();
		$sourced     = $this->sourced();
		if ( ! $this->caps->wp_at_least( '7.0' ) ) {
			$sourced[] = 'anchor';
		}
		foreach ( $sourced as $key ) {
			unset( $attrs[ $key ] );
		}
		foreach ( $attrs as $key => $value ) {
			$definition = (array) ( $definitions[ $key ] ?? array() );
			$is_empty   = null === $value || array() === $value;
			$is_sourced = isset( $definition['source'] ) || 'local' === ( $definition['role'] ?? '' );
			$is_default = array_key_exists( 'default', $definition ) && $definition['default'] === $value;
			if ( $is_empty || $is_sourced || $is_default ) {
				unset( $attrs[ $key ] );
			}
		}
		$has_style_tree = is_array( $attrs['style'] ?? null );
		if ( $has_style_tree ) {
			$attrs['style'] = self::prune( $attrs['style'] );
			if ( array() === $attrs['style'] ) {
				unset( $attrs['style'] );
			}
		}
		return $attrs;
	}

	/**
	 * Removes empty leaves from nested style arrays.
	 *
	 * @param array<string, mixed> $values Values.
	 * @return array<string, mixed>
	 */
	private static function prune( array $values ): array {
		foreach ( $values as $key => $value ) {
			if ( is_array( $value ) ) {
				$value = self::prune( $value );
			}
			$is_empty = null === $value || '' === $value || array() === $value;
			if ( $is_empty ) {
				unset( $values[ $key ] );
				continue;
			}
			$values[ $key ] = $value;
		}
		return $values;
	}

	/**
	 * Renders an element with ordered props.
	 *
	 * @param string               $tag          Tag.
	 * @param array<string, mixed> $props        Props from props().
	 * @param bool                 $self_closing Void element.
	 */
	protected static function tag( string $tag, array $props, bool $self_closing = false ): string {
		return Html::open( $tag, $props, $self_closing );
	}
}
