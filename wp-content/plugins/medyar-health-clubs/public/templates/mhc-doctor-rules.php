<?php
/**
 * Doctor collaboration rules — nurse-rules structure.
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

MHC_Assets::enqueue_rules();
get_header();

$text = trim( (string) MHC_Settings::get( 'doctor_rules_text' ) );
if ( '' === $text ) {
	$text = MHC_Rules::default_doctor_text();
}
$sections = '' !== $text ? MHC_Rules::parse( $text ) : array();
$ver      = (string) MHC_Settings::get( 'doctor_rules_version' );
if ( '' === $ver ) {
	$ver = '1';
}
?>
<div class="mns-rules" dir="rtl">
	<header class="mns-rules__hero">
		<p class="mns-rules__eyebrow"><?php echo esc_html__( 'باشگاه فشار خون مدیار', 'medyar-health-clubs' ); ?></p>
		<h1 class="mns-rules__title"><?php echo esc_html__( 'قوانین همکاری پزشکان', 'medyar-health-clubs' ); ?></h1>
		<p class="mns-rules__subtitle"><?php echo esc_html__( 'شرایط عضویت، پایش بیماران و حقوق متقابل', 'medyar-health-clubs' ); ?></p>
		<div class="mns-rules__intro">
			<strong><?php echo esc_html__( 'پزشک گرامی،', 'medyar-health-clubs' ); ?></strong>
			<p><?php echo esc_html__( 'پیش از عضویت این متن را بخوانید. نسخه‌ی پذیرفته‌شده در پرونده‌ی شما ثبت می‌شود.', 'medyar-health-clubs' ); ?></p>
		</div>
		<button type="button" class="mns-rules__print" onclick="window.print()">
			<svg class="mns-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/></svg>
			<?php echo esc_html__( 'دریافت نسخه‌ی کامل (چاپ یا PDF)', 'medyar-health-clubs' ); ?>
		</button>
	</header>

	<div class="mns-rules__body">
		<?php if ( '' === $text ) : ?>
			<p class="bp-muted"><?php echo esc_html__( 'متن قوانین هنوز در تنظیمات وارد نشده است.', 'medyar-health-clubs' ); ?></p>
		<?php elseif ( ! $sections ) : ?>
			<div class="mns-rules__clause"><div class="mns-rules__text"><?php echo wp_kses_post( wpautop( $text ) ); ?></div></div>
		<?php else : ?>
			<?php foreach ( $sections as $i => $sec ) : ?>
				<section class="mns-rules__sec" id="mhc-doc-rule-<?php echo esc_attr( (string) ( $i + 1 ) ); ?>">
					<h2><span class="mns-rules__num"><?php echo esc_html( $sec['no'] ); ?></span><?php echo esc_html( $sec['title'] ); ?></h2>
					<?php foreach ( $sec['clauses'] as $cl ) : ?>
						<div class="mns-rules__clause">
							<span class="mns-rules__no"><?php echo esc_html( $cl['no'] ); ?></span>
							<div class="mns-rules__text">
								<?php foreach ( $cl['lines'] as $ln ) : ?>
									<p><?php echo esc_html( $ln ); ?></p>
								<?php endforeach; ?>
							</div>
						</div>
					<?php endforeach; ?>
				</section>
			<?php endforeach; ?>
		<?php endif; ?>

		<?php if ( '' !== $text ) : ?>
			<section class="mns-rules__accept">
				<h2><?php echo esc_html__( 'متن تأیید نهایی', 'medyar-health-clubs' ); ?></h2>
				<blockquote>
					<?php
					echo esc_html(
						sprintf(
							/* translators: rules version */
							__( 'من متن کامل قوانین همکاری پزشکان باشگاه فشار خون مدیار، نسخه %s را مطالعه کرده‌ام و می‌پذیرم.', 'medyar-health-clubs' ),
							$ver
						)
					);
					?>
				</blockquote>
			</section>
		<?php endif; ?>
	</div>
</div>
<?php
get_footer();
