<?php
/**
 * What a builder leaves behind, per data category (§4, §5, §10).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Cleanup;

defined( 'ABSPATH' ) || exit;

/**
 * Exact names and prefixes per category. Only what matches these rules can be
 * deleted. `discovery` holds broader prefixes: matches the rules do not cover
 * are reported by `wp byebyebuilder inventory --discover`, never deleted.
 */
final class Inventory {

	public const POST_META  = 'post_meta';
	public const OPTIONS    = 'options';
	public const USER_META  = 'user_meta';
	public const CRON       = 'cron';
	public const POST_TYPES = 'post_types';
	public const TAXONOMIES = 'taxonomies';
	public const TABLES     = 'tables';
	public const FILES      = 'files';

	/**
	 * Categories in dry-run order.
	 */
	public const CATEGORIES = array(
		self::POST_META,
		self::OPTIONS,
		self::CRON,
		self::POST_TYPES,
		self::TAXONOMIES,
		self::TABLES,
		self::FILES,
		self::USER_META,
	);

	/**
	 * Option name prefixes WordPress adds to transients.
	 */
	private const TRANSIENT_PREFIXES = array(
		'_site_transient_timeout_',
		'_site_transient_',
		'_transient_timeout_',
		'_transient_',
	);

	/**
	 * Creates an inventory.
	 *
	 * @param string                                                                          $builder   Builder ID.
	 * @param array<string, array{exact?: array<int, string>, prefixes?: array<int, string>}> $rules     Category → rule.
	 * @param array<string, array<int, string>>                                               $discovery Category → broad prefixes for --discover.
	 * @param array<string, array<int, string>>                                               $optional  Category → opt-in names (off by default: real content, D49).
	 * @param array<int, string>                                                              $never_delete Post types that are never deleted (converted first, §10).
	 * @param array<int, string>                                                              $forms     Tables that hold form submissions (red warning, §10).
	 */
	public function __construct(
		public readonly string $builder,
		public readonly array $rules,
		public readonly array $discovery = array(),
		public readonly array $optional = array(),
		public readonly array $never_delete = array(),
		public readonly array $forms = array(),
	) {}

	/**
	 * Whether a name belongs to the builder (and may be deleted).
	 *
	 * @param string $category Category.
	 * @param string $name     Meta key, option name, hook, post type, taxonomy, table (without prefix) or folder.
	 */
	public function owns( string $category, string $name ): bool {
		$name       = self::OPTIONS === $category ? self::option_base( $name ) : $name;
		$rule       = $this->rules[ $category ] ?? array();
		$is_exact   = in_array( $name, $rule['exact'] ?? array(), true );
		$is_prefix  = self::starts_with_any( $name, $rule['prefixes'] ?? array() );
		$is_opt_in  = $this->is_optional( $category, $name );
		$is_blocked = in_array( $name, $this->never_delete, true ) && self::POST_TYPES === $category;
		return ( $is_exact || $is_prefix || $is_opt_in ) && ! $is_blocked;
	}

	/**
	 * Whether a name is opt-in content (Avada Portfolio / FAQ, D49).
	 *
	 * @param string $category Category.
	 * @param string $name     Name.
	 */
	public function is_optional( string $category, string $name ): bool {
		return in_array( $name, $this->optional[ $category ] ?? array(), true );
	}

	/**
	 * Whether discovery should look at a name: the rules, the broad prefixes or a protected type.
	 *
	 * @param string $category Category.
	 * @param string $name     Name.
	 */
	public function is_candidate( string $category, string $name ): bool {
		$base         = self::OPTIONS === $category ? self::option_base( $name ) : $name;
		$is_owned     = $this->owns( $category, $name );
		$is_broad     = self::starts_with_any( $base, $this->discovery[ $category ] ?? array() );
		$is_protected = self::POST_TYPES === $category && in_array( $name, $this->never_delete, true );
		return $is_owned || $is_broad || $is_protected;
	}

	/**
	 * Every prefix and exact name a query must look at (rules + discovery).
	 *
	 * @param string $category Category.
	 * @return array{exact: array<int, string>, prefixes: array<int, string>}
	 */
	public function search_terms( string $category ): array {
		$rule = $this->rules[ $category ] ?? array();
		return array(
			'exact'    => array_values( array_unique( array_merge( $rule['exact'] ?? array(), $this->optional[ $category ] ?? array() ) ) ),
			'prefixes' => array_values( array_unique( array_merge( $rule['prefixes'] ?? array(), $this->discovery[ $category ] ?? array() ) ) ),
		);
	}

	/**
	 * Option name without the transient prefix WordPress adds.
	 *
	 * @param string $name Option name.
	 */
	public static function option_base( string $name ): string {
		foreach ( self::TRANSIENT_PREFIXES as $prefix ) {
			if ( str_starts_with( $name, $prefix ) ) {
				return substr( $name, strlen( $prefix ) );
			}
		}
		return $name;
	}

	/**
	 * Option-table prefixes for a base prefix, transients included.
	 *
	 * @param string $prefix Base prefix.
	 * @return array<int, string>
	 */
	public static function option_variants( string $prefix ): array {
		$variants = array( $prefix );
		foreach ( self::TRANSIENT_PREFIXES as $transient ) {
			$variants[] = $transient . $prefix;
		}
		return $variants;
	}

	/**
	 * Whether a string starts with one of the prefixes.
	 *
	 * @param string             $name     Name.
	 * @param array<int, string> $prefixes Prefixes.
	 */
	private static function starts_with_any( string $name, array $prefixes ): bool {
		foreach ( $prefixes as $prefix ) {
			if ( '' !== $prefix && str_starts_with( $name, $prefix ) ) {
				return true;
			}
		}
		return false;
	}
}
