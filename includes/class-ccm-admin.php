<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CCM_Admin {

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_init', array( $this, 'maybe_export_csv' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
	}

	public function add_menu() {
		add_options_page(
			__( 'Cookie Consent', 'cookie-consent-manager' ),
			__( 'Cookie Consent', 'cookie-consent-manager' ),
			'manage_options',
			'ccm-settings',
			array( $this, 'render_settings_page' )
		);
		add_submenu_page(
			null,
			__( 'Consent Log', 'cookie-consent-manager' ),
			__( 'Consent Log', 'cookie-consent-manager' ),
			'manage_options',
			'ccm-consent-log',
			array( $this, 'render_log_page' )
		);
	}

	public function enqueue_admin_assets( $hook ) {
		$hook = (string) $hook;
		if ( false === strpos( $hook, 'ccm-settings' ) && false === strpos( $hook, 'ccm-consent-log' ) ) {
			return;
		}

		wp_enqueue_style( 'ccm-admin', CCM_PLUGIN_URL . 'assets/css/ccm-admin.css', array(), CCM_VERSION );

		if ( false !== strpos( $hook, 'ccm-consent-log' ) ) {
			wp_enqueue_script( 'ccm-admin-log', CCM_PLUGIN_URL . 'assets/js/ccm-admin-log.js', array(), CCM_VERSION, true );
		}

		if ( false !== strpos( $hook, 'ccm-settings' ) ) {
			wp_enqueue_style( 'wp-color-picker' );
			wp_enqueue_script( 'wp-color-picker' );
			wp_add_inline_script( 'wp-color-picker', 'jQuery(function($){ $(".ccm-color-field").wpColorPicker(); });' );
		}
	}

	public function register_settings() {
		register_setting( 'ccm_settings_group', 'ccm_settings', array( $this, 'sanitize_settings' ) );
	}

	public function sanitize_settings( $input ) {
		$existing = get_option( 'ccm_settings', array() );
		$clean    = $existing;

		$clean['banner_text']     = wp_kses_post( $input['banner_text'] ?? $existing['banner_text'] );
		$clean['accept_label']    = sanitize_text_field( $input['accept_label'] ?? $existing['accept_label'] );
		$clean['reject_label']    = sanitize_text_field( $input['reject_label'] ?? $existing['reject_label'] );
		$clean['customize_label'] = sanitize_text_field( $input['customize_label'] ?? $existing['customize_label'] );
		$clean['save_label']      = sanitize_text_field( $input['save_label'] ?? $existing['save_label'] );
		$clean['position']        = in_array( $input['position'] ?? '', array( 'bottom', 'top', 'bottom-left', 'bottom-right' ), true ) ? $input['position'] : $existing['position'];
		$clean['bg_color']        = sanitize_hex_color( $input['bg_color'] ?? '' ) ?: $existing['bg_color'];
		$clean['text_color']      = sanitize_hex_color( $input['text_color'] ?? '' ) ?: $existing['text_color'];
		$clean['accent_color']    = sanitize_hex_color( $input['accent_color'] ?? '' ) ?: $existing['accent_color'];
		$clean['auto_block']      = ! empty( $input['auto_block'] );
		$clean['trust_proxy_headers'] = ! empty( $input['trust_proxy_headers'] );
		$clean['delete_data_on_uninstall'] = ! empty( $input['delete_data_on_uninstall'] );

		foreach ( array( 'preferences', 'analytics', 'marketing' ) as $cat ) {
			$clean['categories'][ $cat ]['enabled'] = ! empty( $input['categories'][ $cat ]['enabled'] );
			if ( empty( $clean['categories'][ $cat ]['label'] ) ) {
				$clean['categories'][ $cat ]['label'] = ucfirst( $cat );
			}
		}

		$map = array();
		if ( ! empty( $input['script_handles'] ) ) {
			foreach ( $input['script_handles'] as $i => $handle ) {
				$handle = sanitize_key( $handle );
				$cat    = sanitize_key( $input['script_categories'][ $i ] ?? '' );
				if ( $handle && in_array( $cat, array( 'preferences', 'analytics', 'marketing' ), true ) ) {
					$map[ $handle ] = $cat;
				}
			}
		}
		$clean['script_map'] = $map;

		$patterns = array();
		if ( ! empty( $input['pattern_values'] ) ) {
			foreach ( $input['pattern_values'] as $i => $pattern ) {
				$pattern = sanitize_text_field( $pattern );
				$cat     = sanitize_key( $input['pattern_categories'][ $i ] ?? '' );
				if ( $pattern && in_array( $cat, array( 'analytics', 'marketing', 'preferences' ), true ) ) {
					$patterns[] = array( 'pattern' => $pattern, 'category' => $cat );
				}
			}
		}
		$clean['auto_patterns'] = $patterns ? $patterns : CCM_Auto_Blocker::default_patterns();

		$legal_defaults = array(
			'privacy'    => __( 'Privacy Policy', 'cookie-consent-manager' ),
			'terms'      => __( 'Terms of Service', 'cookie-consent-manager' ),
			'disclaimer' => __( 'Disclaimer', 'cookie-consent-manager' ),
		);
		foreach ( $legal_defaults as $key => $default_label ) {
			$raw   = $input['legal_links'][ $key ] ?? array();
			$label = isset( $raw['label'] ) ? sanitize_text_field( $raw['label'] ) : '';
			$clean['legal_links'][ $key ] = array(
				'page_id' => isset( $raw['page_id'] ) ? (int) $raw['page_id'] : 0,
				'url'     => isset( $raw['url'] ) ? esc_url_raw( trim( $raw['url'] ) ) : '',
				'label'   => '' !== $label ? $label : $default_label,
			);
		}

		// Changing the banner text materially changes what visitors agreed
		// to, so bump the policy version — this invalidates cached consent
		// cookies and forces a re-prompt with the new wording.
		if ( ( $existing['banner_text'] ?? '' ) !== $clean['banner_text'] ) {
			$version = (float) get_option( CCM_POLICY_VERSION_OPTION, '1.0' );
			update_option( CCM_POLICY_VERSION_OPTION, (string) round( $version + 0.1, 1 ) );
		}

		return $clean;
	}

	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) return;
		$settings = get_option( 'ccm_settings', array() );
		include CCM_PLUGIN_DIR . 'includes/views/settings-page.php';
	}

	public function render_log_page() {
		if ( ! current_user_can( 'manage_options' ) ) return;

		$filters = $this->get_log_filters_from_request();
		$page    = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;

		$logs  = CCM_DB::get_logs( array_merge( $filters, array( 'per_page' => 20, 'page' => $page ) ) );
		$total = CCM_DB::count_logs( $filters );
		$stats = CCM_DB::get_stats();

		include CCM_PLUGIN_DIR . 'includes/views/log-page.php';
	}

	protected function get_log_filters_from_request() {
		return array(
			'method' => isset( $_GET['ccm_method'] ) ? sanitize_key( wp_unslash( $_GET['ccm_method'] ) ) : '',
			'region' => isset( $_GET['ccm_region'] ) ? sanitize_text_field( wp_unslash( $_GET['ccm_region'] ) ) : '',
			'from'   => isset( $_GET['ccm_from'] ) ? sanitize_text_field( wp_unslash( $_GET['ccm_from'] ) ) : '',
			'to'     => isset( $_GET['ccm_to'] ) ? sanitize_text_field( wp_unslash( $_GET['ccm_to'] ) ) : '',
			'search' => isset( $_GET['ccm_search'] ) ? sanitize_text_field( wp_unslash( $_GET['ccm_search'] ) ) : '',
		);
	}

	/**
	 * Streams a CSV of every log matching the current filters — the thing
	 * you'd actually hand to a compliance auditor on request. Runs on
	 * admin_init (before any HTML output) so headers can still be set.
	 */
	public function maybe_export_csv() {
		if ( empty( $_GET['page'] ) || 'ccm-consent-log' !== $_GET['page'] || empty( $_GET['ccm_export'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) return;
		check_admin_referer( 'ccm_export_csv' );

		$filters = $this->get_log_filters_from_request();
		$logs    = CCM_DB::get_logs( array_merge( $filters, array( 'per_page' => 0 ) ) );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="consent-log-' . gmdate( 'Y-m-d' ) . '.csv"' );

		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, array( 'Date', 'Consent ID', 'Region', 'Categories Accepted', 'Method', 'Policy Version', 'Page URL', 'IP Hash', 'User Agent' ) );

		foreach ( $logs as $log ) {
			$cats     = json_decode( $log->categories, true );
			$cats_str = $cats ? implode( '; ', array_keys( array_filter( $cats ) ) ) : '';

			fputcsv( $out, array_map( array( $this, 'csv_safe' ), array(
				$log->created_at,
				$log->consent_uuid,
				$log->region,
				$cats_str,
				$log->consent_method,
				$log->policy_version,
				$log->page_url,
				$log->ip_hash,
				$log->user_agent,
			) ) );
		}

		fclose( $out );
		exit;
	}

	/**
	 * Neutralizes CSV/formula injection (CWE-1236). page_url, user_agent
	 * and policy_version all originate from the public REST endpoint —
	 * a visitor fully controls their content. Excel/Sheets treat a cell
	 * starting with =, +, -, or @ as a formula, so anything a visitor
	 * sends could execute in whoever's spreadsheet app opens this export.
	 * Prefixing with a straight quote forces it to be read as plain text.
	 */
	protected function csv_safe( $value ) {
		$value = (string) $value;
		if ( '' !== $value && false !== strpos( "=+-@\t\r", $value[0] ) ) {
			return "'" . $value;
		}
		return $value;
	}
}
