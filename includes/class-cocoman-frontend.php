<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Front end: prints the consent engine as early as possible in <head>,
 * loads the banner UI in the footer, and provides the
 * [cocoman_manage_cookies] shortcode.
 */
class Cocoman_Frontend {

	/** Attributes that stop common optimisation plugins / Cloudflare Rocket Loader delaying or bundling our scripts. */
	const NO_OPTIMIZE_ATTRS = array(
		'data-cfasync'     => 'false',
		'data-no-optimize' => '1',
		'data-no-defer'    => '1',
		'data-no-minify'   => '1',
		'nowprocket'       => true,
	);

	public function __construct() {
		// Earliest possible: must run before gtag.js / GTM and before any
		// blocked tag appears in the document.
		add_action( 'wp_head', array( $this, 'print_head_engine' ), -1000 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_banner' ) );
		add_filter( 'script_loader_tag', array( $this, 'protect_banner_tag' ), 20, 2 );
		add_shortcode( 'cocoman_manage_cookies', array( $this, 'shortcode_manage_link' ) );
	}

	/**
	 * Whether consent handling should run on this request. Skips admin,
	 * API/cron requests, feeds, AMP and page-builder editor previews.
	 */
	public static function should_run() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return false;
		}
		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
			return false;
		}
		if ( did_action( 'parse_query' ) && ( is_feed() || is_robots() || is_trackback() || ( function_exists( 'is_embed' ) && is_embed() ) ) ) {
			return false;
		}
		if ( function_exists( 'amp_is_request' ) && did_action( 'wp' ) && amp_is_request() ) {
			return false;
		}
		// Page-builder editors and their preview frames.
		foreach ( array( 'elementor-preview', 'fl_builder', 'et_fb', 'ct_builder', 'tve', 'vcv-editable', 'brizy-edit-iframe', 'bricks' ) as $param ) {
			if ( isset( $_GET[ $param ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				return false;
			}
		}
		return (bool) apply_filters( 'cocoman_should_run', true );
	}

	/**
	 * Everything the browser needs, also used by the admin live preview.
	 */
	public static function get_config( $settings = null ) {
		$settings = $settings ? $settings : Cocoman_Settings::get();

		$categories = array();
		foreach ( Cocoman_Settings::category_keys() as $cat ) {
			$categories[ $cat ] = array(
				'label'       => (string) $settings['categories'][ $cat ]['label'],
				'description' => (string) $settings['categories'][ $cat ]['description'],
				'enabled'     => Cocoman_Settings::is_visible( $cat, $settings ),
			);
		}

		return array(
			'restUrl'       => esc_url_raw( rest_url( 'cocoman/v1/consent' ) ),
			'policyVersion' => Cocoman_Settings::policy_version(),
			'expiryDays'    => (int) $settings['consent_expiry_days'],
			'categories'    => $categories,
			'cleanup'       => $settings['cookie_cleanup'],
			'legalLinks'    => self::resolve_legal_links( $settings ),
			'texts'         => array(
				// Re-filtered on output too, in case the stored value predates the stricter rules.
				'banner'            => Cocoman_Settings::kses_banner( (string) $settings['banner_text'] ),
				'accept'            => (string) $settings['accept_label'],
				'reject'            => (string) $settings['reject_label'],
				'customize'         => (string) $settings['customize_label'],
				'save'              => (string) $settings['save_label'],
				'dialogLabel'       => __( 'Cookie consent', 'cookie-consent-manager' ),
				'preferencesTitle'  => __( 'Cookie preferences', 'cookie-consent-manager' ),
				'close'             => __( 'Close', 'cookie-consent-manager' ),
				'alwaysOn'          => __( 'Always on', 'cookie-consent-manager' ),
				'readOur'           => __( 'Read our', 'cookie-consent-manager' ),
				'and'               => __( 'and', 'cookie-consent-manager' ),
				'manage'            => __( 'Cookie settings', 'cookie-consent-manager' ),
				/* translators: 1: provider domain, e.g. youtube.com 2: cookie category name, e.g. Marketing */
				'placeholderText'   => __( 'This content from %1$s is blocked because it may set %2$s cookies.', 'cookie-consent-manager' ),
				'placeholderButton' => __( 'Allow and load', 'cookie-consent-manager' ),
				'placeholderLink'   => __( 'Cookie settings', 'cookie-consent-manager' ),
				'thisProvider'      => __( 'this provider', 'cookie-consent-manager' ),
			),
			'style'         => array(
				'position'         => (string) $settings['position'],
				'contentWidth'     => 'contained' === $settings['content_width'] ? 'contained' : 'full',
				'bg'               => (string) $settings['bg_color'],
				'text'             => (string) $settings['text_color'],
				'accent'           => (string) $settings['accent_color'],
				'floatingButton'   => ! empty( $settings['floating_button'] ),
				'floatingPosition' => 'right' === $settings['floating_position'] ? 'right' : 'left',
			),
		);
	}

	public function print_head_engine() {
		if ( ! self::should_run() ) {
			return;
		}

		$engine = self::engine_source( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG );
		if ( '' === $engine ) {
			return;
		}

		$config = wp_json_encode( self::get_config(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		wp_print_inline_script_tag( 'window.cocomanSettings=' . $config . ';', array_merge( array( 'id' => 'cocoman-config' ), self::NO_OPTIMIZE_ATTRS ) );
		wp_print_inline_script_tag( $engine, array_merge( array( 'id' => 'cocoman-engine' ), self::NO_OPTIMIZE_ATTRS ) );
	}

	/**
	 * The head engine's code, ready to print inline. Uses the minified copy
	 * unless $debug is set, and falls back to the readable source whenever
	 * the minified file is missing, unreadable or empty (e.g. an incomplete
	 * build or upload) — without the engine there is no banner and blocked
	 * scripts could never be restored.
	 */
	public static function engine_source( $debug = false, $dir = null ) {
		$dir        = null !== $dir ? trailingslashit( $dir ) : COCOMAN_PLUGIN_DIR . 'assets/js/';
		$candidates = $debug ? array( 'cocoman-early.js' ) : array( 'cocoman-early.min.js', 'cocoman-early.js' );
		$engine     = '';

		foreach ( $candidates as $name ) {
			$file = $dir . $name;
			if ( is_readable( $file ) ) {
				$engine = trim( (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				if ( '' !== $engine ) {
					break;
				}
			}
		}

		// Belt and braces (the build check already forbids these): the engine
		// is printed inline, so it must never contain a sequence that would
		// end the element early, or script-tag text an HTML optimiser could
		// mistake for a real tag. The replacements mean the same in JS.
		return str_ireplace( array( '</script', '<script', '<!--' ), array( '<\/script', '<\x73cript', '<\!--' ), $engine );
	}

	public function enqueue_banner() {
		if ( ! self::should_run() ) {
			return;
		}
		wp_enqueue_script( 'cocoman-banner', COCOMAN_PLUGIN_URL . 'assets/js/cocoman-banner.js', array(), COCOMAN_VERSION, true );
	}

	public function protect_banner_tag( $tag, $handle ) {
		if ( 'cocoman-banner' !== $handle ) {
			return $tag;
		}
		$attrs = '';
		foreach ( self::NO_OPTIMIZE_ATTRS as $name => $value ) {
			$attrs .= true === $value ? ' ' . $name : ' ' . $name . '="' . esc_attr( $value ) . '"';
		}
		return preg_replace( '/<script\b(?![^>]*\bnowprocket\b)/i', '<script' . $attrs, $tag, 1 );
	}

	/**
	 * [cocoman_manage_cookies label="Cookie settings" class="my-class"]
	 * Outputs a link that reopens the preferences panel. Any link to
	 * "#cocoman-preferences" (e.g. an Elementor menu item) works the same.
	 */
	public function shortcode_manage_link( $atts ) {
		return self::render_manage_link( $atts, 'cocoman_manage_cookies' );
	}

	public static function render_manage_link( $atts, $tag ) {
		$atts  = shortcode_atts(
			array(
				'label' => __( 'Cookie settings', 'cookie-consent-manager' ),
				'class' => '',
			),
			$atts,
			$tag
		);
		$extra = array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', (string) $atts['class'] ) ) );
		$class = implode( ' ', array_merge( array( 'cocoman-manage-link' ), $extra ) );
		return '<a href="#cocoman-preferences" class="' . esc_attr( $class ) . '" data-cocoman-open role="button">' . esc_html( $atts['label'] ) . '</a>';
	}

	/**
	 * Admin page-picker / custom-URL choices → list of {label,url}. Only
	 * links that resolve to a URL are included, so the banner never shows
	 * an empty or broken link.
	 */
	public static function resolve_legal_links( $settings ) {
		$resolved = array();

		foreach ( Cocoman_Settings::default_legal_links() as $key => $default ) {
			$entry = isset( $settings['legal_links'][ $key ] ) ? $settings['legal_links'][ $key ] : array();
			$url   = '';

			if ( ! empty( $entry['url'] ) ) {
				$url = $entry['url'];
			} elseif ( ! empty( $entry['page_id'] ) && 'publish' === get_post_status( (int) $entry['page_id'] ) ) {
				$url = (string) get_permalink( (int) $entry['page_id'] );
			} elseif ( 'privacy' === $key ) {
				// Fall back to WordPress's own Settings → Privacy page.
				$core_privacy_id = (int) get_option( 'wp_page_for_privacy_policy' );
				if ( $core_privacy_id && 'publish' === get_post_status( $core_privacy_id ) ) {
					$url = (string) get_permalink( $core_privacy_id );
				}
			}

			if ( $url ) {
				$resolved[] = array(
					'label' => ! empty( $entry['label'] ) ? (string) $entry['label'] : $default['label'],
					'url'   => esc_url_raw( $url ),
				);
			}
		}

		return $resolved;
	}
}
