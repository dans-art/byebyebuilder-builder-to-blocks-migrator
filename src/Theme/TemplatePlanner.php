<?php
/**
 * Plans template parts and templates from builder theme parts (§9, D50).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Theme;

defined( 'ABSPATH' ) || exit;

/**
 * A whole-site header/footer replaces the theme's `header` / `footer` part, so
 * no template is needed for it. Any narrower condition gets a template for its
 * slug, plus the target theme's more specific templates that the slug covers
 * (e.g. `singular` also needs `page` and `single` when the theme has them).
 * At each template the most specific condition wins, then the part priority.
 */
final class TemplatePlanner {

	/**
	 * Distance used for whole-site conditions (broader than any slug).
	 */
	private const SITE = 1000;

	/**
	 * Roles in the order they appear in a template.
	 */
	private const ROLES = array( ThemePart::HEADER, ThemePart::TITLE_BAR, ThemePart::BODY, ThemePart::FOOTER );

	/**
	 * Creates the planner.
	 *
	 * @param array<int, string> $theme_slugs  Template slugs the target theme provides.
	 * @param bool               $static_front Whether the front page shows a static page.
	 */
	public function __construct( private readonly array $theme_slugs, private readonly bool $static_front = true ) {}

	/**
	 * Plans the parts.
	 *
	 * @param array<int, ThemePart> $parts Parts with resolved conditions.
	 */
	public function plan( array $parts ): TemplatePlan {
		$plan = new TemplatePlan();
		usort( $parts, static fn( ThemePart $a, ThemePart $b ): int => $b->priority <=> $a->priority );
		$this->plan_parts( $parts, $plan );
		foreach ( $parts as $part ) {
			foreach ( $part->lost_conditions() as $condition ) {
				$plan->notes[] = sprintf( '%s: condition "%s" cannot be expressed by a template and was dropped', $part->title, $condition->label );
			}
		}
		$globals = $this->global_parts( $parts );
		foreach ( $this->targets( $parts, $globals ) as $slug ) {
			$template = $this->assign( $slug, $parts, $plan );
			if ( $this->differs_from_theme( $template ) ) {
				$plan->templates[ $slug ] = $template;
			}
		}
		ksort( $plan->templates );
		return $plan;
	}

	/**
	 * Template part slugs: the whole-site winner takes `header` / `footer`.
	 *
	 * @param array<int, ThemePart> $parts Parts, highest priority first.
	 * @param TemplatePlan          $plan  Plan.
	 */
	private function plan_parts( array $parts, TemplatePlan $plan ): void {
		$taken = array();
		foreach ( $parts as $part ) {
			if ( ! $part->is_template_part() ) {
				continue;
			}
			$wants_default = $part->is_global() && ! isset( $taken[ $part->role ] );
			$slug          = $part->role;
			if ( $wants_default ) {
				$taken[ $part->role ] = $part;
			} else {
				$slug = $this->unique_slug( $part->role . '-' . self::slugify( $part->title, $part->id ), $plan );
			}
			if ( $part->is_global() && ! $wants_default ) {
				$plan->notes[] = sprintf( '%s and %s both apply to the whole site; %s is used', $taken[ $part->role ]->title, $part->title, $taken[ $part->role ]->title );
			}
			$plan->parts[ $slug ] = array(
				'slug' => $slug,
				'area' => $part->role,
				'part' => $part,
			);
		}
	}

	/**
	 * Highest-priority whole-site part per role.
	 *
	 * @param array<int, ThemePart> $parts Parts, highest priority first.
	 * @return array<string, ThemePart>
	 */
	private function global_parts( array $parts ): array {
		$globals = array();
		foreach ( $parts as $part ) {
			$is_first = ! isset( $globals[ $part->role ] );
			if ( $part->is_global() && $is_first ) {
				$globals[ $part->role ] = $part;
			}
		}
		return $globals;
	}

	/**
	 * Template slugs to consider.
	 *
	 * @param array<int, ThemePart>    $parts   Parts.
	 * @param array<string, ThemePart> $globals Whole-site parts.
	 * @return array<int, string>
	 */
	private function targets( array $parts, array $globals ): array {
		$slugs = array();
		foreach ( $parts as $part ) {
			foreach ( $part->conditions as $condition ) {
				if ( null !== $condition->slug ) {
					$slugs[] = $condition->slug;
				}
			}
		}
		$has_global_inline = isset( $globals[ ThemePart::TITLE_BAR ] ) || isset( $globals[ ThemePart::BODY ] );
		if ( $has_global_inline ) {
			$slugs = array_merge( $slugs, $this->theme_slugs );
		}
		$covered = array();
		foreach ( array_unique( $slugs ) as $slug ) {
			foreach ( $this->theme_slugs as $theme_slug ) {
				$is_narrower = null !== Hierarchy::distance( $theme_slug, $slug, $this->static_front );
				if ( $is_narrower ) {
					$covered[] = $theme_slug;
				}
			}
		}
		$all = array_values( array_unique( array_merge( $slugs, $covered ) ) );
		sort( $all );
		return $all;
	}

	/**
	 * What each role shows at one template.
	 *
	 * @param string                $slug  Template slug.
	 * @param array<int, ThemePart> $parts Parts, highest priority first.
	 * @param TemplatePlan          $plan  Plan (template part slugs).
	 * @return array{slug: string, header: string, footer: string, title_bar: ThemePart|null, body: ThemePart|null}
	 */
	private function assign( string $slug, array $parts, TemplatePlan $plan ): array {
		$template = array(
			'slug'      => $slug,
			'header'    => ThemePart::HEADER,
			'footer'    => ThemePart::FOOTER,
			'title_bar' => null,
			'body'      => null,
		);
		foreach ( self::ROLES as $role ) {
			$candidates = array_values( array_filter( $parts, static fn( ThemePart $part ): bool => $role === $part->role ) );
			$winner     = $this->winner( $slug, $candidates, $plan );
			$has_parts  = array() !== $candidates;
			if ( ThemePart::HEADER === $role || ThemePart::FOOTER === $role ) {
				$part_slug         = null !== $winner ? (string) $plan->part_slug( $winner->id ) : '';
				$template[ $role ] = $has_parts ? $part_slug : $role;
				continue;
			}
			$template[ $role ] = $winner;
		}
		return $template;
	}

	/**
	 * The part that applies at a template, or null.
	 *
	 * @param string                $slug       Template slug.
	 * @param array<int, ThemePart> $candidates Parts of one role, highest priority first.
	 * @param TemplatePlan          $plan       Plan (conflict notes).
	 */
	private function winner( string $slug, array $candidates, TemplatePlan $plan ): ?ThemePart {
		$best          = null;
		$best_distance = null;
		$runner_up     = null;
		foreach ( $candidates as $part ) {
			if ( $this->is_excluded( $slug, $part ) ) {
				continue;
			}
			$distance = $this->distance( $slug, $part );
			if ( null === $distance ) {
				continue;
			}
			$is_closer = null === $best_distance || $distance < $best_distance;
			$is_tie    = $distance === $best_distance;
			if ( $is_closer ) {
				$best          = $part;
				$best_distance = $distance;
				$runner_up     = null;
			} elseif ( $is_tie && null === $runner_up ) {
				$runner_up = $part;
			}
		}
		$is_conflict = null !== $runner_up && null !== $best && self::SITE !== $best_distance;
		if ( $is_conflict ) {
			$plan->notes[] = sprintf( '%s and %s both apply to template %s; %s is used', $best->title, $runner_up->title, $slug, $best->title );
		}
		return $best;
	}

	/**
	 * Closest include condition of a part for a template, or null.
	 *
	 * @param string    $slug Template slug.
	 * @param ThemePart $part Part.
	 */
	private function distance( string $slug, ThemePart $part ): ?int {
		$best = null;
		foreach ( $part->includes() as $condition ) {
			$distance = $condition->is_site() ? self::SITE : null;
			if ( null !== $condition->slug ) {
				$distance = Hierarchy::distance( $slug, $condition->slug, $this->static_front );
			}
			$is_better = null !== $distance && ( null === $best || $distance < $best );
			if ( $is_better ) {
				$best = $distance;
			}
		}
		return $best;
	}

	/**
	 * Whether an exclude condition of the part covers the template.
	 *
	 * @param string    $slug Template slug.
	 * @param ThemePart $part Part.
	 */
	private function is_excluded( string $slug, ThemePart $part ): bool {
		foreach ( $part->excludes() as $condition ) {
			if ( $condition->is_site() ) {
				return true;
			}
			$covers = null !== $condition->slug && null !== Hierarchy::distance( $slug, $condition->slug, $this->static_front );
			if ( $covers ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a template differs from what the theme shows anyway.
	 *
	 * @param array{slug: string, header: string, footer: string, title_bar: ThemePart|null, body: ThemePart|null} $template Template.
	 */
	private function differs_from_theme( array $template ): bool {
		$header_changes = ThemePart::HEADER !== $template['header'];
		$footer_changes = ThemePart::FOOTER !== $template['footer'];
		$has_body       = null !== $template['body'];
		$has_title_bar  = null !== $template['title_bar'];
		return $header_changes || $footer_changes || $has_body || $has_title_bar;
	}

	/**
	 * Slug from a title, falling back to the ID.
	 *
	 * @param string $title Title.
	 * @param int    $id    Source ID.
	 */
	private static function slugify( string $title, int $id ): string {
		$words = explode( '-', sanitize_title( $title ) );
		$words = array_filter( $words, static fn( string $word ): bool => ! in_array( $word, array( '', 'header', 'footer' ), true ) );
		$slug  = implode( '-', $words );
		return '' !== $slug ? $slug : (string) $id;
	}

	/**
	 * Slug not used by another planned part.
	 *
	 * @param string       $slug Wanted slug.
	 * @param TemplatePlan $plan Plan.
	 */
	private function unique_slug( string $slug, TemplatePlan $plan ): string {
		$candidate = $slug;
		$counter   = 2;
		while ( isset( $plan->parts[ $candidate ] ) ) {
			$candidate = $slug . '-' . $counter;
			++$counter;
		}
		return $candidate;
	}
}
