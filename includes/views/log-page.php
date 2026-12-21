<?php
/**
 * Consent log screen.
 *
 * @var array  $filters
 * @var int    $paged
 * @var array  $logs
 * @var int    $total
 * @var array  $stats
 * @var array  $settings
 * @var array  $cf_status
 * @var int    $per_page
 */
if ( ! defined( 'ABSPATH' ) ) exit;

$counts     = $stats['by_method'];
$decided    = array_sum( $counts );
$pct        = function ( $n ) use ( $decided ) {
	return $decided ? (int) round( $n / $decided * 100 ) : 0;
};
$method_labels = array(
	'accept_all' => __( 'Accepted all', 'cookie-consent-manager' ),
	'reject_all' => __( 'Rejected', 'cookie-consent-manager' ),
	'custom'     => __( 'Customized', 'cookie-consent-manager' ),
);

$query_filters = array_filter( array(
	'cocoman_method' => $filters['method'],
	'cocoman_region' => $filters['region'],
	'cocoman_from'   => $filters['from'],
	'cocoman_to'     => $filters['to'],
	'cocoman_search' => $filters['search'],
) );
$has_filters = ! empty( $query_filters );
$export_url  = wp_nonce_url( Cocoman_Admin::page_url( Cocoman_Admin::LOG_SLUG, array_merge( $query_filters, array( 'cocoman_export' => 'csv' ) ) ), 'cocoman_export_csv' );
$reset_url   = Cocoman_Admin::page_url( Cocoman_Admin::LOG_SLUG );
$date_format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
$total_pages = (int) ceil( $total / $per_page );

$cocoman_current_page = Cocoman_Admin::LOG_SLUG;
?>
<div class="wrap cocoman-wrap">
	<?php include COCOMAN_PLUGIN_DIR . 'includes/views/partials/header.php'; ?>

	<div class="cocoman-page-intro">
		<p><?php esc_html_e( 'Audit trail of every consent decision: when it was made, what was allowed, how, and under which policy version. Export it if a regulator or client asks for proof.', 'cookie-consent-manager' ); ?></p>
		<a href="<?php echo esc_url( $export_url ); ?>" class="button button-primary cocoman-export-btn">
			<svg viewBox="0 0 20 20" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M9.25 3h1.5v7.19l2.47-2.47 1.06 1.06L10 13.06 5.72 8.78l1.06-1.06 2.47 2.47V3ZM4 14.5h1.5V16h9v-1.5H16V17.5H4v-3Z"/></svg>
			<?php echo $has_filters ? esc_html__( 'Export filtered CSV', 'cookie-consent-manager' ) : esc_html__( 'Export CSV', 'cookie-consent-manager' ); ?>
		</a>
	</div>

	<?php if ( $cf_status['header_present'] && 'cloudflare' !== $settings['ip_source'] ) : ?>
		<div class="cocoman-alert cocoman-alert-warning">
			<p>
				<?php esc_html_e( 'This site appears to be behind Cloudflare, but the IP source is not set to Cloudflare. Consent logging may be rate-limited for all visitors.', 'cookie-consent-manager' ); ?>
				<a href="<?php echo esc_url( Cocoman_Admin::page_url( Cocoman_Admin::SETTINGS_SLUG, array( 'cocoman_tab' => 'advanced' ) ) ); ?>"><?php esc_html_e( 'Fix it in Advanced settings', 'cookie-consent-manager' ); ?></a>
			</p>
		</div>
	<?php endif; ?>

	<div class="cocoman-stats">
		<div class="cocoman-stat">
			<span class="cocoman-stat-label"><?php esc_html_e( 'Total decisions', 'cookie-consent-manager' ); ?></span>
			<span class="cocoman-stat-value"><?php echo esc_html( number_format_i18n( $stats['total'] ) ); ?></span>
			<span class="cocoman-stat-meta">
				<?php
				if ( $stats['oldest_utc'] ) {
					/* translators: %s: date */
					printf( esc_html__( 'Since %s', 'cookie-consent-manager' ), esc_html( wp_date( get_option( 'date_format' ), strtotime( $stats['oldest_utc'] . ' UTC' ) ) ) );
				} else {
					esc_html_e( 'No decisions yet', 'cookie-consent-manager' );
				}
				?>
			</span>
		</div>
		<?php foreach ( $method_labels as $method => $label ) : ?>
			<div class="cocoman-stat cocoman-stat-<?php echo esc_attr( $method ); ?>">
				<span class="cocoman-stat-label"><?php echo esc_html( $label ); ?></span>
				<span class="cocoman-stat-value"><?php echo esc_html( $pct( $counts[ $method ] ) ); ?><small>%</small></span>
				<span class="cocoman-stat-meta">
					<?php
					/* translators: %s: number of decisions */
					printf( esc_html( _n( '%s decision', '%s decisions', $counts[ $method ], 'cookie-consent-manager' ) ), esc_html( number_format_i18n( $counts[ $method ] ) ) );
					?>
				</span>
				<span class="cocoman-meter" aria-hidden="true"><i style="width:<?php echo esc_attr( $pct( $counts[ $method ] ) ); ?>%"></i></span>
			</div>
		<?php endforeach; ?>
	</div>

	<?php if ( $stats['total'] > 0 && 0 === $stats['with_region'] && empty( $settings['region_detection'] ) ) : ?>
		<p class="cocoman-help cocoman-region-note">
			<?php esc_html_e( 'Region isn’t being recorded. If your site is behind Cloudflare or another geo-aware CDN, you can turn it on under Advanced settings.', 'cookie-consent-manager' ); ?>
		</p>
	<?php endif; ?>

	<div class="cocoman-card cocoman-log-card">
		<form method="get" class="cocoman-filters" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="<?php echo esc_attr( Cocoman_Admin::LOG_SLUG ); ?>">
			<div class="cocoman-field">
				<label for="cocoman_search"><?php esc_html_e( 'Consent ID', 'cookie-consent-manager' ); ?></label>
				<input type="search" id="cocoman_search" name="cocoman_search" value="<?php echo esc_attr( $filters['search'] ); ?>" placeholder="<?php esc_attr_e( 'Full or partial ID', 'cookie-consent-manager' ); ?>">
			</div>
			<div class="cocoman-field">
				<label for="cocoman_method"><?php esc_html_e( 'Decision', 'cookie-consent-manager' ); ?></label>
				<select name="cocoman_method" id="cocoman_method">
					<option value=""><?php esc_html_e( 'All', 'cookie-consent-manager' ); ?></option>
					<?php foreach ( $method_labels as $val => $label ) : ?>
						<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $filters['method'], $val ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<div class="cocoman-field cocoman-field-xs">
				<label for="cocoman_region"><?php esc_html_e( 'Region', 'cookie-consent-manager' ); ?></label>
				<input type="text" id="cocoman_region" name="cocoman_region" value="<?php echo esc_attr( $filters['region'] ); ?>" placeholder="NG" maxlength="2" autocomplete="off">
			</div>
			<div class="cocoman-field">
				<label for="cocoman_from"><?php esc_html_e( 'From', 'cookie-consent-manager' ); ?></label>
				<input type="date" id="cocoman_from" name="cocoman_from" value="<?php echo esc_attr( $filters['from'] ); ?>">
			</div>
			<div class="cocoman-field">
				<label for="cocoman_to"><?php esc_html_e( 'To', 'cookie-consent-manager' ); ?></label>
				<input type="date" id="cocoman_to" name="cocoman_to" value="<?php echo esc_attr( $filters['to'] ); ?>">
			</div>
			<div class="cocoman-filter-actions">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Apply filters', 'cookie-consent-manager' ); ?></button>
				<?php if ( $has_filters ) : ?>
					<a href="<?php echo esc_url( $reset_url ); ?>" class="button"><?php esc_html_e( 'Clear', 'cookie-consent-manager' ); ?></a>
				<?php endif; ?>
			</div>
		</form>

		<div class="cocoman-table-meta">
			<?php
			/* translators: %s: number of entries */
			printf( esc_html( _n( '%s entry', '%s entries', $total, 'cookie-consent-manager' ) ), esc_html( number_format_i18n( $total ) ) );
			if ( $has_filters ) {
				echo ' · ' . esc_html__( 'filtered', 'cookie-consent-manager' );
			}
			?>
		</div>

		<table class="cocoman-table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Date', 'cookie-consent-manager' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Decision', 'cookie-consent-manager' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Allowed', 'cookie-consent-manager' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Consent ID', 'cookie-consent-manager' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Region', 'cookie-consent-manager' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Policy', 'cookie-consent-manager' ); ?></th>
					<th scope="col"><?php esc_html_e( 'IP hash', 'cookie-consent-manager' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php if ( empty( $logs ) ) : ?>
				<tr class="cocoman-empty-row"><td colspan="7">
					<div class="cocoman-empty">
						<svg viewBox="0 0 24 24" width="36" height="36" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2a10 10 0 1 0 10 10 4 4 0 0 1-5-5 4 4 0 0 1-5-5"/><path d="M8.5 8.5v.01M16 15.5v.01M12 12v.01M11 17v.01M7 14v.01"/></svg>
						<strong><?php echo $stats['total'] > 0 ? esc_html__( 'No entries match these filters', 'cookie-consent-manager' ) : esc_html__( 'No consent decisions logged yet', 'cookie-consent-manager' ); ?></strong>
						<span><?php echo $stats['total'] > 0 ? esc_html__( 'Try a wider date range or clear the filters.', 'cookie-consent-manager' ) : esc_html__( 'Entries appear here as soon as visitors choose in the banner.', 'cookie-consent-manager' ); ?></span>
					</div>
				</td></tr>
			<?php else : foreach ( $logs as $log ) :
				$cats    = json_decode( $log->categories, true );
				$allowed = is_array( $cats ) ? array_keys( array_filter( $cats ) ) : array();
				$method  = in_array( $log->consent_method, Cocoman_DB::METHODS, true ) ? $log->consent_method : 'custom';
				?>
				<tr>
					<td data-label="<?php esc_attr_e( 'Date', 'cookie-consent-manager' ); ?>"><span class="cocoman-nowrap"><?php echo esc_html( Cocoman_DB::row_local( $log, $date_format ) ); ?></span></td>
					<td data-label="<?php esc_attr_e( 'Decision', 'cookie-consent-manager' ); ?>"><span class="cocoman-badge cocoman-badge-<?php echo esc_attr( $method ); ?>"><?php echo esc_html( $method_labels[ $method ] ); ?></span></td>
					<td data-label="<?php esc_attr_e( 'Allowed', 'cookie-consent-manager' ); ?>">
						<span class="cocoman-pills">
							<?php foreach ( $allowed as $cocoman_cat ) : ?>
								<span class="cocoman-pill"><?php echo esc_html( isset( $settings['categories'][ $cocoman_cat ]['label'] ) ? $settings['categories'][ $cocoman_cat ]['label'] : $cocoman_cat ); ?></span>
							<?php endforeach; ?>
						</span>
					</td>
					<td data-label="<?php esc_attr_e( 'Consent ID', 'cookie-consent-manager' ); ?>">
						<span class="cocoman-copy-wrap">
							<code class="cocoman-mono" title="<?php echo esc_attr( $log->consent_uuid ); ?>"><?php echo esc_html( substr( $log->consent_uuid, 0, 8 ) ); ?>…</code>
							<button type="button" class="cocoman-copy-btn cocoman-copy-icon" data-copy="<?php echo esc_attr( $log->consent_uuid ); ?>" aria-label="<?php esc_attr_e( 'Copy full consent ID', 'cookie-consent-manager' ); ?>">
								<svg viewBox="0 0 20 20" width="14" height="14" aria-hidden="true"><path fill="currentColor" d="M7 2.5h8A1.5 1.5 0 0 1 16.5 4v9a1.5 1.5 0 0 1-1.5 1.5H7A1.5 1.5 0 0 1 5.5 13V4A1.5 1.5 0 0 1 7 2.5Zm0 1.5v9h8V4H7ZM3.5 6H5v9.5h7.5V17H5a1.5 1.5 0 0 1-1.5-1.5V6Z"/></svg>
							</button>
						</span>
					</td>
					<td data-label="<?php esc_attr_e( 'Region', 'cookie-consent-manager' ); ?>"><?php echo $log->region ? esc_html( $log->region ) : '<span class="cocoman-muted">—</span>'; ?></td>
					<td data-label="<?php esc_attr_e( 'Policy', 'cookie-consent-manager' ); ?>"><span class="cocoman-mono">v<?php echo esc_html( $log->policy_version ); ?></span></td>
					<td data-label="<?php esc_attr_e( 'IP hash', 'cookie-consent-manager' ); ?>">
						<span class="cocoman-copy-wrap">
							<code class="cocoman-mono" title="<?php echo esc_attr( $log->ip_hash ); ?>"><?php echo esc_html( substr( $log->ip_hash, 0, 10 ) ); ?>…</code>
							<button type="button" class="cocoman-copy-btn cocoman-copy-icon" data-copy="<?php echo esc_attr( $log->ip_hash ); ?>" aria-label="<?php esc_attr_e( 'Copy full IP hash', 'cookie-consent-manager' ); ?>">
								<svg viewBox="0 0 20 20" width="14" height="14" aria-hidden="true"><path fill="currentColor" d="M7 2.5h8A1.5 1.5 0 0 1 16.5 4v9a1.5 1.5 0 0 1-1.5 1.5H7A1.5 1.5 0 0 1 5.5 13V4A1.5 1.5 0 0 1 7 2.5Zm0 1.5v9h8V4H7ZM3.5 6H5v9.5h7.5V17H5a1.5 1.5 0 0 1-1.5-1.5V6Z"/></svg>
							</button>
						</span>
					</td>
				</tr>
			<?php endforeach; endif; ?>
			</tbody>
		</table>

		<?php if ( $total_pages > 1 ) : ?>
			<nav class="cocoman-pagination" aria-label="<?php esc_attr_e( 'Log pages', 'cookie-consent-manager' ); ?>">
				<?php
				echo wp_kses_post( paginate_links( array(
					'base'      => add_query_arg( 'paged', '%#%', Cocoman_Admin::page_url( Cocoman_Admin::LOG_SLUG, $query_filters ) ),
					'format'    => '',
					'current'   => min( $paged, $total_pages ),
					'total'     => $total_pages,
					'mid_size'  => 1,
					'end_size'  => 1,
					'prev_text' => '‹ ' . __( 'Previous', 'cookie-consent-manager' ),
					'next_text' => __( 'Next', 'cookie-consent-manager' ) . ' ›',
				) ) );
				?>
			</nav>
		<?php endif; ?>
	</div>
</div>
