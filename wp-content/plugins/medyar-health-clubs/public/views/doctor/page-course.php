<?php
/**
 * D-05 Doctor course review.
 *
 * @var WP_User $user
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cid = isset( $_GET['course'] ) ? absint( $_GET['course'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$course = MHC_Doctor_Decisions::owned_course( $cid, (int) $user->ID );
if ( is_wp_error( $course ) ) {
	echo '<p class="bp-muted" style="padding:24px">' . esc_html( $course->get_error_message() ) . '</p>';
	return;
}

$status  = (string) ( $course['status'] ?? '' );
$round_q = isset( $_GET['round'] ) ? sanitize_key( wp_unslash( (string) $_GET['round'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$repeat_rounds = array();
global $wpdb;
$st_table = MHC_DB::table( 'slots' );
$rep_raw  = $wpdb->get_col(
	$wpdb->prepare(
		"SELECT DISTINCT round FROM {$st_table} WHERE course_id = %d AND round LIKE 'r%%' ORDER BY round ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$cid
	)
);
foreach ( (array) $rep_raw as $rr ) {
	if ( is_string( $rr ) && preg_match( '/^r\d+$/', $rr ) ) {
		$repeat_rounds[] = $rr;
	}
}
$latest_repeat = $repeat_rounds ? $repeat_rounds[ count( $repeat_rounds ) - 1 ] : '';
$allowed_rounds = array_merge( array( '1', '2' ), $repeat_rounds );
if ( in_array( $round_q, $allowed_rounds, true ) ) {
	$round = $round_q;
} elseif ( 'review_after' === $status ) {
	$round = '2';
} elseif ( 'review' === $status && '' !== $latest_repeat ) {
	$round = $latest_repeat;
} else {
	$round = '1';
}
$next_rx = isset( $_GET['mhc_next'] ) && 'rx' === sanitize_key( wp_unslash( (string) $_GET['mhc_next'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
if ( $next_rx && 'review' === $status ) {
	wp_safe_redirect( add_query_arg( 'course', $cid, MHC_Pages::panel_url( 'doctor', 'rx' ) ) );
	exit;
}

$uid  = (int) ( $course['patient_user_id'] ?? 0 );
$name = trim( (string) get_user_meta( $uid, 'first_name', true ) . ' ' . (string) get_user_meta( $uid, 'last_name', true ) );
if ( '' === $name ) {
	$u    = get_userdata( $uid );
	$name = $u ? (string) $u->display_name : 'بیمار';
}
$patient   = MHC_Patients::row_for_user( $uid );
$intake    = MHC_Intakes::for_course( $cid );
$slots     = MHC_Slots::for_course( $cid, $round );
$report    = MHC_Reports::summarize( $slots );
$print_url = add_query_arg( 'round', $round, MHC_Print::report_url( $cid ) );
$back      = MHC_Pages::panel_url( 'doctor', 'patients' );
$rest      = esc_url_raw( rest_url( MHC_REST::NS . '/' ) );
$nonce     = wp_create_nonce( 'wp_rest' );
$chart_json = wp_json_encode( $report['chart'] ?? array() );
$fa = static function ( $n ) {
	if ( null === $n || '' === $n ) {
		return '—';
	}
	$s = strtr( (string) $n, array( '.' => '٫' ) );
	$map = array( '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹' );
	if ( class_exists( 'MNS_Format', false ) && is_callable( array( 'MNS_Format', 'digits' ) ) ) {
		$s = MNS_Format::digits( $s );
	}
	return strtr( $s, $map );
};
$pair = static function ( $arm ) use ( $fa ) {
	if ( ! is_array( $arm ) || null === ( $arm['sys'] ?? null ) ) {
		return '—';
	}
	return $fa( (int) $arm['sys'] ) . '/' . $fa( (int) $arm['dia'] );
};
$can_decide = ( 'review' === $status );
$can_seen   = ( 'review_after' === $status );
$source     = (string) ( $course['source'] ?? '' );
$source_fa  = ( 'link' === $source ) ? 'ثبت‌نام با لینک شما' : ( ( 'manual' === $source || 'auto' === $source ) ? 'سپرده‌شده' : 'سپرده‌شده' );
$gender     = is_array( $patient ) ? (string) ( $patient['gender'] ?? '' ) : '';
$gender_fa  = ( 'female' === $gender ) ? 'زن' : ( ( 'male' === $gender ) ? 'مرد' : '—' );
$birth      = is_array( $patient ) ? (string) ( $patient['birth_date'] ?? '' ) : '';
$age        = '—';
if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $birth ) ) {
	try {
		$b   = new DateTimeImmutable( $birth . ' 00:00:00', new DateTimeZone( 'UTC' ) );
		$age = (string) (int) $b->diff( new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) )->y;
	} catch ( \Throwable $e ) {
		$age = '—';
	}
}
if ( '2' === $round ) {
	$round_title = 'گزارش پایش بعد از دارو';
} elseif ( preg_match( '/^r\d+$/', $round ) ) {
	$round_title = 'گزارش پایش تکراری';
} else {
	$round_title = 'گزارش پایش اولیه';
}
$miss_n = (int) ( $report['missed_n'] ?? 0 );
$show_round_switch = in_array( $status, array( 'review_after', 'prescribed', 'awaiting_result', 'closed' ), true )
	|| count( MHC_Slots::for_course( $cid, '2' ) ) > 0
	|| $repeat_rounds;
?>
<header class="mns-page-header">
	<div class="arp-refs__head mns-page-header__row">
		<div class="arp-refs__intro mns-page-header__intro">
			<p class="mns-breadcrumb bp-back">
				<a href="<?php echo esc_url( $back ); ?>">
					<span class="mns-breadcrumb__icon" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'chevron' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<?php echo esc_html__( 'بازگشت به بیماران من', 'medyar-health-clubs' ); ?>
				</a>
			</p>
			<h1 class="arp-refs__title mns-page-header__title">
				<span class="arp-refs__title-icon mns-page-header__title-icon" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'user' ) : mhc_icon( 'stethoscope' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="arp-refs__title-text mns-page-header__title-text"><?php echo esc_html( $name ); ?></span>
			</h1>
			<p class="arp-refs__lead mns-page-header__lead">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: course number 2: age 3: gender 4: source */
						__( 'دورهٔ شمارهٔ %1$s · %2$s سال · %3$s · %4$s', 'medyar-health-clubs' ),
						$fa( (int) ( $course['number'] ?? 1 ) ),
						$fa( $age ),
						$gender_fa,
						$source_fa
					)
				);
				?>
			</p>
		</div>
		<?php if ( in_array( $status, array( 'review', 'review_after' ), true ) ) : ?>
			<span class="mns-page-header__badge bp-badge bp-badge--navy"><?php echo esc_html__( 'آماده بررسی شما', 'medyar-health-clubs' ); ?></span>
		<?php endif; ?>
	</div>
</header>

<?php if ( $show_round_switch ) : ?>
	<div class="bp-chips bp-chips--gap">
		<a class="bp-chip<?php echo ( '1' === $round ) ? ' is-on' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'course' => $cid, 'round' => '1' ), MHC_Pages::panel_url( 'doctor', 'course' ) ) ); ?>"><?php echo esc_html__( 'پایش اولیه', 'medyar-health-clubs' ); ?></a>
		<?php foreach ( $repeat_rounds as $rr ) : ?>
			<a class="bp-chip<?php echo ( $rr === $round ) ? ' is-on' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'course' => $cid, 'round' => $rr ), MHC_Pages::panel_url( 'doctor', 'course' ) ) ); ?>"><?php echo esc_html__( 'تکرار', 'medyar-health-clubs' ); ?><?php echo count( $repeat_rounds ) > 1 ? ' ' . esc_html( $rr ) : ''; ?></a>
		<?php endforeach; ?>
		<?php if ( count( MHC_Slots::for_course( $cid, '2' ) ) > 0 || in_array( $status, array( 'review_after', 'prescribed', 'awaiting_result', 'closed' ), true ) ) : ?>
			<a class="bp-chip<?php echo ( '2' === $round ) ? ' is-on' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'course' => $cid, 'round' => '2' ), MHC_Pages::panel_url( 'doctor', 'course' ) ) ); ?>"><?php echo esc_html__( 'بعد از دارو', 'medyar-health-clubs' ); ?></a>
		<?php endif; ?>
	</div>
<?php endif; ?>

<section class="bp-card bp-dsec">
	<div class="bp-card__head"><h2 class="bp-card__title"><?php echo mhc_icon( 'doc-share' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__( 'پروندهٔ اولیه', 'medyar-health-clubs' ); ?></h2></div>
	<?php
	$patient_uid = $uid;
	include MHC_PLUGIN_DIR . 'public/views/doctor/partial-intake-summary.php';
	?>
</section>

<section class="bp-card bp-dsec"
	data-mhc-doctor-review
	data-mhc-course-id="<?php echo esc_attr( (string) $cid ); ?>"
	data-mhc-rest-url="<?php echo esc_attr( $rest ); ?>"
	data-mhc-rest-nonce="<?php echo esc_attr( $nonce ); ?>"
	data-mhc-chart="<?php echo esc_attr( is_string( $chart_json ) ? $chart_json : '{}' ); ?>"
	data-mhc-rx-url="<?php echo esc_attr( add_query_arg( 'course', $cid, MHC_Pages::panel_url( 'doctor', 'rx' ) ) ); ?>">
	<div class="bp-card__head">
		<h2 class="bp-card__title"><?php echo mhc_icon( 'chart-trend' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html( $round_title ); ?></h2>
		<a class="bp-btn bp-btn--sm bp-btn--quiet" href="<?php echo esc_url( $print_url ); ?>" target="_blank" rel="noopener"><?php echo esc_html__( 'دانلود PDF گزارش', 'medyar-health-clubs' ); ?></a>
	</div>

	<div class="bp-stats bp-stats--report" style="--n:4">
		<div class="bp-stat bp-stat--navy">
			<span class="bp-stat__ico" aria-hidden="true"><?php echo mhc_icon( 'sun' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<span class="bp-stat__txt"><span><?php echo esc_html__( 'میانگین صبح', 'medyar-health-clubs' ); ?></span><b><?php echo esc_html( $fa( (string) ( $report['morning']['summary'] ?? '—' ) ) ); ?></b><small><?php echo esc_html__( 'هر دو دست', 'medyar-health-clubs' ); ?> · <?php echo esc_html( 'راست ' . $pair( $report['morning']['r'] ?? null ) . ' · چپ ' . $pair( $report['morning']['l'] ?? null ) ); ?></small></span>
		</div>
		<div class="bp-stat">
			<span class="bp-stat__ico" aria-hidden="true"><?php echo mhc_icon( 'moon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<span class="bp-stat__txt"><span><?php echo esc_html__( 'میانگین شب', 'medyar-health-clubs' ); ?></span><b><?php echo esc_html( $fa( (string) ( $report['night']['summary'] ?? '—' ) ) ); ?></b><small><?php echo esc_html__( 'هر دو دست', 'medyar-health-clubs' ); ?> · <?php echo esc_html( 'راست ' . $pair( $report['night']['r'] ?? null ) . ' · چپ ' . $pair( $report['night']['l'] ?? null ) ); ?></small></span>
		</div>
		<div class="bp-stat bp-stat--amber">
			<span class="bp-stat__ico" aria-hidden="true"><?php echo mhc_icon( 'flag' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<span class="bp-stat__txt"><span><?php echo esc_html__( 'بیشترین', 'medyar-health-clubs' ); ?></span><b><?php echo esc_html( $fa( $report['max']['r_sys'] ?? null ) . '/' . $fa( $report['max']['r_dia'] ?? null ) ); ?></b><small><?php echo esc_html__( 'دست راست', 'medyar-health-clubs' ); ?></small></span>
		</div>
		<div class="bp-stat bp-stat--warn">
			<span class="bp-stat__ico" aria-hidden="true"><?php echo mhc_icon( 'alert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<span class="bp-stat__txt"><span><?php echo esc_html__( 'بالای ۱۴۰/۹۰', 'medyar-health-clubs' ); ?></span><b><?php echo esc_html( $fa( (int) ( $report['high_n'] ?? 0 ) ) ); ?></b><small><?php echo esc_html( sprintf( __( 'نوبت · جاافتاده: %s', 'medyar-health-clubs' ), $fa( $miss_n ) ) ); ?></small></span>
		</div>
	</div>
	<?php if ( $miss_n > 0 ) : ?>
		<p class="bp-small bp-miss-note"><?php echo esc_html( sprintf( _n( '%s نوبت ثبت نشد', '%s نوبت ثبت نشد', $miss_n, 'medyar-health-clubs' ), $fa( $miss_n ) ) ); ?></p>
	<?php endif; ?>

	<div class="bp-table-wrap bp-table-wrap--gap">
		<table class="bp-table">
			<thead>
				<tr>
					<th><?php echo esc_html__( 'میانگین هر نوبت', 'medyar-health-clubs' ); ?></th>
					<?php foreach ( (array) ( $report['by_idx_table']['cols'] ?? array() ) as $col ) : ?>
						<th><?php echo esc_html( $fa( $col ) ); ?></th>
					<?php endforeach; ?>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( (array) ( $report['by_idx_table']['rows'] ?? array() ) as $rrow ) : ?>
				<tr>
					<td><?php echo esc_html( (string) ( $rrow['label'] ?? '' ) ); ?></td>
					<?php foreach ( (array) ( $rrow['cells'] ?? array() ) as $cell ) : ?>
						<td dir="ltr"><?php echo esc_html( $fa( $cell ) ); ?></td>
					<?php endforeach; ?>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>

	<h3 class="bp-card__title bp-card__sub"><?php echo esc_html__( 'نمودار فشار خون', 'medyar-health-clubs' ); ?></h3>
	<div data-mhc-chart-bp></div>
	<div class="bp-legend bp-legend--gap">
		<span class="r"><i></i><b><?php echo esc_html__( 'دست راست · بالا', 'medyar-health-clubs' ); ?></b></span>
		<span class="r"><i class="dash"></i><b><?php echo esc_html__( 'دست راست · پایین', 'medyar-health-clubs' ); ?></b></span>
		<span class="l"><i></i><b><?php echo esc_html__( 'دست چپ · بالا', 'medyar-health-clubs' ); ?></b></span>
		<span class="l"><i class="dash"></i><b><?php echo esc_html__( 'دست چپ · پایین', 'medyar-health-clubs' ); ?></b></span>
		<span class="ref"><i class="dash"></i><b><?php echo esc_html__( 'مرز ۱۴۰ / ۹۰', 'medyar-health-clubs' ); ?></b></span>
		<span class="miss"><i class="miss-dot" aria-hidden="true"></i><b><?php echo esc_html__( 'نوبت ثبت‌نشده (خط از رویش رد می‌شود)', 'medyar-health-clubs' ); ?></b></span>
	</div>
	<h3 class="bp-card__title bp-card__sub"><?php echo mhc_icon( 'pulse-heart' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__( 'ضربان قلب', 'medyar-health-clubs' ); ?></h3>
	<div data-mhc-chart-hr></div>
</section>

<section class="bp-card bp-card--flush bp-dsec">
	<div class="bp-card__head bp-card__head--pad">
		<h2 class="bp-card__title"><?php echo mhc_icon( 'list' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__( 'همهٔ نوبت‌ها', 'medyar-health-clubs' ); ?></h2>
		<span class="bp-badge"><?php echo esc_html( $fa( (int) ( $report['recorded_n'] ?? 0 ) ) . ' / ' . $fa( (int) ( $report['total_n'] ?? 0 ) ) ); ?></span>
	</div>
	<div class="bp-table-wrap">
	<ul class="bp-slots bp-slots--review">
		<?php
		$last_day = 0;
		echo '<li class="bp-slot bp-slot--head"><span>نوبت</span><span>وضعیت</span><span>دست راست</span><span>دست چپ</span><span>ضربان</span><span>حالت / علائم</span><span>توضیح</span></li>';
		foreach ( $slots as $s ) {
			$day = (int) ( $s['day'] ?? 1 );
			if ( $day !== $last_day ) {
				$due = MHC_Slots::utc_to_tehran( (string) ( $s['due_at'] ?? '' ) );
				$jday = '';
				if ( $due && class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'jdate_short' ) ) ) {
					$jday = MNS_Format::jdate_short( $due->getTimestamp() );
				}
				echo '<li class="bp-day"><span>روز ' . esc_html( $fa( $day ) ) . ( $jday ? ' · ' . esc_html( $jday ) : '' ) . '</span></li>';
				$last_day = $day;
			}
			$st  = (string) ( $s['status'] ?? '' );
			$due = MHC_Slots::utc_to_tehran( (string) ( $s['due_at'] ?? '' ) );
			$hm  = $due ? $due->format( 'G:i' ) : '';
			$cls = 'bp-slot';
			if ( 'missed' === $st ) {
				$cls .= ' is-missed';
			}
			$st_label = ( 'recorded' === $st ) ? 'ثبت شد' : ( ( 'missed' === $st ) ? 'ثبت نشد' : $st );
			$states_fa = MHC_Reports::fa_list( $s['states'] ?? array(), 'states' );
			$sym_fa    = MHC_Reports::fa_list( $s['symptoms'] ?? array(), 'symptoms' );
			$mix       = trim( $states_fa . ( $sym_fa ? ( ( $states_fa ? ' / ' : '' ) . $sym_fa ) : '' ) );
			echo '<li class="' . esc_attr( $cls ) . '">';
			echo '<span>' . esc_html( $fa( $hm ) ) . '</span>';
			if ( 'missed' === $st ) {
				echo '<span class="bp-pill bp-pill--miss">' . mhc_icon( 'slot-missed' ) . ' ' . esc_html( $st_label ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			} else {
				echo '<span>' . esc_html( $st_label ) . '</span>';
			}
			echo '<span dir="ltr">' . esc_html( 'recorded' === $st ? ( $fa( (int) $s['r_sys'] ) . '/' . $fa( (int) $s['r_dia'] ) ) : '—' ) . '</span>';
			echo '<span dir="ltr">' . esc_html( 'recorded' === $st ? ( $fa( (int) $s['l_sys'] ) . '/' . $fa( (int) $s['l_dia'] ) ) : '—' ) . '</span>';
			echo '<span dir="ltr">' . esc_html( 'recorded' === $st ? $fa( (int) $s['pulse'] ) : '—' ) . '</span>';
			echo '<span class="bp-slot__mix">' . esc_html( $mix !== '' ? $mix : '—' ) . '</span>';
			echo '<span class="bp-slot__note">' . esc_html( (string) ( $s['note'] ?? '' ) ) . '</span>';
			echo '</li>';
		}
		?>
	</ul>
	</div>
</section>

<?php if ( $can_decide ) : ?>
<section class="bp-card bp-decide-card" data-mhc-decision-card>
	<div class="bp-card__head bp-card__head--stack">
		<h2 class="bp-card__title"><?php echo mhc_icon( 'stethoscope' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__( 'تصمیم شما', 'medyar-health-clubs' ); ?></h2>
		<p class="bp-small"><?php echo esc_html__( 'بعد از ثبت، به بیمار پیامک می‌رود.', 'medyar-health-clubs' ); ?></p>
	</div>
	<div class="bp-decide" data-mhc-decision-chips>
		<label class="bp-decide__card is-on"><input type="radio" name="mhc_decision" value="rx" checked hidden><span class="bp-decide__ico" aria-hidden="true"><?php echo mhc_icon( 'rx' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><span class="bp-decide__txt"><span class="bp-decide__t"><?php echo esc_html__( 'نوشتن نسخه', 'medyar-health-clubs' ); ?></span><span class="bp-decide__d"><?php echo esc_html__( 'دارو و دستور مصرف را ثبت کنید و برای بیمار بفرستید.', 'medyar-health-clubs' ); ?></span></span><span class="bp-decide__check" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'check' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span></label>
		<label class="bp-decide__card"><input type="radio" name="mhc_decision" value="repeat" hidden><span class="bp-decide__ico" aria-hidden="true"><?php echo mhc_icon( 'bp-monitor' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><span class="bp-decide__txt"><span class="bp-decide__t"><?php echo esc_html__( 'فشار طبیعی است؛ دو روز دیگر پایش', 'medyar-health-clubs' ); ?></span><span class="bp-decide__d"><?php echo esc_html__( 'بیمار دوباره ۸ نوبت را ثبت می‌کند و گزارش تازه می‌آید.', 'medyar-health-clubs' ); ?></span></span><span class="bp-decide__check" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'check' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span></label>
		<label class="bp-decide__card"><input type="radio" name="mhc_decision" value="in_person" hidden><span class="bp-decide__ico" aria-hidden="true"><?php echo mhc_icon( 'stethoscope' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><span class="bp-decide__txt"><span class="bp-decide__t"><?php echo esc_html__( 'مراجعهٔ حضوری لازم است', 'medyar-health-clubs' ); ?></span><span class="bp-decide__d"><?php echo esc_html__( 'دوره برای ثبت نتیجهٔ نهایی مدیار می‌رود.', 'medyar-health-clubs' ); ?></span></span><span class="bp-decide__check" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'check' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span></label>
	</div>
	<label class="mns-field-block bp-decide__msg"><span class="mns-field-block__label"><?php echo esc_html__( 'پیام به بیمار (اختیاری)', 'medyar-health-clubs' ); ?></span><span class="arp-field-block__control arp-field-block__control--textarea"><textarea rows="3" data-mhc-decision-msg placeholder="<?php echo esc_attr__( 'این پیام همراه نتیجه برای بیمار می‌رود.', 'medyar-health-clubs' ); ?>"></textarea></span></label>
	<div class="bp-decide__go">
		<button type="button" class="mns-submit-btn" data-mhc-decision-submit><span data-mhc-decision-label><?php echo esc_html__( 'ادامه: نوشتن نسخه', 'medyar-health-clubs' ); ?></span></button>
	</div>
	<p class="bp-form-err" data-mhc-decision-err hidden role="alert" aria-live="polite"></p>
</section>
<?php elseif ( $can_seen ) : ?>
<section class="bp-card bp-decide-card" data-mhc-decision-card data-mhc-seen-only="1">
	<div class="bp-card__head bp-card__head--stack">
		<h2 class="bp-card__title"><?php echo mhc_icon( 'stethoscope' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__( 'گزارش بعد از دارو', 'medyar-health-clubs' ); ?></h2>
		<p class="bp-small"><?php echo esc_html__( 'پس از مشاهده، با دکمهٔ زیر دوره را برای ثبت نتیجهٔ مدیر آماده کنید.', 'medyar-health-clubs' ); ?></p>
	</div>
	<button type="button" class="mns-submit-btn bp-decide__btn" data-mhc-seen-submit><span><?php echo esc_html__( 'گزارش را دیدم', 'medyar-health-clubs' ); ?></span></button>
	<p class="bp-form-err" data-mhc-decision-err hidden role="alert" aria-live="polite"></p>
</section>
<?php elseif ( ! empty( $course['decision'] ) ) : ?>
<?php
$decision_labels = array(
	'rx'        => __( 'نسخه نوشته شد', 'medyar-health-clubs' ),
	'repeat'    => __( 'فشار طبیعی است؛ دو روز دیگر پایش', 'medyar-health-clubs' ),
	'in_person' => __( 'مراجعهٔ حضوری لازم است', 'medyar-health-clubs' ),
);
$decision_key = (string) ( $course['decision'] ?? '' );
?>
<section class="bp-card bp-decide-card">
	<div class="bp-card__head bp-card__head--stack">
		<h2 class="bp-card__title"><?php echo mhc_icon( 'stethoscope' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__( 'تصمیم ثبت‌شده', 'medyar-health-clubs' ); ?></h2>
	</div>
	<p class="bp-decide__done"><?php echo esc_html( $decision_labels[ $decision_key ] ?? $decision_key ); ?></p>
	<?php if ( ! empty( $course['doctor_message'] ) ) : ?>
		<p class="bp-muted bp-decide__note"><?php echo esc_html( (string) $course['doctor_message'] ); ?></p>
	<?php endif; ?>
	<?php if ( 'rx' === $decision_key && MHC_Prescriptions::for_course( $cid ) ) : ?>
		<div class="bp-decide__go">
			<a class="bp-btn bp-btn--primary" href="<?php echo esc_url( MHC_Print::rx_url( $cid ) ); ?>" target="_blank" rel="noopener"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'download' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__( 'دانلود PDF نسخه', 'medyar-health-clubs' ); ?></a>
		</div>
	<?php endif; ?>
</section>
<?php endif; ?>
