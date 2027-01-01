<?php
/**
 * Writes Theme Builder parts and Avada Layouts as block templates.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Theme;

use ByeByeBuilder\Blocks\Block;
use ByeByeBuilder\Blocks\Factory;
use ByeByeBuilder\Blocks\Serializer;
use ByeByeBuilder\Capabilities\Capabilities;
use ByeByeBuilder\Convert\Converter;
use ByeByeBuilder\Data\Items;
use ByeByeBuilder\IR\Document;
use ByeByeBuilder\Log\Logger;
use ByeByeBuilder\Source\PlainTemplates;
use ByeByeBuilder\Source\SourceAdapter;
use ByeByeBuilder\Source\VirtualParts;
use ByeByeBuilder\Types\BuilderTypes;
use ByeByeBuilder\Write\Writer;

defined( 'ABSPATH' ) || exit;

/**
 * Template parts and templates become `wp_template_part` / `wp_template`
 * posts tagged with the target theme, exactly as the Site Editor saves them,
 * so they are user customisations of that theme. Existing customisations are
 * never overwritten.
 */
final class ThemeConverter {

	/**
	 * Converted blocks per source part.
	 *
	 * @var array<int, array<int, Block>>
	 */
	private array $converted = array();

	/**
	 * Source template ID → planned template part (slug, area).
	 *
	 * @var array<int, array{slug: string, area: string}>
	 */
	private array $part_map = array();

	/**
	 * Conversion errors per source part.
	 *
	 * @var array<int, array<int, string>>
	 */
	private array $errors = array();

	/**
	 * Whether this is a dry run (no navigation posts are created).
	 *
	 * @var bool
	 */
	private bool $dry_run = false;

	/**
	 * Menu service.
	 *
	 * @var Menus|null
	 */
	private ?Menus $menus = null;

	/**
	 * Target theme files.
	 *
	 * @var ThemeFiles
	 */
	private readonly ThemeFiles $theme;

	/**
	 * Creates the converter.
	 *
	 * @param array<string, SourceAdapter> $adapters    Adapters by builder ID.
	 * @param int                          $run_id      Run ID (0 = dry run).
	 * @param string                       $stylesheet  Target theme.
	 * @param bool                         $migrate_css Migrate custom CSS.
	 * @param array<int, int>              $patterns    Source template ID → wp_block ID.
	 * @param string|null                  $target_wp   Target WordPress version.
	 */
	public function __construct(
		private readonly array $adapters,
		private readonly int $run_id,
		string $stylesheet,
		private readonly bool $migrate_css = true,
		private readonly array $patterns = array(),
		private readonly ?string $target_wp = null,
	) {
		$this->theme = new ThemeFiles( $stylesheet );
	}

	/**
	 * Target theme.
	 */
	public function theme(): ThemeFiles {
		return $this->theme;
	}

	/**
	 * Plans the templates from all builders' parts.
	 */
	public function plan(): TemplatePlan {
		$parts = array();
		foreach ( $this->adapters as $adapter ) {
			$parts = array_merge( $parts, $adapter->theme_parts() );
		}
		$plan = ( new TemplatePlanner( $this->theme->template_slugs(), self::static_front() ) )->plan( $parts );
		$plan = self::with_plain_items( $plan );
		if ( ! self::owns_frame( $plan ) ) {
			return $plan;
		}
		// Templates nothing else changes still lose the theme's extra parts (e.g. a search bar).
		foreach ( $this->theme->template_slugs() as $slug ) {
			$is_planned = isset( $plan->templates[ $slug ] );
			if ( $is_planned || ! TemplateBuilder::has_extra_part( (string) $this->theme->template( $slug ) ) ) {
				continue;
			}
			$plan->templates[ $slug ] = array(
				'slug'      => $slug,
				'header'    => ThemePart::HEADER,
				'footer'    => ThemePart::FOOTER,
				'title_bar' => null,
				'body'      => null,
			);
		}
		ksort( $plan->templates );
		return $plan;
	}

	/**
	 * Builder items that become posts but keep the theme's plain single
	 * design (e.g. Avada FAQs) get a template of their own when the
	 * builder made a layout for posts, which would otherwise show them.
	 *
	 * @param TemplatePlan $plan Plan.
	 */
	private static function with_plain_items( TemplatePlan $plan ): TemplatePlan {
		$posts       = $plan->templates['single-post'] ?? null;
		$has_layout  = null !== $posts && ( null !== $posts['body'] || null !== $posts['title_bar'] );
		$plain_types = $has_layout ? BuilderTypes::plain_templates() : array();
		foreach ( $plain_types as $slug => $plain ) {
			if ( isset( $plan->templates[ $slug ] ) ) {
				continue;
			}
			$plan->templates[ $slug ] = array(
				'slug'      => $slug,
				'header'    => $posts['header'],
				'footer'    => $posts['footer'],
				'title_bar' => null,
				'body'      => null,
			);
		}
		return $plan;
	}

	/**
	 * Markup of every planned part and template (nothing is written).
	 *
	 * @param TemplatePlan $plan Plan.
	 * @return array{parts: array<string, array<string, mixed>>, templates: array<string, array<string, mixed>>}
	 */
	public function build( TemplatePlan $plan ): array {
		foreach ( $plan->parts as $slug => $planned ) {
			$this->part_map[ $planned['part']->id ] = array(
				'slug' => (string) $slug,
				'area' => (string) $planned['area'],
			);
		}
		$factory = new Factory( Capabilities::for_site( $this->target_wp ) );
		$builder = new TemplateBuilder( $factory, $this->theme, self::static_front() );
		$parts   = array();
		foreach ( $plan->parts as $slug => $planned ) {
			$part           = $planned['part'];
			$blocks         = $this->blocks( $part );
			$markup         = Serializer::serialize( $blocks );
			$parts[ $slug ] = array(
				'slug'   => $slug,
				'title'  => $part->title,
				'area'   => $planned['area'],
				'source' => max( 0, $part->id ),
				'markup' => $this->without_hooked_blocks( 'wp_template_part', (string) $slug, $markup, (string) $planned['area'] ),
				'errors' => array_merge( $this->errors[ $part->id ] ?? array(), Serializer::round_trip_errors( $markup, $blocks ) ),
			);
		}
		$templates = array();
		foreach ( $plan->templates as $key => $template ) {
			$slug = (string) $key; // PHP turns the key "404" into an integer.
			foreach ( array( $template['title_bar'], $template['body'] ) as $inline ) {
				if ( null !== $inline ) {
					$this->blocks( $inline );
				}
			}
			$hidden = $this->hidden_blocks( $slug );
			if ( null !== $template['title_bar'] ) {
				// The title bar shows the title (and often the image) itself.
				$hidden = array_values( array_unique( array_merge( $hidden, array( 'core/post-title', 'core/post-featured-image' ) ) ) );
			}
			$built              = $builder->build( $template, $this->converted, $hidden, $this->content_padding( $slug, $template ), self::owns_frame( $plan ), $this->plain( $slug, $template ) );
			$built['markup']    = $builder->beside_header( $built['markup'], $this->side_header( $template, $plan ) );
			$source             = max( 0, self::source( $template, $plan ) );
			$templates[ $slug ] = array(
				'slug'   => $slug,
				'title'  => self::title( $slug ),
				'source' => $source,
				'base'   => $built['base'],
				'markup' => $this->without_hooked_blocks( 'wp_template', $slug, $built['markup'] ),
				'errors' => array_merge( $built['errors'], null !== $template['body'] ? ( $this->errors[ $template['body']->id ] ?? array() ) : array() ),
			);
		}
		return array(
			'parts'     => $parts,
			'templates' => $templates,
		);
	}

	/**
	 * The page a template is for (front page, page-{slug}), if it is for one.
	 *
	 * @param string $slug Template slug.
	 */
	private static function page_of( string $slug ): ?\WP_Post {
		$post = null;
		if ( 'front-page' === $slug && self::static_front() ) {
			$post = get_post( (int) get_option( 'page_on_front' ) );
		} elseif ( str_starts_with( $slug, 'page-' ) ) {
			$post = get_page_by_path( substr( $slug, strlen( 'page-' ) ) );
		}
		return $post instanceof \WP_Post ? $post : null;
	}

	/**
	 * Whether the header and the footer both come from the builder.
	 *
	 * @param TemplatePlan $plan Plan.
	 */
	private static function owns_frame( TemplatePlan $plan ): bool {
		$areas = array_column( $plan->parts, 'area' );
		return in_array( ThemePart::HEADER, $areas, true ) && in_array( ThemePart::FOOTER, $areas, true );
	}

	/**
	 * The side header setting of a template's header part (empty for a header on top).
	 *
	 * @param array<string, mixed> $template Planned template.
	 * @param TemplatePlan         $plan     Plan.
	 * @return array{side?: string, width?: string}
	 */
	private function side_header( array $template, TemplatePlan $plan ): array {
		$slug     = (string) ( $template['header'] ?? '' );
		$part     = $plan->parts[ $slug ]['part'] ?? null;
		$is_part  = $part instanceof ThemePart;
		$is_known = $is_part && isset( $this->adapters[ $part->builder ] );
		return $is_known ? $this->adapters[ $part->builder ]->side_header( $part ) : array();
	}

	/**
	 * Space the builder's theme puts around the content of a template.
	 *
	 * @param string               $slug     Template slug.
	 * @param array<string, mixed> $template Planned template.
	 * @return array<string, string> Keys top and bottom, empty for none.
	 */
	private function content_padding( string $slug, array $template ): array {
		$part = $template['body'] ?? $template['title_bar'];
		$page = self::page_of( $slug );
		if ( null !== $part && isset( $this->adapters[ $part->builder ] ) ) {
			$has_own_page = null !== $page && null === $template['body'];
			return $this->adapters[ $part->builder ]->content_padding( $has_own_page ? $page : null );
		}
		return array();
	}

	/**
	 * Theme blocks the post a template is made for hides in the builder
	 * : the post title, and the featured image for content-only page
	 * templates. Only for templates of one post: the static front page for
	 * front-page, the page for page-{slug}. Templates for many posts keep both.
	 *
	 * @param string $slug Template slug.
	 * @return array<int, string> Block names.
	 */
	private function hidden_blocks( string $slug ): array {
		$post = self::page_of( $slug );
		if ( ! $post instanceof \WP_Post ) {
			return array();
		}
		foreach ( $this->adapters as $adapter ) {
			$is_built = null !== $adapter->detect( $post );
			if ( $is_built ) {
				return self::hidden_by( $adapter->parse( $post )->page_settings );
			}
		}
		return array();
	}

	/**
	 * Block names hidden by normalized page settings.
	 *
	 * @param array<string, mixed> $settings Page settings.
	 * @return array<int, string>
	 */
	public static function hidden_by( array $settings ): array {
		$hidden = array();
		if ( ! empty( $settings['hide_title'] ) ) {
			$hidden[] = 'core/post-title';
		}
		if ( ! empty( $settings['hide_featured_image'] ) ) {
			$hidden[] = 'core/post-featured-image';
		}
		return $hidden;
	}

	/**
	 * Plans, builds and writes everything. Order: template parts, then templates.
	 * A dry run counts what would be created without writing.
	 *
	 * @param bool $dry_run Count only.
	 * @return array{created: int, skipped: int, failed: int, notes: array<int, string>}
	 */
	public function convert_all( bool $dry_run = false ): array {
		$counts = array(
			'created' => 0,
			'skipped' => 0,
			'failed'  => 0,
			'notes'   => array(),
		);
		if ( ! $this->theme->is_block_theme() ) {
			$counts['notes'][] = sprintf( 'Theme templates were not created: %s is not a block theme.', $this->theme->stylesheet );
			return $counts;
		}
		$this->dry_run   = $dry_run;
		$plan            = $this->plan();
		$built           = $this->build( $plan );
		$counts['notes'] = $plan->notes;
		$objects         = array();
		foreach ( $built['parts'] as $part ) {
			$objects[] = array( 'wp_template_part', $part );
		}
		foreach ( $built['templates'] as $template ) {
			$objects[] = array( 'wp_template', $template );
		}
		foreach ( $this->carried_templates( array_keys( $built['templates'] ) ) as $template ) {
			$objects[] = array( 'wp_template', $template );
		}
		foreach ( $objects as [ $post_type, $object ] ) {
			$outcome = $this->write( $post_type, $object, $dry_run );
			++$counts[ $outcome['status'] ];
			if ( '' !== $outcome['note'] ) {
				$counts['notes'][] = $outcome['note'];
			}
		}
		return $counts;
	}

	/**
	 * Block templates made in the template editor for the current theme that
	 * posts use as their own template (`_wp_page_template`), e.g. a page
	 * without the builder's header. They belong to the current theme only, so
	 * the posts would lose them with the switch: they go to the target theme
	 * as they are. Templates the target theme has a file for, or that were
	 * just built, are left out.
	 *
	 * @param array<int, string> $built Slugs of the templates built in this run.
	 * @return array<int, array<string, mixed>> Built-like templates for write().
	 */
	public function carried_templates( array $built ): array {
		$current     = get_stylesheet();
		$is_same     = $current === $this->theme->stylesheet;
		$used        = $is_same ? array() : self::used_page_templates();
		$theme_files = $this->theme->template_slugs();
		$templates   = array();
		foreach ( $used as $slug ) {
			$is_built = in_array( $slug, $built, true );
			$has_file = in_array( $slug, $theme_files, true );
			$saved    = ( $is_built || $has_file ) ? null : self::saved_template( $slug, $current );
			if ( null === $saved ) {
				continue;
			}
			$templates[] = array(
				'slug'   => $slug,
				'title'  => '' !== $saved->post_title ? $saved->post_title : self::title( $slug ),
				'source' => $saved->ID,
				'base'   => '',
				'markup' => self::without_theme( $saved->post_content ),
				'errors' => array(),
			);
		}
		return $templates;
	}

	/**
	 * Template markup whose template parts no longer name the current theme:
	 * after the switch they are looked up in the target theme.
	 *
	 * @param string $markup Template markup.
	 */
	private static function without_theme( string $markup ): string {
		$names_theme = str_contains( $markup, 'wp:template-part' ) && str_contains( $markup, '"theme"' );
		if ( ! $names_theme ) {
			return $markup;
		}
		return traverse_and_serialize_blocks( parse_blocks( $markup ), '_remove_theme_attribute_from_template_part_block' );
	}

	/**
	 * Own templates published posts use (`_wp_page_template`, not default).
	 *
	 * @return array<int, string> Template slugs.
	 */
	private static function used_page_templates(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One lookup per theme conversion.
		$slugs   = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT m.meta_value FROM {$wpdb->postmeta} m
				INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id
				WHERE m.meta_key = %s AND p.post_status = %s AND m.meta_value NOT IN ( '', 'default' )",
				'_wp_page_template',
				'publish'
			)
		);
		$is_slug = static fn( string $slug ): bool => 1 === preg_match( '/^[a-z0-9_-]+$/', $slug );
		return array_values( array_filter( array_map( 'strval', (array) $slugs ), $is_slug ) );
	}

	/**
	 * A published template saved for a theme, or null.
	 *
	 * @param string $slug       Template slug.
	 * @param string $stylesheet Theme.
	 */
	private static function saved_template( string $slug, string $stylesheet ): ?\WP_Post {
		$posts = get_posts(
			array(
				'post_type'      => 'wp_template',
				'post_status'    => 'publish',
				'post_name__in'  => array( $slug ),
				'posts_per_page' => 1,
				'no_found_rows'  => true,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- One lookup per used template.
					array(
						'taxonomy' => 'wp_theme',
						'field'    => 'name',
						'terms'    => $stylesheet,
					),
				),
			)
		);
		return $posts[0] ?? null;
	}

	/**
	 * Converted blocks of a part (cached).
	 *
	 * @param ThemePart $part Part.
	 * @return array<int, Block>
	 */
	private function blocks( ThemePart $part ): array {
		if ( isset( $this->converted[ $part->id ] ) ) {
			return $this->converted[ $part->id ];
		}
		$adapter    = $this->adapters[ $part->builder ] ?? null;
		$is_virtual = $part->id < 0 && $adapter instanceof VirtualParts;
		$document   = $is_virtual ? $adapter->part_document( $part ) : null;
		$post       = $is_virtual ? self::unsaved_section() : get_post( $part->id );
		$has_source = null !== $adapter && $post instanceof \WP_Post && ( ! $is_virtual || null !== $document );
		if ( ! $has_source ) {
			$this->errors[ $part->id ]    = array( 'source not found' );
			$this->converted[ $part->id ] = array();
			return array();
		}
		$this->converted[ $part->id ] = $this->convert_post( $adapter, $post, $part->id, $document );
		return $this->converted[ $part->id ];
	}

	/**
	 * Post that stands in for a part without a post of its own.
	 */
	private static function unsaved_section(): \WP_Post {
		$section = new \stdClass();

		$section->ID           = 0;
		$section->post_type    = 'wp_template_part';
		$section->post_content = '';
		return new \WP_Post( $section );
	}

	/**
	 * Converts a section of a template.
	 *
	 * @param SourceAdapter $adapter  Builder.
	 * @param \WP_Post      $post     Section.
	 * @param int           $id       ID its errors are kept under.
	 * @param Document|null $document Content, when it is not read from the post.
	 * @return array<int, Block>
	 */
	private function convert_post( SourceAdapter $adapter, \WP_Post $post, int $id, ?Document $document = null ): array {
		$blocks = array();
		try {
			$this->menus ??= new Menus( $this->run_id, $this->run_id > 0 && ! $this->dry_run );
			$converter     = Converter::create( $adapter, $this->theme->stylesheet, $this->migrate_css, $this->patterns, $this->target_wp, $this->menus )->with_parts( $this->part_map );
			$result        = $converter->convert( $document ?? $adapter->parse( $post ), $post );
			$blocks        = $result->blocks;
			if ( ! $result->is_valid() ) {
				$this->errors[ $id ] = $result->errors;
			}
		} catch ( \Throwable $error ) {
			$this->errors[ $id ] = array( $error->getMessage() );
		}
		return $blocks;
	}

	/**
	 * Content of a template in the design of the builder's theme, when the
	 * builder has no template of its own for it.
	 *
	 * @param string               $slug     Template slug.
	 * @param array<string, mixed> $template Planned template.
	 * @return array<int, Block>
	 */
	private function plain( string $slug, array $template ): array {
		$is_planned = null !== $template['body'] || null !== $template['title_bar'];
		$design     = BuilderTypes::plain_templates()[ $slug ] ?? $slug;
		foreach ( $is_planned ? array() : $this->adapters as $adapter ) {
			$section = $adapter instanceof PlainTemplates ? $adapter->plain_template( $design ) : null;
			if ( null !== $section ) {
				return $this->convert_post( $adapter, $section, 0 );
			}
		}
		return array();
	}

	/**
	 * Markup that keeps blocks of other plugins out which WordPress would add
	 * by itself next to ours (e.g. WooCommerce's account icon after each menu).
	 *
	 * @param string $type   wp_template or wp_template_part.
	 * @param string $slug   Slug.
	 * @param string $markup Markup.
	 * @param string $area   Area of a template part.
	 */
	private function without_hooked_blocks( string $type, string $slug, string $markup, string $area = 'uncategorized' ): string {
		$can_do = function_exists( 'apply_block_hooks_to_content' ) && function_exists( 'set_ignored_hooked_blocks_metadata' ) && function_exists( '_remove_theme_attribute_from_template_part_block' );
		if ( ! $can_do || '' === $markup ) {
			return $markup;
		}
		$template          = new \WP_Block_Template();
		$template->type    = $type;
		$template->theme   = $this->theme->stylesheet;
		$template->slug    = $slug;
		$template->id      = $this->theme->stylesheet . '//' . $slug;
		$template->area    = $area;
		$template->content = $markup;
		// WooCommerce starts adding its blocks only once the block theme is active.
		$as_if_on = static fn(): string => defined( 'WC_VERSION' ) ? (string) WC_VERSION : 'no';
		add_filter( 'pre_option_woocommerce_hooked_blocks_version', $as_if_on );
		$markup   = apply_block_hooks_to_content( $markup, $template, 'set_ignored_hooked_blocks_metadata' );
		remove_filter( 'pre_option_woocommerce_hooked_blocks_version', $as_if_on );
		// WordPress adds the name of the active theme, which is not the theme the template is for.
		return traverse_and_serialize_blocks( parse_blocks( $markup ), '_remove_theme_attribute_from_template_part_block' );
	}

	/**
	 * Writes one template or part unless it exists.
	 *
	 * @param string               $post_type wp_template or wp_template_part.
	 * @param array<string, mixed> $built     Built object.
	 * @param bool                 $dry_run   Check only.
	 * @return array{status: string, note: string}
	 */
	private function write( string $post_type, array $built, bool $dry_run ): array {
		$slug       = (string) $built['slug'];
		$built_type = 'wp_template' === $post_type ? 'template' : 'template_part';
		$has_errors = array() !== $built['errors'] || '' === $built['markup'];
		if ( $has_errors ) {
			Logger::warning(
				'template.skip',
				array(
					'run_id'      => $this->run_id,
					'object_type' => $built_type,
					'details'     => array(
						'slug'   => $slug,
						'errors' => array_slice( (array) $built['errors'], 0, 3 ),
					),
				)
			);
			return array(
				'status' => 'failed',
				'note'   => sprintf( '%s "%s" was not created: %s', $built_type, $slug, implode( '; ', array_slice( (array) $built['errors'], 0, 2 ) ) ),
			);
		}
		$existing  = $this->existing( $post_type, $slug );
		$is_unused = null !== $existing && 'publish' !== get_post_status( $existing );
		if ( $is_unused ) {
			// WordPress shows published templates only: the posts would not get this one.
			return array(
				'status' => 'failed',
				'note'   => sprintf( '%s "%s" exists for %s as %s and was kept: publish or delete it, then run again', $built_type, $slug, $this->theme->name(), (string) get_post_status( $existing ) ),
			);
		}
		if ( null !== $existing ) {
			// Created by an earlier run: nothing to report.
			$is_ours = self::is_ours( $existing );
			return array(
				'status' => 'skipped',
				'note'   => $is_ours ? '' : sprintf( '%s "%s" already exists for %s and was kept', $built_type, $slug, $this->theme->name() ),
			);
		}
		if ( $dry_run ) {
			return array(
				'status' => 'created',
				'note'   => '',
			);
		}
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => $post_type,
					'post_status'  => 'publish',
					'post_name'    => $slug,
					'post_title'   => (string) $built['title'],
					'post_content' => (string) $built['markup'],
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return array(
				'status' => 'failed',
				'note'   => sprintf( '%s "%s": %s', $built_type, $slug, $id->get_error_message() ),
			);
		}
		wp_set_post_terms( $id, $this->theme->stylesheet, 'wp_theme' );
		// WordPress checks a new template's slug against the active theme, so a
		// template of the same name there gets "-2": it is unique in the target theme.
		$is_renamed = get_post_field( 'post_name', $id ) !== $slug;
		if ( $is_renamed ) {
			wp_update_post(
				array(
					'ID'        => $id,
					'post_name' => $slug,
				)
			);
		}
		$keeps_slug = get_post_field( 'post_name', $id ) === $slug;
		if ( ! $keeps_slug ) {
			// Under another slug the posts and templates that name it would not find it.
			wp_delete_post( $id, true );
			return array(
				'status' => 'failed',
				'note'   => sprintf( '%s "%s" could not keep its slug in %s', $built_type, $slug, $this->theme->name() ),
			);
		}
		if ( 'wp_template_part' === $post_type ) {
			wp_set_post_terms( $id, (string) $built['area'], 'wp_template_part_area' );
		}
		$item_id = Items::add(
			$this->run_id,
			$built_type,
			(int) $built['source'],
			'converted',
			array(
				'slug'  => $slug,
				'theme' => $this->theme->stylesheet,
				'base'  => (string) ( $built['base'] ?? '' ),
			),
			array(
				'target_id'    => $id,
				'written_hash' => Writer::hash( (string) get_post_field( 'post_content', $id, 'raw' ) ),
			)
		);
		Logger::change(
			'template.create',
			array(
				'run_id'      => $this->run_id,
				'item_id'     => $item_id,
				'object_type' => $built_type,
				'object_id'   => $id,
				'details'     => array(
					'slug'   => $slug,
					'theme'  => $this->theme->stylesheet,
					'source' => (int) $built['source'],
				),
			)
		);
		return array(
			'status' => 'created',
			'note'   => '',
		);
	}

	/**
	 * Existing template or part of the target theme with this slug.
	 *
	 * @param string $post_type Post type.
	 * @param string $slug      Slug.
	 */
	private function existing( string $post_type, string $slug ): ?int {
		$ids = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => array( 'publish', 'draft', 'private', 'pending', 'future' ),
				'post_name__in'  => array( $slug ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- One lookup per template.
					array(
						'taxonomy' => 'wp_theme',
						'field'    => 'name',
						'terms'    => $this->theme->stylesheet,
					),
				),
			)
		);
		return array() !== $ids ? (int) $ids[0] : null;
	}

	/**
	 * Whether a template post was created by one of our runs and not restored.
	 *
	 * @param int $post_id Template post ID.
	 */
	private static function is_ours( int $post_id ): bool {
		$items = Items::query(
			array(
				'target_id' => $post_id,
				'statuses'  => Items::ACTIVE,
				'limit'     => 1,
			)
		);
		return array() !== $items;
	}

	/**
	 * Source part a template is recorded under (body first, then a changed part).
	 *
	 * @param array{slug: string, header: string, footer: string, title_bar: ThemePart|null, body: ThemePart|null} $template Template.
	 * @param TemplatePlan                                                                                         $plan     Plan.
	 */
	private static function source( array $template, TemplatePlan $plan ): int {
		if ( null !== $template['body'] ) {
			return $template['body']->id;
		}
		foreach ( array( 'header', 'footer' ) as $role ) {
			$slug = $template[ $role ];
			if ( isset( $plan->parts[ $slug ] ) && $role !== $slug ) {
				return $plan->parts[ $slug ]['part']->id;
			}
		}
		return null !== $template['title_bar'] ? $template['title_bar']->id : 0;
	}

	/**
	 * Template title as the Site Editor shows it.
	 *
	 * @param string $slug Slug.
	 */
	public static function title( string $slug ): string {
		$types = get_default_block_template_types();
		if ( isset( $types[ $slug ]['title'] ) ) {
			return (string) $types[ $slug ]['title'];
		}
		$page = str_starts_with( $slug, 'page-' ) ? get_page_by_path( substr( $slug, strlen( 'page-' ) ) ) : null;
		if ( $page instanceof \WP_Post ) {
			/* translators: %s: page title. */
			return sprintf( __( 'Page: %s', 'byebyebuilder-builder-to-blocks-migrator' ), html_entity_decode( get_the_title( $page ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		}
		return ucwords( str_replace( '-', ' ', $slug ) );
	}

	/**
	 * Whether the front page shows a static page.
	 */
	public static function static_front(): bool {
		return 'page' === get_option( 'show_on_front' );
	}
}
