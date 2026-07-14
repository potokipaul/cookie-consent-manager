<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CCM_REST_API {

	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes() {
		// permission_callback is intentionally public: this only ever
		// records a visitor's own consent choice, never reads or changes
		// anything privileged. Keeping it nonce-free also avoids the
		// classic "cached nonce goes stale" bug on sites running a
		// full-page cache plugin.
		register_rest_route(
			'ccm/v1',
			'/consent',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'log_consent' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public function log_consent( WP_REST_Request $request ) {
		$consent_uuid   = sanitize_text_field( (string) $request->get_param( 'consent_uuid' ) );
		$categories_raw = $request->get_param( 'categories' );
		$method         = sanitize_text_field( (string) $request->get_param( 'consent_method' ) );
		$policy_version = substr( sanitize_text_field( (string) $request->get_param( 'policy_version' ) ), 0, 20 );
		$page_url       = substr( esc_url_raw( (string) $request->get_param( 'page_url' ) ), 0, 500 );

		if ( ! preg_match( '/^[a-f0-9-]{36}$/i', $consent_uuid ) ) {
			return new WP_Error( 'ccm_invalid_uuid', 'Invalid consent id.', array( 'status' => 400 ) );
		}

		$settings      = get_option( 'ccm_settings', array() );
		$trust_headers = ! empty( $settings['trust_proxy_headers'] );
		$raw_ip        = $this->get_client_ip( $trust_headers );

		// Cap writes per IP: this endpoint has to stay public (it logs
		// anonymous visitors), so nothing else stops it being scripted and
		// flooded. A real visitor fires this once or twice per session;
		// 20 in 10 minutes is generous headroom and still shuts down abuse.
		if ( $this->is_rate_limited( $raw_ip ) ) {
			return new WP_Error( 'ccm_rate_limited', 'Too many requests.', array( 'status' => 429 ) );
		}

		// Region is detected from this request's own headers (only if the
		// admin has confirmed the site actually sits behind a geo-aware
		// CDN) — never trusted from the client payload, so it can't be
		// spoofed by editing the JS.
		$region = CCM_Geo::detect_country_code( $trust_headers );

		$allowed_categories = array( 'necessary', 'preferences', 'analytics', 'marketing' );
		$categories = array();
		if ( is_array( $categories_raw ) ) {
			foreach ( $allowed_categories as $cat ) {
				$categories[ $cat ] = ! empty( $categories_raw[ $cat ] );
			}
		}
		$categories['necessary'] = true; // Never optional.

		$ip_hash = $this->hash_anonymized_ip( $raw_ip );

		CCM_DB::insert_log( array(
			'consent_uuid'   => $consent_uuid,
			'ip_hash'        => $ip_hash,
			'region'         => $region,
			'categories'     => $categories,
			'policy_version' => $policy_version ? $policy_version : get_option( CCM_POLICY_VERSION_OPTION, '1.0' ),
			'consent_method' => in_array( $method, array( 'accept_all', 'reject_all', 'custom' ), true ) ? $method : 'custom',
			'user_agent'     => isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 255 ) : null,
			'page_url'       => $page_url ? $page_url : null,
		) );

		return rest_ensure_response( array( 'success' => true ) );
	}

	/**
	 * Simple sliding-window cap using a transient, keyed off the request's
	 * own IP (not the anonymized/hashed one — that's shared across a whole
	 * /24 and would throttle everyone behind the same NAT together). The
	 * raw IP only ever lives in this short-lived transient, never in the
	 * permanent log.
	 */
	protected function is_rate_limited( $ip ) {
		$key   = 'ccm_rl_' . md5( $ip );
		$count = (int) get_transient( $key );

		if ( $count >= 20 ) {
			return true;
		}

		set_transient( $key, $count + 1, 10 * MINUTE_IN_SECONDS );
		return false;
	}

	protected function get_client_ip( $trust_headers = false ) {
		// Only look at CDN/proxy headers if the admin has explicitly
		// confirmed this site sits behind one (Settings > Cookie Consent).
		// Trusting them unconditionally lets anyone hitting the origin
		// directly spoof X-Forwarded-For / CF-Connecting-IP themselves.
		if ( $trust_headers ) {
			foreach ( array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR' ) as $key ) {
				if ( ! empty( $_SERVER[ $key ] ) ) {
					$ip = trim( explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) )[0] );
					if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
						return $ip;
					}
				}
			}
		}

		if ( ! empty( $_SERVER['REMOTE_ADDR'] ) && filter_var( $_SERVER['REMOTE_ADDR'], FILTER_VALIDATE_IP ) ) {
			return sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}

		return '0.0.0.0';
	}

	/**
	 * Anonymize (zero the last IPv4 octet / last 64 bits of IPv6) BEFORE
	 * hashing with the site's own salt. The result proves a consent event
	 * happened from a distinct visitor without storing anything that can
	 * be reversed back into a real IP address.
	 */
	protected function hash_anonymized_ip( $ip ) {
		if ( strpos( $ip, '.' ) !== false ) {
			$parts    = explode( '.', $ip );
			$parts[3] = '0';
			$anon     = implode( '.', $parts );
		} elseif ( strpos( $ip, ':' ) !== false ) {
			$parts = explode( ':', $ip );
			$anon  = implode( ':', array_slice( $parts, 0, 4 ) ) . '::';
		} else {
			$anon = $ip;
		}

		return hash( 'sha256', $anon . wp_salt( 'auth' ) );
	}
}
