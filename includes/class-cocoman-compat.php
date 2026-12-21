<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Backwards compatibility with 1.0.x, which used the short "ccm" prefix.
 *
 * Client sites may already rely on the old public names, so they keep
 * working: the [ccm_manage_cookies] shortcode, #ccm-preferences links,
 * data-ccm-ignore / data-ccm-open attributes, the ccmConsent JS API and
 * ccmConsentUpdated event (handled in the front-end scripts), the
 * CCM_Script_Blocker::wrap_inline() helper, the ccm_* filters, the old
 * REST route used by pages still sitting in a page cache, and bookmarked
 * admin URLs.
 */
class Cocoman_Compat {

	const NOTICE_OPTION = 'cocoman_show_cache_notice';

	public static function register_hooks() {
		add_shortcode( 'ccm_manage_cookies', array( __CLASS__, 'legacy_shortcode' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'legacy_rest_route' ) );
		add_filter( 'cocoman_should_run', array( __CLASS__, 'legacy_should_run' ), 1 );
		add_filter( 'cocoman_cloudflare_ip_ranges', array( __CLASS__, 'legacy_cloudflare_ranges' ), 1 );
		// The old page slugs no longer exist, and WordPress rejects unknown
		// admin pages right after building the menu (before admin_init),
		// so redirect while the menu is being built.
		add_action( 'admin_menu', array( __CLASS__, 'redirect_legacy_admin_urls' ), PHP_INT_MAX );
		add_action( 'admin_notices', array( __CLASS__, 'cache_notice' ) );
		add_action( 'admin_post_cocoman_dismiss_cache_notice', array( __CLASS__, 'dismiss_cache_notice' ) );

		// Public PHP helper documented in 1.0.x.
		if ( ! class_exists( 'CCM_Script_Blocker', false ) ) {
			class_alias( 'Cocoman_Script_Blocker', 'CCM_Script_Blocker' );
		}
	}

	public static function legacy_shortcode( $atts ) {
		return Cocoman_Frontend::render_manage_link( $atts, 'ccm_manage_cookies' );
	}

	public static function legacy_rest_route() {
		register_rest_route(
			'ccm/v1',
			'/consent',
			array(
				'methods'             => 'POST',
				'callback'            => array( Cocoman_REST_API::instance(), 'log_consent' ),
				'permission_callback' => '__return_true',
				'args'                => Cocoman_REST_API::args_schema(),
			)
		);
	}

	public static function legacy_should_run( $value ) {
		if ( has_filter( 'ccm_should_run' ) ) {
			$value = apply_filters_deprecated( 'ccm_should_run', array( $value ), '1.1.0', 'cocoman_should_run' );
		}
		return $value;
	}

	public static function legacy_cloudflare_ranges( $ranges ) {
		if ( has_filter( 'ccm_cloudflare_ip_ranges' ) ) {
			$ranges = apply_filters_deprecated( 'ccm_cloudflare_ip_ranges', array( $ranges ), '1.1.0', 'cocoman_cloudflare_ip_ranges' );
		}
		return $ranges;
	}

	/** admin.php?page=ccm-settings (and options-general.php?page=ccm-…) → new pages. */
	public static function redirect_legacy_admin_urls() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['page'] ) ) {
			return;
		}
		$map  = array(
			'ccm-settings'    => Cocoman_Admin::SETTINGS_SLUG,
			'ccm-consent-log' => Cocoman_Admin::LOG_SLUG,
		);
		$page = sanitize_key( wp_unslash( $_GET['page'] ) );
		if ( ! isset( $map[ $page ] ) ) {
			return;
		}
		$args = array();
		foreach ( wp_unslash( $_GET ) as $key => $value ) {
			if ( 'page' === $key || ! is_string( $value ) ) {
				continue;
			}
			$args[ preg_replace( '/^ccm_/', 'cocoman_', sanitize_key( $key ) ) ] = sanitize_text_field( $value );
		}
		// phpcs:enable
		wp_safe_redirect( Cocoman_Admin::page_url( $map[ $page ], $args ) );
		exit;
	}

	/**
	 * Runs once, right after an upgrade from the ccm names. Pages saved in
	 * a page cache still contain the 1.0 scripts, so purge the common
	 * caches automatically and remind the admin to clear any others.
	 */
	public static function after_prefix_migration() {
		$purged = array();

		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
			$purged[] = 'WP Rocket';
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
			$purged[] = 'W3 Total Cache';
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
			$purged[] = 'WP Super Cache';
		}
		if ( has_action( 'litespeed_purge_all' ) ) {
			do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own hook.
			$purged[] = 'LiteSpeed Cache';
		}
		if ( function_exists( 'wpfc_clear_all_cache' ) ) {
			wpfc_clear_all_cache( true );
			$purged[] = 'WP Fastest Cache';
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
			$purged[] = 'SiteGround Optimizer';
		}
		if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
			autoptimizeCache::clearall();
			$purged[] = 'Autoptimize';
		}

		/**
		 * Fires after an upgrade from 1.0.x so hosts/themes can purge their own caches.
		 */
		do_action( 'cocoman_purge_caches' );

		update_option( self::NOTICE_OPTION, $purged, false );
	}

	public static function cache_notice() {
		$purged = get_option( self::NOTICE_OPTION, null );
		if ( null === $purged || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=cocoman_dismiss_cache_notice' ), 'cocoman_dismiss_cache_notice' );
		?>
		<div class="notice notice-info">
			<p>
				<strong><?php esc_html_e( 'Cookie Consent Manager was updated to 1.1.', 'cookie-consent-manager' ); ?></strong>
				<?php
				if ( $purged ) {
					/* translators: %s: list of cache plugins */
					printf( esc_html__( 'Your page cache (%s) was cleared automatically.', 'cookie-consent-manager' ), esc_html( implode( ', ', (array) $purged ) ) );
					echo ' ';
				}
				esc_html_e( 'If you also use a host or CDN cache (e.g. Cloudflare, Nginx, Varnish), please purge it once so every page loads the updated banner.', 'cookie-consent-manager' );
				?>
				<a href="<?php echo esc_url( $dismiss ); ?>"><?php esc_html_e( 'Dismiss', 'cookie-consent-manager' ); ?></a>
			</p>
		</div>
		<?php
	}

	public static function dismiss_cache_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'cookie-consent-manager' ), 403 );
		}
		check_admin_referer( 'cocoman_dismiss_cache_notice' );
		delete_option( self::NOTICE_OPTION );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}
}
