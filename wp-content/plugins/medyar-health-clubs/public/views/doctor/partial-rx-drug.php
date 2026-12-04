<?php
/**
 * One drug card for D-06 (also cloned via <template>).
 *
 * @var int    $n
 * @var array  $routes
 * @var array  $freqs
 * @var array  $times
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$n = isset( $n ) ? (int) $n : 1;
$ico = static function ( string $name ): string {
	if ( function_exists( 'mns_icon' ) ) {
		$s = mns_icon( $name );
		if ( $s ) {
			return $s;
		}
	}
	return mhc_icon( $name ) ?: '';
};
?>
<div class="bp-card bp-rx-drug" data-mhc-rx-drug style="padding:18px 20px;margin-bottom:16px">
	<div class="bp-between" style="margin-bottom:12px">
		<b style="color:var(--mns-heading)" data-mhc-rx-title><?php echo esc_html( sprintf( __( 'داروی %d', 'medyar-health-clubs' ), $n ) ); ?></b>
		<button type="button" class="bp-trash" data-mhc-rx-del aria-label="<?php echo esc_attr__( 'حذف دارو', 'medyar-health-clubs' ); ?>"><?php echo $ico( 'trash' ) ?: '×'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
	</div>
	<div class="mns-na__row" style="grid-template-columns:repeat(3,minmax(0,1fr))">
		<label class="mns-field-block"><span class="mns-field-block__label"><?php echo esc_html__( 'نام دارو (لاتین)', 'medyar-health-clubs' ); ?><span class="mns-req" aria-hidden="true">*</span></span><span class="arp-field-block__control"><span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( 'pill' ) ?: $ico( 'link' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><input type="text" data-f="name_en" dir="ltr" list="mhc-rx-suggest" required></span></label>
		<label class="mns-field-block"><span class="mns-field-block__label"><?php echo esc_html__( 'نام فارسی', 'medyar-health-clubs' ); ?></span><span class="arp-field-block__control"><span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( 'pill' ) ?: $ico( 'link' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><input type="text" data-f="name_fa"></span></label>
		<label class="mns-field-block"><span class="mns-field-block__label"><?php echo esc_html__( 'دوز', 'medyar-health-clubs' ); ?><span class="mns-req" aria-hidden="true">*</span></span><span class="arp-field-block__control"><span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( 'activity' ) ?: mhc_icon( 'activity' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><input type="text" data-f="dose" dir="ltr" required></span></label>
	</div>
	<div class="mns-na__row" style="grid-template-columns:repeat(4,minmax(0,1fr))">
		<label class="mns-field-block"><span class="mns-field-block__label"><?php echo esc_html__( 'طریقهٔ مصرف', 'medyar-health-clubs' ); ?><span class="mns-req" aria-hidden="true">*</span></span><span class="arp-field-block__control arp-field-block__control--select"><span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( 'pill' ) ?: $ico( 'link' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><select class="arp-select-native" data-f="route" data-mns-select>
			<?php foreach ( $routes as $k => $lab ) : ?>
				<option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $lab ); ?></option>
			<?php endforeach; ?>
		</select></span></label>
		<label class="mns-field-block"><span class="mns-field-block__label"><?php echo esc_html__( 'دفعات مصرف', 'medyar-health-clubs' ); ?><span class="mns-req" aria-hidden="true">*</span></span><span class="arp-field-block__control arp-field-block__control--select"><span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( 'refresh-cw' ) ?: $ico( 'repeat' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><select class="arp-select-native" data-f="freq" data-mns-select>
			<?php foreach ( $freqs as $k => $lab ) : ?>
				<option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $lab ); ?></option>
			<?php endforeach; ?>
		</select></span></label>
		<label class="mns-field-block"><span class="mns-field-block__label"><?php echo esc_html__( 'زمان مصرف', 'medyar-health-clubs' ); ?><span class="mns-req" aria-hidden="true">*</span></span><span class="arp-field-block__control arp-field-block__control--select"><span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( 'clock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><select class="arp-select-native" data-f="time" data-mns-select>
			<?php foreach ( $times as $k => $lab ) : ?>
				<option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $lab ); ?></option>
			<?php endforeach; ?>
		</select></span></label>
		<label class="mns-field-block"><span class="mns-field-block__label"><?php echo esc_html__( 'مدت و تعداد', 'medyar-health-clubs' ); ?><span class="mns-req" aria-hidden="true">*</span></span><span class="arp-field-block__control"><span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( 'calendar' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><input type="text" data-f="duration" required placeholder="<?php echo esc_attr__( '۳ ماه · ۹۰ عدد', 'medyar-health-clubs' ); ?>"></span></label>
	</div>
	<label class="mns-field-block"><span class="mns-field-block__label"><?php echo esc_html__( 'توضیحات', 'medyar-health-clubs' ); ?></span><span class="arp-field-block__control"><span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( 'info' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><input type="text" data-f="note"></span></label>
</div>
