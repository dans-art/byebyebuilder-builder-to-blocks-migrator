<?php
/**
 * Plugin Name:       ByeByeBuilder – Builder to Blocks Migrator
 * Description:       Converts Avada and Elementor content into native core blocks, then removes the builder's leftover data.
 * Version:           0.1.0
 * Requires at least: 6.6
 * Requires PHP:      8.1
 * Author:            Dan's Art
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       byebyebuilder
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

define( 'BYEBYEBUILDER_VERSION', '0.1.0' );
define( 'BYEBYEBUILDER_FILE', __FILE__ );
define( 'BYEBYEBUILDER_DIR', __DIR__ );

require_once __DIR__ . '/src/Autoloader.php';

ByeByeBuilder\Autoloader::register( __DIR__ . '/src' );
ByeByeBuilder\Plugin::boot( __FILE__ );
