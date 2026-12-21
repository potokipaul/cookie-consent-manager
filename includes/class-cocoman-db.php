<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Consent log storage.
 *
 * Timestamps: since 1.0 new rows are stored in UTC (created_at_utc = 1).
 * Rows written by 0.1.x were stored in the site's local time and are left
 * exactly as recorded (created_at_utc = 0) — an audit log shouldn't be
 * rewritten. Every read path converts both kinds correctly, using the
 * site's timezone rules for the date of each row (DST-aware).
 */
class Cocoman_DB {

	const METHODS = array( 'accept_all', 'reject_all', 'custom' );

	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'cocoman_consent_logs';
	}

	public static function create_table() {
		global $wpdb;
		$table_name      = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		// No raw IP, no name/email — just enough to prove what was
		// consented to, when, and under which policy version.
		$sql = "CREATE TABLE $table_name (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			consent_uuid VARCHAR(36) NOT NULL,
			created_at DATETIME NOT NULL,
			created_at_utc TINYINT(1) NOT NULL DEFAULT 0,
			ip_hash VARCHAR(64) NOT NULL,
			region VARCHAR(10) DEFAULT NULL,
			categories TEXT NOT NULL,
			policy_version VARCHAR(20) NOT NULL,
			consent_method VARCHAR(20) NOT NULL,
			user_agent VARCHAR(255) DEFAULT NULL,
			page_url VARCHAR(500) DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY consent_uuid (consent_uuid),
			KEY created_at (created_at),
			KEY consent_method (consent_method),
			KEY region (region)
		) $charset_collate;";

		dbDelta( $sql );
	}

	public static function insert_log( array $data ) {
		global $wpdb;
		return $wpdb->insert(
			self::table_name(),
			array(
				'consent_uuid'   => $data['consent_uuid'],
				'created_at'     => gmdate( 'Y-m-d H:i:s' ),
				'created_at_utc' => 1,
				'ip_hash'        => $data['ip_hash'],
				'region'         => $data['region'],
				'categories'     => wp_json_encode( $data['categories'] ),
				'policy_version' => $data['policy_version'],
				'consent_method' => $data['consent_method'],
				'user_agent'     => $data['user_agent'],
				'page_url'       => $data['page_url'],
			),
			array( '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/* ---------------------------------------------------------------
	 * Time helpers
	 * ------------------------------------------------------------- */

	/** A row's timestamp as UTC "Y-m-d H:i:s". */
	public static function row_utc( $row ) {
		if ( ! empty( $row->created_at_utc ) ) {
			return $row->created_at;
		}
		return get_gmt_from_date( $row->created_at );
	}

	/** A row's timestamp formatted in the site's timezone. */
	public static function row_local( $row, $format ) {
		$ts = strtotime( self::row_utc( $row ) . ' UTC' );
		return wp_date( $format, $ts );
	}

	protected static function valid_date( $date ) {
		return is_string( $date ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date );
	}

	/**
	 * A condition for "created_at <op> local-time bound" that works for
	 * both UTC rows and legacy local-time rows.
	 */
	protected static function time_condition( $op, $local_bound, &$params ) {
		$params[] = get_gmt_from_date( $local_bound );
		$params[] = $local_bound;
		return "( ( created_at_utc = 1 AND created_at $op %s ) OR ( created_at_utc = 0 AND created_at $op %s ) )";
	}

	/* ---------------------------------------------------------------
	 * Queries
	 * ------------------------------------------------------------- */

	/**
	 * Builds a WHERE clause + matching prepare() params from filter args.
	 * Shared by the log screen, counts and the CSV export so filtering
	 * behaves identically everywhere. Date filters are in site time.
	 */
	protected static function build_where( $args, $extra = array() ) {
		global $wpdb;
		$conditions = array();
		$params     = array();

		if ( ! empty( $args['method'] ) && in_array( $args['method'], self::METHODS, true ) ) {
			$conditions[] = 'consent_method = %s';
			$params[]     = $args['method'];
		}
		if ( ! empty( $args['region'] ) ) {
			$conditions[] = 'region = %s';
			$params[]     = strtoupper( substr( $args['region'], 0, 2 ) );
		}
		if ( ! empty( $args['from'] ) && self::valid_date( $args['from'] ) ) {
			$conditions[] = self::time_condition( '>=', $args['from'] . ' 00:00:00', $params );
		}
		if ( ! empty( $args['to'] ) && self::valid_date( $args['to'] ) ) {
			$conditions[] = self::time_condition( '<=', $args['to'] . ' 23:59:59', $params );
		}
		if ( ! empty( $args['search'] ) ) {
			$conditions[] = 'consent_uuid LIKE %s';
			$params[]     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
		}
		if ( ! empty( $extra['before_id'] ) ) {
			$conditions[] = 'id < %d';
			$params[]     = (int) $extra['before_id'];
		}

		$where = $conditions ? ' WHERE ' . implode( ' AND ', $conditions ) : '';
		return array( $where, $params );
	}

	protected static function filter_defaults() {
		return array(
			'per_page' => 20,
			'page'     => 1,
			'method'   => '',
			'region'   => '',
			'from'     => '',
			'to'       => '',
			'search'   => '',
		);
	}

	protected static function run( $method, $sql, $params ) {
		global $wpdb;
		if ( $params ) {
			$sql = $wpdb->prepare( $sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		return $wpdb->$method( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public static function get_logs( $args = array() ) {
		$table = self::table_name();
		$args  = wp_parse_args( $args, self::filter_defaults() );

		list( $where, $params ) = self::build_where( $args );
		$sql      = "SELECT * FROM $table" . $where . ' ORDER BY id DESC LIMIT %d OFFSET %d';
		$per_page = max( 1, (int) $args['per_page'] );
		$params[] = $per_page;
		$params[] = max( 0, ( (int) $args['page'] - 1 ) * $per_page );

		return self::run( 'get_results', $sql, $params );
	}

	/**
	 * Keyset-paginated batch for streaming exports: never loads the whole
	 * table into memory, and stays fast deep into large logs.
	 */
	public static function get_logs_batch( $args, $before_id, $limit = 1000 ) {
		$table = self::table_name();
		$args  = wp_parse_args( $args, self::filter_defaults() );

		list( $where, $params ) = self::build_where( $args, array( 'before_id' => $before_id ) );
		$sql      = "SELECT * FROM $table" . $where . ' ORDER BY id DESC LIMIT %d';
		$params[] = (int) $limit;

		return self::run( 'get_results', $sql, $params );
	}

	public static function count_logs( $args = array() ) {
		$table = self::table_name();
		$args  = wp_parse_args( $args, self::filter_defaults() );

		list( $where, $params ) = self::build_where( $args );
		return (int) self::run( 'get_var', "SELECT COUNT(*) FROM $table" . $where, $params );
	}

	/**
	 * Summary numbers for the dashboard cards at the top of the log page.
	 */
	public static function get_stats() {
		global $wpdb;
		$table = self::table_name();

		$total       = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table" ); // phpcs:ignore
		$by_method   = $wpdb->get_results( "SELECT consent_method, COUNT(*) AS cnt FROM $table GROUP BY consent_method", ARRAY_A ); // phpcs:ignore
		$with_region = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE region IS NOT NULL AND region != ''" ); // phpcs:ignore

		// Oldest entry across both timestamp kinds, compared in UTC.
		$oldest_utc   = $wpdb->get_var( "SELECT MIN(created_at) FROM $table WHERE created_at_utc = 1" ); // phpcs:ignore
		$oldest_local = $wpdb->get_var( "SELECT MIN(created_at) FROM $table WHERE created_at_utc = 0" ); // phpcs:ignore
		$candidates   = array();
		if ( $oldest_utc ) {
			$candidates[] = $oldest_utc;
		}
		if ( $oldest_local ) {
			$candidates[] = get_gmt_from_date( $oldest_local );
		}
		$oldest = $candidates ? min( $candidates ) : null;

		$counts = array_fill_keys( self::METHODS, 0 );
		foreach ( (array) $by_method as $row ) {
			if ( isset( $counts[ $row['consent_method'] ] ) ) {
				$counts[ $row['consent_method'] ] = (int) $row['cnt'];
			}
		}

		return array(
			'total'       => $total,
			'by_method'   => $counts,
			'oldest_utc'  => $oldest,
			'with_region' => $with_region,
		);
	}

	/**
	 * Retention clean-up, in bounded batches so a large first purge can't
	 * lock the table or time out the cron request.
	 */
	public static function purge_older_than_months( $months ) {
		global $wpdb;
		$months = (int) $months;
		if ( $months <= 0 ) {
			return 0;
		}
		$table        = self::table_name();
		$cutoff_utc   = gmdate( 'Y-m-d H:i:s', strtotime( '-' . $months . ' months' ) );
		$cutoff_local = get_date_from_gmt( $cutoff_utc );
		$deleted      = 0;

		for ( $i = 0; $i < 50; $i++ ) {
			$rows = (int) $wpdb->query( $wpdb->prepare( // phpcs:ignore
				"DELETE FROM $table WHERE ( created_at_utc = 1 AND created_at < %s ) OR ( created_at_utc = 0 AND created_at < %s ) LIMIT 2000", // phpcs:ignore
				$cutoff_utc,
				$cutoff_local
			) );
			$deleted += $rows;
			if ( $rows < 2000 ) {
				break;
			}
		}
		return $deleted;
	}
}
