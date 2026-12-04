<?php
/**
 * D-09 Doctor finance — ARP commissions-like filters + table.
 *
 * @var WP_User $user
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $wpdb;
$doc = $wpdb->get_row(
	$wpdb->prepare( 'SELECT * FROM ' . MHC_DB::table( 'doctors' ) . ' WHERE user_id=%d LIMIT 1', (int) $user->ID ), // phpcs:ignore
	ARRAY_A
);
$did = (int) ( $doc['id'] ?? 0 );

$status = isset( $_GET['mhc_st'] ) ? sanitize_key( wp_unslash( (string) $_GET['mhc_st'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$from_j = isset( $_GET['mhc_from'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['mhc_from'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$to_j   = isset( $_GET['mhc_to'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['mhc_to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$page   = isset( $_GET['mhc_p'] ) ? max( 1, absint( $_GET['mhc_p'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

$from_g = '';
$to_g   = '';
$parse_j = static function ( string $j ) {
	$j = class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'to_latin_digits' ) )
		? MNS_Format::to_latin_digits( $j )
		: $j;
	$p = preg_split( '#[/\-.]#', $j );
	if ( 3 !== count( (array) $p ) || ! class_exists( 'MNS_Format' ) || ! is_callable( array( 'MNS_Format', 'j2g' ) ) ) {
		return '';
	}
	list( $y, $m, $d ) = array_map( 'intval', $p );
	$g = MNS_Format::j2g( $y, $m, $d );
	return sprintf( '%04d-%02d-%02d', $g[0], $g[1], $g[2] );
};
if ( $from_j ) {
	$from_g = $parse_j( $from_j );
}
if ( $to_j ) {
	$to_g = $parse_j( $to_j );
}

$list = $did > 0
	? MHC_Earnings::list_for_doctor(
		$did,
		array(
			'status' => $status,
			'from'   => $from_g,
			'to'     => $to_g,
			'page'   => $page,
		)
	)
	: array( 'rows' => array(), 'total' => 0, 'page' => 1, 'pages' => 1 );

$fa = static function ( $n ) {
	$s = (string) $n;
	if ( class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'digits' ) ) ) {
		return MNS_Format::digits( $s );
	}
	return $s;
};
$base = MHC_Pages::panel_url( 'doctor', 'finance' );
$wallet_url = function_exists( 'wc_get_account_endpoint_url' )
	? wc_get_account_endpoint_url( 'wallet' )
	: home_url( '/my-account/wallet/' );
$has_filters = ( '' !== $status || '' !== $from_j || '' !== $to_j );

$ph_from = '۱۴۰۵/۰۱/۰۱';
$ph_to   = '۱۴۰۵/۱۲/۲۹';
if ( class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'jdate_short' ) ) ) {
	$today = MNS_Format::jdate_short( gmdate( 'Y-m-d H:i:s' ) );
	if ( $today ) {
		$ph_to = $today;
	}
}
?>
<section class="arp-refs arp-comm" dir="rtl">
	<header class="arp-refs__head">
		<div class="arp-refs__intro">
			<h1 class="arp-refs__title">
				<span class="arp-refs__title-icon" aria-hidden="true"><?php echo mhc_icon( 'wallet' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="arp-refs__title-text"><?php echo esc_html__( 'مالی', 'medyar-health-clubs' ); ?></span>
			</h1>
			<p class="arp-refs__lead"><?php echo esc_html__( 'سهم شما از هر دوره و وضعیت واریز آن به کیف پول مدیار', 'medyar-health-clubs' ); ?></p>
		</div>
		<a class="mns-submit-btn" style="width:auto" href="<?php echo esc_url( $wallet_url ); ?>"><?php echo esc_html__( 'برداشت از کیف پول', 'medyar-health-clubs' ); ?></a>
	</header>

	<form class="arp-card arp-refs-filters arp-refs-filters--3" method="get" action="<?php echo esc_url( $base ); ?>" role="search">
		<input type="hidden" name="mhc_panel" value="doctor" />
		<input type="hidden" name="mhc_page" value="finance" />

		<label class="arp-field-block">
			<span class="arp-field-block__label"><?php echo esc_html__( 'تاریخ', 'medyar-health-clubs' ); ?></span>
			<span class="arp-field-block__control arp-field-block__control--range">
				<span class="arp-field-block__icon" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'calendar' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<input type="text" name="mhc_from" value="<?php echo esc_attr( $from_j ); ?>" placeholder="<?php echo esc_attr( $ph_from ); ?>" readonly autocomplete="off" data-mns-jdate="mhc_from" aria-label="<?php echo esc_attr__( 'از تاریخ', 'medyar-health-clubs' ); ?>" />
				<span class="arp-field-block__sep"><?php echo esc_html__( 'تا', 'medyar-health-clubs' ); ?></span>
				<input type="text" name="mhc_to" value="<?php echo esc_attr( $to_j ); ?>" placeholder="<?php echo esc_attr( $ph_to ); ?>" readonly autocomplete="off" data-mns-jdate="mhc_to" aria-label="<?php echo esc_attr__( 'تا تاریخ', 'medyar-health-clubs' ); ?>" />
			</span>
		</label>

		<label class="arp-field-block">
			<span class="arp-field-block__label"><?php echo esc_html__( 'وضعیت پرداخت', 'medyar-health-clubs' ); ?></span>
			<span class="arp-field-block__control arp-field-block__control--select">
				<select name="mhc_st" class="arp-select-native" onchange="this.form.submit()">
					<option value=""><?php echo esc_html__( 'همه وضعیت‌ها', 'medyar-health-clubs' ); ?></option>
					<option value="paid" <?php selected( $status, 'paid' ); ?>><?php echo esc_html__( 'واریز شد', 'medyar-health-clubs' ); ?></option>
					<option value="pending" <?php selected( $status, 'pending' ); ?>><?php echo esc_html__( 'بعد از پایان دوره', 'medyar-health-clubs' ); ?></option>
					<option value="failed" <?php selected( $status, 'failed' ); ?>><?php echo esc_html__( 'ناموفق', 'medyar-health-clubs' ); ?></option>
				</select>
				<span class="arp-field-block__chevron" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg></span>
			</span>
		</label>

		<div class="arp-refs-filters__reset" <?php echo $has_filters ? '' : 'hidden'; ?>>
			<a href="<?php echo esc_url( $base ); ?>">
				<svg class="mns-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
				<?php echo esc_html__( 'حذف همه فیلترها', 'medyar-health-clubs' ); ?>
			</a>
		</div>
		<button type="submit" class="screen-reader-text"><?php echo esc_html__( 'اعمال', 'medyar-health-clubs' ); ?></button>
	</form>

	<div class="arp-card arp-card--table">
		<div class="arp-table-wrap">
			<table class="arp-table">
				<thead>
					<tr>
						<th class="arp-table__num">#</th>
						<th><?php echo esc_html__( 'تاریخ ثبت', 'medyar-health-clubs' ); ?></th>
						<th><?php echo esc_html__( 'نوع', 'medyar-health-clubs' ); ?></th>
						<th><?php echo esc_html__( 'مبلغ سهم', 'medyar-health-clubs' ); ?></th>
						<th><?php echo esc_html__( 'وضعیت پرداخت', 'medyar-health-clubs' ); ?></th>
						<th><?php echo esc_html__( 'تاریخ پرداخت', 'medyar-health-clubs' ); ?></th>
						<th><?php echo esc_html__( 'کد پیگیری', 'medyar-health-clubs' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( empty( $list['rows'] ) ) : ?>
					<tr><td colspan="7"><?php echo esc_html__( 'موردی نیست.', 'medyar-health-clubs' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $list['rows'] as $i => $row ) : ?>
						<?php
						$puid  = (int) ( $row['patient_user_id'] ?? 0 );
						$pname = '';
						if ( $puid ) {
							$u = get_userdata( $puid );
							$pname = $u ? (string) $u->display_name : '#' . $puid;
						}
						$course_id = (int) ( $row['course_id'] ?? 0 );
						$cnum      = (int) ( $row['course_number'] ?? 0 );
						if ( $puid && $course_id ) {
							$cnum = MHC_Patients::patient_course_ordinal( $puid, $course_id );
						}
						$st = (string) ( $row['status'] ?? '' );
						if ( 'paid' === $st ) {
							$st_cls = 'arp-status--done';
							$st_fa  = 'واریز شد';
						} elseif ( 'failed' === $st ) {
							$st_cls = 'arp-status--cancel';
							$st_fa  = 'ناموفق';
						} else {
							$st_cls = 'arp-status--waiting';
							$st_fa  = 'بعد از پایان دوره';
						}
						$created = (string) ( $row['created_at'] ?? '' );
						$paid_at = (string) ( $row['paid_at'] ?? '' );
						$cj = ( $created && class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'jdate_short' ) ) ) ? MNS_Format::jdate_short( $created ) : $created;
						$pj = ( $paid_at && class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'jdate_short' ) ) ) ? MNS_Format::jdate_short( $paid_at ) : '';
						$amt = (int) ( $row['amount'] ?? 0 );
						$ref = (string) ( $row['wallet_ref'] ?? '' );
						if ( 0 === strpos( $ref, 'mhc-earn-' ) ) {
							$ref = preg_replace( '/^mhc-earn-/', '', $ref ) ?? $ref;
						}
						$ref_fa = $ref !== '' ? $fa( $ref ) : '';
						?>
						<tr>
							<td class="arp-table__num"><?php echo esc_html( $fa( ( ( $list['page'] - 1 ) * 10 ) + $i + 1 ) ); ?></td>
							<td><?php echo esc_html( $cj ); ?></td>
							<td>
								<?php echo esc_html__( 'سهم دوره', 'medyar-health-clubs' ); ?><br>
								<span class="arp-table__muted"><?php echo esc_html( $pname . ' · دورهٔ شمارهٔ ' . $fa( $cnum ) ); ?></span>
							</td>
							<td class="arp-comm__amount"><strong><?php echo esc_html( $fa( number_format( $amt ) ) ); ?></strong> تومان</td>
							<td><span class="arp-status <?php echo esc_attr( $st_cls ); ?>"><?php echo esc_html( $st_fa ); ?></span></td>
							<td><?php echo $pj ? esc_html( $pj ) : '<span class="arp-table__dash">–</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
							<td class="arp-comm__tracking" dir="ltr"><?php echo $ref_fa !== '' ? esc_html( $ref_fa ) : '<span class="arp-table__dash">–</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
				</tbody>
			</table>
		</div>
	</div>

	<?php if ( (int) $list['pages'] > 1 ) : ?>
		<p style="margin-top:12px">
			<?php for ( $p = 1; $p <= (int) $list['pages']; $p++ ) : ?>
				<a class="bp-btn<?php echo $p === (int) $list['page'] ? '' : ' bp-btn--quiet'; ?>" href="<?php echo esc_url( add_query_arg( array( 'mhc_p' => $p, 'mhc_st' => $status, 'mhc_from' => $from_j, 'mhc_to' => $to_j ), $base ) ); ?>"><?php echo esc_html( $fa( $p ) ); ?></a>
			<?php endfor; ?>
		</p>
	<?php endif; ?>
</section>
