<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Public endpoint the banner posts each consent decision to.
 *
 * It only ever writes one log row about the visitor's own choice and
 * returns nothing but {"success":true}. Defences, in order: payload size
 * cap, strict per-field schema (validated by the REST API before the
 * callback runs), per-IP rate limit, and server-side normalisation of
 * everything that is stored.
 */
class Cocoman_REST_API {

	// Per IP. A real visitor sends one or two, but offices, schools and
	// mobile carriers put many visitors behind one shared address.
	const RATE_LIMIT  = 60;
	const RATE_WINDOW = 600;  // Seconds.
	const MAX_BODY    = 4096; // Bytes; a real request is ~300.

	/** @var Cocoman_REST_API|null */
	protected static $instance = null;

	public static function instance() {
		return self::$instance ? self::$instance : new self();
	}

	public function __construct() {
		if ( null === self::$instance ) {
			self::$instance = $this;
			add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		}
	}

	/** Shared by the current route and the 1.0.x compatibility route. */
	public static function args_schema() {
		return array(
			'consent_uuid'   => array(
				'type'     => 'string',
				'required' => true,
				'pattern'  => '^[a-fA-F0-9]{8}-[a-fA-F0-9]{4}-[a-fA-F0-9]{4}-[a-fA-F0-9]{4}-[a-fA-F0-9]{12}$',
			),
			'categories'     => array(
				'type'                 => 'object',
				'required'             => true,
				'properties'           => array(
					'necessary'   => array( 'type' => 'boolean' ),
					'preferences' => array( 'type' => 'boolean' ),
					'analytics'   => array( 'type' => 'boolean' ),
					'marketing'   => array( 'type' => 'boolean' ),
				),
				'additionalProperties' => false,
			),
			'consent_method' => array(
				'type'     => 'string',
				'required' => true,
				'enum'     => Cocoman_DB::METHODS,
			),
			'policy_version' => array(
				'type'    => 'string',
				'pattern' => '^[0-9]{1,4}\.[0-9]{1,2}$',
			),
			'page_url'       => array(
				'type'      => 'string',
				'maxLength' => 2048,
			),
		);
	}

	public function register_routes() {
		// Intentionally public (permission_callback __return_true): it only
		// records a visitor's own consent choice and never reads data.
		// Nonce-free so it keeps working behind full-page caches, where a
		// cached nonce would go stale.
		register_rest_route(
			'cocoman/v1',
			'/consent',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'log_consent' ),
				'permission_callback' => '__return_true',
				'args'                => self::args_schema(),
			)
		);
	}

	/**
	 * Keeps only scheme, host and path of an address on this site. Query
	 * strings and fragments are dropped — they can carry e-mail addresses,
	 * tokens or tracking IDs that don't belong in a consent log — and
	 * addresses on other sites are discarded.
	 */
	public static function clean_page_url( $url ) {
		$url = esc_url_raw( (string) $url, array( 'http', 'https' ) );
		if ( '' === $url ) {
			return null;
		}
		$parts     = wp_parse_url( $url );
		$home_host = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( empty( $parts['host'] ) || strtolower( $parts['host'] ) !== strtolower( (string) $home_host ) ) {
			return null;
		}
		$clean = strtolower( $parts['scheme'] . '://' . $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' ) . ( isset( $parts['path'] ) ? $parts['path'] : '/' );
		return substr( $clean, 0, 500 );
	}

	/**
	 * The policy version to record. The page reports the version it showed
	 * the visitor, which is kept: a page served from a cache may
	 * legitimately show an older version than the current one. A version
	 * newer than the site has ever published can't be genuine, so it's
	 * replaced by the current version, as is a missing one.
	 */
	public static function clean_policy_version( $submitted ) {
		$current   = Cocoman_Settings::policy_version();
		$submitted = (string) $submitted;
		if ( '' === $submitted || ! preg_match( '/^[0-9]{1,4}\.[0-9]{1,2}$/', $submitted ) ) {
			return $current;
		}
		return (float) $submitted <= (float) $current ? $submitted : $current;
	}

	public function log_consent( WP_REST_Request $request ) {
		if ( strlen( (string) $request->get_body() ) > self::MAX_BODY ) {
			return new WP_Error( 'cocoman_too_large', 'Request too large.', array( 'status' => 413 ) );
		}

		$settings = Cocoman_Settings::get();
		$raw_ip   = Cocoman_Geo::client_ip( $settings['ip_source'] );

		// Cap writes per visitor IP so the endpoint can't be scripted to
		// flood the audit log. A real visitor sends one or two per session.
		if ( $this->is_rate_limited( $raw_ip ) ) {
			return new WP_Error( 'cocoman_rate_limited', 'Too many requests.', array( 'status' => 429 ) );
		}

		// Region comes from this request's own headers — never from the
		// payload — and only if the admin enabled it.
		$region = Cocoman_Geo::detect_country_code( ! empty( $settings['region_detection'] ) );

		$submitted  = (array) $request->get_param( 'categories' );
		$categories = array();
		foreach ( Cocoman_Settings::category_keys() as $cat ) {
			$categories[ $cat ] = ! empty( $submitted[ $cat ] ) && Cocoman_Settings::is_visible( $cat, $settings );
		}
		$categories['necessary'] = true; // Never optional.

		$policy_version = self::clean_policy_version( $request->get_param( 'policy_version' ) );
		$user_agent    = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 255 ) : null;

		Cocoman_DB::insert_log(
			array(
				'consent_uuid'   => strtolower( (string) $request->get_param( 'consent_uuid' ) ),
				'ip_hash'        => Cocoman_Geo::hash_anonymized_ip( $raw_ip ),
				'region'         => $region,
				'categories'     => $categories,
				'policy_version' => $policy_version,
				'consent_method' => (string) $request->get_param( 'consent_method' ),
				'user_agent'     => $user_agent,
				'page_url'       => self::clean_page_url( $request->get_param( 'page_url' ) ),
			)
		);

		return rest_ensure_response( array( 'success' => true ) );
	}

	/**
	 * Fixed window per IPv4 address or IPv6 /64 network (see
	 * Cocoman_Geo::rate_limit_subject()), stored in a transient keyed by a
	 * hash of it. The limit and window are filterable for very busy sites.
	 */
	protected function is_rate_limited( $ip ) {
		$limit  = (int) apply_filters( 'cocoman_rate_limit', self::RATE_LIMIT );
		$window = max( 60, (int) apply_filters( 'cocoman_rate_window', self::RATE_WINDOW ) );
		$key    = 'cocoman_rl_' . md5( Cocoman_Geo::rate_limit_subject( $ip ) );
		$bucket = get_transient( $key );

		if ( ! is_array( $bucket ) || empty( $bucket['start'] ) || ( time() - (int) $bucket['start'] ) >= $window ) {
			$bucket = array(
				'start' => time(),
				'count' => 0,
			);
		}
		if ( $bucket['count'] >= $limit ) {
			return true;
		}

		++$bucket['count'];
		set_transient( $key, $bucket, $window - ( time() - (int) $bucket['start'] ) + 1 );
		return false;
	}
}
