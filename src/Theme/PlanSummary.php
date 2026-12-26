<?php
/**
 * What each Theme Builder part / Avada Layout section becomes, for the scan.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Theme;

use ByeByeBuilder\Source\SourceAdapter;

defined( 'ABSPATH' ) || exit;

/**
 * Runs the template planner for the target theme (nothing is converted or
 * written) and describes the result per source part.
 */
final class PlanSummary {

	/**
	 * Summary per source part ID.
	 *
	 * @param array<string, SourceAdapter> $adapters   Adapters.
	 * @param string                       $stylesheet Target theme.
	 * @return array<int, array{becomes: string, templates: array<int, string>, conditions: array<int, string>, lost: array<int, string>}>
	 */
	public static function for_site( array $adapters, string $stylesheet ): array {
		$parts = array();
		foreach ( $adapters as $adapter ) {
			$parts = array_merge( $parts, $adapter->theme_parts() );
		}
		if ( array() === $parts ) {
			return array();
		}
		$theme = new ThemeFiles( $stylesheet );
		$plan  = ( new TemplatePlanner( $theme->template_slugs(), ThemeConverter::static_front() ) )->plan( $parts );
		$out   = array();
		foreach ( $parts as $part ) {
			$out[ $part->id ] = self::describe( $part, $plan, $theme->is_block_theme() );
		}
		return $out;
	}

	/**
	 * One part.
	 *
	 * @param ThemePart    $part        Part.
	 * @param TemplatePlan $plan        Plan.
	 * @param bool         $block_theme Whether the target is a block theme.
	 * @return array{becomes: string, templates: array<int, string>, conditions: array<int, string>, lost: array<int, string>}
	 */
	public static function describe( ThemePart $part, TemplatePlan $plan, bool $block_theme ): array {
		$slug      = $plan->part_slug( $part->id );
		$templates = $plan->templates_for( $part );
		$becomes   = match ( true ) {
			! $block_theme                 => 'reported only (the target theme is not a block theme)',
			$slug === $part->role          => sprintf( 'template part “%s” (replaces the theme’s %s on every template)', $slug, $part->role ),
			null !== $slug                 => sprintf( 'template part “%s”', $slug ),
			array() !== $templates         => ThemePart::TITLE_BAR === $part->role ? 'title bar in templates' : 'template',
			default                        => 'not used (another part has priority, or no condition has a template)',
		};
		return array(
			'becomes'    => $becomes,
			'templates'  => $block_theme ? $templates : array(),
			'conditions' => array_map( array( self::class, 'condition' ), array_values( array_filter( $part->conditions, static fn( Condition $condition ): bool => $condition->is_expressible() ) ) ),
			'lost'       => array_map( static fn( Condition $condition ): string => $condition->label, $part->lost_conditions() ),
		);
	}

	/**
	 * Condition with the slug it maps to.
	 *
	 * @param Condition $condition Condition.
	 */
	private static function condition( Condition $condition ): string {
		$target       = $condition->is_site() ? __( 'whole site', 'byebyebuilder-builder-to-blocks-migrator' ) : (string) $condition->slug;
		$says_exclude = str_starts_with( $condition->label, 'exclude' );
		$label        = $condition->is_include || $says_exclude ? $condition->label : sprintf( /* translators: %s: condition. */ __( 'except %s', 'byebyebuilder-builder-to-blocks-migrator' ), $condition->label );
		return $label . ' → ' . $target;
	}
}
