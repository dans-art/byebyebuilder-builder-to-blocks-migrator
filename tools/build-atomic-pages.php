<?php
/**
 * Creates (or rebuilds) draft test pages made of Elementor V4 atomic elements,
 * saved through Elementor's own document save (props and style parsers), so
 * the atomic reader is developed against real saved data:
 *
 *   wp eval-file tools/build-atomic-pages.php --user=<admin>
 *
 * Needs the e_atomic_elements experiment. Dev tooling only, never shipped.
 *
 * @package ByeByeBuilder
 */

use Elementor\Modules\AtomicWidgets\Utils\Utils as AtomicUtils;

defined( 'ABSPATH' ) || exit;

/**
 * Typed prop value.
 *
 * @param string $type  $$type.
 * @param mixed  $value Value.
 * @return array<string, mixed>
 */
function bbb_atomic_prop( string $type, $value ): array {
	return array(
		'$$type' => $type,
		'value'  => $value,
	);
}

/**
 * Size prop.
 *
 * @param float  $size Size.
 * @param string $unit Unit.
 * @return array<string, mixed>
 */
function bbb_atomic_size( float $size, string $unit = 'px' ): array {
	return bbb_atomic_prop(
		'size',
		array(
			'size' => $size,
			'unit' => $unit,
		)
	);
}

/**
 * Element type registry entry (widget or element).
 *
 * @param string $type Type.
 */
function bbb_atomic_type( string $type ): ?object {
	$elementor = \Elementor\Plugin::$instance;
	return $elementor->widgets_manager->get_widget_types( $type ) ?? $elementor->elements_manager->get_element_types( $type );
}

/**
 * Element with an ID, its default children hydrated as the editor does.
 *
 * @param string               $type     Element or widget type.
 * @param array<string, mixed> $settings Settings.
 * @param array<int, array>    $children Children (empty: the type's defaults).
 * @param array<string, array> $variants Local style: variant key "breakpoint" or "breakpoint:state" → props.
 * @return array<string, mixed>
 */
function bbb_atomic_element( string $type, array $settings = array(), array $children = array(), array $variants = array() ): array {
	$object    = bbb_atomic_type( $type );
	$is_widget = $object instanceof \Elementor\Widget_Base;
	$id        = AtomicUtils::generate_id();
	$element   = array(
		'id'       => $id,
		'elType'   => $is_widget ? 'widget' : $type,
		'settings' => $settings,
		'elements' => array(),
	);
	if ( $is_widget ) {
		$element['widgetType'] = $type;
	}
	if ( array() !== $variants ) {
		$style_id                       = 'e-' . $id . '-' . AtomicUtils::generate_id();
		$element['styles'][ $style_id ] = array(
			'id'       => $style_id,
			'label'    => 'local',
			'type'     => 'class',
			'variants' => array_map(
				static function ( string $key, array $props ): array {
					[ $breakpoint, $state ] = array_pad( explode( ':', $key, 2 ), 2, null );
					return array(
						'meta'       => array(
							'breakpoint' => $breakpoint,
							'state'      => $state,
						),
						'props'      => $props,
						'custom_css' => null,
					);
				},
				array_keys( $variants ),
				$variants
			),
		);
		$element['settings']['classes'] = bbb_atomic_prop( 'classes', array( $style_id ) );
	}
	$element['elements'] = array() !== $children ? $children : bbb_atomic_default_children( $object );
	return $element;
}

/**
 * The type's default children (tabs, accordion, list …) with IDs, recursively.
 *
 * @param object|null $object Type object.
 * @return array<int, array<string, mixed>>
 */
function bbb_atomic_default_children( ?object $object ): array {
	$has_defaults = null !== $object && method_exists( $object, 'get_config' );
	$defaults     = $has_defaults ? (array) ( $object->get_config()['default_children'] ?? array() ) : array();
	return array_map( 'bbb_atomic_hydrate', $defaults );
}

/**
 * Adds IDs to a default child tree.
 *
 * @param array<string, mixed> $data Built element data.
 * @return array<string, mixed>
 */
function bbb_atomic_hydrate( array $data ): array {
	$type     = 'widget' === $data['elType'] ? (string) $data['widgetType'] : (string) $data['elType'];
	$children = array_map( 'bbb_atomic_hydrate', (array) ( $data['elements'] ?? array() ) );
	if ( array() === $children ) {
		$children = bbb_atomic_default_children( bbb_atomic_type( $type ) );
	}
	unset( $data['hydrateDefaultChildren'] );
	$data['elements'] = $children;
	return array( 'id' => AtomicUtils::generate_id() ) + $data + array( 'settings' => array() );
}

/**
 * Puts a paragraph into every empty tab / accordion panel (the editor's defaults are empty).
 *
 * @param array<string, mixed> $element Element.
 * @return array<string, mixed>
 */
function bbb_atomic_fill( array $element ): array {
	static $count = 0;
	$is_panel = in_array( $element['elType'], array( 'e-tab-content', 'e-accordion-item-content' ), true );
	if ( $is_panel && array() === $element['elements'] ) {
		++$count;
		$element['elements'][] = bbb_atomic_element( 'e-paragraph', array( 'paragraph' => bbb_atomic_prop( 'escaped-html', 'Panel content ' . $count . '.' ) ) );
	}
	$element['elements'] = array_map( 'bbb_atomic_fill', $element['elements'] );
	return $element;
}

/**
 * Elements of the basics page.
 *
 * @return array<int, array<string, mixed>>
 */
function bbb_atomic_basics(): array {
	$image = (int) ( get_posts(
		array(
			'post_type'      => 'attachment',
			'post_mime_type' => 'image/jpeg',
			'numberposts'    => 1,
			'fields'         => 'ids',
		)
	)[0] ?? 0 );
	$color = static fn( string $hex ): array => bbb_atomic_prop( 'color', $hex );

	$heading   = bbb_atomic_element(
		'e-heading',
		array(
			'title'  => bbb_atomic_prop( 'escaped-html', 'Atomic heading' ),
			'tag'    => bbb_atomic_prop( 'string', 'h1' ),
			'_cssid' => bbb_atomic_prop( 'string', 'intro' ),
		),
		array(),
		array(
			'desktop'       => array(
				'color'      => $color( '#1e73be' ),
				'font-size'  => bbb_atomic_size( 48 ),
				'text-align' => bbb_atomic_prop( 'string', 'center' ),
			),
			'tablet'        => array( 'font-size' => bbb_atomic_size( 36 ) ),
			'mobile'        => array( 'font-size' => bbb_atomic_size( 28 ) ),
			'desktop:hover' => array( 'color' => $color( '#ff0000' ) ),
		)
	);
	$paragraph = bbb_atomic_element(
		'e-paragraph',
		array( 'paragraph' => bbb_atomic_prop( 'escaped-html', 'A paragraph with <strong>bold</strong> text and a <a href="https://example.com">link</a>.' ) ),
		array(),
		array(
			'desktop' => array(
				'line-height' => bbb_atomic_size( 26 ),
				'margin'      => bbb_atomic_prop( 'dimensions', array( 'block-start' => bbb_atomic_size( 8 ), 'block-end' => bbb_atomic_size( 16 ) ) ),
			),
		)
	);
	$button    = bbb_atomic_element(
		'e-button',
		array(
			'text' => bbb_atomic_prop( 'escaped-html', 'Book now' ),
			'link' => bbb_atomic_prop(
				'link',
				array(
					'destination' => bbb_atomic_prop( 'url', 'https://example.com/book' ),
					'isTargetBlank' => bbb_atomic_prop( 'boolean', true ),
				)
			),
		),
		array(),
		array(
			'desktop' => array(
				'background'    => bbb_atomic_prop( 'background', array( 'color' => $color( '#222222' ) ) ),
				'color'         => $color( '#ffffff' ),
				'padding'       => bbb_atomic_size( 16 ),
				'border-radius' => bbb_atomic_size( 8 ),
			),
		)
	);
	$image_el  = bbb_atomic_element(
		'e-image',
		$image > 0 ? array(
			'image' => bbb_atomic_prop(
				'image',
				array(
					'src'  => bbb_atomic_prop(
						'image-src',
						array(
							'id'  => bbb_atomic_prop( 'image-attachment-id', $image ),
							'url' => null,
						)
					),
					'size' => bbb_atomic_prop( 'string', 'large' ),
				)
			),
		) : array(),
		array(),
		array( 'desktop' => array( 'width' => bbb_atomic_size( 100, '%' ) ) )
	);
	$section   = bbb_atomic_element(
		'e-flexbox',
		array( 'tag' => bbb_atomic_prop( 'string', 'section' ) ),
		array( $heading, $paragraph, $button, $image_el, bbb_atomic_element( 'e-divider' ), bbb_atomic_element( 'e-svg' ), bbb_atomic_element( 'e-youtube' ) ),
		array(
			'desktop' => array(
				'flex-direction' => bbb_atomic_prop( 'string', 'column' ),
				'gap'            => bbb_atomic_prop( 'layout-direction', array( 'row' => bbb_atomic_size( 20 ), 'column' => bbb_atomic_size( 20 ) ) ),
				'padding'        => bbb_atomic_size( 40 ),
				'background'     => bbb_atomic_prop( 'background', array( 'color' => $color( '#f5f5f5' ) ) ),
			),
			'tablet'  => array( 'padding' => bbb_atomic_size( 20 ) ),
		)
	);
	$cards     = array();
	foreach ( array( 'One', 'Two', 'Three' ) as $label ) {
		$cards[] = bbb_atomic_element(
			'e-div-block',
			array(),
			array(
				bbb_atomic_element( 'e-heading', array( 'title' => bbb_atomic_prop( 'escaped-html', 'Card ' . $label ), 'tag' => bbb_atomic_prop( 'string', 'h3' ) ) ),
				bbb_atomic_element( 'e-paragraph', array( 'paragraph' => bbb_atomic_prop( 'escaped-html', 'Text of card ' . $label . '.' ) ) ),
			),
			array( 'desktop' => array( 'padding' => bbb_atomic_size( 24 ), 'border-radius' => bbb_atomic_size( 4 ) ) )
		);
	}
	$grid = bbb_atomic_element(
		'e-grid',
		array(),
		$cards,
		array(
			'desktop' => array( 'grid-template-columns' => bbb_atomic_prop( 'grid-track-size', array( 'size' => 3, 'unit' => 'fr' ) ) ),
			'tablet'  => array( 'grid-template-columns' => bbb_atomic_prop( 'grid-track-size', array( 'size' => 2, 'unit' => 'fr' ) ) ),
			'mobile'  => array( 'grid-template-columns' => bbb_atomic_prop( 'grid-track-size', array( 'size' => 1, 'unit' => 'fr' ) ) ),
		)
	);
	return array( $section, $grid, bbb_atomic_element( 'e-list' ), bbb_atomic_fill( bbb_atomic_element( 'e-tabs' ) ), bbb_atomic_fill( bbb_atomic_element( 'e-accordion' ) ) );
}

/**
 * Creates or updates a draft page and saves elements through Elementor.
 *
 * @param string            $title    Title.
 * @param array<int, array> $elements Elements.
 */
function bbb_atomic_save_page( string $title, array $elements ): int {
	$existing = get_posts(
		array(
			'post_type'   => 'page',
			'post_status' => 'any',
			'title'       => $title,
			'numberposts' => 1,
			'fields'      => 'ids',
		)
	);
	$post_id  = (int) ( $existing[0] ?? 0 );
	if ( 0 === $post_id ) {
		$post_id = (int) wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'draft',
				'post_title'  => $title,
			)
		);
	}
	update_post_meta( $post_id, '_elementor_edit_mode', 'builder' );
	$document = \Elementor\Plugin::$instance->documents->get( $post_id, false );
	$document->save( array( 'elements' => $elements ) );
	return $post_id;
}

$bbb_has_atomic = \Elementor\Plugin::$instance->experiments->is_feature_active( 'e_atomic_elements' );
if ( ! $bbb_has_atomic ) {
	WP_CLI::error( 'Enable the e_atomic_elements experiment first.' );
}
$bbb_sent    = bbb_atomic_basics();
$bbb_post_id = bbb_atomic_save_page( 'BBB Atomic Test – Basics', $bbb_sent );
$bbb_saved   = json_decode( (string) get_post_meta( $bbb_post_id, '_elementor_data', true ), true );

/**
 * Counts styles and setting keys in a tree, to spot what the parsers dropped.
 *
 * @param array<int, array> $elements Elements.
 * @return array{elements: int, styles: int, settings: int}
 */
function bbb_atomic_count( array $elements ): array {
	$count = array(
		'elements' => 0,
		'styles'   => 0,
		'settings' => 0,
	);
	foreach ( $elements as $element ) {
		++$count['elements'];
		$count['styles']   += count( (array) ( $element['styles'] ?? array() ) );
		$count['settings'] += count( (array) ( $element['settings'] ?? array() ) );
		$inner              = bbb_atomic_count( (array) ( $element['elements'] ?? array() ) );
		foreach ( $inner as $key => $value ) {
			$count[ $key ] += $value;
		}
	}
	return $count;
}

WP_CLI::log( sprintf( 'Page %d. Sent %s, saved %s.', $bbb_post_id, wp_json_encode( bbb_atomic_count( $bbb_sent ) ), wp_json_encode( bbb_atomic_count( (array) $bbb_saved ) ) ) );
