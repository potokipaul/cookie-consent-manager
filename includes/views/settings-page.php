<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<div class="wrap">
	<h1><?php esc_html_e( 'Cookie Consent Settings', 'cookie-consent-manager' ); ?></h1>
	<p>
		<a href="<?php echo esc_url( admin_url( 'options-general.php?page=ccm-consent-log' ) ); ?>">
			<?php esc_html_e( 'View consent log', 'cookie-consent-manager' ); ?> &rarr;
		</a>
	</p>
	<form method="post" action="options.php">
		<?php settings_fields( 'ccm_settings_group' ); ?>

		<h2><?php esc_html_e( 'Categories', 'cookie-consent-manager' ); ?></h2>
		<table class="form-table">
			<tr>
				<th><?php esc_html_e( 'Necessary', 'cookie-consent-manager' ); ?></th>
				<td><em><?php esc_html_e( 'Always on — required for the site to function, no toggle needed.', 'cookie-consent-manager' ); ?></em></td>
			</tr>
			<?php foreach ( array( 'preferences', 'analytics', 'marketing' ) as $cat ) : ?>
			<tr>
				<th><?php echo esc_html( $settings['categories'][ $cat ]['label'] ?? ucfirst( $cat ) ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="ccm_settings[categories][<?php echo esc_attr( $cat ); ?>][enabled]" value="1"
							<?php checked( ! empty( $settings['categories'][ $cat ]['enabled'] ) ); ?> />
						<?php esc_html_e( 'Show this category in the banner', 'cookie-consent-manager' ); ?>
					</label>
				</td>
			</tr>
			<?php endforeach; ?>
		</table>

		<h2><?php esc_html_e( 'Banner Text & Buttons', 'cookie-consent-manager' ); ?></h2>
		<table class="form-table">
			<tr>
				<th><label for="ccm_banner_text"><?php esc_html_e( 'Banner message', 'cookie-consent-manager' ); ?></label></th>
				<td><textarea id="ccm_banner_text" name="ccm_settings[banner_text]" rows="3" class="large-text"><?php echo esc_textarea( $settings['banner_text'] ?? '' ); ?></textarea>
				<p class="description"><?php esc_html_e( 'Changing this bumps the policy version, so every visitor is re-prompted with the new wording.', 'cookie-consent-manager' ); ?></p></td>
			</tr>
			<tr>
				<th><label for="ccm_accept_label"><?php esc_html_e( 'Accept All label', 'cookie-consent-manager' ); ?></label></th>
				<td><input type="text" id="ccm_accept_label" name="ccm_settings[accept_label]" value="<?php echo esc_attr( $settings['accept_label'] ?? '' ); ?>" class="regular-text" /></td>
			</tr>
			<tr>
				<th><label for="ccm_reject_label"><?php esc_html_e( 'Reject label', 'cookie-consent-manager' ); ?></label></th>
				<td><input type="text" id="ccm_reject_label" name="ccm_settings[reject_label]" value="<?php echo esc_attr( $settings['reject_label'] ?? '' ); ?>" class="regular-text" /></td>
			</tr>
			<tr>
				<th><label for="ccm_customize_label"><?php esc_html_e( 'Customize label', 'cookie-consent-manager' ); ?></label></th>
				<td><input type="text" id="ccm_customize_label" name="ccm_settings[customize_label]" value="<?php echo esc_attr( $settings['customize_label'] ?? '' ); ?>" class="regular-text" /></td>
			</tr>
			<tr>
				<th><label for="ccm_save_label"><?php esc_html_e( 'Save Preferences label', 'cookie-consent-manager' ); ?></label></th>
				<td><input type="text" id="ccm_save_label" name="ccm_settings[save_label]" value="<?php echo esc_attr( $settings['save_label'] ?? '' ); ?>" class="regular-text" /></td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Appearance', 'cookie-consent-manager' ); ?></h2>
		<table class="form-table">
			<tr>
				<th><label for="ccm_position"><?php esc_html_e( 'Position', 'cookie-consent-manager' ); ?></label></th>
				<td>
					<select id="ccm_position" name="ccm_settings[position]">
						<?php foreach ( array( 'bottom' => 'Bottom bar', 'top' => 'Top bar', 'bottom-left' => 'Bottom-left card', 'bottom-right' => 'Bottom-right card' ) as $val => $label ) : ?>
							<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $settings['position'] ?? 'bottom', $val ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th><label for="ccm_bg_color"><?php esc_html_e( 'Background color', 'cookie-consent-manager' ); ?></label></th>
				<td><input type="text" id="ccm_bg_color" name="ccm_settings[bg_color]" value="<?php echo esc_attr( $settings['bg_color'] ?? '#111111' ); ?>" class="ccm-color-field" /></td>
			</tr>
			<tr>
				<th><label for="ccm_text_color"><?php esc_html_e( 'Text color', 'cookie-consent-manager' ); ?></label></th>
				<td><input type="text" id="ccm_text_color" name="ccm_settings[text_color]" value="<?php echo esc_attr( $settings['text_color'] ?? '#f5f5f5' ); ?>" class="ccm-color-field" /></td>
			</tr>
			<tr>
				<th><label for="ccm_accent_color"><?php esc_html_e( 'Button / accent color', 'cookie-consent-manager' ); ?></label></th>
				<td><input type="text" id="ccm_accent_color" name="ccm_settings[accent_color]" value="<?php echo esc_attr( $settings['accent_color'] ?? '#12CB96' ); ?>" class="ccm-color-field" /></td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Region Detection', 'cookie-consent-manager' ); ?></h2>
		<p>
			<?php esc_html_e( 'Region is read from a header your CDN adds to each request (e.g. Cloudflare\'s CF-IPCountry). Only turn this on if that\'s actually true for this site — if it isn\'t, a visitor could set that header themselves and fake their region.', 'cookie-consent-manager' ); ?>
		</p>
		<label>
			<input type="checkbox" name="ccm_settings[trust_proxy_headers]" value="1" <?php checked( ! empty( $settings['trust_proxy_headers'] ) ); ?> />
			<?php esc_html_e( 'This site is proxied through Cloudflare (or another CDN that sets a trustworthy country/IP header)', 'cookie-consent-manager' ); ?>
		</label>

		<h2><?php esc_html_e( 'Legal Pages', 'cookie-consent-manager' ); ?></h2>
		<p><?php esc_html_e( 'Link your Privacy Policy, Terms of Service, and/or Disclaimer in the consent popup. Pick an existing page, or paste a custom URL if it lives elsewhere. Leave both blank and that link is simply left out of the popup — it never shows a broken or empty link.', 'cookie-consent-manager' ); ?></p>
		<table class="form-table">
			<?php
			$legal_rows = array(
				'privacy'    => __( 'Privacy Policy', 'cookie-consent-manager' ),
				'terms'      => __( 'Terms of Service', 'cookie-consent-manager' ),
				'disclaimer' => __( 'Disclaimer', 'cookie-consent-manager' ),
			);
			foreach ( $legal_rows as $key => $default_label ) :
				$entry = $settings['legal_links'][ $key ] ?? array();
			?>
			<tr>
				<th><?php echo esc_html( $default_label ); ?></th>
				<td>
					<div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
						<?php
						wp_dropdown_pages( array(
							'name'              => 'ccm_settings[legal_links][' . $key . '][page_id]',
							'show_option_none'  => __( '— Select a page —', 'cookie-consent-manager' ),
							'option_none_value' => '0',
							'selected'          => (int) ( $entry['page_id'] ?? 0 ),
						) );
						?>
						<span style="opacity:.6;">or</span>
						<input type="url" name="ccm_settings[legal_links][<?php echo esc_attr( $key ); ?>][url]"
							value="<?php echo esc_attr( $entry['url'] ?? '' ); ?>"
							placeholder="https://…" class="regular-text" />
					</div>
					<p class="description">
						<?php esc_html_e( 'Link label:', 'cookie-consent-manager' ); ?>
						<input type="text" name="ccm_settings[legal_links][<?php echo esc_attr( $key ); ?>][label]"
							value="<?php echo esc_attr( $entry['label'] ?? $default_label ); ?>"
							placeholder="<?php echo esc_attr( $default_label ); ?>" class="regular-text" style="margin-left:6px;width:220px;" />
						<?php if ( 'privacy' === $key ) : ?>
							&nbsp;<em><?php esc_html_e( "Falls back to WordPress's own Settings → Privacy page if nothing is set here.", 'cookie-consent-manager' ); ?></em>
						<?php endif; ?>
					</p>
				</td>
			</tr>
			<?php endforeach; ?>
		</table>

		<h2><?php esc_html_e( 'Automatic Script Blocking', 'cookie-consent-manager' ); ?></h2>
		<p><?php esc_html_e( 'Scans rendered pages for known third-party tracker scripts (Google tags, Meta Pixel, Hotjar, ad networks, etc.) and keeps them inert until the matching category is accepted. A pattern is any string matched against the script tag\'s src/attributes and inline body — add your own below.', 'cookie-consent-manager' ); ?></p>
		<label>
			<input type="checkbox" name="ccm_settings[auto_block]" value="1" <?php checked( ! empty( $settings['auto_block'] ) ); ?> />
			<?php esc_html_e( 'Enable automatic blocking', 'cookie-consent-manager' ); ?>
		</label>
		<table class="widefat" style="max-width:700px;margin-top:10px;">
			<thead><tr><th><?php esc_html_e( 'Pattern', 'cookie-consent-manager' ); ?></th><th style="width:160px;"><?php esc_html_e( 'Category', 'cookie-consent-manager' ); ?></th></tr></thead>
			<tbody id="ccm-pattern-rows">
			<?php
			$patterns = ! empty( $settings['auto_patterns'] ) ? $settings['auto_patterns'] : CCM_Auto_Blocker::default_patterns();
			foreach ( $patterns as $p ) :
			?>
				<tr>
					<td><input type="text" name="ccm_settings[pattern_values][]" value="<?php echo esc_attr( $p['pattern'] ); ?>" class="regular-text" /></td>
					<td>
						<select name="ccm_settings[pattern_categories][]">
							<?php foreach ( array( 'analytics', 'marketing', 'preferences' ) as $cat ) : ?>
								<option value="<?php echo esc_attr( $cat ); ?>" <?php selected( $p['category'], $cat ); ?>><?php echo esc_html( ucfirst( $cat ) ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p><button type="button" class="button" id="ccm-add-pattern-row">+ <?php esc_html_e( 'Add pattern', 'cookie-consent-manager' ); ?></button></p>

		<h2><?php esc_html_e( 'Manual Script Mapping (advanced)', 'cookie-consent-manager' ); ?></h2>
		<p><?php esc_html_e( 'For scripts you enqueue yourself via wp_enqueue_script(), map the handle to a category so this plugin blocks it too.', 'cookie-consent-manager' ); ?></p>
		<table class="widefat" style="max-width:700px;">
			<thead><tr><th><?php esc_html_e( 'Script handle', 'cookie-consent-manager' ); ?></th><th style="width:160px;"><?php esc_html_e( 'Category', 'cookie-consent-manager' ); ?></th></tr></thead>
			<tbody id="ccm-handle-rows">
			<?php foreach ( $settings['script_map'] ?? array() as $handle => $cat ) : ?>
				<tr>
					<td><input type="text" name="ccm_settings[script_handles][]" value="<?php echo esc_attr( $handle ); ?>" class="regular-text" /></td>
					<td>
						<select name="ccm_settings[script_categories][]">
							<?php foreach ( array( 'preferences', 'analytics', 'marketing' ) as $c ) : ?>
								<option value="<?php echo esc_attr( $c ); ?>" <?php selected( $cat, $c ); ?>><?php echo esc_html( ucfirst( $c ) ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p><button type="button" class="button" id="ccm-add-handle-row">+ <?php esc_html_e( 'Add handle', 'cookie-consent-manager' ); ?></button></p>

		<h2><?php esc_html_e( 'Danger Zone', 'cookie-consent-manager' ); ?></h2>
		<label>
			<input type="checkbox" name="ccm_settings[delete_data_on_uninstall]" value="1" <?php checked( ! empty( $settings['delete_data_on_uninstall'] ) ); ?> />
			<?php esc_html_e( 'Delete all settings and consent logs when this plugin is uninstalled', 'cookie-consent-manager' ); ?>
		</label>
		<p class="description"><?php esc_html_e( 'Leave unchecked if you may need the consent log for a compliance audit after removing the plugin.', 'cookie-consent-manager' ); ?></p>

		<?php submit_button(); ?>
	</form>
</div>
<script>
document.getElementById('ccm-add-pattern-row').addEventListener('click', function () {
	var row = document.querySelector('#ccm-pattern-rows tr').cloneNode(true);
	row.querySelectorAll('input').forEach(function (i) { i.value = ''; });
	document.getElementById('ccm-pattern-rows').appendChild(row);
});
document.getElementById('ccm-add-handle-row').addEventListener('click', function () {
	var tbody = document.getElementById('ccm-handle-rows');
	var row = document.createElement('tr');
	row.innerHTML = '<td><input type="text" name="ccm_settings[script_handles][]" class="regular-text" /></td>' +
		'<td><select name="ccm_settings[script_categories][]">' +
		'<option value="preferences">Preferences</option><option value="analytics">Analytics</option><option value="marketing">Marketing</option>' +
		'</select></td>';
	tbody.appendChild(row);
});
</script>
