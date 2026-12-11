<?php
/**
 * D-08 Doctor ratings — mns-nrt layout (no badges section).
 *
 * @var WP_User $user
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $wpdb;
$doc = $wpdb->get_row(
	$wpdb->prepare( 'SELECT * FROM ' . MHC_DB::table( 'doctors' ) . ' WHERE user_id=%d LIMIT 1', (int) $user->ID ), // phpcs:ignore
	ARRAY_A
);
$did = (int) ( $doc['id'] ?? 0 );
$sum = $did > 0 ? MHC_Ratings::doctor_summary( $did ) : array( 'avg' => 0, 'n' => 0, 'closed' => 0, 'speed' => 0, 'clarity' => 0, 'satisfaction' => 0 );

$fa = static function ( $v ): string {
	$s = (string) $v;
	if ( class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'digits' ) ) ) {
		return MNS_Format::digits( $s );
	}
	return $s;
};
$num = static function ( $v ) use ( $fa ): string {
	$s = number_format( (float) $v, 1, '.', '' );
	$s = strtr( $s, array( '.' => '٫' ) );
	return $fa( $s );
};

$n       = (int) ( $sum['n'] ?? 0 );
$overall = (float) ( $sum['avg'] ?? 0 );
$closed  = (int) ( $sum['closed'] ?? 0 );
$cats    = array(
	array(
		'key'  => 'speed',
		'name' => MHC_Ratings::CRITERIA['speed'],
		'note' => MHC_Ratings::CRITERIA_HINT['speed'],
		'icon' => 'clock',
		'val'  => (float) ( $sum['speed'] ?? 0 ),
	),
	array(
		'key'  => 'clarity',
		'name' => MHC_Ratings::CRITERIA['clarity'],
		'note' => 'دستور مصرف و پیام شما',
		'icon' => 'file-text',
		'val'  => (float) ( $sum['clarity'] ?? 0 ),
	),
	array(
		'key'  => 'satisfaction',
		'name' => MHC_Ratings::CRITERIA['satisfaction'],
		'note' => 'نتیجه‌ی کلی دوره',
		'icon' => 'heart',
		'val'  => (float) ( $sum['satisfaction'] ?? 0 ),
	),
);

$stars = static function ( float $score, string $label ) use ( $num ): void {
	$pct = round( min( 100, max( 0, $score / 5 * 100 ) ) );
	$ico = function_exists( 'mns_icon' ) ? mns_icon( 'star' ) : ( mhc_icon( 'star' ) ?: '' );
	?>
	<span class="mns-nrt__stars" role="img" aria-label="<?php echo esc_attr( $num( $score ) . ' از ۵، ' . $label ); ?>">
		<span class="mns-nrt__stars-row" aria-hidden="true">
			<?php for ( $i = 0; $i < 5; $i++ ) : ?>
				<?php echo $ico; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php endfor; ?>
		</span>
		<span class="mns-nrt__stars-fill" style="width:<?php echo esc_attr( (string) $pct ); ?>%" aria-hidden="true">
			<span class="mns-nrt__stars-row">
				<?php for ( $i = 0; $i < 5; $i++ ) : ?>
					<?php echo $ico; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php endfor; ?>
			</span>
		</span>
	</span>
	<?php
};
?>
<div class="mns-ncl mns-nrt">
	<header class="arp-refs__head mns-ncl__top">
		<div class="arp-refs__intro">
			<h1 class="arp-refs__title mns-ncl__title">
				<span class="arp-refs__title-icon" aria-hidden="true"><?php echo mhc_icon( 'star' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="arp-refs__title-text"><?php echo esc_html__( 'امتیازهای من', 'medyar-health-clubs' ); ?></span>
			</h1>
			<p class="arp-refs__lead mns-ncl__sub"><?php echo esc_html__( 'میانگین نظر بیماران درباره‌ی شما. نام بیمار و متن نظرها نمایش داده نمی‌شود.', 'medyar-health-clubs' ); ?></p>
		</div>
	</header>

	<?php if ( $n < 1 ) : ?>
		<section class="mns-nrt__card mns-nrt__empty">
			<span class="mns-nrt__empty-ico" aria-hidden="true"><?php echo mhc_icon( 'star' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<h2 class="mns-nrt__empty-title"><?php echo esc_html__( 'هنوز امتیازی ثبت نشده', 'medyar-health-clubs' ); ?></h2>
			<p class="mns-nrt__empty-text"><?php echo esc_html__( 'بعد از بستن هر دوره، بیمار به شما امتیاز می‌دهد. با اولین امتیاز، میانگین شما همین‌جا نمایش داده می‌شود.', 'medyar-health-clubs' ); ?></p>
		</section>
	<?php else : ?>
		<div class="mns-nrt__main">
			<section class="mns-nrt__sec mns-nrt__sec--hero">
				<div class="mns-nrt__sh">
					<h2 class="mns-nrt__sh-title"><?php echo esc_html__( 'میانگین کلی', 'medyar-health-clubs' ); ?></h2>
				</div>
				<div class="mns-nrt__card mns-nrt__hero">
					<p class="mns-nrt__score">
						<b><?php echo esc_html( $num( $overall ) ); ?></b>
						<small><?php echo esc_html__( 'از ۵', 'medyar-health-clubs' ); ?></small>
					</p>
					<?php $stars( $overall, __( 'میانگین کلی', 'medyar-health-clubs' ) ); ?>
					<ul class="mns-nrt__facts">
						<li>
							<b><?php echo esc_html( $fa( $n ) ); ?></b>
							<span><?php echo esc_html__( 'امتیاز', 'medyar-health-clubs' ); ?></span>
						</li>
						<li>
							<b><?php echo esc_html( $fa( $closed ) ); ?></b>
							<span><?php echo esc_html__( 'دوره‌ی تمام‌شده', 'medyar-health-clubs' ); ?></span>
						</li>
					</ul>
				</div>
			</section>

			<section class="mns-nrt__sec mns-nrt__sec--cats">
				<div class="mns-nrt__sh">
					<h2 class="mns-nrt__sh-title"><?php echo esc_html__( 'میانگین هر دسته', 'medyar-health-clubs' ); ?></h2>
				</div>
				<ul class="mns-nrt__card mns-nrt__cats">
					<?php foreach ( $cats as $c ) : ?>
						<?php $v = (float) $c['val']; ?>
						<li class="mns-nrt__cat">
							<span class="mns-nrt__cat-ico" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( $c['icon'] ) : ( mhc_icon( $c['icon'] ) ?: '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<span class="mns-nrt__cat-text">
								<b><?php echo esc_html( $c['name'] ); ?></b>
								<small><?php echo esc_html( $c['note'] ); ?></small>
							</span>
							<span class="mns-nrt__cat-val"><?php echo esc_html( $num( $v ) ); ?><small><?php echo esc_html__( 'از ۵', 'medyar-health-clubs' ); ?></small></span>
							<span class="mns-nrt__meter" role="img" aria-label="<?php echo esc_attr( $num( $v ) . ' از ۵' ); ?>"><span style="width:<?php echo esc_attr( (string) round( min( 100, max( 0, $v / 5 * 100 ) ) ) ); ?>%"></span></span>
						</li>
					<?php endforeach; ?>
					<li class="mns-nrt__cats-foot"><?php echo esc_html__( 'بیمار در پایان هر دوره به هر دسته از ۱ تا ۵ ستاره می‌دهد.', 'medyar-health-clubs' ); ?></li>
				</ul>
			</section>
		</div>
	<?php endif; ?>
</div>
