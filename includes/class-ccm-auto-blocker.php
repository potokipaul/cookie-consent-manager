<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Scans the final rendered HTML for known third-party tracker scripts —
 * regardless of whether they came from wp_enqueue_script(), a theme
 * header, a widget, or a page builder — and makes them inert until the
 * matching category is accepted.
 *
 * Limitation (documented in readme.txt): this catches script TAGS present
 * in the server-rendered HTML. It cannot catch sub-tags that a script like
 * a GTM container injects dynamically via its own JS *after* it has been
 * allowed to run. If you block the GTM container tag itself, everything
 * inside it is blocked too, including tags you may have wanted to fire
 * immediately. For most sites the safer combo is: auto-block direct
 * third-party pixels (Meta, ad networks, Hotjar, etc.) with this class,
 * and lean on Consent Mode v2 (CCM_Consent_Mode) to constrain what GTM/GA
 * do even once the container itself has loaded.
 */
class CCM_Auto_Blocker {

	public function __construct() {
		add_action( 'template_redirect', array( $this, 'maybe_start_buffer' ), 0 );
	}

	public function maybe_start_buffer() {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		$settings = get_option( 'ccm_settings', array() );
		if ( empty( $settings['auto_block'] ) ) {
			return;
		}

		ob_start( array( $this, 'filter_html' ) );
	}

	public function filter_html( $html ) {
		$settings = get_option( 'ccm_settings', array() );
		$patterns = ! empty( $settings['auto_patterns'] ) ? $settings['auto_patterns'] : self::default_patterns();

		if ( empty( $patterns ) || false === stripos( $html, '<script' ) ) {
			return $html;
		}

		return preg_replace_callback(
			'/<script\b([^>]*)>(.*?)<\/script>/is',
			function ( $matches ) use ( $patterns ) {
				return $this->maybe_block_tag( $matches[0], $matches[1], $matches[2], $patterns );
			},
			$html
		);
	}

	protected function maybe_block_tag( $full_tag, $attrs, $body, $patterns ) {
		// Already blocked by CCM_Script_Blocker.
		if ( stripos( $attrs, 'data-ccm-category' ) !== false ) {
			return $full_tag;
		}

		$haystack = $attrs . ' ' . $body;

		foreach ( $patterns as $p ) {
			if ( empty( $p['pattern'] ) || empty( $p['category'] ) ) {
				continue;
			}
			if ( stripos( $haystack, $p['pattern'] ) === false ) {
				continue;
			}

			$category   = esc_attr( $p['category'] );
			$new_attrs  = preg_replace( '/\stype=([\'"])[^\'"]*\1/i', '', $attrs );
			$new_attrs  = preg_replace( '/\ssrc=/i', ' data-ccm-src=', $new_attrs );

			return '<script type="text/plain" data-ccm-category="' . $category . '"' . $new_attrs . '>' . $body . '</script>';
		}

		return $full_tag;
	}

	/**
	 * Heuristic starter list of common trackers. Editable from
	 * Settings > Cookie Consent > Automatic Script Blocking.
	 * "Pattern" is matched as a case-insensitive substring against the
	 * script tag's attributes and inline body.
	 */
	public static function default_patterns() {
		return array(
			array( 'pattern' => 'googletagmanager.com/gtag', 'category' => 'analytics' ),
			array( 'pattern' => 'google-analytics.com', 'category' => 'analytics' ),
			array( 'pattern' => 'googletagmanager.com/gtm.js', 'category' => 'analytics' ),
			array( 'pattern' => 'connect.facebook.net', 'category' => 'marketing' ),
			array( 'pattern' => 'doubleclick.net', 'category' => 'marketing' ),
			array( 'pattern' => 'googlesyndication.com', 'category' => 'marketing' ),
			array( 'pattern' => 'googleadservices.com', 'category' => 'marketing' ),
			array( 'pattern' => 'hotjar.com', 'category' => 'analytics' ),
			array( 'pattern' => 'clarity.ms', 'category' => 'analytics' ),
			array( 'pattern' => 'ads-twitter.com', 'category' => 'marketing' ),
			array( 'pattern' => 'snap.licdn.com', 'category' => 'marketing' ),
			array( 'pattern' => 'tiktok.com/i18n/pixel', 'category' => 'marketing' ),
			array( 'pattern' => 'pinterest.com/ct.html', 'category' => 'marketing' ),
		);
	}
}
