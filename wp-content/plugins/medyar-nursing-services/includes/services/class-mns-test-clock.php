<?php
/**
 * Test clock (development hosts only): move «now» of the nursing system, e.g. to the start of an order,
 * to walk through assignment, starting a visit and what follows without waiting.
 *
 * The shift is one site-wide offset read by MNS_Time::now(). Logs, payments, cron schedules and caches keep
 * the real time.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Test_Clock {

	private const ACTION = 'mns_test_clock';

	public static function boot(): void {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render' ), 100 );
		add_action( 'admin_footer', array( __CLASS__, 'render' ), 100 );
	}

	/** Only a development host moves its clock. */
	public static function host_allowed(): bool {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return is_string( $host ) && false !== strpos( $host, 'develop.' );
	}

	/** Admins of a development host, also while they are inside a demo account. */
	private static function allowed(): bool {
		if ( ! self::host_allowed() || ! is_user_logged_in() ) {
			return false;
		}
		return current_user_can( 'manage_options' ) || ( class_exists( 'MNS_Demo', true ) && MNS_Demo::returning_admin() > 0 );
	}

	private static function fa( string $s ): string {
		return MNS_Format::digits( $s );
	}

	/** «۱۴۰۵/۰۹/۰۴ ساعت ۲۲:۰۵» in Tehran. */
	private static function label( int $ts ): string {
		$d = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( new DateTimeZone( MNS_Time::TZ ) );
		$j = MNS_Format::g2j( (int) $d->format( 'Y' ), (int) $d->format( 'n' ), (int) $d->format( 'j' ) );
		return self::fa( sprintf( '%04d/%02d/%02d ساعت %s', $j[0], $j[1], $j[2], $d->format( 'H:i' ) ) );
	}

	public static function handle(): void {
		if ( ! self::allowed() ) {
			wp_die( 'دسترسی ندارید.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		$do     = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$offset = MNS_Time::offset();
		$error  = '';

		if ( 'reset' === $do ) {
			$offset = 0;
		} elseif ( in_array( $do, array( 'hour_back', 'hour', 'day' ), true ) ) {
			$offset += array( 'hour_back' => -HOUR_IN_SECONDS, 'hour' => HOUR_IN_SECONDS, 'day' => DAY_IN_SECONDS )[ $do ];
		} elseif ( 'order' === $do ) {
			$code  = isset( $_POST['code'] ) ? preg_replace( '/\D+/', '', MNS_Format::to_latin_digits( sanitize_text_field( wp_unslash( $_POST['code'] ) ) ) ) : '';
			$when  = isset( $_POST['moment'] ) ? sanitize_key( wp_unslash( $_POST['moment'] ) ) : 'start';
			global $wpdb;
			$order = $code ? $wpdb->get_row( $wpdb->prepare( 'SELECT service_date, slot_id FROM ' . MNS_DB::table( 'orders' ) . ' WHERE code = %s LIMIT 1', $code ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB.PreparedSQL
			$start = $order ? MNS_Time::slot_start_ts( (string) $order['service_date'], (string) $order['slot_id'] ) : 0;
			if ( $start <= 0 ) {
				$error = 'سفارشی با این کد (و زمان مشخص) پیدا نشد.';
			} else {
				$end = $start + 4 * HOUR_IN_SECONDS;
				foreach ( (array) MNS_Settings::get( 'slots' ) as $slot ) {
					if ( is_array( $slot ) && (string) ( $slot['id'] ?? '' ) === (string) $order['slot_id'] ) {
						$end = $start + max( 1, (int) ( $slot['end_hour'] ?? 0 ) - (int) ( $slot['start_hour'] ?? 0 ) ) * HOUR_IN_SECONDS;
					}
				}
				$targets = array(
					'day_before'  => $start - DAY_IN_SECONDS,
					'hour_before' => $start - HOUR_IN_SECONDS,
					'start'       => $start + 60,
					'end'         => $end + 60,
				);
				$offset  = ( $targets[ $when ] ?? $targets['start'] ) - time();
			}
		}

		MNS_Time::set_offset( $offset );
		// Anything computed for «today» has to be rebuilt.
		delete_transient( 'mns_availability_snapshot' );
		if ( class_exists( 'MNS_Availability_Snapshot', true ) && method_exists( 'MNS_Availability_Snapshot', 'invalidate' ) ) {
			MNS_Availability_Snapshot::invalidate();
		}
		if ( class_exists( 'MNS_Admin_Coverage', true ) ) {
			MNS_Admin_Coverage::bump_cache();
		}

		$back = wp_get_referer() ? wp_get_referer() : home_url( '/' );
		$back = remove_query_arg( 'mns_clock_error', $back );
		if ( '' !== $error ) {
			$back = add_query_arg( 'mns_clock_error', rawurlencode( $error ), $back );
		}
		wp_safe_redirect( $back );
		exit;
	}

	/** Small floating control; it stays orange while the clock is shifted. */
	public static function render(): void {
		if ( ! self::allowed() ) {
			return;
		}
		$offset = MNS_Time::offset();
		$error  = isset( $_GET['mns_clock_error'] ) ? sanitize_text_field( wp_unslash( $_GET['mns_clock_error'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$code   = isset( $_GET['mns_order'] ) ? preg_replace( '/\D+/', '', sanitize_text_field( wp_unslash( $_GET['mns_order'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $code && isset( $_GET['page'], $_GET['id'] ) && 'mns-monitor' === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			global $wpdb;
			$code = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT code FROM ' . MNS_DB::table( 'orders' ) . ' WHERE id = %d', absint( $_GET['id'] ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.Security.NonceVerification.Recommended
		}
		?>
		<details class="mns-clock<?php echo $offset ? ' is-shifted' : ''; ?>" dir="rtl"<?php echo '' !== $error ? ' open' : ''; ?>>
			<summary><span aria-hidden="true">⏱</span> <?php echo esc_html( $offset ? 'ساعت آزمایشی: ' . self::label( MNS_Time::now() ) : 'ساعت آزمایشی' ); ?></summary>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<?php wp_nonce_field( self::ACTION ); ?>
				<p class="mns-clock__now">زمان سامانه: <b><?php echo esc_html( self::label( MNS_Time::now() ) ); ?></b><br>زمان واقعی: <?php echo esc_html( self::label( time() ) ); ?></p>
				<?php if ( '' !== $error ) : ?>
					<p class="mns-clock__error" role="alert"><?php echo esc_html( $error ); ?></p>
				<?php endif; ?>
				<label>کد سفارش
					<input type="text" name="code" inputmode="numeric" dir="ltr" maxlength="6" value="<?php echo esc_attr( $code ); ?>">
				</label>
				<label>ببر به
					<select name="moment">
						<option value="hour_before">۱ ساعت قبل از شروع</option>
						<option value="start" selected>لحظه‌ی شروع بازه</option>
						<option value="end">پایان بازه</option>
						<option value="day_before">یک روز قبل از شروع</option>
					</select>
				</label>
				<button type="submit" name="do" value="order" class="mns-clock__main">برو به زمان سفارش</button>
				<div class="mns-clock__row">
					<button type="submit" name="do" value="hour_back">−۱ ساعت</button>
					<button type="submit" name="do" value="hour">+۱ ساعت</button>
					<button type="submit" name="do" value="day">+۱ روز</button>
				</div>
				<button type="submit" name="do" value="reset" class="mns-clock__reset"<?php disabled( 0, $offset ); ?>>برگشت به زمان واقعی</button>
				<p class="mns-clock__note">فقط روی سایت توسعه. تا وقتی برنگردانید، برای همه‌ی کاربران این سایت اعمال می‌شود.</p>
			</form>
		</details>
		<style>
			.mns-clock{position:fixed;z-index:100000;left:16px;bottom:140px;max-width:min(300px,calc(100vw - 32px));font-family:var(--main-font,inherit);font-size:13px;line-height:1.8;color:#1f2d3a;background:#fff;border:1px solid #d5dde5;border-radius:14px;box-shadow:0 8px 24px rgba(17,75,95,.16)}
			.mns-clock summary{padding:8px 14px;cursor:pointer;font-weight:700;list-style:none;white-space:nowrap}
			.mns-clock summary::-webkit-details-marker{display:none}
			.mns-clock.is-shifted{background:#fff7ed;border-color:#f59e0b}
			.mns-clock.is-shifted summary{color:#b45309}
			.mns-clock form{display:flex;flex-direction:column;gap:8px;margin:0;padding:0 14px 14px}
			.mns-clock p{margin:0}
			.mns-clock label{display:flex;flex-direction:column;gap:2px;margin:0;font-weight:600}
			.mns-clock input[type=text],.mns-clock select{box-sizing:border-box;width:100%;height:36px;margin:0;padding:0 10px;border:1px solid #d5dde5;border-radius:8px;background:#fff;font:inherit}
			.mns-clock button{min-height:34px;margin:0;padding:0 10px;border:1px solid #d5dde5;border-radius:8px;background:#fff;color:#1f2d3a;font:inherit;cursor:pointer}
			.mns-clock button.mns-clock__main{border-color:#0272b1;background:#0272b1;color:#fff;font-weight:700}
			.mns-clock button:disabled{opacity:.5;cursor:default}
			.mns-clock__row{display:flex;gap:6px}
			.mns-clock__row button{flex:1}
			.mns-clock__error{color:#b32d2e;font-weight:700}
			.mns-clock__note{color:#6b7a88;font-size:12px}
		</style>
		<?php
	}
}
