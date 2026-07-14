<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) exit;

$settings = get_option( 'ccm_settings', array() );

// Only wipe data if the site owner explicitly checked "delete on uninstall"
// in settings — otherwise the consent log survives so it's still available
// if a compliance question comes up after the plugin is removed.
if ( ! empty( $settings['delete_data_on_uninstall'] ) ) {
	global $wpdb;
	$table = $wpdb->prefix . 'ccm_consent_logs';
	$wpdb->query( "DROP TABLE IF EXISTS $table" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	delete_option( 'ccm_settings' );
	delete_option( 'ccm_policy_version' );
}
