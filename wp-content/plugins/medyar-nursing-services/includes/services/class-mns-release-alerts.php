<?php
/**
 * Telling the admin that a nurse gave an order back: a text message to the admin numbers, and a box on the
 * plugin dashboard that stays until somebody marks it as seen. Both say whether another nurse took the order.
 *
 * Listens to «mns_order_transitioned» (action «release»); reads who and why from the order log.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Release_Alerts {

	private const OPTION = 'mns_release_alerts';
	private const KEEP   = 30;
	private const SEEN   = 'mns_release_seen';

	/** @var int[] Orders released in this request, reported once it is known who has them now. */
	private static $pending = array();

	public static function boot(): void {
		add_action( 'mns_order_transitioned', array( __CLASS__, 'on_transition' ), 30 );
		add_action( 'admin_post_' . self::SEEN, array( __CLASS__, 'mark_seen' ) );
	}

	/** @param mixed $change Transition payload. */
	public static function on_transition( $change ): void {
		if ( ! is_array( $change ) || 'release' !== ( $change['action'] ?? '' ) || empty( $change['order_id'] ) ) {
			return;
		}
		if ( ! self::$pending ) {
			// The automatic replacement happens right after this hook, in the same request.
			add_action( 'shutdown', array( __CLASS__, 'report' ), 0 );
		}
		self::$pending[ (int) $change['order_id'] ] = (int) $change['order_id'];
	}

	public static function report(): void {
		foreach ( self::$pending as $order_id ) {
			try {
				self::report_one( (int) $order_id );
			} catch ( \Throwable $e ) {
				MNS_Log::error( 'release_alert ' . $order_id . ': ' . $e->getMessage() );
			}
		}
		self::$pending = array();
	}

	private static function report_one( int $order_id ): void {
		global $wpdb;
		$order = MNS_Order_Machine::get_order( $order_id );
		$log   = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id, actor_user_id, payload, created_at FROM ' . MNS_DB::table( 'order_log' ) . " WHERE order_id = %d AND actor_role = 'nurse' AND action = 'note' AND payload LIKE %s ORDER BY id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$order_id,
				$wpdb->esc_like( '{"release_nurse":' ) . '%'
			),
			ARRAY_A
		);
		if ( ! $order || ! $log ) {
			return;
		}
		$data  = json_decode( (string) $log['payload'], true );
		$alert = array(
			'id'       => (int) $log['id'],
			'order_id' => $order_id,
			'code'     => (string) $order['code'],
			'nurse_id' => (int) $log['actor_user_id'],
			'reason'   => trim( preg_replace( '/^انصراف پرستار:\s*/u', '', (string) ( $data['note'] ?? '' ) ) ),
			'new_id'   => (int) ( $order['nurse_user_id'] ?? 0 ),
			'date'     => (string) ( $order['service_date'] ?? '' ),
			'slot'     => (string) ( $order['slot_id'] ?? '' ),
			'at'       => (string) $log['created_at'],
			'seen'     => false,
		);

		$all = self::all();
		array_unshift( $all, $alert );
		update_option( self::OPTION, array_slice( $all, 0, self::KEEP ), false );

		self::send_sms( $alert );
	}

	/**
	 * The variables of the «nurse_release_admin» message; its text and pattern code are set on the SMS page.
	 *
	 * @param array<string,mixed> $alert Alert.
	 * @return array<string,string>
	 */
	public static function vars( array $alert ): array {
		return array(
			'code'        => (string) $alert['code'],
			'name'        => self::name( (int) $alert['nurse_id'] ),
			'reason'      => '' !== (string) $alert['reason'] ? (string) $alert['reason'] : '—',
			'replacement' => (int) $alert['new_id'] > 0
				? 'پرستار جایگزین (خودکار): ' . self::name( (int) $alert['new_id'] )
				: 'بدون پرستار؛ نیاز به تخصیص دستی',
			'date'        => MNS_Format::human( (string) $alert['date'], false ),
			'shift'       => self::shift( $alert ),
			'url'         => admin_url( 'admin.php?page=' . MNS_Admin_Menu::SLUG_MONITOR . '&s=' . rawurlencode( (string) $alert['code'] ) ),
		);
	}

	/** @param array<string,mixed> $alert Alert. */
	private static function send_sms( array $alert ): void {
		MNS_Sms::send_admins( MNS_Sms::EVT_NURSE_RELEASE_ADMIN, self::vars( $alert ), 'mns:nurse_release:' . (int) $alert['id'] );
	}

	/** @return array<int,array<string,mixed>> */
	private static function all(): array {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) ? $all : array();
	}

	/** @return array<int,array<string,mixed>> Not yet marked as seen, newest first. */
	public static function unseen(): array {
		return array_values(
			array_filter(
				self::all(),
				static function ( $alert ) {
					return is_array( $alert ) && empty( $alert['seen'] );
				}
			)
		);
	}

	public static function mark_seen(): void {
		if ( ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_DASHBOARD ) ) {
			wp_die( esc_html( 'شما اجازه‌ی این کار را ندارید.' ) );
		}
		check_admin_referer( self::SEEN );
		$id  = isset( $_POST['alert_id'] ) ? (int) $_POST['alert_id'] : 0;
		$all = self::all();
		foreach ( $all as $i => $alert ) {
			if ( 0 === $id || (int) ( $alert['id'] ?? 0 ) === $id ) {
				$all[ $i ]['seen'] = true;
			}
		}
		update_option( self::OPTION, $all, false );
		wp_safe_redirect( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_DASHBOARD ) );
		exit;
	}

	/** The dashboard box; prints nothing when there is nothing new. */
	public static function render_box(): void {
		$alerts = self::unseen();
		if ( ! $alerts ) {
			return;
		}
		$action = admin_url( 'admin-post.php' );
		?>
		<div class="postbox mns-box" role="region" aria-labelledby="mns-release-title">
			<div class="postbox-header"><h2 class="hndle" id="mns-release-title">انصراف پرستاران (<?php echo esc_html( MNS_Admin_Ui::fa_n( count( $alerts ) ) ); ?>)</h2></div>
			<div class="inside">
				<table class="wp-list-table widefat striped">
					<thead><tr><th>سفارش</th><th>زمان خدمت</th><th>پرستار انصراف‌دهنده و دلیل</th><th>وضعیت فعلی</th><th></th></tr></thead>
					<tbody>
						<?php foreach ( array_slice( $alerts, 0, 10 ) as $alert ) : ?>
							<?php
							$order = MNS_Order_Machine::get_order( (int) $alert['order_id'] );
							$now   = $order ? (int) ( $order['nurse_user_id'] ?? 0 ) : 0;
							?>
							<tr>
								<td><a href="<?php echo esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR, array( 'action' => 'view', 'id' => (int) $alert['order_id'] ) ) ); ?>"><strong><?php echo esc_html( MNS_Format::digits( (string) $alert['code'] ) ); ?></strong></a></td>
								<td><?php echo esc_html( self::when( $alert ) ); ?></td>
								<td><?php echo esc_html( self::name( (int) $alert['nurse_id'] ) ); ?><br><span class="description"><?php echo esc_html( (string) $alert['reason'] ); ?></span></td>
								<td>
									<?php if ( (int) $alert['new_id'] > 0 && $now === (int) $alert['new_id'] ) : ?>
										خودکار به <strong><?php echo esc_html( self::name( $now ) ); ?></strong> تخصیص یافت
									<?php elseif ( $now > 0 ) : ?>
										اکنون با <strong><?php echo esc_html( self::name( $now ) ); ?></strong>
									<?php elseif ( $order && 'submitted' === (string) $order['status'] ) : ?>
										<strong>بدون پرستار</strong><br><a class="button button-small button-primary" href="<?php echo esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_ASSIGN, array( 'oid' => (int) $alert['order_id'] ) ) ); ?>">تخصیص پرستار</a>
									<?php else : ?>
										سفارش بسته شده است
									<?php endif; ?>
								</td>
								<td>
									<form method="post" action="<?php echo esc_url( $action ); ?>">
										<?php wp_nonce_field( self::SEEN ); ?>
										<input type="hidden" name="action" value="<?php echo esc_attr( self::SEEN ); ?>">
										<input type="hidden" name="alert_id" value="<?php echo esc_attr( (string) (int) $alert['id'] ); ?>">
										<button type="submit" class="button button-small">دیدم</button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<?php if ( count( $alerts ) > 1 ) : ?>
					<form method="post" action="<?php echo esc_url( $action ); ?>">
						<?php wp_nonce_field( self::SEEN ); ?>
						<input type="hidden" name="action" value="<?php echo esc_attr( self::SEEN ); ?>">
						<p><button type="submit" class="button">همه را دیدم</button></p>
					</form>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	private static function name( int $user_id ): string {
		$user = $user_id > 0 ? get_userdata( $user_id ) : null;
		return $user ? (string) $user->display_name : '—';
	}

	/** @param array<string,mixed> $alert Alert. */
	private static function shift( array $alert ): string {
		return preg_match( '/^(\d+)-(\d+)$/', (string) $alert['slot'], $m ) ? 'ساعت ' . MNS_Format::digits( $m[1] . ' تا ' . $m[2] ) : '';
	}

	/** @param array<string,mixed> $alert Alert. */
	private static function when( array $alert ): string {
		return trim( MNS_Format::human( (string) $alert['date'], false ) . ' ' . self::shift( $alert ) );
	}
}
