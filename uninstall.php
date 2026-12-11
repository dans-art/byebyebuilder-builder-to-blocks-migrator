<?php
/**
 * Uninstall: drops all plugin tables and the option on every site (D57), and
 * removes what the bundled Action Scheduler stored for the plugin (D71).
 * Converted content is never touched.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/src/Autoloader.php';
ByeByeBuilder\Autoloader::register( __DIR__ . '/src' );

if ( is_multisite() ) {
	$byebyebuilder_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $byebyebuilder_site_ids as $byebyebuilder_site_id ) {
		switch_to_blog( (int) $byebyebuilder_site_id );
		ByeByeBuilder\Data\Schema::uninstall();
		ByeByeBuilder\Data\ActionSchedulerData::uninstall();
		restore_current_blog();
	}
} else {
	ByeByeBuilder\Data\Schema::uninstall();
	ByeByeBuilder\Data\ActionSchedulerData::uninstall();
}
