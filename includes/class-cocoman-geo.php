<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Where a request really came from: the visitor's IP (for rate limiting
 * and the anonymised hash) and, optionally, their country from a CDN
 * header. No external API calls.
 */
class Cocoman_Geo {

	/**
	 * Cloudflare's published edge ranges (cloudflare.com/ips). Used to
	 * confirm a request genuinely came through Cloudflare before trusting
	 * CF-Connecting-IP. Filterable in case Cloudflare adds ranges.
	 */
	public static function cloudflare_ranges() {
		return apply_filters( 'cocoman_cloudflare_ip_ranges', array(
			'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
			'141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
			'197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
			'104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
			'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
			'2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
		) );
	}

	public static function ip_in_cidr( $ip, $cidr ) {
		list( $subnet, $bits ) = array_pad( explode( '/', $cidr, 2 ), 2, null );
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) || ! filter_var( (string) $subnet, FILTER_VALIDATE_IP ) ) {
			return false;
		}
		$ip_bin     = inet_pton( $ip );
		$subnet_bin = inet_pton( $subnet );
		if ( false === $ip_bin || false === $subnet_bin || strlen( $ip_bin ) !== strlen( $subnet_bin ) ) {
			return false;
		}
		$bits      = null === $bits ? strlen( $ip_bin ) * 8 : (int) $bits;
		$full      = intdiv( $bits, 8 );
		$remainder = $bits % 8;

		if ( substr( $ip_bin, 0, $full ) !== substr( $subnet_bin, 0, $full ) ) {
			return false;
		}
		if ( 0 === $remainder ) {
			return true;
		}
		$mask = chr( ( 0xff << ( 8 - $remainder ) ) & 0xff );
		return ( $ip_bin[ $full ] & $mask ) === ( $subnet_bin[ $full ] & $mask );
	}

	public static function is_cloudflare_ip( $ip ) {
		foreach ( self::cloudflare_ranges() as $range ) {
			if ( self::ip_in_cidr( $ip, $range ) ) {
				return true;
			}
		}
		return false;
	}

	protected static function server( $key ) {
		return isset( $_SERVER[ $key ] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) ) : '';
	}

	public static function remote_addr() {
		$ip = self::server( 'REMOTE_ADDR' );
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
	}

	/**
	 * @param string $source remote | cloudflare | proxy (from settings).
	 */
	public static function client_ip( $source ) {
		$remote = self::remote_addr();

		if ( 'cloudflare' === $source ) {
			// Only honour the header when the connection itself is from
			// Cloudflare — otherwise anyone hitting the origin directly
			// could set it and pick their own IP.
			$cf = self::server( 'HTTP_CF_CONNECTING_IP' );
			if ( $cf && filter_var( $cf, FILTER_VALIDATE_IP ) && self::is_cloudflare_ip( $remote ) ) {
				return $cf;
			}
			return $remote;
		}

		if ( 'proxy' === $source ) {
			// Rightmost X-Forwarded-For entry = the address your own proxy
			// saw connecting to it. Leftmost entries are client-supplied
			// and trivially forged.
			$xff = self::server( 'HTTP_X_FORWARDED_FOR' );
			if ( $xff ) {
				$parts = array_values( array_filter( array_map( 'trim', explode( ',', $xff ) ) ) );
				$last  = end( $parts );
				if ( $last && filter_var( $last, FILTER_VALIDATE_IP ) ) {
					return $last;
				}
			}
			return $remote;
		}

		return $remote;
	}

	/**
	 * Diagnostics for the admin: is this site visibly behind Cloudflare,
	 * and does the IP-source setting match?
	 */
	public static function cloudflare_status() {
		$has_header = '' !== self::server( 'HTTP_CF_CONNECTING_IP' );
		return array(
			'header_present' => $has_header,
			'from_cf_edge'   => $has_header && self::is_cloudflare_ip( self::remote_addr() ),
		);
	}

	public static function detect_country_code( $enabled ) {
		// Only trust a CDN's country header if the admin has confirmed
		// the site actually sits behind one.
		if ( ! $enabled ) {
			return null;
		}

		$headers = array(
			'HTTP_CF_IPCOUNTRY',              // Cloudflare.
			'HTTP_CLOUDFRONT_VIEWER_COUNTRY', // AWS CloudFront (header must be enabled).
			'HTTP_X_COUNTRY_CODE',            // Some other CDNs / reverse proxies.
			'HTTP_X_APPENGINE_COUNTRY',       // Google Cloud / App Engine.
			'HTTP_X_GEO_COUNTRY',
			'HTTP_X_SUCURI_COUNTRY',          // Sucuri firewall/CDN.
			'HTTP_X_FASTLY_COUNTRY_CODE',     // Fastly (needs a VCL snippet).
		);

		foreach ( $headers as $key ) {
			$code = strtoupper( self::server( $key ) );
			// Cloudflare sends "XX" for IPs it can't place and "T1" for Tor.
			if ( preg_match( '/^[A-Z]{2}$/', $code ) && 'XX' !== $code ) {
				return $code;
			}
		}

		return null;
	}

	/**
	 * The unit a rate limit applies to. IPv4: the address itself. IPv6:
	 * its /64 network, because one connection is normally given a whole
	 * /64 and could otherwise rotate through billions of addresses to
	 * get past a per-address limit.
	 */
	public static function rate_limit_subject( $ip ) {
		$bin = filter_var( $ip, FILTER_VALIDATE_IP ) ? inet_pton( $ip ) : false;
		if ( false === $bin ) {
			return '0.0.0.0';
		}
		if ( 4 === strlen( $bin ) ) {
			return inet_ntop( $bin );
		}
		return inet_ntop( substr( $bin, 0, 8 ) . str_repeat( "\0", 8 ) ) . '/64';
	}

	/**
	 * Anonymise (zero the last IPv4 octet / last 64 bits of IPv6) BEFORE
	 * hashing with the site's own salt. Nothing stored can be reversed
	 * into a real address.
	 */
	public static function hash_anonymized_ip( $ip ) {
		$bin = filter_var( $ip, FILTER_VALIDATE_IP ) ? inet_pton( $ip ) : false;
		if ( false === $bin ) {
			$anon = '0.0.0.0';
		} elseif ( 4 === strlen( $bin ) ) {
			$anon = inet_ntop( substr( $bin, 0, 3 ) . "\0" );
		} else {
			$anon = inet_ntop( substr( $bin, 0, 8 ) . str_repeat( "\0", 8 ) );
		}
		return hash( 'sha256', $anon . wp_salt( 'auth' ) );
	}
}
