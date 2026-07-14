<?php
/**
 * Plugin Name: Cookie Consent Manager
 * Plugin URI:  https://potokipaul.com
 * Description: Cookie consent engine — granular categories, automatic third-party script blocking, consent logging for audits, and Google Consent Mode v2 support. Built as the core engine of a larger cookie-compliance plugin (banner + logging now; geo-targeting, cookie scanning and auto policy generation planned for later phases).
 * Version:     0.1.1
 * Requires PHP: 7.4
 * Requires at least: 5.8
 * Author:      Paul Potoki
 * Author URI:  https://potokipaul.com
 * License:     GPL v2 or later
 * Text Domain: cookie-consent-manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

define( 'CCM_VERSION', '0.1.1' );
define( 'CCM_PLUGIN_FILE', __FILE__ );
define( 'CCM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CCM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'CCM_POLICY_VERSION_OPTION', 'ccm_policy_version' );

require_once CCM_PLUGIN_DIR . 'includes/class-ccm-db.php';
require_once CCM_PLUGIN_DIR . 'includes/class-ccm-geo.php';
require_once CCM_PLUGIN_DIR . 'includes/class-ccm-consent-mode.php';
require_once CCM_PLUGIN_DIR . 'includes/class-ccm-script-blocker.php';
require_once CCM_PLUGIN_DIR . 'includes/class-ccm-auto-blocker.php';
require_once CCM_PLUGIN_DIR . 'includes/class-ccm-rest-api.php';
require_once CCM_PLUGIN_DIR . 'includes/class-ccm-admin.php';
require_once CCM_PLUGIN_DIR . 'includes/class-ccm-frontend.php';

/**
 * Activation: create the consent log table + seed default options.
 */
function ccm_activate() {
	CCM_DB::create_table();

	$defaults = array(
		'categories' => array(
			'necessary'   => array( 'label' => __( 'Necessary', 'cookie-consent-manager' ) ),
			'preferences' => array( 'label' => __( 'Preferences', 'cookie-consent-manager' ), 'enabled' => false ),
			'analytics'   => array( 'label' => __( 'Analytics', 'cookie-consent-manager' ), 'enabled' => false ),
			'marketing'   => array( 'label' => __( 'Marketing', 'cookie-consent-manager' ), 'enabled' => false ),
		),
		'banner_text'     => __( 'We use cookies to run this site and, with your permission, for analytics and marketing. You can accept all, reject non-essential cookies, or customize your choices.', 'cookie-consent-manager' ),
		'accept_label'    => __( 'Accept All', 'cookie-consent-manager' ),
		'reject_label'    => __( 'Reject Non-Essential', 'cookie-consent-manager' ),
		'customize_label' => __( 'Customize', 'cookie-consent-manager' ),
		'save_label'      => __( 'Save Preferences', 'cookie-consent-manager' ),
		'position'        => 'bottom',
		'bg_color'        => '#111111',
		'text_color'      => '#f5f5f5',
		'accent_color'    => '#12CB96',
		'script_map'      => array(),
		'auto_block'      => true,
		'auto_patterns'   => CCM_Auto_Blocker::default_patterns(),
		'trust_proxy_headers' => false,
		'legal_links'     => array(
			'privacy'    => array( 'page_id' => 0, 'url' => '', 'label' => __( 'Privacy Policy', 'cookie-consent-manager' ) ),
			'terms'      => array( 'page_id' => 0, 'url' => '', 'label' => __( 'Terms of Service', 'cookie-consent-manager' ) ),
			'disclaimer' => array( 'page_id' => 0, 'url' => '', 'label' => __( 'Disclaimer', 'cookie-consent-manager' ) ),
		),
	);

	if ( false === get_option( 'ccm_settings' ) ) {
		add_option( 'ccm_settings', $defaults );
	}

	if ( false === get_option( CCM_POLICY_VERSION_OPTION ) ) {
		add_option( CCM_POLICY_VERSION_OPTION, '1.0' );
	}
}
register_activation_hook( __FILE__, 'ccm_activate' );

/**
 * Init classes.
 */
function ccm_init() {
	new CCM_Consent_Mode();
	new CCM_Script_Blocker();
	new CCM_Auto_Blocker();
	new CCM_REST_API();
	new CCM_Admin();
	new CCM_Frontend();
}
add_action( 'plugins_loaded', 'ccm_init' );
