<?php
/**
 * Shared prescription sheet markup (P-09 / print / preview).
 *
 * @var array<string,mixed>      $rx
 * @var array<string,mixed>      $course
 * @var array<string,mixed>|null $doctor
 * @var bool                     $print_mode
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$print_mode = ! empty( $print_mode );
$items = is_array( $rx['items'] ?? null ) ? $rx['items'] : array();
$number = (string) ( $rx['number'] ?? '' );
$tracking = (string) ( $rx['tracking_code'] ?? '' );
$valid = (string) ( $rx['valid_until'] ?? '' );
$created = (string) ( $rx['created_at'] ?? '' );
$fa_date = '';
$fa_valid = '';
if ( $created && class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'jdate_short' ) ) ) {
	$fa_date = MNS_Format::jdate_short( $created );
}
if ( $valid && class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'jdate_short' ) ) ) {
	$fa_valid = MNS_Format::jdate_short( $valid . ' 12:00:00' );
}
$doc_name = '';
$doc_spec = '';
if ( is_array( $doctor ) ) {
	$doc_name = trim( (string) ( $doctor['first_name'] ?? '' ) . ' ' . (string) ( $doctor['last_name'] ?? '' ) );
	$doc_spec = (string) ( $doctor['specialty'] ?? '' );
}
$doc_uid    = is_array( $doctor ) ? (int) ( $doctor['user_id'] ?? 0 ) : 0;
$doc_avatar = $doc_uid > 0 ? MHC_Doctor_Photo::url( $doc_uid ) : '';
$fa_num = static function ( $n ) {
	$s = (string) $n;
	if ( class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'digits' ) ) ) {
		return MNS_Format::digits( $s );
	}
	return $s;
};
?>
<div class="bp-rx<?php echo $print_mode ? ' bp-rx--print' : ''; ?>">
	<div class="bp-rx__top">
		<div class="bp-rx__brand">
			<?php
			$logo = isset( $mhc_print_logo ) ? (string) $mhc_print_logo : '';
			if ( '' === $logo ) {
				$logo = (string) ( $GLOBALS['mhc_print_logo'] ?? '' );
			}
			if ( '' === $logo ) {
				$lid = (int) get_theme_mod( 'custom_logo' );
				if ( $lid > 0 ) {
					$logo = (string) wp_get_attachment_image_url( $lid, 'medium' );
				}
			}
			if ( '' === $logo ) {
				$logo = (string) get_site_icon_url( 128 );
			}
			?>
			<span class="bp-rx__logo" aria-hidden="true">
				<?php if ( $logo ) : ?>
					<img src="<?php echo esc_url( $logo ); ?>" alt="<?php echo esc_attr__( 'مدیار', 'medyar-health-clubs' ); ?>" width="120" height="48">
				<?php else : ?>
					<?php echo mhc_icon( 'plus' ) ?: '+'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php endif; ?>
			</span>
			<div>
				<b><?php echo esc_html__( 'مدیار', 'medyar-health-clubs' ); ?></b>
				<span><?php echo esc_html__( 'همراه سلامت شما', 'medyar-health-clubs' ); ?></span>
			</div>
		</div>
		<div class="bp-rx__kind">
			<b><?php echo esc_html__( 'دستور دارویی پزشک', 'medyar-health-clubs' ); ?></b>
			<span class="bp-small"><?php echo esc_html__( 'باشگاه فشار خون مدیار', 'medyar-health-clubs' ); ?></span>
		</div>
	</div>
	<div class="bp-rx__meta">
		<div><span><?php echo esc_html__( 'شماره‌ی دستور', 'medyar-health-clubs' ); ?></span><b><bdi dir="ltr"><?php echo esc_html( $number ); ?></bdi></b></div>
		<div><span><?php echo esc_html__( 'تاریخ', 'medyar-health-clubs' ); ?></span><b><?php echo esc_html( $fa_date ?: '—' ); ?></b></div>
		<div><span><?php echo esc_html__( 'نوع ویزیت', 'medyar-health-clubs' ); ?></span><b><?php echo esc_html__( 'ویزیت آنلاین', 'medyar-health-clubs' ); ?></b></div>
		<div><span><?php echo esc_html__( 'تخصص', 'medyar-health-clubs' ); ?></span><b><?php echo esc_html( $doc_spec ?: '—' ); ?></b></div>
	</div>
	<table>
		<thead>
			<tr>
				<th>#</th>
				<th><?php echo esc_html__( 'نام دارو', 'medyar-health-clubs' ); ?></th>
				<th><?php echo esc_html__( 'دوز', 'medyar-health-clubs' ); ?></th>
				<th><?php echo esc_html__( 'طریقه‌ی مصرف', 'medyar-health-clubs' ); ?></th>
				<th><?php echo esc_html__( 'دفعات مصرف', 'medyar-health-clubs' ); ?></th>
				<th><?php echo esc_html__( 'مدت مصرف', 'medyar-health-clubs' ); ?></th>
				<th><?php echo esc_html__( 'توضیحات', 'medyar-health-clubs' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $items as $i => $item ) : ?>
				<?php
				$route = MHC_Prescriptions::route_label( (string) ( $item['route'] ?? '' ) );
				$freq  = MHC_Prescriptions::freq_label( (string) ( $item['freq'] ?? '' ) );
				$time  = MHC_Prescriptions::time_label( (string) ( $item['time'] ?? '' ) );
				$dur   = (string) ( $item['duration'] ?? '' );
				$parts = preg_split( '/[·•|\-–—]/u', $dur, 2 );
				$dur_main = trim( (string) ( $parts[0] ?? $dur ) );
				$dur_sub  = isset( $parts[1] ) ? trim( (string) $parts[1] ) : '';
				?>
				<tr>
					<td><?php echo esc_html( $fa_num( $i + 1 ) ); ?></td>
					<td class="drug">
						<b><?php echo esc_html( (string) ( $item['name_en'] ?? '' ) ); ?></b>
						<?php if ( ! empty( $item['name_fa'] ) ) : ?>
							<span><?php echo esc_html( (string) $item['name_fa'] ); ?></span>
						<?php endif; ?>
					</td>
					<td><bdi dir="ltr"><?php echo esc_html( (string) ( $item['dose'] ?? '' ) ); ?></bdi></td>
					<td><?php echo esc_html( $route ); ?></td>
					<td><?php echo esc_html( $freq ); ?><?php if ( $time ) : ?><small><?php echo esc_html( $time ); ?></small><?php endif; ?></td>
					<td><?php echo esc_html( $dur_main ); ?><?php if ( $dur_sub ) : ?><small><?php echo esc_html( $dur_sub ); ?></small><?php endif; ?></td>
					<td><?php echo esc_html( (string) ( $item['note'] ?? '' ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<div class="bp-rx__foot">
		<div class="bp-rx__box">
			<h3><?php echo mhc_icon( 'info' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__( 'نکات مهم', 'medyar-health-clubs' ); ?></h3>
			<ul>
				<li><?php echo esc_html__( 'داروها را دقیقاً طبق دستور و در ساعت‌های مشخص مصرف کنید.', 'medyar-health-clubs' ); ?></li>
				<li><?php echo esc_html__( 'بدون مشورت پزشک هیچ دارویی را قطع نکنید و دوز را تغییر ندهید.', 'medyar-health-clubs' ); ?></li>
				<li><?php echo esc_html__( 'در صورت درد قفسه‌ی سینه، تنگی نفس شدید یا سرگیجه‌ی شدید با ۱۱۵ تماس بگیرید.', 'medyar-health-clubs' ); ?></li>
				<li><?php echo esc_html__( 'در مراجعه‌ی بعدی فهرست کامل داروهایتان را همراه داشته باشید.', 'medyar-health-clubs' ); ?></li>
			</ul>
		</div>
		<div class="bp-rx__box">
			<h3><?php echo mhc_icon( 'link' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__( 'کد پیگیری نسخه در داروخانه', 'medyar-health-clubs' ); ?></h3>
			<div class="bp-rx__code"><bdi dir="ltr"><?php echo esc_html( $tracking ); ?></bdi></div>
			<div class="bp-between bp-small">
				<span><?php echo esc_html__( 'این کد را پزشک در سامانه‌ی بیمه صادر کرده است.', 'medyar-health-clubs' ); ?></span>
				<span><?php echo esc_html( $fa_valid ? ( 'اعتبار تا ' . $fa_valid ) : '' ); ?></span>
			</div>
		</div>
	</div>
	<div class="bp-rx__sign">
		<span><?php echo esc_html__( 'این برگه خلاصه‌ی دستور پزشک است؛ نسخه‌ی رسمی با کد پیگیری در داروخانه دریافت می‌شود.', 'medyar-health-clubs' ); ?></span>
		<div class="bp-stamp bp-stamp--doc">
			<?php if ( '' !== $doc_avatar ) : ?>
				<img class="bp-stamp__av" src="<?php echo esc_url( $doc_avatar ); ?>" alt="" width="44" height="44">
			<?php endif; ?>
			<span class="bp-stamp__txt"><b><?php echo esc_html( $doc_name ? ( 'دکتر ' . $doc_name ) : 'پزشک' ); ?></b><?php if ( $doc_spec ) : ?><span><?php echo esc_html( 'متخصص ' . $doc_spec ); ?></span><?php endif; ?></span>
		</div>
	</div>
</div>
