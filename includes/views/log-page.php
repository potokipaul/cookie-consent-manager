<?php if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! function_exists( 'ccm_stat_count' ) ) {
	function ccm_stat_count( $by_method, $method ) {
		foreach ( $by_method as $row ) {
			if ( $row['consent_method'] === $method ) return (int) $row['cnt'];
		}
		return 0;
	}
}

$accept_count = ccm_stat_count( $stats['by_method'], 'accept_all' );
$reject_count = ccm_stat_count( $stats['by_method'], 'reject_all' );
$custom_count = ccm_stat_count( $stats['by_method'], 'custom' );
$decided      = $accept_count + $reject_count + $custom_count;
$accept_pct   = $decided ? round( $accept_count / $decided * 100 ) : 0;

$query_filters = array(
	'ccm_method' => $filters['method'],
	'ccm_region' => $filters['region'],
	'ccm_from'   => $filters['from'],
	'ccm_to'     => $filters['to'],
	'ccm_search' => $filters['search'],
);
$export_url = wp_nonce_url(
	add_query_arg( array_filter( array_merge( $query_filters, array( 'ccm_export' => 'csv' ) ) ), admin_url( 'options-general.php?page=ccm-consent-log' ) ),
	'ccm_export_csv'
);
$reset_url = admin_url( 'options-general.php?page=ccm-consent-log' );
?>
<div class="wrap">
	<h1 style="display:flex;align-items:center;gap:14px;">
		<?php esc_html_e( 'Consent Log', 'cookie-consent-manager' ); ?>
		<a href="<?php echo esc_url( $export_url ); ?>" class="page-title-action"><?php esc_html_e( 'Export CSV', 'cookie-consent-manager' ); ?></a>
	</h1>
	<p><?php esc_html_e( 'Audit trail of every consent decision — timestamp, categories accepted, method, and the exact policy version shown. Export it directly if this is ever requested for a compliance review.', 'cookie-consent-manager' ); ?></p>

	<div class="ccm-stats-grid">
		<div class="ccm-stat-card">
			<div class="ccm-stat-value"><?php echo esc_html( number_format_i18n( $stats['total'] ) ); ?></div>
			<div class="ccm-stat-label"><?php esc_html_e( 'Total logged', 'cookie-consent-manager' ); ?></div>
		</div>
		<div class="ccm-stat-card ccm-accent">
			<div class="ccm-stat-value"><?php echo esc_html( $accept_pct ); ?>%</div>
			<div class="ccm-stat-label"><?php esc_html_e( 'Accepted all', 'cookie-consent-manager' ); ?></div>
		</div>
		<div class="ccm-stat-card">
			<div class="ccm-stat-value"><?php echo esc_html( number_format_i18n( $reject_count ) ); ?></div>
			<div class="ccm-stat-label"><?php esc_html_e( 'Rejected non-essential', 'cookie-consent-manager' ); ?></div>
		</div>
		<div class="ccm-stat-card">
			<div class="ccm-stat-value"><?php echo esc_html( number_format_i18n( $custom_count ) ); ?></div>
			<div class="ccm-stat-label"><?php esc_html_e( 'Customized', 'cookie-consent-manager' ); ?></div>
		</div>
		<div class="ccm-stat-card">
			<div class="ccm-stat-value" style="font-size:15px;">
				<?php
				if ( $stats['oldest'] ) {
					echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $stats['oldest'] ) ) );
				} else {
					echo '—';
				}
				?>
			</div>
			<div class="ccm-stat-label"><?php esc_html_e( 'Logging since', 'cookie-consent-manager' ); ?></div>
		</div>
	</div>

	<?php if ( $stats['total'] > 0 && 0 === $stats['with_region'] ) : ?>
	<div class="ccm-region-notice">
		<?php esc_html_e( 'No region has been recorded yet. Region detection is off by default and only reads a CDN header (like Cloudflare\'s CF-IPCountry) once you\'ve confirmed it in Settings > Cookie Consent > Region Detection — trusting it without confirming first would let a visitor fake their own region.', 'cookie-consent-manager' ); ?>
	</div>
	<?php endif; ?>

	<form method="get" class="ccm-filter-bar">
		<input type="hidden" name="page" value="ccm-consent-log" />
		<div class="ccm-filter-field">
			<label for="ccm_method"><?php esc_html_e( 'Method', 'cookie-consent-manager' ); ?></label>
			<select name="ccm_method" id="ccm_method">
				<option value=""><?php esc_html_e( 'All', 'cookie-consent-manager' ); ?></option>
				<?php foreach ( array( 'accept_all' => 'Accept All', 'reject_all' => 'Reject Non-Essential', 'custom' => 'Custom' ) as $val => $label ) : ?>
					<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $filters['method'], $val ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<div class="ccm-filter-field">
			<label for="ccm_region"><?php esc_html_e( 'Region', 'cookie-consent-manager' ); ?></label>
			<input type="text" id="ccm_region" name="ccm_region" value="<?php echo esc_attr( $filters['region'] ); ?>" placeholder="e.g. NG, US" maxlength="2" style="width:80px;" />
		</div>
		<div class="ccm-filter-field">
			<label for="ccm_from"><?php esc_html_e( 'From', 'cookie-consent-manager' ); ?></label>
			<input type="date" id="ccm_from" name="ccm_from" value="<?php echo esc_attr( $filters['from'] ); ?>" />
		</div>
		<div class="ccm-filter-field">
			<label for="ccm_to"><?php esc_html_e( 'To', 'cookie-consent-manager' ); ?></label>
			<input type="date" id="ccm_to" name="ccm_to" value="<?php echo esc_attr( $filters['to'] ); ?>" />
		</div>
		<div class="ccm-filter-field">
			<label for="ccm_search"><?php esc_html_e( 'Consent ID', 'cookie-consent-manager' ); ?></label>
			<input type="text" id="ccm_search" name="ccm_search" value="<?php echo esc_attr( $filters['search'] ); ?>" placeholder="paste full or partial ID" />
		</div>
		<div class="ccm-filter-actions">
			<a href="<?php echo esc_url( $reset_url ); ?>" class="button"><?php esc_html_e( 'Reset', 'cookie-consent-manager' ); ?></a>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Filter', 'cookie-consent-manager' ); ?></button>
		</div>
	</form>

	<div class="ccm-log-table-wrap">
		<table class="widefat">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Date', 'cookie-consent-manager' ); ?></th>
					<th><?php esc_html_e( 'Consent ID', 'cookie-consent-manager' ); ?></th>
					<th><?php esc_html_e( 'Region', 'cookie-consent-manager' ); ?></th>
					<th><?php esc_html_e( 'Categories accepted', 'cookie-consent-manager' ); ?></th>
					<th><?php esc_html_e( 'Method', 'cookie-consent-manager' ); ?></th>
					<th><?php esc_html_e( 'Policy v', 'cookie-consent-manager' ); ?></th>
					<th><?php esc_html_e( 'IP hash', 'cookie-consent-manager' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php if ( empty( $logs ) ) : ?>
				<tr><td colspan="7">
					<div class="ccm-empty-state">
						<?php echo esc_html( $stats['total'] > 0
							? __( 'No consent events match these filters.', 'cookie-consent-manager' )
							: __( 'No consent events logged yet.', 'cookie-consent-manager' )
						); ?>
					</div>
				</td></tr>
			<?php else : foreach ( $logs as $log ) :
				$cats = json_decode( $log->categories, true );
				$accepted_cats = $cats ? array_keys( array_filter( $cats ) ) : array();
			?>
				<tr>
					<td><?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $log->created_at ) ) ); ?></td>
					<td>
						<span class="ccm-copy-wrap">
							<code class="ccm-mono" title="<?php echo esc_attr( $log->consent_uuid ); ?>"><?php echo esc_html( $log->consent_uuid ); ?></code>
							<button type="button" class="ccm-copy-btn" data-copy="<?php echo esc_attr( $log->consent_uuid ); ?>" data-label="📋" title="<?php esc_attr_e( 'Copy full consent ID', 'cookie-consent-manager' ); ?>">📋</button>
						</span>
					</td>
					<td><?php echo $log->region ? esc_html( $log->region ) : '<span style="opacity:.4;">—</span>'; ?></td>
					<td>
						<?php foreach ( $accepted_cats as $cat ) : ?>
							<span class="ccm-cat-pill"><?php echo esc_html( $cat ); ?></span>
						<?php endforeach; ?>
					</td>
					<td><span class="ccm-badge ccm-badge-<?php echo esc_attr( $log->consent_method ); ?>"><?php echo esc_html( str_replace( '_', ' ', $log->consent_method ) ); ?></span></td>
					<td><?php echo esc_html( $log->policy_version ); ?></td>
					<td>
						<span class="ccm-copy-wrap">
							<code class="ccm-mono" title="<?php echo esc_attr( $log->ip_hash ); ?>"><?php echo esc_html( substr( $log->ip_hash, 0, 20 ) ); ?>&hellip;</code>
							<button type="button" class="ccm-copy-btn" data-copy="<?php echo esc_attr( $log->ip_hash ); ?>" data-label="📋" title="<?php esc_attr_e( 'Copy full IP hash', 'cookie-consent-manager' ); ?>">📋</button>
						</span>
					</td>
				</tr>
			<?php endforeach; endif; ?>
			</tbody>
		</table>
	</div>

	<?php
	$total_pages = (int) ceil( $total / 20 );
	if ( $total_pages > 1 ) :
		$current = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
	?>
	<div class="ccm-pagination">
		<?php for ( $i = 1; $i <= $total_pages; $i++ ) : ?>
			<?php if ( $current === $i ) : ?>
				<span class="ccm-current"><?php echo esc_html( $i ); ?></span>
			<?php else : ?>
				<a href="<?php echo esc_url( add_query_arg( 'paged', $i ) ); ?>"><?php echo esc_html( $i ); ?></a>
			<?php endif; ?>
		<?php endfor; ?>
	</div>
	<?php endif; ?>
</div>
