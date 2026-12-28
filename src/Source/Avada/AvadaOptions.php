<?php
/**
 * Avada's Global Options as plain, resolved values.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

defined( 'ABSPATH' ) || exit;

/**
 * Elements without a setting of their own take it from the Global Options;
 * this reads those options with palette references resolved.
 */
final class AvadaOptions {

	/**
	 * Avada's own defaults of options that were never saved, where they can be seen.
	 */
	private const DEFAULTS = array(
		'content_box_title_size'                 => '24',
		'content_box_title_color'                => 'var(--awb-color8)',
		'content_box_body_color'                 => 'var(--awb-color8)',
		'content_box_icon_size'                  => '20',
		'content_box_icon_color'                 => 'var(--awb-color1)',
		'content_box_icon_circle'                => 'yes',
		'content_box_icon_circle_radius'         => '50%',
		'content_box_icon_bg_color'              => 'var(--awb-color7)',
		'content_box_icon_bg_inner_border_color' => 'var(--awb-color8)',
		'content_box_icon_bg_inner_border_size'  => '1',
		'icon_circle'                            => 'yes',
		'icon_circle_color'                      => 'var(--awb-color5)',
		'icon_border_size'                       => '1',
		'icon_border_color'                      => 'var(--awb-color8)',
	);

	/**
	 * Takes the options.
	 *
	 * @param array<string, mixed> $options Option fusion_options.
	 * @param AvadaGlobals         $globals Palette and typography resolver.
	 */
	public function __construct( private readonly array $options, private readonly AvadaGlobals $globals ) {}

	/**
	 * The options of this site.
	 *
	 * @param AvadaGlobals $globals Palette and typography resolver.
	 */
	public static function load( AvadaGlobals $globals ): self {
		return new self( (array) get_option( 'fusion_options', array() ), $globals );
	}

	/**
	 * One option, or one field of an option with several (e.g. a side of a margin).
	 *
	 * @param string $key   Option key.
	 * @param string $field Field ('' = plain option).
	 */
	public function value( string $key, string $field = '' ): string {
		$value = $this->options[ $key ] ?? self::DEFAULTS[ $key ] ?? '';
		$value = '' !== $field && is_array( $value ) ? ( $value[ $field ] ?? '' ) : $value;
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * A color option, resolved ('' when it cannot be).
	 *
	 * @param string $key Option key.
	 */
	public function color( string $key ): string {
		return $this->resolve( $this->value( $key ) );
	}

	/**
	 * Resolves a value that may refer to the palette.
	 *
	 * @param string $value Value.
	 */
	public function resolve( string $value ): string {
		$resolved    = $this->globals->resolve( $value );
		$still_a_ref = str_contains( $resolved, 'var(--awb' );
		return $still_a_ref ? '' : $resolved;
	}

	/**
	 * Whether a switch is on.
	 *
	 * @param string $key Option key.
	 */
	public function is_on( string $key ): bool {
		return in_array( strtolower( $this->value( $key ) ), array( '1', 'yes', 'on', 'true' ), true );
	}

	/**
	 * Whether a list option (several checkboxes) has an entry.
	 *
	 * @param string $key   Option key.
	 * @param string $entry Entry.
	 */
	public function lists( string $key, string $entry ): bool {
		$list = $this->options[ $key ] ?? self::DEFAULTS[ $key ] ?? array();
		return is_array( $list ) && in_array( $entry, $list, true );
	}
}
