<?php
/**
 * Settings screen.
 *
 * @var array  $settings   Merged settings.
 * @var array  $conflicts  Hidden-category conflicts.
 * @var array  $cf_status  Cloudflare diagnostics.
 * @var string $active_tab Tab to open first.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

$opt       = Cocoman_Settings::OPTION;
$cocoman_tabs      = array(
	'general'    => __( 'General', 'cookie-consent-manager' ),
	'appearance' => __( 'Appearance', 'cookie-consent-manager' ),
	'blocking'   => __( 'Script & Embed Blocking', 'cookie-consent-manager' ),
	'legal'      => __( 'Legal Pages', 'cookie-consent-manager' ),
	'advanced'   => __( 'Advanced', 'cookie-consent-manager' ),
);
$active_tab = isset( $cocoman_tabs[ $active_tab ] ) ? $active_tab : 'general';
$optional   = Cocoman_Settings::optional_keys();

$cat_label = function ( $key ) use ( $settings ) {
	return isset( $settings['categories'][ $key ]['label'] ) ? $settings['categories'][ $key ]['label'] : ucfirst( $key );
};

$toggle = function ( $name, $checked, $label, $description = '', $id = '' ) {
	$id = $id ? $id : 'cocoman-' . md5( $name );
	?>
	<div class="cocoman-toggle-row">
		<span class="cocoman-switch">
			<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( $checked ); ?> role="switch" <?php echo $description ? 'aria-describedby="' . esc_attr( $id ) . '-desc"' : ''; ?>>
			<span class="cocoman-switch-track" aria-hidden="true"></span>
		</span>
		<span class="cocoman-toggle-text">
			<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<?php if ( $description ) : ?>
				<span class="cocoman-help" id="<?php echo esc_attr( $id ); ?>-desc"><?php echo esc_html( $description ); ?></span>
			<?php endif; ?>
		</span>
	</div>
	<?php
};

$category_select = function ( $name, $selected ) use ( $optional, $cat_label ) {
	?>
	<select name="<?php echo esc_attr( $name ); ?>" aria-label="<?php esc_attr_e( 'Category', 'cookie-consent-manager' ); ?>">
		<?php foreach ( $optional as $c ) : ?>
			<option value="<?php echo esc_attr( $c ); ?>" <?php selected( $selected, $c ); ?>><?php echo esc_html( $cat_label( $c ) ); ?></option>
		<?php endforeach; ?>
	</select>
	<?php
};

$repeater = function ( $key, $rows, $value_name, $cat_name, $value_label, $placeholder, $has_defaults ) use ( $category_select ) {
	$render_row = function ( $value, $cocoman_cat ) use ( $value_name, $cat_name, $placeholder, $value_label, $category_select ) {
		?>
		<div class="cocoman-repeater-row">
			<input type="text" name="<?php echo esc_attr( $value_name ); ?>" value="<?php echo esc_attr( $value ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" aria-label="<?php echo esc_attr( $value_label ); ?>" class="cocoman-mono-input">
			<?php $category_select( $cat_name, $cocoman_cat ); ?>
			<button type="button" class="cocoman-icon-btn" data-remove aria-label="<?php esc_attr_e( 'Remove row', 'cookie-consent-manager' ); ?>">
				<svg viewBox="0 0 20 20" width="18" height="18" aria-hidden="true"><path fill="currentColor" d="M7.5 2.5h5l.5 1.5H16v1.5H4V4h3l.5-1.5Zm-2 4h9l-.7 10.1a1.5 1.5 0 0 1-1.5 1.4H7.7a1.5 1.5 0 0 1-1.5-1.4L5.5 6.5Z"/></svg>
			</button>
		</div>
		<?php
	};
	?>
	<div class="cocoman-repeater" data-repeater="<?php echo esc_attr( $key ); ?>">
		<div class="cocoman-repeater-head" aria-hidden="true">
			<span><?php echo esc_html( $value_label ); ?></span>
			<span><?php esc_html_e( 'Category', 'cookie-consent-manager' ); ?></span>
			<span></span>
		</div>
		<div class="cocoman-repeater-rows">
			<?php foreach ( $rows as $row ) { $render_row( $row['value'], $row['category'] ); } ?>
		</div>
		<p class="cocoman-repeater-empty"><?php esc_html_e( 'No rows yet.', 'cookie-consent-manager' ); ?></p>
		<template><?php $render_row( '', 'marketing' ); ?></template>
		<div class="cocoman-repeater-actions">
			<button type="button" class="button" data-add>
				<span aria-hidden="true">+</span> <?php esc_html_e( 'Add row', 'cookie-consent-manager' ); ?>
			</button>
			<?php if ( $has_defaults ) : ?>
				<button type="button" class="button-link" data-defaults><?php esc_html_e( 'Restore defaults', 'cookie-consent-manager' ); ?></button>
			<?php endif; ?>
		</div>
	</div>
	<?php
};

$rows_from = function ( $list ) {
	$rows = array();
	foreach ( (array) $list as $p ) {
		$rows[] = array( 'value' => $p['pattern'], 'category' => $p['category'] );
	}
	return $rows;
};

$handle_rows = array();
foreach ( (array) $settings['script_map'] as $handle => $cocoman_cat ) {
	$handle_rows[] = array( 'value' => $handle, 'category' => $cocoman_cat );
}

$cocoman_current_page = Cocoman_Admin::SETTINGS_SLUG;
$reprompt_url     = wp_nonce_url( admin_url( 'admin-post.php?action=cocoman_reprompt' ), 'cocoman_reprompt' );
?>
<div class="wrap cocoman-wrap">
	<?php include COCOMAN_PLUGIN_DIR . 'includes/views/partials/header.php'; ?>

	<?php settings_errors(); ?>
	<?php if ( isset( $_GET['cocoman_notice'] ) && 'reprompted' === $_GET['cocoman_notice'] ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
		<div class="notice notice-success is-dismissible"><p>
			<?php
			/* translators: %s: new policy version */
			printf( esc_html__( 'Policy version is now %s. Every visitor will be asked for consent again.', 'cookie-consent-manager' ), esc_html( Cocoman_Settings::policy_version() ) );
			?>
		</p></div>
	<?php endif; ?>

	<form method="post" action="options.php" class="cocoman-settings-form" id="cocoman-settings-form" novalidate>
		<?php settings_fields( 'cocoman_settings_group' ); ?>

		<div class="cocoman-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Settings sections', 'cookie-consent-manager' ); ?>">
			<?php foreach ( $cocoman_tabs as $key => $label ) : ?>
				<button type="button" role="tab" class="cocoman-tab<?php echo $key === $active_tab ? ' is-active' : ''; ?>" id="cocoman-tab-<?php echo esc_attr( $key ); ?>" aria-controls="cocoman-panel-<?php echo esc_attr( $key ); ?>" aria-selected="<?php echo $key === $active_tab ? 'true' : 'false'; ?>" tabindex="<?php echo $key === $active_tab ? '0' : '-1'; ?>" data-tab="<?php echo esc_attr( $key ); ?>">
					<?php echo esc_html( $label ); ?>
					<?php if ( 'blocking' === $key && $conflicts ) : ?><span class="cocoman-dot" title="<?php esc_attr_e( 'Needs attention', 'cookie-consent-manager' ); ?>"></span><?php endif; ?>
				</button>
			<?php endforeach; ?>
		</div>

		<?php /* ============================================ GENERAL */ ?>
		<section class="cocoman-panel" role="tabpanel" id="cocoman-panel-general" aria-labelledby="cocoman-tab-general" data-panel="general" <?php echo 'general' !== $active_tab ? 'hidden' : ''; ?>>

			<div class="cocoman-card">
				<div class="cocoman-card-head">
					<h2><?php esc_html_e( 'Banner message', 'cookie-consent-manager' ); ?></h2>
					<p><?php esc_html_e( 'What visitors read before choosing. Changing it asks every visitor for consent again.', 'cookie-consent-manager' ); ?></p>
				</div>
				<div class="cocoman-field">
					<label for="cocoman_banner_text"><?php esc_html_e( 'Message', 'cookie-consent-manager' ); ?></label>
					<textarea id="cocoman_banner_text" name="<?php echo esc_attr( $opt ); ?>[banner_text]" rows="4" data-preview><?php echo esc_textarea( $settings['banner_text'] ); ?></textarea>
					<span class="cocoman-help"><?php esc_html_e( 'Basic HTML such as links and bold text is allowed.', 'cookie-consent-manager' ); ?></span>
				</div>
				<div class="cocoman-grid-2">
					<?php
					$labels = array(
						'accept_label'    => __( '“Accept all” button', 'cookie-consent-manager' ),
						'reject_label'    => __( '“Reject” button', 'cookie-consent-manager' ),
						'customize_label' => __( '“Customize” button', 'cookie-consent-manager' ),
						'save_label'      => __( '“Save preferences” button', 'cookie-consent-manager' ),
					);
					foreach ( $labels as $key => $label ) :
						?>
						<div class="cocoman-field">
							<label for="cocoman_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
							<input type="text" id="cocoman_<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $opt . '[' . $key . ']' ); ?>" value="<?php echo esc_attr( $settings[ $key ] ); ?>" data-preview>
						</div>
					<?php endforeach; ?>
				</div>
			</div>

			<div class="cocoman-card">
				<div class="cocoman-card-head">
					<h2><?php esc_html_e( 'Cookie categories', 'cookie-consent-manager' ); ?></h2>
					<p><?php esc_html_e( 'Visitors switch these on or off individually. Hide a category your site doesn’t use — “Accept all” never grants a hidden category.', 'cookie-consent-manager' ); ?></p>
				</div>
				<div class="cocoman-categories">
					<?php foreach ( Cocoman_Settings::category_keys() as $cocoman_cat ) :
						$entry = $settings['categories'][ $cocoman_cat ];
						$base  = $opt . '[categories][' . $cocoman_cat . ']';
						?>
						<div class="cocoman-category">
							<div class="cocoman-category-top">
								<span class="cocoman-category-key"><?php echo esc_html( ucfirst( $cocoman_cat ) ); ?></span>
								<?php if ( 'necessary' === $cocoman_cat ) : ?>
									<span class="cocoman-badge cocoman-badge-neutral"><?php esc_html_e( 'Always on', 'cookie-consent-manager' ); ?></span>
								<?php else : ?>
									<?php $toggle( $base . '[enabled]', ! empty( $entry['enabled'] ), __( 'Show in banner', 'cookie-consent-manager' ), '', 'cocoman-cat-enabled-' . $cocoman_cat ); ?>
								<?php endif; ?>
							</div>
							<div class="cocoman-category-fields">
								<div class="cocoman-field">
									<label for="cocoman-cat-label-<?php echo esc_attr( $cocoman_cat ); ?>"><?php esc_html_e( 'Label', 'cookie-consent-manager' ); ?></label>
									<input type="text" id="cocoman-cat-label-<?php echo esc_attr( $cocoman_cat ); ?>" name="<?php echo esc_attr( $base . '[label]' ); ?>" value="<?php echo esc_attr( $entry['label'] ); ?>" data-preview>
								</div>
								<div class="cocoman-field">
									<label for="cocoman-cat-desc-<?php echo esc_attr( $cocoman_cat ); ?>"><?php esc_html_e( 'Description', 'cookie-consent-manager' ); ?></label>
									<textarea id="cocoman-cat-desc-<?php echo esc_attr( $cocoman_cat ); ?>" name="<?php echo esc_attr( $base . '[description]' ); ?>" rows="2" data-preview><?php echo esc_textarea( $entry['description'] ); ?></textarea>
								</div>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			</div>

			<div class="cocoman-card">
				<div class="cocoman-card-head">
					<h2><?php esc_html_e( 'Consent duration', 'cookie-consent-manager' ); ?></h2>
					<p><?php esc_html_e( 'How long a visitor’s choice lasts, counted from when they made it. After that they are asked again.', 'cookie-consent-manager' ); ?></p>
				</div>
				<div class="cocoman-field cocoman-field-inline">
					<label for="cocoman_expiry"><?php esc_html_e( 'Ask again after', 'cookie-consent-manager' ); ?></label>
					<select id="cocoman_expiry" name="<?php echo esc_attr( $opt ); ?>[consent_expiry_days]">
						<?php foreach ( Cocoman_Settings::expiry_choices() as $days => $label ) : ?>
							<option value="<?php echo esc_attr( $days ); ?>" <?php selected( (int) $settings['consent_expiry_days'], $days ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="cocoman-inline-action">
					<div>
						<strong><?php esc_html_e( 'Ask everyone again now', 'cookie-consent-manager' ); ?></strong>
						<span class="cocoman-help"><?php esc_html_e( 'Use this after adding a new tracker or changing how you use cookies. Bumps the policy version so existing choices no longer count.', 'cookie-consent-manager' ); ?></span>
					</div>
					<a href="<?php echo esc_url( $reprompt_url ); ?>" class="button" data-confirm="reprompt"><?php esc_html_e( 'Re-prompt all visitors', 'cookie-consent-manager' ); ?></a>
				</div>
			</div>
		</section>

		<?php /* ============================================ APPEARANCE */ ?>
		<section class="cocoman-panel" role="tabpanel" id="cocoman-panel-appearance" aria-labelledby="cocoman-tab-appearance" data-panel="appearance" <?php echo 'appearance' !== $active_tab ? 'hidden' : ''; ?>>
			<div class="cocoman-split">
				<div class="cocoman-split-main">
					<div class="cocoman-card">
						<div class="cocoman-card-head">
							<h2><?php esc_html_e( 'Layout', 'cookie-consent-manager' ); ?></h2>
							<p><?php esc_html_e( 'On phones every layout becomes a full-width panel with large, stacked buttons.', 'cookie-consent-manager' ); ?></p>
						</div>
						<fieldset class="cocoman-choice-grid">
							<legend class="screen-reader-text"><?php esc_html_e( 'Banner position', 'cookie-consent-manager' ); ?></legend>
							<?php
							$positions = array(
								'bottom'       => __( 'Bottom bar', 'cookie-consent-manager' ),
								'top'          => __( 'Top bar', 'cookie-consent-manager' ),
								'bottom-left'  => __( 'Card, bottom left', 'cookie-consent-manager' ),
								'bottom-right' => __( 'Card, bottom right', 'cookie-consent-manager' ),
							);
							foreach ( $positions as $val => $label ) :
								?>
								<label class="cocoman-choice">
									<input type="radio" name="<?php echo esc_attr( $opt ); ?>[position]" value="<?php echo esc_attr( $val ); ?>" <?php checked( $settings['position'], $val ); ?> data-preview>
									<span class="cocoman-choice-art cocoman-art-<?php echo esc_attr( $val ); ?>" aria-hidden="true"><i></i></span>
									<span class="cocoman-choice-label"><?php echo esc_html( $label ); ?></span>
								</label>
							<?php endforeach; ?>
						</fieldset>
						<div class="cocoman-field cocoman-field-inline cocoman-width-field">
							<span class="cocoman-label" id="cocoman-width-label"><?php esc_html_e( 'Content width', 'cookie-consent-manager' ); ?></span>
							<div class="cocoman-segmented" role="radiogroup" aria-labelledby="cocoman-width-label">
								<label><input type="radio" name="<?php echo esc_attr( $opt ); ?>[content_width]" value="full" <?php checked( $settings['content_width'], 'full' ); ?> data-preview><span><?php esc_html_e( 'Full width', 'cookie-consent-manager' ); ?></span></label>
								<label><input type="radio" name="<?php echo esc_attr( $opt ); ?>[content_width]" value="contained" <?php checked( $settings['content_width'], 'contained' ); ?> data-preview><span><?php esc_html_e( 'Centred', 'cookie-consent-manager' ); ?></span></label>
							</div>
							<span class="cocoman-help"><?php esc_html_e( 'For the top and bottom bars: spread the message and buttons edge to edge, or keep them in a centred column on wide screens.', 'cookie-consent-manager' ); ?></span>
						</div>
					</div>

					<div class="cocoman-card">
						<div class="cocoman-card-head">
							<h2><?php esc_html_e( 'Colours', 'cookie-consent-manager' ); ?></h2>
							<p><?php esc_html_e( 'Button text automatically switches between black and white for readable contrast.', 'cookie-consent-manager' ); ?></p>
						</div>
						<div class="cocoman-grid-3">
							<?php
							$colors = array(
								'bg_color'     => __( 'Background', 'cookie-consent-manager' ),
								'text_color'   => __( 'Text', 'cookie-consent-manager' ),
								'accent_color' => __( 'Buttons & accents', 'cookie-consent-manager' ),
							);
							foreach ( $colors as $key => $label ) :
								?>
								<div class="cocoman-field">
									<label for="cocoman_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
									<input type="text" id="cocoman_<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $opt . '[' . $key . ']' ); ?>" value="<?php echo esc_attr( $settings[ $key ] ); ?>" class="cocoman-color-field" data-preview>
								</div>
							<?php endforeach; ?>
						</div>
					</div>

					<div class="cocoman-card">
						<div class="cocoman-card-head">
							<h2><?php esc_html_e( 'Cookie settings button', 'cookie-consent-manager' ); ?></h2>
							<p><?php esc_html_e( 'A small round button that appears after a visitor has chosen, so they can change or withdraw consent at any time.', 'cookie-consent-manager' ); ?></p>
						</div>
						<?php $toggle( $opt . '[floating_button]', ! empty( $settings['floating_button'] ), __( 'Show the floating cookie settings button', 'cookie-consent-manager' ), __( 'If you turn this off, add a “Cookie settings” link to your footer instead (see Legal Pages).', 'cookie-consent-manager' ), 'cocoman-floating' ); ?>
						<div class="cocoman-field cocoman-field-inline">
							<span class="cocoman-label"><?php esc_html_e( 'Corner', 'cookie-consent-manager' ); ?></span>
							<div class="cocoman-segmented" role="radiogroup" aria-label="<?php esc_attr_e( 'Button corner', 'cookie-consent-manager' ); ?>">
								<label><input type="radio" name="<?php echo esc_attr( $opt ); ?>[floating_position]" value="left" <?php checked( $settings['floating_position'], 'left' ); ?> data-preview><span><?php esc_html_e( 'Bottom left', 'cookie-consent-manager' ); ?></span></label>
								<label><input type="radio" name="<?php echo esc_attr( $opt ); ?>[floating_position]" value="right" <?php checked( $settings['floating_position'], 'right' ); ?> data-preview><span><?php esc_html_e( 'Bottom right', 'cookie-consent-manager' ); ?></span></label>
							</div>
						</div>
					</div>
				</div>

				<aside class="cocoman-split-side">
					<div class="cocoman-card cocoman-preview-card">
						<div class="cocoman-card-head cocoman-preview-head">
							<h2><?php esc_html_e( 'Live preview', 'cookie-consent-manager' ); ?></h2>
							<div class="cocoman-preview-controls">
								<div class="cocoman-segmented cocoman-segmented-sm" role="group" aria-label="<?php esc_attr_e( 'Preview state', 'cookie-consent-manager' ); ?>">
									<button type="button" data-preview-mode="banner" class="is-active" aria-pressed="true"><?php esc_html_e( 'Banner', 'cookie-consent-manager' ); ?></button>
									<button type="button" data-preview-mode="prefs" aria-pressed="false"><?php esc_html_e( 'Preferences', 'cookie-consent-manager' ); ?></button>
									<button type="button" data-preview-mode="float" aria-pressed="false"><?php esc_html_e( 'Button', 'cookie-consent-manager' ); ?></button>
								</div>
								<div class="cocoman-segmented cocoman-segmented-sm" role="group" aria-label="<?php esc_attr_e( 'Preview device', 'cookie-consent-manager' ); ?>">
									<button type="button" data-preview-device="desktop" class="is-active" aria-pressed="true" title="<?php esc_attr_e( 'Desktop', 'cookie-consent-manager' ); ?>">
										<svg viewBox="0 0 20 20" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M3 4h14a1 1 0 0 1 1 1v8a1 1 0 0 1-1 1h-5v1.5h2V17H6v-1.5h2V14H3a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1Zm.5 1.5v7h13v-7h-13Z"/></svg>
										<span class="screen-reader-text"><?php esc_html_e( 'Desktop', 'cookie-consent-manager' ); ?></span>
									</button>
									<button type="button" data-preview-device="mobile" aria-pressed="false" title="<?php esc_attr_e( 'Mobile', 'cookie-consent-manager' ); ?>">
										<svg viewBox="0 0 20 20" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M6.5 2h7A1.5 1.5 0 0 1 15 3.5v13a1.5 1.5 0 0 1-1.5 1.5h-7A1.5 1.5 0 0 1 5 16.5v-13A1.5 1.5 0 0 1 6.5 2Zm0 1.5v13h7v-13h-7ZM9 14h2v1.5H9V14Z"/></svg>
										<span class="screen-reader-text"><?php esc_html_e( 'Mobile', 'cookie-consent-manager' ); ?></span>
									</button>
								</div>
							</div>
						</div>
						<div class="cocoman-preview-stage">
							<div class="cocoman-preview-screen" data-device="desktop">
								<div class="cocoman-preview-page" aria-hidden="true">
									<div class="cocoman-sk-nav"><i></i><i></i><i></i><i></i></div>
									<div class="cocoman-sk-hero"></div>
									<div class="cocoman-sk-line"></div>
									<div class="cocoman-sk-line cocoman-sk-short"></div>
									<div class="cocoman-sk-cols"><i></i><i></i><i></i></div>
								</div>
								<div class="cocoman-preview-host" id="cocoman-preview-host"></div>
							</div>
						</div>
						<p class="cocoman-help cocoman-preview-note"><?php esc_html_e( 'Click the buttons in the preview to move between states. Nothing is saved until you press Save changes.', 'cookie-consent-manager' ); ?></p>
					</div>
				</aside>
			</div>
		</section>

		<?php /* ============================================ BLOCKING */ ?>
		<section class="cocoman-panel" role="tabpanel" id="cocoman-panel-blocking" aria-labelledby="cocoman-tab-blocking" data-panel="blocking" <?php echo 'blocking' !== $active_tab ? 'hidden' : ''; ?>>

			<?php if ( $conflicts ) : ?>
				<div class="cocoman-alert cocoman-alert-warning">
					<strong><?php esc_html_e( 'Some blocked items can never be allowed', 'cookie-consent-manager' ); ?></strong>
					<p><?php esc_html_e( 'These rules point at a category that is hidden from the banner, so visitors have no way to switch them on. Show the category under General, or move the rule to a visible category.', 'cookie-consent-manager' ); ?></p>
					<ul>
						<?php foreach ( $conflicts as $cocoman_cat => $items ) : ?>
							<li><strong><?php echo esc_html( $cat_label( $cocoman_cat ) ); ?>:</strong> <?php echo esc_html( implode( ', ', $items ) ); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>

			<div class="cocoman-card">
				<div class="cocoman-card-head">
					<h2><?php esc_html_e( 'Automatic script blocking', 'cookie-consent-manager' ); ?></h2>
					<p><?php esc_html_e( 'Scans each page for known tracker scripts and keeps them switched off until the visitor allows their category. A pattern is matched against an external script’s address or an inline script’s code.', 'cookie-consent-manager' ); ?></p>
				</div>
				<?php $toggle( $opt . '[auto_block]', ! empty( $settings['auto_block'] ), __( 'Block matching scripts', 'cookie-consent-manager' ), '', 'cocoman-auto-block' ); ?>
				<?php $repeater( 'auto_patterns', $rows_from( $settings['auto_patterns'] ), $opt . '[pattern_values][]', $opt . '[pattern_categories][]', __( 'Pattern', 'cookie-consent-manager' ), 'e.g. connect.facebook.net', true ); ?>
				<p class="cocoman-help"><?php esc_html_e( 'Google Tag Manager (googletagmanager.com/gtm.js) is held back until Analytics is allowed. Once it loads, the tags inside the container are controlled by Google Consent Mode, so tags that aren’t built for Consent Mode (e.g. a Meta Pixel added as a custom HTML tag) also run for visitors who refused Marketing. Give those tags a consent requirement in GTM, or move the gtm.js pattern to Marketing so the whole container waits for Marketing consent.', 'cookie-consent-manager' ); ?></p>
			</div>

			<div class="cocoman-card">
				<div class="cocoman-card-head">
					<h2><?php esc_html_e( 'Embed blocking', 'cookie-consent-manager' ); ?></h2>
					<p><?php esc_html_e( 'YouTube videos, maps and other embedded frames set their own cookies. Matching embeds show a placeholder with an “Allow and load” button until their category is allowed.', 'cookie-consent-manager' ); ?></p>
				</div>
				<?php $toggle( $opt . '[iframe_block]', ! empty( $settings['iframe_block'] ), __( 'Block matching embeds', 'cookie-consent-manager' ), '', 'cocoman-iframe-block' ); ?>
				<?php $repeater( 'iframe_patterns', $rows_from( $settings['iframe_patterns'] ), $opt . '[iframe_values][]', $opt . '[iframe_categories][]', __( 'Embed address contains', 'cookie-consent-manager' ), 'e.g. youtube.com', true ); ?>
			</div>

			<div class="cocoman-card">
				<div class="cocoman-card-head">
					<h2><?php esc_html_e( 'Manual script mapping', 'cookie-consent-manager' ); ?></h2>
					<p><?php esc_html_e( 'For scripts loaded with wp_enqueue_script(). Enter the script handle and the category that must be allowed before it runs. Its inline “before” and “after” code is held back with it.', 'cookie-consent-manager' ); ?></p>
				</div>
				<?php $repeater( 'script_map', $handle_rows, $opt . '[script_handles][]', $opt . '[script_categories][]', __( 'Script handle', 'cookie-consent-manager' ), 'e.g. my-pixel', false ); ?>
			</div>

			<div class="cocoman-card">
				<div class="cocoman-card-head">
					<h2><?php esc_html_e( 'Cookie clean-up', 'cookie-consent-manager' ); ?></h2>
					<p><?php esc_html_e( 'When a visitor refuses or withdraws a category, these cookies are deleted from their browser and the page reloads so the trackers stop. One name per line; use * as a wildcard (e.g. _ga_*). Cookies set on other companies’ domains can’t be deleted by any website.', 'cookie-consent-manager' ); ?></p>
				</div>
				<div class="cocoman-grid-3">
					<?php foreach ( $optional as $cocoman_cat ) : ?>
						<div class="cocoman-field">
							<label for="cocoman-cleanup-<?php echo esc_attr( $cocoman_cat ); ?>"><?php echo esc_html( $cat_label( $cocoman_cat ) ); ?></label>
							<textarea id="cocoman-cleanup-<?php echo esc_attr( $cocoman_cat ); ?>" name="<?php echo esc_attr( $opt . '[cookie_cleanup][' . $cocoman_cat . ']' ); ?>" rows="7" class="cocoman-mono-input" data-cleanup="<?php echo esc_attr( $cocoman_cat ); ?>"><?php echo esc_textarea( implode( "\n", (array) $settings['cookie_cleanup'][ $cocoman_cat ] ) ); ?></textarea>
						</div>
					<?php endforeach; ?>
				</div>
				<p class="cocoman-repeater-actions"><button type="button" class="button-link" data-cleanup-defaults><?php esc_html_e( 'Restore defaults', 'cookie-consent-manager' ); ?></button></p>
			</div>
		</section>

		<?php /* ============================================ LEGAL */ ?>
		<section class="cocoman-panel" role="tabpanel" id="cocoman-panel-legal" aria-labelledby="cocoman-tab-legal" data-panel="legal" <?php echo 'legal' !== $active_tab ? 'hidden' : ''; ?>>
			<div class="cocoman-card">
				<div class="cocoman-card-head">
					<h2><?php esc_html_e( 'Legal page links', 'cookie-consent-manager' ); ?></h2>
					<p><?php esc_html_e( 'Shown under the banner message. Pick a page or paste an address; a custom address wins if both are set. Links left empty are simply not shown.', 'cookie-consent-manager' ); ?></p>
				</div>
				<div class="cocoman-legal-list">
					<?php foreach ( Cocoman_Settings::default_legal_links() as $key => $default ) :
						$entry = $settings['legal_links'][ $key ];
						$base  = $opt . '[legal_links][' . $key . ']';
						?>
						<div class="cocoman-legal-item">
							<h3><?php echo esc_html( $default['label'] ); ?></h3>
							<div class="cocoman-grid-3">
								<div class="cocoman-field">
									<label for="cocoman-legal-page-<?php echo esc_attr( $key ); ?>"><?php esc_html_e( 'Page', 'cookie-consent-manager' ); ?></label>
									<?php
									wp_dropdown_pages( array(
										'name'              => $base . '[page_id]',
										'id'                => 'cocoman-legal-page-' . $key,
										'show_option_none'  => __( '— Select a page —', 'cookie-consent-manager' ),
										'option_none_value' => '0',
										'selected'          => (int) $entry['page_id'],
									) );
									?>
								</div>
								<div class="cocoman-field">
									<label for="cocoman-legal-url-<?php echo esc_attr( $key ); ?>"><?php esc_html_e( 'Or custom address', 'cookie-consent-manager' ); ?></label>
									<input type="url" id="cocoman-legal-url-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $base . '[url]' ); ?>" value="<?php echo esc_attr( $entry['url'] ); ?>" placeholder="https://">
								</div>
								<div class="cocoman-field">
									<label for="cocoman-legal-label-<?php echo esc_attr( $key ); ?>"><?php esc_html_e( 'Link text', 'cookie-consent-manager' ); ?></label>
									<input type="text" id="cocoman-legal-label-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $base . '[label]' ); ?>" value="<?php echo esc_attr( $entry['label'] ); ?>" placeholder="<?php echo esc_attr( $default['label'] ); ?>">
								</div>
							</div>
							<?php if ( 'privacy' === $key ) : ?>
								<span class="cocoman-help"><?php esc_html_e( 'If nothing is set here, the page chosen under Settings → Privacy is used.', 'cookie-consent-manager' ); ?></span>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
			</div>

			<div class="cocoman-card">
				<div class="cocoman-card-head">
					<h2><?php esc_html_e( '“Cookie settings” link', 'cookie-consent-manager' ); ?></h2>
					<p><?php esc_html_e( 'Visitors must be able to change their mind as easily as they agreed. Besides the floating button, you can add a link anywhere:', 'cookie-consent-manager' ); ?></p>
				</div>
				<div class="cocoman-snippets">
					<div class="cocoman-snippet">
						<span class="cocoman-snippet-label"><?php esc_html_e( 'Shortcode (footer widget, Elementor shortcode widget)', 'cookie-consent-manager' ); ?></span>
						<code>[cocoman_manage_cookies]</code>
						<button type="button" class="cocoman-copy-btn" data-copy="[cocoman_manage_cookies]"><?php esc_html_e( 'Copy', 'cookie-consent-manager' ); ?></button>
					</div>
					<div class="cocoman-snippet">
						<span class="cocoman-snippet-label"><?php esc_html_e( 'Menu item or button link (custom URL). Old #ccm-preferences links keep working.', 'cookie-consent-manager' ); ?></span>
						<code>#cocoman-preferences</code>
						<button type="button" class="cocoman-copy-btn" data-copy="#cocoman-preferences"><?php esc_html_e( 'Copy', 'cookie-consent-manager' ); ?></button>
					</div>
				</div>
			</div>
		</section>

		<?php /* ============================================ ADVANCED */ ?>
		<section class="cocoman-panel" role="tabpanel" id="cocoman-panel-advanced" aria-labelledby="cocoman-tab-advanced" data-panel="advanced" <?php echo 'advanced' !== $active_tab ? 'hidden' : ''; ?>>
			<div class="cocoman-card">
				<div class="cocoman-card-head">
					<h2><?php esc_html_e( 'Visitor IP address', 'cookie-consent-manager' ); ?></h2>
					<p><?php esc_html_e( 'Used for spam protection on the consent log and stored only as an anonymised, one-way hash. Choose how this site receives visitors.', 'cookie-consent-manager' ); ?></p>
				</div>

				<?php if ( $cf_status['header_present'] && 'cloudflare' !== $settings['ip_source'] ) : ?>
					<div class="cocoman-alert cocoman-alert-warning">
						<p><?php esc_html_e( 'This site appears to be behind Cloudflare. Choose “Cloudflare” below — otherwise every visitor looks like they come from a handful of Cloudflare addresses, and consent logging gets rate-limited for everyone.', 'cookie-consent-manager' ); ?></p>
					</div>
				<?php elseif ( 'cloudflare' === $settings['ip_source'] && $cf_status['header_present'] && ! $cf_status['from_cf_edge'] ) : ?>
					<div class="cocoman-alert cocoman-alert-warning">
						<p><?php esc_html_e( 'Cloudflare headers are present, but this request didn’t arrive from a Cloudflare address — your host probably has another proxy in front of WordPress. Ask your host which header carries the visitor IP, or choose “Another proxy or load balancer”.', 'cookie-consent-manager' ); ?></p>
					</div>
				<?php endif; ?>

				<fieldset class="cocoman-radio-cards">
					<legend class="screen-reader-text"><?php esc_html_e( 'IP source', 'cookie-consent-manager' ); ?></legend>
					<?php
					$sources = array(
						'remote'     => array( __( 'Direct connection', 'cookie-consent-manager' ), __( 'Visitors connect straight to your server. Safest default.', 'cookie-consent-manager' ) ),
						'cloudflare' => array( __( 'Cloudflare', 'cookie-consent-manager' ), __( 'Reads CF-Connecting-IP, but only when the request genuinely comes from Cloudflare’s network.', 'cookie-consent-manager' ) ),
						'proxy'      => array( __( 'Another proxy or load balancer', 'cookie-consent-manager' ), __( 'Reads the last X-Forwarded-For entry (the one your own proxy adds).', 'cookie-consent-manager' ) ),
					);
					foreach ( $sources as $val => $info ) :
						?>
						<label class="cocoman-radio-card">
							<input type="radio" name="<?php echo esc_attr( $opt ); ?>[ip_source]" value="<?php echo esc_attr( $val ); ?>" <?php checked( $settings['ip_source'], $val ); ?>>
							<span><strong><?php echo esc_html( $info[0] ); ?></strong><span class="cocoman-help"><?php echo esc_html( $info[1] ); ?></span></span>
						</label>
					<?php endforeach; ?>
				</fieldset>

				<div class="cocoman-divider"></div>
				<?php $toggle( $opt . '[region_detection]', ! empty( $settings['region_detection'] ), __( 'Record the visitor’s country in the log', 'cookie-consent-manager' ), __( 'Reads the country header your CDN adds (e.g. Cloudflare’s CF-IPCountry). Only turn this on if the site really sits behind such a CDN, otherwise visitors could fake it.', 'cookie-consent-manager' ), 'cocoman-region' ); ?>
			</div>

			<div class="cocoman-card">
				<div class="cocoman-card-head">
					<h2><?php esc_html_e( 'Consent log retention', 'cookie-consent-manager' ); ?></h2>
					<p><?php esc_html_e( 'Old entries are removed by a daily background task.', 'cookie-consent-manager' ); ?></p>
				</div>
				<div class="cocoman-field cocoman-field-inline">
					<label for="cocoman_retention"><?php esc_html_e( 'Retention', 'cookie-consent-manager' ); ?></label>
					<select id="cocoman_retention" name="<?php echo esc_attr( $opt ); ?>[log_retention_months]">
						<?php foreach ( Cocoman_Settings::retention_choices() as $months => $label ) : ?>
							<option value="<?php echo esc_attr( $months ); ?>" <?php selected( (int) $settings['log_retention_months'], $months ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			</div>

			<div class="cocoman-card cocoman-card-danger">
				<div class="cocoman-card-head">
					<h2><?php esc_html_e( 'Uninstall', 'cookie-consent-manager' ); ?></h2>
				</div>
				<?php $toggle( $opt . '[delete_data_on_uninstall]', ! empty( $settings['delete_data_on_uninstall'] ), __( 'Delete all settings and the consent log when the plugin is deleted', 'cookie-consent-manager' ), __( 'Leave this off if you may need the consent log for a compliance review after removing the plugin.', 'cookie-consent-manager' ), 'cocoman-delete-data' ); ?>
			</div>

			<div class="cocoman-card">
				<div class="cocoman-card-head">
					<h2><?php esc_html_e( 'Developer reference', 'cookie-consent-manager' ); ?></h2>
				</div>
				<pre class="cocoman-code"><code>// JavaScript
cocomanConsent.hasConsent('analytics');      // true / false
cocomanConsent.getConsent();                 // { necessary, preferences, analytics, marketing } or null
cocomanConsent.openPreferences();            // open the preferences panel
document.addEventListener('cocomanConsentUpdated', function (e) { console.log(e.detail.categories); });

// PHP — print a third-party snippet that waits for consent
echo Cocoman_Script_Blocker::wrap_inline( $pixel_html, 'marketing' );

// HTML — never block this tag
&lt;script data-cocoman-ignore src="…"&gt;&lt;/script&gt;</code></pre>
			</div>
		</section>

		<div class="cocoman-savebar">
			<span class="cocoman-savebar-status" aria-live="polite"></span>
			<?php submit_button( __( 'Save changes', 'cookie-consent-manager' ), 'primary cocoman-save-btn', 'submit', false ); ?>
		</div>
	</form>
</div>
