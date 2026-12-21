<?php
/** Settings form sanitising (Cocoman_Admin::sanitize_settings). */

function cocoman_admin() {
	return ( new ReflectionClass( 'Cocoman_Admin' ) )->newInstanceWithoutConstructor();
}

/** What the settings form posts, with some non-default values. */
function cocoman_form_post() {
	return array(
		'banner_text'        => 'Hi <a href="https://example.test/p">policy</a><img src=x>',
		'accept_label'       => 'OK',
		'reject_label'       => 'No',
		'customize_label'    => 'Choose',
		'save_label'         => 'Save',
		'categories'         => array(
			'necessary'   => array( 'label' => 'Needed', 'description' => 'Always' ),
			'preferences' => array( 'label' => 'Prefs', 'description' => 'P' ),
			'analytics'   => array( 'label' => 'Stats', 'description' => 'S', 'enabled' => '1' ),
			'marketing'   => array( 'label' => 'Ads', 'description' => 'A', 'enabled' => '1' ),
		),
		'position'           => 'bottom-right',
		'content_width'      => 'contained',
		'bg_color'           => '#222222',
		'text_color'         => '#eeeeee',
		'accent_color'       => '#ff6600',
		'consent_expiry_days' => '180',
		'floating_button'    => '1',
		'floating_position'  => 'right',
		'auto_block'         => '1',
		'pattern_values'     => array( 'google-analytics.com', 'connect.facebook.net', '' ),
		'pattern_categories' => array( 'analytics', 'marketing', 'analytics' ),
		'iframe_values'      => array( 'youtube.com' ),
		'iframe_categories'  => array( 'marketing' ),
		'script_handles'     => array( 'my-pixel', 'Other.Handle' ),
		'script_categories'  => array( 'marketing', 'analytics' ),
		'cookie_cleanup'     => array( 'preferences' => '', 'analytics' => "_ga\n_ga_*\n_hj*", 'marketing' => '_fbp, _fbc' ),
		'ip_source'          => 'cloudflare',
		'log_retention_months' => '12',
		'legal_links'        => array(
			'privacy'    => array( 'page_id' => '0', 'url' => 'https://example.test/privacy', 'label' => 'Privacy' ),
			'terms'      => array( 'page_id' => '3', 'url' => '', 'label' => '' ),
			'disclaimer' => array( 'page_id' => '0', 'url' => 'javascript:alert(1)', 'label' => 'D' ),
		),
	);
}

test( 'sanitising a form post keeps every list', function () {
	$clean = cocoman_admin()->sanitize_settings( cocoman_form_post() );
	same( 2, count( $clean['auto_patterns'] ), 'empty row dropped' );
	same( array( 'my-pixel' => 'marketing', 'Other.Handle' => 'analytics' ), $clean['script_map'] );
	same( array( '_ga', '_ga_*', '_hj*' ), $clean['cookie_cleanup']['analytics'] );
	same( array( '_fbp', '_fbc' ), $clean['cookie_cleanup']['marketing'] );
	same( false, $clean['categories']['preferences']['enabled'] );
	same( true, $clean['categories']['marketing']['enabled'] );
	same( '', $clean['legal_links']['disclaimer']['url'], 'javascript: link dropped' );
	lacks( '<img', $clean['banner_text'] );
} );

// Regression: when the option doesn't exist yet, WordPress sanitizes the
// already-sanitized value a second time. That used to empty every list.
test( 'sanitising twice gives the same result', function () {
	$admin = cocoman_admin();
	$once  = $admin->sanitize_settings( cocoman_form_post() );
	$twice = $admin->sanitize_settings( $once );
	same( $once, $twice );
} );

test( 'sanitising the defaults twice keeps them', function () {
	$admin    = cocoman_admin();
	$defaults = Cocoman_Settings::defaults();
	$again    = $admin->sanitize_settings( $defaults );
	same( $defaults['auto_patterns'], $again['auto_patterns'] );
	same( $defaults['iframe_patterns'], $again['iframe_patterns'] );
	same( $defaults['cookie_cleanup'], $again['cookie_cleanup'] );
	same( $defaults['auto_block'], $again['auto_block'] );
	same( $defaults['floating_button'], $again['floating_button'] );
	same( $defaults['categories'], $again['categories'] );
} );

test( 'unticked boxes stay off through a second pass', function () {
	$post = cocoman_form_post();
	unset( $post['auto_block'], $post['floating_button'], $post['categories']['marketing']['enabled'] );
	$admin = cocoman_admin();
	$twice = $admin->sanitize_settings( $admin->sanitize_settings( $post ) );
	same( false, $twice['auto_block'] );
	same( false, $twice['floating_button'] );
	same( false, $twice['categories']['marketing']['enabled'] );
} );

test( 'visitor-facing changes bump the policy version, upgrades do not', function () {
	$old = Cocoman_Settings::defaults();
	$new = $old;
	$new['banner_text'] = 'Different text';

	update_option( COCOMAN_POLICY_VERSION_OPTION, '1.3' );
	Cocoman_Settings::$migrating = true;
	Cocoman_Settings::on_update( $old, $new );
	Cocoman_Settings::$migrating = false;
	same( '1.3', Cocoman_Settings::policy_version(), 'no bump while migrating' );

	Cocoman_Settings::on_update( $old, $new );
	same( '1.4', Cocoman_Settings::policy_version(), 'admin edit bumps' );

	$patterns_only = $old;
	$patterns_only['auto_patterns'][] = array( 'pattern' => 'x.example', 'category' => 'analytics' );
	Cocoman_Settings::on_update( $old, $patterns_only );
	same( '1.4', Cocoman_Settings::policy_version(), 'pattern edits never bump' );
} );
