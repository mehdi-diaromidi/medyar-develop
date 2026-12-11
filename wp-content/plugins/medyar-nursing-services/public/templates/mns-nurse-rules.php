<?php
/**
 * Template Name: قوانین همکاری به عنوان پرستار با مدیار
 *
 * The nurse collaboration charter. The legal text lives in public/views/nurse/rules-content.txt (one line per
 * heading «۱. …», clause «۱ـ۱. …», sub-item «الف) …» or continuation line) so it can be edited without touching
 * the layout.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mns_css = 'assets/css/nurse-rules.css';
wp_enqueue_style(
	'mns-nurse-rules',
	MNS_PLUGIN_URL . $mns_css,
	array(),
	MNS_VERSION . '.' . (string) @filemtime( MNS_PLUGIN_DIR . $mns_css ) // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
);

$mns_file     = MNS_PLUGIN_DIR . 'public/views/nurse/rules-content.txt';
$mns_lines    = is_readable( $mns_file ) ? (array) file( $mns_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) : array();
$mns_sections = array();
foreach ( $mns_lines as $mns_line ) {
	$mns_line = trim( (string) preg_replace( '/^\x{FEFF}/u', '', $mns_line ) );
	if ( '' === $mns_line ) {
		continue;
	}
	if ( preg_match( '/^([۰-۹]+)ـ([۰-۹]+)\.\s*(.+)$/u', $mns_line, $m ) ) {
		$s = count( $mns_sections ) - 1;
		if ( $s >= 0 ) {
			$mns_sections[ $s ]['clauses'][] = array(
				'no'    => $m[1] . 'ـ' . $m[2],
				'lines' => array( $m[3] ),
				'subs'  => array(),
			);
		}
		continue;
	}
	if ( preg_match( '/^([۰-۹]+)\.\s*(.+)$/u', $mns_line, $m ) ) {
		$mns_sections[] = array(
			'no'      => $m[1],
			'title'   => $m[2],
			'clauses' => array(),
		);
		continue;
	}
	$s = count( $mns_sections ) - 1;
	$c = $s >= 0 ? count( $mns_sections[ $s ]['clauses'] ) - 1 : -1;
	if ( $c < 0 ) {
		continue;
	}
	if ( preg_match( '/^(الف|ب|ج|د)\)\s*(.+)$/u', $mns_line, $m ) ) {
		$mns_sections[ $s ]['clauses'][ $c ]['subs'][] = array(
			'mark'  => $m[1],
			'lines' => array( $m[2] ),
		);
		continue;
	}
	$u = count( $mns_sections[ $s ]['clauses'][ $c ]['subs'] ) - 1;
	if ( $u >= 0 ) {
		$mns_sections[ $s ]['clauses'][ $c ]['subs'][ $u ]['lines'][] = $mns_line;
	} else {
		$mns_sections[ $s ]['clauses'][ $c ]['lines'][] = $mns_line;
	}
}

get_header();
?>
<div class="mns-rules" dir="rtl">

	<header class="mns-rules__hero">
		<p class="mns-rules__eyebrow">همکاران پرستار مدیار</p>
		<h1 class="mns-rules__title">منشور همکاری حرفه‌ای پرستاران مدیار</h1>
		<p class="mns-rules__subtitle">شرایط عضویت، ارائه خدمات و حقوق متقابل</p>
		<div class="mns-rules__intro">
			<strong>پرستار گرامی،</strong>
			<p>شما عضو ارزشمند تیم مراقبت مدیار هستید. کیفیت خدمات مدیار بر دانش، مسئولیت‌پذیری و شأن حرفه‌ای شما استوار است. این منشور برای حمایت از حقوق پرستار و بیمار، شفافیت مالی و ایجاد همکاری پایدار تنظیم شده است.</p>
		</div>
		<button type="button" class="mns-rules__print" onclick="window.print()">
			<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m0 0 4-4m-4 4-4-4"/><path d="M5 19h14"/></svg>
			دریافت نسخه‌ی کامل (چاپ یا PDF)
		</button>
	</header>

	<div class="mns-rules__body">
		<?php foreach ( $mns_sections as $i => $sec ) : ?>
			<section class="mns-rules__sec" id="mns-rule-<?php echo esc_attr( (string) ( $i + 1 ) ); ?>">
				<h2><span class="mns-rules__num"><?php echo esc_html( $sec['no'] ); ?></span><?php echo esc_html( $sec['title'] ); ?></h2>
				<?php foreach ( $sec['clauses'] as $cl ) : ?>
					<div class="mns-rules__clause">
						<span class="mns-rules__no"><?php echo esc_html( $cl['no'] ); ?></span>
						<div class="mns-rules__text">
							<?php foreach ( $cl['lines'] as $ln ) : ?>
								<p><?php echo esc_html( $ln ); ?></p>
							<?php endforeach; ?>
							<?php foreach ( $cl['subs'] as $sub ) : ?>
								<div class="mns-rules__sub">
									<span><?php echo esc_html( $sub['mark'] ); ?>)</span>
									<div>
										<?php foreach ( $sub['lines'] as $ln ) : ?>
											<p><?php echo esc_html( $ln ); ?></p>
										<?php endforeach; ?>
									</div>
								</div>
							<?php endforeach; ?>
						</div>
					</div>
				<?php endforeach; ?>
			</section>
		<?php endforeach; ?>

		<section class="mns-rules__accept">
			<h2>متن تأیید نهایی</h2>
			<blockquote>«من متن کامل منشور همکاری حرفه‌ای پرستاران مدیار، نسخه [شماره] و پیوست مالی مربوط را مطالعه کرده‌ام و نسخه قابل دریافت آن در اختیارم قرار گرفته است. تعهدات و حقوق متقابل را در حدود قوانین می‌پذیرم و صحت اطلاعات و مدارک ارائه‌شده را تأیید می‌کنم.»</blockquote>
		</section>
	</div>
</div>
<?php
get_footer();
