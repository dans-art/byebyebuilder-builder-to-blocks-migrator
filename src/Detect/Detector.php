<?php
/**
 * Finds installed builders and which posts use them.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Detect;

use ByeByeBuilder\Source\Avada\AvadaAdapter;
use ByeByeBuilder\Source\Elementor\ElementorAdapter;
use ByeByeBuilder\Source\SourceAdapter;

defined( 'ABSPATH' ) || exit;

/**
 * Adapter registry plus per-post detection.
 */
final class Detector {

	/**
	 * Adapters by ID.
	 *
	 * @var array<string, SourceAdapter>
	 */
	private array $adapters = array();

	/**
	 * Loads the adapters (filterable: byebyebuilder_source_adapters).
	 */
	public function __construct() {
		$adapters = apply_filters( 'byebyebuilder_source_adapters', array( new AvadaAdapter(), new ElementorAdapter() ) );
		foreach ( (array) $adapters as $adapter ) {
			if ( $adapter instanceof SourceAdapter ) {
				$this->adapters[ $adapter->id() ] = $adapter;
			}
		}
	}

	/**
	 * All adapters.
	 *
	 * @return array<string, SourceAdapter>
	 */
	public function adapters(): array {
		return $this->adapters;
	}

	/**
	 * One adapter.
	 *
	 * @param string $id Adapter ID.
	 */
	public function adapter( string $id ): ?SourceAdapter {
		return $this->adapters[ $id ] ?? null;
	}

	/**
	 * Detects which builder wrote a post.
	 *
	 * @param \WP_Post    $post    Post.
	 * @param string|null $builder Limit to one builder.
	 * @return array{0: SourceAdapter, 1: DetectResult}|null
	 */
	public function detect( \WP_Post $post, ?string $builder = null ): ?array {
		foreach ( $this->adapters as $id => $adapter ) {
			$is_filtered_out = null !== $builder && $builder !== $id;
			if ( $is_filtered_out ) {
				continue;
			}
			$result = $adapter->detect( $post );
			if ( null !== $result ) {
				return array( $adapter, $result );
			}
		}
		return null;
	}

	/**
	 * Installed / active / version / supported per builder.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function builders(): array {
		$out = array();
		foreach ( $this->adapters as $id => $adapter ) {
			$version    = $adapter->installed_version();
			$installed  = null !== $version;
			$out[ $id ] = array(
				'label'       => $adapter->label(),
				'installed'   => $installed,
				'active'      => $adapter->is_available(),
				'version'     => $version,
				'min_version' => $adapter->min_version(),
				'supported'   => $installed ? version_compare( (string) $version, $adapter->min_version(), '>=' ) : null,
			);
			if ( $adapter instanceof ElementorAdapter ) {
				$out[ $id ]['pro_version'] = $adapter->installed_pro_version();
				$out[ $id ]['pro_active']  = $adapter->is_pro_available();
			}
		}
		return $out;
	}

	/**
	 * Whether any builder shortcode owner claims a tag.
	 *
	 * @param string $tag Shortcode tag.
	 */
	public function is_builder_shortcode( string $tag ): bool {
		foreach ( $this->adapters as $adapter ) {
			if ( $adapter->owns_shortcode( $tag ) ) {
				return true;
			}
		}
		return false;
	}
}
