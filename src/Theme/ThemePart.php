<?php
/**
 * A builder theme part: header, footer, page title bar or body (D50).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Theme;

defined( 'ABSPATH' ) || exit;

/**
 * Elementor Theme Builder template or Avada Layout section, with its conditions.
 */
final class ThemePart {

	/**
	 * Roles.
	 */
	public const HEADER    = 'header';
	public const FOOTER    = 'footer';
	public const TITLE_BAR = 'title_bar';
	public const BODY      = 'body';

	/**
	 * Creates a part.
	 *
	 * @param int                   $id         Source post ID.
	 * @param string                $builder    Builder ID.
	 * @param string                $role       One of the role constants.
	 * @param string                $title      Source title.
	 * @param array<int, Condition> $conditions Display conditions.
	 * @param int                   $priority   Higher wins when two parts claim the same template.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $builder,
		public readonly string $role,
		public readonly string $title,
		public readonly array $conditions,
		public readonly int $priority = 0,
	) {}

	/**
	 * Whether this part is a template part (header or footer area).
	 */
	public function is_template_part(): bool {
		return self::HEADER === $this->role || self::FOOTER === $this->role;
	}

	/**
	 * Include conditions.
	 *
	 * @return array<int, Condition>
	 */
	public function includes(): array {
		return array_values( array_filter( $this->conditions, static fn( Condition $condition ): bool => $condition->is_include ) );
	}

	/**
	 * Exclude conditions.
	 *
	 * @return array<int, Condition>
	 */
	public function excludes(): array {
		return array_values( array_filter( $this->conditions, static fn( Condition $condition ): bool => ! $condition->is_include ) );
	}

	/**
	 * Whether the part applies to the whole site.
	 */
	public function is_global(): bool {
		foreach ( $this->includes() as $condition ) {
			if ( $condition->is_site() ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Conditions core's template hierarchy cannot express.
	 *
	 * @return array<int, Condition>
	 */
	public function lost_conditions(): array {
		return array_values( array_filter( $this->conditions, static fn( Condition $condition ): bool => ! $condition->is_expressible() ) );
	}
}
