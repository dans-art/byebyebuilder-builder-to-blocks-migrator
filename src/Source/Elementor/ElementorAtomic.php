<?php
/**
 * Elementor V4 atomic elements → IR nodes (§5).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Elementor;

use ByeByeBuilder\IR\Node;
use ByeByeBuilder\IR\SourceInfo;

defined( 'ABSPATH' ) || exit;

/**
 * Reads atomic elements (`e-flexbox`, `e-heading` …). Settings are typed props
 * merged over the element type's defaults, the look comes from style classes
 * (AtomicStyles). Tabs, accordions and lists keep their parts as child
 * elements; their titles and texts are read from those children.
 */
final class ElementorAtomic {

	/**
	 * Element types that hold other elements.
	 */
	private const CONTAINERS = array( 'e-flexbox', 'e-div-block', 'e-grid', 'e-tab-content', 'e-accordion-item-content', 'e-background-video-content' );

	/**
	 * Widget → IR type.
	 */
	private const TYPES = array(
		'e-heading'           => 'heading',
		'e-paragraph'         => 'text',
		'e-button'            => 'button',
		'e-image'             => 'image',
		'e-divider'           => 'divider',
		'e-youtube'           => 'video',
		'e-self-hosted-video' => 'video',
		'e-tabs'              => 'tabs',
		'e-accordion'         => 'accordion',
		'e-list'              => 'list',
		'e-form'              => 'form',
	);

	/**
	 * Form field widgets → field type.
	 */
	private const FIELDS = array(
		'e-form-input'           => '',
		'e-form-textarea'        => 'textarea',
		'e-form-select'          => 'select',
		'e-form-checkbox'        => 'checkbox',
		'e-form-radio-button'    => 'radio',
		'e-form-date-picker'     => 'date',
		'e-form-time-picker'     => 'time',
		'e-form-file-upload'     => 'upload',
		'e-form-hidden'          => 'hidden',
		'e-form-recaptcha'       => 'recaptcha',
		'e-form-honeypot'        => 'honeypot',
		'e-form-recaptcha-v3'    => 'recaptcha',
		'e-form-recaptcha-score' => 'recaptcha',
	);

	/**
	 * Settings that are not content (never make a node dynamic).
	 */
	private const NOT_CONTENT = array( 'classes', 'attributes', 'display-conditions', '_cssid' );

	/**
	 * Prop defaults per type (this request).
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $defaults = array();

	/**
	 * Creates the reader.
	 *
	 * @param \Closure $nodes Child element list → nodes: fn( array $elements, string $path ): array<int, Node>.
	 */
	public function __construct( private readonly \Closure $nodes ) {}

	/**
	 * Converts one atomic element.
	 *
	 * @param array<string, mixed> $element Element.
	 * @param string               $path    Path.
	 * @param string               $version Elementor version of the document.
	 */
	public function node( array $element, string $path, string $version = '' ): Node {
		$el_type  = (string) ( $element['elType'] ?? '' );
		$name     = 'widget' === $el_type ? (string) ( $element['widgetType'] ?? '' ) : $el_type;
		$settings = $this->settings( $name, (array) ( $element['settings'] ?? array() ) );
		$source   = new SourceInfo( 'elementor', $name, (string) ( $element['id'] ?? '' ), $version );
		$look     = new AtomicStyles( $element, $name );
		$is_box   = in_array( $name, self::CONTAINERS, true );
		$type     = $is_box ? 'container' : ( self::TYPES[ $name ] ?? 'unknown' );
		$props    = $this->props( $type, $name, $element, $settings, $look );

		$anchor = trim( AtomicProps::text( $settings['_cssid'] ?? null ) );
		if ( '' !== $anchor ) {
			$props['anchor'] = $anchor;
		}
		$has_dynamic = self::has_dynamic( $settings );
		if ( $has_dynamic && ! $is_box ) {
			$props['element_type'] = $type;
			$type                  = 'dynamic';
		}
		if ( 'unknown' === $type ) {
			$props['atomic'] = true;
			$props['widget'] = $name;
		}
		$has_interactions = ! empty( $element['interactions'] );
		if ( $has_interactions ) {
			$look->styles->add_effect( 'interactions', 'interactions (animations)' );
		}

		$children = $this->children( $type, $name, $element, $path );
		$node     = new Node( $type, $source, $props, $look->styles, $look->visibility(), $children, $element, $path );
		foreach ( array_unique( $look->notes ) as $note ) {
			$node->add_note( $note );
		}
		if ( $has_dynamic ) {
			$node->add_note( $is_box ? 'dynamic setting dropped' : 'dynamic content frozen' );
		}
		if ( 'e-component' === $name ) {
			$node->add_note( 'Elementor component kept as HTML' );
		}
		return $node;
	}

	/**
	 * Settings over the type's prop defaults (what Elementor renders).
	 *
	 * @param string               $type     Element or widget type.
	 * @param array<string, mixed> $settings Saved settings.
	 * @return array<string, mixed>
	 */
	private function settings( string $type, array $settings ): array {
		if ( ! isset( $this->defaults[ $type ] ) ) {
			$this->defaults[ $type ] = self::schema_defaults( $type );
		}
		$merged = $this->defaults[ $type ];
		foreach ( $settings as $key => $value ) {
			if ( null !== $value ) {
				$merged[ $key ] = $value;
			}
		}
		return $merged;
	}

	/**
	 * Prop defaults from Elementor's schema (none when Elementor is not loaded).
	 *
	 * @param string $type Element or widget type.
	 * @return array<string, mixed>
	 */
	private static function schema_defaults( string $type ): array {
		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			return array();
		}
		$elementor = \Elementor\Plugin::$instance;
		$object    = $elementor->widgets_manager->get_widget_types( $type ) ?? $elementor->elements_manager->get_element_types( $type );
		$has_props = null !== $object && method_exists( $object, 'get_props_schema' );
		if ( ! $has_props ) {
			return array();
		}
		$defaults = array();
		try {
			foreach ( $object::get_props_schema() as $key => $prop_type ) {
				$value = method_exists( $prop_type, 'get_default' ) ? $prop_type->get_default() : null;
				if ( null !== $value ) {
					$defaults[ $key ] = $value;
				}
			}
		} catch ( \Throwable $error ) {
			return array();
		}
		return $defaults;
	}

	/**
	 * Whether a content setting holds a dynamic tag.
	 *
	 * @param array<string, mixed> $settings Settings.
	 */
	private static function has_dynamic( array $settings ): bool {
		foreach ( $settings as $key => $value ) {
			$is_content = ! in_array( $key, self::NOT_CONTENT, true );
			if ( $is_content && AtomicProps::is_dynamic( $value ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Normalized props per IR type (the same contract as classic elements).
	 *
	 * @param string               $type     IR type.
	 * @param string               $name     Element or widget type.
	 * @param array<string, mixed> $element  Element.
	 * @param array<string, mixed> $settings Settings.
	 * @param AtomicStyles         $look     Styles.
	 * @return array<string, mixed>
	 */
	private function props( string $type, string $name, array $element, array $settings, AtomicStyles $look ): array {
		switch ( $type ) {
			case 'container':
				return self::container_props( $settings, $look );
			case 'heading':
				$level          = (int) ltrim( AtomicProps::text( $settings['tag'] ?? null ), 'h' );
				$is_valid_level = $level >= 1 && $level <= 6;
				$link           = self::link( $settings );
				return array(
					'text'   => AtomicProps::text( $settings['title'] ?? null ),
					'level'  => $is_valid_level ? $level : 2,
					'link'   => $link['url'],
					'target' => $link['target'],
				);
			case 'text':
				return array( 'html' => self::paragraph( $settings ) );
			case 'button':
				$link = self::link( $settings );
				return array(
					'text'   => AtomicProps::text( $settings['text'] ?? null ),
					'url'    => $link['url'],
					'target' => $link['target'],
					'align'  => '',
				);
			case 'image':
				return self::image_props( $settings );
			case 'divider':
				return array(
					'color' => '',
					'style' => '',
				);
			case 'video':
				return self::video_props( $name, $settings );
			case 'tabs':
				return self::tabs_props( $element, $settings );
			case 'accordion':
				return self::accordion_props( $element, $settings );
			case 'list':
				return array(
					'items'   => array_map( static fn( array $item ): string => implode( ' ', self::texts( $item ) ), self::kids( $element, 'e-list-item' ) ),
					'ordered' => 'ol' === AtomicProps::text( $settings['tag'] ?? null ),
				);
			case 'form':
				$definition = self::form_definition( $element, $settings );
				return array(
					'label'      => $definition['name'],
					'fields'     => count( $definition['fields'] ),
					'definition' => $definition,
				);
		}
		return array();
	}

	/**
	 * Container layout from the resolved styles.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @param AtomicStyles         $look     Styles.
	 * @return array<string, mixed>
	 */
	private static function container_props( array $settings, AtomicStyles $look ): array {
		$display = $look->layout( 'display' );
		$layout  = match ( $display ) {
			'flex', 'inline-flex' => 'flex',
			'grid', 'inline-grid' => 'grid',
			default               => 'legacy',
		};
		$columns = preg_match( '/^repeat\(\s*(\d+)/', $look->layout( 'grid-template-columns' ), $m ) ? (int) $m[1] : 0;
		$width   = $look->layout( 'width' );
		$tag     = AtomicProps::text( $settings['tag'] ?? null );
		return array(
			'full_width' => false,
			'layout'     => $layout,
			'direction'  => $look->layout( 'flex-direction' ),
			'justify'    => $look->layout( 'justify-content' ),
			'align'      => $look->layout( 'align-items' ),
			'wrap'       => $look->layout( 'flex-wrap' ),
			'columns'    => $columns,
			'gap'        => $look->layout( 'gap' ),
			'tag'        => '' !== $tag ? $tag : 'div',
			'width'      => str_ends_with( $width, '%' ) ? $width : '',
		);
	}

	/**
	 * Link url and target of an element.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array{url: string, target: string}
	 */
	private static function link( array $settings ): array {
		$link = AtomicProps::value( $settings['link'] ?? null );
		return is_array( $link ) && isset( $link['url'] ) ? $link : array(
			'url'    => '',
			'target' => '',
		);
	}

	/**
	 * Paragraph HTML (`<p>`, linked when the paragraph has a link).
	 *
	 * @param array<string, mixed> $settings Settings.
	 */
	private static function paragraph( array $settings ): string {
		$text = AtomicProps::text( $settings['paragraph'] ?? null );
		if ( '' === trim( $text ) ) {
			return '';
		}
		$link = self::link( $settings );
		if ( '' !== $link['url'] ) {
			$target = '' !== $link['target'] ? ' target="' . esc_attr( $link['target'] ) . '"' : '';
			$text   = '<a href="' . esc_url( $link['url'] ) . '"' . $target . '>' . $text . '</a>';
		}
		return '<p>' . $text . '</p>';
	}

	/**
	 * Image source, size, alt and link.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private static function image_props( array $settings ): array {
		$image = (array) ( AtomicProps::value( $settings['image'] ?? null ) ?? array() );
		$id    = (int) ( $image['id'] ?? 0 );
		$url   = (string) ( $image['url'] ?? '' );
		if ( '' === $url && $id > 0 ) {
			$url = (string) wp_get_attachment_url( $id );
		}
		$link = self::link( $settings );
		return array(
			'id'      => $id,
			'url'     => $url,
			'size'    => (string) ( $image['size'] ?? '' ),
			'alt'     => $id > 0 ? (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) : '',
			'caption' => '',
			'link'    => $link['url'],
			'target'  => $link['target'],
			'align'   => '',
		);
	}

	/**
	 * YouTube or self-hosted video.
	 *
	 * @param string               $name     Widget type.
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private static function video_props( string $name, array $settings ): array {
		$source = AtomicProps::value( $settings['source'] ?? null );
		$url    = is_array( $source ) ? (string) ( $source['url'] ?? '' ) : (string) $source;
		return array(
			'host' => 'e-youtube' === $name ? 'youtube' : 'self',
			'url'  => $url,
		);
	}

	/**
	 * Tabs: titles from the menu, panels are the content-area children.
	 *
	 * @param array<string, mixed> $element  Element.
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private static function tabs_props( array $element, array $settings ): array {
		$menu   = self::kids( $element, 'e-tabs-menu' )[0] ?? array();
		$active = (int) AtomicProps::value( $settings['default-active-tab'] ?? null );
		$items  = array();
		foreach ( self::kids( $menu, 'e-tab' ) as $index => $tab ) {
			$items[] = array(
				'title' => implode( ' ', self::texts( $tab ) ),
				'html'  => '',
				'open'  => $index === $active,
			);
		}
		return array(
			'items'  => $items,
			'nested' => true,
		);
	}

	/**
	 * Accordion: titles from the item headers, panels are the item contents.
	 *
	 * @param array<string, mixed> $element  Element.
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private static function accordion_props( array $element, array $settings ): array {
		$state = AtomicProps::text( $settings['default_state'] ?? null );
		$items = array();
		foreach ( self::kids( $element, 'e-accordion-item' ) as $index => $item ) {
			$header      = self::kids( $item, 'e-accordion-item-header' )[0] ?? array();
			$title       = self::kids( $header, 'e-accordion-item-title' )[0] ?? $header;
			$is_first    = 0 === $index && 'first_expanded' === $state;
			$is_all_open = 'all_expanded' === $state;
			$items[]     = array(
				'title' => implode( ' ', self::texts( $title ) ),
				'html'  => '',
				'open'  => $is_first || $is_all_open,
			);
		}
		return array(
			'items'  => $items,
			'nested' => true,
		);
	}

	/**
	 * Form definition for the JSON export (D23), read from the field widgets.
	 *
	 * @param array<string, mixed> $element  Element.
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private static function form_definition( array $element, array $settings ): array {
		$labels = array();
		$fields = array();
		$button = '';
		foreach ( self::descendants( $element ) as $child ) {
			$widget = (string) ( $child['widgetType'] ?? '' );
			$own    = (array) ( $child['settings'] ?? array() );
			if ( 'e-form-label' === $widget ) {
				$labels[ AtomicProps::text( $own['input-id'] ?? null ) ] = wp_strip_all_tags( AtomicProps::text( $own['text'] ?? null ) );
				continue;
			}
			if ( 'e-form-submit-button' === $widget ) {
				$button = wp_strip_all_tags( AtomicProps::text( $own['text'] ?? null ) );
				continue;
			}
			if ( ! isset( self::FIELDS[ $widget ] ) ) {
				continue;
			}
			$input_type = AtomicProps::text( $own['type'] ?? null );
			$type       = '' !== self::FIELDS[ $widget ] ? self::FIELDS[ $widget ] : $input_type;
			$fields[]   = array(
				'id'       => AtomicProps::text( $own['_cssid'] ?? null ),
				'type'     => '' !== $type ? $type : 'text',
				'label'    => '',
				'required' => true === AtomicProps::value( $own['required'] ?? null ),
				'options'  => '',
			);
		}
		foreach ( $fields as $index => $field ) {
			$fields[ $index ]['label'] = $labels[ $field['id'] ] ?? '';
		}
		$email = (array) ( AtomicProps::value( $settings['email'] ?? null ) ?? array() );
		return array(
			'name'            => AtomicProps::text( $settings['form-name'] ?? null ),
			'fields'          => $fields,
			'email_to'        => implode( ', ', array_filter( (array) ( $email['to'] ?? array() ), 'is_string' ) ),
			'email_subject'   => is_string( $email['subject'] ?? null ) ? $email['subject'] : '',
			'success_message' => implode( ' ', self::texts( self::kids( $element, 'e-form-success-message' )[0] ?? array() ) ),
			'button_text'     => $button,
		);
	}

	/**
	 * Child nodes: container children, or the panels of tabs and accordions.
	 *
	 * @param string               $type    IR type.
	 * @param string               $name    Element or widget type.
	 * @param array<string, mixed> $element Element.
	 * @param string               $path    Path.
	 * @return array<int, Node>
	 */
	private function children( string $type, string $name, array $element, string $path ): array {
		$own = (array) ( $element['elements'] ?? array() );
		if ( 'container' === $type ) {
			return ( $this->nodes )( $own, $path );
		}
		$panels = match ( $name ) {
			'e-tabs'      => self::kids( self::kids( $element, 'e-tabs-content-area' )[0] ?? array(), 'e-tab-content' ),
			'e-accordion' => array_map(
				static fn( array $item ): array => self::kids( $item, 'e-accordion-item-content' )[0] ?? array(),
				self::kids( $element, 'e-accordion-item' )
			),
			default       => null,
		};
		if ( null === $panels ) {
			return array();
		}
		return ( $this->nodes )( array_values( array_filter( $panels ) ), $path );
	}

	/**
	 * Direct children of a given type.
	 *
	 * @param array<string, mixed> $element Element.
	 * @param string               $type    Element or widget type.
	 * @return array<int, array<string, mixed>>
	 */
	private static function kids( array $element, string $type ): array {
		$found = array();
		foreach ( (array) ( $element['elements'] ?? array() ) as $child ) {
			if ( ! is_array( $child ) ) {
				continue;
			}
			$child_type = (string) ( $child['widgetType'] ?? $child['elType'] ?? '' );
			if ( $child_type === $type ) {
				$found[] = $child;
			}
		}
		return $found;
	}

	/**
	 * All descendants, depth first.
	 *
	 * @param array<string, mixed> $element Element.
	 * @return array<int, array<string, mixed>>
	 */
	private static function descendants( array $element ): array {
		$found = array();
		foreach ( (array) ( $element['elements'] ?? array() ) as $child ) {
			if ( is_array( $child ) ) {
				$found[] = $child;
				array_push( $found, ...self::descendants( $child ) );
			}
		}
		return $found;
	}

	/**
	 * Texts of the paragraphs and headings inside an element.
	 *
	 * @param array<string, mixed> $element Element.
	 * @return array<int, string>
	 */
	private static function texts( array $element ): array {
		$texts = array();
		foreach ( self::descendants( $element ) as $child ) {
			$settings = (array) ( $child['settings'] ?? array() );
			$text     = match ( (string) ( $child['widgetType'] ?? '' ) ) {
				'e-paragraph' => AtomicProps::text( $settings['paragraph'] ?? null ),
				'e-heading'   => AtomicProps::text( $settings['title'] ?? null ),
				default       => '',
			};
			if ( '' !== trim( $text ) ) {
				$texts[] = trim( $text );
			}
		}
		return $texts;
	}
}
