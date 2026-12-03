<?php
/**
 * PHPUnit bootstrap: loads the WordPress test site (read-only use).
 *
 * Set BYEBYEBUILDER_WP_LOAD to another wp-load.php to test against a different site.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

$byebyebuilder_wp_load = getenv( 'BYEBYEBUILDER_WP_LOAD' );
if ( false === $byebyebuilder_wp_load || '' === $byebyebuilder_wp_load ) {
	$byebyebuilder_wp_load = dirname( __DIR__, 5 ) . '/wp-load.php';
}
if ( ! is_file( $byebyebuilder_wp_load ) ) {
	fwrite( STDERR, "wp-load.php not found. Set BYEBYEBUILDER_WP_LOAD.\n" );
	exit( 1 );
}

$_SERVER['SERVER_NAME']    = $_SERVER['SERVER_NAME'] ?? 'localhost';
$_SERVER['REQUEST_SCHEME'] = $_SERVER['REQUEST_SCHEME'] ?? 'https';
$_SERVER['HTTP_HOST']      = $_SERVER['HTTP_HOST'] ?? 'localhost';
define( 'WP_USE_THEMES', false );

require $byebyebuilder_wp_load;
require dirname( __DIR__, 2 ) . '/vendor/autoload.php';

if ( ! class_exists( \ByeByeBuilder\Plugin::class ) ) {
	require_once dirname( __DIR__, 2 ) . '/src/Autoloader.php';
	\ByeByeBuilder\Autoloader::register( dirname( __DIR__, 2 ) . '/src' );
}
