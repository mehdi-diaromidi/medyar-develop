<?php
/**
 * Doctor dashboard (D-03).
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$doc = MHC_Access::approved_doctor( (int) $user->ID );
if ( ! is_array( $doc ) ) {
	$doc = MHC_Access::doctor_row( (int) $user->ID );
}
$first     = is_array( $doc ) ? trim( (string) ( $doc['first_name'] ?? '' ) ) : '';
$last      = is_array( $doc ) ? trim( (string) ( $doc['last_name'] ?? '' ) ) : '';
$full_name = trim( $first . ' ' . $last );
if ( '' === $full_name ) {
	$full_name = (string) $user->display_name;
}
$short_name = '' !== $last ? $last : $full_name;
$available  = is_array( $doc ) ? ! empty( $doc['available'] ) : true;
$invite_code = is_array( $doc ) ? trim( (string) ( $doc['invite_code'] ?? '' ) ) : '';
$invite_url  = '' !== $invite_code ? MHC_Pages::invite_url( $invite_code ) : '';
$invite_disp = '' !== $invite_url ? MHC_Invites::display_url( $invite_url ) : '';

$doctor_id    = is_array( $doc ) ? (int) ( $doc['id'] ?? 0 ) : 0;
$counts       = MHC_Doctor_Patients::counts( $doctor_id );
$ready_n      = (int) ( $counts['review'] ?? 0 );
$monitoring_n = (int) ( $counts['monitoring'] ?? 0 );
$pending_pay  = (int) ( $counts['pending_pay'] ?? 0 );
$closed_n     = (int) ( $counts['closed'] ?? 0 );
$rating_avg   = is_array( $doc ) ? (float) ( $doc['rating_avg'] ?? 0 ) : 0.0;
$rating_n     = is_array( $doc ) ? (int) ( $doc['rating_n'] ?? 0 ) : 0;
$ready_rows   = array();
$other_rows   = array();

$fa = static function ( $n ) {
	$s = (string) (int) $n;
	return class_exists( 'MNS_Format', false ) ? MNS_Format::digits( $s ) : $s;
};

if ( $doctor_id > 0 ) {
	$ready_pack = MHC_Doctor_Patients::query( $doctor_id, 'review', '', 1, 5 );
	foreach ( (array) ( $ready_pack['rows'] ?? array() ) as $row ) {
		$ready_rows[] = array(
			'name' => (string) ( $row['name'] ?? '' ),
			'sub'  => (string) ( $row['detail'] ?? $row['meta'] ?? '' ),
			'url'  => (string) ( $row['url'] ?? '#' ),
		);
	}
	$other_pack = MHC_Doctor_Patients::query( $doctor_id, 'all', '', 1, 8 );
	foreach ( (array) ( $other_pack['rows'] ?? array() ) as $row ) {
		if ( ! empty( $row['reviewable'] ) ) {
			continue;
		}
		$other_rows[] = array(
			'name'  => (string) ( $row['name'] ?? '' ),
			'sub'   => (string) ( $row['detail'] ?? $row['meta'] ?? '' ),
			'badge' => (string) ( $row['badge'] ?? '' ),
			'url'   => (string) ( $row['url'] ?? '#' ),
		);
		if ( count( $other_rows ) >= 5 ) {
			break;
		}
	}
}

// Oldest waiting report: the welcome card points straight at it.
$oldest = null;
if ( $doctor_id > 0 && $ready_n > 0 ) {
	global $wpdb;
	$ct_tbl = MHC_DB::table( 'courses' );
	$oldest = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT id, patient_user_id, status, updated_at FROM {$ct_tbl} WHERE doctor_id = %d AND club = 'bp' AND status IN ('review','review_after') ORDER BY updated_at ASC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$doctor_id
		),
		ARRAY_A
	);
}
$oldest_name = '';
$oldest_url  = '';
$oldest_sub  = '';
if ( is_array( $oldest ) ) {
	$o_uid       = (int) $oldest['patient_user_id'];
	$oldest_name = trim( (string) get_user_meta( $o_uid, 'first_name', true ) . ' ' . (string) get_user_meta( $o_uid, 'last_name', true ) );
	if ( '' === $oldest_name ) {
		$o_user      = get_userdata( $o_uid );
		$oldest_name = $o_user ? (string) $o_user->display_name : 'بیمار';
	}
	$oldest_url = MHC_Pages::panel_url( 'doctor', 'course' ) . '&course=' . (int) $oldest['id'];
	$o_kind     = 'review_after' === (string) $oldest['status'] ? 'پایش بعد از دارو' : 'پایش اولیه';
	$o_ts       = strtotime( (string) $oldest['updated_at'] . ' UTC' );
	$o_when     = ( $o_ts && class_exists( 'MNS_Format', false ) ) ? MNS_Format::human( $o_ts ) : '';
	$oldest_sub = '' !== $o_when ? sprintf( '%1$s · آماده از %2$s', $o_kind, $o_when ) : $o_kind;
}

$today_ts  = strtotime( MHC_Clock::now_utc() . ' UTC' );
$today_lbl = class_exists( 'MNS_Format', false ) ? MNS_Format::jdate( $today_ts ) : '';
$hello     = sprintf( 'سلام دکتر %s', $short_name );
if ( '' !== $today_lbl ) {
	$hello .= ' · ' . $today_lbl;
}
$todo = $ready_n > 0;
if ( $todo ) {
	$welcome_lead = 1 === $ready_n
		? 'پایش این بیمار تمام شده و گزارشش منتظر تصمیم شماست. بعد از ثبت تصمیم، به بیمار پیامک می‌رود.'
		: 'از قدیمی‌ترین گزارش شروع کنید. بعد از ثبت هر تصمیم، به بیمار پیامک می‌رود.';
} else {
	$welcome_lead = 'همهٔ گزارش‌ها بررسی شده‌اند. وقتی پایش بیماری تمام شود، گزارشش همین‌جا نشان داده می‌شود.';
}

$invite_panel = MHC_Pages::panel_url( 'doctor', 'invite' );
$patients_url = MHC_Pages::panel_url( 'doctor', 'patients' );
?>
<header class="mns-page-header">
	<div class="arp-refs__head mns-page-header__row">
		<div class="arp-refs__intro mns-page-header__intro">
			<h1 class="arp-refs__title mns-page-header__title">
				<span class="arp-refs__title-icon mns-page-header__title-icon" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'home' ) : mhc_icon( 'home' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="arp-refs__title-text mns-page-header__title-text"><?php echo esc_html__( 'داشبورد', 'medyar-health-clubs' ); ?></span>
			</h1>
			<p class="arp-refs__lead mns-page-header__lead"><?php echo esc_html__( 'بیمارانی که منتظر بررسی شما هستند و وضعیت بقیهٔ بیماران.', 'medyar-health-clubs' ); ?></p>
		</div>
	</div>
</header>

<section class="bp-welcome <?php echo $todo ? 'bp-welcome--todo' : 'bp-welcome--calm'; ?>">
	<div class="bp-welcome__body">
		<p class="bp-welcome__hi"><?php echo esc_html( $hello ); ?></p>
		<?php if ( $todo ) : ?>
			<h2 class="bp-welcome__title"><span class="bp-welcome__num"><?php echo esc_html( $fa( $ready_n ) ); ?></span><?php echo esc_html__( 'گزارش منتظر بررسی شماست', 'medyar-health-clubs' ); ?></h2>
		<?php else : ?>
			<h2 class="bp-welcome__title"><span class="bp-welcome__ok" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'check-circle' ) : mhc_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><?php echo esc_html__( 'گزارشی منتظر شما نیست', 'medyar-health-clubs' ); ?></h2>
		<?php endif; ?>
		<p class="bp-welcome__lead"><?php echo esc_html( $welcome_lead ); ?></p>

		<?php if ( $todo && '' !== $oldest_url ) : ?>
			<a class="bp-welcome__next" href="<?php echo esc_url( $oldest_url ); ?>">
				<span class="bp-welcome__next-ico" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'file-text' ) : mhc_icon( 'file-text' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="bp-welcome__next-txt">
					<small><?php echo esc_html( 1 === $ready_n ? 'گزارش آماده' : 'قدیمی‌ترین گزارش' ); ?></small>
					<b><?php echo esc_html( $oldest_name ); ?></b>
					<span><?php echo esc_html( $oldest_sub ); ?></span>
				</span>
				<span class="bp-btn bp-btn--primary bp-welcome__go"><?php echo esc_html__( 'بررسی گزارش', 'medyar-health-clubs' ); ?></span>
			</a>
			<?php if ( $ready_n > 1 ) : ?>
				<a class="bp-welcome__more" href="<?php echo esc_url( add_query_arg( 'mhc_filter', 'review', $patients_url ) ); ?>"><?php echo esc_html( sprintf( 'دیدن همهٔ %s گزارش آماده', $fa( $ready_n ) ) ); ?></a>
			<?php endif; ?>
		<?php else : ?>
			<div class="bp-welcome__acts">
				<a class="bp-btn bp-btn--primary" href="<?php echo esc_url( $invite_panel ); ?>">
					<?php echo mhc_icon( 'link-invite' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php echo esc_html__( 'معرفی بیمار', 'medyar-health-clubs' ); ?>
				</a>
				<a class="bp-btn bp-btn--quiet" href="<?php echo esc_url( $patients_url ); ?>"><?php echo esc_html__( 'دیدن بیماران', 'medyar-health-clubs' ); ?></a>
			</div>
		<?php endif; ?>
	</div>
	<?php
	$pic = MHC_UI::picture( 'doctor-desk', 440, 300, '' );
	if ( $pic ) {
		echo '<div class="bp-welcome__art">' . $pic . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
	?>
</section>

<div class="bp-stats" style="--n:4;margin-bottom:24px">
	<div class="bp-stat bp-stat--navy">
		<span class="bp-stat__ico" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'file-text' ) : mhc_icon( 'file-text' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<span class="bp-stat__txt"><span><?php echo esc_html__( 'آماده بررسی شما', 'medyar-health-clubs' ); ?></span><b><?php echo esc_html( $fa( $ready_n ) ); ?></b><small><?php echo esc_html__( 'بیمار', 'medyar-health-clubs' ); ?></small></span>
	</div>
	<div class="bp-stat">
		<span class="bp-stat__ico" aria-hidden="true"><?php echo mhc_icon( 'bp-monitor' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<span class="bp-stat__txt"><span><?php echo esc_html__( 'در حال پایش', 'medyar-health-clubs' ); ?></span><b><?php echo esc_html( $fa( $monitoring_n ) ); ?></b><small><?php echo esc_html__( 'بیمار', 'medyar-health-clubs' ); ?></small></span>
	</div>
	<div class="bp-stat bp-stat--amber">
		<span class="bp-stat__ico" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'wallet' ) : mhc_icon( 'wallet' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<span class="bp-stat__txt"><span><?php echo esc_html__( 'در انتظار پرداخت', 'medyar-health-clubs' ); ?></span><b><?php echo esc_html( $fa( $pending_pay ) ); ?></b><small><?php echo esc_html__( 'بیمار', 'medyar-health-clubs' ); ?></small></span>
	</div>
	<div class="bp-stat bp-stat--green">
		<span class="bp-stat__ico" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'check-circle' ) : mhc_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<span class="bp-stat__txt"><span><?php echo esc_html__( 'دوره‌های تمام‌شده', 'medyar-health-clubs' ); ?></span><b><?php echo esc_html( $fa( $closed_n ) ); ?></b><small><?php echo esc_html__( 'از ابتدا', 'medyar-health-clubs' ); ?></small></span>
	</div>
</div>

<div class="bp-grid bp-grid--side" data-mhc-ddash data-mns-ndash>
	<div>
		<div class="bp-card bp-card--flush">
			<div class="bp-card__head">
				<h2 class="bp-card__title">
					<?php echo function_exists( 'mns_icon' ) ? mns_icon( 'clock' ) : mhc_icon( 'clock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php echo esc_html__( 'آماده بررسی شما', 'medyar-health-clubs' ); ?>
				</h2>
				<span class="bp-badge bp-badge--navy"><?php echo esc_html( $fa( $ready_n ) . ' بیمار' ); ?></span>
			</div>
			<?php if ( $ready_rows ) : ?>
				<ul class="bp-list">
					<?php foreach ( $ready_rows as $row ) : ?>
						<li class="bp-li">
							<span class="bp-li__ico" style="background:rgba(17,75,95,.08);color:var(--mns-navy)" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'file-text' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<div>
								<b><?php echo esc_html( (string) ( $row['name'] ?? '' ) ); ?></b>
								<span class="s"><?php echo esc_html( (string) ( $row['sub'] ?? '' ) ); ?></span>
							</div>
							<span></span>
							<a class="bp-btn bp-btn--sm bp-btn--primary" href="<?php echo esc_url( (string) ( $row['url'] ?? '#' ) ); ?>"><?php echo esc_html__( 'بررسی و نسخه', 'medyar-health-clubs' ); ?></a>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<p class="bp-muted" style="padding:20px 24px"><?php echo esc_html__( 'هنوز گزارشی برای بررسی آماده نیست. وقتی پایش بیمار تمام شود، اینجا دیده می‌شود.', 'medyar-health-clubs' ); ?></p>
			<?php endif; ?>
		</div>

		<div class="bp-card bp-card--flush" style="margin-top:24px">
			<div class="bp-card__head">
				<h2 class="bp-card__title">
					<?php echo function_exists( 'mns_icon' ) ? mns_icon( 'users' ) : mhc_icon( 'users' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php echo esc_html__( 'بیماران دیگر', 'medyar-health-clubs' ); ?>
				</h2>
				<a class="bp-small" href="<?php echo esc_url( $patients_url ); ?>" style="color:var(--mns-primary)"><?php echo esc_html__( 'همهٔ بیماران', 'medyar-health-clubs' ); ?></a>
			</div>
			<?php if ( $other_rows ) : ?>
				<ul class="bp-list">
					<?php foreach ( $other_rows as $row ) : ?>
						<li class="bp-li">
							<span class="bp-li__ico" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'user' ) : mhc_icon( 'user' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<div>
								<b><?php echo esc_html( (string) ( $row['name'] ?? '' ) ); ?></b>
								<span class="s"><?php echo esc_html( (string) ( $row['sub'] ?? '' ) ); ?></span>
							</div>
							<span class="bp-badge"><?php echo esc_html( (string) ( $row['badge'] ?? '' ) ); ?></span>
							<a class="go" href="<?php echo esc_url( (string) ( $row['url'] ?? '#' ) ); ?>" aria-label="<?php echo esc_attr__( 'مشاهده', 'medyar-health-clubs' ); ?>"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'chevron-left' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<p class="bp-muted" style="padding:20px 24px"><?php echo esc_html__( 'هنوز بیماری ندارید. از «معرفی بیمار» لینک اختصاصی خود را بفرستید.', 'medyar-health-clubs' ); ?></p>
			<?php endif; ?>
		</div>
	</div>

	<div class="bp-stack">
		<div class="bp-card">
			<h2 class="bp-card__title">
				<?php echo function_exists( 'mns_icon' ) ? mns_icon( 'user-check' ) : mhc_icon( 'user' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo esc_html__( 'وضعیت شما', 'medyar-health-clubs' ); ?>
			</h2>
			<div class="mns-ndash">
				<button
					type="button"
					class="mns-ndash__accept<?php echo $available ? ' is-on' : ''; ?>"
					role="switch"
					aria-checked="<?php echo $available ? 'true' : 'false'; ?>"
					data-mhc-accept
					data-mns-accept
					data-live="1"
					data-on-text="<?php echo esc_attr__( 'در دسترس هستم', 'medyar-health-clubs' ); ?>"
					data-off-text="<?php echo esc_attr__( 'بیمار جدید نمی‌گیرم', 'medyar-health-clubs' ); ?>"
					data-fail-text="<?php echo esc_attr__( 'ثبت نشد، دوباره تلاش کنید.', 'medyar-health-clubs' ); ?>"
				>
					<span class="mns-ndash__accept-text">
						<span class="mns-ndash__accept-label"><?php echo esc_html__( 'پذیرش بیمار جدید', 'medyar-health-clubs' ); ?></span>
						<span class="mns-ndash__accept-state" data-mhc-accept-state data-mns-accept-state>
							<?php echo $available ? esc_html__( 'در دسترس هستم', 'medyar-health-clubs' ) : esc_html__( 'بیمار جدید نمی‌گیرم', 'medyar-health-clubs' ); ?>
						</span>
					</span>
					<span class="mns-ndash__switch" aria-hidden="true"></span>
				</button>
				<div class="mns-collapse mns-ndash__accept-more<?php echo $available ? '' : ' is-open'; ?>" data-mhc-accept-hint data-mns-accept-hint<?php echo $available ? ' inert' : ''; ?>>
					<div class="mns-collapse__inner">
						<p class="mns-ndash__hint" data-mhc-accept-hint-text data-mns-accept-hint-text data-default="<?php echo esc_attr__( 'روی بیمارانی که بدون لینک می‌آیند اثر دارد؛ لینک خودتان همیشه کار می‌کند.', 'medyar-health-clubs' ); ?>">
							<?php echo esc_html__( 'روی بیمارانی که بدون لینک می‌آیند اثر دارد؛ لینک خودتان همیشه کار می‌کند.', 'medyar-health-clubs' ); ?>
						</p>
					</div>
				</div>
			</div>
			<p class="bp-small" style="margin:12px 0 0"><?php echo esc_html__( 'روی بیمارانی که بدون لینک می‌آیند اثر دارد؛ لینک خودتان همیشه کار می‌کند.', 'medyar-health-clubs' ); ?></p>
		</div>

		<div class="bp-card">
			<h2 class="bp-card__title">
				<?php echo mhc_icon( 'link-invite' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo esc_html__( 'لینک معرفی بیمار', 'medyar-health-clubs' ); ?>
			</h2>
			<?php if ( '' !== $invite_disp ) : ?>
				<div class="bp-linkbox" title="<?php echo esc_attr( $invite_url ); ?>">
					<bdi dir="ltr"><?php echo esc_html( $invite_disp ); ?></bdi>
				</div>
				<button type="button" class="bp-btn bp-btn--primary bp-btn--block" data-mhc-copy="<?php echo esc_attr( $invite_url ); ?>" data-mhc-copy-done="<?php echo esc_attr__( 'کپی شد', 'medyar-health-clubs' ); ?>">
					<?php echo function_exists( 'mns_icon' ) ? mns_icon( 'copy' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span data-mhc-copy-label><?php echo esc_html__( 'کپی لینک', 'medyar-health-clubs' ); ?></span>
				</button>
			<?php else : ?>
				<p class="bp-muted"><?php echo esc_html__( 'لینک دعوت هنوز ساخته نشده است.', 'medyar-health-clubs' ); ?></p>
			<?php endif; ?>
		</div>

		<div class="bp-card">
			<h2 class="bp-card__title">
				<?php echo function_exists( 'mns_icon' ) ? mns_icon( 'star' ) : mhc_icon( 'star' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo esc_html__( 'امتیاز شما', 'medyar-health-clubs' ); ?>
			</h2>
			<?php if ( $rating_n > 0 ) : ?>
				<div class="bp-between">
					<b style="font-size:1.5rem;color:var(--mns-heading)"><?php echo esc_html( class_exists( 'MNS_Format', false ) ? MNS_Format::digits( number_format( $rating_avg, 1, '٫', '' ) ) : number_format( $rating_avg, 1 ) ); ?> <small class="bp-small"><?php echo esc_html__( 'از ۵', 'medyar-health-clubs' ); ?></small></b>
					<span class="bp-small"><?php echo esc_html( $fa( $rating_n ) . ' امتیاز · ' . $fa( $closed_n ) . ' دوره' ); ?></span>
				</div>
			<?php else : ?>
				<p class="bp-muted" style="margin:0"><?php echo esc_html__( 'هنوز امتیازی ندارید', 'medyar-health-clubs' ); ?></p>
			<?php endif; ?>
		</div>
	</div>
</div>
