<?php
/**
 * Result of planning theme templates (D50).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Theme;

defined( 'ABSPATH' ) || exit;

/**
 * Template parts and templates to create, and what could not be expressed.
 */
final class TemplatePlan {

	/**
	 * Template parts: slug → [ 'slug', 'area', 'part' ].
	 *
	 * @var array<string, array{slug: string, area: string, part: ThemePart}>
	 */
	public array $parts = array();

	/**
	 * Templates: slug → assignment. `header` / `footer` hold a template part
	 * slug ('' = none); `title_bar` / `body` hold a part or null.
	 *
	 * @var array<string, array{slug: string, header: string, footer: string, title_bar: ThemePart|null, body: ThemePart|null}>
	 */
	public array $templates = array();

	/**
	 * Report lines: lost conditions and conflicts.
	 *
	 * @var array<int, string>
	 */
	public array $notes = array();

	/**
	 * Template part slug planned for a source part, or null.
	 *
	 * @param int $part_id Source post ID.
	 */
	public function part_slug( int $part_id ): ?string {
		foreach ( $this->parts as $slug => $plan ) {
			if ( $plan['part']->id === $part_id ) {
				return $slug;
			}
		}
		return null;
	}

	/**
	 * Templates a source part is used in.
	 *
	 * @param ThemePart $part Part.
	 * @return array<int, string>
	 */
	public function templates_for( ThemePart $part ): array {
		$part_slug = $this->part_slug( $part->id );
		$slugs     = array();
		foreach ( $this->templates as $slug => $template ) {
			$in_parts = null !== $part_slug && ( $template['header'] === $part_slug || $template['footer'] === $part_slug );
			$inline   = $template['body'] === $part || $template['title_bar'] === $part;
			if ( $in_parts || $inline ) {
				$slugs[] = $slug;
			}
		}
		return $slugs;
	}
}
