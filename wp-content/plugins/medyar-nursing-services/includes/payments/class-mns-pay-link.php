<?php
/**
 * Payment link of an invoice: /pay/{token}. The patient pays without logging in.
 *
 * The token is derived from the invoice (id + keyed hash), so nothing is stored and it cannot be guessed.
 * The page shows only the invoice number, date, amount and state: no name, service or medical detail.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Pay_Link {

	public const BASE    = 'pay';
	public const QV      = 'mns_pay_token';
	private const SIG_LEN = 20; // hex characters = 80 bits.

	public static function boot(): void {
		add_filter( 'request', array( __CLASS__, 'route_request' ), 5 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 0 );
	}

	/**
	 * @param array<string,mixed> $invoice Invoice row.
	 */
	public static function token( array $invoice ): string {
		$id = (int) ( $invoice['id'] ?? 0 );
		return base_convert( (string) $id, 10, 36 ) . '-' . self::signature( $invoice );
	}

	/**
	 * @param array<string,mixed> $invoice Invoice row.
	 */
	public static function url( array $invoice ): string {
		return home_url( '/' . self::BASE . '/' . self::token( $invoice ) );
	}

	/**
	 * @param array<string,mixed> $invoice Invoice row.
	 */
	private static function signature( array $invoice ): string {
		$data = 'mns-pay|' . (int) ( $invoice['id'] ?? 0 ) . '|' . (string) ( $invoice['number'] ?? '' ) . '|' . (int) ( $invoice['account_user_id'] ?? 0 );
		return substr( hash_hmac( 'sha256', $data, wp_salt( 'auth' ) ), 0, self::SIG_LEN );
	}

	/**
	 * The invoice a token belongs to, or null for anything that is not a genuine token.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function find( string $token ): ?array {
		if ( ! preg_match( '/^([0-9a-z]{1,12})-([0-9a-f]{' . self::SIG_LEN . '})$/', $token, $m ) ) {
			return null;
		}
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . MNS_DB::table( 'invoices' ) . ' WHERE id = %d', (int) base_convert( $m[1], 36, 10 ) ), // phpcs:ignore WordPress.DB.PreparedSQL
			ARRAY_A
		);
		if ( ! is_array( $row ) || ! hash_equals( self::signature( $row ), $m[2] ) ) {
			return null;
		}
		return $row;
	}

	/**
	 * Resolved here (not with a rewrite rule) so it works without flushing permalinks.
	 *
	 * @param array<string,mixed> $query_vars Query vars.
	 * @return array<string,mixed>
	 */
	public static function route_request( $query_vars ) {
		global $wp;
		if ( is_array( $query_vars ) && isset( $wp->request )
			&& preg_match( '#^' . self::BASE . '/([0-9a-z\-]{1,40})/?$#', trim( (string) $wp->request, '/' ), $m ) ) {
			return array( self::QV => $m[1] );
		}
		return $query_vars;
	}

	public static function maybe_render(): void {
		global $wp;
		$token = isset( $wp->query_vars[ self::QV ] ) ? (string) $wp->query_vars[ self::QV ] : '';
		if ( '' === $token ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );

		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( ! MNS_REST::rate_limit( 'paylink_' . $ip, 40, 60 ) ) {
			self::page( 200, null, array( 'bad', 'درخواست‌ها زیاد شد. یک دقیقه بعد دوباره تلاش کنید.' ) );
		}
		$invoice = self::find( $token );
		if ( ! $invoice ) {
			self::page( 200, null, array( 'bad', 'این پیوند پرداخت معتبر نیست.' ) );
		}

		// Payment starts only on the button (POST), so link previews never open a gateway transaction.
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( (string) $_SERVER['REQUEST_METHOD'] ) ) : 'GET';
		if ( 'POST' === $method ) {
			self::start( $invoice );
		}

		$result = isset( $_GET['mns_result'] ) ? sanitize_key( wp_unslash( (string) $_GET['mns_result'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$notes  = array(
			'success'  => array( 'ok', 'پرداخت با موفقیت انجام شد. سپاسگزاریم.' ),
			'failed'   => array( 'bad', 'پرداخت انجام نشد. اگر مبلغی از حساب شما کم شده، بانک آن را برمی‌گرداند.' ),
			'pending'  => array( 'wait', 'پرداخت در حال بررسی است. دوباره پرداخت نکنید و چند دقیقه بعد همین صفحه را تازه کنید.' ),
			'credited' => array( 'wait', 'مبلغ دریافت شد اما روی فاکتور ثبت نشد و به کیف پول شما اضافه شد.' ),
		);
		$note = $notes[ $result ] ?? null;
		// The state of the invoice wins over what the address bar claims.
		if ( 'success' === $result && 'paid' !== (string) $invoice['status'] ) {
			$note = $notes['pending'];
		}
		self::page( 200, $invoice, $note );
	}

	/**
	 * @param array<string,mixed> $invoice Invoice row.
	 */
	private static function start( array $invoice ): void {
		if ( ! MNS_REST::rate_limit( 'paylink_pay_' . (int) $invoice['id'], 8, 60 ) ) {
			self::page( 200, $invoice, array( 'bad', 'تلاش‌ها زیاد شد. یک دقیقه بعد دوباره امتحان کنید.' ) );
		}
		try {
			$out = MNS_Payments::start_pay( (string) $invoice['number'], (int) $invoice['account_user_id'] );
			MNS_Payments::mark_source( (int) $out['attempt_id'], 'link' );
			wp_redirect( (string) $out['redirect_url'] ); // phpcs:ignore WordPress.Security.SafeRedirect -- the payment gateway.
			exit;
		} catch ( MNS_Error $e ) {
			self::page( 200, $invoice, array( 'bad', $e->getMessage() ) );
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'pay_link_exception', array( 'invoice_id' => (int) $invoice['id'], 'err' => $e->getMessage() ) );
			self::page( 200, $invoice, array( 'bad', 'شروع پرداخت ممکن نشد. کمی بعد دوباره تلاش کنید.' ) );
		}
	}

	/**
	 * A self-contained page: no theme header, menus or third-party scripts around a payment.
	 * Always status 200: the CDN replaces error statuses with its own page, hiding the explanation.
	 *
	 * @param array<string,mixed>|null $invoice Invoice row.
	 * @param array<int,string>|null   $note    Tone and sentence.
	 */
	private static function page( int $code, ?array $invoice, ?array $note = null ): void {
		status_header( $code );
		header( 'Content-Type: text/html; charset=utf-8' );
		$support = class_exists( 'MNS_UI', true ) ? MNS_UI::support_phone() : '';
		?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( 'پرداخت فاکتور | مدیار' ); ?></title>
<style>
*{box-sizing:border-box}
body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px 16px;background:#f2f6fa;color:#12324a;font-family:IRANYekanX,IRANYekan,Vazirmatn,Tahoma,sans-serif;line-height:1.9}
main{width:100%;max-width:420px;background:#fff;border:1px solid #dbe5ee;border-radius:18px;padding:24px 20px;text-align:center}
.brand{margin:0;font-size:13px;color:#0272b1;font-weight:700}
h1{margin:4px 0 16px;font-size:19px}
.amount{margin:0 0 16px;padding:14px;border-radius:14px;background:#f2f8fd}
.amount span{display:block;font-size:13px;color:#52697d}
.amount strong{font-size:26px}
dl{margin:0 0 16px}
dl div{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:8px 2px;border-bottom:1px solid #eef2f6;font-size:14px}
dt{color:#52697d}dd{margin:0;font-weight:700}
.note{margin:0 0 16px;padding:10px 12px;border-radius:12px;font-size:14px}
.note.ok{background:#e8f7ee;color:#13663a}.note.bad{background:#fdecee;color:#a1202f}.note.wait{background:#fdf5e2;color:#7a5200}
button{width:100%;min-height:52px;border:0;border-radius:14px;background:#0272b1;color:#fff;font:inherit;font-size:16px;font-weight:700;cursor:pointer}
button:hover{background:#015f94}button:focus-visible,a:focus-visible{outline:3px solid #12324a;outline-offset:2px}
.foot{margin:14px 0 0;font-size:13px;color:#52697d}
a{color:#0272b1}
</style>
</head>
<body>
<main>
	<p class="brand">مدیار · خدمات پرستاری در منزل</p>
	<h1><?php echo $invoice ? 'پرداخت فاکتور' : 'پرداخت'; ?></h1>
	<?php if ( $note ) : ?>
		<p class="note <?php echo esc_attr( $note[0] ); ?>" role="status"><?php echo esc_html( $note[1] ); ?></p>
	<?php endif; ?>
	<?php if ( $invoice ) : ?>
		<p class="amount"><span>مبلغ قابل پرداخت</span><strong><?php echo esc_html( MNS_Format::toman( (int) $invoice['amount'] ) ); ?></strong></p>
		<dl>
			<div><dt>شماره‌ی فاکتور</dt><dd dir="ltr"><?php echo esc_html( (string) $invoice['number'] ); ?></dd></div>
			<div><dt>تاریخ صدور</dt><dd><?php echo esc_html( MNS_Format::jdate( (string) $invoice['issued_at'] ) ); ?></dd></div>
		</dl>
		<?php if ( 'unpaid' === (string) $invoice['status'] ) : ?>
			<form method="post" action="<?php echo esc_url( self::url( $invoice ) ); ?>">
				<button type="submit">پرداخت آنلاین</button>
			</form>
		<?php elseif ( 'paid' === (string) $invoice['status'] ) : ?>
			<p class="note ok">این فاکتور پرداخت شده است.</p>
		<?php elseif ( 'dispute' === (string) $invoice['status'] ) : ?>
			<p class="note wait">این فاکتور در حال بررسی اعتراض است و فعلاً قابل پرداخت نیست.</p>
		<?php else : ?>
			<p class="note wait">این فاکتور در حال حاضر قابل پرداخت نیست.</p>
		<?php endif; ?>
		<p class="foot">برای دیدن ریز فاکتور یا پرداخت از کیف پول، <a href="<?php echo esc_url( MNS_Patient_Invoices::view_url( (string) $invoice['number'] ) ); ?>">وارد حساب خود شوید</a>.</p>
	<?php endif; ?>
	<?php if ( '' !== $support ) : ?>
		<p class="foot">پشتیبانی: <a href="<?php echo esc_attr( 'tel:' . $support ); ?>" dir="ltr"><?php echo esc_html( MNS_Format::digits( $support ) ); ?></a></p>
	<?php endif; ?>
</main>
</body>
</html>
		<?php
		exit;
	}
}
