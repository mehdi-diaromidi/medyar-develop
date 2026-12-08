<?php
/**
 * D-09 Doctor finance — same page as the nurse finance (metrics board, trend line, range filter, table + pager).
 *
 * Read-only: withdrawals are done in the wallet pages, this page only links there.
 *
 * @var WP_User $user
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'MNS_Nurse_Finance' ) || ! class_exists( 'MNS_Format' ) ) {
	echo '<section class="bp-card"><p>' . esc_html__( 'صفحهٔ مالی در دسترس نیست.', 'medyar-health-clubs' ) . '</p></section>';
	return;
}
if ( class_exists( 'MNS_UI' ) ) {
	MNS_UI::boot_icons();
}

global $wpdb;
$did = (int) $wpdb->get_var(
	$wpdb->prepare( 'SELECT id FROM ' . MHC_DB::table( 'doctors' ) . ' WHERE user_id = %d LIMIT 1', (int) $user->ID ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
);

$f = MHC_Doctor_Finance::filters_from_request();
$m = MHC_Doctor_Finance::build( $did, (int) $user->ID, $f );

$account_url = function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'myaccount' ) : home_url( '/my-account/' );
$wallet_url  = class_exists( 'MTW_MyAccount_UI' )
	? MTW_MyAccount_UI::section_url( 'withdrawal' )
	: ( trailingslashit( $account_url ) . 'wallet/?section=withdrawal' );

$base_url = MHC_Pages::panel_url( 'doctor', 'finance' );
$page_url = static function ( int $n ) use ( $base_url, $f ): string {
	$args = array(
		'mns_from' => $f['from_j'],
		'mns_to'   => $f['to_j'],
	);
	if ( '' !== $f['state'] ) {
		$args['mns_state'] = $f['state'];
	}
	if ( $n > 1 ) {
		$args['mns_p'] = $n;
	}
	return add_query_arg( $args, $base_url );
};

$months = MNS_Format::month_names();
/** "13 آبان" for a Y-m-d date. */
$day_label = static function ( string $ymd ) use ( $months ): string {
	$dt = DateTimeImmutable::createFromFormat( 'Y-m-d', $ymd );
	if ( ! $dt ) {
		return '';
	}
	$j = MNS_Format::g2j( (int) $dt->format( 'Y' ), (int) $dt->format( 'n' ), (int) $dt->format( 'j' ) );
	return MNS_Format::digits( (string) $j[2] ) . ' ' . ( $months[ $j[1] ] ?? '' );
};

/* Trend line (time runs right to left, like the page). */
$points = (array) $m['points'];
$n_pts  = count( $points );
$max    = 0;
$peak_i = 0;
foreach ( $points as $i => $p ) {
	if ( (int) $p['value'] > $max ) {
		$max    = (int) $p['value'];
		$peak_i = $i;
	}
}
$coords = array();
foreach ( $points as $i => $p ) {
	$x        = $n_pts > 1 ? 100 - ( $i / ( $n_pts - 1 ) ) * 100 : 50;
	$y        = 36 - ( $max > 0 ? ( (int) $p['value'] / $max ) * 30 : 0 );
	$coords[] = array( round( $x, 2 ), round( $y, 2 ) );
}
$path = '';
if ( $n_pts > 1 && $max > 0 ) {
	/* Straight segments (ARP Chart.js tension:0) — sharp peaks, no bezier curves. */
	$path = 'M' . $coords[0][0] . ' ' . $coords[0][1];
	for ( $i = 1; $i < $n_pts; $i++ ) {
		$path .= ' L' . $coords[ $i ][0] . ' ' . $coords[ $i ][1];
	}
}
$area = '' !== $path ? $path . ' L' . $coords[ $n_pts - 1 ][0] . ' 40 L' . $coords[0][0] . ' 40 Z' : '';

$mid_i = (int) floor( ( $n_pts - 1 ) / 2 );

$state_opts = array(
	''        => __( 'همه وضعیت‌ها', 'medyar-health-clubs' ),
	'paid'    => __( 'واریز شده', 'medyar-health-clubs' ),
	'pending' => __( 'بعد از پایان دوره', 'medyar-health-clubs' ),
);
$chevron_svg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg>';
$has_filters = '' !== $f['state'];
?>
<section class="mns-fin" dir="rtl">

	<header class="arp-refs__head mns-fin__head">
		<div class="arp-refs__intro">
			<h1 class="arp-refs__title mns-fin__title"><span class="arp-refs__title-icon" aria-hidden="true"><?php echo mns_icon( 'earnings' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><span class="arp-refs__title-text"><?php echo esc_html__( 'مالی', 'medyar-health-clubs' ); ?></span></h1>
			<p class="arp-refs__lead mns-fin__lead"><?php echo esc_html__( 'سهم شما از هر دوره و وضعیت واریز آن. برداشت و تسویه در کیف پول انجام می‌شود.', 'medyar-health-clubs' ); ?></p>
		</div>
	</header>

	<div class="mns-fin__board" role="group" aria-label="<?php echo esc_attr__( 'شاخص‌های مالی', 'medyar-health-clubs' ); ?>">
		<div class="mns-fin__top">
			<div class="mns-fin__metric mns-fin__metric--hero">
				<span class="mns-fin__label"><?php echo esc_html__( 'موجودی کیف پول', 'medyar-health-clubs' ); ?></span>
				<?php if ( null !== $m['wallet'] ) : ?>
					<div class="mns-fin__figure">
						<strong class="mns-fin__num"><?php echo esc_html( MNS_Format::number( (int) $m['wallet'] ) ); ?></strong>
						<span class="mns-fin__unit"><?php echo esc_html__( 'تومان', 'medyar-health-clubs' ); ?></span>
					</div>
				<?php endif; ?>
				<a class="mns-fin__wallet" href="<?php echo esc_url( $wallet_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'رفتن به کیف پول', 'medyar-health-clubs' ); ?><?php echo MNS_UI::exit_icon(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
			</div>
			<span class="mns-fin__vdiv" aria-hidden="true"></span>
			<div class="mns-fin__metric mns-fin__metric--money">
				<span class="mns-fin__label"><?php echo esc_html__( 'درآمد این بازه', 'medyar-health-clubs' ); ?></span>
				<div class="mns-fin__figure">
					<strong class="mns-fin__num"><?php echo esc_html( MNS_Format::number( (int) $m['income'] ) ); ?></strong>
					<span class="mns-fin__unit"><?php echo esc_html__( 'تومان', 'medyar-health-clubs' ); ?></span>
				</div>
				<?php if ( null !== $m['delta'] ) : ?>
					<span class="mns-fin__delta<?php echo (int) $m['delta'] < 0 ? ' is-down' : ' is-up'; ?>">
						<?php
						$d = abs( (int) $m['delta'] );
						/* translators: %s: percent */
						echo esc_html( sprintf( (int) $m['delta'] < 0 ? __( '%s٪ کمتر از بازهٔ قبل', 'medyar-health-clubs' ) : __( '%s٪ بیشتر از بازهٔ قبل', 'medyar-health-clubs' ), MNS_Format::digits( (string) $d ) ) );
						?>
					</span>
				<?php endif; ?>
			</div>
		</div>
		<div class="mns-fin__hdiv" aria-hidden="true"></div>
		<div class="mns-fin__stats">
			<div class="mns-fin__metric mns-fin__metric--stat">
				<span class="mns-fin__label"><?php echo esc_html__( 'دورهٔ واریزشده', 'medyar-health-clubs' ); ?></span>
				<strong class="mns-fin__num"><?php echo esc_html( MNS_Format::digits( (string) (int) $m['paid_n'] ) ); ?></strong>
			</div>
			<span class="mns-fin__vdiv mns-fin__vdiv--soft" aria-hidden="true"></span>
			<div class="mns-fin__metric mns-fin__metric--stat">
				<span class="mns-fin__label"><?php echo esc_html__( 'میانگین هر دوره', 'medyar-health-clubs' ); ?></span>
				<div class="mns-fin__figure">
					<strong class="mns-fin__num"><?php echo esc_html( MNS_Format::number( (int) $m['avg'] ) ); ?></strong>
					<span class="mns-fin__unit"><?php echo esc_html__( 'تومان', 'medyar-health-clubs' ); ?></span>
				</div>
			</div>
			<span class="mns-fin__vdiv mns-fin__vdiv--soft" aria-hidden="true"></span>
			<div class="mns-fin__metric mns-fin__metric--stat mns-fin__metric--wait">
				<span class="mns-fin__label"><span class="mns-fin__dot" aria-hidden="true"></span><?php echo esc_html__( 'در انتظار پایان دوره', 'medyar-health-clubs' ); ?></span>
				<div class="mns-fin__figure">
					<strong class="mns-fin__num"><?php echo esc_html( MNS_Format::number( (int) $m['pend_sum'] ) ); ?></strong>
					<span class="mns-fin__unit">
						<?php
						echo (int) $m['pend_n'] > 0
							/* translators: %s: number of orders */
							? esc_html( sprintf( __( 'تومان · %s دوره', 'medyar-health-clubs' ), MNS_Format::digits( (string) (int) $m['pend_n'] ) ) )
							: esc_html__( 'تومان', 'medyar-health-clubs' );
						?>
					</span>
				</div>
			</div>
		</div>
	</div>

	<div class="arp-card mns-fin__chart">
		<div class="mns-fin__chart-head">
			<h2 class="mns-fin__h2"><?php echo esc_html__( 'روند درآمد', 'medyar-health-clubs' ); ?></h2>
			<span class="mns-fin__chart-meta">
				<?php echo esc_html( MNS_Format::digits( $f['from_j'] ) . ' تا ' . MNS_Format::digits( $f['to_j'] ) ); ?>
				·
				<?php echo $m['weekly'] ? esc_html__( 'هفتگی', 'medyar-health-clubs' ) : esc_html__( 'روزانه', 'medyar-health-clubs' ); ?>
			</span>
		</div>
		<?php if ( '' === $path ) : ?>
			<p class="mns-fin__empty"><?php echo esc_html__( 'در این بازه درآمدی ثبت نشده است.', 'medyar-health-clubs' ); ?></p>
		<?php else : ?>
			<?php
			$summary = sprintf(
				/* translators: 1: total income, 2: peak day, 3: peak amount */
				__( 'جمع درآمد %1$s؛ بیشترین درآمد در %2$s (%3$s).', 'medyar-health-clubs' ),
				MNS_Format::toman( (int) $m['income'] ),
				$day_label( (string) $points[ $peak_i ]['ymd'] ),
				MNS_Format::toman( $max )
			);
			?>
			<div class="mns-fin__plot">
				<svg class="mns-fin__svg" viewBox="0 0 100 40" preserveAspectRatio="none" role="img" aria-label="<?php echo esc_attr( $summary ); ?>">
					<path class="mns-fin__area" d="<?php echo esc_attr( $area ); ?>"/>
					<path class="mns-fin__line" d="<?php echo esc_attr( $path ); ?>"/>
				</svg>
				<span class="mns-fin__peak" style="inset-inline-start:<?php echo esc_attr( (string) ( 100 - $coords[ $peak_i ][0] ) ); ?>%;top:<?php echo esc_attr( (string) round( $coords[ $peak_i ][1] / 40 * 100, 2 ) ); ?>%" aria-hidden="true">
					<i></i>
					<b><?php echo esc_html( MNS_Format::number( $max ) ); ?></b>
				</span>
				<span class="mns-fin__hits" aria-hidden="true">
					<?php foreach ( $points as $p ) : ?>
						<i title="<?php echo esc_attr( $day_label( (string) $p['ymd'] ) . ' · ' . MNS_Format::toman( (int) $p['value'] ) ); ?>"></i>
					<?php endforeach; ?>
				</span>
			</div>
			<div class="mns-fin__axis" aria-hidden="true">
				<span><?php echo esc_html( $day_label( (string) $points[0]['ymd'] ) ); ?></span>
				<span><?php echo esc_html( $day_label( (string) $points[ $mid_i ]['ymd'] ) ); ?></span>
				<span><?php echo esc_html( $day_label( (string) $points[ $n_pts - 1 ]['ymd'] ) ); ?></span>
			</div>
		<?php endif; ?>
	</div>

	<form class="arp-card arp-refs-filters mns-fin__filters" method="get" action="<?php echo esc_url( $base_url ); ?>" role="search">
		<input type="hidden" name="mhc_panel" value="doctor" />
		<input type="hidden" name="mhc_page" value="finance" />

		<label class="arp-field-block">
			<span class="arp-field-block__label"><?php echo esc_html__( 'تاریخ', 'medyar-health-clubs' ); ?></span>
			<span class="arp-field-block__control arp-field-block__control--range">
				<input type="text" name="mns_from" value="<?php echo esc_attr( $f['from_j'] ); ?>" readonly autocomplete="off" data-arp-jdate aria-label="<?php echo esc_attr__( 'از تاریخ', 'medyar-health-clubs' ); ?>" />
				<span class="arp-field-block__sep"><?php echo esc_html__( 'تا', 'medyar-health-clubs' ); ?></span>
				<input type="text" name="mns_to" value="<?php echo esc_attr( $f['to_j'] ); ?>" readonly autocomplete="off" data-arp-jdate aria-label="<?php echo esc_attr__( 'تا تاریخ', 'medyar-health-clubs' ); ?>" />
			</span>
		</label>

		<label class="arp-field-block">
			<span class="arp-field-block__label"><?php echo esc_html__( 'وضعیت پرداخت', 'medyar-health-clubs' ); ?></span>
			<span class="arp-field-block__control arp-field-block__control--select">
				<select name="mns_state" class="arp-select-native" data-mns-select data-mns-autosubmit>
					<?php foreach ( $state_opts as $key => $label ) : ?>
						<option value="<?php echo esc_attr( (string) $key ); ?>"<?php selected( $f['state'], (string) $key ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<span class="arp-field-block__chevron" aria-hidden="true"><?php echo $chevron_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			</span>
		</label>

		<?php if ( $has_filters ) : ?>
			<div class="arp-refs-filters__reset">
				<a href="<?php echo esc_url( $base_url ); ?>">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
					<?php echo esc_html__( 'حذف همه فیلترها', 'medyar-health-clubs' ); ?>
				</a>
			</div>
		<?php endif; ?>
	</form>

	<div class="arp-card arp-card--table mns-fin__list" aria-live="polite">
		<?php if ( empty( $m['rows'] ) ) : ?>
			<p class="arp-table__empty"><?php echo esc_html__( 'در این بازه سهمی ثبت نشده است.', 'medyar-health-clubs' ); ?></p>
		<?php else : ?>
			<div class="arp-table-wrap">
			<table class="arp-table">
				<thead>
					<tr>
						<th class="arp-table__num">#</th>
						<th><?php echo esc_html__( 'تاریخ', 'medyar-health-clubs' ); ?></th>
						<th><?php echo esc_html__( 'دوره', 'medyar-health-clubs' ); ?></th>
						<th><?php echo esc_html__( 'سهم شما', 'medyar-health-clubs' ); ?></th>
						<th><?php echo esc_html__( 'وضعیت پرداخت', 'medyar-health-clubs' ); ?></th>
						<th><?php echo esc_html__( 'کد پیگیری', 'medyar-health-clubs' ); ?></th>
						<th><?php echo esc_html__( 'PDF', 'medyar-health-clubs' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $m['rows'] as $i => $r ) : ?>
						<?php
						$st = (string) $r['status'];
						if ( 'paid' === $st ) {
							$st_cls = 'arp-status--done';
							$st_fa  = __( 'واریز شد', 'medyar-health-clubs' );
						} elseif ( 'cancelled' === $st || 'failed' === $st ) {
							$st_cls = 'arp-status--cancel';
							$st_fa  = __( 'لغو شد', 'medyar-health-clubs' );
						} else {
							$st_cls = 'arp-status--progress';
							$st_fa  = __( 'بعد از پایان دوره', 'medyar-health-clubs' );
						}
						$course_txt = (int) $r['number'] > 0
							/* translators: %s: course number */
							? sprintf( __( 'دورهٔ %s', 'medyar-health-clubs' ), MNS_Format::digits( (string) (int) $r['number'] ) )
							: __( 'دوره', 'medyar-health-clubs' );
						?>
						<tr>
							<td class="arp-table__num"><?php echo esc_html( MNS_Format::digits( (string) ( (int) $m['offset'] + $i + 1 ) ) ); ?></td>
							<td><?php echo esc_html( MNS_Format::jdate_short( (string) $r['ymd'] ) ); ?></td>
							<td>
								<strong><?php echo esc_html( '' !== (string) $r['patient'] ? (string) $r['patient'] : __( 'بیمار', 'medyar-health-clubs' ) ); ?></strong>
								<div class="arp-table__muted">
									<?php if ( '' !== (string) $r['url'] ) : ?>
										<a href="<?php echo esc_url( (string) $r['url'] ); ?>"><?php echo esc_html( $course_txt ); ?></a>
									<?php else : ?>
										<?php echo esc_html( $course_txt ); ?>
									<?php endif; ?>
								</div>
							</td>
							<td class="arp-comm__amount">
								<strong><?php echo esc_html( MNS_Format::number( (int) $r['amount'] ) ); ?></strong>
								<span><?php echo esc_html__( 'تومان', 'medyar-health-clubs' ); ?></span>
							</td>
							<td><span class="arp-status <?php echo esc_attr( $st_cls ); ?>"><?php echo esc_html( $st_fa ); ?></span></td>
							<td class="arp-comm__tracking" dir="ltr"><?php echo '' !== (string) $r['ref'] ? esc_html( MNS_Format::digits( (string) $r['ref'] ) ) : '<span class="arp-table__dash">–</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
							<td><?php echo MHC_Print::pdf_cell( (array) $r['pdf'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			</div>

			<?php
			$page_num = (int) $m['page'];
			$pages    = (int) $m['pages'];
			$sets     = array(
				'full'    => MNS_Nurse_Finance::pager_items( $page_num, $pages, 2 ),
				'compact' => MNS_Nurse_Finance::pager_items( $page_num, $pages, 1 ),
			);
			?>
			<div class="arp-refs-pager">
				<p class="arp-refs-pager__info">
					<?php if ( $pages <= 1 ) : ?>
						<?php echo esc_html( MNS_Format::digits( (string) (int) $m['total'] ) ); ?> <?php echo esc_html__( 'مورد', 'medyar-health-clubs' ); ?>
					<?php else : ?>
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: first row, 2: last row, 3: total */
								__( 'نمایش %1$s تا %2$s از %3$s مورد', 'medyar-health-clubs' ),
								MNS_Format::digits( (string) ( (int) $m['offset'] + 1 ) ),
								MNS_Format::digits( (string) min( (int) $m['offset'] + (int) $m['per'], (int) $m['total'] ) ),
								MNS_Format::digits( (string) (int) $m['total'] )
							)
						);
						?>
					<?php endif; ?>
				</p>
				<?php if ( $pages > 1 ) : ?>
					<nav class="arp-refs-pager__nav" aria-label="<?php echo esc_attr__( 'صفحه‌بندی', 'medyar-health-clubs' ); ?>">
						<?php if ( $page_num > 1 ) : ?>
							<a class="arp-refs-pager__btn arp-refs-pager__btn--arrow" href="<?php echo esc_url( $page_url( $page_num - 1 ) ); ?>" aria-label="<?php echo esc_attr__( 'صفحه قبل', 'medyar-health-clubs' ); ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></a>
						<?php else : ?>
							<span class="arp-refs-pager__btn arp-refs-pager__btn--arrow is-disabled" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m9 18 6-6-6-6"/></svg></span>
						<?php endif; ?>
						<?php foreach ( $sets as $variant => $items ) : ?>
							<span class="arp-refs-pager__pages arp-refs-pager__pages--<?php echo esc_attr( $variant ); ?>">
								<?php foreach ( $items as $item ) : ?>
									<?php if ( '…' === $item ) : ?>
										<span class="arp-refs-pager__ellipsis" aria-hidden="true">…</span>
									<?php elseif ( (int) $item === $page_num ) : ?>
										<span class="arp-refs-pager__btn is-current" aria-current="page"><?php echo esc_html( MNS_Format::digits( (string) $item ) ); ?></span>
									<?php else : ?>
										<a class="arp-refs-pager__btn" href="<?php echo esc_url( $page_url( (int) $item ) ); ?>"><?php echo esc_html( MNS_Format::digits( (string) $item ) ); ?></a>
									<?php endif; ?>
								<?php endforeach; ?>
							</span>
						<?php endforeach; ?>
						<?php if ( $page_num < $pages ) : ?>
							<a class="arp-refs-pager__btn arp-refs-pager__btn--arrow" href="<?php echo esc_url( $page_url( $page_num + 1 ) ); ?>" aria-label="<?php echo esc_attr__( 'صفحه بعد', 'medyar-health-clubs' ); ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg></a>
						<?php else : ?>
							<span class="arp-refs-pager__btn arp-refs-pager__btn--arrow is-disabled" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m15 18-6-6 6-6"/></svg></span>
						<?php endif; ?>
					</nav>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</div>

</section>
