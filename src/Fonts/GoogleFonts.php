<?php
/**
 * Google Fonts, downloaded once when the user asks for it.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Fonts;

defined( 'ABSPATH' ) || exit;

/**
 * Looks fonts up in WordPress's own Google Fonts collection (the list the
 * Font Library shows) and downloads single files from Google.
 */
final class GoogleFonts {

	/**
	 * Families Google renamed, which builders still offer under the old name
	 * (Google's CSS API still serves them; the collection only lists the new one).
	 */
	private const RENAMED = array(
		'spartan' => 'league spartan',
	);

	/**
	 * Only host files are fetched from.
	 */
	private const HOST = 'fonts.gstatic.com';

	/**
	 * Largest accepted file (CJK fonts are several MB).
	 */
	private const MAX_BYTES = 15 * MB_IN_BYTES;

	/**
	 * Families of the collection by lowercase name.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private ?array $families = null;

	/**
	 * Why the collection could not be read, '' when it could.
	 *
	 * @var string
	 */
	private string $error = '';

	/**
	 * Settings of a family: name, slug, fontFamily, fontFace. Null when the
	 * collection does not have it.
	 *
	 * @param string $name Family name.
	 * @return array<string, mixed>|null
	 */
	public function find( string $name ): ?array {
		$this->families ??= $this->load();
		$key              = strtolower( $name );
		$found            = $this->families[ $key ] ?? null;
		$renamed          = self::RENAMED[ $key ] ?? '';
		$has_new_name     = null === $found && isset( $this->families[ $renamed ] );
		if ( $has_new_name ) {
			// The same design under its new name, installed under the name the site uses.
			$found               = $this->families[ $renamed ];
			$found['name']       = $name;
			$found['slug']       = sanitize_title( $name );
			$found['fontFamily'] = sprintf( '"%s", sans-serif', str_replace( '"', '', $name ) );
		}
		return $found;
	}

	/**
	 * Why the collection could not be read, '' when it could.
	 */
	public function error(): string {
		return $this->error;
	}

	/**
	 * Downloads a font file. Nothing about the site is sent.
	 *
	 * @param string $url File URL.
	 * @return string File content, '' on failure.
	 */
	public function download( string $url ): string {
		$is_https  = 'https' === wp_parse_url( $url, PHP_URL_SCHEME );
		$is_google = self::HOST === wp_parse_url( $url, PHP_URL_HOST );
		if ( ! $is_https || ! $is_google ) {
			return '';
		}
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 15,
				'user-agent'          => 'WordPress',
				'limit_response_size' => self::MAX_BYTES,
			)
		);
		$is_ok    = 200 === wp_remote_retrieve_response_code( $response );
		$body     = $is_ok ? wp_remote_retrieve_body( $response ) : '';
		$is_woff2 = str_starts_with( $body, 'wOF2' ) && strlen( $body ) < self::MAX_BYTES;
		return $is_woff2 ? $body : '';
	}

	/**
	 * Reads the collection.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function load(): array {
		$collection = class_exists( \WP_Font_Library::class ) ? \WP_Font_Library::get_instance()->get_font_collection( 'google-fonts' ) : null;
		$data       = null !== $collection ? $collection->get_data() : null;
		if ( ! is_array( $data ) ) {
			$this->error = is_wp_error( $data ) ? $data->get_error_message() : 'The Google Fonts collection is not available.';
			return array();
		}
		$families = array();
		foreach ( (array) ( $data['font_families'] ?? array() ) as $entry ) {
			$settings = (array) ( $entry['font_family_settings'] ?? array() );

			$families[ strtolower( (string) ( $settings['name'] ?? '' ) ) ] = $settings;
		}
		return $families;
	}
}
