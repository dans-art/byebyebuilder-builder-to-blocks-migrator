<?php
/**
 * Where an IR node came from.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\IR;

defined( 'ABSPATH' ) || exit;

/**
 * Builder, element name, element ID and builder version.
 */
final class SourceInfo {

	/**
	 * Creates the source info.
	 *
	 * @param string $builder 'avada' | 'elementor'.
	 * @param string $element Shortcode tag, widgetType or elType.
	 * @param string $id      Element ID (Elementor id, Avada tree position).
	 * @param string $version Builder version that wrote the content.
	 */
	public function __construct(
		public readonly string $builder,
		public readonly string $element,
		public readonly string $id,
		public readonly string $version = '',
	) {}
}
