<?php
/**
 * Serializer fixtures: block specs → markup, validated per WordPress branch by
 * the parity gate (npm run parity). Spec: [ name, attrs, inner specs ].
 * 'requires' lists capabilities ('block:core/tabs', 'feature:…', '!feature:…'
 * for "before"); fixtures are skipped for branches that don't match.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

$p   = static fn( string $content, array $attrs = array() ): array => array( 'core/paragraph', array( 'content' => $content ) + $attrs );
$img = static fn( int $id, array $attrs = array() ): array => array(
	'core/image',
	array(
		'id'              => $id,
		'url'             => "https://example.test/wp-content/uploads/img-{$id}.jpg",
		'alt'             => "Image {$id}",
		'sizeSlug'        => 'large',
		'linkDestination' => 'none',
	) + $attrs,
);

$query_grid = static fn( array $tax_query ): array => array(
	'core/query',
	array(
		'queryId' => 1,
		'query'   => array(
			'perPage'  => 3,
			'pages'    => 0,
			'offset'   => 0,
			'postType' => 'post',
			'order'    => 'desc',
			'orderBy'  => 'date',
			'author'   => '',
			'search'   => '',
			'exclude'  => array(),
			'sticky'   => '',
			'inherit'  => false,
			'taxQuery' => $tax_query,
		),
	),
	array(
		array(
			'core/post-template',
			array(
				'layout' => array(
					'type'        => 'grid',
					'columnCount' => 3,
				),
			),
			array(
				array( 'core/post-featured-image', array( 'isLink' => true ) ),
				array(
					'core/post-title',
					array(
						'isLink' => true,
						'level'  => 3,
					),
				),
				array( 'core/post-excerpt' ),
			),
		),
	),
);
$query_list = static fn( array $date_attrs ): array => array(
	'core/query',
	array(
		'queryId' => 2,
		'tagName' => 'section',
		'query'   => array(
			'perPage'  => 5,
			'pages'    => 0,
			'offset'   => 1,
			'postType' => 'post',
			'order'    => 'asc',
			'orderBy'  => 'title',
			'author'   => '',
			'search'   => '',
			'exclude'  => array(),
			'sticky'   => '',
			'inherit'  => false,
		),
	),
	array( array( 'core/post-template', array(), array( array( 'core/post-title', array( 'isLink' => true ) ), array( 'core/post-date', $date_attrs ) ) ) ),
);

return array(
	// Paragraph.
	'paragraph-basic'            => array( 'blocks' => array( $p( 'Hello world' ) ) ),
	'paragraph-inline'           => array( 'blocks' => array( $p( 'Some <strong>bold</strong>, <em>italic</em>, <a href="https://example.test/?a=1&amp;b=2">link</a> and <code>code</code>.<br>Next line' ) ) ),
	'paragraph-align-center'     => array( 'blocks' => array( $p( 'Centered', array( 'style' => array( 'typography' => array( 'textAlign' => 'center' ) ) ) ) ) ),
	'paragraph-align-right'      => array(
		'blocks' => array(
			$p(
				'Right',
				array(
					'style'     => array( 'typography' => array( 'textAlign' => 'right' ) ),
					'textColor' => 'contrast',
				)
			),
		),
	),
	'paragraph-text-preset'      => array( 'blocks' => array( $p( 'Preset color', array( 'textColor' => 'primary' ) ) ) ),
	'paragraph-custom-colors'    => array(
		'blocks' => array(
			$p(
				'Custom colors',
				array(
					'style' => array(
						'color' => array(
							'text'       => '#1a1a1a',
							'background' => '#f0e6d2',
						),
					),
				)
			),
		),
	),
	'paragraph-bg-preset'        => array(
		'blocks' => array(
			$p(
				'Both presets',
				array(
					'textColor'       => 'base',
					'backgroundColor' => 'contrast',
				)
			),
		),
	),
	'paragraph-gradient'         => array( 'blocks' => array( $p( 'Gradient', array( 'style' => array( 'color' => array( 'gradient' => 'linear-gradient(135deg,#ff0000 0%,#0000ff 100%)' ) ) ) ) ) ),
	'paragraph-font-size'        => array( 'blocks' => array( $p( 'Large', array( 'fontSize' => 'large' ) ) ) ),
	'paragraph-typography'       => array(
		'blocks' => array(
			$p(
				'Custom type',
				array(
					'style' => array(
						'typography' => array(
							'fontSize'      => '22px',
							'lineHeight'    => '1.6',
							'fontWeight'    => '700',
							'letterSpacing' => '1px',
							'textTransform' => 'uppercase',
							'fontStyle'     => 'italic',
						),
					),
				)
			),
		),
	),
	'paragraph-spacing'          => array(
		'blocks' => array(
			$p(
				'Spaced',
				array(
					'style' => array(
						'spacing' => array(
							'padding' => array(
								'top'    => '20px',
								'right'  => '1em',
								'bottom' => '20px',
								'left'   => '1em',
							),
							'margin'  => array(
								'top'    => '0',
								'bottom' => '2rem',
							),
						),
					),
				)
			),
		),
	),
	'paragraph-spacing-presets'  => array(
		'blocks' => array(
			$p(
				'Preset spacing',
				array(
					'style' => array(
						'spacing' => array(
							'padding' => array(
								'top'    => 'var:preset|spacing|40',
								'bottom' => 'var:preset|spacing|40',
							),
						),
					),
				)
			),
		),
	),
	'paragraph-anchor-class'     => array(
		'blocks' => array(
			$p(
				'Anchored',
				array(
					'anchor'    => 'intro',
					'className' => 'lead custom-class',
				)
			),
		),
	),
	'paragraph-drop-cap'         => array( 'blocks' => array( $p( 'Drop cap paragraph text.', array( 'dropCap' => true ) ) ) ),
	'paragraph-everything'       => array(
		'blocks' => array(
			$p(
				'All at once',
				array(
					'textColor'       => 'primary',
					'backgroundColor' => 'base',
					'fontSize'        => 'medium',
					'style'           => array(
						'typography' => array(
							'textAlign'  => 'center',
							'lineHeight' => '1.4',
						),
						'spacing'    => array( 'padding' => array( 'top' => '10px' ) ),
					),
					'className'       => 'x',
				)
			),
		),
	),

	// Heading.
	'heading-h2'                 => array(
		'blocks' => array(
			array(
				'core/heading',
				array(
					'content' => 'Heading two',
					'level'   => 2,
				),
			),
		),
	),
	'heading-h1'                 => array(
		'blocks' => array(
			array(
				'core/heading',
				array(
					'content' => 'Heading one',
					'level'   => 1,
				),
			),
		),
	),
	'heading-h4-align'           => array(
		'blocks' => array(
			array(
				'core/heading',
				array(
					'content' => 'Heading four',
					'level'   => 4,
					'style'   => array( 'typography' => array( 'textAlign' => 'center' ) ),
				),
			),
		),
	),
	'heading-colors'             => array(
		'blocks' => array(
			array(
				'core/heading',
				array(
					'content'   => 'Colored',
					'level'     => 3,
					'textColor' => 'primary',
					'style'     => array( 'color' => array( 'background' => '#eeeeee' ) ),
				),
			),
		),
	),
	'heading-anchor'             => array(
		'blocks' => array(
			array(
				'core/heading',
				array(
					'content'   => 'With anchor',
					'level'     => 2,
					'anchor'    => 'section-1',
					'className' => 'is-style-fancy',
				),
			),
		),
	),
	'heading-typography'         => array(
		'blocks' => array(
			array(
				'core/heading',
				array(
					'content'    => 'Typography',
					'level'      => 2,
					'fontSize'   => 'x-large',
					'fontFamily' => 'heading',
					'style'      => array( 'typography' => array( 'letterSpacing' => '-0.5px' ) ),
				),
			),
		),
	),
	'heading-align-full'         => array(
		'blocks' => array(
			array(
				'core/heading',
				array(
					'content' => 'Wide',
					'level'   => 2,
					'align'   => 'wide',
					'style'   => array( 'typography' => array( 'textAlign' => 'right' ) ),
					'anchor'  => 'w',
				),
			),
		),
	),

	// List.
	'list-unordered'             => array( 'blocks' => array( array( 'core/list', array(), array( array( 'core/list-item', array( 'content' => 'One' ) ), array( 'core/list-item', array( 'content' => 'Two <strong>bold</strong>' ) ) ) ) ) ),
	'list-ordered'               => array(
		'blocks' => array(
			array(
				'core/list',
				array(
					'ordered'  => true,
					'start'    => 3,
					'reversed' => true,
				),
				array( array( 'core/list-item', array( 'content' => 'Three' ) ), array( 'core/list-item', array( 'content' => 'Two' ) ) ),
			),
		),
	),
	'list-nested'                => array( 'blocks' => array( array( 'core/list', array(), array( array( 'core/list-item', array( 'content' => 'Parent' ), array( array( 'core/list', array( 'ordered' => true ), array( array( 'core/list-item', array( 'content' => 'Child' ) ) ) ) ) ), array( 'core/list-item', array( 'content' => 'Sibling' ) ) ) ) ) ),
	'list-colors'                => array(
		'blocks' => array(
			array(
				'core/list',
				array(
					'textColor' => 'primary',
					'fontSize'  => 'small',
				),
				array( array( 'core/list-item', array( 'content' => 'Colored' ) ) ),
			),
		),
	),

	// Quote.
	'quote-citation'             => array( 'blocks' => array( array( 'core/quote', array( 'citation' => 'Jane Doe, CEO' ), array( $p( 'A great product.' ) ) ) ) ),
	'quote-plain'                => array( 'blocks' => array( array( 'core/quote', array(), array( $p( 'First.' ), $p( 'Second.' ) ) ) ) ),

	// Image.
	'image-basic'                => array( 'blocks' => array( $img( 12 ) ) ),
	'image-no-id'                => array(
		'blocks' => array(
			array(
				'core/image',
				array(
					'url' => 'https://cdn.example.org/photo.jpg',
					'alt' => 'External',
				),
			),
		),
	),
	'image-link-custom'          => array(
		'blocks' => array(
			$img(
				13,
				array(
					'linkDestination' => 'custom',
					'href'            => 'https://example.test/page/?x=1&y=2',
					'linkTarget'      => '_blank',
					'rel'             => 'noreferrer noopener',
				)
			),
		),
	),
	'image-link-media'           => array(
		'blocks' => array(
			$img(
				14,
				array(
					'linkDestination' => 'media',
					'href'            => 'https://example.test/wp-content/uploads/img-14.jpg',
				)
			),
		),
	),
	'image-caption'              => array( 'blocks' => array( $img( 15, array( 'caption' => 'Caption with <em>style</em>' ) ) ) ),
	'image-align-center'         => array(
		'blocks' => array(
			$img(
				16,
				array(
					'align'    => 'center',
					'sizeSlug' => 'medium',
				)
			),
		),
	),
	'image-empty-alt'            => array(
		'blocks' => array(
			$img(
				17,
				array(
					'alt'      => '',
					'sizeSlug' => 'full',
				)
			),
		),
	),
	'image-border'               => array( 'blocks' => array( $img( 18, array( 'style' => array( 'border' => array( 'radius' => '8px' ) ) ) ) ) ),
	'image-height-cover'         => array(
		'blocks' => array(
			$img(
				21,
				array(
					'sizeSlug' => 'large',
					'height'   => '20vh',
					'scale'    => 'cover',
				)
			),
		),
	),
	'image-width-height'         => array(
		'blocks' => array(
			$img(
				22,
				array(
					'sizeSlug' => 'large',
					'width'    => '300px',
					'height'   => '200px',
					'scale'    => 'contain',
				)
			),
		),
	),
	'image-resized'              => array(
		'blocks' => array(
			$img(
				20,
				array(
					'align'           => 'center',
					'sizeSlug'        => 'medium',
					'width'           => '160px',
					'linkDestination' => 'custom',
					'href'            => 'https://example.test/',
				)
			),
		),
	),
	'image-resized-border'       => array(
		'blocks' => array(
			$img(
				21,
				array(
					'width' => '50%',
					'style' => array( 'border' => array( 'radius' => '8px' ) ),
				)
			),
		),
	),
	'image-aspect-ratio'         => array(
		'blocks' => array(
			$img(
				22,
				array(
					'aspectRatio' => '1',
					'scale'       => 'cover',
				)
			),
		),
	),
	'gallery-square'             => array(
		'blocks' => array(
			array(
				'core/gallery',
				array(
					'columns' => 3,
					'linkTo'  => 'media',
				),
				array(
					$img(
						23,
						array(
							'aspectRatio'     => '1',
							'scale'           => 'cover',
							'linkDestination' => 'media',
							'href'            => 'https://example.test/wp-content/uploads/img-23.jpg',
						)
					),
					$img(
						24,
						array(
							'aspectRatio' => '4/3',
							'scale'       => 'cover',
						)
					),
				),
			),
		),
	),
	'image-anchor-class'         => array(
		'blocks' => array(
			$img(
				19,
				array(
					'anchor'    => 'hero',
					'className' => 'is-style-rounded',
				)
			),
		),
	),

	// Buttons.
	'button-single'              => array(
		'blocks' => array(
			array(
				'core/buttons',
				array(),
				array(
					array(
						'core/button',
						array(
							'text' => 'Contact us',
							'url'  => 'https://example.test/contact/',
						),
					),
				),
			),
		),
	),
	'button-multiple'            => array(
		'blocks' => array(
			array(
				'core/buttons',
				array(
					'layout' => array(
						'type'           => 'flex',
						'justifyContent' => 'center',
					),
				),
				array(
					array(
						'core/button',
						array(
							'text' => 'One',
							'url'  => '/one',
						),
					),
					array(
						'core/button',
						array(
							'text' => 'Two',
							'url'  => '/two',
						),
					),
				),
			),
		),
	),
	'button-colors'              => array(
		'blocks' => array(
			array(
				'core/buttons',
				array(),
				array(
					array(
						'core/button',
						array(
							'text'            => 'Go',
							'url'             => 'https://g.test',
							'backgroundColor' => 'primary',
							'textColor'       => 'base',
							'style'           => array( 'border' => array( 'radius' => '5px' ) ),
						),
					),
				),
			),
		),
	),
	'button-custom-colors'       => array(
		'blocks' => array(
			array(
				'core/buttons',
				array(),
				array(
					array(
						'core/button',
						array(
							'text'  => 'Go',
							'url'   => 'https://g.test',
							'style' => array(
								'color'   => array(
									'background' => '#e2001a',
									'text'       => '#ffffff',
								),
								'spacing' => array(
									'padding' => array(
										'top'    => '12px',
										'bottom' => '12px',
										'left'   => '24px',
										'right'  => '24px',
									),
								),
							),
						),
					),
				),
			),
		),
	),
	'button-outline-target'      => array(
		'blocks' => array(
			array(
				'core/buttons',
				array(),
				array(
					array(
						'core/button',
						array(
							'text'       => 'External',
							'url'        => 'https://ext.test',
							'className'  => 'is-style-outline',
							'linkTarget' => '_blank',
							'rel'        => 'noreferrer noopener',
						),
					),
				),
			),
		),
	),
	'button-font-size'           => array(
		'blocks' => array(
			array(
				'core/buttons',
				array(),
				array(
					array(
						'core/button',
						array(
							'text'     => 'Big',
							'url'      => '/big',
							'fontSize' => 'large',
						),
					),
				),
			),
		),
	),
	'button-no-url'              => array( 'blocks' => array( array( 'core/buttons', array(), array( array( 'core/button', array( 'text' => 'No link' ) ) ) ) ) ),

	// Separator and spacer.
	'separator-default'          => array( 'blocks' => array( array( 'core/separator' ) ) ),
	'separator-wide'             => array( 'blocks' => array( array( 'core/separator', array( 'className' => 'is-style-wide' ) ) ) ),
	'separator-dots-color'       => array(
		'blocks' => array(
			array(
				'core/separator',
				array(
					'className'       => 'is-style-dots',
					'backgroundColor' => 'primary',
				),
			),
		),
	),
	'separator-custom-color'     => array( 'blocks' => array( array( 'core/separator', array( 'style' => array( 'color' => array( 'background' => '#cccccc' ) ) ) ) ) ),
	'spacer-px'                  => array( 'blocks' => array( array( 'core/spacer', array( 'height' => '40px' ) ) ) ),
	'spacer-rem'                 => array( 'blocks' => array( array( 'core/spacer', array( 'height' => '3rem' ) ) ) ),

	// Group.
	'group-constrained'          => array( 'blocks' => array( array( 'core/group', array( 'layout' => array( 'type' => 'constrained' ) ), array( $p( 'a' ), $p( 'b' ) ) ) ) ),
	'group-full-bg'              => array(
		'blocks' => array(
			array(
				'core/group',
				array(
					'align'           => 'full',
					'backgroundColor' => 'base',
					'layout'          => array( 'type' => 'constrained' ),
					'style'           => array( 'dimensions' => array( 'minHeight' => '400px' ) ),
				),
				array( $p( 'Full width' ) ),
			),
		),
	),
	'group-flex-row'             => array(
		'blocks' => array(
			array(
				'core/group',
				array(
					'layout' => array(
						'type'           => 'flex',
						'flexWrap'       => 'nowrap',
						'justifyContent' => 'space-between',
					),
				),
				array( $p( 'left' ), $p( 'right' ) ),
			),
		),
	),
	'group-flex-column'          => array(
		'blocks' => array(
			array(
				'core/group',
				array(
					'layout' => array(
						'type'        => 'flex',
						'orientation' => 'vertical',
					),
				),
				array( $p( 'top' ), $p( 'bottom' ) ),
			),
		),
	),
	'group-grid'                 => array(
		'blocks' => array(
			array(
				'core/group',
				array(
					'layout' => array(
						'type'        => 'grid',
						'columnCount' => 3,
					),
				),
				array( $p( '1' ), $p( '2' ), $p( '3' ) ),
			),
		),
	),
	'group-padding-gap'          => array(
		'blocks' => array(
			array(
				'core/group',
				array(
					'style'  => array(
						'spacing' => array(
							'padding'  => array(
								'top'    => 'var:preset|spacing|50',
								'bottom' => 'var:preset|spacing|50',
							),
							'blockGap' => '2rem',
						),
					),
					'layout' => array( 'type' => 'constrained' ),
				),
				array( $p( 'padded' ) ),
			),
		),
	),
	'group-background-image'     => array(
		'blocks' => array(
			array(
				'core/group',
				array(
					'style'  => array(
						'background' => array(
							'backgroundImage'    => array(
								'url'    => 'https://example.test/wp-content/uploads/bg.jpg',
								'id'     => 44,
								'source' => 'file',
								'title'  => 'bg',
							),
							'backgroundSize'     => 'cover',
							'backgroundPosition' => '50% 50%',
						),
					),
					'layout' => array( 'type' => 'constrained' ),
				),
				array( $p( 'On image' ) ),
			),
		),
	),
	'group-gradient'             => array(
		'blocks' => array(
			array(
				'core/group',
				array(
					'style'  => array( 'color' => array( 'gradient' => 'linear-gradient(259deg,rgba(0,0,0,0.17) 18%,#ad1f5f 80%)' ) ),
					'layout' => array( 'type' => 'constrained' ),
				),
				array( $p( 'On gradient' ) ),
			),
		),
	),
	'group-background-fixed'     => array(
		'requires' => array( 'feature:background_attachment' ),
		'blocks'   => array(
			array(
				'core/group',
				array(
					'style'  => array(
						'background' => array(
							'backgroundImage'      => array(
								'url'    => 'https://example.test/wp-content/uploads/bg.jpg',
								'id'     => 44,
								'source' => 'file',
								'title'  => 'bg',
							),
							'backgroundSize'       => 'cover',
							'backgroundAttachment' => 'fixed',
						),
					),
					'layout' => array( 'type' => 'constrained' ),
				),
				array( $p( 'Fixed image' ) ),
			),
		),
	),
	'group-image-gradient'       => array(
		'requires' => array( 'feature:background_gradient' ),
		'blocks'   => array(
			array(
				'core/group',
				array(
					'style'  => array(
						'background' => array(
							'backgroundImage' => array(
								'url'    => 'https://example.test/wp-content/uploads/bg.jpg',
								'id'     => 44,
								'source' => 'file',
								'title'  => 'bg',
							),
							'backgroundSize'  => 'cover',
							'gradient'        => 'linear-gradient(180deg,#ad1f5f 0%,rgba(255,255,255,0) 100%)',
						),
					),
					'layout' => array( 'type' => 'constrained' ),
				),
				array( $p( 'Gradient over image' ) ),
			),
		),
	),
	'group-section-border'       => array(
		'blocks' => array(
			array(
				'core/group',
				array(
					'tagName' => 'section',
					'anchor'  => 'about',
					'style'   => array(
						'border' => array(
							'width'  => '1px',
							'style'  => 'solid',
							'color'  => '#dddddd',
							'radius' => '12px',
						),
					),
				),
				array( $p( 'Bordered section' ) ),
			),
		),
	),
	'group-text-colors'          => array(
		'blocks' => array(
			array(
				'core/group',
				array(
					'textColor' => 'base',
					'style'     => array( 'color' => array( 'background' => '#123456' ) ),
					'layout'    => array( 'type' => 'default' ),
				),
				array( $p( 'inherit color' ) ),
			),
		),
	),
	'group-nested'               => array(
		'blocks' => array(
			array(
				'core/group',
				array(
					'align'  => 'full',
					'layout' => array( 'type' => 'constrained' ),
				),
				array( array( 'core/group', array( 'layout' => array( 'type' => 'flex' ) ), array( $p( 'inner' ) ) ) ),
			),
		),
	),

	// Cover.
	'cover-color'                => array(
		'blocks' => array(
			array(
				'core/cover',
				array(
					'customOverlayColor' => '#1e3a5f',
					'isDark'             => true,
					'layout'             => array( 'type' => 'constrained' ),
				),
				array( $p( 'On color' ) ),
			),
		),
	),
	'cover-image'                => array(
		'blocks' => array(
			array(
				'core/cover',
				array(
					'url'                => 'https://example.test/wp-content/uploads/hero.jpg',
					'id'                 => 51,
					'alt'                => 'Hero',
					'sizeSlug'           => 'large',
					'dimRatio'           => 40,
					'customOverlayColor' => '#000000',
					'focalPoint'         => array(
						'x' => 0.3,
						'y' => 0.75,
					),
					'layout'             => array( 'type' => 'constrained' ),
				),
				array(
					array(
						'core/heading',
						array(
							'content' => 'Slide title',
							'level'   => 2,
						),
					),
					$p( 'Slide text' ),
				),
			),
		),
	),
	'cover-video'                => array(
		'blocks' => array(
			array(
				'core/cover',
				array(
					'url'            => 'https://example.test/wp-content/uploads/hero.mp4',
					'backgroundType' => 'video',
					'dimRatio'       => 0,
					'isDark'         => false,
					'minHeight'      => 60,
					'minHeightUnit'  => 'vh',
					'layout'         => array( 'type' => 'constrained' ),
				),
				array( $p( 'On video' ) ),
			),
		),
	),
	'cover-video-poster'         => array(
		'blocks' => array(
			array(
				'core/cover',
				array(
					'url'                => 'https://example.test/wp-content/uploads/hero.mp4',
					'backgroundType'     => 'video',
					'poster'             => 'https://example.test/wp-content/uploads/hero.jpg',
					'focalPoint'         => array(
						'x' => 0.5,
						'y' => 0.25,
					),
					'dimRatio'           => 30,
					'customOverlayColor' => '#000000',
					'layout'             => array( 'type' => 'constrained' ),
				),
				array( $p( 'Poster' ) ),
			),
		),
	),
	'cover-light-preset'         => array(
		'blocks' => array(
			array(
				'core/cover',
				array(
					'url'          => 'https://example.test/wp-content/uploads/light.jpg',
					'id'           => 52,
					'dimRatio'     => 50,
					'overlayColor' => 'base',
					'isDark'       => false,
					'layout'       => array( 'type' => 'constrained' ),
				),
				array( $p( 'Light' ) ),
			),
		),
	),
	'cover-position'             => array(
		'blocks' => array(
			array(
				'core/cover',
				array(
					'customOverlayColor' => '#bbbbbb',
					'contentPosition'    => 'bottom left',
					'minHeight'          => 25,
					'minHeightUnit'      => 'vh',
					'layout'             => array( 'type' => 'constrained' ),
				),
				array(
					array(
						'core/heading',
						array(
							'content' => 'Left',
							'style'   => array( 'typography' => array( 'textAlign' => 'left' ) ),
						),
					),
					array(
						'core/buttons',
						array(),
						array(
							array(
								'core/button',
								array(
									'text' => 'Go',
									'url'  => 'https://example.test/',
								),
							),
						),
					),
				),
			),
		),
	),
	'cover-gradient'             => array(
		'blocks' => array(
			array(
				'core/cover',
				array(
					'url'            => 'https://example.test/wp-content/uploads/grad.jpg',
					'id'             => 55,
					'dimRatio'       => 80,
					'customGradient' => 'linear-gradient(180deg,rgba(0,0,0,0.6) 0%,rgba(0,0,0,0) 100%)',
					'isDark'         => true,
					'layout'         => array( 'type' => 'constrained' ),
				),
				array( $p( 'Gradient' ) ),
			),
		),
	),
	'cover-container-overlay'    => array(
		'blocks' => array(
			array(
				'core/cover',
				array(
					'url'                => 'https://example.test/wp-content/uploads/hero.jpg',
					'hasParallax'        => true,
					'dimRatio'           => 100,
					'focalPoint'         => array(
						'x' => 0.5,
						'y' => 0,
					),
					'minHeight'          => 90,
					'minHeightUnit'      => 'vh',
					'contentPosition'    => 'top center',
					'isDark'             => false,
					'customOverlayColor' => 'rgba(255,255,255,0.57)',
					'align'              => 'full',
					'tagName'            => 'section',
					'metadata'           => array( 'name' => 'Hero' ),
					'layout'             => array(
						'type'        => 'constrained',
						'contentSize' => 'var(--wp--style--global--wide-size)',
					),
					'style'              => array(
						'spacing' => array(
							'padding'  => array(
								'top'    => '0',
								'right'  => '0',
								'bottom' => '0',
								'left'   => '0',
							),
							'blockGap' => '20px',
						),
					),
				),
				array( $p( 'Overlay' ) ),
			),
		),
	),
	'cover-text-inherit'         => array(
		'blocks' => array(
			array(
				'core/cover',
				array(
					'url'                => 'https://example.test/wp-content/uploads/hero.jpg',
					'dimRatio'           => 30,
					'customOverlayColor' => '#0c1431',
					'focalPoint'         => array(
						'x' => 0.5,
						'y' => 1,
					),
					'style'              => array( 'color' => array( 'text' => 'inherit' ) ),
					'layout'             => array( 'type' => 'constrained' ),
				),
				array( $p( 'Inherits' ) ),
			),
		),
	),
	'navigation-text-color'      => array(
		'blocks' => array(
			array(
				'core/navigation',
				array(
					'customTextColor' => '#ffffff',
					'layout'          => array(
						'type'           => 'flex',
						'justifyContent' => 'right',
					),
				),
				array(
					array(
						'core/navigation-link',
						array(
							'label'          => 'Impressum',
							'kind'           => 'custom',
							'url'            => 'https://example.test/impressum/',
							'isTopLevelLink' => true,
							'anchor'         => 'legal',
						),
					),
				),
			),
		),
	),
	'cover-parallax'             => array(
		'blocks' => array(
			array(
				'core/cover',
				array(
					'url'         => 'https://example.test/wp-content/uploads/para.jpg',
					'id'          => 53,
					'hasParallax' => true,
					'dimRatio'    => 0,
					'isDark'      => false,
					'layout'      => array( 'type' => 'constrained' ),
				),
				array( $p( 'Parallax' ) ),
			),
		),
	),
	'cover-min-height-align'     => array(
		'blocks' => array(
			array(
				'core/cover',
				array(
					'url'                => 'https://example.test/wp-content/uploads/tall.jpg',
					'id'                 => 54,
					'dimRatio'           => 30,
					'customOverlayColor' => '#222222',
					'minHeight'          => 420,
					'minHeightUnit'      => 'px',
					'align'              => 'full',
					'contentPosition'    => 'center center',
					'style'              => array(
						'spacing' => array(
							'padding' => array(
								'top'    => '40px',
								'bottom' => '40px',
							),
						),
					),
					'layout'             => array( 'type' => 'constrained' ),
				),
				array( $p( 'Tall' ) ),
			),
		),
	),

	// Columns.
	'columns-equal'              => array( 'blocks' => array( array( 'core/columns', array(), array( array( 'core/column', array(), array( $p( 'L' ) ) ), array( 'core/column', array(), array( $p( 'R' ) ) ) ) ) ) ),
	'columns-widths'             => array( 'blocks' => array( array( 'core/columns', array(), array( array( 'core/column', array( 'width' => '33.33%' ), array( $p( 'narrow' ) ) ), array( 'core/column', array( 'width' => '66.66%' ), array( $p( 'wide' ) ) ) ) ) ) ),
	'columns-not-stacked'        => array(
		'blocks' => array(
			array(
				'core/columns',
				array(
					'isStackedOnMobile' => false,
					'verticalAlignment' => 'center',
				),
				array( array( 'core/column', array(), array( $p( 'a' ) ) ), array( 'core/column', array(), array( $p( 'b' ) ) ) ),
			),
		),
	),
	'columns-styled'             => array(
		'blocks' => array(
			array(
				'core/columns',
				array(
					'align'           => 'wide',
					'backgroundColor' => 'base',
					'style'           => array( 'spacing' => array( 'padding' => array( 'top' => '30px' ) ) ),
				),
				array(
					array(
						'core/column',
						array(
							'verticalAlignment' => 'top',
							'style'             => array( 'color' => array( 'background' => '#fafafa' ) ),
						),
						array( $p( 'a' ) ),
					),
					array( 'core/column', array( 'width' => '25%' ), array( $p( 'b' ) ) ),
				),
			),
		),
	),

	// Table.
	'table-basic'                => array(
		'blocks' => array(
			array(
				'core/table',
				array(
					'head' => array(
						array(
							'cells' => array(
								array(
									'content' => 'Name',
									'tag'     => 'th',
								),
								array(
									'content' => 'Price',
									'tag'     => 'th',
								),
							),
						),
					),
					'body' => array(
						array(
							'cells' => array(
								array(
									'content' => 'Tea',
									'tag'     => 'td',
								),
								array(
									'content' => '3 CHF',
									'tag'     => 'td',
								),
							),
						),
					),
				),
			),
		),
	),
	'table-fixed-caption'        => array(
		'blocks' => array(
			array(
				'core/table',
				array(
					'hasFixedLayout' => true,
					'caption'        => 'Prices',
					'body'           => array(
						array(
							'cells' => array(
								array(
									'content' => 'a',
									'tag'     => 'td',
								),
							),
						),
					),
					'foot'           => array(
						array(
							'cells' => array(
								array(
									'content' => 'sum',
									'tag'     => 'td',
								),
							),
						),
					),
				),
			),
		),
	),

	// Raw.
	'html-raw'                   => array( 'blocks' => array( array( 'core/html', array( 'content' => '<div class="legacy"><iframe src="https://maps.example/embed"></iframe></div>' ) ) ) ),
	'shortcode-self-closing'     => array( 'blocks' => array( array( 'core/shortcode', array( 'text' => '[contact-form-7 id="12" title="Contact"]' ) ) ) ),
	'shortcode-enclosing'        => array( 'blocks' => array( array( 'core/shortcode', array( 'text' => '[my_box color="red"]Inner text[/my_box]' ) ) ) ),

	// Media.
	'image-margin-center'        => array(
		'blocks' => array(
			$img(
				30,
				array(
					'align'    => 'center',
					'sizeSlug' => 'full',
					'style'    => array( 'spacing' => array( 'margin' => array( 'bottom' => 'var:preset|spacing|30' ) ) ),
				)
			),
		),
	),
	'embed-youtube'              => array(
		'blocks' => array(
			array(
				'core/embed',
				array(
					'url'              => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
					'type'             => 'video',
					'providerNameSlug' => 'youtube',
					'responsive'       => true,
					'className'        => 'wp-embed-aspect-16-9 wp-has-aspect-ratio',
				),
			),
		),
	),
	'embed-vimeo'                => array(
		'blocks' => array(
			array(
				'core/embed',
				array(
					'url'              => 'https://vimeo.com/76979871',
					'type'             => 'video',
					'providerNameSlug' => 'vimeo',
					'responsive'       => true,
					'className'        => 'wp-embed-aspect-16-9 wp-has-aspect-ratio',
				),
			),
		),
	),
	'video-basic'                => array(
		'blocks' => array(
			array(
				'core/video',
				array(
					'id'  => 5,
					'src' => 'https://example.test/wp-content/uploads/clip.mp4',
				),
			),
		),
	),
	'video-options'              => array(
		'blocks' => array(
			array(
				'core/video',
				array(
					'src'         => 'https://example.test/clip.mp4',
					'autoplay'    => true,
					'loop'        => true,
					'muted'       => true,
					'playsInline' => true,
					'controls'    => false,
					'caption'     => 'Loop',
				),
			),
		),
	),
	'gallery-three'              => array(
		'blocks' => array(
			array(
				'core/gallery',
				array(
					'columns' => 3,
					'linkTo'  => 'none',
				),
				array( $img( 1 ), $img( 2 ), $img( 3 ) ),
			),
		),
	),
	'gallery-default-nocrop'     => array(
		'blocks' => array(
			array(
				'core/gallery',
				array(
					'imageCrop' => false,
					'linkTo'    => 'none',
					'caption'   => 'Gallery caption',
				),
				array( $img( 4 ), $img( 5 ) ),
			),
		),
	),

	// Interactive.
	'details-open'               => array(
		'blocks' => array(
			array(
				'core/details',
				array(
					'summary'     => 'Question?',
					'showContent' => true,
				),
				array( $p( 'Answer.' ) ),
			),
		),
	),
	'details-closed'             => array( 'blocks' => array( array( 'core/details', array( 'summary' => 'Closed <strong>one</strong>' ), array( $p( 'Hidden answer.' ), $p( 'More.' ) ) ) ) ),
	'accordion-basic'            => array(
		'requires' => array( 'block:core/accordion' ),
		'blocks'   => array(
			array(
				'core/accordion',
				array(),
				array(
					array( 'core/accordion-item', array(), array( array( 'core/accordion-heading', array( 'title' => 'First' ) ), array( 'core/accordion-panel', array(), array( $p( 'One' ) ) ) ) ),
					array(
						'core/accordion-item',
						array( 'openByDefault' => true ),
						array(
							array(
								'core/accordion-heading',
								array(
									'title'         => 'Second',
									'openByDefault' => true,
								),
							),
							array( 'core/accordion-panel', array(), array( $p( 'Two' ) ) ),
						),
					),
				),
			),
		),
	),
	'accordion-icon-left'        => array(
		'requires' => array( 'block:core/accordion' ),
		'blocks'   => array(
			array(
				'core/accordion',
				array( 'iconPosition' => 'left' ),
				array(
					array(
						'core/accordion-item',
						array(),
						array(
							array(
								'core/accordion-heading',
								array(
									'title'        => 'Left icon',
									'iconPosition' => 'left',
								),
							),
							array( 'core/accordion-panel', array(), array( $p( 'x' ) ) ),
						),
					),
				),
			),
		),
	),
	'tabs-basic'                 => array(
		'requires' => array( 'block:core/tabs' ),
		'blocks'   => array(
			array(
				'core/tabs',
				array(),
				array(
					array( 'core/tab-list', array( 'tabs' => array( array( 'label' => 'One' ), array( 'label' => 'Two' ) ) ) ),
					array( 'core/tab-panels', array(), array( array( 'core/tab-panel', array( 'label' => 'One' ), array( $p( 'p1' ) ) ), array( 'core/tab-panel', array( 'label' => 'Two' ), array( $p( 'p2' ) ) ) ) ),
				),
			),
		),
	),

	// Query loop and theme blocks.
	'query-grid'                 => array(
		'requires' => array( '!feature:query_tax_include' ),
		'blocks'   => array( $query_grid( array( 'category' => array( 9 ) ) ) ),
	),
	'query-grid-tax-include'     => array(
		'requires' => array( 'feature:query_tax_include' ),
		'blocks'   => array( $query_grid( array( 'include' => array( 'category' => array( 9 ) ) ) ) ),
	),
	'query-list-section'         => array(
		'requires' => array( '!feature:post_date_binding' ),
		'blocks'   => array( $query_list( array() ) ),
	),
	'query-list-date-binding'    => array(
		'requires' => array( 'feature:post_date_binding' ),
		'blocks'   => array(
			$query_list(
				array(
					'metadata' => array(
						'bindings' => array(
							'datetime' => array(
								'source' => 'core/post-data',
								'args'   => array( 'field' => 'date' ),
							),
						),
					),
				)
			),
		),
	),
	'theme-blocks'               => array(
		'blocks' => array(
			array( 'core/site-logo' ),
			array( 'core/site-title' ),
			array( 'core/site-tagline' ),
			array( 'core/post-title', array( 'level' => 1 ) ),
			array( 'core/post-content' ),
			array( 'core/post-featured-image' ),
			array(
				'core/search',
				array(
					'label'      => 'Search',
					'buttonText' => 'Search',
				),
			),
		),
	),
	'theme-template-shell'       => array(
		'blocks' => array(
			array(
				'core/template-part',
				array(
					'slug'    => 'header',
					'tagName' => 'header',
					'area'    => 'header',
				),
			),
			array(
				'core/group',
				array(
					'tagName' => 'main',
					'layout'  => array( 'type' => 'constrained' ),
				),
				array( array( 'core/post-title', array( 'level' => 1 ) ), array( 'core/post-content', array( 'layout' => array( 'type' => 'constrained' ) ) ) ),
			),
			array(
				'core/template-part',
				array(
					'slug'    => 'footer-shop',
					'tagName' => 'footer',
					'area'    => 'footer',
				),
			),
		),
	),
	'theme-navigation'           => array(
		'blocks' => array(
			array(
				'core/navigation',
				array(
					'ref'         => 42,
					'overlayMenu' => 'mobile',
				),
			),
			array( 'core/navigation' ),
		),
	),
	'theme-post-meta'            => array(
		'blocks' => array(
			array(
				'core/group',
				array(
					'layout' => array(
						'type'     => 'flex',
						'flexWrap' => 'wrap',
					),
				),
				array( array( 'core/post-date' ), array( 'core/post-author-name' ), array( 'core/post-terms', array( 'term' => 'category' ) ) ),
			),
			array(
				'core/group',
				array(
					'layout' => array(
						'type'           => 'flex',
						'justifyContent' => 'space-between',
					),
				),
				array( array( 'core/post-navigation-link', array( 'type' => 'previous' ) ), array( 'core/post-navigation-link' ) ),
			),
		),
	),
	'theme-author-box'           => array(
		'blocks' => array(
			array(
				'core/group',
				array(
					'layout' => array(
						'type'     => 'flex',
						'flexWrap' => 'nowrap',
					),
				),
				array( array( 'core/avatar', array( 'size' => 64 ) ), array( 'core/group', array( 'layout' => array( 'type' => 'default' ) ), array( array( 'core/post-author-name' ), array( 'core/post-author-biography' ) ) ) ),
			),
		),
	),
	'theme-archive'              => array(
		'blocks' => array(
			array( 'core/query-title', array( 'type' => 'archive' ) ),
			array( 'core/term-description' ),
			array(
				'core/query',
				array(
					'queryId' => 3,
					'query'   => array(
						'perPage'  => 10,
						'pages'    => 0,
						'offset'   => 0,
						'postType' => 'post',
						'order'    => 'desc',
						'orderBy'  => 'date',
						'author'   => '',
						'search'   => '',
						'exclude'  => array(),
						'sticky'   => '',
						'inherit'  => true,
					),
				),
				array(
					array( 'core/post-template', array(), array( array( 'core/post-title', array( 'isLink' => true ) ), array( 'core/post-excerpt' ) ) ),
					array(
						'core/query-pagination',
						array(
							'layout' => array(
								'type'           => 'flex',
								'justifyContent' => 'space-between',
							),
						),
						array( array( 'core/query-pagination-previous' ), array( 'core/query-pagination-numbers' ), array( 'core/query-pagination-next' ) ),
					),
					array( 'core/query-no-results', array(), array( array( 'core/paragraph', array( 'content' => 'Nothing found.' ) ) ) ),
				),
			),
		),
	),
	'theme-comments'             => array( 'blocks' => array( array( 'core/comments', array(), array( array( 'core/comments-title' ), array( 'core/comment-template', array(), array( array( 'core/comment-author-name' ), array( 'core/comment-date' ), array( 'core/comment-content' ), array( 'core/comment-reply-link' ), array( 'core/comment-edit-link' ) ) ), array( 'core/comments-pagination', array(), array( array( 'core/comments-pagination-previous' ), array( 'core/comments-pagination-numbers' ), array( 'core/comments-pagination-next' ) ) ), array( 'core/post-comments-form' ) ) ) ) ),
	'theme-navigation-links'     => array(
		'blocks' => array(
			array(
				'core/navigation',
				array(
					'layout' => array(
						'type'           => 'flex',
						'justifyContent' => 'center',
					),
				),
				array(
					array(
						'core/navigation-submenu',
						array(
							'label' => 'Services',
							'kind'  => 'custom',
							'url'   => 'https://example.test/services',
						),
						array(
							array(
								'core/navigation-link',
								array(
									'label' => 'Cleaning',
									'kind'  => 'custom',
									'url'   => 'https://example.test/cleaning',
								),
							),
						),
					),
					array(
						'core/navigation-link',
						array(
							'label'          => 'Contact',
							'kind'           => 'custom',
							'url'            => 'https://example.test/contact',
							'isTopLevelLink' => true,
						),
					),
				),
			),
		),
	),
	'theme-navigation-options'   => array(
		'blocks' => array(
			array(
				'core/navigation',
				array(
					'ref'         => 42,
					'overlayMenu' => 'always',
					'layout'      => array(
						'type'        => 'flex',
						'orientation' => 'vertical',
					),
				),
			),
		),
	),
	'theme-post-nav-labels'      => array(
		'blocks' => array(
			array(
				'core/group',
				array(
					'layout' => array(
						'type'           => 'flex',
						'justifyContent' => 'space-between',
					),
				),
				array(
					array(
						'core/post-navigation-link',
						array(
							'type'      => 'previous',
							'label'     => 'Voriger',
							'showTitle' => true,
							'linkLabel' => true,
						),
					),
					array(
						'core/post-navigation-link',
						array(
							'label'     => 'Nächster',
							'showTitle' => true,
							'linkLabel' => true,
						),
					),
				),
			),
		),
	),
	'theme-meta-modified'        => array(
		'requires' => array( 'feature:post_date_binding' ),
		'blocks'   => array(
			array(
				'core/group',
				array(
					'layout' => array(
						'type'     => 'flex',
						'flexWrap' => 'wrap',
					),
				),
				array(
					array( 'core/post-date', array( 'format' => 'H:i' ) ),
					array(
						'core/post-date',
						array(
							'metadata' => array(
								'bindings' => array(
									'datetime' => array(
										'source' => 'core/post-data',
										'args'   => array( 'field' => 'modified' ),
									),
								),
							),
						),
					),
					array( 'core/post-terms', array( 'term' => 'post_tag' ) ),
				),
			),
		),
	),
	'theme-meta-modified-legacy' => array(
		'requires' => array( '!feature:post_date_binding' ),
		'blocks'   => array(
			array(
				'core/group',
				array(
					'layout' => array(
						'type'     => 'flex',
						'flexWrap' => 'wrap',
					),
				),
				array( array( 'core/post-date', array( 'format' => 'H:i' ) ), array( 'core/post-date', array( 'displayType' => 'modified' ) ) ),
			),
		),
	),
	'theme-loop-labels'          => array(
		'blocks' => array(
			array(
				'core/query',
				array(
					'queryId' => 4,
					'query'   => array(
						'perPage'  => 20,
						'pages'    => 0,
						'offset'   => 0,
						'postType' => 'post',
						'order'    => 'desc',
						'orderBy'  => 'date',
						'author'   => '',
						'search'   => '',
						'exclude'  => array(),
						'sticky'   => '',
						'inherit'  => false,
					),
				),
				array(
					array(
						'core/post-template',
						array(
							'layout' => array(
								'type'        => 'grid',
								'columnCount' => 3,
							),
						),
						array( array( 'core/post-featured-image', array( 'isLink' => true ) ), array( 'core/post-title', array( 'isLink' => true ) ) ),
					),
					array(
						'core/query-pagination',
						array(
							'layout' => array(
								'type'           => 'flex',
								'justifyContent' => 'space-between',
							),
						),
						array( array( 'core/query-pagination-previous', array( 'label' => 'Voriger' ) ), array( 'core/query-pagination-next', array( 'label' => 'Nächster' ) ) ),
					),
					array( 'core/query-no-results', array(), array( array( 'core/paragraph', array( 'content' => 'It seems we can’t find what you’re looking for.' ) ) ) ),
				),
			),
		),
	),
	'theme-search-title'         => array(
		'blocks' => array(
			array(
				'core/query-title',
				array(
					'level' => 1,
					'type'  => 'archive',
				),
			),
			array(
				'core/search',
				array(
					'label'       => 'Search',
					'buttonText'  => 'Go',
					'placeholder' => 'Search…',
				),
			),
			array(
				'core/post-title',
				array(
					'level'  => 3,
					'isLink' => true,
				),
			),
		),
	),

	// Dynamic / references.
	'social-links'               => array(
		'blocks' => array(
			array(
				'core/social-links',
				array(),
				array(
					array(
						'core/social-link',
						array(
							'url'     => 'https://facebook.com/x',
							'service' => 'facebook',
						),
					),
					array(
						'core/social-link',
						array(
							'url'     => 'https://instagram.com/x',
							'service' => 'instagram',
						),
					),
					array(
						'core/social-link',
						array(
							'url'     => 'mailto:a@example.test',
							'service' => 'mail',
						),
					),
				),
			),
		),
	),
	'social-links-labels'        => array(
		'blocks' => array(
			array(
				'core/social-links',
				array(
					'showLabels' => true,
					'size'       => 'has-large-icon-size',
					'className'  => 'is-style-logos-only',
				),
				array(
					array(
						'core/social-link',
						array(
							'url'     => 'https://x.com/x',
							'service' => 'x',
						),
					),
				),
			),
		),
	),
	'block-reference'            => array( 'blocks' => array( array( 'core/block', array( 'ref' => 123 ) ) ) ),
	'icon-check'                 => array(
		'requires' => array( 'block:core/icon' ),
		'blocks'   => array( array( 'core/icon', array( 'icon' => 'core/check' ) ) ),
	),
	'breadcrumbs'                => array(
		'requires' => array( 'block:core/breadcrumbs' ),
		'blocks'   => array( array( 'core/breadcrumbs' ) ),
	),
	'preformatted'               => array( 'blocks' => array( array( 'core/preformatted', array( 'content' => "Line 1\nLine 2" ) ) ) ),
	'code'                       => array( 'blocks' => array( array( 'core/code', array( 'content' => 'if ( a &lt; b ) { return; }' ) ) ) ),

	// Visibility, custom CSS, responsive (stripped on branches without the feature).
	'form-placeholder'           => array(
		'blocks' => array(
			array(
				'core/group',
				array(
					'metadata' => array(
						'name'            => 'Form placeholder',
						'blockVisibility' => false,
					),
					'layout'   => array( 'type' => 'constrained' ),
				),
				array( $p( 'Form ‘Contact’ (Avada) was removed during migration. Replace this block with your form plugin.' ) ),
			),
		),
	),
	'visibility-viewport'        => array(
		'blocks' => array(
			$p(
				'Desktop only',
				array(
					'metadata' => array(
						'blockVisibility' => array(
							'viewport' => array(
								'mobile' => false,
								'tablet' => false,
							),
						),
					),
				)
			),
		),
	),
	'custom-css-paragraph'       => array( 'blocks' => array( $p( 'Styled', array( 'style' => array( 'css' => 'letter-spacing: 2px;' ) ) ) ) ),
	'custom-css-group'           => array(
		'blocks' => array(
			array(
				'core/group',
				array(
					'style'  => array( 'css' => '& p { color: red; }' ),
					'layout' => array( 'type' => 'constrained' ),
				),
				array( $p( 'red' ) ),
			),
		),
	),
	'responsive-custom-css'      => array(
		'requires' => array( 'feature:responsive_css' ),
		'blocks'   => array(
			array(
				'core/group',
				array(
					'style'  => array( '@mobile' => array( 'css' => '&{flex-wrap:wrap !important}' ) ),
					'layout' => array(
						'type'     => 'flex',
						'flexWrap' => 'nowrap',
					),
				),
				array( $p( 'Wraps on phones' ) ),
			),
			array(
				'core/columns',
				array( 'style' => array( '@tablet' => array( 'css' => '&.wp-block-columns { display: grid !important; }' ) ) ),
				array( array( 'core/column', array(), array( $p( 'One' ) ) ), array( 'core/column', array(), array( $p( 'Two' ) ) ) ),
			),
		),
	),
	'responsive-paragraph'       => array(
		'blocks' => array(
			$p(
				'Responsive',
				array(
					'style' => array(
						'spacing' => array( 'padding' => array( 'top' => '40px' ) ),
						'@tablet' => array( 'spacing' => array( 'padding' => array( 'top' => '20px' ) ) ),
						'@mobile' => array( 'typography' => array( 'fontSize' => '14px' ) ),
					),
				)
			),
		),
	),
	'responsive-group'           => array(
		'blocks' => array(
			array(
				'core/group',
				array(
					'style'  => array(
						'spacing' => array(
							'padding' => array(
								'left'  => '60px',
								'right' => '60px',
							),
						),
						'@mobile' => array(
							'spacing' => array(
								'padding' => array(
									'left'  => '10px',
									'right' => '10px',
								),
							),
						),
					),
					'layout' => array( 'type' => 'constrained' ),
				),
				array( $p( 'g' ) ),
			),
		),
	),

	// Composite page.
	'page-composite'             => array(
		'blocks' => array(
			array(
				'core/group',
				array(
					'align'           => 'full',
					'backgroundColor' => 'base',
					'layout'          => array( 'type' => 'constrained' ),
				),
				array(
					array(
						'core/heading',
						array(
							'content' => 'Welcome',
							'level'   => 1,
							'style'   => array( 'typography' => array( 'textAlign' => 'center' ) ),
						),
					),
					array(
						'core/columns',
						array(),
						array(
							array( 'core/column', array( 'width' => '50%' ), array( $img( 21 ), $p( 'Left text' ) ) ),
							array(
								'core/column',
								array( 'width' => '50%' ),
								array(
									array( 'core/list', array(), array( array( 'core/list-item', array( 'content' => 'Point' ) ) ) ),
									array(
										'core/buttons',
										array(),
										array(
											array(
												'core/button',
												array(
													'text' => 'More',
													'url'  => '/more',
												),
											),
										),
									),
								),
							),
						),
					),
				),
			),
			array( 'core/separator' ),
			array( 'core/shortcode', array( 'text' => '[gallery ids="1,2"]' ) ),
		),
	),
);
