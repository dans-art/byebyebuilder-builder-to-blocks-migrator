<?php
/**
 * PSR-4 autoloader for the ByeByeBuilder\ namespace (D54).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * Maps ByeByeBuilder\Foo\Bar to src/Foo/Bar.php.
 */
final class Autoloader {

	private const PREFIX = 'ByeByeBuilder\\';

	/**
	 * Source directory.
	 *
	 * @var string
	 */
	private static string $base_dir = '';

	/**
	 * Registers the autoloader once.
	 *
	 * @param string $base_dir Absolute path of the src directory.
	 */
	public static function register( string $base_dir ): void {
		if ( '' !== self::$base_dir ) {
			return;
		}
		self::$base_dir = rtrim( $base_dir, '/\\' ) . '/';
		spl_autoload_register( array( self::class, 'load' ) );
	}

	/**
	 * Loads one class file.
	 *
	 * @param string $class_name Fully qualified class name.
	 */
	public static function load( string $class_name ): void {
		$is_ours = str_starts_with( $class_name, self::PREFIX );
		if ( ! $is_ours ) {
			return;
		}
		$relative = substr( $class_name, strlen( self::PREFIX ) );
		$file     = self::$base_dir . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
