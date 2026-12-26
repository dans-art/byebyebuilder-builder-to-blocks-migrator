<?php
/**
 * Avada custom icon sets (IcoMoon) → inline SVG.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

use ByeByeBuilder\Source\FontAwesomeFont;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves icons of Avada's custom icon sets (fusion_icons posts) to inline
 * SVG from the set's IcoMoon selection.json, read from the unpacked set in
 * uploads/fusion-icons/ or, when that is missing, from the uploaded zip.
 * The SVG works without Avada's icon font and CSS.
 */
final class AvadaIcons {

	/**
	 * Icon sets: css prefix → [ height, name → [ width, paths ] ] (null until loaded).
	 *
	 * @var array<string, array{height: int, icons: array<string, array{width: int, paths: array<int, string>}>}>|null
	 */
	private ?array $sets = null;

	/**
	 * Font Awesome resolver (null until needed).
	 *
	 * @var FontAwesomeFont|null
	 */
	private ?FontAwesomeFont $font_awesome = null;

	/**
	 * Creates the resolver.
	 *
	 * @param array<int, array{prefix: string, json: string}>|null $sources Icon sets (prefix, selection.json); read from the site when null.
	 */
	public function __construct( private readonly ?array $sources = null ) {}

	/**
	 * Inline SVG for an icon class: a custom-set icon (e.g. fusion-prefix-awb-yoga-peace)
	 * or a Font Awesome icon ('fa-phone-alt fas'); '' when unknown.
	 *
	 * @param string $icon Icon attribute.
	 */
	public function svg( string $icon ): string {
		$class = trim( (string) preg_replace( '/^fusion-prefix-/', '', trim( $icon ) ) );
		if ( '' === $class ) {
			return '';
		}
		foreach ( $this->sets() as $prefix => $set ) {
			$is_in_set = str_starts_with( $class, $prefix );
			if ( ! $is_in_set ) {
				continue;
			}
			$found = $set['icons'][ substr( $class, strlen( $prefix ) ) ] ?? null;
			if ( null === $found ) {
				return '';
			}
			$paths = '';
			foreach ( $found['paths'] as $path ) {
				$paths .= '<path d="' . $path . '"></path>';
			}
			return sprintf(
				'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %1$d %2$d" aria-hidden="true" focusable="false">%3$s</svg>',
				$found['width'],
				$set['height'],
				$paths
			);
		}
		return $this->font_awesome()->svg( $class );
	}

	/**
	 * Font Awesome from Avada's own copy (Fusion Builder, else the Avada theme).
	 */
	private function font_awesome(): FontAwesomeFont {
		if ( null === $this->font_awesome ) {
			$files = array();
			$roots = array(
				WP_PLUGIN_DIR . '/fusion-builder/inc/lib/assets/fonts/fontawesome/webfonts',
				get_theme_root() . '/Avada/includes/lib/assets/fonts/fontawesome/webfonts',
			);
			foreach ( array(
				'solid'   => 'fa-solid-900.svg',
				'regular' => 'fa-regular-400.svg',
				'brands'  => 'fa-brands-400.svg',
			) as $style => $file ) {
				foreach ( $roots as $root ) {
					if ( ! isset( $files[ $style ] ) && is_readable( $root . '/' . $file ) ) {
						$files[ $style ] = $root . '/' . $file;
					}
				}
			}
			$this->font_awesome = new FontAwesomeFont( $files );
		}
		return $this->font_awesome;
	}

	/**
	 * Loaded icon sets.
	 *
	 * @return array<string, array{height: int, icons: array<string, array{width: int, paths: array<int, string>}>}>
	 */
	private function sets(): array {
		if ( null !== $this->sets ) {
			return $this->sets;
		}
		$this->sets = array();
		foreach ( $this->sources ?? self::site_sources() as $source ) {
			$set = self::parse( $source['json'] );
			if ( null !== $set && '' !== $source['prefix'] ) {
				$this->sets[ $source['prefix'] ] = $set;
			}
		}
		return $this->sets;
	}

	/**
	 * Icon sets of the site: prefix and selection.json content.
	 *
	 * @return array<int, array{prefix: string, json: string}>
	 */
	private static function site_sources(): array {
		$posts   = get_posts(
			array(
				'post_type'   => 'fusion_icons',
				'post_status' => 'publish',
				'numberposts' => 50,
				'fields'      => 'ids',
			)
		);
		$sources = array();
		foreach ( $posts as $post_id ) {
			$meta   = get_post_meta( (int) $post_id, '_fusion', true );
			$set    = is_array( $meta ) ? (array) ( $meta['custom_icon_set'] ?? array() ) : array();
			$prefix = (string) ( $set['css_prefix'] ?? '' );
			$json   = self::selection( (string) ( $set['icon_set_dir_name'] ?? '' ), (int) ( $set['attachment_id'] ?? 0 ) );
			if ( '' !== $prefix && '' !== $json ) {
				$sources[] = array(
					'prefix' => $prefix,
					'json'   => $json,
				);
			}
		}
		return $sources;
	}

	/**
	 * Content of a set's selection.json: the unpacked file, else the one in the uploaded zip.
	 *
	 * @param string $dir_name      Set folder in uploads/fusion-icons/.
	 * @param int    $attachment_id Uploaded zip.
	 */
	private static function selection( string $dir_name, int $attachment_id ): string {
		$uploads  = wp_upload_dir( null, false );
		$dir_name = sanitize_file_name( $dir_name );
		$file     = trailingslashit( (string) $uploads['basedir'] ) . 'fusion-icons/' . $dir_name . '/selection.json';
		$has_file = '' !== $dir_name && is_readable( $file );
		if ( $has_file ) {
			return (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		}
		$zip_file = $attachment_id > 0 ? (string) get_attached_file( $attachment_id ) : '';
		$can_zip  = '' !== $zip_file && is_readable( $zip_file ) && class_exists( \ZipArchive::class );
		if ( ! $can_zip ) {
			return '';
		}
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $zip_file ) ) {
			return '';
		}
		$json  = '';
		$count = (int) $zip->count();
		for ( $index = 0; $index < $count; $index++ ) {
			$name     = (string) $zip->getNameIndex( $index );
			$is_match = 'selection.json' === basename( $name );
			if ( $is_match ) {
				$json = (string) $zip->getFromIndex( $index );
				break;
			}
		}
		$zip->close();
		return $json;
	}

	/**
	 * Parses an IcoMoon selection.json; only well-formed path data is kept.
	 *
	 * @param string $json JSON.
	 * @return array{height: int, icons: array<string, array{width: int, paths: array<int, string>}>}|null
	 */
	public static function parse( string $json ): ?array {
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) || ! is_array( $data['icons'] ?? null ) ) {
			return null;
		}
		$height = (int) ( $data['height'] ?? 1024 );
		$height = $height > 0 ? $height : 1024;
		$icons  = array();
		foreach ( $data['icons'] as $entry ) {
			$paths = array_values( array_filter( (array) ( $entry['icon']['paths'] ?? array() ), 'is_string' ) );
			$valid = array_filter( $paths, static fn( string $path ): bool => (bool) preg_match( '/^[MmZzLlHhVvCcSsQqTtAaEe0-9.,\s+-]+$/', $path ) );
			$is_ok = array() !== $paths && count( $valid ) === count( $paths );
			if ( ! $is_ok ) {
				continue;
			}
			$width = (int) ( $entry['icon']['width'] ?? $height );
			$names = explode( ',', (string) ( $entry['properties']['name'] ?? '' ) );
			foreach ( $names as $name ) {
				$name = trim( $name );
				if ( '' !== $name ) {
					$icons[ $name ] = array(
						'width' => $width > 0 ? $width : $height,
						'paths' => $paths,
					);
				}
			}
		}
		return array(
			'height' => $height,
			'icons'  => $icons,
		);
	}
}
