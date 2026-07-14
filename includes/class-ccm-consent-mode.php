<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CCM_Consent_Mode {

	public function __construct() {
		// Priority 1 on wp_head: this MUST run before gtag.js / GTM's
		// container script, wherever those are added (theme header,
		// GTM plugin, page builder, etc.), so Google's own tags respect
		// "denied" from the very first request instead of firing once
		// and then trying to retroactively stop.
		add_action( 'wp_head', array( $this, 'output_default_consent_state' ), 1 );
	}

	public function output_default_consent_state() {
		?>
		<script id="ccm-consent-mode-default">
		window.dataLayer = window.dataLayer || [];
		function gtag(){ dataLayer.push(arguments); }
		gtag('consent', 'default', {
			'ad_storage': 'denied',
			'analytics_storage': 'denied',
			'ad_user_data': 'denied',
			'ad_personalization': 'denied',
			'personalization_storage': 'denied',
			'functionality_storage': 'granted',
			'security_storage': 'granted',
			'wait_for_update': 2000
		});
		</script>
		<?php
	}
}
