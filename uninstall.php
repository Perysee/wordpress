<?php
/**
 * Deleting the plugin removes what it keeps in WordPress: its settings, the answer of the instance, the API token,
 * the dashboard figures and the daily task, on every site of a network. Nothing is kept in the tables of
 * WooCommerce; events waiting in a shop session expire with it. The statistics stay in Perysee.
 *
 * @package Perysee
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/** Removes the data of the plugin on the current site. */
function perysee_uninstall_site() {
	foreach ( array( 'perysee_settings', 'perysee_integration', 'perysee_api_token', 'perysee_page_check', 'perysee_stats_version', 'perysee_crawl_key', 'perysee_crawls', 'perysee_relay_path' ) as $option ) {
		delete_option( $option );
	}
	delete_transient( 'perysee_dashboard' );
	delete_transient( 'perysee_tracker' );
	wp_clear_scheduled_hook( 'perysee_refresh' );
	wp_clear_scheduled_hook( 'perysee_crawls_send' );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $perysee_site_id ) {
		switch_to_blog( $perysee_site_id );
		perysee_uninstall_site();
		restore_current_blog();
	}
} else {
	perysee_uninstall_site();
}
