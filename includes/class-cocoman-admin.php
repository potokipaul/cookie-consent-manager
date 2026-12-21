<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class Cocoman_Admin {

	const SETTINGS_SLUG = 'cocoman-settings';
	const LOG_SLUG      = 'cocoman-consent-log';
	const PER_PAGE      = 20;

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		// Not admin_init: WordPress rejects the unknown options-general.php
		// page right after building the menu, before admin_init runs.
		add_action( 'admin_menu', array( $this, 'redirect_legacy_urls' ), PHP_INT_MAX );
		add_action( 'admin_init', array( $this, 'maybe_export_csv' ) );
		add_action( 'admin_post_cocoman_reprompt', array( $this, 'handle_reprompt' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( COCOMAN_PLUGIN_FILE ), array( $this, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( $this, 'row_meta' ), 10, 4 );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
		add_action( 'admin_init', array( $this, 'add_privacy_policy_content' ) );
	}

	public static function page_url( $slug, $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . $slug ) );
	}

	protected function is_our_page() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		return in_array( $page, array( self::SETTINGS_SLUG, self::LOG_SLUG ), true ) ? $page : '';
	}

	/* ---------------------------------------------------------------
	 * Menu
	 * ------------------------------------------------------------- */

	protected function menu_icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" fill-rule="evenodd" d="M10 1.5a8.5 8.5 0 1 0 8.5 8.5.75.75 0 0 0-.86-.74 3 3 0 0 1-3.4-3.4.75.75 0 0 0-.74-.86 3 3 0 0 1-3-3 .75.75 0 0 0-.5-.5ZM7 7.25a1.25 1.25 0 1 0 0-2.5 1.25 1.25 0 0 0 0 2.5Zm-1 5a1.25 1.25 0 1 0 0-2.5 1.25 1.25 0 0 0 0 2.5Zm5 3.25a1.25 1.25 0 1 0 0-2.5 1.25 1.25 0 0 0 0 2.5Zm3.5-3a1 1 0 1 0 0-2 1 1 0 0 0 0 2ZM10 11a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	public function add_menu() {
		add_menu_page(
			__( 'Cookie Consent', 'cookie-consent-manager' ),
			__( 'Cookie Consent', 'cookie-consent-manager' ),
			'manage_options',
			self::SETTINGS_SLUG,
			array( $this, 'render_settings_page' ),
			$this->menu_icon(),
			81
		);
		add_submenu_page(
			self::SETTINGS_SLUG,
			__( 'Cookie Consent Manager by Paul Potoki', 'cookie-consent-manager' ),
			__( 'Settings', 'cookie-consent-manager' ),
			'manage_options',
			self::SETTINGS_SLUG,
			array( $this, 'render_settings_page' )
		);
		add_submenu_page(
			self::SETTINGS_SLUG,
			__( 'Consent Log', 'cookie-consent-manager' ),
			__( 'Consent Log', 'cookie-consent-manager' ),
			'manage_options',
			self::LOG_SLUG,
			array( $this, 'render_log_page' )
		);
	}

	/** 0.1.x lived under Settings → Cookie Consent; keep old bookmarks working. */
	public function redirect_legacy_urls() {
		global $pagenow;
		if ( 'options-general.php' !== $pagenow ) {
			return;
		}
		$page = $this->is_our_page();
		if ( ! $page ) {
			return;
		}
		$args = array_map( 'sanitize_text_field', wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification
		unset( $args['page'] );
		wp_safe_redirect( self::page_url( $page, $args ) );
		exit;
	}

	public function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( self::page_url( self::SETTINGS_SLUG ) ) . '">' . esc_html__( 'Settings', 'cookie-consent-manager' ) . '</a>',
			'<a href="' . esc_url( self::page_url( self::LOG_SLUG ) ) . '">' . esc_html__( 'Consent Log', 'cookie-consent-manager' ) . '</a>'
		);
		return $links;
	}

	/**
	 * Open the "Visit plugin site" link (built by core from the Plugin URI
	 * header, without a target) in a new tab.
	 */
	public function row_meta( $meta, $file, $data = array(), $status = '' ) {
		if ( plugin_basename( COCOMAN_PLUGIN_FILE ) !== $file || empty( $data['PluginURI'] ) ) {
			return $meta;
		}
		$href = 'href="' . esc_url( $data['PluginURI'] ) . '"';
		foreach ( $meta as $i => $link ) {
			if ( false !== strpos( $link, $href ) && false === strpos( $link, 'target=' ) ) {
				$meta[ $i ] = str_replace( $href, $href . ' target="_blank" rel="noopener noreferrer"', $link );
			}
		}
		return $meta;
	}

	/**
	 * Suggested text for Settings → Privacy → Policy Guide, describing
	 * exactly what this plugin stores.
	 */
	public function add_privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$content  = '<p class="privacy-policy-tutorial">' . esc_html__( 'Cookie Consent Manager stores each visitor’s cookie choice so it can be respected and, if required, proven. Adapt the text below to your site.', 'cookie-consent-manager' ) . '</p>';
		$content .= '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'cookie-consent-manager' ) . '</strong> ';
		$content .= esc_html__( 'When you choose which cookies to allow, we store your choice in a cookie named “cocoman_consent” in your browser for up to 12 months (by default 3 months). We also keep a record of the choice on our server to demonstrate consent: a random consent ID, the date and time, the categories you allowed, the page address (without any query string), your browser’s user-agent string, the country your request came from where our hosting provider supplies it, and a one-way hash of your partially anonymised IP address. The full IP address is never stored. You can change or withdraw your choice at any time using the cookie settings button or link on our site.', 'cookie-consent-manager' ) . '</p>';

		wp_add_privacy_policy_content( __( 'Cookie Consent Manager by Paul Potoki', 'cookie-consent-manager' ), wp_kses_post( wpautop( $content, false ) ) );
	}

	public function body_class( $classes ) {
		return $this->is_our_page() ? $classes . ' cocoman-admin-page' : $classes;
	}

	/* ---------------------------------------------------------------
	 * Assets
	 * ------------------------------------------------------------- */

	public function enqueue_admin_assets() {
		$page = $this->is_our_page();
		if ( ! $page ) {
			return;
		}

		wp_enqueue_style( 'cocoman-admin', COCOMAN_PLUGIN_URL . 'assets/css/cocoman-admin.css', array(), COCOMAN_VERSION );

		$deps = array( 'jquery' );
		if ( self::SETTINGS_SLUG === $page ) {
			wp_enqueue_style( 'wp-color-picker' );
			// The live preview reuses the real banner renderer.
			wp_register_script( 'cocoman-banner-preview', COCOMAN_PLUGIN_URL . 'assets/js/cocoman-banner.js', array(), COCOMAN_VERSION, true );
			$deps = array( 'jquery', 'wp-color-picker', 'cocoman-banner-preview' );
		}
		wp_enqueue_script( 'cocoman-admin', COCOMAN_PLUGIN_URL . 'assets/js/cocoman-admin.js', $deps, COCOMAN_VERSION, true );

		$data = array(
			'page'      => $page,
			// WordPress strips settings-updated from the address bar before
			// our script runs, so pass it through explicitly.
			'justSaved' => isset( $_GET['settings-updated'] ) && 'true' === $_GET['settings-updated'], // phpcs:ignore WordPress.Security.NonceVerification
			'strings' => array(
				'confirmReprompt' => __( 'Ask every visitor for consent again? Existing choices will no longer count.', 'cookie-consent-manager' ),
				'confirmDefaults' => __( 'Replace this list with the built-in defaults?', 'cookie-consent-manager' ),
				'unsaved'         => __( 'You have unsaved changes', 'cookie-consent-manager' ),
				'saved'           => __( 'All changes saved', 'cookie-consent-manager' ),
				'copied'          => __( 'Copied', 'cookie-consent-manager' ),
			),
		);

		if ( self::SETTINGS_SLUG === $page ) {
			$data['previewConfig'] = Cocoman_Frontend::get_config();
			$data['defaults']      = array(
				'auto_patterns'   => Cocoman_Settings::default_script_patterns(),
				'iframe_patterns' => Cocoman_Settings::default_iframe_patterns(),
				'cookie_cleanup'  => Cocoman_Settings::default_cookie_cleanup(),
			);
		}

		wp_localize_script( 'cocoman-admin', 'cocomanAdmin', $data );
	}

	/* ---------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------- */

	public function register_settings() {
		register_setting(
			'cocoman_settings_group',
			Cocoman_Settings::OPTION,
			array( 'sanitize_callback' => array( $this, 'sanitize_settings' ) )
		);
	}

	protected function pattern_rows( $values, $cats, $allowed ) {
		$rows = array();
		foreach ( (array) $values as $i => $pattern ) {
			$pattern = substr( trim( sanitize_text_field( (string) $pattern ) ), 0, 200 );
			$cat     = sanitize_key( isset( $cats[ $i ] ) ? (string) $cats[ $i ] : '' );
			if ( '' !== $pattern && in_array( $cat, $allowed, true ) ) {
				$rows[] = array( 'pattern' => $pattern, 'category' => $cat );
			}
		}
		return $rows;
	}

	protected function cookie_lines( $text ) {
		$out = array();
		foreach ( preg_split( '/[\r\n,]+/', (string) $text ) as $line ) {
			$line = preg_replace( '/[^A-Za-z0-9_\-\.\*]/', '', trim( $line ) );
			if ( '' !== $line && '*' !== $line && 'cocoman_consent' !== $line ) {
				$out[] = $line;
			}
		}
		return array_slice( array_values( array_unique( $out ) ), 0, 100 );
	}

	/**
	 * The whole settings form is posted together (tabs are client-side),
	 * so every field is present and unchecked boxes really mean "off".
	 */
	public function sanitize_settings( $input ) {
		$existing = Cocoman_Settings::get();
		if ( ! is_array( $input ) ) {
			return $existing;
		}
		// WordPress can run this callback a second time on the result of
		// the first (when the option doesn't exist yet, update_option()
		// hands over to add_option(), which sanitizes again). Stored data
		// uses different keys from the form, so convert it back to the
		// form's shape; otherwise every pattern, mapping and clean-up list
		// would be silently emptied.
		if ( isset( $input['auto_patterns'] ) && ! isset( $input['pattern_values'] ) ) {
			$input = self::stored_to_form( $input );
		}

		$defaults = Cocoman_Settings::defaults();
		$optional = Cocoman_Settings::optional_keys();
		$clean    = $existing;

		$clean['banner_text'] = Cocoman_Settings::kses_banner( isset( $input['banner_text'] ) ? $input['banner_text'] : $existing['banner_text'] );
		if ( '' === trim( wp_strip_all_tags( $clean['banner_text'] ) ) ) {
			$clean['banner_text'] = $defaults['banner_text'];
		}
		foreach ( array( 'accept_label', 'reject_label', 'customize_label', 'save_label' ) as $key ) {
			$value         = isset( $input[ $key ] ) ? sanitize_text_field( $input[ $key ] ) : '';
			$clean[ $key ] = '' !== $value ? $value : $defaults[ $key ];
		}

		foreach ( Cocoman_Settings::category_keys() as $cat ) {
			$raw   = isset( $input['categories'][ $cat ] ) && is_array( $input['categories'][ $cat ] ) ? $input['categories'][ $cat ] : array();
			$label = isset( $raw['label'] ) ? sanitize_text_field( $raw['label'] ) : '';
			$desc  = isset( $raw['description'] ) ? sanitize_textarea_field( $raw['description'] ) : '';
			$clean['categories'][ $cat ] = array(
				'label'       => '' !== $label ? $label : $defaults['categories'][ $cat ]['label'],
				'description' => '' !== $desc ? $desc : $defaults['categories'][ $cat ]['description'],
				'enabled'     => 'necessary' === $cat ? true : ! empty( $raw['enabled'] ),
			);
		}

		$clean['content_width'] = isset( $input['content_width'] ) && 'contained' === $input['content_width'] ? 'contained' : 'full';
		$clean['position']     = isset( $input['position'] ) && in_array( $input['position'], array( 'bottom', 'top', 'bottom-left', 'bottom-right' ), true ) ? $input['position'] : $existing['position'];
		foreach ( array( 'bg_color', 'text_color', 'accent_color' ) as $key ) {
			$color         = sanitize_hex_color( isset( $input[ $key ] ) ? $input[ $key ] : '' );
			$clean[ $key ] = $color ? $color : $existing[ $key ];
		}

		$expiry                       = isset( $input['consent_expiry_days'] ) ? (int) $input['consent_expiry_days'] : 90;
		$clean['consent_expiry_days'] = array_key_exists( $expiry, Cocoman_Settings::expiry_choices() ) ? $expiry : 90;
		$clean['floating_button']     = ! empty( $input['floating_button'] );
		$clean['floating_position']   = isset( $input['floating_position'] ) && 'right' === $input['floating_position'] ? 'right' : 'left';

		$clean['auto_block']      = ! empty( $input['auto_block'] );
		$clean['auto_patterns']   = $this->pattern_rows( isset( $input['pattern_values'] ) ? $input['pattern_values'] : array(), isset( $input['pattern_categories'] ) ? $input['pattern_categories'] : array(), $optional );
		$clean['iframe_block']    = ! empty( $input['iframe_block'] );
		$clean['iframe_patterns'] = $this->pattern_rows( isset( $input['iframe_values'] ) ? $input['iframe_values'] : array(), isset( $input['iframe_categories'] ) ? $input['iframe_categories'] : array(), $optional );

		$map = array();
		if ( ! empty( $input['script_handles'] ) && is_array( $input['script_handles'] ) ) {
			foreach ( $input['script_handles'] as $i => $handle ) {
				// Handles are case-sensitive and may contain dots, so keep
				// them as typed (sanitize_key() would lowercase them).
				$handle = substr( preg_replace( '/[^A-Za-z0-9_\-\.]/', '', (string) $handle ), 0, 100 );
				$cat    = sanitize_key( isset( $input['script_categories'][ $i ] ) ? $input['script_categories'][ $i ] : '' );
				if ( $handle && in_array( $cat, $optional, true ) ) {
					$map[ $handle ] = $cat;
				}
			}
		}
		$clean['script_map'] = $map;

		$cleanup = array();
		foreach ( $optional as $cat ) {
			$cleanup[ $cat ] = $this->cookie_lines( isset( $input['cookie_cleanup'][ $cat ] ) ? $input['cookie_cleanup'][ $cat ] : '' );
		}
		$clean['cookie_cleanup'] = $cleanup;

		$clean['ip_source']                = isset( $input['ip_source'] ) && in_array( $input['ip_source'], array( 'remote', 'cloudflare', 'proxy' ), true ) ? $input['ip_source'] : 'remote';
		$clean['region_detection']         = ! empty( $input['region_detection'] );
		$retention                         = isset( $input['log_retention_months'] ) ? (int) $input['log_retention_months'] : 0;
		$clean['log_retention_months']     = array_key_exists( $retention, Cocoman_Settings::retention_choices() ) ? $retention : 0;
		$clean['delete_data_on_uninstall'] = ! empty( $input['delete_data_on_uninstall'] );

		foreach ( Cocoman_Settings::default_legal_links() as $key => $default ) {
			$raw   = isset( $input['legal_links'][ $key ] ) && is_array( $input['legal_links'][ $key ] ) ? $input['legal_links'][ $key ] : array();
			$label = isset( $raw['label'] ) ? sanitize_text_field( $raw['label'] ) : '';
			$clean['legal_links'][ $key ] = array(
				'page_id' => isset( $raw['page_id'] ) ? absint( $raw['page_id'] ) : 0,
				'url'     => isset( $raw['url'] ) ? esc_url_raw( trim( $raw['url'] ), array( 'http', 'https' ) ) : '',
				'label'   => '' !== $label ? $label : $default['label'],
			);
		}

		unset( $clean['trust_proxy_headers'] );

		// Policy-version bumps happen in Cocoman_Settings::on_update(), which
		// runs exactly once per save (this callback can run twice).
		return $clean;
	}

	/**
	 * Stored settings → the shape the settings form posts, so they can go
	 * through sanitize_settings() again with the same result.
	 */
	public static function stored_to_form( array $stored ) {
		$form  = $stored;
		$lists = array(
			'auto_patterns'   => array( 'pattern_values', 'pattern_categories' ),
			'iframe_patterns' => array( 'iframe_values', 'iframe_categories' ),
		);
		foreach ( $lists as $key => $names ) {
			$form[ $names[0] ] = array();
			$form[ $names[1] ] = array();
			foreach ( (array) ( isset( $stored[ $key ] ) ? $stored[ $key ] : array() ) as $row ) {
				$form[ $names[0] ][] = isset( $row['pattern'] ) ? $row['pattern'] : '';
				$form[ $names[1] ][] = isset( $row['category'] ) ? $row['category'] : '';
			}
			unset( $form[ $key ] );
		}

		$map                       = isset( $stored['script_map'] ) ? (array) $stored['script_map'] : array();
		$form['script_handles']    = array_keys( $map );
		$form['script_categories'] = array_values( $map );
		unset( $form['script_map'] );

		$form['cookie_cleanup'] = array();
		foreach ( Cocoman_Settings::optional_keys() as $cat ) {
			$names                          = isset( $stored['cookie_cleanup'][ $cat ] ) ? $stored['cookie_cleanup'][ $cat ] : array();
			$form['cookie_cleanup'][ $cat ] = is_array( $names ) ? implode( "\n", $names ) : (string) $names;
		}

		// Checkboxes: the form only posts ticked ones.
		foreach ( array( 'floating_button', 'auto_block', 'iframe_block', 'region_detection', 'delete_data_on_uninstall' ) as $flag ) {
			if ( empty( $stored[ $flag ] ) ) {
				unset( $form[ $flag ] );
			}
		}
		foreach ( Cocoman_Settings::optional_keys() as $cat ) {
			if ( empty( $stored['categories'][ $cat ]['enabled'] ) ) {
				unset( $form['categories'][ $cat ]['enabled'] );
			}
		}
		return $form;
	}

	public function handle_reprompt() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'cookie-consent-manager' ) );
		}
		check_admin_referer( 'cocoman_reprompt' );
		Cocoman_Settings::bump_policy_version();
		wp_safe_redirect( self::page_url( self::SETTINGS_SLUG, array( 'cocoman_notice' => 'reprompted', 'cocoman_tab' => 'general' ) ) );
		exit;
	}

	/* ---------------------------------------------------------------
	 * Pages
	 * ------------------------------------------------------------- */

	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings   = Cocoman_Settings::get();
		$conflicts  = Cocoman_Settings::hidden_category_conflicts( $settings );
		$cf_status  = Cocoman_Geo::cloudflare_status();
		$active_tab = isset( $_GET['cocoman_tab'] ) ? sanitize_key( wp_unslash( $_GET['cocoman_tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification
		include COCOMAN_PLUGIN_DIR . 'includes/views/settings-page.php';
	}

	public function render_log_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$filters  = $this->get_log_filters_from_request();
		$paged    = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification
		$logs     = Cocoman_DB::get_logs( array_merge( $filters, array( 'per_page' => self::PER_PAGE, 'page' => $paged ) ) );
		$total    = Cocoman_DB::count_logs( $filters );
		$stats    = Cocoman_DB::get_stats();
		$settings = Cocoman_Settings::get();
		$cf_status = Cocoman_Geo::cloudflare_status();
		$per_page = self::PER_PAGE;

		include COCOMAN_PLUGIN_DIR . 'includes/views/log-page.php';
	}

	public function get_log_filters_from_request() {
		// phpcs:disable WordPress.Security.NonceVerification
		$get = function ( $key ) {
			return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
		};
		$filters = array(
			'method' => sanitize_key( $get( 'cocoman_method' ) ),
			'region' => strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', $get( 'cocoman_region' ) ), 0, 2 ) ),
			'from'   => $get( 'cocoman_from' ),
			'to'     => $get( 'cocoman_to' ),
			'search' => $get( 'cocoman_search' ),
		);
		// phpcs:enable
		foreach ( array( 'from', 'to' ) as $key ) {
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $filters[ $key ] ) ) {
				$filters[ $key ] = '';
			}
		}
		return $filters;
	}

	/**
	 * Streams a CSV of every log matching the current filters — what you'd
	 * hand to an auditor. Runs on admin_init (before any output) and
	 * streams in batches, so large logs don't exhaust memory.
	 */
	public function maybe_export_csv() {
		// phpcs:ignore WordPress.Security.NonceVerification
		if ( self::LOG_SLUG !== $this->is_our_page() || empty( $_GET['cocoman_export'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'cocoman_export_csv' );

		$filters = $this->get_log_filters_from_request();

		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="consent-log-' . gmdate( 'Y-m-d' ) . '.csv"' );

		// Streaming straight to the response; WP_Filesystem doesn't apply to php://output.
		// phpcs:disable WordPress.WP.AlternativeFunctions
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // UTF-8 BOM so Excel reads accents correctly.
		// Explicit separator/enclosure/escape: PHP 8.4 deprecates relying on the default escape character.
		fputcsv( $out, array( 'Date (UTC)', 'Consent ID', 'Region', 'Categories Accepted', 'Method', 'Policy Version', 'Page URL', 'IP Hash', 'User Agent' ), ',', '"', '' );

		$before = 0;
		do {
			$batch = Cocoman_DB::get_logs_batch( $filters, $before, 1000 );
			foreach ( $batch as $log ) {
				$cats     = json_decode( $log->categories, true );
				$cats_str = is_array( $cats ) ? implode( '; ', array_keys( array_filter( $cats ) ) ) : '';
				fputcsv( $out, array_map( array( $this, 'csv_safe' ), array(
					Cocoman_DB::row_utc( $log ),
					$log->consent_uuid,
					$log->region,
					$cats_str,
					$log->consent_method,
					$log->policy_version,
					$log->page_url,
					$log->ip_hash,
					$log->user_agent,
				) ), ',', '"', '' );
				$before = (int) $log->id;
			}
			flush();
		} while ( count( $batch ) === 1000 );

		fclose( $out );
		// phpcs:enable
		exit;
	}

	/**
	 * Neutralises CSV/formula injection (CWE-1236). page_url, user_agent
	 * and policy_version come from the public endpoint, so a visitor
	 * controls them; a cell starting with = + - @ tab or CR would run as
	 * a formula in Excel/Sheets.
	 */
	protected function csv_safe( $value ) {
		$value = (string) $value;
		if ( '' !== $value && false !== strpos( "=+-@\t\r", $value[0] ) ) {
			return "'" . $value;
		}
		return $value;
	}
}
