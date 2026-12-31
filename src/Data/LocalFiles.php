<?php
/**
 * Reading and writing files on this site through the WordPress Filesystem API.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Data;

defined( 'ABSPATH' ) || exit;

/**
 * One place for file access: theme files, font files, Avada icon sets and
 * the builder's folders in uploads.
 *
 * Writes: WP_Filesystem() asks for FTP credentials when the PHP user does
 * not own the plugin files, a common setup. Uploads are written directly by
 * the web server anyway (core media, the Font Library and the builders), so
 * the filesystem is set up for the folder that is written, with relaxed file
 * ownership, as core does for its own uploads. Only the direct method is
 * used: the paths are local paths, which FTP or SSH would not see the same way.
 *
 * Reads: WP_Filesystem() picks the direct method only after a test write, so
 * reads use the direct class itself. Theme files stay readable where uploads
 * is not writable.
 */
final class LocalFiles {

	/**
	 * Folders WP_Filesystem() could not set up in this request (it writes a
	 * test file each time it chooses the method).
	 *
	 * @var array<string, true>
	 */
	private static array $failed = array();

	/**
	 * The direct filesystem for writing to a folder, or null when WordPress
	 * cannot write there without credentials.
	 *
	 * @param string $folder Folder that is written ('' for the uploads folder).
	 */
	public static function filesystem( string $folder = '' ): ?\WP_Filesystem_Base {
		global $wp_filesystem;
		$is_direct = $wp_filesystem instanceof \WP_Filesystem_Base && 'direct' === $wp_filesystem->method;
		if ( $is_direct ) {
			return $wp_filesystem;
		}
		if ( '' === $folder ) {
			$uploads = wp_upload_dir( null, false );
			$folder  = (string) ( $uploads['basedir'] ?? '' );
		}
		$has_context = '' !== $folder && is_dir( $folder );
		$context     = $has_context ? $folder : '';
		if ( isset( self::$failed[ $context ] ) ) {
			return null;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		// Only the direct method can be used here: no FTP connection is tried.
		$method = get_filesystem_method( array(), $context, true );
		if ( 'direct' !== $method ) {
			self::$failed[ $context ] = true;
			return null;
		}
		$is_ready = WP_Filesystem( false, $has_context ? $context : false, true );
		$is_valid = $is_ready && $wp_filesystem instanceof \WP_Filesystem_Base && 'direct' === $wp_filesystem->method;
		if ( ! $is_valid ) {
			self::$failed[ $context ] = true;
			return null;
		}
		return $wp_filesystem;
	}

	/**
	 * Content of a local file ('' when it is missing or cannot be read).
	 *
	 * @param string $path Absolute path.
	 */
	public static function read( string $path ): string {
		if ( '' === $path || ! is_readable( $path ) ) {
			return '';
		}
		$content = self::reader()->get_contents( $path );
		return is_string( $content ) ? $content : '';
	}

	/**
	 * Direct filesystem for reading: the one WP_Filesystem() set up, else the
	 * direct class, which reads without a test write.
	 */
	private static function reader(): \WP_Filesystem_Base {
		global $wp_filesystem;
		$is_direct = $wp_filesystem instanceof \WP_Filesystem_Base && 'direct' === $wp_filesystem->method;
		if ( $is_direct ) {
			return $wp_filesystem;
		}
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		return new \WP_Filesystem_Direct( null );
	}
}
