<?php
/**
 * D-04 My patients.
 *
 * @var WP_User $user
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$doc = MHC_Access::approved_doctor( (int) $user->ID );
if ( ! is_array( $doc ) && current_user_can( 'manage_options' ) ) {
	$doc = MHC_Access::doctor_row( (int) $user->ID );
}
$doctor_id = is_array( $doc ) ? (int) ( $doc['id'] ?? 0 ) : 0;
$filter    = isset( $_GET['mhc_filter'] ) ? sanitize_key( wp_unslash( (string) $_GET['mhc_filter'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$q         = isset( $_GET['mhc_q'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['mhc_q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$page_n    = isset( $_GET['mhc_p'] ) ? max( 1, absint( $_GET['mhc_p'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$result    = MHC_Doctor_Patients::query( $doctor_id, $filter, $q, $page_n, 20 );
$filters   = MHC_Doctor_Patients::filters();
$counts    = $result['counts'];
$fa        = static function ( $n ) {
	$s = (string) (int) $n;
	return class_exists( 'MNS_Format', false ) ? MNS_Format::digits( $s ) : $s;
};
$base = MHC_Pages::panel_url( 'doctor', 'patients' );
?>
<header class="mns-page-header">
	<div class="arp-refs__head mns-page-header__row">
		<div class="arp-refs__intro mns-page-header__intro">
			<h1 class="arp-refs__title mns-page-header__title">
				<span class="arp-refs__title-icon mns-page-header__title-icon" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'users' ) : mhc_icon( 'stethoscope' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="arp-refs__title-text mns-page-header__title-text"><?php echo esc_html__( 'بیماران من', 'medyar-health-clubs' ); ?></span>
			</h1>
			<p class="arp-refs__lead mns-page-header__lead"><?php echo esc_html__( 'همهٔ بیمارانی که با لینک شما آمده‌اند یا به شما سپرده شده‌اند.', 'medyar-health-clubs' ); ?></p>
		</div>
	</div>
</header>

<div class="bp-between" style="margin-bottom:16px;gap:12px;flex-wrap:wrap">
	<div class="bp-chips" data-mhc-patient-filters>
		<?php foreach ( $filters as $key => $meta ) : ?>
			<?php
			$url = add_query_arg(
				array(
					'mhc_filter' => $key,
					'mhc_q'      => $q,
					'mhc_p'      => 1,
				),
				$base
			);
			$n = (int) ( $counts[ $key ] ?? 0 );
			$label = (string) $meta['label'] . ' · ' . $fa( $n );
			?>
			<a class="bp-chip<?php echo ( $filter === $key ) ? ' is-on' : ''; ?>" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a>
		<?php endforeach; ?>
	</div>
	<form method="get" action="<?php echo esc_url( $base ); ?>" class="mns-na" style="width:min(260px,100%)" data-mhc-patient-search>
		<input type="hidden" name="mhc_panel" value="doctor">
		<input type="hidden" name="mhc_page" value="patients">
		<input type="hidden" name="mhc_filter" value="<?php echo esc_attr( $filter ); ?>">
		<label class="mns-field-block"><span class="arp-field-block__control"><span class="arp-field-block__icon" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'search' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><input type="search" name="mhc_q" value="<?php echo esc_attr( $q ); ?>" placeholder="<?php echo esc_attr__( 'جست‌وجوی نام یا موبایل', 'medyar-health-clubs' ); ?>"></span></label>
	</form>
</div>

<div class="bp-card bp-card--flush">
	<div class="bp-table-wrap">
		<table class="bp-table">
			<thead>
				<tr>
					<th><?php echo esc_html__( 'بیمار', 'medyar-health-clubs' ); ?></th>
					<th><?php echo esc_html__( 'وضعیت دوره', 'medyar-health-clubs' ); ?></th>
					<th><?php echo esc_html__( 'جزئیات', 'medyar-health-clubs' ); ?></th>
					<th><?php echo esc_html__( 'آخرین تغییر', 'medyar-health-clubs' ); ?></th>
					<th></th>
				</tr>
			</thead>
			<tbody>
			<?php if ( ! $result['rows'] ) : ?>
				<tr><td colspan="5" class="bp-muted" style="padding:24px"><?php echo esc_html__( 'بیماری با این فیلتر پیدا نشد.', 'medyar-health-clubs' ); ?></td></tr>
			<?php else : ?>
				<?php foreach ( $result['rows'] as $row ) : ?>
					<?php
					$updated = (string) ( $row['updated'] ?? '' );
					$updated_fa = $updated;
					if ( $updated && class_exists( 'MNS_Format', false ) && is_callable( array( 'MNS_Format', 'jdate_short' ) ) ) {
						$ts = strtotime( $updated . ' UTC' );
						$updated_fa = $ts ? MNS_Format::jdate_short( $ts ) : $updated;
					}
					$badge_class = '';
					if ( ! empty( $row['reviewable'] ) ) {
						$badge_class = ' bp-badge--navy';
					} elseif ( in_array( (string) ( $row['status'] ?? '' ), array( 'pending_payment', 'awaiting_doctor' ), true ) ) {
						$badge_class = ' bp-badge--warn';
					} elseif ( in_array( (string) ( $row['status'] ?? '' ), array( 'closed', 'expired', 'awaiting_result' ), true ) ) {
						$badge_class = ' bp-badge--muted';
					}
					?>
					<tr>
						<td>
							<b style="color:var(--mns-heading)"><?php echo esc_html( (string) ( $row['name'] ?? '' ) ); ?></b>
							<?php if ( ! empty( $row['meta'] ) ) : ?>
								<div class="bp-small"><?php echo esc_html( (string) $row['meta'] ); ?></div>
							<?php endif; ?>
						</td>
						<td><span class="bp-badge<?php echo esc_attr( $badge_class ); ?>"><?php echo esc_html( (string) ( $row['badge'] ?? '' ) ); ?></span></td>
						<td class="bp-small"><?php echo esc_html( (string) ( $row['detail'] ?? '' ) ); ?></td>
						<td class="bp-small"><?php echo esc_html( $updated_fa ); ?></td>
						<td>
							<?php if ( ! empty( $row['reviewable'] ) ) : ?>
								<a class="bp-btn bp-btn--sm bp-btn--primary" href="<?php echo esc_url( (string) ( $row['url'] ?? '#' ) ); ?>"><?php echo esc_html__( 'بررسی و نسخه', 'medyar-health-clubs' ); ?></a>
							<?php else : ?>
								<a class="bp-btn bp-btn--sm bp-btn--quiet" href="<?php echo esc_url( (string) ( $row['url'] ?? '#' ) ); ?>"><?php echo esc_html__( 'مشاهده', 'medyar-health-clubs' ); ?></a>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
			</tbody>
		</table>
	</div>
</div>

<?php if ( (int) $result['pages'] > 1 ) : ?>
	<nav class="bp-pager" style="margin-top:16px;display:flex;gap:8px;justify-content:center;flex-wrap:wrap" aria-label="<?php echo esc_attr__( 'صفحه‌بندی', 'medyar-health-clubs' ); ?>">
		<?php for ( $i = 1; $i <= (int) $result['pages']; $i++ ) : ?>
			<?php
			$url = add_query_arg(
				array(
					'mhc_filter' => $filter,
					'mhc_q'      => $q,
					'mhc_p'      => $i,
				),
				$base
			);
			?>
			<a class="bp-chip<?php echo ( $i === $page_n ) ? ' is-on' : ''; ?>" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $fa( $i ) ); ?></a>
		<?php endfor; ?>
	</nav>
<?php endif; ?>
