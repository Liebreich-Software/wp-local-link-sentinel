<?php
/**
 * Uninstall handler for Liebreich Local Link & Redirect Sentinel.
 *
 * Deletes ONLY tables, options, transients, and scheduled hooks owned by this plugin (`llls_*`).
 * Does NOT delete WordPress posts, pages, media, menus, or WooCommerce orders.
 *
 * @package LiebreichLocalLinkSentinel
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

if ( isset( $wpdb ) && is_object( $wpdb ) && isset( $wpdb->prefix ) ) {
	$llls_table = $wpdb->prefix . 'llls_links';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table cleanup on uninstall.
	$wpdb->query( "DROP TABLE IF EXISTS `{$llls_table}`" );
}

$llls_options = array(
	'llls_version',
	'llls_settings',
	'llls_last_scan_summary',
	'llls_scan_cursor',
	'llls_host_rate_map',
);

foreach ( $llls_options as $llls_opt ) {
	delete_option( $llls_opt );
	delete_site_option( $llls_opt );
}

delete_transient( 'llls_scan_lock' );
delete_site_transient( 'llls_scan_lock' );

if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
	wp_clear_scheduled_hook( 'llls_batch_scan_hook' );
}
