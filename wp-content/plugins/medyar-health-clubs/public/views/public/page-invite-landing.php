<?php
/**
 * Patient invite landing P-02 (/bp/<CODE>).
 *
 * @var array<string,mixed>|null $mhc_invite_doctor
 * @var bool                     $mhc_invite_ok
 * @var string                   $mhc_invite_code
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$ok     = ! empty( $mhc_invite_ok );
$doctor = ( isset( $mhc_invite_doctor ) && is_array( $mhc_invite_doctor ) ) ? $mhc_invite_doctor : null;
$code   = isset( $mhc_invite_code ) ? (string) $mhc_invite_code : '';

if ( ! $ok || ! $doctor ) {
	?>
	<div class="bp-public">
		<div class="bp-card" style="padding:36px;max-width:560px;margin:0 auto;text-align:center">
			<span class="bp-badge"><?php echo esc_html__( 'باشگاه فشار خون مدیار', 'medyar-health-clubs' ); ?></span>
			<h1 class="bp-hero__title" style="font-size:1.5rem"><?php echo esc_html__( 'این لینک دعوت معتبر نیست', 'medyar-health-clubs' ); ?></h1>
			<p class="bp-muted" style="margin-bottom:24px">
				<?php echo esc_html__( 'لینک منقضی شده، اشتباه است یا پزشک مربوطه فعلاً فعال نیست. می‌توانید از لندینگ باشگاه شروع کنید.', 'medyar-health-clubs' ); ?>
			</p>
			<p>
				<a class="mns-submit-btn" href="<?php echo esc_url( MHC_Pages::landing_url() ); ?>"><?php echo esc_html__( 'مشاهدهٔ لندینگ باشگاه', 'medyar-health-clubs' ); ?></a>
			</p>
		</div>
	</div>
	<?php
	return;
}

$first = trim( (string) ( $doctor['first_name'] ?? '' ) );
$last  = trim( (string) ( $doctor['last_name'] ?? '' ) );
$name  = trim( $first . ' ' . $last );
if ( '' === $name ) {
	$name = 'پزشک';
}
$display = ( 0 === strpos( $name, 'دکتر' ) ) ? $name : ( 'دکتر ' . $name );
$spec    = trim( (string) ( $doctor['specialty'] ?? '' ) );
$city    = MHC_Doctor_Fields::city_name( (string) ( $doctor['province'] ?? '' ), (string) ( $doctor['city_id'] ?? '' ) );
$meta    = trim( $spec . ( '' !== $spec && '' !== $city ? ' · ' : '' ) . $city );
$initial = function_exists( 'mb_substr' ) ? (string) mb_substr( $last !== '' ? $last : $name, 0, 1 ) : substr( $last !== '' ? $last : $name, 0, 1 );

$price     = (int) MHC_Settings::get( 'price' );
$price_txt = class_exists( 'MNS_Format', false ) ? MNS_Format::toman( $price ) : number_format( $price );

$current   = MHC_Pages::invite_url( $code );
$login_url = MHC_Access::login_url( $current );
$start_url = is_user_logged_in()
	? MHC_Pages::panel_url( 'patient', 'signup' )
	: $login_url;
?>
<div class="bp-public">
	<div class="bp-hero">
		<div class="bp-card bp-hero__main">
			<span class="bp-badge bp-badge--navy"><?php echo esc_html__( 'معرفی از طرف پزشک شما', 'medyar-health-clubs' ); ?></span>
			<h1 class="bp-hero__title"><?php echo esc_html__( 'شما از طرف پزشک خود به سامانهٔ پایش فشار خون مدیار معرفی شده‌اید.', 'medyar-health-clubs' ); ?></h1>
			<p class="bp-muted" style="margin-bottom:24px"><?php echo esc_html__( 'فشار خون خود را دو روز در خانه ثبت می‌کنید، پزشکتان گزارش را می‌بیند و برایتان دستور دارویی می‌نویسد.', 'medyar-health-clubs' ); ?></p>
			<div class="bp-card" style="padding:16px 18px;margin-bottom:24px;background:#fafcfe">
				<div class="bp-doc">
					<span class="bp-doc__av" aria-hidden="true"><?php echo esc_html( $initial ); ?></span>
					<div>
						<b><?php echo esc_html( $display ); ?></b>
						<span><?php echo esc_html( $meta ); ?></span>
					</div>
					<div>
						<span class="bp-badge bp-badge--ok">
							<?php echo function_exists( 'mns_icon' ) ? mns_icon( 'check' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php echo esc_html__( 'تأییدشده', 'medyar-health-clubs' ); ?>
						</span>
					</div>
				</div>
			</div>
			<a class="mns-submit-btn" href="<?php echo esc_url( $start_url ); ?>"><?php echo esc_html__( 'شروع ثبت‌نام', 'medyar-health-clubs' ); ?></a>
			<p class="bp-small" style="text-align:center;margin:12px 0 0">
				<?php echo esc_html__( 'قبلاً در مدیار حساب دارید؟', 'medyar-health-clubs' ); ?>
				<a href="<?php echo esc_url( $login_url ); ?>" style="color:var(--mns-primary)"><?php echo esc_html__( 'وارد شوید', 'medyar-health-clubs' ); ?></a>
				<?php echo esc_html__( 'تا به همین پزشک وصل شوید.', 'medyar-health-clubs' ); ?>
			</p>
		</div>
		<div class="bp-card" style="padding:28px">
			<?php
			$pic = MHC_UI::picture( 'invite-hero', 960, 600, '' );
			if ( $pic ) {
				echo '<div class="bp-illu" style="height:190px">' . $pic . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			?>
			<h2 class="bp-card__title" style="margin-top:20px">
				<?php echo function_exists( 'mns_icon' ) ? mns_icon( 'list' ) : mhc_icon( 'list' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo esc_html__( 'روند کار', 'medyar-health-clubs' ); ?>
			</h2>
			<ol class="bp-steps4">
				<li>
					<i>۱</i>
					<div>
						<b><?php echo esc_html__( 'ثبت‌نام و پرداخت', 'medyar-health-clubs' ); ?></b>
						<span><?php echo esc_html( 'مشخصات، بیمه و پذیرش قوانین؛ هزینهٔ دوره ' . $price_txt ); ?></span>
					</div>
				</li>
				<li>
					<i>۲</i>
					<div>
						<b><?php echo esc_html__( 'پروندهٔ اولیه', 'medyar-health-clubs' ); ?></b>
						<span><?php echo esc_html__( 'سوابق، داروها و وضعیت فعلی شما برای پزشک', 'medyar-health-clubs' ); ?></span>
					</div>
				</li>
				<li>
					<i>۳</i>
					<div>
						<b><?php echo esc_html__( 'دو روز پایش', 'medyar-health-clubs' ); ?></b>
						<span><?php echo esc_html__( 'روزی ۴ نوبت فشار هر دو دست و ضربان، با پیامک یادآوری', 'medyar-health-clubs' ); ?></span>
					</div>
				</li>
				<li>
					<i>۴</i>
					<div>
						<b><?php echo esc_html__( 'نسخهٔ پزشک و پایش بعد از دارو', 'medyar-health-clubs' ); ?></b>
						<span><?php echo esc_html__( 'نسخه را در پنل می‌بینید و بعد از مصرف دارو دوباره ثبت می‌کنید', 'medyar-health-clubs' ); ?></span>
					</div>
				</li>
			</ol>
		</div>
	</div>
</div>
