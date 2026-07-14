<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Lightweight country detection from CDN/proxy headers — no external API
 * calls, no extra latency. Cloudflare (CF-IPCountry) covers most of your
 * client sites already; a couple of other common headers are checked as
 * fallbacks. Returns null if nothing is available, which is expected for
 * sites not behind a geo-aware proxy — the log just won't have a region
 * for those until phase 2 (a real GeoIP lookup) ships.
 */
class CCM_Geo {

	public static function detect_country_code( $trust_headers = false ) {
		// Only trust a CDN's country header if the admin has explicitly
		// confirmed (Settings > Cookie Consent) that this site actually
		// sits behind one. Otherwise a request straight to the origin
		// could set CF-IPCountry itself and spoof the region.
		if ( ! $trust_headers ) {
			return null;
		}

		$headers = array(
			'HTTP_CF_IPCOUNTRY',            // Cloudflare — auto-added whenever proxying is on.
			'HTTP_CLOUDFRONT_VIEWER_COUNTRY', // AWS CloudFront (needs the header enabled in the distribution).
			'HTTP_X_COUNTRY_CODE',          // Some other CDNs / reverse proxies.
			'HTTP_X_APPENGINE_COUNTRY',     // Google Cloud / App Engine.
			'HTTP_X_GEO_COUNTRY',
			'HTTP_X_SUCURI_COUNTRY',        // Sucuri firewall/CDN.
			'HTTP_X_FASTLY_COUNTRY_CODE',   // Fastly (needs a VCL snippet configured).
		);

		foreach ( $headers as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				$code = strtoupper( sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) );
				// Cloudflare sends "XX" for IPs it can't resolve (e.g. Tor) — skip those.
				if ( preg_match( '/^[A-Z]{2}$/', $code ) && 'XX' !== $code ) {
					return $code;
				}
			}
		}

		return null;
	}
}
