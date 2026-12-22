<?php
/**
 * Uninstall: removes the plugin's settings, only when the site owner asked for it
 * (Panel tab: "Delete the settings when the plugin is deleted").
 * Visitors' choices live in their own browsers (localStorage) and cannot be removed from here.
 *
 * @package RM\A11yToolkit
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$rm_a11y_settings = get_option( 'rm_a11y_settings', array() );
if ( empty( $rm_a11y_settings['delete_data_on_uninstall'] ) ) {
	return;
}

global $wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- uninstall cleanup of the plugin's own options.
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'rm\\_a11y\\_%' OR option_name LIKE '\\_transient\\_rm\\_a11y\\_%' OR option_name LIKE '\\_transient\\_timeout\\_rm\\_a11y\\_%'" );
$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE 'rm\\_a11y\\_%'" );
// phpcs:enable

wp_cache_flush();
