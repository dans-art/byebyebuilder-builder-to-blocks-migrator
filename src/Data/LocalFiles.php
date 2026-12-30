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
 * WP_Filesystem() asks for FTP credentials when the PHP user does not own
 * the plugin files, a common setup. Uploads are written directly by the web
 * server anyway (core media, the Font Library and the builders), so the
 * filesystem is set up for the uploads folder with relaxed file ownership,
 * as core does for its own uploads. Only the direct method is used: the
 * paths are local paths, which FTP or SSH would not see the same way.
 */
final class LocalFiles {

	/**
	 * Whether the filesystem was set up in this request (WP_Filesystem()
	 * writes a test file each time it chooses the method).
	 *
	 * @var bool
	 */
	private static bool $is_set_up = false;

	/**
	 * The direct filesystem, or null when WordPress cannot write to uploads
	 * without credentials.
	 */
	public static function filesystem(): ?\WP_Filesystem_Base {
		global $wp_filesystem;
		$is_direct = $wp_filesystem instanceof \WP_Filesystem_Base && 'direct' === $wp_filesystem->method;
		if ( $is_direct ) {
			return $wp_filesystem;
		}
		if ( self::$is_set_up ) {
			return null;
		}
		self::$is_set_up = true;
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$uploads     = wp_upload_dir( null, false );
		$context     = (string) ( $uploads['basedir'] ?? '' );
		$has_context = '' !== $context && is_dir( $context );
		$is_ready    = WP_Filesystem( false, $has_context ? $context : false, true );
		$is_valid    = $is_ready && $wp_filesystem instanceof \WP_Filesystem_Base;
		if ( ! $is_valid ) {
			return null;
		}
		return 'direct' === $wp_filesystem->method ? $wp_filesystem : null;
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
		$filesystem = self::filesystem();
		if ( null === $filesystem ) {
			return '';
		}
		$content = $filesystem->get_contents( $path );
		return is_string( $content ) ? $content : '';
	}
}
