<?php
/**
 * Plugin Name:       Cookie Consent Manager by Paul Potoki
 * Plugin URI:        https://potokipaul.com/portfolio/cookie-consent-manager/
 * Description:       Cookie consent engine — granular categories, automatic script and embed blocking, consent logging for audits, and Google Consent Mode v2 support.
 * Version:           1.1.2
 * Requires PHP:      7.4
 * Requires at least: 5.8
 * Author:            Paul Potoki
 * Author URI:        https://potokipaul.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cookie-consent-manager
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

define( 'COCOMAN_VERSION', '1.1.2' );
define( 'COCOMAN_DB_VERSION', '3' );
define( 'COCOMAN_PLUGIN_FILE', __FILE__ );
define( 'COCOMAN_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'COCOMAN_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'COCOMAN_POLICY_VERSION_OPTION', 'cocoman_policy_version' );

require_once COCOMAN_PLUGIN_DIR . 'includes/class-cocoman-settings.php';
require_once COCOMAN_PLUGIN_DIR . 'includes/class-cocoman-html.php';
require_once COCOMAN_PLUGIN_DIR . 'includes/class-cocoman-db.php';
require_once COCOMAN_PLUGIN_DIR . 'includes/class-cocoman-geo.php';
require_once COCOMAN_PLUGIN_DIR . 'includes/class-cocoman-install.php';
require_once COCOMAN_PLUGIN_DIR . 'includes/class-cocoman-compat.php';
require_once COCOMAN_PLUGIN_DIR . 'includes/class-cocoman-script-blocker.php';
require_once COCOMAN_PLUGIN_DIR . 'includes/class-cocoman-auto-blocker.php';
require_once COCOMAN_PLUGIN_DIR . 'includes/class-cocoman-rest-api.php';
require_once COCOMAN_PLUGIN_DIR . 'includes/class-cocoman-frontend.php';
require_once COCOMAN_PLUGIN_DIR . 'includes/class-cocoman-admin.php';

register_activation_hook( __FILE__, array( 'Cocoman_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Cocoman_Install', 'deactivate' ) );

/**
 * Boot. Classes only register hooks here; nothing that needs translations
 * runs before `init`.
 */
function cocoman_init() {
	Cocoman_Install::register_hooks();
	Cocoman_Settings::register_hooks();
	Cocoman_Compat::register_hooks();

	new Cocoman_Script_Blocker();
	new Cocoman_Auto_Blocker();
	new Cocoman_REST_API();
	new Cocoman_Frontend();

	if ( is_admin() ) {
		new Cocoman_Admin();
	}
}
add_action( 'plugins_loaded', 'cocoman_init' );

function cocoman_load_textdomain() {
	load_plugin_textdomain( 'cookie-consent-manager', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'init', 'cocoman_load_textdomain', 1 );
