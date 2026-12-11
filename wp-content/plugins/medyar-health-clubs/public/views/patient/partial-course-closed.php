<?php
/**
 * P-11 Closed course summary + rating (mockup-aligned).
 *
 * @var array<string,mixed> $course
 * @var WP_User             $user
 * @var string              $doctor_name
 * @var int                 $cid
 * @var int                 $num
 * @var string              $rest
 * @var string              $nonce
 * @var array<string,mixed>|null $rx_row
 * @var string              $rx_url
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$uid     = (int) $user->ID;
$ord     = MHC_Patients::patient_course_ordinal( $uid, $cid );
$result  = (string) ( $course['result'] ?? '' );
$badge   = MHC_Course_Close::result_badge( $result );
$short   = MHC_Course_Close::result_short( $result );
$rating  = MHC_Ratings::for_course( $cid );
$nid     = (int) ( $course['nurse_user_id'] ?? 0 );
$start_j = '';
$end_j   = '';
if ( ! empty( $course['paid_at'] ) && class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'jdate_short' ) ) ) {
	$start_j = MNS_Format::jdate_short( (string) $course['paid_at'] );
} elseif ( ! empty( $course['created_at'] ) && class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'jdate_short' ) ) ) {
	$start_j = MNS_Format::jdate_short( (string) $course['created_at'] );
}
if ( ! empty( $course['closed_at'] ) && class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'jdate_short' ) ) ) {
	$end_j = MNS_Format::jdate_short( (string) $course['closed_at'] );
}
$range = ( $start_j && $end_j ) ? ( $start_j . ' تا ' . $end_j ) : ( $start_j ?: '—' );

$fa = static function ( $n ) {
	$s = (string) $n;
	if ( class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'digits' ) ) ) {
		return MNS_Format::digits( $s );
	}
	return $s;
};

$all_slots = MHC_Slots::for_course_all( $cid );
$total_n   = count( $all_slots );
$rec_n     = 0;
$rounds_seen = array();
foreach ( $all_slots as $s ) {
	if ( 'recorded' === (string) ( $s['status'] ?? '' ) ) {
		++$rec_n;
	}
	$rk = (string) ( $s['round'] ?? '1' );
	$rounds_seen[ $rk ] = true;
}
$rounds_avail = array();
if ( ! empty( $rounds_seen['1'] ) ) {
	$rounds_avail['1'] = __( 'پایش اولیه', 'medyar-health-clubs' );
}
if ( ! empty( $rounds_seen['2'] ) ) {
	$rounds_avail['2'] = __( 'بعد از دارو', 'medyar-health-clubs' );
}
foreach ( array_keys( $rounds_seen ) as $rk ) {
	if ( preg_match( '/^r\d+$/', $rk ) ) {
		$rounds_avail[ $rk ] = __( 'تکرار', 'medyar-health-clubs' );
		break;
	}
}
if ( ! $rounds_avail ) {
	$rounds_avail['1'] = __( 'پایش اولیه', 'medyar-health-clubs' );
}
$req_round = isset( $_GET['mhc_round'] ) ? sanitize_key( wp_unslash( (string) $_GET['mhc_round'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$active_round = ( $req_round && isset( $rounds_avail[ $req_round ] ) ) ? $req_round : array_key_first( $rounds_avail );

$star_svg = mhc_icon( 'star' ) ?: '<svg class="mns-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2L12 17.8 6.4 20.2l1.1-6.2L3 9.6l6.2-.9z"/></svg>';
$hints    = MHC_Ratings::CRITERIA_HINT;
$list_url = MHC_Pages::panel_url( 'patient', 'courses' );
$base_url = add_query_arg( 'course', $cid, MHC_Pages::panel_url( 'patient', 'course' ) );
$lead_doc = $doctor_name ? ( 'دکتر ' . $doctor_name ) : __( 'پزشک دوره', 'medyar-health-clubs' );
$nu       = $nid > 0 ? get_userdata( $nid ) : null;
$phone    = '';
if ( $nid > 0 ) {
	$phone = (string) get_user_meta( $nid, 'billing_phone', true );
	if ( '' === $phone ) {
		$phone = (string) get_user_meta( $nid, 'phone', true );
	}
}
?>
<header class="mns-page-header">
	<p class="mns-breadcrumb"><a href="<?php echo esc_url( $list_url ); ?>"><span class="mns-breadcrumb__icon" aria-hidden="true"><?php echo mhc_icon( 'chevron-left' ) ?: '‹'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><?php echo esc_html__( 'دوره‌های من', 'medyar-health-clubs' ); ?></a></p>
	<div class="arp-refs__head mns-page-header__row">
		<div class="arp-refs__intro mns-page-header__intro">
			<div class="mns-page-header__badge"><span class="bp-badge bp-badge--ok"><?php echo esc_html( $badge ); ?></span></div>
			<h1 class="arp-refs__title mns-page-header__title">
				<span class="arp-refs__title-icon mns-page-header__title-icon" aria-hidden="true"><?php echo mhc_icon( 'bp-monitor' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="arp-refs__title-text mns-page-header__title-text"><?php echo esc_html( sprintf( __( 'دوره‌ی شماره‌ی %s', 'medyar-health-clubs' ), $fa( $ord ) ) ); ?></span>
			</h1>
			<p class="arp-refs__lead mns-page-header__lead"><?php echo esc_html( $range ); ?></p>
		</div>
	</div>
</header>

<div class="bp-facts" style="--n:4;background:#fff;margin-bottom:24px">
	<div><span><?php echo esc_html__( 'پزشک', 'medyar-health-clubs' ); ?></span><b><?php echo esc_html( $lead_doc ); ?></b></div>
	<div><span><?php echo esc_html__( 'نتیجه‌ی دوره', 'medyar-health-clubs' ); ?></span><b><?php echo esc_html( $short ); ?></b></div>
	<div><span><?php echo esc_html__( 'نوبت‌های ثبت‌شده', 'medyar-health-clubs' ); ?></span><b><?php echo esc_html( $fa( $rec_n ) ); ?> <small><?php echo esc_html( sprintf( __( 'از %s', 'medyar-health-clubs' ), $fa( $total_n ) ) ); ?></small></b></div>
	<div><span><?php echo esc_html__( 'نسخه', 'medyar-health-clubs' ); ?></span><b><?php if ( $rx_row ) : ?><a href="<?php echo esc_url( $rx_url ); ?>" style="color:var(--mns-primary)"><?php echo esc_html__( 'مشاهده', 'medyar-health-clubs' ); ?></a><?php else : ?>—<?php endif; ?></b></div>
</div>

<?php if ( $nid > 0 && $nu ) : ?>
	<section class="bp-card" style="margin-bottom:24px;padding:14px 18px">
		<div class="bp-doc" style="margin:0">
			<span class="bp-doc__av"><?php echo esc_html( function_exists( 'mb_substr' ) ? mb_substr( $nu->display_name, 0, 1 ) : substr( $nu->display_name, 0, 1 ) ); ?></span>
			<div>
				<b><?php echo esc_html( $nu->display_name ); ?></b>
				<span><?php echo esc_html__( 'پرستار هماهنگ‌کننده', 'medyar-health-clubs' ); ?></span>
			</div>
			<?php if ( $phone ) : ?>
				<a class="bp-btn" href="<?php echo esc_url( 'tel:' . preg_replace( '/\D+/', '', $phone ) ); ?>"><?php echo esc_html__( 'تماس', 'medyar-health-clubs' ); ?></a>
			<?php endif; ?>
		</div>
	</section>
<?php endif; ?>

<div class="bp-card" style="margin-bottom:24px">
	<div class="bp-card__head">
		<h2 class="bp-card__title"><?php echo mhc_icon( 'bp-monitor' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__( 'نمودار و میانگین‌ها', 'medyar-health-clubs' ); ?></h2>
	</div>
	<?php if ( count( $rounds_avail ) > 1 ) : ?>
		<div class="bp-chips" style="margin-bottom:16px">
			<?php foreach ( $rounds_avail as $rk => $lab ) : ?>
				<a class="bp-chip<?php echo $rk === $active_round ? ' is-on' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'mhc_round', $rk, $base_url ) ); ?>"><?php echo esc_html( $lab ); ?></a>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
	<?php
	$round_slots = MHC_Slots::for_course( $cid, (string) $active_round );
	$report      = class_exists( 'MHC_Reports' ) ? MHC_Reports::summarize( $round_slots ) : array();
	$miss_n      = 0;
	foreach ( $round_slots as $s ) {
		if ( 'missed' === (string) ( $s['status'] ?? '' ) ) {
			++$miss_n;
		}
	}
	$pair = static function ( $v ) use ( $fa ) {
		if ( ! is_array( $v ) || ! isset( $v[0], $v[1] ) ) {
			return '—';
		}
		return $fa( (string) $v[0] ) . '/' . $fa( (string) $v[1] );
	};
	?>
	<div class="bp-stats bp-stats--report" style="--n:4;margin-bottom:18px">
		<div class="bp-stat bp-stat--navy">
			<span class="bp-stat__ico" aria-hidden="true"><?php echo mhc_icon( 'sun' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<span class="bp-stat__txt"><span><?php echo esc_html__( 'میانگین صبح', 'medyar-health-clubs' ); ?></span><b><bdi dir="ltr"><?php echo esc_html( $fa( (string) ( $report['morning']['summary'] ?? '—' ) ) ); ?></bdi></b><small><?php echo esc_html__( 'هر دو دست', 'medyar-health-clubs' ); ?></small></span>
		</div>
		<div class="bp-stat">
			<span class="bp-stat__ico" aria-hidden="true"><?php echo mhc_icon( 'moon' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<span class="bp-stat__txt"><span><?php echo esc_html__( 'میانگین شب', 'medyar-health-clubs' ); ?></span><b><bdi dir="ltr"><?php echo esc_html( $fa( (string) ( $report['night']['summary'] ?? '—' ) ) ); ?></bdi></b><small><?php echo esc_html__( 'هر دو دست', 'medyar-health-clubs' ); ?></small></span>
		</div>
		<div class="bp-stat bp-stat--amber">
			<span class="bp-stat__ico" aria-hidden="true"><?php echo mhc_icon( 'flag' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<span class="bp-stat__txt"><span><?php echo esc_html__( 'بیشترین', 'medyar-health-clubs' ); ?></span><b><bdi dir="ltr"><?php echo esc_html( $fa( $report['max']['r_sys'] ?? null ) . '/' . $fa( $report['max']['r_dia'] ?? null ) ); ?></bdi></b><small><?php echo esc_html__( 'دست راست', 'medyar-health-clubs' ); ?></small></span>
		</div>
		<div class="bp-stat bp-stat--red">
			<span class="bp-stat__ico" aria-hidden="true"><?php echo mhc_icon( 'alert' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<span class="bp-stat__txt"><span><?php echo esc_html__( 'بالای مرز ۱۴۰/۹۰', 'medyar-health-clubs' ); ?></span><b><?php echo esc_html( $fa( (int) ( $report['high_n'] ?? 0 ) ) ); ?></b><small><?php echo esc_html__( 'نوبت‌های ثبت‌شده', 'medyar-health-clubs' ); ?></small></span>
		</div>
	</div>
	<?php
	$mhc_monitor_charts_only = true;
	$mhc_monitor_hide_slots  = true;
	$mhc_monitor_round       = (string) $active_round;
	$num                     = $ord;
	include MHC_PLUGIN_DIR . 'public/views/patient/partial-monitor.php';
	?>
</div>

<section class="bp-card" data-mhc-rate data-mhc-course-id="<?php echo esc_attr( (string) $cid ); ?>" data-mhc-rest-url="<?php echo esc_attr( $rest ); ?>" data-mhc-rest-nonce="<?php echo esc_attr( $nonce ); ?>">
	<h2 class="bp-card__title" style="margin-bottom:6px"><?php echo $star_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__( 'به پزشک این دوره امتیاز دهید', 'medyar-health-clubs' ); ?></h2>
	<?php if ( $rating ) : ?>
		<p class="bp-muted" style="margin-bottom:8px"><?php echo esc_html__( 'امتیاز شما ثبت شد.', 'medyar-health-clubs' ); ?></p>
		<?php foreach ( MHC_Ratings::CRITERIA as $ck => $clab ) : ?>
			<?php $v = (int) ( $rating[ $ck ] ?? 0 ); ?>
			<div class="bp-rate">
				<div>
					<b><?php echo esc_html( $clab ); ?></b>
					<span><?php echo esc_html( $hints[ $ck ] ?? '' ); ?></span>
				</div>
				<span class="bp-stars" aria-hidden="true">
					<?php for ( $s = 1; $s <= 5; $s++ ) : ?>
						<span class="<?php echo $s <= $v ? 'on' : ''; ?>"><?php echo $star_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<?php endfor; ?>
				</span>
			</div>
		<?php endforeach; ?>
	<?php else : ?>
		<p class="bp-muted" style="margin-bottom:8px"><?php echo esc_html__( 'امتیاز شما بدون نام به پزشک نشان داده می‌شود.', 'medyar-health-clubs' ); ?></p>
		<?php foreach ( MHC_Ratings::CRITERIA as $ck => $clab ) : ?>
			<div class="bp-rate">
				<div>
					<b><?php echo esc_html( $clab ); ?></b>
					<span><?php echo esc_html( $hints[ $ck ] ?? '' ); ?></span>
				</div>
				<span class="bp-stars" data-mhc-rate-stars="<?php echo esc_attr( $ck ); ?>" role="radiogroup" aria-label="<?php echo esc_attr( $clab ); ?>">
					<input type="hidden" data-mhc-rate-f="<?php echo esc_attr( $ck ); ?>" value="0" />
					<?php for ( $s = 1; $s <= 5; $s++ ) : ?>
						<button type="button" class="bp-star-btn" data-mhc-star="<?php echo esc_attr( (string) $s ); ?>" aria-label="<?php echo esc_attr( (string) $s ); ?>"><?php echo $star_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
					<?php endfor; ?>
				</span>
			</div>
		<?php endforeach; ?>
		<label class="mns-field-block" style="margin-top:12px"><span class="mns-field-block__label"><?php echo esc_html__( 'نظر شما (اختیاری)', 'medyar-health-clubs' ); ?></span>
			<textarea class="bp-textarea" rows="3" data-mhc-rate-comment placeholder="<?php echo esc_attr__( 'نظر شما (اختیاری)…', 'medyar-health-clubs' ); ?>"></textarea>
		</label>
		<div class="bp-actions" style="margin-top:14px">
			<button type="button" class="mns-submit-btn" data-mhc-rate-submit style="width:auto;min-width:200px"><?php echo esc_html__( 'ثبت امتیاز', 'medyar-health-clubs' ); ?></button>
		</div>
		<p class="bp-small" data-mhc-rate-err hidden style="color:#b32d2e;margin-top:8px" role="alert"></p>
	<?php endif; ?>
</section>
