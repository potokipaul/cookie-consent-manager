<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Activation, upgrades (including from 0.1.x), multisite and the daily
 * maintenance job.
 */
class Cocoman_Install {

	const DB_VERSION_OPTION = 'cocoman_db_version';
	const CRON_HOOK         = 'cocoman_daily_maintenance';

	public static function register_hooks() {
		// Upgrades run on init (not plugins_loaded) because settings
		// defaults are translated strings.
		add_action( 'init', array( __CLASS__, 'maybe_upgrade' ), 5 );
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_maintenance' ) );
		add_action( 'wp_initialize_site', array( __CLASS__, 'on_new_site' ), 200 );
	}

	public static function activate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
				switch_to_blog( $site_id );
				self::install();
				restore_current_blog();
			}
			return;
		}
		self::install();
	}

	public static function deactivate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
				switch_to_blog( $site_id );
				wp_clear_scheduled_hook( self::CRON_HOOK );
				restore_current_blog();
			}
			return;
		}
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * New sites created on a network where this plugin is network-active
	 * get their own log table and settings.
	 */
	public static function on_new_site( $site ) {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! is_plugin_active_for_network( plugin_basename( COCOMAN_PLUGIN_FILE ) ) ) {
			return;
		}
		switch_to_blog( $site->blog_id );
		self::install();
		restore_current_blog();
	}

	public static function maybe_upgrade() {
		$version = (string) get_option( self::DB_VERSION_OPTION );
		if ( 'migration-incomplete' === $version && get_transient( 'cocoman_migration_wait' ) ) {
			return;
		}
		if ( $version !== COCOMAN_DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Idempotent: safe on fresh installs, re-activation and upgrades.
	 */
	public static function install() {
		$migrated = self::migrate_legacy_prefix();

		Cocoman_DB::create_table();

		// Rewriting the stored settings here is never a change visitors
		// must re-approve, so the policy version is left alone.
		Cocoman_Settings::$migrating = true;
		try {
			$stored = get_option( Cocoman_Settings::OPTION );
			if ( false === $stored ) {
				add_option( Cocoman_Settings::OPTION, Cocoman_Settings::defaults() );
			} else {
				update_option( Cocoman_Settings::OPTION, self::migrate_settings( (array) $stored ) );
			}
		} finally {
			Cocoman_Settings::$migrating = false;
		}
		Cocoman_Settings::flush();

		if ( false === get_option( COCOMAN_POLICY_VERSION_OPTION ) ) {
			add_option( COCOMAN_POLICY_VERSION_OPTION, '1.0' );
		}

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}

		if ( 'migration-incomplete' !== get_option( self::DB_VERSION_OPTION ) ) {
			update_option( self::DB_VERSION_OPTION, COCOMAN_DB_VERSION );
		}

		if ( $migrated ) {
			Cocoman_Compat::after_prefix_migration();
		}
	}

	/**
	 * Exact-name check. The LIKE pattern is deliberately not escaped
	 * (some database drivers mishandle "\_"); any wildcard match is
	 * filtered out by comparing the returned names exactly.
	 */
	protected static function table_exists( $table ) {
		global $wpdb;
		$found = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return in_array( $table, (array) $found, true );
	}

	/**
	 * 1.0.x and earlier used the short "ccm" prefix. Moves everything to
	 * the "cocoman" names once, keeping every setting, log entry and the
	 * current policy version (so visitors' existing choices still count).
	 *
	 * @return bool True if anything was migrated.
	 */
	protected static function migrate_legacy_prefix() {
		global $wpdb;
		$did = false;

		$old_settings = get_option( 'ccm_settings', null );
		if ( null !== $old_settings ) {
			if ( false === get_option( Cocoman_Settings::OPTION ) ) {
				add_option( Cocoman_Settings::OPTION, $old_settings );
			}
			delete_option( 'ccm_settings' );
			$did = true;
		}

		$old_version = get_option( 'ccm_policy_version', null );
		if ( null !== $old_version ) {
			if ( false === get_option( COCOMAN_POLICY_VERSION_OPTION ) ) {
				add_option( COCOMAN_POLICY_VERSION_OPTION, (string) $old_version );
			}
			delete_option( 'ccm_policy_version' );
			$did = true;
		}
		delete_option( 'ccm_db_version' );

		// Table names come from $wpdb->prefix and fixed strings only.
		$old_table = $wpdb->prefix . 'ccm_consent_logs';
		$new_table = Cocoman_DB::table_name();
		if ( self::table_exists( $old_table ) ) {
			// Copy inside the database (portable across MySQL, MariaDB and
			// drop-in drivers), and only drop the old table once every row
			// is confirmed to be in the new one. If anything is off, the old
			// table is kept and the copy is retried on the next upgrade run.
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			Cocoman_DB::create_table();
			$cols      = 'consent_uuid, created_at, created_at_utc, ip_hash, region, categories, policy_version, consent_method, user_agent, page_url';
			$old_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$old_table`" );
			$before    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$new_table`" );
			$wpdb->query( "INSERT INTO `$new_table` ( $cols ) SELECT $cols FROM `$old_table` ORDER BY id ASC" );
			$after = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$new_table`" );
			if ( $after - $before === $old_count ) {
				$wpdb->query( "DROP TABLE IF EXISTS `$old_table`" );
			} else {
				// Undo the partial copy so a retry can't create duplicates.
				$wpdb->query( $wpdb->prepare( "DELETE FROM `$new_table` WHERE id > %d", (int) $wpdb->get_var( "SELECT MAX(id) FROM `$new_table`" ) - ( $after - $before ) ) );
				update_option( self::DB_VERSION_OPTION, 'migration-incomplete' );
				set_transient( 'cocoman_migration_wait', 1, HOUR_IN_SECONDS ); // Retry at most hourly.
				return $did;
			}
			// phpcs:enable
			$did = true;
		}

		if ( wp_next_scheduled( 'ccm_daily_maintenance' ) ) {
			wp_clear_scheduled_hook( 'ccm_daily_maintenance' );
		}

		return $did;
	}

	/**
	 * 0.1.x → 1.0: the single "trust proxy headers" switch is split into
	 * a region-detection switch and an explicit IP source. Everything
	 * else is filled in from defaults without touching existing choices —
	 * in particular, which categories a live site shows is left alone.
	 */
	protected static function migrate_settings( array $stored ) {
		if ( array_key_exists( 'trust_proxy_headers', $stored ) ) {
			$trusted = ! empty( $stored['trust_proxy_headers'] );
			if ( ! isset( $stored['region_detection'] ) ) {
				$stored['region_detection'] = $trusted;
			}
			if ( ! isset( $stored['ip_source'] ) ) {
				$stored['ip_source'] = $trusted ? 'cloudflare' : 'remote';
			}
			unset( $stored['trust_proxy_headers'] );
		}

		// 0.1.x stored hidden categories with enabled=false but never set
		// the key on a fresh option; make the existing state explicit so
		// the new "shown by default" default can't flip it.
		foreach ( Cocoman_Settings::optional_keys() as $key ) {
			if ( isset( $stored['categories'][ $key ] ) && ! array_key_exists( 'enabled', (array) $stored['categories'][ $key ] ) ) {
				$stored['categories'][ $key ]['enabled'] = false;
			}
		}

		$merged = Cocoman_Settings::merge( $stored );

		// 0.1.x had no iframe blocking or cookie clean-up keys at all —
		// merge() already filled them from defaults above.
		return $merged;
	}

	public static function run_maintenance() {
		$settings = Cocoman_Settings::get();
		$months   = (int) $settings['log_retention_months'];
		if ( $months > 0 ) {
			Cocoman_DB::purge_older_than_months( $months );
		}
	}
}
