<?php
/**
 * Templates for posts and pages the builder did not make, on a theme that has
 * almost no design of its own.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Theme;

use ByeByeBuilder\Blocks\Block;
use ByeByeBuilder\Blocks\Factory;

defined( 'ABSPATH' ) || exit;

/**
 * Elementor's Hello theme shows the title, the content, the tags and the
 * comments below each other and nothing else. The target theme would add its
 * own design to these posts (date, author box, more posts), so they get a
 * template with the same few core blocks instead.
 */
final class PlainTemplate {

	/**
	 * Themes with this layout.
	 */
	private const THEMES = array( 'hello-elementor' );

	/**
	 * Width of the content on large screens.
	 */
	private const WIDTH = '1140px';

	/**
	 * Width of the content on tablets.
	 */
	private const TABLET_WIDTH = '600px';

	/**
	 * Whether a template is made here instead of taken from the target theme.
	 *
	 * @param string $slug Template slug.
	 */
	public static function has( string $slug ): bool {
		$is_plain_theme = in_array( get_template(), self::THEMES, true );
		$is_known       = in_array( $slug, array( 'single', 'page' ), true );
		return $is_plain_theme && $is_known;
	}

	/**
	 * Blocks between header and footer.
	 *
	 * @param string             $slug    Template slug: single or page.
	 * @param Factory            $factory Block factory.
	 * @param array<int, string> $hidden  Blocks the pages hide.
	 * @return array<int, Block>
	 */
	public static function blocks( string $slug, Factory $factory, array $hidden = array() ): array {
		$has_title = ! in_array( 'core/post-title', $hidden, true );
		$blocks    = array();
		if ( $has_title ) {
			$title    = array(
				'level' => 1,
				'style' => array( 'spacing' => array( 'margin' => self::sides( '0.5rem', '1rem' ) ) ),
			);
			$blocks[] = self::box( $factory, array( $factory->make( 'core/post-title', $title ) ) );
		}
		$blocks[] = $factory->make(
			'core/post-content',
			array(
				'align'  => 'full',
				'layout' => self::layout(),
				'style'  => self::on_tablets(),
			)
		);
		$below    = array();
		if ( 'single' === $slug ) {
			$below[] = $factory->make(
				'core/post-terms',
				array(
					'term'   => 'post_tag',
					'prefix' => __( 'Tagged ', 'byebyebuilder-builder-to-blocks-migrator' ),
				)
			);
		}
		$below[]  = self::comments( $factory );
		$blocks[] = self::box( $factory, $below );
		return $blocks;
	}

	/**
	 * Comments and their form.
	 *
	 * @param Factory $factory Block factory.
	 */
	private static function comments( Factory $factory ): Block {
		$meta    = $factory->make(
			'core/group',
			array(
				'layout' => array(
					'type'           => 'flex',
					'justifyContent' => 'space-between',
				),
			),
			array( $factory->make( 'core/comment-author-name' ), $factory->make( 'core/comment-date', array( 'style' => array( 'typography' => array( 'fontSize' => '11px' ) ) ) ) )
		);
		$texts   = $factory->make(
			'core/group',
			array(
				'style'  => array( 'layout' => array( 'selfStretch' => 'fill' ) ),
				'layout' => array( 'type' => 'default' ),
			),
			array( $meta, $factory->make( 'core/comment-content' ), $factory->make( 'core/comment-reply-link', array( 'style' => array( 'typography' => array( 'fontSize' => '11px' ) ) ) ) )
		);
		$avatar  = $factory->make(
			'core/avatar',
			array(
				'size'  => 42,
				'style' => array( 'border' => array( 'radius' => '50%' ) ),
			)
		);
		$comment = $factory->make(
			'core/group',
			array(
				'style'  => array(
					'spacing'    => array(
						'padding'  => self::sides( '30px', '30px' ),
						'blockGap' => '18px',
					),
					'border'     => array(
						'bottom' => array(
							'color' => '#cccccc',
							'style' => 'solid',
							'width' => '1px',
						),
					),
					'typography' => array( 'fontSize' => '0.9em' ),
				),
				'layout' => array(
					'type'              => 'flex',
					'flexWrap'          => 'nowrap',
					'verticalAlignment' => 'top',
				),
			),
			array( $avatar, $texts )
		);
		$title   = array(
			'showPostTitle' => false,
			'style'         => array(
				'typography' => array( 'fontSize' => '2rem' ),
				'spacing'    => array( 'margin' => self::sides( '0.5rem', '1rem' ) ),
			),
		);
		$pages   = array(
			$factory->make( 'core/comments-pagination-previous' ),
			$factory->make( 'core/comments-pagination-numbers' ),
			$factory->make( 'core/comments-pagination-next' ),
		);
		return $factory->make(
			'core/comments',
			array(),
			array(
				$factory->make( 'core/comments-title', $title ),
				$factory->make( 'core/comment-template', array(), array( $comment ) ),
				$factory->make( 'core/comments-pagination', array(), $pages ),
				$factory->make( 'core/post-comments-form' ),
			)
		);
	}

	/**
	 * Blocks in the content width of the site.
	 *
	 * @param Factory           $factory Block factory.
	 * @param array<int, Block> $blocks  Blocks.
	 */
	private static function box( Factory $factory, array $blocks ): Block {
		$attrs = array(
			'layout' => self::layout(),
			'style'  => self::on_tablets(),
		);
		return $factory->make( 'core/group', $attrs, $blocks );
	}

	/**
	 * Layout in the content width.
	 *
	 * @return array<string, string>
	 */
	private static function layout(): array {
		return array(
			'type'        => 'constrained',
			'contentSize' => self::WIDTH,
		);
	}

	/**
	 * Style with the narrower content of tablets.
	 *
	 * @return array<string, mixed>
	 */
	private static function on_tablets(): array {
		return array( '@tablet' => array( 'layout' => array( 'contentSize' => self::TABLET_WIDTH ) ) );
	}

	/**
	 * Space above and below.
	 *
	 * @param string $top    Above.
	 * @param string $bottom Below.
	 * @return array<string, string>
	 */
	private static function sides( string $top, string $bottom ): array {
		return array(
			'top'    => $top,
			'bottom' => $bottom,
		);
	}
}
