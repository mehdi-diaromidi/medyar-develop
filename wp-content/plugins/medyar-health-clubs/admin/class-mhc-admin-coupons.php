<?php
/**
 * Settings tab «کد تخفیف»: list, add/edit, enable/disable, delete, and text a code to chosen people.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Admin_Coupons {

	public const NONCE = 'mhc_coupon';

	public static function boot(): void {
		add_action( 'admin_post_mhc_coupon_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_mhc_coupon_action', array( __CLASS__, 'handle_action' ) );
		add_action( 'admin_post_mhc_coupon_send', array( __CLASS__, 'handle_send' ) );
	}

	public static function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => MHC_Admin_Menu::SLUG_SETTINGS, 'tab' => 'coupons' ), $args ), admin_url( 'admin.php' ) );
	}

	private static function guard(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'شما اجازه‌ی این کار را ندارید.', 'medyar-health-clubs' ) );
		}
		check_admin_referer( self::NONCE );
	}

	private static function go( array $args ): void {
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	private static function fa( $n ): string {
		return MHC_Admin_Doctors::fa( $n );
	}

	/* ------------------------------------------------------------------ handlers */

	public static function handle_save(): void {
		self::guard();
		$id = isset( $_POST['coupon_id'] ) ? absint( wp_unslash( $_POST['coupon_id'] ) ) : 0;
		try {
			$data   = self::read_post();
			$before = $id ? MHC_Coupons::get( $id ) : null;
			$id     = MHC_Coupons::save( $id, $data );
			MHC_Audit::log( $before ? 'coupon_edit' : 'coupon_add', 'coupon', $id, $before, $data );
		} catch ( MNS_Error $e ) {
			set_transient( 'mhc_cpn_err_' . get_current_user_id(), array( 'msg' => $e->getMessage(), 'post' => wp_unslash( $_POST ) ), 120 );
			self::go( array( 'coupon' => $id ? $id : 'new', 'mhc_cmsg' => 'error' ) );
		}
		self::go( array( 'mhc_cmsg' => $before ? 'saved' : 'added' ) );
	}

	public static function handle_action(): void {
		self::guard();
		$id = isset( $_POST['coupon_id'] ) ? absint( wp_unslash( $_POST['coupon_id'] ) ) : 0;
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( (string) $_POST['do'] ) ) : '';
		$c  = MHC_Coupons::get( $id );
		if ( ! $c ) {
			self::go( array() );
		}
		if ( 'delete' === $do ) {
			$ok = MHC_Coupons::delete( $id );
			if ( $ok ) {
				MHC_Audit::log( 'coupon_delete', 'coupon', $id, $c, null );
			}
			self::go( array( 'mhc_cmsg' => $ok ? 'deleted' : 'in_use' ) );
		}
		$on = 'enable' === $do;
		MHC_Coupons::set_active( $id, $on );
		MHC_Audit::log( $on ? 'coupon_enable' : 'coupon_disable', 'coupon', $id );
		self::go( array( 'mhc_cmsg' => $on ? 'enabled' : 'disabled' ) );
	}

	public static function handle_send(): void {
		self::guard();
		$id  = isset( $_POST['coupon_id'] ) ? absint( wp_unslash( $_POST['coupon_id'] ) ) : 0;
		$c   = MHC_Coupons::get( $id );
		$raw = isset( $_POST['user_ids'] ) ? (string) wp_unslash( $_POST['user_ids'] ) : '';
		$ids = array_values( array_filter( array_map( 'absint', explode( ',', $raw ) ) ) );
		if ( ! $c ) {
			self::go( array() );
		}
		if ( ! $ids ) {
			self::go( array( 'send' => $id, 'mhc_cmsg' => 'none' ) );
		}
		@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$res = MHC_Coupons::send( $c, $ids );
		MHC_Audit::log( 'coupon_sms', 'coupon', $id, null, array( 'sent' => $res['sent'], 'no_phone' => $res['no_phone'] ) );
		self::go( array( 'send' => $id, 'mhc_cmsg' => 'sent', 'n' => $res['sent'], 'np' => $res['no_phone'] ) );
	}

	/**
	 * @return array<string,mixed>
	 * @throws MNS_Error On a bad value.
	 */
	private static function read_post(): array {
		$p   = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() checked it.
		$num = static function ( $v ): int {
			$v = (string) $v;
			if ( class_exists( 'MNS_Format', false ) ) {
				$v = MNS_Format::to_latin_digits( $v );
			}
			return (int) preg_replace( '/[^0-9]/', '', $v );
		};
		$date = static function ( $v, string $field ): ?string {
			$v = trim( (string) $v );
			if ( '' === $v ) {
				return null;
			}
			$ymd = class_exists( 'MNS_Admin_Ui', false ) ? MNS_Admin_Ui::parse_service_date_filter( $v ) : $v;
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $ymd ) ) {
				throw MNS_Error::validation( 'تاریخ را به شکل ۱۴۰۵/۰۱/۳۱ بنویسید.', $field );
			}
			return (string) $ymd;
		};
		$code = MHC_Coupons::normalize_code( (string) ( $p['code'] ?? '' ) );
		if ( strlen( $code ) < 3 || strlen( $code ) > 40 ) {
			throw MNS_Error::validation( 'کد باید ۳ تا ۴۰ حرف یا رقم انگلیسی باشد.', 'code' );
		}
		$type  = 'fixed' === ( $p['type'] ?? '' ) ? 'fixed' : 'percent';
		$value = $num( $p['value'] ?? '' );
		if ( 'percent' === $type && ( $value < 1 || $value > 100 ) ) {
			throw MNS_Error::validation( 'درصد تخفیف باید بین ۱ تا ۱۰۰ باشد.', 'value' );
		}
		if ( 'fixed' === $type && $value < 1000 ) {
			throw MNS_Error::validation( 'مبلغ تخفیف دست‌کم ۱٬۰۰۰ تومان است.', 'value' );
		}
		$starts = $date( $p['starts_on'] ?? '', 'starts_on' );
		$ends   = $date( $p['ends_on'] ?? '', 'ends_on' );
		if ( $starts && $ends && $ends < $starts ) {
			throw MNS_Error::validation( 'تاریخ پایان پیش از تاریخ شروع است.', 'ends_on' );
		}
		return array(
			'code'              => $code,
			'title'             => mb_substr( sanitize_text_field( (string) ( $p['title'] ?? '' ) ), 0, 120 ),
			'type'              => $type,
			'value'             => $value,
			'max_discount'      => 'percent' === $type ? $num( $p['max_discount'] ?? '' ) : 0,
			'min_price'         => $num( $p['min_price'] ?? '' ),
			'starts_on'         => $starts,
			'ends_on'           => $ends,
			'usage_limit'       => $num( $p['usage_limit'] ?? '' ),
			'per_user_limit'    => $num( $p['per_user_limit'] ?? '' ),
			'first_course_only' => empty( $p['first_course_only'] ) ? 0 : 1,
			'recipients_only'   => empty( $p['recipients_only'] ) ? 0 : 1,
			'active'            => empty( $p['active'] ) ? 0 : 1,
		);
	}

	/* ------------------------------------------------------------------ screens */

	public static function render(): void {
		if ( ! MHC_Coupons::ready() ) {
			MHC_Coupons::maybe_install();
		}
		self::notice();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$edit = isset( $_GET['coupon'] ) ? sanitize_key( wp_unslash( (string) $_GET['coupon'] ) ) : '';
		$send = isset( $_GET['send'] ) ? absint( $_GET['send'] ) : 0;
		// phpcs:enable
		if ( $send && ( $c = MHC_Coupons::get( $send ) ) ) {
			self::render_send( $c );
			return;
		}
		if ( 'new' === $edit ) {
			self::render_form( null );
			return;
		}
		if ( '' !== $edit && ( $c = MHC_Coupons::get( absint( $edit ) ) ) ) {
			self::render_form( $c );
			return;
		}
		self::render_list();
	}

	private static function notice(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$m = isset( $_GET['mhc_cmsg'] ) ? sanitize_key( wp_unslash( (string) $_GET['mhc_cmsg'] ) ) : '';
		if ( '' === $m || 'error' === $m ) {
			return;
		}
		$n  = isset( $_GET['n'] ) ? absint( $_GET['n'] ) : 0;
		$np = isset( $_GET['np'] ) ? absint( $_GET['np'] ) : 0;
		// phpcs:enable
		$texts = array(
			'added'    => array( 'success', 'کد تخفیف ساخته شد.' ),
			'saved'    => array( 'success', 'کد تخفیف ذخیره شد.' ),
			'enabled'  => array( 'success', 'کد تخفیف فعال شد.' ),
			'disabled' => array( 'success', 'کد تخفیف غیرفعال شد.' ),
			'deleted'  => array( 'success', 'کد تخفیف حذف شد.' ),
			'in_use'   => array( 'error', 'این کد استفاده شده و حذف نمی‌شود؛ غیرفعالش کنید.' ),
			'none'     => array( 'error', 'کسی انتخاب نشده بود.' ),
			'sent'     => array( 'success', 'پیامک برای ' . self::fa( $n ) . ' نفر در صف ارسال قرار گرفت.' . ( $np ? ' ' . self::fa( $np ) . ' نفر شماره‌ی موبایل نداشتند.' : '' ) ),
		);
		if ( isset( $texts[ $m ] ) ) {
			echo '<div class="notice notice-' . esc_attr( $texts[ $m ][0] ) . ' inline is-dismissible"><p>' . esc_html( $texts[ $m ][1] ) . '</p></div>';
		}
	}

	private static function render_list(): void {
		$rows = MHC_Coupons::all();
		echo '<section class="mns-set-card mhc-cpn"><div class="mhc-cpn__head"><div><h2 class="title">کدهای تخفیف</h2>';
		echo '<p class="mns-set-card__lead">بیمار کد را در صفحه‌ی پرداخت دوره وارد می‌کند. کد فقط بعد از پرداخت موفق «استفاده‌شده» حساب می‌شود.</p></div>';
		echo '<a class="button button-primary" href="' . esc_url( self::url( array( 'coupon' => 'new' ) ) ) . '">افزودن کد تخفیف</a></div>';
		if ( ! $rows ) {
			echo '<p class="mns-empty"><span class="dashicons dashicons-tickets-alt" aria-hidden="true"></span> هنوز کد تخفیفی ساخته نشده.</p></section>';
			return;
		}
		echo '<table class="widefat striped mhc-cpn__table"><thead><tr><th>کد</th><th>تخفیف</th><th>اعتبار</th><th>استفاده</th><th>پیامک‌شده</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>';
		foreach ( $rows as $c ) {
			$id    = (int) $c['id'];
			$state = MHC_Coupons::state( $c );
			$cap   = (int) $c['usage_limit'] > 0 ? ' از ' . self::fa( (int) $c['usage_limit'] ) : '';
			echo '<tr>';
			echo '<td><a class="mhc-cpn__code" dir="ltr" href="' . esc_url( self::url( array( 'coupon' => $id ) ) ) . '">' . esc_html( (string) $c['code'] ) . '</a>';
			if ( '' !== (string) $c['title'] ) {
				echo '<div class="mns-muted">' . esc_html( (string) $c['title'] ) . '</div>';
			}
			echo '</td>';
			echo '<td>' . esc_html( MHC_Coupons::value_text( $c ) ) . '</td>';
			echo '<td>' . esc_html( self::range_text( $c ) ) . '</td>';
			echo '<td>' . esc_html( self::fa( (int) $c['used'] ) . $cap );
			if ( (int) $c['given'] > 0 ) {
				echo '<div class="mns-muted">' . esc_html( MNS_Format::toman( (int) $c['given'] ) ) . '</div>';
			}
			echo '</td>';
			echo '<td>' . esc_html( self::fa( (int) $c['sent'] ) ) . '</td>';
			echo '<td><span class="mhc-cpn__state is-' . esc_attr( 'فعال' === $state ? 'on' : 'off' ) . '">' . esc_html( $state ) . '</span></td>';
			echo '<td class="mhc-cpn__acts">';
			echo '<a class="button button-small" href="' . esc_url( self::url( array( 'coupon' => $id ) ) ) . '">ویرایش</a> ';
			echo '<a class="button button-small" href="' . esc_url( self::url( array( 'send' => $id ) ) ) . '">ارسال پیامک</a> ';
			self::action_button( $id, empty( $c['active'] ) ? 'enable' : 'disable', empty( $c['active'] ) ? 'فعال‌سازی' : 'غیرفعال' );
			if ( (int) $c['used'] < 1 ) {
				self::action_button( $id, 'delete', 'حذف', 'این کد تخفیف حذف شود؟' );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></section>';
	}

	private static function action_button( int $id, string $do, string $label, string $confirm = '' ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mhc-cpn__inline"' . ( $confirm ? ' data-mhc-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>';
		wp_nonce_field( self::NONCE );
		echo '<input type="hidden" name="action" value="mhc_coupon_action" /><input type="hidden" name="coupon_id" value="' . esc_attr( (string) $id ) . '" /><input type="hidden" name="do" value="' . esc_attr( $do ) . '" />';
		echo '<button type="submit" class="button button-small' . ( 'delete' === $do ? ' mhc-cpn__del' : '' ) . '">' . esc_html( $label ) . '</button></form> ';
	}

	private static function range_text( array $c ): string {
		$from = MHC_Coupons::jdate( $c['starts_on'] ?? '' );
		$to   = MHC_Coupons::jdate( $c['ends_on'] ?? '' );
		if ( '' === $from && '' === $to ) {
			return 'بدون محدودیت زمانی';
		}
		if ( '' === $from ) {
			return 'تا ' . $to;
		}
		if ( '' === $to ) {
			return 'از ' . $from;
		}
		return $from . ' تا ' . $to;
	}

	/**
	 * @param array<string,mixed>|null $c Coupon or null for a new one.
	 */
	private static function render_form( ?array $c ): void {
		$err = get_transient( 'mhc_cpn_err_' . get_current_user_id() );
		if ( is_array( $err ) && isset( $_GET['mhc_cmsg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			delete_transient( 'mhc_cpn_err_' . get_current_user_id() );
			echo '<div class="notice notice-error inline"><p>' . esc_html( (string) $err['msg'] ) . '</p></div>';
			$post = (array) $err['post'];
		} else {
			$post = null;
		}
		$v = static function ( string $key, $default = '' ) use ( $c, $post ) {
			if ( is_array( $post ) ) {
				return $post[ $key ] ?? ( in_array( $key, array( 'active', 'first_course_only', 'recipients_only' ), true ) ? 0 : $default );
			}
			return $c ? ( $c[ $key ] ?? $default ) : $default;
		};
		$date = static function ( $raw ): string {
			$raw = (string) $raw;
			return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ? MHC_Coupons::jdate( $raw ) : $raw;
		};
		$num = static function ( $raw ): string {
			return (int) $raw > 0 ? (string) (int) $raw : '';
		};
		$id   = $c ? (int) $c['id'] : 0;
		$type = 'fixed' === $v( 'type', 'percent' ) ? 'fixed' : 'percent';

		echo '<p class="mhc-cpn__back"><a href="' . esc_url( self::url() ) . '">→ همه‌ی کدهای تخفیف</a></p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mhc-cpn" data-mhc-cpn-form>';
		wp_nonce_field( self::NONCE );
		echo '<input type="hidden" name="action" value="mhc_coupon_save" /><input type="hidden" name="coupon_id" value="' . esc_attr( (string) $id ) . '" />';
		echo '<section class="mns-set-card"><h2 class="title">' . esc_html( $c ? 'ویرایش کد ' . $c['code'] : 'افزودن کد تخفیف' ) . '</h2>';
		echo '<p class="mns-set-card__lead">مقدار تخفیف و محدودیت‌های استفاده. هر خانه‌ی خالی یعنی بدون محدودیت.</p>';

		echo '<div class="mns-set-block"><h3 class="mns-set-block__title">۱. کد</h3><table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="mhc_cpn_code">کد تخفیف</label></th><td><input name="code" id="mhc_cpn_code" type="text" class="regular-text mhc-cpn__codeinput" dir="ltr" maxlength="40" required value="' . esc_attr( (string) $v( 'code' ) ) . '" data-mhc-cpn-code /> <button type="button" class="button" data-mhc-cpn-gen>ساخت کد تصادفی</button>';
		echo '<p class="description">حروف و رقم انگلیسی، ۳ تا ۴۰ نویسه. بزرگ و کوچک بودن حروف فرقی ندارد.</p></td></tr>';
		echo '<tr><th scope="row"><label for="mhc_cpn_title">یادداشت</label></th><td><input name="title" id="mhc_cpn_title" type="text" class="regular-text" maxlength="120" value="' . esc_attr( (string) $v( 'title' ) ) . '" /><p class="description">فقط برای مدیر؛ مثلاً «جشنواره‌ی پاییز».</p></td></tr>';
		echo '<tr><th scope="row">وضعیت</th><td><label><input type="checkbox" name="active" value="1" ' . checked( 1, (int) $v( 'active', 1 ), false ) . ' /> فعال</label></td></tr>';
		echo '</tbody></table></div>';

		echo '<div class="mns-set-block"><h3 class="mns-set-block__title">۲. مقدار تخفیف</h3><table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row">نوع</th><td><fieldset class="mhc-cpn__types"><label><input type="radio" name="type" value="percent" ' . checked( 'percent', $type, false ) . ' data-mhc-cpn-type /> درصدی</label> <label><input type="radio" name="type" value="fixed" ' . checked( 'fixed', $type, false ) . ' data-mhc-cpn-type /> مبلغ ثابت</label></fieldset></td></tr>';
		echo '<tr><th scope="row"><label for="mhc_cpn_value">مقدار</label></th><td><input name="value" id="mhc_cpn_value" type="number" min="1" class="regular-text mns-num" required value="' . esc_attr( $num( $v( 'value' ) ) ) . '" /> <span class="description" data-mhc-cpn-unit>' . ( 'fixed' === $type ? 'تومان' : '٪' ) . '</span></td></tr>';
		echo '<tr data-mhc-cpn-percent' . ( 'fixed' === $type ? ' hidden' : '' ) . '><th scope="row"><label for="mhc_cpn_max">سقف تخفیف</label></th><td><input name="max_discount" id="mhc_cpn_max" type="number" min="0" step="1000" class="regular-text mns-num" value="' . esc_attr( $num( $v( 'max_discount' ) ) ) . '" /> <span class="description">تومان</span><p class="description">بیشترین مبلغی که تخفیف درصدی کم می‌کند.</p></td></tr>';
		echo '<tr><th scope="row"><label for="mhc_cpn_min">حداقل مبلغ دوره</label></th><td><input name="min_price" id="mhc_cpn_min" type="number" min="0" step="1000" class="regular-text mns-num" value="' . esc_attr( $num( $v( 'min_price' ) ) ) . '" /> <span class="description">تومان</span></td></tr>';
		echo '</tbody></table><p class="description mns-set-block__hint">مبلغ دوره الان ' . esc_html( MNS_Format::toman( (int) MHC_Settings::get( 'price' ) ) ) . ' است. اگر بعد از تخفیف کمتر از ' . esc_html( MNS_Format::toman( MHC_Payments::MIN_ONLINE ) ) . ' بماند، همین مقدار پرداخت می‌شود؛ تخفیف کامل دوره را بدون درگاه فعال می‌کند.</p></div>';

		echo '<div class="mns-set-block"><h3 class="mns-set-block__title">۳. محدودیت‌ها</h3><table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="mhc_cpn_from">شروع اعتبار</label></th><td><input name="starts_on" id="mhc_cpn_from" type="text" class="mns-date-input mhc-cpn__date" dir="ltr" autocomplete="off" placeholder="۱۴۰۵/۰۱/۰۱" value="' . esc_attr( $date( $v( 'starts_on' ) ) ) . '" /></td></tr>';
		echo '<tr><th scope="row"><label for="mhc_cpn_to">پایان اعتبار</label></th><td><input name="ends_on" id="mhc_cpn_to" type="text" class="mns-date-input mhc-cpn__date" dir="ltr" autocomplete="off" placeholder="۱۴۰۵/۰۱/۳۱" value="' . esc_attr( $date( $v( 'ends_on' ) ) ) . '" /><p class="description">تا پایان همین روز معتبر است.</p></td></tr>';
		echo '<tr><th scope="row"><label for="mhc_cpn_limit">کل دفعات استفاده</label></th><td><input name="usage_limit" id="mhc_cpn_limit" type="number" min="0" class="small-text mns-num" value="' . esc_attr( $num( $v( 'usage_limit' ) ) ) . '" /> <span class="description">بار</span></td></tr>';
		echo '<tr><th scope="row"><label for="mhc_cpn_per">برای هر نفر</label></th><td><input name="per_user_limit" id="mhc_cpn_per" type="number" min="0" class="small-text mns-num" value="' . esc_attr( $num( $v( 'per_user_limit', 1 ) ) ) . '" /> <span class="description">بار</span></td></tr>';
		echo '<tr><th scope="row">کاربران</th><td><fieldset>';
		echo '<label><input type="checkbox" name="first_course_only" value="1" ' . checked( 1, (int) $v( 'first_course_only', 0 ), false ) . ' /> فقط برای اولین دوره‌ی بیمار</label><br />';
		echo '<label><input type="checkbox" name="recipients_only" value="1" ' . checked( 1, (int) $v( 'recipients_only', 0 ), false ) . ' /> فقط کسانی که کد را پیامک گرفته‌اند</label>';
		echo '<p class="description">با گزینه‌ی دوم، کد برای بقیه کار نمی‌کند حتی اگر آن را داشته باشند.</p></fieldset></td></tr>';
		echo '</tbody></table></div></section>';
		submit_button( $c ? 'ذخیره‌ی کد تخفیف' : 'ساخت کد تخفیف' );
		echo '</form>';

		if ( $c ) {
			self::render_uses( $c );
		}
	}

	private static function render_uses( array $c ): void {
		$uses = MHC_Coupons::uses( (int) $c['id'] );
		echo '<section class="mns-set-card"><div class="mhc-cpn__head"><h2 class="title">استفاده‌ها</h2><a class="button" href="' . esc_url( self::url( array( 'send' => (int) $c['id'] ) ) ) . '">ارسال پیامک این کد</a></div>';
		if ( ! $uses ) {
			echo '<p class="mns-empty">هنوز کسی با این کد پرداخت نکرده.</p></section>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>بیمار</th><th>دوره</th><th>مبلغ دوره</th><th>تخفیف</th><th>تاریخ</th></tr></thead><tbody>';
		foreach ( $uses as $u ) {
			$user = get_userdata( (int) $u['user_id'] );
			$name = $user ? trim( $user->first_name . ' ' . $user->last_name ) : '';
			echo '<tr><td>' . esc_html( '' !== $name ? $name : ( $user ? $user->display_name : '—' ) ) . '</td>';
			echo '<td><a href="' . esc_url( admin_url( 'admin.php?page=' . MHC_Admin_Menu::SLUG_COURSES . '&course=' . (int) $u['course_id'] ) ) . '">' . esc_html( self::fa( (string) ( $u['number'] ?: $u['course_id'] ) ) ) . '</a></td>';
			echo '<td>' . esc_html( MNS_Format::toman( (int) $u['list_price'] ) ) . '</td><td>' . esc_html( MNS_Format::toman( (int) $u['discount'] ) ) . '</td>';
			echo '<td>' . esc_html( MHC_Admin_UI::jdate( (string) $u['used_at'], true ) ) . '</td></tr>';
		}
		echo '</tbody></table></section>';
	}

	private static function render_send( array $c ): void {
		$people = MHC_Coupons::audience();
		$sent   = MHC_Coupons::sent_map( (int) $c['id'] );
		$state  = MHC_Coupons::state( $c );
		$cfg    = MHC_Sms::config( 'patient_coupon' );
		$live   = 'live' === (string) MHC_Settings::get( 'sms_mode' );
		$sample = strtr(
			(string) $cfg['text'],
			array(
				'{name}'     => 'مریم احمدی',
				'{code}'     => (string) $c['code'],
				'{discount}' => MHC_Coupons::value_text( $c ),
				'{expires}'  => ! empty( $c['ends_on'] ) ? 'اعتبار تا ' . MHC_Coupons::jdate( (string) $c['ends_on'] ) . '.' : '',
			)
		);

		echo '<p class="mhc-cpn__back"><a href="' . esc_url( self::url() ) . '">→ همه‌ی کدهای تخفیف</a></p>';
		echo '<section class="mns-set-card mhc-cpn"><h2 class="title">ارسال پیامک کد <bdi dir="ltr">' . esc_html( (string) $c['code'] ) . '</bdi></h2>';
		echo '<p class="mns-set-card__lead">' . esc_html( MHC_Coupons::value_text( $c ) . ' تخفیف — ' . self::range_text( $c ) . ' — وضعیت: ' . $state ) . '</p>';
		if ( 'فعال' !== $state ) {
			echo '<div class="notice notice-warning inline"><p>این کد الان قابل استفاده نیست (' . esc_html( $state ) . ').</p></div>';
		}
		if ( empty( $cfg['enabled'] ) ) {
			echo '<div class="notice notice-error inline"><p>پیامک «کد تخفیف» در تب پیامک‌ها خاموش است؛ چیزی ارسال نمی‌شود.</p></div>';
		} elseif ( ! $live ) {
			echo '<div class="notice notice-warning inline"><p>پیامک‌ها روی «فقط لاگ» است؛ پیامک واقعی نمی‌رود.</p></div>';
		}
		echo '<div class="mhc-cpn__preview"><strong>متن پیامک</strong> <a href="' . esc_url( add_query_arg( array( 'page' => MHC_Admin_Menu::SLUG_SETTINGS, 'tab' => 'sms' ), admin_url( 'admin.php' ) ) ) . '">(ویرایش در تب پیامک‌ها)</a><p>' . nl2br( esc_html( $sample ) ) . '</p></div>';

		if ( ! $people ) {
			echo '<p class="mns-empty">هنوز بیماری در باشگاه ثبت نشده.</p></section>';
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-mhc-cpn-send>';
		wp_nonce_field( self::NONCE );
		echo '<input type="hidden" name="action" value="mhc_coupon_send" /><input type="hidden" name="coupon_id" value="' . esc_attr( (string) $c['id'] ) . '" /><input type="hidden" name="user_ids" value="" data-mhc-cpn-ids />';
		echo '<div class="mhc-cpn__filters"><input type="search" class="regular-text" placeholder="جست‌وجوی نام یا موبایل" aria-label="جست‌وجو" data-mhc-cpn-q />';
		echo '<select aria-label="گروه" data-mhc-cpn-group><option value="">همه‌ی بیماران</option><option value="pending">منتظر پرداخت</option><option value="paid">دوره خریده</option><option value="nopaid">هنوز دوره نخریده</option><option value="notsent">این کد را نگرفته</option></select>';
		echo '<span class="mns-muted" data-mhc-cpn-count></span></div>';
		echo '<table class="widefat striped mhc-cpn__people"><thead><tr><td class="check-column"><input type="checkbox" aria-label="انتخاب همه‌ی ردیف‌های نمایش‌داده‌شده" data-mhc-cpn-all /></td><th>نام</th><th>موبایل</th><th>دوره‌ها</th><th>این کد</th></tr></thead><tbody>';
		foreach ( $people as $p ) {
			$uid    = (int) $p['user_id'];
			$has    = '' !== $p['phone'];
			$status = array();
			if ( $p['paid'] > 0 ) {
				$status[] = self::fa( $p['paid'] ) . ' پرداخت‌شده';
			}
			if ( $p['pending'] > 0 ) {
				$status[] = self::fa( $p['pending'] ) . ' منتظر پرداخت';
			}
			$group = trim( ( $p['paid'] > 0 ? 'paid' : 'nopaid' ) . ( $p['pending'] > 0 ? ' pending' : '' ) . ( isset( $sent[ $uid ] ) ? '' : ' notsent' ) );
			echo '<tr data-mhc-cpn-row data-g="' . esc_attr( $group ) . '" data-s="' . esc_attr( mb_strtolower( $p['name'] ) . ' ' . $p['phone'] . ' ' . ( class_exists( 'MNS_Format', false ) ? MNS_Format::digits( $p['phone'] ) : '' ) ) . '">';
			echo '<th scope="row" class="check-column"><input type="checkbox" value="' . esc_attr( (string) $uid ) . '"' . ( $has ? '' : ' disabled' ) . ' aria-label="' . esc_attr( $p['name'] ) . '" data-mhc-cpn-pick /></th>';
			echo '<td>' . esc_html( $p['name'] ) . '</td>';
			echo '<td dir="ltr" class="mhc-cpn__phone">' . ( $has ? esc_html( MNS_Format::digits( $p['phone'] ) ) : '<span class="mns-muted">بدون شماره</span>' ) . '</td>';
			echo '<td>' . esc_html( $status ? implode( '، ', $status ) : '—' ) . '</td>';
			echo '<td>' . ( isset( $sent[ $uid ] ) ? esc_html( 'ارسال‌شده ' . MHC_Admin_UI::jdate( $sent[ $uid ], false ) ) : '<span class="mns-muted">—</span>' ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="submit"><button type="submit" class="button button-primary" disabled data-mhc-cpn-submit>ارسال پیامک</button></p></form></section>';
	}
}
