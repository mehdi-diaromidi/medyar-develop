<?php
/**
 * The nurse's note about a finished visit: a 1–5 score for how the visit went on the patient's side and an
 * optional sentence. Written once, on the nurse's order page; support reads it on the admin order page.
 * Stored as one option per order (`mns_nurse_review_{id}`), like the other per-order extras.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Nurse_Review {

	public const OPTION      = 'mns_nurse_review_';
	public const COMMENT_MAX = 400;

	/** The visit is complete once its invoice exists. */
	private const COMPLETE = array( 'invoiced', 'paid', 'completed' );

	public const SCORES = array(
		5 => 'خیلی خوب',
		4 => 'خوب',
		3 => 'معمولی',
		2 => 'ضعیف',
		1 => 'خیلی ضعیف',
	);

	public static function boot(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
	}

	public static function register(): void {
		register_rest_route(
			MNS_REST::NS,
			'/nurse/orders/(?P<code>\d{5,6})/review',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'post' ),
				'permission_callback' => array( 'MNS_REST_Nurse', 'perm_approved' ),
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function post( $request ) {
		$uid = get_current_user_id();
		if ( ! MNS_REST::rate_limit( 'nurse_review_' . $uid, 10, 60 ) ) {
			return MNS_REST::fail( MNS_Error::rate_limit(), $request );
		}
		try {
			self::submit( sanitize_text_field( (string) $request['code'] ), $uid, (int) $request->get_param( 'score' ), (string) $request->get_param( 'comment' ) );
			return MNS_REST::success( array( 'saved' => true ), $request );
		} catch ( MNS_Error $e ) {
			return MNS_REST::fail( $e, $request );
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'nurse_review_exception', array( 'err' => $e->getMessage() ) );
			return MNS_REST::fail( MNS_Error::server(), $request );
		}
	}

	/** @return array{score:int,comment:string,nurse:int,at:string}|null */
	public static function get( int $order_id ): ?array {
		$row = get_option( self::OPTION . $order_id, null );
		return is_array( $row ) && isset( $row['score'] ) ? $row : null;
	}

	/** Whether this nurse may still write about this order. */
	public static function is_open( array $order, int $nurse_id ): bool {
		return $nurse_id > 0
			&& (int) ( $order['nurse_user_id'] ?? 0 ) === $nurse_id
			&& in_array( (string) ( $order['status'] ?? '' ), self::COMPLETE, true )
			&& null === self::get( (int) ( $order['id'] ?? 0 ) );
	}

	/** @throws MNS_Error When the order is not the nurse's, not complete, already answered, or no score is given. */
	public static function submit( string $code, int $nurse_id, int $score, string $comment ): void {
		global $wpdb;
		$order = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . MNS_DB::table( 'orders' ) . ' WHERE code = %s LIMIT 1', $code ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( ! is_array( $order ) || (int) $order['nurse_user_id'] !== $nurse_id ) {
			throw MNS_Error::not_found();
		}
		if ( null !== self::get( (int) $order['id'] ) ) {
			throw MNS_Error::bad_state( 'نظر شما برای این سفارش قبلاً ثبت شده است.' );
		}
		if ( ! self::is_open( $order, $nurse_id ) ) {
			throw MNS_Error::bad_state( 'نظر پس از تکمیل سفارش ثبت می‌شود.' );
		}
		if ( ! isset( self::SCORES[ $score ] ) ) {
			throw MNS_Error::validation( 'یک امتیاز انتخاب کنید.', 'score' );
		}
		$row = array(
			'score'   => $score,
			'comment' => mb_substr( trim( sanitize_textarea_field( $comment ) ), 0, self::COMMENT_MAX ),
			'nurse'   => $nurse_id,
			'at'      => MNS_Time::now_utc(),
		);
		if ( ! add_option( self::OPTION . (int) $order['id'], $row, '', false ) ) {
			throw MNS_Error::bad_state( 'نظر شما برای این سفارش قبلاً ثبت شده است.' );
		}
		if ( class_exists( 'MNS_Audit', true ) ) {
			MNS_Audit::log( 'nurse_review', 'order', (int) $order['id'], null, array( 'score' => $score ) );
		}
	}

	/** The box on the nurse's order page; prints nothing before the order is complete. */
	public static function nurse_card( string $code, int $nurse_id ): void {
		global $wpdb;
		$order = $wpdb->get_row( $wpdb->prepare( 'SELECT id, nurse_user_id, status FROM ' . MNS_DB::table( 'orders' ) . ' WHERE code = %s LIMIT 1', $code ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( ! is_array( $order ) || (int) $order['nurse_user_id'] !== $nurse_id ) {
			return;
		}
		$done = self::get( (int) $order['id'] );
		if ( ! $done && ! self::is_open( $order, $nurse_id ) ) {
			return;
		}
		?>
		<section class="mns-card mns-nreview" id="mns-nurse-review" aria-labelledby="mns-nreview-title">
			<h2 class="mns-nreview__title" id="mns-nreview-title">نظر شما درباره‌ی این مراجعه</h2>
			<?php if ( $done ) : ?>
				<p class="mns-nreview__done"><strong><?php echo esc_html( self::SCORES[ (int) $done['score'] ] ?? '' ); ?></strong> · نظر شما ثبت شد. سپاس.</p>
				<?php if ( '' !== (string) $done['comment'] ) : ?>
					<p class="mns-nreview__text"><?php echo esc_html( (string) $done['comment'] ); ?></p>
				<?php endif; ?>
			<?php else : ?>
				<form data-mns-review-form data-mns-review-api="<?php echo esc_url( rest_url( 'mns/v1/nurse/orders/' . rawurlencode( $code ) . '/review' ) ); ?>" data-mns-review-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>" novalidate>
					<p class="mns-nreview__hint">همکاری بیمار و خانواده و شرایط محل چطور بود؟ فقط پشتیبانی مدیار آن را می‌بیند.</p>
					<div class="mns-nreview__scores" role="radiogroup" aria-label="امتیاز">
						<?php foreach ( self::SCORES as $value => $label ) : ?>
							<label class="mns-nreview__score"><input type="radio" name="score" value="<?php echo esc_attr( (string) $value ); ?>"><span><?php echo esc_html( $label ); ?></span></label>
						<?php endforeach; ?>
					</div>
					<label class="mns-nreview__field">
						<span>توضیح (اختیاری)</span>
						<textarea name="comment" rows="3" maxlength="<?php echo (int) self::COMMENT_MAX; ?>"></textarea>
					</label>
					<p class="mns-nreview__error" role="alert" data-mns-review-error hidden></p>
					<button type="submit" class="mns-submit-btn mns-nreview__submit">ثبت نظر</button>
				</form>
			<?php endif; ?>
		</section>
		<?php
	}

	/** The box on the admin order page. */
	public static function admin_box( int $order_id ): void {
		$done = self::get( $order_id );
		echo '<div class="postbox mns-box"><div class="postbox-header"><h2>نظر پرستار</h2></div><div class="inside">';
		if ( ! $done ) {
			MNS_Admin_Ui::empty_state( 'پرستار هنوز نظری ثبت نکرده است.', 'dashicons-format-chat' );
		} else {
			echo '<table class="mns-details widefat striped">';
			echo '<tr><th>پرستار</th><td>' . esc_html( MNS_Admin_Ui::user_name( (int) $done['nurse'] ) ) . '</td></tr>';
			echo '<tr><th>امتیاز مراجعه</th><td>' . esc_html( MNS_Admin_Ui::fa_n( (int) $done['score'] ) . ' از ۵ · ' . ( self::SCORES[ (int) $done['score'] ] ?? '' ) ) . '</td></tr>';
			echo '<tr><th>توضیح</th><td>' . ( '' !== (string) $done['comment'] ? nl2br( esc_html( (string) $done['comment'] ) ) : '<span class="mns-muted">—</span>' ) . '</td></tr>';
			echo '<tr><th>زمان ثبت</th><td>' . esc_html( MNS_Admin_Ui::jdate( (string) $done['at'], true ) ) . '</td></tr></table>';
		}
		echo '</div></div>';
	}
}
