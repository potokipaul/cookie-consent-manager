<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * Data is only removed if the site owner ticked "Delete all settings and
 * the consent log" — otherwise the log survives so it's still available if
 * a compliance question comes up after the plugin is gone.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) exit;

function cocoman_uninstall_site() {
	global $wpdb;

	wp_clear_scheduled_hook( 'cocoman_daily_maintenance' );
	wp_clear_scheduled_hook( 'ccm_daily_maintenance' ); // 1.0.x name.
	delete_option( 'cocoman_show_cache_notice' );

	// A site that never ran the 1.1 upgrade still has its settings under the old name.
	$settings = get_option( 'cocoman_settings', get_option( 'ccm_settings', array() ) );
	if ( empty( $settings['delete_data_on_uninstall'] ) ) {
		return;
	}

	// Table names are built from $wpdb->prefix and fixed strings only.
	foreach ( array( 'cocoman_consent_logs', 'ccm_consent_logs' ) as $cocoman_table ) {
		$wpdb->query( 'DROP TABLE IF EXISTS `' . $wpdb->prefix . $cocoman_table . '`' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
	}
	foreach ( array( 'cocoman_settings', 'cocoman_policy_version', 'cocoman_db_version', 'cocoman_migration_error', 'ccm_settings', 'ccm_policy_version', 'ccm_db_version' ) as $cocoman_option ) {
		delete_option( $cocoman_option );
	}
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_cocoman\\_rl\\_%' OR option_name LIKE '\\_transient\\_timeout\\_cocoman\\_rl\\_%' OR option_name LIKE '\\_transient\\_ccm\\_rl\\_%' OR option_name LIKE '\\_transient\\_timeout\\_ccm\\_rl\\_%'" ); // phpcs:ignore
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $cocoman_site_id ) {
		switch_to_blog( $cocoman_site_id );
		cocoman_uninstall_site();
		restore_current_blog();
	}
} else {
	cocoman_uninstall_site();
}
