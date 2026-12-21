<?php
/**
 * Shared admin header.
 *
 * @var string $cocoman_current_page Cocoman_Admin::SETTINGS_SLUG or Cocoman_Admin::LOG_SLUG.
 */
if ( ! defined( 'ABSPATH' ) ) exit;
?>
<header class="cocoman-header">
	<div class="cocoman-header-brand">
		<span class="cocoman-logo" aria-hidden="true">
			<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2a10 10 0 1 0 10 10 4 4 0 0 1-5-5 4 4 0 0 1-5-5"/><path d="M8.5 8.5v.01M16 15.5v.01M12 12v.01M11 17v.01M7 14v.01"/></svg>
		</span>
		<div>
			<h1 class="cocoman-title"><?php esc_html_e( 'Cookie Consent Manager', 'cookie-consent-manager' ); ?> <span class="cocoman-title-by"><?php esc_html_e( 'by Paul Potoki', 'cookie-consent-manager' ); ?></span></h1>
			<p class="cocoman-subtitle">
				<?php
				printf(
					/* translators: 1: plugin version 2: policy version */
					esc_html__( 'Version %1$s · Policy version %2$s', 'cookie-consent-manager' ),
					esc_html( COCOMAN_VERSION ),
					esc_html( Cocoman_Settings::policy_version() )
				);
				?>
			</p>
		</div>
	</div>
	<nav class="cocoman-header-nav" aria-label="<?php esc_attr_e( 'Cookie Consent sections', 'cookie-consent-manager' ); ?>">
		<a href="<?php echo esc_url( Cocoman_Admin::page_url( Cocoman_Admin::SETTINGS_SLUG ) ); ?>" class="<?php echo Cocoman_Admin::SETTINGS_SLUG === $cocoman_current_page ? 'is-active' : ''; ?>" <?php echo Cocoman_Admin::SETTINGS_SLUG === $cocoman_current_page ? 'aria-current="page"' : ''; ?>>
			<?php esc_html_e( 'Settings', 'cookie-consent-manager' ); ?>
		</a>
		<a href="<?php echo esc_url( Cocoman_Admin::page_url( Cocoman_Admin::LOG_SLUG ) ); ?>" class="<?php echo Cocoman_Admin::LOG_SLUG === $cocoman_current_page ? 'is-active' : ''; ?>" <?php echo Cocoman_Admin::LOG_SLUG === $cocoman_current_page ? 'aria-current="page"' : ''; ?>>
			<?php esc_html_e( 'Consent Log', 'cookie-consent-manager' ); ?>
		</a>
	</nav>
</header>
<hr class="wp-header-end">
