<?php
/**
 * Builder fonts → Font Library of WordPress (D42, D93).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Fonts;

use ByeByeBuilder\Log\Logger;
use ByeByeBuilder\Theme\GlobalStyles;

defined( 'ABSPATH' ) || exit;

/**
 * Installs the fonts a site uses and the target theme does not offer, and
 * activates them in the theme's styles: first from files the builder keeps on
 * the site, then, only when the user chose it, from Google Fonts. Fonts that
 * are already in the Font Library are only activated.
 */
final class FontInstaller {

	/**
	 * Seconds after which the remaining fonts wait for the next step.
	 */
	private const BUDGET = 20;

	/**
	 * Fonts every device has (the builders' system fonts), lowercase: never downloaded.
	 */
	private const SYSTEM_FONTS = array(
		'arial',
		'helvetica',
		'helvetica neue',
		'verdana',
		'tahoma',
		'trebuchet ms',
		'georgia',
		'times',
		'times new roman',
		'courier',
		'courier new',
		'lucida console',
		'lucida grande',
		'lucida sans unicode',
		'palatino',
		'palatino linotype',
		'garamond',
		'impact',
		'segoe ui',
		'-apple-system',
		'blinkmacsystemfont',
	);

	/**
	 * Creates the installer.
	 *
	 * @param \WP_Theme                                                                                    $theme    Target theme.
	 * @param FontUsage                                                                                    $usage    Used fonts.
	 * @param array<string, array<int, array{weight: string, style: string, file: string, range: string}>> $local    Fonts stored by the builder.
	 * @param GoogleFonts|null                                                                             $google   Google Fonts; null = do not download.
	 * @param int                                                                                          $run_id   Convert run.
	 */
	public function __construct(
		private readonly \WP_Theme $theme,
		private readonly FontUsage $usage,
		private readonly array $local,
		private readonly ?GoogleFonts $google,
		private readonly int $run_id
	) {}

	/**
	 * Installs fonts until all are done or the time is used up.
	 *
	 * @param array{handled?: array<int, string>, installed?: array<int, string>, missing?: array<int, string>, notes?: array<int, string>} $progress Result of the previous step.
	 * @return array{handled: array<int, string>, installed: array<int, string>, missing: array<int, string>, notes: array<int, string>, finished: bool}
	 */
	public function install( array $progress = array() ): array {
		$result  = array(
			'handled'   => (array) ( $progress['handled'] ?? array() ),
			'installed' => (array) ( $progress['installed'] ?? array() ),
			'missing'   => (array) ( $progress['missing'] ?? array() ),
			'notes'     => (array) ( $progress['notes'] ?? array() ),
			'finished'  => true,
		);
		$started = microtime( true );
		$offered = GlobalStyles::font_presets( $this->theme );
		foreach ( $this->usage->families() as $name ) {
			$is_handled = in_array( $name, $result['handled'], true );
			$is_offered = isset( $offered[ strtolower( $name ) ] );
			if ( $is_handled || $is_offered ) {
				continue;
			}
			if ( microtime( true ) - $started > self::BUDGET ) {
				$result['finished'] = false;
				return $result;
			}
			$result['handled'][] = $name;
			try {
				$is_installed = $this->install_family( $name, $result['notes'] );
			} catch ( \Throwable $error ) {
				Logger::error( 'fonts.install', $error, array( 'run_id' => $this->run_id ) );
				$result['notes'][] = sprintf( 'Font %s: %s', $name, $error->getMessage() );
				$is_installed      = false;
			}
			$result[ $is_installed ? 'installed' : 'missing' ][] = $name;
		}
		$download_error = null !== $this->google ? $this->google->error() : '';
		if ( '' !== $download_error ) {
			$result['notes'][] = 'Google Fonts could not be reached: ' . $download_error;
		}
		if ( array() !== $result['missing'] ) {
			$hint              = null === $this->google ? 'allow the download of Google Fonts, or install them under Appearance → Fonts' : 'install them under Appearance → Fonts if they are not system fonts';
			$result['notes'][] = sprintf( 'Fonts not carried over: %s (%s).', implode( ', ', $result['missing'] ), $hint );
		}
		return $result;
	}

	/**
	 * Fonts that have to be installed, for dry runs.
	 *
	 * @return array<int, string>
	 */
	public function wanted(): array {
		$offered = GlobalStyles::font_presets( $this->theme );
		return array_values( array_filter( $this->usage->families(), static fn( string $name ): bool => ! isset( $offered[ strtolower( $name ) ] ) ) );
	}

	/**
	 * Fonts only a download can bring: the theme does not offer them, the Font
	 * Library does not have them, the builder keeps no files for them and they
	 * are not fonts every device has. The scan uses it to show the download
	 * switch only when it does something.
	 *
	 * @return array<int, string>
	 */
	public function downloads(): array {
		$names = array();
		foreach ( $this->wanted() as $name ) {
			$key           = strtolower( $name );
			$is_system     = in_array( $key, self::SYSTEM_FONTS, true );
			$has_files     = array() !== ( $this->local[ $key ] ?? array() );
			$is_in_library = null !== self::library_family( $name );
			if ( $is_system || $has_files || $is_in_library ) {
				continue;
			}
			$names[] = $name;
		}
		return $names;
	}

	/**
	 * Installs and activates one family. False when no source has it.
	 *
	 * @param string             $name  Family name.
	 * @param array<int, string> $notes Notes (appended).
	 * @throws \Throwable When the font cannot be saved.
	 */
	private function install_family( string $name, array &$notes ): bool {
		$existing = self::library_family( $name );
		if ( null !== $existing ) {
			return $this->activate( $existing, 0, $notes );
		}
		$faces    = $this->usage->needed( $name, $this->local[ strtolower( $name ) ] ?? array() );
		$settings = array(
			'name'       => $name,
			'slug'       => sanitize_title( $name ),
			'fontFamily' => sprintf( '"%s", sans-serif', str_replace( '"', '', $name ) ),
		);
		if ( array() === $faces && null !== $this->google ) {
			$found = $this->google->find( $name );
			$faces = null !== $found ? $this->usage->needed( $name, self::google_faces( $found ) ) : array();
			if ( null !== $found ) {
				$settings = array_map( 'strval', array_intersect_key( $found, $settings ) ) + $settings;
			}
		}
		$files  = array();
		$failed = 0;
		foreach ( $faces as $face ) {
			$bytes = isset( $face['url'] ) ? (string) $this->google?->download( (string) $face['url'] ) : self::read( (string) $face['file'] );
			if ( '' === $bytes ) {
				++$failed;
				continue;
			}
			$files[] = array(
				'face'  => $face,
				'bytes' => $bytes,
			);
		}
		if ( $failed > 0 ) {
			$notes[] = sprintf( 'Font %s: %d of %d files could not be read.', $name, $failed, count( $faces ) );
		}
		if ( array() === $files ) {
			return false;
		}
		$family_id = self::create_family( $settings );
		try {
			foreach ( $files as $file ) {
				self::create_face( $family_id, $settings, $file['face'], $file['bytes'] );
			}
			$is_active = $this->activate( self::settings_of( $family_id ), $family_id, $notes );
		} catch ( \Throwable $error ) {
			wp_delete_post( $family_id, true );
			throw $error;
		}
		if ( ! $is_active ) {
			wp_delete_post( $family_id, true );
		}
		return $is_active;
	}

	/**
	 * Adds a family to the target theme's styles and records it for the run.
	 *
	 * @param array<string, mixed> $family  Family with its faces.
	 * @param int                  $post_id Family post this run created (0 = it was there before).
	 * @param array<int, string>   $notes   Notes (appended).
	 */
	private function activate( array $family, int $post_id, array &$notes ): bool {
		$error = GlobalStyles::add_font( $family, $post_id, $this->theme, $this->run_id );
		if ( '' !== $error ) {
			$notes[] = $error;
		}
		return '' === $error;
	}

	/**
	 * Faces of a collection family.
	 *
	 * @param array<string, mixed> $settings Family settings.
	 * @return array<int, array<string, mixed>>
	 */
	private static function google_faces( array $settings ): array {
		$faces = array();
		foreach ( (array) ( $settings['fontFace'] ?? array() ) as $face ) {
			$source  = (array) ( $face['src'] ?? array() );
			$faces[] = array(
				'weight' => (string) ( $face['fontWeight'] ?? '400' ),
				'style'  => (string) ( $face['fontStyle'] ?? 'normal' ),
				'url'    => (string) reset( $source ),
				'range'  => '',
			);
		}
		return $faces;
	}

	/**
	 * A family of the Font Library by name, with its faces.
	 *
	 * @param string $name Family name.
	 * @return array<string, mixed>|null
	 */
	private static function library_family( string $name ): ?array {
		$found = get_posts(
			array(
				'post_type'   => 'wp_font_family',
				'post_status' => 'publish',
				'title'       => $name,
				'numberposts' => 1,
			)
		);
		$has   = array() !== $found && array() !== ( self::settings_of( $found[0]->ID )['fontFace'] ?? array() );
		return $has ? self::settings_of( $found[0]->ID ) : null;
	}

	/**
	 * Family settings as the Site Editor stores them in the styles.
	 *
	 * @param int $family_id Family post.
	 * @return array<string, mixed>
	 */
	private static function settings_of( int $family_id ): array {
		$post     = get_post( $family_id );
		$settings = $post instanceof \WP_Post ? (array) json_decode( $post->post_content, true ) : array();
		$children = get_posts(
			array(
				'post_type'   => 'wp_font_face',
				'post_parent' => $family_id,
				'post_status' => 'publish',
				'numberposts' => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_numberposts -- Faces of one font.
				'orderby'     => 'ID',
				'order'       => 'ASC',
			)
		);
		$faces    = array();
		foreach ( $children as $child ) {
			$faces[] = (array) json_decode( $child->post_content, true );
		}
		return array(
			'name'       => $post instanceof \WP_Post ? $post->post_title : '',
			'slug'       => $post instanceof \WP_Post ? $post->post_name : '',
			'fontFamily' => (string) ( $settings['fontFamily'] ?? '' ),
			'fontFace'   => $faces,
		);
	}

	/**
	 * Creates the family post, as the Font Library does.
	 *
	 * @param array<string, string> $settings Settings: name, slug, fontFamily.
	 * @throws \RuntimeException When it cannot be saved.
	 */
	private static function create_family( array $settings ): int {
		$post_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'wp_font_family',
					'post_status'  => 'publish',
					'post_title'   => $settings['name'],
					'post_name'    => $settings['slug'],
					'post_content' => (string) wp_json_encode( array( 'fontFamily' => $settings['fontFamily'] ) ),
				)
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			throw new \RuntimeException( esc_html( $post_id->get_error_message() ) );
		}
		return (int) $post_id;
	}

	/**
	 * Saves a font file and creates its face post. WordPress deletes both with the family.
	 *
	 * @param int                   $family_id Family post.
	 * @param array<string, string> $settings  Family settings.
	 * @param array<string, mixed>  $face      Face: weight, style, range, file or url.
	 * @param string                $bytes     File content.
	 * @throws \RuntimeException When the file or post cannot be saved.
	 */
	private static function create_face( int $family_id, array $settings, array $face, string $bytes ): void {
		$dir       = wp_get_font_dir();
		$source    = (string) ( $face['file'] ?? $face['url'] ?? '' );
		$extension = strtolower( pathinfo( $source, PATHINFO_EXTENSION ) );
		$base      = sanitize_title( $settings['slug'] . '-' . $face['weight'] . '-' . $face['style'] );
		$can_write = wp_mkdir_p( $dir['path'] );
		$file      = $can_write ? wp_unique_filename( $dir['path'], $base . '.' . $extension ) : '';
		// Like core uploads: the permissions of the folder, without execute.
		$mode     = $can_write ? (int) fileperms( $dir['path'] ) & 0666 : 0644;
		$is_saved = $can_write && self::filesystem()->put_contents( $dir['path'] . '/' . $file, $bytes, $mode );
		if ( ! $is_saved ) {
			throw new \RuntimeException( 'The font folder is not writable.' );
		}
		$definition = array(
			'fontFamily' => $settings['name'],
			'fontWeight' => (string) $face['weight'],
			'fontStyle'  => (string) $face['style'],
			'src'        => $dir['url'] . '/' . $file,
		);
		if ( '' !== (string) $face['range'] ) {
			$definition['unicodeRange'] = (string) $face['range'];
		}
		$title   = strtolower( implode( ';', array( $settings['name'], $face['style'], $face['weight'], '100%', '' !== (string) $face['range'] ? (string) $face['range'] : 'U+0-10FFFF' ) ) );
		$post_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'wp_font_face',
					'post_status'  => 'publish',
					'post_parent'  => $family_id,
					'post_title'   => $title,
					'post_name'    => sanitize_title( $title ),
					'post_content' => (string) wp_json_encode( $definition ),
				)
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			wp_delete_file( $dir['path'] . '/' . $file );
			throw new \RuntimeException( esc_html( $post_id->get_error_message() ) );
		}
		add_post_meta( (int) $post_id, '_wp_font_face_file', $file );
	}

	/**
	 * Content of a font file on the site.
	 *
	 * @param string $path Path.
	 */
	private static function read( string $path ): string {
		return is_readable( $path ) ? (string) self::filesystem()->get_contents( $path ) : '';
	}

	/**
	 * Direct file access: the Font Library, too, writes to uploads directly.
	 */
	private static function filesystem(): \WP_Filesystem_Direct {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		return new \WP_Filesystem_Direct( null );
	}
}
