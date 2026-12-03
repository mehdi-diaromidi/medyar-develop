<?php
/**
 * «پرستار» choice in the order form: let Medyar pick, or ask for a nurse who visited before.
 * Printed only for an account that has such a nurse.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$pn_account = get_current_user_id();
$pn_nurses  = MNS_Preferred_Nurse::history( $pn_account );
if ( ! $pn_nurses ) {
	return;
}

// Preselected: «همان پرستار» on an earlier order, or ?mns_nurse=<id>.
// phpcs:disable WordPress.Security.NonceVerification.Recommended
$pn_picked = isset( $_GET['mns_nurse'] ) ? absint( $_GET['mns_nurse'] ) : 0;
if ( ! $pn_picked && ! empty( $_GET['mns_same_nurse'] ) && ! empty( $_GET['mns_repeat'] ) ) {
	$pn_code = sanitize_text_field( wp_unslash( (string) $_GET['mns_repeat'] ) );
	global $wpdb;
	$pn_picked = (int) $wpdb->get_var(
		$wpdb->prepare( 'SELECT nurse_user_id FROM ' . MNS_DB::table( 'orders' ) . ' WHERE code = %s AND account_user_id = %d', $pn_code, $pn_account ) // phpcs:ignore WordPress.DB.PreparedSQL
	);
}
// phpcs:enable
if ( ! in_array( $pn_picked, wp_list_pluck( $pn_nurses, 'user_id' ), true ) ) {
	$pn_picked = 0;
}

foreach ( array( 'css', 'js' ) as $pn_type ) {
	$pn_path = 'assets/' . $pn_type . '/preferred-nurse.' . $pn_type;
	$pn_ver  = (string) filemtime( MNS_PLUGIN_DIR . $pn_path );
	if ( 'css' === $pn_type ) {
		wp_enqueue_style( 'mns-preferred-nurse', plugins_url( $pn_path, MNS_PLUGIN_DIR . 'medyar-nursing-services.php' ), array(), $pn_ver );
	} else {
		wp_enqueue_script( 'mns-preferred-nurse', plugins_url( $pn_path, MNS_PLUGIN_DIR . 'medyar-nursing-services.php' ), array(), $pn_ver, true );
	}
}
?>
<fieldset class="mns-pn" data-mns-pn data-pref-only="<?php echo 'auto' === (string) MNS_Settings::get( 'assignment_mode' ) ? '0' : '1'; ?>" data-url="<?php echo esc_url( rest_url( 'mns/v1/patient/preferred-nurse' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>">
	<legend class="mns-field-block__label"><?php echo esc_html__( 'پرستار', 'medyar-nursing-services' ); ?></legend>
	<div class="mns-pn__list">
		<label class="mns-pn__item">
			<input type="radio" name="mns_pn" value="" <?php checked( 0, $pn_picked ); ?>>
			<span class="mns-pn__ico" aria-hidden="true"><?php echo mns_icon( 'users' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<span class="mns-pn__text">
				<strong><?php echo esc_html__( 'مدیار انتخاب کند', 'medyar-nursing-services' ); ?></strong>
				<small><?php echo esc_html__( 'از میان پرستاران آزاد در زمان شما', 'medyar-nursing-services' ); ?></small>
			</span>
		</label>
		<?php foreach ( $pn_nurses as $pn ) : ?>
			<?php
			$pn_meta = sprintf(
				/* translators: 1: number of visits, 2: date of the last one */
				__( '%1$s مراجعه · آخرین بار %2$s', 'medyar-nursing-services' ),
				MNS_Format::digits( (string) $pn['visits'] ),
				MNS_Format::jdate_short( $pn['last_date'] . ' 12:00:00' )
			);
			if ( null !== $pn['my_rating'] ) {
				/* translators: %s: rating out of 5 */
				$pn_meta .= ' · ' . sprintf( __( 'امتیاز شما %s از ۵', 'medyar-nursing-services' ), str_replace( '.', '٫', MNS_Format::digits( (string) $pn['my_rating'] ) ) );
			}
			?>
			<label class="mns-pn__item<?php echo $pn['accepting'] ? '' : ' is-off'; ?>">
				<input type="radio" name="mns_pn" value="<?php echo esc_attr( (string) $pn['user_id'] ); ?>" data-gender="<?php echo esc_attr( $pn['gender'] ); ?>" data-name="<?php echo esc_attr( $pn['name'] ); ?>" <?php checked( $pn['user_id'], $pn_picked ); ?> <?php disabled( ! $pn['accepting'] ); ?>>
				<span class="mns-pn__ico" aria-hidden="true">
					<?php if ( '' !== $pn['avatar'] ) : ?>
						<img src="<?php echo esc_url( $pn['avatar'] ); ?>" alt="" width="40" height="40" decoding="async">
					<?php else : ?>
						<?php echo mns_icon( 'nurse' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php endif; ?>
				</span>
				<span class="mns-pn__text">
					<strong><?php echo esc_html( $pn['name'] ); ?></strong>
					<small><?php echo esc_html( $pn['accepting'] ? $pn_meta : __( 'فعلاً سفارش تازه نمی‌پذیرد', 'medyar-nursing-services' ) ); ?></small>
				</span>
			</label>
		<?php endforeach; ?>
	</div>
	<div class="mns-pn__more" data-mns-pn-more hidden>
		<div class="mns-pn__state" data-mns-pn-state data-state="idle">
			<span class="mns-pn__mark" aria-hidden="true">
				<?php foreach ( array( 'idle' => 'info', 'free' => 'check', 'busy' => 'clock', 'no' => 'x', 'error' => 'alert' ) as $pn_state => $pn_icon ) : ?>
					<i data-for="<?php echo esc_attr( $pn_state ); ?>"><?php echo mns_icon( $pn_icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></i>
				<?php endforeach; ?>
				<i data-for="wait"><b class="mns-pn__spin"></b></i>
			</span>
			<span class="mns-pn__state-text" role="status" aria-live="polite">
				<strong data-mns-pn-title></strong>
				<small data-mns-pn-sub hidden></small>
			</span>
			<button type="button" class="mns-pn__action" data-mns-pn-retry hidden><?php echo esc_html__( 'دوباره', 'medyar-nursing-services' ); ?></button>
			<button type="button" class="mns-pn__action" data-mns-pn-auto hidden><?php echo esc_html__( 'مدیار انتخاب کند', 'medyar-nursing-services' ); ?></button>
		</div>
		<div class="mns-pn__times" data-mns-pn-times hidden>
			<span class="mns-pn__times-title"><?php echo esc_html__( 'زمان‌های آزاد او', 'medyar-nursing-services' ); ?></span>
			<div class="mns-pn__list-times" data-mns-pn-list></div>
		</div>
		<div class="mns-switch-row mns-pn__switch" data-mns-pn-switch-row>
			<span class="mns-switch-row__ico" aria-hidden="true"><?php echo mns_icon( 'transfer' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<span class="mns-switch-row__text">
				<strong id="mns-pn-fallback-label"><?php echo esc_html__( 'اگر در دسترس نبود، پرستار دیگری بیاید', 'medyar-nursing-services' ); ?></strong>
				<small data-mns-pn-switch-note></small>
			</span>
			<button type="button" class="mns-switch is-on" data-mns-pn-switch aria-pressed="true" aria-labelledby="mns-pn-fallback-label"></button>
		</div>
	</div>
</fieldset>
