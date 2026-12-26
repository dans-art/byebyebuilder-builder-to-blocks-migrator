<?php
/**
 * Avada's rendering logics (conditions for showing an element).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress blocks show for everybody. What the conditions say is worked out
 * once, for a visitor who is not logged in and has an empty cart; screen
 * sizes stay conditions.
 */
final class AvadaLogics {

	/**
	 * Conditions about the single post: true for some posts of a list only.
	 */
	private const PER_POST = array( 'product_tag', 'product_cat', 'published_date', 'post_tag', 'category', 'custom_field' );

	/**
	 * Takes the decoded rules.
	 *
	 * @param array<int, mixed> $rules Rules.
	 */
	private function __construct( private readonly array $rules ) {}

	/**
	 * Reads the conditions of an element.
	 *
	 * @param string $encoded Attribute render_logics.
	 */
	public static function of( string $encoded ): self {
		$rules = '' !== $encoded ? json_decode( (string) base64_decode( $encoded, true ), true ) : null; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Avada stores rendering logics base64-encoded.
		$rules = is_array( $rules ) ? array_filter( $rules, static fn( mixed $rule ): bool => is_array( $rule ) && '' !== (string) ( $rule['field'] ?? '' ) ) : array();
		return new self( array_values( $rules ) );
	}

	/**
	 * Why the element is left out, or '' when it stays.
	 */
	public function left_out(): string {
		if ( $this->has_choice() ) {
			return '';
		}
		foreach ( $this->rules as $rule ) {
			$is_equal       = 'equal' === ( $rule['comparison'] ?? 'equal' );
			$value          = (string) ( $rule['value'] ?? '' );
			$field          = (string) $rule['field'];
			$is_for_members = 'user_state' === $field && ( 'logged_in' === $value ) === $is_equal;
			$is_for_buyers  = 'cart_status' === $field && ( 'empty' === $value ) !== $is_equal;
			$is_not         = 'not-equal' === ( $rule['comparison'] ?? 'equal' );
			$is_for_some    = in_array( $field, self::PER_POST, true ) && ! $is_not;
			if ( $is_for_members ) {
				return 'shown to logged-in visitors only';
			}
			if ( $is_for_buyers ) {
				return 'shown with products in the cart only';
			}
			if ( $is_for_some ) {
				return 'shown for some posts only';
			}
		}
		return '';
	}

	/**
	 * Screen sizes the element is limited to: [ desktop, tablet, phone ], null for all.
	 *
	 * @return array{0: bool, 1: bool, 2: bool}|null
	 */
	public function devices(): ?array {
		if ( $this->has_choice() ) {
			return null;
		}
		$shown = null;
		foreach ( $this->rules as $rule ) {
			$own = AvadaLook::devices( array( $rule ) );
			if ( null === $own ) {
				continue;
			}
			$shown = $shown ?? array( true, true, true );
			$shown = array( $shown[0] && $own[0], $shown[1] && $own[1], $shown[2] && $own[2] );
		}
		return $shown;
	}

	/**
	 * Whether a condition gets lost: it cannot be worked out once.
	 */
	public function is_dropped(): bool {
		$known = array( 'device_type', 'user_state', 'cart_status' );
		$other = array_filter( $this->rules, static fn( array $rule ): bool => ! in_array( (string) $rule['field'], $known, true ) );
		return $this->has_choice() || array() !== $other;
	}

	/**
	 * Whether one of several conditions is enough ("or").
	 */
	private function has_choice(): bool {
		$later = array_slice( $this->rules, 1 );
		return array() !== array_filter( $later, static fn( array $rule ): bool => 'or' === ( $rule['operator'] ?? 'and' ) );
	}
}
