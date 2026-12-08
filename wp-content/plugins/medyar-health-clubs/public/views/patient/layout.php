<?php
/**
 * Patient club panel shell (mirrors nurse .mns-dash).
 *
 * @var WP_User $user
 * @var string  $page
 * @var string  $panel
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

MHC_UI::boot_icons();

$nav     = require MHC_PLUGIN_DIR . 'public/nav/patient.php';
$account = function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'myaccount' ) : home_url( '/my-account/' );
$display = trim( (string) $user->first_name . ' ' . (string) $user->last_name );
if ( '' === $display ) {
	$display = (string) $user->display_name;
}
if ( '' === $display ) {
	$display = __( 'کاربر', 'medyar-health-clubs' );
}
$phone = '';
if ( class_exists( '\DrPlus\Utils\User' ) && is_callable( array( '\DrPlus\Utils\User', 'get_phone' ) ) ) {
	$phone = (string) \DrPlus\Utils\User::get_phone( (int) $user->ID );
}
$phone_ui = '';
if ( '' !== $phone && class_exists( 'MNS_Format', false ) ) {
	$phone_ui = MNS_Format::mobile( $phone );
} elseif ( '' !== $phone ) {
	$phone_ui = $phone;
}
$logout           = wp_logout_url( home_url( '/' ) );
$arrow_icon_class = is_rtl() ? 'drplus-icon-square-arrow-right' : 'drplus-icon-square-arrow-left';
$header_icons     = defined( 'DRPLUS_URI' )
	? DRPLUS_URI . '/assets/images/science-group-icons.svg'
	: get_theme_file_uri( 'assets/images/science-group-icons.svg' );
$show_bottom      = ! in_array( $page, array( 'signup' ), true );
?>
<div class="mns-dash<?php echo $show_bottom ? ' mns-dash--has-bottom' : ''; ?>" dir="rtl" data-mhc-panel="patient" data-mhc-page="<?php echo esc_attr( $page ); ?>" data-mns-panel="patient" data-mns-page="<?php echo esc_attr( $page ); ?>">
	<aside class="mns-dash__sidebar" data-mns-sidebar aria-label="<?php echo esc_attr__( 'منوی باشگاه فشار خون', 'medyar-health-clubs' ); ?>">
		<div class="mns-dash__sidebar-header">
			<button type="button" class="mns-dash__sidebar-close" data-mns-sidebar-close aria-label="<?php echo esc_attr__( 'بستن منو', 'medyar-health-clubs' ); ?>">
				<span aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'x' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			</button>
			<span class="mns-dash__role-badge"><?php echo esc_html__( 'باشگاه فشار خون', 'medyar-health-clubs' ); ?></span>
			<div class="mns-dash__user-avatar" data-mns-avatar="side">
				<span class="mns-dash__user-avatar-fallback" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'user' ) : mhc_icon( 'pulse-heart' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			</div>
			<div class="mns-dash__user-name"><?php echo esc_html( $display ); ?></div>
			<?php if ( '' !== $phone_ui ) : ?>
				<div class="mns-dash__user-phone" dir="ltr"><?php echo esc_html( $phone_ui ); ?></div>
			<?php endif; ?>
			<div class="mns-dash__sidebar-header-icons">
				<img src="<?php echo esc_url( $header_icons ); ?>" alt="" />
			</div>
		</div>
		<div class="mns-dash__sidebar-body">
			<nav class="mns-dash__nav" aria-label="<?php echo esc_attr__( 'منوی باشگاه فشار خون', 'medyar-health-clubs' ); ?>">
				<ul>
					<?php foreach ( $nav as $item ) : ?>
						<?php
						$slug   = (string) ( $item['slug'] ?? '' );
						$label  = (string) ( $item['label'] ?? '' );
						$icon   = (string) ( $item['icon'] ?? 'list' );
						$active = ( $slug === $page );
						$url    = MHC_Pages::panel_url( 'patient', $slug );
						$ico    = mhc_icon( $icon );
						if ( '' === $ico && function_exists( 'mns_icon' ) ) {
							$ico = mns_icon( $icon );
						}
						?>
						<li class="<?php echo $active ? 'is-active' : ''; ?>">
							<a href="<?php echo esc_url( $url ); ?>" title="<?php echo esc_attr( $label ); ?>"<?php echo $active ? ' aria-current="page"' : ''; ?>>
								<span class="mns-dash__nav-icon" aria-hidden="true"><?php echo $ico; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<span class="mns-dash__nav-label"><?php echo esc_html( $label ); ?></span>
								<i class="mns-dash__nav-arrow <?php echo esc_attr( $arrow_icon_class ); ?>" aria-hidden="true"></i>
							</a>
						</li>
					<?php endforeach; ?>
					<li class="mns-dash__nav-exit">
						<a href="<?php echo esc_url( $account ); ?>" title="<?php echo esc_attr__( 'پنل مدیار', 'medyar-health-clubs' ); ?>">
							<span class="mns-dash__nav-icon" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'grid' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<span class="mns-dash__nav-label"><?php echo esc_html__( 'پنل مدیار', 'medyar-health-clubs' ); ?></span>
							<i class="mns-dash__nav-arrow <?php echo esc_attr( $arrow_icon_class ); ?>" aria-hidden="true"></i>
						</a>
					</li>
					<li class="mns-dash__nav-logout">
						<a href="<?php echo esc_url( $logout ); ?>" title="<?php echo esc_attr__( 'خروج از حساب', 'medyar-health-clubs' ); ?>">
							<span class="mns-dash__nav-icon" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'logout' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<span class="mns-dash__nav-label"><?php echo esc_html__( 'خروج از حساب', 'medyar-health-clubs' ); ?></span>
							<i class="mns-dash__nav-arrow <?php echo esc_attr( $arrow_icon_class ); ?>" aria-hidden="true"></i>
						</a>
					</li>
				</ul>
			</nav>
		</div>
	</aside>
	<main class="mns-dash__main" id="mns-main">
		<section class="mns-mobile-profile" aria-label="<?php echo esc_attr__( 'پروفایل', 'medyar-health-clubs' ); ?>">
			<span class="mns-mobile-profile__badge"><?php echo esc_html__( 'باشگاه فشار خون', 'medyar-health-clubs' ); ?></span>
			<div class="mns-mobile-profile__row">
				<span class="mns-mobile-profile__avatar" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'user' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<div class="mns-mobile-profile__text">
					<strong class="mns-mobile-profile__name"><?php echo esc_html( $display ); ?></strong>
					<?php if ( '' !== $phone_ui ) : ?>
						<span class="mns-mobile-profile__phone" dir="ltr"><?php echo esc_html( $phone_ui ); ?></span>
					<?php endif; ?>
				</div>
			</div>
		</section>
		<?php
		$body = MHC_PLUGIN_DIR . 'public/views/patient/page-' . $page . '.php';
		if ( ! is_readable( $body ) ) {
			$body = MHC_PLUGIN_DIR . 'public/views/patient/page-soon.php';
		}
		require $body;

		// Test tool (develop + test payment mode + admin): put the shown course back to its first step.
		if ( 'course' === $page && isset( $course ) && is_array( $course ) && ! empty( $course['id'] ) && MHC_Settings::payment_test_allowed() ) :
			?>
			<section class="bp-card bp-testreset" data-mhc-test-reset-box data-mhc-course-id="<?php echo (int) $course['id']; ?>" data-mhc-rest-url="<?php echo esc_url( rest_url( MHC_REST::NS . '/' ) ); ?>" data-mhc-rest-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>">
				<div class="bp-testreset__text">
					<strong><?php echo esc_html__( 'ابزار آزمایشی', 'medyar-health-clubs' ); ?></strong>
					<span><?php echo esc_html__( 'دوره به مرحلهٔ اول (پیش از پرداخت) برمی‌گردد و پرونده، نوبت‌ها، نسخه و امتیاز آن پاک می‌شود.', 'medyar-health-clubs' ); ?></span>
					<?php if ( 'monitoring' === (string) ( $course['status'] ?? '' ) ) : ?>
						<span><?php echo esc_html__( 'پر کردن نمودارها: نوبت‌های ثبت‌نشدهٔ همین گردش با عددهای ساختگی پر می‌شوند.', 'medyar-health-clubs' ); ?></span>
					<?php endif; ?>
					<span class="bp-testreset__err" data-mhc-test-reset-err role="alert" hidden></span>
				</div>
				<?php if ( 'monitoring' === (string) ( $course['status'] ?? '' ) ) : ?>
					<button type="button" class="mns-btn-outline bp-testreset__btn" data-mhc-test-fill>
						<span><?php echo esc_html__( 'پر کردن نمودارها با دادهٔ تصادفی', 'medyar-health-clubs' ); ?></span>
					</button>
				<?php endif; ?>
				<button type="button" class="mns-btn-outline bp-testreset__btn" data-mhc-test-reset data-mhc-confirm-label="<?php echo esc_attr__( 'مطمئنید؟ دوباره بزنید', 'medyar-health-clubs' ); ?>">
					<span><?php echo esc_html__( 'بازنشانی دوره', 'medyar-health-clubs' ); ?></span>
				</button>
			</section>
			<?php
		endif;
		?>
	</main>
	<?php if ( $show_bottom ) : ?>
		<?php MHC_UI::bottom_nav( 'patient', $page, $nav ); ?>
	<?php endif; ?>
</div>
<button type="button" class="mns-dash__sidebar-mobile-expand" data-mns-sidebar-expand aria-expanded="false" aria-label="<?php echo esc_attr__( 'باز کردن منو', 'medyar-health-clubs' ); ?>">
	<i class="drplus-icon-double-arrow-<?php echo is_rtl() ? 'left' : 'right'; ?>" aria-hidden="true"></i>
</button>
<div class="mns-dash__backdrop" data-mns-sidebar-backdrop aria-hidden="true"></div>
