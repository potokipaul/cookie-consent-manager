<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Single source of truth for the plugin's settings: defaults, a merged
 * getter that tolerates settings saved by older versions, and the
 * "material change" rule that decides when visitors must be re-asked.
 */
class Cocoman_Settings {

	const OPTION = 'cocoman_settings';

	/** @var array|null Per-request cache of the merged settings. */
	protected static $cache = null;

	public static function register_hooks() {
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'on_update' ), 10, 2 );
		add_action( 'add_option_' . self::OPTION, array( __CLASS__, 'flush' ) );
	}

	public static function flush() {
		self::$cache = null;
	}

	public static function category_keys() {
		return array( 'necessary', 'preferences', 'analytics', 'marketing' );
	}

	public static function optional_keys() {
		return array( 'preferences', 'analytics', 'marketing' );
	}

	public static function expiry_choices() {
		return array(
			30  => __( '1 month', 'cookie-consent-manager' ),
			90  => __( '3 months', 'cookie-consent-manager' ),
			180 => __( '6 months', 'cookie-consent-manager' ),
			365 => __( '12 months', 'cookie-consent-manager' ),
		);
	}

	public static function retention_choices() {
		return array(
			0  => __( 'Keep forever (recommended for audits)', 'cookie-consent-manager' ),
			6  => __( 'Delete entries older than 6 months', 'cookie-consent-manager' ),
			12 => __( 'Delete entries older than 12 months', 'cookie-consent-manager' ),
			24 => __( 'Delete entries older than 24 months', 'cookie-consent-manager' ),
			36 => __( 'Delete entries older than 36 months', 'cookie-consent-manager' ),
		);
	}

	public static function default_categories() {
		return array(
			'necessary'   => array(
				'label'       => __( 'Necessary', 'cookie-consent-manager' ),
				'description' => __( 'Required for the site to work, such as security and remembering this choice. These can’t be turned off.', 'cookie-consent-manager' ),
				'enabled'     => true,
			),
			'preferences' => array(
				'label'       => __( 'Preferences', 'cookie-consent-manager' ),
				'description' => __( 'Remember choices like language or region, and power embedded maps and booking tools.', 'cookie-consent-manager' ),
				'enabled'     => true,
			),
			'analytics'   => array(
				'label'       => __( 'Analytics', 'cookie-consent-manager' ),
				'description' => __( 'Help us understand how visitors use the site so we can improve it.', 'cookie-consent-manager' ),
				'enabled'     => true,
			),
			'marketing'   => array(
				'label'       => __( 'Marketing', 'cookie-consent-manager' ),
				'description' => __( 'Used to show relevant ads, measure campaigns, and load embedded videos and social content.', 'cookie-consent-manager' ),
				'enabled'     => true,
			),
		);
	}

	public static function default_legal_links() {
		return array(
			'privacy'    => array( 'page_id' => 0, 'url' => '', 'label' => __( 'Privacy Policy', 'cookie-consent-manager' ) ),
			'terms'      => array( 'page_id' => 0, 'url' => '', 'label' => __( 'Terms of Service', 'cookie-consent-manager' ) ),
			'disclaimer' => array( 'page_id' => 0, 'url' => '', 'label' => __( 'Disclaimer', 'cookie-consent-manager' ) ),
		);
	}

	/**
	 * Script patterns: matched (case-insensitive substring) against an
	 * external script's src, or an inline script's code.
	 */
	public static function default_script_patterns() {
		return array(
			array( 'pattern' => 'googletagmanager.com/gtag', 'category' => 'analytics' ),
			array( 'pattern' => 'google-analytics.com', 'category' => 'analytics' ),
			array( 'pattern' => 'googletagmanager.com/gtm.js', 'category' => 'analytics' ),
			array( 'pattern' => 'connect.facebook.net', 'category' => 'marketing' ),
			array( 'pattern' => 'doubleclick.net', 'category' => 'marketing' ),
			array( 'pattern' => 'googlesyndication.com', 'category' => 'marketing' ),
			array( 'pattern' => 'googleadservices.com', 'category' => 'marketing' ),
			array( 'pattern' => 'static.hotjar.com', 'category' => 'analytics' ),
			array( 'pattern' => 'clarity.ms', 'category' => 'analytics' ),
			array( 'pattern' => 'ads-twitter.com', 'category' => 'marketing' ),
			array( 'pattern' => 'snap.licdn.com', 'category' => 'marketing' ),
			array( 'pattern' => 'analytics.tiktok.com', 'category' => 'marketing' ),
			array( 'pattern' => 's.pinimg.com/ct', 'category' => 'marketing' ),
			array( 'pattern' => 'bat.bing.com', 'category' => 'marketing' ),
		);
	}

	/**
	 * Embed patterns: matched against an <iframe>'s src (or lazy-load src).
	 */
	public static function default_iframe_patterns() {
		return array(
			array( 'pattern' => 'youtube.com', 'category' => 'marketing' ),
			array( 'pattern' => 'youtube-nocookie.com', 'category' => 'marketing' ),
			array( 'pattern' => 'player.vimeo.com', 'category' => 'marketing' ),
			array( 'pattern' => 'open.spotify.com/embed', 'category' => 'marketing' ),
			array( 'pattern' => 'w.soundcloud.com', 'category' => 'marketing' ),
			array( 'pattern' => 'facebook.com/plugins', 'category' => 'marketing' ),
			array( 'pattern' => 'instagram.com', 'category' => 'marketing' ),
			array( 'pattern' => 'tiktok.com/embed', 'category' => 'marketing' ),
			array( 'pattern' => 'google.com/maps', 'category' => 'preferences' ),
			array( 'pattern' => 'maps.google.', 'category' => 'preferences' ),
			array( 'pattern' => 'calendly.com', 'category' => 'preferences' ),
		);
	}

	/**
	 * First-party cookie names (with * wildcards) deleted from the visitor's
	 * browser when they refuse or withdraw a category.
	 */
	public static function default_cookie_cleanup() {
		return array(
			'preferences' => array(),
			'analytics'   => array( '_ga', '_ga_*', '_gid', '_gat*', '_dc_gtm_*', '_hj*', '_clck', '_clsk', '_pk_*' ),
			'marketing'   => array( '_fbp', '_fbc', '_gcl_*', '_gac_*', '_uetsid', '_uetvid', '_ttp', '_tt_enable_cookie', '_pin_unauth', '_pinterest_*', '_scid', '_rdt_uuid' ),
		);
	}

	/**
	 * The banner message may contain links and basic emphasis only — no
	 * images, forms, iframes, styles or event handlers. Applied when saving
	 * and again when the banner is output.
	 */
	public static function kses_banner( $html ) {
		$allowed = array(
			'a'      => array(
				'href'   => true,
				'title'  => true,
				'target' => true,
				'rel'    => true,
			),
			'strong' => array(),
			'b'      => array(),
			'em'     => array(),
			'i'      => array(),
			'u'      => array(),
			'br'     => array(),
			'span'   => array(),
		);
		return wp_kses( (string) $html, $allowed, array( 'http', 'https', 'mailto', 'tel' ) );
	}

	public static function defaults() {
		return array(
			'categories'               => self::default_categories(),
			'banner_text'              => __( 'We use cookies to run this site and, with your permission, for analytics and marketing. You can accept all, reject non-essential cookies, or choose which ones to allow.', 'cookie-consent-manager' ),
			'accept_label'             => __( 'Accept All', 'cookie-consent-manager' ),
			'reject_label'             => __( 'Reject Non-Essential', 'cookie-consent-manager' ),
			'customize_label'          => __( 'Customize', 'cookie-consent-manager' ),
			'save_label'               => __( 'Save Preferences', 'cookie-consent-manager' ),
			'position'                 => 'bottom',
			'content_width'            => 'full',
			'bg_color'                 => '#111111',
			'text_color'               => '#f5f5f5',
			'accent_color'             => '#12CB96',
			'consent_expiry_days'      => 90,
			'floating_button'          => true,
			'floating_position'        => 'left',
			'script_map'               => array(),
			'auto_block'               => true,
			'auto_patterns'            => self::default_script_patterns(),
			'iframe_block'             => true,
			'iframe_patterns'          => self::default_iframe_patterns(),
			'cookie_cleanup'           => self::default_cookie_cleanup(),
			'ip_source'                => 'remote',
			'region_detection'         => false,
			'log_retention_months'     => 0,
			'delete_data_on_uninstall' => false,
			'legal_links'              => self::default_legal_links(),
		);
	}

	/**
	 * Merge stored settings over defaults. Nested category / legal-link
	 * entries are merged key-by-key so settings saved by older versions
	 * pick up new keys (e.g. descriptions) without losing their values.
	 * List-type settings (patterns, maps) are never merged — an empty
	 * list the admin saved on purpose stays empty.
	 */
	public static function merge( $stored ) {
		$defaults = self::defaults();
		$stored   = is_array( $stored ) ? $stored : array();
		$merged   = array_merge( $defaults, $stored );

		foreach ( array( 'categories', 'legal_links' ) as $group ) {
			$merged[ $group ] = array();
			foreach ( $defaults[ $group ] as $key => $default_entry ) {
				$entry = isset( $stored[ $group ][ $key ] ) && is_array( $stored[ $group ][ $key ] ) ? $stored[ $group ][ $key ] : array();
				// Blank strings fall back to defaults too.
				$entry = array_filter( $entry, function ( $v ) { return '' !== $v && null !== $v; } );
				$merged[ $group ][ $key ] = array_merge( $default_entry, $entry );
			}
		}
		$merged['categories']['necessary']['enabled'] = true;

		$cleanup = is_array( $merged['cookie_cleanup'] ) ? $merged['cookie_cleanup'] : array();
		foreach ( self::optional_keys() as $key ) {
			$cleanup[ $key ] = isset( $cleanup[ $key ] ) && is_array( $cleanup[ $key ] ) ? array_values( $cleanup[ $key ] ) : array();
		}
		$merged['cookie_cleanup'] = $cleanup;

		foreach ( array( 'auto_patterns', 'iframe_patterns', 'script_map' ) as $list ) {
			if ( ! is_array( $merged[ $list ] ) ) {
				$merged[ $list ] = array();
			}
		}

		return $merged;
	}

	public static function get() {
		if ( null === self::$cache ) {
			self::$cache = self::merge( get_option( self::OPTION, array() ) );
		}
		return self::$cache;
	}

	public static function is_visible( $category, $settings = null ) {
		$settings = $settings ? $settings : self::get();
		return 'necessary' === $category || ! empty( $settings['categories'][ $category ]['enabled'] );
	}

	public static function policy_version() {
		return (string) get_option( COCOMAN_POLICY_VERSION_OPTION, '1.0' );
	}

	/**
	 * 1.0 → 1.1 → … → 1.9 → 2.0. Always one decimal so the string the
	 * browser compares never flips between "2" and "2.0".
	 */
	public static function bump_policy_version() {
		$current = (float) self::policy_version();
		$next    = number_format( round( $current + 0.1, 1 ), 1, '.', '' );
		update_option( COCOMAN_POLICY_VERSION_OPTION, $next );
		return $next;
	}

	/**
	 * The parts of the settings a visitor actually agreed to. When any of
	 * these change, the policy version bumps and everyone is asked again.
	 * Blocking patterns are deliberately excluded so they can be tuned
	 * without re-prompting every visitor.
	 */
	protected static function material_fingerprint( $settings ) {
		$s    = self::merge( $settings );
		$cats = array();
		foreach ( self::category_keys() as $key ) {
			$cats[ $key ] = array(
				'label'       => (string) $s['categories'][ $key ]['label'],
				'description' => (string) $s['categories'][ $key ]['description'],
				'enabled'     => ! empty( $s['categories'][ $key ]['enabled'] ),
			);
		}
		$links = array();
		foreach ( $s['legal_links'] as $key => $link ) {
			$links[ $key ] = array( (int) $link['page_id'], (string) $link['url'], (string) $link['label'] );
		}
		return md5( wp_json_encode( array( (string) $s['banner_text'], $cats, $links ) ) );
	}

	/**
	 * Set while the plugin itself rewrites the stored settings (install,
	 * upgrade, migration from older versions). Such a save only changes
	 * how the settings are stored, never what visitors agreed to, so it
	 * must not re-prompt everyone.
	 *
	 * @var bool
	 */
	public static $migrating = false;

	public static function on_update( $old, $new ) {
		self::flush();
		if ( self::$migrating ) {
			return;
		}
		if ( self::material_fingerprint( $old ) !== self::material_fingerprint( $new ) ) {
			self::bump_policy_version();
		}
	}

	/**
	 * Categories a blocking rule points at that are hidden from the
	 * banner — those items could never be allowed by a visitor.
	 */
	public static function hidden_category_conflicts( $settings = null ) {
		$settings  = $settings ? $settings : self::get();
		$conflicts = array();
		$sources   = array(
			'auto_patterns'   => __( 'Script blocking patterns', 'cookie-consent-manager' ),
			'iframe_patterns' => __( 'Embed blocking patterns', 'cookie-consent-manager' ),
		);
		foreach ( $sources as $key => $label ) {
			foreach ( (array) $settings[ $key ] as $row ) {
				if ( ! empty( $row['category'] ) && ! self::is_visible( $row['category'], $settings ) ) {
					$conflicts[ $row['category'] ][] = $label . ': ' . $row['pattern'];
				}
			}
		}
		foreach ( (array) $settings['script_map'] as $handle => $cat ) {
			if ( ! self::is_visible( $cat, $settings ) ) {
				$conflicts[ $cat ][] = __( 'Script handle', 'cookie-consent-manager' ) . ': ' . $handle;
			}
		}
		return $conflicts;
	}
}
