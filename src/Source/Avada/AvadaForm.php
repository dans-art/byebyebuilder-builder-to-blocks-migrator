<?php
/**
 * Definition of an Avada form for the report (D23).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

defined( 'ABSPATH' ) || exit;

/**
 * Reads an Avada form (fusion_form post) as the report exports it, so the
 * form can be rebuilt in a form plugin: its fields with labels, names,
 * required flags and choices, the e-mail recipients and the messages.
 */
final class AvadaForm {

	/**
	 * Form elements that are no fields.
	 */
	private const NO_FIELD = array( 'submit', 'notice', 'html', 'image', 'step', 'section', 'consent_text' );

	/**
	 * The definition of a form post, empty when there is none.
	 *
	 * @param int $form_id Form post ID.
	 * @return array<string, mixed>
	 */
	public static function definition( int $form_id ): array {
		$post     = $form_id > 0 ? get_post( $form_id ) : null;
		$is_form  = $post instanceof \WP_Post && 'fusion_form' === $post->post_type;
		$settings = $is_form ? (array) get_post_meta( $form_id, '_fusion', true ) : array();
		return $is_form ? self::from( $post->post_title, $post->post_content, $settings ) : array();
	}

	/**
	 * The definition from a form's title, content and settings.
	 *
	 * @param string               $title    Form title.
	 * @param string               $content  Form content (shortcodes).
	 * @param array<string, mixed> $settings Form settings (_fusion meta).
	 * @return array<string, mixed>
	 */
	public static function from( string $title, string $content, array $settings ): array {
		$fields  = array();
		$success = '';
		preg_match_all( '/\[fusion_form_([a-z_]+)(\s[^\]]*?)?\s*\/?\]/', $content, $found, PREG_SET_ORDER );
		foreach ( $found as $match ) {
			$type = $match[1];
			$atts = (array) shortcode_parse_atts( trim( (string) ( $match[2] ?? '' ) ) );
			if ( 'notice' === $type ) {
				$success = (string) ( $atts['success'] ?? '' );
			}
			if ( in_array( $type, self::NO_FIELD, true ) ) {
				continue;
			}
			$fields[] = array(
				'id'       => (string) ( $atts['name'] ?? '' ),
				'type'     => $type,
				'label'    => (string) ( $atts['label'] ?? '' ),
				'required' => 'yes' === ( $atts['required'] ?? '' ),
				'options'  => self::options( (string) ( $atts['options'] ?? '' ) ),
			);
		}
		$recipients = array();
		$subject    = '';
		$sent       = json_decode( (string) ( $settings['notifications'] ?? '[]' ), true );
		foreach ( is_array( $sent ) ? $sent : array() as $notification ) {
			$email = trim( (string) ( $notification['email'] ?? '' ) );
			if ( '' !== $email ) {
				$recipients[] = $email;
			}
			$subject = '' !== $subject ? $subject : (string) ( $notification['email_subject'] ?? '' );
		}
		$own = trim( (string) ( $settings['email'] ?? '' ) );
		if ( '' !== $own ) {
			$recipients[] = $own;
		}
		return array(
			'name'            => $title,
			'fields'          => $fields,
			'email_to'        => implode( ', ', array_unique( $recipients ) ),
			'email_subject'   => '' !== $subject ? $subject : (string) ( $settings['email_subject'] ?? '' ),
			'success_message' => $success,
		);
	}

	/**
	 * Choices of a select, radio or checkbox field, one per line (Avada
	 * stores them as base64 JSON: [ selected, label, value ]).
	 *
	 * @param string $encoded Options attribute.
	 */
	private static function options( string $encoded ): string {
		if ( '' === $encoded ) {
			return '';
		}
		$decoded = base64_decode( $encoded, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Avada's format.
		$choices = json_decode( false !== $decoded ? $decoded : '', true );
		if ( ! is_array( $choices ) ) {
			return '';
		}
		$lines = array();
		foreach ( $choices as $choice ) {
			$label = is_array( $choice ) ? trim( (string) ( $choice[1] ?? '' ) ) : '';
			if ( '' !== $label ) {
				$lines[] = $label;
			}
		}
		return implode( "\n", $lines );
	}
}
