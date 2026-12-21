<?php
/**
 * Minimal WordPress stand-ins so the plugin's pure logic (HTML scanning,
 * IP handling, URL/version cleaning, engine loading) can be tested without
 * a WordPress install. Only what the tested code paths call is stubbed.
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'COCOMAN_VERSION', 'test' );
define( 'COCOMAN_PLUGIN_FILE', dirname( __DIR__ ) . '/cookie-consent-manager.php' );
define( 'COCOMAN_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'COCOMAN_PLUGIN_URL', 'https://example.test/wp-content/plugins/cookie-consent-manager/' );
define( 'COCOMAN_POLICY_VERSION_OPTION', 'cocoman_policy_version' );

$GLOBALS['cocoman_test_options'] = array();
$GLOBALS['cocoman_test_filters'] = array();

function __( $s ) { return $s; }
function is_admin() { return false; }
function wp_doing_ajax() { return false; }
function wp_doing_cron() { return false; }
function did_action() { return 0; }
function add_action() {}
function add_shortcode() {}
function add_filter( $hook, $callback ) { $GLOBALS['cocoman_test_filters'][ $hook ][] = $callback; }
function apply_filters( $hook, $value ) {
	foreach ( isset( $GLOBALS['cocoman_test_filters'][ $hook ] ) ? $GLOBALS['cocoman_test_filters'][ $hook ] : array() as $cb ) {
		$value = $cb( $value );
	}
	return $value;
}
function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['cocoman_test_options'] ) ? $GLOBALS['cocoman_test_options'][ $name ] : $default;
}
function update_option( $name, $value ) { $GLOBALS['cocoman_test_options'][ $name ] = $value; return true; }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function wp_unslash( $v ) { return is_string( $v ) ? stripslashes( $v ) : $v; }
function sanitize_text_field( $s ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $s ) ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_hex_color( $c ) { return preg_match( '/^#([A-Fa-f0-9]{3}){1,2}$/', (string) $c ) ? $c : null; }
function absint( $n ) { return abs( (int) $n ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
// Simplified: keeps allowed tags, drops attributes other than href. Enough for idempotency tests.
function wp_kses( $html, $allowed ) {
	$html = strip_tags( (string) $html, '<' . implode( '><', array_keys( $allowed ) ) . '>' );
	return preg_replace_callback( '/<(\w+)([^>]*)>/', function ( $m ) {
		return preg_match( '/\shref="(https?:[^"]*)"/', $m[2], $h ) ? '<' . $m[1] . ' href="' . $h[1] . '">' : '<' . $m[1] . '>';
	}, $html );
}
function trailingslashit( $s ) { return rtrim( $s, '/\\' ) . '/'; }
function wp_salt() { return 'test-salt'; }
function home_url() { return 'https://example.test'; }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function esc_url_raw( $url, $protocols = array( 'http', 'https' ) ) {
	$url    = trim( (string) $url );
	$scheme = parse_url( $url, PHP_URL_SCHEME );
	return ( $scheme && in_array( strtolower( $scheme ), $protocols, true ) ) ? $url : '';
}

require_once COCOMAN_PLUGIN_DIR . 'includes/class-cocoman-settings.php';
require_once COCOMAN_PLUGIN_DIR . 'includes/class-cocoman-html.php';
require_once COCOMAN_PLUGIN_DIR . 'includes/class-cocoman-db.php';
require_once COCOMAN_PLUGIN_DIR . 'includes/class-cocoman-geo.php';
require_once COCOMAN_PLUGIN_DIR . 'includes/class-cocoman-script-blocker.php';
require_once COCOMAN_PLUGIN_DIR . 'includes/class-cocoman-rest-api.php';
require_once COCOMAN_PLUGIN_DIR . 'includes/class-cocoman-frontend.php';
require_once COCOMAN_PLUGIN_DIR . 'includes/class-cocoman-admin.php';
