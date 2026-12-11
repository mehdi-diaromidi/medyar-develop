<?php
/**
 * P-10 My courses + start new course (mockup-aligned).
 *
 * @var WP_User $user
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$uid     = (int) $user->ID;
$courses = MHC_Patients::all_courses( $uid );
$open    = MHC_Patients::open_course( $uid, 0 ); // the quick «دوره‌ی جدید» box below is for the account holder
$rest    = esc_url_raw( rest_url( MHC_REST::NS . '/' ) );
$nonce   = wp_create_nonce( 'wp_rest' );
$cookie  = MHC_Invites::current_ref( $uid );
$link_doc = '';
$prev_doc = '';
$prev     = MHC_Patients::last_closed_course( $uid, 0 );
if ( is_array( $prev ) && ! empty( $prev['doctor_id'] ) ) {
	global $wpdb;
	$d = $wpdb->get_row( $wpdb->prepare( 'SELECT first_name,last_name FROM ' . MHC_DB::table( 'doctors' ) . ' WHERE id=%d', (int) $prev['doctor_id'] ), ARRAY_A ); // phpcs:ignore
	if ( $d ) {
		$prev_doc = trim( (string) ( $d['first_name'] ?? '' ) . ' ' . (string) ( $d['last_name'] ?? '' ) );
	}
}
if ( is_array( $cookie ) && ! empty( $cookie['doctor_id'] ) ) {
	global $wpdb;
	$d = $wpdb->get_row( $wpdb->prepare( 'SELECT first_name,last_name FROM ' . MHC_DB::table( 'doctors' ) . ' WHERE id=%d', (int) $cookie['doctor_id'] ), ARRAY_A ); // phpcs:ignore
	if ( $d ) {
		$link_doc = trim( (string) ( $d['first_name'] ?? '' ) . ' ' . (string) ( $d['last_name'] ?? '' ) );
	}
}
$fa = static function ( $n ) {
	$s = (string) $n;
	if ( class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'digits' ) ) ) {
		return MNS_Format::digits( $s );
	}
	return $s;
};
$jdate = static function ( $utc ) {
	if ( ! $utc ) {
		return '';
	}
	if ( class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'jdate_short' ) ) ) {
		return MNS_Format::jdate_short( (string) $utc );
	}
	return (string) $utc;
};
$doc_name = static function ( $did ) {
	$did = (int) $did;
	if ( $did < 1 ) {
		return '';
	}
	global $wpdb;
	$d = $wpdb->get_row( $wpdb->prepare( 'SELECT first_name,last_name FROM ' . MHC_DB::table( 'doctors' ) . ' WHERE id=%d', $did ), ARRAY_A ); // phpcs:ignore
	if ( ! $d ) {
		return '';
	}
	return trim( (string) ( $d['first_name'] ?? '' ) . ' ' . (string) ( $d['last_name'] ?? '' ) );
};
$default_mode = $prev_doc ? 'same_doctor' : 'medyar';
if ( $link_doc && ( ! $prev_doc || $link_doc !== $prev_doc ) ) {
	$default_mode = 'medyar';
}
?>
<header class="mns-page-header">
	<div class="arp-refs__head mns-page-header__row">
		<div class="arp-refs__intro mns-page-header__intro">
			<h1 class="arp-refs__title mns-page-header__title">
				<span class="arp-refs__title-icon mns-page-header__title-icon" aria-hidden="true"><?php echo mhc_icon( 'list' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="arp-refs__title-text mns-page-header__title-text"><?php echo esc_html__( 'دوره‌های من', 'medyar-health-clubs' ); ?></span>
			</h1>
			<p class="arp-refs__lead mns-page-header__lead"><?php echo esc_html__( 'دوره‌های پایش شما و بیماران‌تان، از جدید به قدیم.', 'medyar-health-clubs' ); ?></p>
		</div>
		<div class="mns-page-header__actions">
			<a class="bp-btn bp-btn--primary" href="<?php echo esc_url( MHC_Pages::panel_url( 'patient', 'signup' ) ); ?>"><?php echo mhc_icon( 'plus' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__( 'دوره‌ی جدید', 'medyar-health-clubs' ); ?></a>
		</div>
	</div>
</header>

<div class="bp-stack" data-mhc-courses-list data-mhc-rest-url="<?php echo esc_attr( $rest ); ?>" data-mhc-rest-nonce="<?php echo esc_attr( $nonce ); ?>">
	<?php if ( $courses ) : ?>
		<div class="bp-card bp-card--flush">
			<ul class="bp-list">
				<?php foreach ( $courses as $c ) : ?>
					<?php
					$cid   = (int) ( $c['id'] ?? 0 );
					$st    = (string) ( $c['status'] ?? '' );
					$ord   = MHC_Patients::patient_course_ordinal( $uid, $cid );
					$who   = 0 === (int) ( $c['mns_patient_id'] ?? 0 ) ? __( 'خودم', 'medyar-health-clubs' ) : MHC_Patients::course_patient_name( $c );
					$url   = add_query_arg( 'course', $cid, MHC_Pages::panel_url( 'patient', 'course' ) );
					$dname = $doc_name( (int) ( $c['doctor_id'] ?? 0 ) );
					$dlab  = $dname ? ( 'دکتر ' . $dname ) : __( 'پزشک هنوز مشخص نشده', 'medyar-health-clubs' );
					$start = $jdate( $c['paid_at'] ?? ( $c['created_at'] ?? '' ) );
					$end   = $jdate( $c['closed_at'] ?? '' );
					if ( 'closed' === $st && $start && $end ) {
						$sub = $start . ' تا ' . $end . ' · ' . $dlab;
					} elseif ( $start ) {
						$sub = 'شروع ' . $start . ' · ' . $dlab;
					} else {
						$sub = $dlab;
					}
					$result_key = (string) ( $c['result'] ?? '' );
					if ( 'closed' === $st && $result_key && isset( MHC_Course_Close::RESULT_BADGES[ $result_key ] ) ) {
						$badge = MHC_Course_Close::result_badge( $result_key );
						$bcls  = 'bp-badge--muted';
						$ico   = mhc_icon( 'check' ) ?: '';
					} elseif ( 'closed' === $st ) {
						$badge = __( 'بسته شد', 'medyar-health-clubs' );
						$bcls  = 'bp-badge--muted';
						$ico   = mhc_icon( 'check' ) ?: '';
					} elseif ( 'expired' === $st ) {
						$badge = __( 'منقضی شد', 'medyar-health-clubs' );
						$bcls  = 'bp-badge--muted';
						$ico   = mhc_icon( 'clock' ) ?: '';
					} else {
						$badge = MHC_Labels::course_status( $st );
						$bcls  = 'bp-badge--ok';
						$ico   = mhc_icon( 'bp-monitor' ) ?: '';
					}
					?>
					<li class="bp-li">
						<a href="<?php echo esc_url( $url ); ?>" style="display:contents;color:inherit;text-decoration:none">
							<span class="bp-li__ico"<?php echo 'closed' !== $st ? ' style="background:rgba(17,75,95,.08);color:var(--mns-navy)"' : ''; ?> aria-hidden="true"><?php echo $ico; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<div>
								<b><?php echo esc_html( sprintf( __( 'دوره‌ی شماره‌ی %1$s · %2$s', 'medyar-health-clubs' ), $fa( $ord ), $who ) ); ?></b>
								<span class="s"><?php echo esc_html( $sub ); ?></span>
							</div>
							<span class="bp-badge <?php echo esc_attr( $bcls ); ?>"><?php echo esc_html( $badge ); ?></span>
							<span class="go" aria-hidden="true"><?php echo mhc_icon( 'chevron-left' ) ?: '‹'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php else : ?>
		<p class="bp-muted"><?php echo esc_html__( 'هنوز دوره‌ای ندارید.', 'medyar-health-clubs' ); ?></p>
	<?php endif; ?>

	<?php if ( ! $open ) : ?>
		<section class="bp-card" style="margin-top:24px" data-mhc-new-course id="mhc-new-course">
			<h2 class="bp-card__title" style="margin-bottom:12px"><?php echo mhc_icon( 'plus' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__( 'دوره‌ی جدید برای خودم', 'medyar-health-clubs' ); ?></h2>
			<p class="bp-muted" style="margin-bottom:16px"><?php echo esc_html__( 'دوره‌ی جدید از اول طی می‌شود: پرداخت، پرونده، پایش و نسخه. پزشک را انتخاب کنید:', 'medyar-health-clubs' ); ?></p>
			<?php if ( $link_doc ) : ?>
				<p class="bp-note" style="margin-bottom:16px"><?php echo esc_html( sprintf( __( 'لینک دعوت دکتر %s هنوز معتبر است؛ در صورت انتخاب «مدیار»، همان پزشک پیش‌فرض می‌ماند مگر گزینه‌ی دیگر را بزنید.', 'medyar-health-clubs' ), $link_doc ) ); ?></p>
			<?php endif; ?>
			<div class="bp-choices" style="grid-template-columns:1fr 1fr">
				<button type="button" class="bp-choice<?php echo 'same_doctor' === $default_mode ? ' is-on' : ''; ?>" data-mhc-new-pick="same_doctor" <?php disabled( ! $prev_doc ); ?>>
					<span class="bp-choice__ico" aria-hidden="true"><?php echo mhc_icon( 'user' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<div>
						<b><?php echo esc_html__( 'با همان پزشک قبلی', 'medyar-health-clubs' ); ?></b>
						<span><?php echo esc_html( $prev_doc ? ( 'دکتر ' . $prev_doc ) : __( 'دوره‌ی بسته‌شده‌ی قبلی ندارید', 'medyar-health-clubs' ) ); ?></span>
					</div>
					<span class="bp-radio" aria-hidden="true"></span>
				</button>
				<button type="button" class="bp-choice<?php echo 'medyar' === $default_mode ? ' is-on' : ''; ?>" data-mhc-new-pick="medyar">
					<span class="bp-choice__ico" aria-hidden="true"><?php echo mhc_icon( 'users' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<div>
						<b><?php echo esc_html__( 'پزشک را مدیار انتخاب کند', 'medyar-health-clubs' ); ?></b>
						<span><?php echo esc_html__( 'بر اساس شهر و نوبت‌های خالی پزشک‌ها', 'medyar-health-clubs' ); ?></span>
					</div>
					<span class="bp-radio" aria-hidden="true"></span>
				</button>
			</div>
			<input type="hidden" data-mhc-new-mode-val value="<?php echo esc_attr( $default_mode ); ?>" />
			<p class="bp-small" style="margin:12px 0 0"><?php echo esc_html__( 'اگر پزشک دیگری لینک معرفی برایتان فرستاده، از همان لینک وارد شوید.', 'medyar-health-clubs' ); ?></p>
			<label class="mns-field-block" style="margin:16px 0 12px"><span class="mns-field-block__label"><input type="checkbox" data-mhc-new-consent> <?php echo esc_html__( 'قوانین باشگاه را می‌پذیرم', 'medyar-health-clubs' ); ?></span></label>
			<button type="button" class="mns-submit-btn" data-mhc-new-submit style="width:auto;min-width:200px"><?php echo esc_html__( 'ادامه', 'medyar-health-clubs' ); ?></button>
			<p class="bp-small" data-mhc-new-err hidden style="color:#b32d2e;margin-top:10px" role="alert"></p>
		</section>
	<?php endif; ?>
</div>
