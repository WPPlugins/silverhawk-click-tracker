<?php
/**
 * Remove data on uninstall (only if the "Remove all click data" setting is on).
 *
 * @package SilverHawk_Click_Tracker
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove this plugin's table, options and scheduled task from the current site.
 */
function shctr_uninstall_site() {
	global $wpdb;
	wp_clear_scheduled_hook( 'shctr_daily_cleanup' );
	$settings = get_option( 'shctr_settings', array() );
	if ( is_array( $settings ) && isset( $settings['delete_on_uninstall'] ) && ! $settings['delete_on_uninstall'] ) {
		return;
	}
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'shctr_events' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	delete_option( 'shctr_settings' );
	delete_option( 'shctr_db_version' );
}

if ( is_multisite() ) {
	$shctr_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $shctr_site_ids as $shctr_site_id ) {
		switch_to_blog( $shctr_site_id );
		shctr_uninstall_site();
		restore_current_blog();
	}
} else {
	shctr_uninstall_site();
}
