<?php
/** Visitor IP handling (Cocoman_Geo) and consent-log input cleaning (Cocoman_REST_API). */

test( 'CIDR matching for IPv4 and IPv6', function () {
	ok( Cocoman_Geo::ip_in_cidr( '173.245.48.10', '173.245.48.0/20' ) );
	ok( Cocoman_Geo::ip_in_cidr( '173.245.63.255', '173.245.48.0/20' ) );
	ok( ! Cocoman_Geo::ip_in_cidr( '173.245.64.0', '173.245.48.0/20' ) );
	ok( Cocoman_Geo::ip_in_cidr( '2606:4700::1', '2606:4700::/32' ) );
	ok( ! Cocoman_Geo::ip_in_cidr( '2606:4701::1', '2606:4700::/32' ) );
	ok( ! Cocoman_Geo::ip_in_cidr( '2606:4700::1', '173.245.48.0/20' ), 'mixed families never match' );
	ok( ! Cocoman_Geo::ip_in_cidr( 'not-an-ip', '173.245.48.0/20' ) );
	ok( Cocoman_Geo::ip_in_cidr( '10.0.0.5', '10.0.0.5' ), 'bare address = /32' );
} );

test( 'Cloudflare header only trusted from a Cloudflare edge', function () {
	$_SERVER = array( 'REMOTE_ADDR' => '203.0.113.9', 'HTTP_CF_CONNECTING_IP' => '198.51.100.1' );
	same( '203.0.113.9', Cocoman_Geo::client_ip( 'cloudflare' ), 'spoofed header ignored' );

	$_SERVER = array( 'REMOTE_ADDR' => '162.158.1.1', 'HTTP_CF_CONNECTING_IP' => '198.51.100.1' );
	same( '198.51.100.1', Cocoman_Geo::client_ip( 'cloudflare' ) );
	same( '162.158.1.1', Cocoman_Geo::client_ip( 'remote' ), 'direct mode ignores headers' );
} );

test( 'proxy mode uses the rightmost X-Forwarded-For entry', function () {
	$_SERVER = array( 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '1.1.1.1, 198.51.100.7' );
	same( '198.51.100.7', Cocoman_Geo::client_ip( 'proxy' ) );

	$_SERVER = array( 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => 'garbage' );
	same( '10.0.0.1', Cocoman_Geo::client_ip( 'proxy' ) );
} );

test( 'IP hash anonymises before hashing', function () {
	same( Cocoman_Geo::hash_anonymized_ip( '198.51.100.1' ), Cocoman_Geo::hash_anonymized_ip( '198.51.100.254' ), 'same /24' );
	ok( Cocoman_Geo::hash_anonymized_ip( '198.51.100.1' ) !== Cocoman_Geo::hash_anonymized_ip( '198.51.101.1' ) );
	same( Cocoman_Geo::hash_anonymized_ip( '2001:db8:1:2::1' ), Cocoman_Geo::hash_anonymized_ip( '2001:0db8:0001:0002:ffff:0:0:9' ), 'same IPv6 /64, compressed or not' );
	same( 64, strlen( Cocoman_Geo::hash_anonymized_ip( 'bogus' ) ) );
} );

test( 'rate limit groups IPv6 by /64 and IPv4 by address', function () {
	same( Cocoman_Geo::rate_limit_subject( '2001:db8:1:2::1' ), Cocoman_Geo::rate_limit_subject( '2001:db8:1:2:dead:beef:0:9' ), 'rotating inside a /64' );
	ok( Cocoman_Geo::rate_limit_subject( '2001:db8:1:2::1' ) !== Cocoman_Geo::rate_limit_subject( '2001:db8:1:3::1' ), 'different /64' );
	same( '198.51.100.7', Cocoman_Geo::rate_limit_subject( '198.51.100.7' ) );
	ok( Cocoman_Geo::rate_limit_subject( '198.51.100.7' ) !== Cocoman_Geo::rate_limit_subject( '198.51.100.8' ), 'IPv4 not grouped' );
	same( '0.0.0.0', Cocoman_Geo::rate_limit_subject( 'nonsense' ) );
} );

test( 'country header honoured only when enabled', function () {
	$_SERVER = array( 'HTTP_CF_IPCOUNTRY' => 'de' );
	same( null, Cocoman_Geo::detect_country_code( false ) );
	same( 'DE', Cocoman_Geo::detect_country_code( true ) );
	$_SERVER = array( 'HTTP_CF_IPCOUNTRY' => 'XX' );
	same( null, Cocoman_Geo::detect_country_code( true ), 'unknown country' );
} );

test( 'logged page address keeps only the path on this site', function () {
	same( 'https://example.test/contact/', Cocoman_REST_API::clean_page_url( 'https://example.test/contact/?email=a@b.c#token' ) );
	same( 'https://example.test/', Cocoman_REST_API::clean_page_url( 'https://EXAMPLE.test' ) );
	same( null, Cocoman_REST_API::clean_page_url( 'https://evil.test/x' ) );
	same( null, Cocoman_REST_API::clean_page_url( 'javascript:alert(1)' ) );
	same( null, Cocoman_REST_API::clean_page_url( '' ) );
} );

test( 'logged policy version can never be newer than the site\'s', function () {
	update_option( COCOMAN_POLICY_VERSION_OPTION, '1.3' );
	same( '1.3', Cocoman_REST_API::clean_policy_version( '1.3' ) );
	same( '1.1', Cocoman_REST_API::clean_policy_version( '1.1' ), 'older version from a cached page is kept' );
	same( '1.3', Cocoman_REST_API::clean_policy_version( '9.9' ), 'future version replaced' );
	same( '1.3', Cocoman_REST_API::clean_policy_version( '' ) );
	same( '1.3', Cocoman_REST_API::clean_policy_version( null ) );
	same( '1.3', Cocoman_REST_API::clean_policy_version( '1.3; DROP' ) );
} );

test( 'policy version bumps keep one decimal', function () {
	update_option( COCOMAN_POLICY_VERSION_OPTION, '1.9' );
	same( '2.0', Cocoman_Settings::bump_policy_version() );
	same( '2.1', Cocoman_Settings::bump_policy_version() );
} );
