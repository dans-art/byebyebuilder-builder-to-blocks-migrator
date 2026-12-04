<?php
/**
 * One display condition of a theme part, in builder-neutral form (D50).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Theme;

defined( 'ABSPATH' ) || exit;

/**
 * Scopes: site, singular, singular:{type}, singular:{type}:{id}, front_page,
 * home, archive, archive:{type}, tax:{taxonomy}, tax:{taxonomy}:{term_id},
 * author, author:{user_id}, date, search, 404, or unsupported.
 */
final class Condition {

	/**
	 * Scope that core's template hierarchy cannot express.
	 */
	public const UNSUPPORTED = 'unsupported';

	/**
	 * Creates a condition.
	 *
	 * @param bool        $is_include Include (true) or exclude (false).
	 * @param string      $scope   Normalized scope.
	 * @param string      $label   Original condition, for the report.
	 * @param string|null $slug    Template slug (null = whole site or not expressible).
	 */
	public function __construct(
		public readonly bool $is_include,
		public readonly string $scope,
		public readonly string $label,
		public readonly ?string $slug = null,
	) {}

	/**
	 * Whether the condition covers the whole site.
	 */
	public function is_site(): bool {
		return 'site' === $this->scope;
	}

	/**
	 * Whether the condition can be expressed by a template slug.
	 */
	public function is_expressible(): bool {
		return $this->is_site() || null !== $this->slug;
	}

	/**
	 * Copy with the slug resolved.
	 *
	 * @param string|null $slug Template slug.
	 */
	public function with_slug( ?string $slug ): self {
		return new self( $this->is_include, $this->scope, $this->label, $slug );
	}
}
