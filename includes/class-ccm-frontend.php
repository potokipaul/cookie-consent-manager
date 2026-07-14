<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CCM_Frontend {

	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_banner' ) );
	}

	public function enqueue_banner() {
		if ( is_admin() ) return;

		wp_enqueue_script(
			'ccm-banner',
			CCM_PLUGIN_URL . 'assets/js/ccm-banner.js',
			array(),
			CCM_VERSION,
			true
		);

		$settings = get_option( 'ccm_settings', array() );

		$categories = array();
		foreach ( array( 'necessary', 'preferences', 'analytics', 'marketing' ) as $cat ) {
			$categories[ $cat ] = array(
				'label'   => $settings['categories'][ $cat ]['label'] ?? ucfirst( $cat ),
				'enabled' => 'necessary' === $cat ? true : ! empty( $settings['categories'][ $cat ]['enabled'] ),
			);
		}

		wp_localize_script( 'ccm-banner', 'ccmSettings', array(
			'restUrl'       => esc_url_raw( rest_url( 'ccm/v1/consent' ) ),
			'policyVersion' => get_option( CCM_POLICY_VERSION_OPTION, '1.0' ),
			'categories'    => $categories,
			'texts'         => array(
				'banner'    => $settings['banner_text'] ?? '',
				'accept'    => $settings['accept_label'] ?? 'Accept All',
				'reject'    => $settings['reject_label'] ?? 'Reject Non-Essential',
				'customize' => $settings['customize_label'] ?? 'Customize',
				'save'      => $settings['save_label'] ?? 'Save Preferences',
			),
			'style'         => array(
				'position' => $settings['position'] ?? 'bottom',
				'bg'       => $settings['bg_color'] ?? '#111111',
				'text'     => $settings['text_color'] ?? '#f5f5f5',
				'accent'   => $settings['accent_color'] ?? '#12CB96',
			),
			'legalLinks'    => $this->resolve_legal_links( $settings ),
		) );
	}

	/**
	 * Turns the admin's page-picker / custom-URL choices into a plain list
	 * of {label,url}. Only links that actually resolve to a URL are
	 * included — the banner just loops over whatever it's given, so an
	 * unset link is never rendered rather than rendered empty/broken.
	 */
	protected function resolve_legal_links( $settings ) {
		$keys = array(
			'privacy'    => __( 'Privacy Policy', 'cookie-consent-manager' ),
			'terms'      => __( 'Terms of Service', 'cookie-consent-manager' ),
			'disclaimer' => __( 'Disclaimer', 'cookie-consent-manager' ),
		);

		$resolved = array();

		foreach ( $keys as $key => $default_label ) {
			$entry = $settings['legal_links'][ $key ] ?? array();
			$url   = '';

			if ( ! empty( $entry['url'] ) ) {
				$url = $entry['url'];
			} elseif ( ! empty( $entry['page_id'] ) ) {
				$permalink = get_permalink( (int) $entry['page_id'] );
				if ( $permalink ) {
					$url = $permalink;
				}
			} elseif ( 'privacy' === $key ) {
				// Fall back to WordPress's own Settings > Privacy page if the
				// admin hasn't explicitly picked one here.
				$core_privacy_id = (int) get_option( 'wp_page_for_privacy_policy' );
				if ( $core_privacy_id ) {
					$permalink = get_permalink( $core_privacy_id );
					if ( $permalink ) {
						$url = $permalink;
					}
				}
			}

			if ( $url ) {
				$resolved[] = array(
					'label' => ! empty( $entry['label'] ) ? $entry['label'] : $default_label,
					'url'   => esc_url_raw( $url ),
				);
			}
		}

		return $resolved;
	}
}
