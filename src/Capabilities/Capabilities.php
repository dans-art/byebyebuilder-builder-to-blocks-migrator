<?php
/**
 * Capability layer: which core blocks and block features exist.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Answers "can this site use block X / feature Y?".
 *
 * Three modes:
 * - site: the running WordPress (registry + version + probes);
 * - target: the site, capped at a lower WordPress version (--target-wp);
 * - all known: every capability this plugin knows, used for the upgrade hint.
 */
final class Capabilities {

	/**
	 * Blocks that do not exist in every supported version, with the version that added them.
	 */
	public const BLOCKS = array(
		'core/details'     => '6.3',
		'core/accordion'   => '6.9',
		'core/icon'        => '7.0',
		'core/breadcrumbs' => '7.0',
		'core/tabs'        => '7.1',
	);

	/**
	 * Block features with the version that added them.
	 */
	public const FEATURES = array(
		'group_grid'            => '6.3',
		'background_image'      => '6.5',
		'background_attachment' => '6.7', // style.background.backgroundAttachment (fixed).
		'font_library'          => '6.5',
		'block_hidden'          => '6.9', // metadata.blockVisibility: false.
		'post_date_binding'     => '6.9', // core/post-date datetime bound to core/post-data.
		'viewport_visibility'   => '7.0', // metadata.blockVisibility.viewport.{mobile,tablet,desktop}.
		'block_custom_css'      => '7.0', // style.css.
		'core_icon_library'     => '7.0',
		'query_tax_include'     => '7.0', // query.taxQuery.include.{taxonomy}.
		'responsive_styles'     => '7.1', // Saved as style @tablet / @mobile.
		'button_width'          => '7.1', // style.dimensions.width of core/button.
		'background_gradient'   => '7.1', // style.background.gradient, layered over the background image.
		'flex_fixed_no_shrink'  => '7.1', // style.layout.selfStretch fixedNoShrink (fixed is "at most" since then).
		'responsive_css'        => '7.2', // style.@tablet.css / style.@mobile.css.
	);

	/**
	 * Blocks that gained the `anchor` support after 6.6 (version) or never have it (null).
	 * Every other block supports it. Measured with each release's block library.
	 */
	public const ANCHOR_SINCE = array(
		'core/list-item'           => '6.7',
		'core/details'             => '6.8',
		'core/embed'               => '7.0',
		'core/social-link'         => '7.0',
		'core/query'               => '7.0',
		'core/post-template'       => '7.0',
		'core/site-logo'           => '7.0',
		'core/site-title'          => '7.0',
		'core/site-tagline'        => '7.0',
		'core/post-title'          => '7.0',
		'core/post-content'        => '7.0',
		'core/post-featured-image' => '7.0',
		'core/post-excerpt'        => '7.0',
		'core/search'              => '7.0',
		'core/tab-panel'           => '7.1',
		'core/html'                => null,
		'core/shortcode'           => null,
		'core/accordion-item'      => null,
		'core/block'               => null,
	);

	public const MIN_WP = '6.6';

	/**
	 * Running WordPress version.
	 *
	 * @var string
	 */
	private string $wp_version;

	/**
	 * Feature cap (--target-wp), or null.
	 *
	 * @var string|null
	 */
	private ?string $target_wp;

	/**
	 * Everything known enabled (upgrade hint).
	 *
	 * @var bool
	 */
	private bool $all_known;

	/**
	 * Cached answers.
	 *
	 * @var array<string, bool>
	 */
	private array $cache = array();

	/**
	 * Use the factories.
	 *
	 * @param string      $wp_version Running WordPress version.
	 * @param string|null $target_wp  Forced lower version.
	 * @param bool        $all_known  Pretend every known capability exists.
	 */
	private function __construct( string $wp_version, ?string $target_wp, bool $all_known ) {
		$this->wp_version = $wp_version;
		$this->target_wp  = $target_wp;
		$this->all_known  = $all_known;
	}

	/**
	 * Capabilities of the running site, optionally capped (--target-wp).
	 *
	 * @param string|null $target_wp Forced lower version, e.g. '6.6'.
	 */
	public static function for_site( ?string $target_wp = null ): self {
		$wp_version = (string) get_bloginfo( 'version' );
		$has_target = null !== $target_wp && '' !== $target_wp;
		$target     = $has_target ? self::normalize_version( (string) $target_wp ) : null;
		return new self( $wp_version, $target, false );
	}

	/**
	 * Every capability known to the plugin (upgrade hint).
	 */
	public static function all_known(): self {
		return new self( (string) get_bloginfo( 'version' ), null, true );
	}

	/**
	 * The WordPress version markup must be compatible with.
	 */
	public function effective_version(): string {
		if ( $this->all_known ) {
			return '99.0';
		}
		$running = self::normalize_version( $this->wp_version );
		if ( null === $this->target_wp ) {
			return $running;
		}
		$target_is_lower = version_compare( $this->target_wp, $running, '<' );
		return $target_is_lower ? $this->target_wp : $running;
	}

	/**
	 * Whether the effective version is at least $version.
	 *
	 * @param string $version e.g. '7.0'.
	 */
	public function wp_at_least( string $version ): bool {
		return version_compare( $this->effective_version(), $version, '>=' );
	}

	/**
	 * Whether a block can be used.
	 *
	 * @param string $name Block name, e.g. core/tabs.
	 */
	public function has_block( string $name ): bool {
		$key = 'block:' . $name;
		if ( ! isset( $this->cache[ $key ] ) ) {
			$this->cache[ $key ] = $this->filter( $key, $this->detect_block( $name ) );
		}
		return $this->cache[ $key ];
	}

	/**
	 * Whether a block feature can be used.
	 *
	 * @param string $feature Key of self::FEATURES.
	 */
	public function has_feature( string $feature ): bool {
		$key = 'feature:' . $feature;
		if ( ! isset( $this->cache[ $key ] ) ) {
			$this->cache[ $key ] = $this->filter( $key, $this->detect_feature( $feature ) );
		}
		return $this->cache[ $key ];
	}

	/**
	 * Whether a block saves an HTML anchor on the target.
	 *
	 * @param string $block Block name.
	 */
	public function supports_anchor( string $block ): bool {
		$is_listed = array_key_exists( $block, self::ANCHOR_SINCE );
		if ( ! $is_listed ) {
			return true;
		}
		$since = self::ANCHOR_SINCE[ $block ];
		return null !== $since && $this->wp_at_least( $since );
	}

	/**
	 * WordPress version that adds a block or feature ('6.6' when always available).
	 *
	 * @param string $key 'block:core/tabs' or 'feature:responsive_styles'.
	 */
	public static function since( string $key ): string {
		[ $kind, $name ] = array_pad( explode( ':', $key, 2 ), 2, '' );
		$table           = 'block' === $kind ? self::BLOCKS : self::FEATURES;
		return $table[ $name ] ?? self::MIN_WP;
	}

	/**
	 * Snapshot for the scan report's environment section.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		$blocks   = array();
		$features = array();
		foreach ( array_keys( self::BLOCKS ) as $name ) {
			$blocks[ $name ] = $this->has_block( $name );
		}
		foreach ( array_keys( self::FEATURES ) as $name ) {
			$features[ $name ] = $this->has_feature( $name );
		}
		return array(
			'wp_version'        => $this->wp_version,
			'target_wp'         => $this->target_wp,
			'effective_version' => $this->effective_version(),
			'blocks'            => $blocks,
			'features'          => $features,
		);
	}

	/**
	 * Block detection: registry first, never inferred from the version alone.
	 *
	 * @param string $name Block name.
	 */
	private function detect_block( string $name ): bool {
		$since = self::BLOCKS[ $name ] ?? self::MIN_WP;
		if ( $this->all_known ) {
			return true;
		}
		$is_registered = \WP_Block_Type_Registry::get_instance()->is_registered( $name );
		$version_ok    = $this->wp_at_least( $since );
		return $is_registered && $version_ok;
	}

	/**
	 * Feature detection: version check plus a probe where one exists.
	 *
	 * @param string $feature Feature key.
	 */
	private function detect_feature( string $feature ): bool {
		$is_known = isset( self::FEATURES[ $feature ] );
		if ( ! $is_known ) {
			return false;
		}
		if ( $this->all_known ) {
			return true;
		}
		$version_ok = $this->wp_at_least( self::FEATURES[ $feature ] );
		return $version_ok && $this->probe( $feature );
	}

	/**
	 * Runtime probes for features with a detectable function or class.
	 *
	 * @param string $feature Feature key.
	 */
	private function probe( string $feature ): bool {
		return match ( $feature ) {
			'block_hidden', 'viewport_visibility' => function_exists( 'wp_render_block_visibility_support' ),
			'block_custom_css'                    => function_exists( 'wp_render_custom_css_support_styles' ),
			'responsive_styles'                   => function_exists( 'wp_render_block_states_support' ),
			'font_library'                        => function_exists( 'wp_get_font_dir' ),
			'core_icon_library'                   => \WP_Block_Type_Registry::get_instance()->is_registered( 'core/icon' ),
			default                               => true,
		};
	}

	/**
	 * Applies the byebyebuilder_capabilities filter.
	 *
	 * @param string $key   'block:…' or 'feature:…'.
	 * @param bool   $value Detected value.
	 */
	private function filter( string $key, bool $value ): bool {
		/**
		 * Overrides a detected capability.
		 *
		 * @param bool   $value Detected value.
		 * @param string $key   'block:core/tabs' or 'feature:responsive_styles'.
		 * @param self   $caps  The capability set asking.
		 */
		return (bool) apply_filters( 'byebyebuilder_capabilities', $value, $key, $this );
	}

	/**
	 * Reduces a version to major.minor ('7.1.5' → '7.1').
	 *
	 * @param string $version Version string.
	 */
	public static function normalize_version( string $version ): string {
		$matched = preg_match( '/^(\d+)\.(\d+)/', $version, $parts );
		return $matched ? $parts[1] . '.' . $parts[2] : $version;
	}
}
