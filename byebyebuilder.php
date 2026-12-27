<?php
/**
 * Plugin Name:       ByeByeBuilder – Builder to Blocks Migrator
 * Description:       Converts Avada and Elementor content into native core blocks, then removes the builder's leftover data.
 * Version:           0.2.0
 * Requires at least: 6.6
 * Requires PHP:      8.1
 * Author:            Dan's Art
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       byebyebuilder-builder-to-blocks-migrator
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

define( 'BYEBYEBUILDER_VERSION', '0.2.0' );
define( 'BYEBYEBUILDER_FILE', __FILE__ );
define( 'BYEBYEBUILDER_DIR', __DIR__ );

require_once __DIR__ . '/src/Autoloader.php';

// Bundled Action Scheduler; it picks the newest copy when several plugins ship one.
$byebyebuilder_action_scheduler = __DIR__ . '/vendor/woocommerce/action-scheduler/action-scheduler.php';
if ( is_readable( $byebyebuilder_action_scheduler ) ) {
	require_once $byebyebuilder_action_scheduler;
}
unset( $byebyebuilder_action_scheduler );

ByeByeBuilder\Autoloader::register( __DIR__ . '/src' );
ByeByeBuilder\Plugin::boot( __FILE__ );
