<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CCM_DB {

	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'ccm_consent_logs';
	}

	public static function create_table() {
		global $wpdb;
		$table_name      = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		// Note: no raw IP, no name/email — just enough to prove what was
		// consented to, when, and under which policy version.
		$sql = "CREATE TABLE $table_name (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			consent_uuid VARCHAR(36) NOT NULL,
			created_at DATETIME NOT NULL,
			ip_hash VARCHAR(64) NOT NULL,
			region VARCHAR(10) DEFAULT NULL,
			categories TEXT NOT NULL,
			policy_version VARCHAR(20) NOT NULL,
			consent_method VARCHAR(20) NOT NULL,
			user_agent VARCHAR(255) DEFAULT NULL,
			page_url VARCHAR(500) DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY consent_uuid (consent_uuid),
			KEY created_at (created_at)
		) $charset_collate;";

		dbDelta( $sql );
	}

	public static function insert_log( array $data ) {
		global $wpdb;
		return $wpdb->insert(
			self::table_name(),
			array(
				'consent_uuid'   => $data['consent_uuid'],
				'created_at'     => current_time( 'mysql' ),
				'ip_hash'        => $data['ip_hash'],
				'region'         => $data['region'],
				'categories'     => wp_json_encode( $data['categories'] ),
				'policy_version' => $data['policy_version'],
				'consent_method' => $data['consent_method'],
				'user_agent'     => $data['user_agent'],
				'page_url'       => $data['page_url'],
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Builds a WHERE clause + matching prepare() params from filter args.
	 * Shared by get_logs(), count_logs() and the CSV export so filtering
	 * behaves identically everywhere.
	 */
	protected static function build_where( $args ) {
		global $wpdb;
		$conditions = array();
		$params     = array();

		if ( ! empty( $args['method'] ) && in_array( $args['method'], array( 'accept_all', 'reject_all', 'custom', 'restored' ), true ) ) {
			$conditions[] = 'consent_method = %s';
			$params[]     = $args['method'];
		}
		if ( ! empty( $args['region'] ) ) {
			$conditions[] = 'region = %s';
			$params[]     = strtoupper( substr( $args['region'], 0, 2 ) );
		}
		if ( ! empty( $args['from'] ) ) {
			$conditions[] = 'created_at >= %s';
			$params[]     = $args['from'] . ' 00:00:00';
		}
		if ( ! empty( $args['to'] ) ) {
			$conditions[] = 'created_at <= %s';
			$params[]     = $args['to'] . ' 23:59:59';
		}
		if ( ! empty( $args['search'] ) ) {
			$conditions[] = 'consent_uuid LIKE %s';
			$params[]     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
		}

		$where = $conditions ? ' WHERE ' . implode( ' AND ', $conditions ) : '';
		return array( $where, $params );
	}

	public static function get_logs( $args = array() ) {
		global $wpdb;
		$table = self::table_name();
		$args  = wp_parse_args( $args, array(
			'per_page' => 20,
			'page'     => 1,
			'method'   => '',
			'region'   => '',
			'from'     => '',
			'to'       => '',
			'search'   => '',
		) );

		list( $where, $params ) = self::build_where( $args );
		$sql = "SELECT * FROM $table" . $where . ' ORDER BY created_at DESC';

		if ( $args['per_page'] > 0 ) {
			$offset    = max( 0, ( $args['page'] - 1 ) * $args['per_page'] );
			$sql      .= ' LIMIT %d OFFSET %d';
			$params[]  = (int) $args['per_page'];
			$params[]  = $offset;
		}

		return $params ? $wpdb->get_results( $wpdb->prepare( $sql, $params ) ) : $wpdb->get_results( $sql );
	}

	public static function count_logs( $args = array() ) {
		global $wpdb;
		$table = self::table_name();
		$args  = wp_parse_args( $args, array( 'method' => '', 'region' => '', 'from' => '', 'to' => '', 'search' => '' ) );

		list( $where, $params ) = self::build_where( $args );
		$sql = "SELECT COUNT(*) FROM $table" . $where;

		return (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $sql, $params ) ) : $wpdb->get_var( $sql ) );
	}

	/**
	 * Summary numbers for the dashboard cards at the top of the log page.
	 */
	public static function get_stats() {
		global $wpdb;
		$table = self::table_name();

		$total      = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table" );
		$by_method  = $wpdb->get_results( "SELECT consent_method, COUNT(*) as cnt FROM $table GROUP BY consent_method", ARRAY_A );
		$oldest     = $wpdb->get_var( "SELECT MIN(created_at) FROM $table" );
		$newest     = $wpdb->get_var( "SELECT MAX(created_at) FROM $table" );
		$with_region = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE region IS NOT NULL AND region != ''" );

		return array(
			'total'       => $total,
			'by_method'   => $by_method,
			'oldest'      => $oldest,
			'newest'      => $newest,
			'with_region' => $with_region,
		);
	}
}
