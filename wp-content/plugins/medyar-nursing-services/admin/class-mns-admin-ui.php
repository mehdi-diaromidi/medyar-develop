<?php
/**
 * Shared admin UI helpers (ARP-standard shell + ops labels).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Admin_Ui {

	/** Notice key => [type, message]. */
	private const NOTICES = array(
		'saved'              => array( 'success', 'تغییرات ذخیره شد.' ),
		'assigned'           => array( 'success', 'پرستار تخصیص داده شد.' ),
		'cancelled'          => array( 'success', 'سفارش لغو شد.' ),
		'created'            => array( 'success', 'سفارش ثبت شد.' ),
		'approved'           => array( 'success', 'پرستار تأیید شد.' ),
		'rejected'           => array( 'success', 'درخواست رد شد.' ),
		'suspended'          => array( 'success', 'پرستار تعلیق شد.' ),
		'reinstated'         => array( 'success', 'تعلیق برداشته شد.' ),
		'missing_fields'     => array( 'error', 'فیلدهای ضروری را کامل کنید.' ),
		'not_found'          => array( 'error', 'مورد یافت نشد.' ),
		'forbidden'          => array( 'error', 'دسترسی ندارید.' ),
		'bad_state'          => array( 'error', 'این عملیات در وضعیت فعلی مجاز نیست.' ),
		'error'              => array( 'error', 'خطایی رخ داد. دوباره تلاش کنید.' ),
		'migrated'           => array( 'success', 'مهاجرت انجام شد.' ),
		'reset_done'         => array( 'success', 'بازنشانی انجام شد.' ),
		'wallet_unavailable' => array( 'error', 'افزونه کیف پول فعال نیست.' ),
		'invoice_issued'     => array( 'success', 'فاکتور صادر شد.' ),
		'payment_recorded'   => array( 'success', 'پرداخت ثبت شد.' ),
		'pay_sms_sent'       => array( 'success', 'پیامک پیوند پرداخت در صف ارسال قرار گرفت.' ),
		'started'            => array( 'success', 'خدمت شروع شد.' ),
		'ended'              => array( 'success', 'خدمت پایان یافت.' ),
		'step_unlocked'      => array( 'success', 'مرحله باز شد.' ),
		'bulk_updated'       => array( 'success', '%d مورد به‌روزرسانی شد.' ),
		'digest_sent'        => array( 'success', 'خلاصهٔ هشدار برای ادمین‌ها ارسال شد.' ),
		'digest_empty'       => array( 'success', 'ارسال آزمایشی انجام شد (ممکن است گیرنده/محتوا خالی باشد).' ),
		'trashed'            => array( 'success', 'به زباله‌دان منتقل شد.' ),
		'restored'           => array( 'success', 'از زباله‌دان بازیابی شد.' ),
		'purged'             => array( 'success', 'حذف دائمی انجام شد.' ),
	);

	/** @var array<string,array{0:string,1:string}> */
	private const STATUS_MAP = array(
		'submitted'     => array( 'ثبت‌شده', '#0EA5E9' ),
		'assigned'      => array( 'تخصیص پرستار', '#0272B1' ),
		'in_progress'   => array( 'در حال انجام', '#CA8A04' ),
		'service_ended' => array( 'پایان خدمت', '#0F766E' ),
		'needs_review'  => array( 'نیازمند بررسی', '#EA580C' ),
		'completed'     => array( 'تکمیل‌شده', '#16A34A' ),
		'cancelled'     => array( 'لغوشده', '#E11D48' ),
		'invoiced'      => array( 'فاکتور شده', '#7C3AED' ),
		'paid'          => array( 'پرداخت‌شده', '#059669' ),
		'pending'       => array( 'در انتظار', '#0EA5E9' ),
		'approved'      => array( 'تأییدشده', '#16A34A' ),
		'rejected'      => array( 'ردشده', '#E11D48' ),
		'suspended'     => array( 'تعلیق', '#EA580C' ),
		'unpaid'        => array( 'پرداخت‌نشده', '#EA580C' ),
	);

	/** Fallback only when settings slots are unavailable. */
	private const SLOT_LABELS = array(
		'0-4'   => '۰ تا ۴',
		'4-8'   => '۴ تا ۸',
		'8-12'  => '۸ تا ۱۲',
		'12-16' => '۱۲ تا ۱۶',
		'16-20' => '۱۶ تا ۲۰',
		'20-24' => '۲۰ تا ۲۴',
	);

	private const GENDER_LABELS = array(
		'female' => 'زن',
		'male'   => 'مرد',
		'any'    => 'فرقی ندارد',
	);

	private const SOURCE_LABELS = array(
		'site'  => 'سایت',
		'phone' => 'تلفنی',
		'admin' => 'ادمین',
		'demo'  => 'نمایشی (تست)',
	);

	private const PAY_METHOD_LABELS = array(
		'cash'     => 'نقدی',
		'card'     => 'کارت‌به‌کارت',
		'zarinpal' => 'زرین‌پال',
		'wallet'   => 'کیف پول',
		'split'    => 'کیف پول و زرین‌پال',
	);

	/** @var array<string,array<string,string>> */
	private const LABEL_MAP = array(
		'order_action'  => array(
			'create'       => 'ثبت سفارش',
			'assign'       => 'تخصیص پرستار',
			'reassign'     => 'تغییر پرستار',
			'cancel'       => 'لغو',
			'cancel_admin' => 'لغو توسط ادمین',
			'start'        => 'شروع خدمت',
			'end'          => 'پایان خدمت',
			'needs_review' => 'نیازمند بررسی',
			'complete'     => 'تکمیل',
			'invoice'      => 'صدور فاکتور',
			'pay'          => 'ثبت پرداخت',
			'note'         => 'یادداشت',
			'unlock'       => 'باز کردن مرحله',
			'edit'         => 'ویرایش',
		),
		'order_status'  => array(
			'submitted'     => 'ثبت‌شده',
			'assigned'      => 'تخصیص پرستار',
			'in_progress'   => 'در حال انجام',
			'service_ended' => 'پایان خدمت',
			'needs_review'  => 'نیازمند بررسی',
			'completed'     => 'تکمیل‌شده',
			'cancelled'     => 'لغوشده',
			'invoiced'      => 'فاکتور شده',
			'paid'          => 'پرداخت‌شده',
		),
		'essential_key' => array(
			'serum_type'   => 'نوع سرم',
			'drug_name'    => 'نام دارو',
			'dose'         => 'دوز',
			'rx_later'     => 'نسخه بعداً ارسال می‌شود',
			'notes'        => 'توضیحات',
			'allergy'      => 'حساسیت دارویی',
			'allergy_name' => 'نام دارو/حساسیت',
			'vein_access'  => 'وضعیت رگ‌گیری',
			'rx_file_id'   => 'تصویر نسخه',
		),
		'essential_value' => array(
			'no'      => 'ندارد',
			'yes'     => 'دارد',
			'unknown' => 'نمی‌دانم',
			'normal'  => 'معمولی',
			'hard'    => 'دشوار',
			'1'       => 'بله',
			'0'       => 'خیر',
		),
		'gender'        => array(
			'female' => 'زن',
			'male'   => 'مرد',
			'any'    => 'فرقی ندارد',
		),
		'source'        => array(
			'site'  => 'سایت',
			'phone' => 'تلفنی',
			'admin' => 'ادمین',
			'demo'  => 'نمایشی (تست)',
		),
		'pay_method'    => array(
			'cash'     => 'نقدی',
			'card'     => 'کارت‌به‌کارت',
			'zarinpal' => 'زرین‌پال',
			'wallet'   => 'کیف پول',
			'split'    => 'کیف پول و زرین‌پال',
			'manual'   => 'دستی',
		),
		'step'          => array(
			'checklist' => 'چک‌لیست',
			'drug'      => 'دارو',
			'report'    => 'گزارش',
		),
		'audit_action'  => array(
			'service_save'              => 'ذخیره خدمت',
			'service_create'            => 'ساخت خدمت',
			'service_toggle'            => 'تغییر وضعیت خدمت',
			'service_sort'              => 'مرتب‌سازی خدمت',
			'service_checklist_confirm' => 'تأیید چک‌لیست',
			'category_rename'           => 'تغییر نام دسته',
			'category_deactivate'       => 'غیرفعال‌کردن دسته',
			'settings_save'             => 'ذخیره تنظیمات',
			'assign'                    => 'تخصیص',
			'reassign'                  => 'تغییر پرستار',
			'cancel'                    => 'لغو',
			'invoice'                   => 'صدور فاکتور',
			'pay'                       => 'ثبت پرداخت',
			'note'                      => 'یادداشت',
			'approve'                   => 'تأیید',
			'reject'                    => 'رد',
			'suspend'                   => 'تعلیق',
			'edit'                      => 'ویرایش',
			'view'                      => 'مشاهده',
			'export'                    => 'خروجی گرفتن',
			'unlock'                    => 'باز کردن مرحله',
			'reinstate'                 => 'رفع تعلیق',
			'trash'                     => 'انتقال به زباله‌دان',
			'restore'                   => 'بازیابی از زباله‌دان',
			'purge'                     => 'حذف دائمی',
		),
		'audit_entity'  => array(
			'order'             => 'سفارش',
			'nurse'             => 'پرستار',
			'service'           => 'خدمت',
			'invoice'           => 'فاکتور',
			'setting'           => 'تنظیمات',
			'service_category'  => 'دسته خدمت',
			'patient'           => 'بیمار',
			'account'           => 'حساب بیمار',
			'survey'            => 'نظرسنجی',
			'recurring'         => 'برنامه تکراری',
			'file'              => 'فایل',
		),
		'field'         => array(
			'active'               => 'فعال',
			'name'                 => 'نام',
			'amount'               => 'مبلغ',
			'status'               => 'وضعیت',
			'method'               => 'روش',
			'tracking'             => 'پیگیری',
			'code'                 => 'کد پیگیری',
			'nurse_share'          => 'سهم پرستار',
			'checklist_draft'      => 'چک‌لیست پیش‌نویس',
			'price_from'           => 'قیمت از',
			'price_to'             => 'قیمت تا',
			'category_label'       => 'برچسب دسته',
			'sort'                 => 'ترتیب',
			'requires_rx'          => 'نیاز به نسخه',
			'manual_assign'        => 'تخصیص دستی',
			'changed'              => 'کلیدهای تغییرکرده',
			'saved'                => 'ذخیره‌شده',
			'skipped'              => 'ردشده',
			'detail'               => 'جزئیات',
			'snapshot_keys'        => 'کلیدهای قبلی',
			'n'                    => 'تعداد',
			'label'                => 'برچسب',
			'order'                => 'ترتیب شناسه‌ها',
			'invoice_id'           => 'شناسه فاکتور',
			'nurse_user_id'        => 'پرستار',
			'account_user_id'      => 'حساب مشتری',
			'patient_id'           => 'بیمار',
			'order_id'             => 'سفارش',
			'force'                => 'تخصیص اجباری',
			'force_reason'         => 'دلیل اجبار',
			'source'               => 'منبع',
			'reason'               => 'دلیل',
			'note'                 => 'یادداشت',
			'phone'                => 'موبایل',
			'service_id'           => 'خدمت',
			'service_date'         => 'تاریخ خدمت',
			'slot_id'              => 'بازه زمانی',
			'screen'               => 'نما',
		),
		'value'         => array(
			'phone'    => 'تلفنی',
			'cash'     => 'نقدی',
			'card'     => 'کارت‌به‌کارت',
			'zarinpal' => 'زرین‌پال',
			'wallet'   => 'کیف پول',
			'split'    => 'کیف پول و زرین‌پال',
			'site'     => 'سایت',
			'admin'    => 'ادمین',
			'demo'     => 'نمایشی',
			'true'     => 'بله',
			'false'    => 'خیر',
			'1'        => 'بله',
			'0'        => 'خیر',
		),
		'step_state'    => array(
			'locked'    => 'قفل',
			'open'      => 'باز',
			'done'      => 'انجام‌شده',
			'skipped'   => 'ردشده',
			'pending'   => 'در انتظار',
			'completed' => 'تکمیل‌شده',
			'none'      => 'ندارد',
		),
		'attempt_status' => array(
			'pending'   => 'در انتظار',
			'paid'      => 'موفق',
			'failed'    => 'ناموفق',
			'cancelled' => 'لغوشده',
		),
		'cancel_fault'  => array(
			'patient' => 'بیمار',
			'nurse'   => 'پرستار',
			'system'  => 'سیستم / پشتیبانی',
			'other'   => 'سایر',
		),
	);

	/** @var array<string,string>|null */
	private static $old_input = null;

	/**
	 * @param array<string,scalar> $args Query args.
	 */
	public static function url( string $page, array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * @param array<string,scalar> $args Extra query args.
	 */
	public static function redirect( string $page, string $notice, array $args = array() ): void {
		if ( self::is_ajax_form() ) {
			$msg = isset( self::NOTICES[ $notice ] ) ? self::NOTICES[ $notice ][1] : 'انجام شد.';
			if ( false !== strpos( $msg, '%d' ) ) {
				$msg = sprintf( $msg, isset( $args['mns_count'] ) ? (int) $args['mns_count'] : 0 );
			}
			wp_send_json_success( array( 'message' => class_exists( 'MNS_Format', true ) ? MNS_Format::digits( $msg ) : $msg ) );
		}
		wp_safe_redirect( self::url( $page, array_merge( $args, array( 'mns_notice' => $notice ) ) ) );
		exit;
	}

	/**
	 * Inline error + preserve POST input via user transient (no wp_die).
	 *
	 * @param array<string,scalar>     $args      Extra redirect query args.
	 * @param array<string,mixed>|null $old_input Posted values to restore.
	 */
	public static function fail( string $page, string $message, array $args = array(), $old_input = null ): void {
		if ( self::is_ajax_form() ) {
			wp_send_json_error( array( 'message' => sanitize_text_field( $message ) ), 400 );
		}
		$uid = get_current_user_id();
		set_transient(
			'mns_admin_fail_' . $uid,
			array(
				'message' => sanitize_text_field( $message ),
				'input'   => is_array( $old_input ) ? self::sanitize_old_input( $old_input ) : array(),
			),
			300
		);
		wp_safe_redirect( self::url( $page, array_merge( $args, array( 'mns_fail' => 1 ) ) ) );
		exit;
	}

	/**
	 * A form marked data-mns-ajax (admin.js) posts to the same admin-post handler with this header;
	 * redirect()/fail() then answer with JSON instead of a full page reload. No extra server work.
	 */
	public static function is_ajax_form(): bool {
		return ! empty( $_SERVER['HTTP_X_MNS_AJAX'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	}

	/**
	 * @param array<string,mixed> $input Raw.
	 * @return array<string,string>
	 */
	private static function sanitize_old_input( array $input ): array {
		$out = array();
		foreach ( $input as $k => $v ) {
			$key = sanitize_key( (string) $k );
			if ( '' === $key ) {
				continue;
			}
			if ( is_array( $v ) ) {
				$out[ $key ] = wp_json_encode( $v );
			} else {
				$out[ $key ] = sanitize_text_field( (string) $v );
			}
		}
		return $out;
	}

	/**
	 * Previously posted value after fail(), else default.
	 *
	 * @param mixed $default Default.
	 * @return mixed
	 */
	public static function old( string $name, $default = '' ) {
		self::ensure_old_loaded();
		$key = sanitize_key( $name );
		if ( is_array( self::$old_input ) && array_key_exists( $key, self::$old_input ) ) {
			return self::$old_input[ $key ];
		}
		return $default;
	}

	private static function ensure_old_loaded(): void {
		if ( null !== self::$old_input ) {
			return;
		}
		self::$old_input = array();
		$flash           = get_transient( 'mns_admin_fail_' . get_current_user_id() );
		if ( is_array( $flash ) && isset( $flash['input'] ) && is_array( $flash['input'] ) ) {
			self::$old_input = $flash['input'];
		}
	}

	public static function notices(): void {
		echo '<div class="mns-notices" aria-live="polite">';

		$uid   = get_current_user_id();
		$flash = get_transient( 'mns_admin_fail_' . $uid );
		if ( is_array( $flash ) ) {
			delete_transient( 'mns_admin_fail_' . $uid );
			self::$old_input = isset( $flash['input'] ) && is_array( $flash['input'] ) ? $flash['input'] : array();
			$msg             = isset( $flash['message'] ) ? (string) $flash['message'] : '';
			if ( '' !== $msg ) {
				printf(
					'<div class="notice notice-error inline is-dismissible"><p>%s</p></div>',
					esc_html( class_exists( 'MNS_Format', true ) ? MNS_Format::digits( $msg ) : $msg )
				);
			}
		}

		$key = isset( $_GET['mns_notice'] ) ? sanitize_key( wp_unslash( $_GET['mns_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( self::NOTICES[ $key ] ) ) {
			list( $type, $message ) = self::NOTICES[ $key ];
			if ( false !== strpos( $message, '%d' ) ) {
				$message = sprintf( $message, isset( $_GET['mns_count'] ) ? absint( $_GET['mns_count'] ) : 0 ); // phpcs:ignore WordPress.Security.NonceVerification
			}
			printf(
				'<div class="notice notice-%1$s inline is-dismissible"><p>%2$s</p></div>',
				esc_attr( $type ),
				esc_html( class_exists( 'MNS_Format', true ) ? MNS_Format::digits( $message ) : $message )
			);
		}

		self::maybe_foreign_notices_toggle();
		echo '</div>';
	}

	/**
	 * On mns-* screens strip third-party admin_notices unless ?mns_show_notices=1.
	 */
	public static function boot_notice_guard(): void {
		add_action( 'current_screen', array( __CLASS__, 'strip_foreign_notices' ), 1 );
	}

	public static function strip_foreign_notices(): void {
		if ( ! is_admin() ) {
			return;
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $page || 0 !== strpos( $page, 'mns-' ) ) {
			return;
		}
		if ( ! empty( $_GET['mns_show_notices'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
		// UI polish: the hint used to print above the page title (admin_notices runs before .wrap); footer() prints it now.
		self::$notices_stripped = true;
	}

	/** @var bool Foreign notices were stripped on this request. */
	private static $notices_stripped = false;

	public static function render_suppressed_notices_hint(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $page || ! self::$notices_stripped ) {
			return;
		}
		$args = array( 'mns_show_notices' => 1 );
		foreach ( array( 'action', 'id', 'tab', 'status', 's' ) as $k ) {
			if ( isset( $_GET[ $k ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$args[ $k ] = sanitize_text_field( wp_unslash( (string) $_GET[ $k ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			}
		}
		printf(
			'<p class="mns-sys-notices-toggle"><a href="%s">%s</a></p>',
			esc_url( self::url( $page, $args ) ),
			esc_html__( 'نمایش اعلان‌های سیستم', 'medyar-nursing-services' )
		);
	}

	private static function maybe_foreign_notices_toggle(): void {
		// Hint is printed via admin_notices when stripped; nothing extra here.
	}

	/**
	 * Central label dictionary — never echo raw keys to operators.
	 */
	public static function label( string $group, string $key ): string {
		$group = sanitize_key( $group );
		$key   = (string) $key;
		if ( isset( self::LABEL_MAP[ $group ][ $key ] ) ) {
			return self::LABEL_MAP[ $group ][ $key ];
		}
		if ( 'order_status' === $group ) {
			return self::status_label( $key );
		}
		if ( 'gender' === $group ) {
			return self::gender_label( $key );
		}
		if ( 'source' === $group ) {
			return self::source_label( $key );
		}
		if ( 'pay_method' === $group ) {
			return self::pay_method_label( $key );
		}
		if ( 'order_action' === $group && isset( self::LABEL_MAP['audit_action'][ $key ] ) ) {
			return self::LABEL_MAP['audit_action'][ $key ];
		}
		if ( '' === $key ) {
			return '—';
		}
		// Cross-lookup common maps before fallback (Q-15: never show bare "—").
		foreach ( array( 'audit_action', 'audit_entity', 'field', 'order_action', 'essential_key' ) as $g ) {
			if ( $g !== $group && isset( self::LABEL_MAP[ $g ][ $key ] ) ) {
				return self::LABEL_MAP[ $g ][ $key ];
			}
		}
		if ( class_exists( 'MNS_Log', true ) ) {
			MNS_Log::info( 'admin_label_unknown', array( 'group' => $group, 'key' => $key ) );
		}
		return self::humanize_key( $key );
	}

	/**
	 * Neutral Persian-ish fallback for unknown technical keys (Q-15).
	 */
	public static function humanize_key( string $key ): string {
		$key = trim( $key );
		if ( '' === $key ) {
			return '—';
		}
		$pretty = str_replace( array( '_', '-' ), ' ', $key );
		return $pretty;
	}

	/**
	 * @param array<string,string> $tabs slug => label.
	 */
	public static function tabs( string $page, array $tabs, string $current ): void {
		echo '<nav class="nav-tab-wrapper wp-clearfix mns-tabs" aria-label="' . esc_attr__( 'منوی فرعی', 'medyar-nursing-services' ) . '">';
		foreach ( $tabs as $slug => $label ) {
			printf(
				'<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>',
				esc_url( self::url( $page, array( 'tab' => $slug ) ) ),
				$slug === $current ? ' nav-tab-active' : '',
				$slug === $current ? ' aria-current="page"' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';
	}

	/**
	 * @param array<string,string> $tabs slug => label.
	 */
	public static function current_tab( array $tabs ): string {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		return isset( $tabs[ $tab ] ) ? $tab : (string) array_key_first( $tabs );
	}

	public static function badge( string $label, string $color = '#64748B' ): string {
		return sprintf(
			'<span class="mns-badge" style="--mns-c:%1$s">%2$s</span>',
			esc_attr( $color ),
			esc_html( $label )
		);
	}

	public static function status_label( string $status ): string {
		return self::STATUS_MAP[ $status ][0] ?? ( $status ? $status : '—' );
	}

	public static function status_color( string $status ): string {
		return self::STATUS_MAP[ $status ][1] ?? '#64748B';
	}

	public static function status_badge( string $status ): string {
		return self::badge( self::status_label( $status ), self::status_color( $status ) );
	}

	/**
	 * @return array<string,string>
	 */
	public static function status_options( bool $with_empty = true ): array {
		$out = $with_empty ? array( '' => 'همه وضعیت‌ها' ) : array();
		foreach ( array( 'submitted', 'assigned', 'in_progress', 'service_ended', 'needs_review', 'completed', 'cancelled', 'invoiced', 'paid' ) as $k ) {
			$out[ $k ] = self::status_label( $k );
		}
		return $out;
	}

	/**
	 * @return array<string,string>
	 */
	public static function nurse_status_options( bool $with_empty = true ): array {
		$out = $with_empty ? array( '' => 'همه وضعیت‌ها' ) : array();
		foreach ( array( 'pending', 'approved', 'rejected', 'suspended' ) as $k ) {
			$out[ $k ] = self::status_label( $k );
		}
		return $out;
	}

	public static function slot_label( string $slot ): string {
		$opts = self::slot_options();
		if ( isset( $opts[ $slot ] ) ) {
			return $opts[ $slot ];
		}
		return self::SLOT_LABELS[ $slot ] ?? ( $slot ? '—' : '—' );
	}

	/**
	 * Open slots from settings (id => human label like «۴ تا ۸»).
	 *
	 * @return array<string,string>
	 */
	public static function slot_options(): array {
		$out = array();
		if ( class_exists( 'MNS_Settings', true ) ) {
			$slots = MNS_Settings::get( 'slots' );
			if ( is_array( $slots ) ) {
				foreach ( $slots as $row ) {
					if ( ! is_array( $row ) ) {
						continue;
					}
					$id = isset( $row['id'] ) ? (string) $row['id'] : '';
					if ( '' === $id ) {
						continue;
					}
					if ( ! empty( $row['closed'] ) ) {
						continue;
					}
					$start = isset( $row['start_hour'] ) ? (int) $row['start_hour'] : 0;
					$end   = isset( $row['end_hour'] ) ? (int) $row['end_hour'] : 0;
					$out[ $id ] = self::fa_n( $start ) . ' تا ' . self::fa_n( $end );
				}
			}
		}
		return $out ? $out : self::SLOT_LABELS;
	}

	public static function gender_label( string $g ): string {
		return self::GENDER_LABELS[ $g ] ?? ( $g ? '—' : '—' );
	}

	public static function source_label( string $s ): string {
		if ( isset( self::LABEL_MAP['source'][ $s ] ) ) {
			return self::LABEL_MAP['source'][ $s ];
		}
		if ( '' !== $s && class_exists( 'MNS_Log', true ) ) {
			MNS_Log::info( 'admin_source_unknown', array( 'source' => $s ) );
		}
		return '—';
	}

	public static function pay_method_label( string $m ): string {
		return self::PAY_METHOD_LABELS[ $m ] ?? ( $m ? '—' : '—' );
	}

	public static function province_name( string $code ): string {
		if ( ! class_exists( 'MNS_Locations', true ) ) {
			return $code ? '—' : '—';
		}
		$p = MNS_Locations::province( $code );
		return $p ? (string) $p['name'] : ( $code ? '—' : '—' );
	}

	public static function area_label( string $prov, $city, $district = 0 ): string {
		$prov = strtoupper( (string) $prov );
		$city_id = is_numeric( $city ) ? (int) $city : 0;
		$city_name = '';
		if ( class_exists( 'MNS_Locations', true ) ) {
			if ( $city_id > 0 ) {
				$city_name = MNS_Locations::city_name( $prov, $city_id );
			} elseif ( is_string( $city ) && '' !== $city ) {
				$city_name = $city;
			}
		}
		$pname = self::province_name( $prov );
		$parts = array();
		if ( '—' !== $pname && '' !== $pname ) {
			$parts[] = $pname;
		}
		if ( '' !== $city_name && '*' !== $city_name && $city_name !== $pname ) {
			$parts[] = $city_name;
		}
		$dist_no = (int) $district;
		if ( $dist_no > 0 ) {
			$dist_lab = '';
			if ( '' !== $city_name && class_exists( 'MNS_Locations', true ) ) {
				$dists = MNS_Locations::districts_for( $prov, $city_name );
				if ( is_array( $dists ) && isset( $dists[ $dist_no - 1 ] ) ) {
					$dist_lab = (string) $dists[ $dist_no - 1 ];
				}
			}
			if ( '' === $dist_lab ) {
				$dist_lab = 'منطقهٔ ' . ( class_exists( 'MNS_Format', true ) ? MNS_Format::digits( (string) $dist_no ) : (string) $dist_no );
			} elseif ( class_exists( 'MNS_Format', true ) ) {
				$dist_lab = MNS_Format::digits( $dist_lab );
			}
			$parts[] = $dist_lab;
		}
		return $parts ? implode( ' · ', $parts ) : '—';
	}

	/**
	 * Parse a UTC mysql datetime into site timezone (Tehran).
	 */
	public static function from_utc( string $mysql ): ?DateTimeImmutable {
		$mysql = trim( $mysql );
		if ( '' === $mysql || 0 === strpos( $mysql, '0000' ) ) {
			return null;
		}
		try {
			$utc = new DateTimeImmutable( $mysql, new DateTimeZone( 'UTC' ) );
			return $utc->setTimezone( wp_timezone() );
		} catch ( \Exception $e ) {
			return null;
		}
	}

	/**
	 * Local calendar day (service_date) — no timezone conversion.
	 */
	public static function service_day( ?string $ymd ): string {
		if ( ! $ymd || 0 === strpos( $ymd, '0000' ) ) {
			return '—';
		}
		$ymd = substr( $ymd, 0, 10 );
		if ( class_exists( 'MNS_Format', true ) ) {
			$out = MNS_Format::jdate_short( $ymd . ' 12:00:00' );
			return $out ? $out : '—';
		}
		return $ymd;
	}

	public static function jdate( ?string $mysql, bool $with_time = false ): string {
		return self::date( $mysql, $with_time );
	}

	public static function rel( string $mysql ): string {
		return self::ago( $mysql );
	}

	public static function money( $amount ): string {
		if ( null === $amount || '' === $amount ) {
			return '—';
		}
		$n   = (float) $amount;
		$fmt = number_format_i18n( $n, 0 );
		$fmt = class_exists( 'MNS_Format', true ) ? MNS_Format::digits( $fmt ) : $fmt;
		return $fmt . ' تومان';
	}

	/**
	 * Phone / national id / order code — Persian digits, never number_format.
	 */
	public static function phone( $raw ): string {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return '—';
		}
		// Never number_format — strip grouping commas / Persian separators first.
		$digits = preg_replace( '/\D+/', '', strtr( $raw, array( '٬' => '', ',' => '', ' ' => '' ) ) );
		if ( ! is_string( $digits ) || '' === $digits ) {
			return '—';
		}
		if ( class_exists( 'MNS_Format', true ) ) {
			if ( 11 === strlen( $digits ) ) {
				return MNS_Format::mobile( $digits );
			}
			return MNS_Format::digits( $digits );
		}
		return $digits;
	}

	/**
	 * Prefer real patient name over mns_* test logins.
	 */
	/**
	 * Who the order is for, as the admin should see it: the patient's name, else the account holder's name, else the
	 * full contact phone. Masked or generated names (with «*», or «mns_…») are skipped: the admin must be able to call.
	 */
	public static function patient_label( string $patient, string $account, string $phone ): string {
		foreach ( array( $patient, $account ) as $name ) {
			$name = trim( $name );
			if ( '' !== $name && false === strpos( $name, '*' ) && 0 !== strpos( $name, 'mns_' ) && ! preg_match( '/^[\d\s+()-]+$/', $name ) ) {
				return $name;
			}
		}
		$phone = trim( $phone );
		return '' !== $phone ? self::phone( $phone ) : '—';
	}

	public static function display_person_name( string $preferred, string $fallback = '' ): string {
		$preferred = trim( $preferred );
		$fallback  = trim( $fallback );
		if ( $preferred && 0 !== strpos( $preferred, 'mns_' ) ) {
			return $preferred;
		}
		if ( $fallback && 0 !== strpos( $fallback, 'mns_' ) ) {
			return $fallback;
		}
		return $preferred ? $preferred : ( $fallback ? $fallback : '—' );
	}

	/**
	 * Parse filter input (Gregorian Y-m-d or Jalali yyyy/mm/dd) to local service day Y-m-d.
	 */
	public static function parse_service_date_filter( string $raw ): string {
		$raw = trim( $raw );
		if ( '' === $raw ) {
			return '';
		}
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ) {
			return $raw;
		}
		$latin = strtr(
			$raw,
			array(
				'۰' => '0',
				'۱' => '1',
				'۲' => '2',
				'۳' => '3',
				'۴' => '4',
				'۵' => '5',
				'۶' => '6',
				'۷' => '7',
				'۸' => '8',
				'۹' => '9',
			)
		);
		if ( preg_match( '#^(\d{4})/(\d{1,2})/(\d{1,2})$#', $latin, $m ) ) {
			$jy = (int) $m[1];
			$jm = (int) $m[2];
			$jd = (int) $m[3];
			if ( $jy >= 1300 && $jy <= 1500 && $jm >= 1 && $jm <= 12 && $jd >= 1 && $jd <= 31 && class_exists( 'MNS_Format', true ) ) {
				$g = MNS_Format::j2g( $jy, $jm, $jd );
				return sprintf( '%04d-%02d-%02d', $g[0], $g[1], $g[2] );
			}
		}
		return '';
	}

	/**
	 * Jalali yyyy/mm/dd for filter display (from stored Y-m-d).
	 */
	public static function jalali_ymd_input( string $ymd ): string {
		$ymd = substr( trim( $ymd ), 0, 10 );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ymd ) || ! class_exists( 'MNS_Format', true ) ) {
			return $ymd;
		}
		$parts = explode( '-', $ymd );
		$j     = MNS_Format::g2j( (int) $parts[0], (int) $parts[1], (int) $parts[2] );
		$out   = sprintf( '%04d/%02d/%02d', $j[0], $j[1], $j[2] );
		return MNS_Format::digits( $out );
	}

	/**
	 * @param array<string,mixed>|null $service Service row.
	 */
	public static function essential_key_label( string $key, $service = null ): string {
		if ( 0 === strpos( $key, 'q_' ) && class_exists( 'MNS_Service_Questions', true ) ) {
			$q = MNS_Service_Questions::label_for( $key, $service );
			if ( '' === $q && class_exists( 'MNS_Services', true ) ) {
				foreach ( MNS_Services::list_active() as $other ) {
					$q = MNS_Service_Questions::label_for( $key, $other );
					if ( '' !== $q ) {
						break;
					}
				}
			}
			if ( '' !== $q ) {
				return $q;
			}
		}
		if ( is_array( $service ) && ! empty( $service['config']['order_fields'] ) && is_array( $service['config']['order_fields'] ) ) {
			$of = $service['config']['order_fields'];
			if ( isset( $of[ $key ] ) && is_array( $of[ $key ] ) && ! empty( $of[ $key ]['label'] ) ) {
				return (string) $of[ $key ]['label'];
			}
		}
		$lab = self::label( 'essential_key', $key );
		return '—' !== $lab ? $lab : $key;
	}

	/**
	 * @param array<string,mixed>|null $service Service row.
	 */
	public static function essential_value_display( string $key, $value, $service = null ): string {
		if ( 'rx_file_id' === $key ) {
			$fid = (int) $value;
			if ( $fid <= 0 ) {
				return '—';
			}
			$url = self::file_url( $fid );
			if ( '' === $url ) {
				return '—';
			}
			return '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">مشاهدهٔ نسخه</a>';
		}
		$sval = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( '' === $sval ) {
			return '—';
		}
		$mapped = self::label( 'essential_value', $sval );
		if ( '—' !== $mapped ) {
			return $mapped;
		}
		if ( is_array( $service ) && ! empty( $service['config']['order_fields'][ $key ] ) && is_array( $service['config']['order_fields'][ $key ] ) ) {
			foreach ( $service['config']['order_fields'][ $key ] as $opt ) {
				if ( is_array( $opt ) && isset( $opt['value'], $opt['label'] ) && (string) $opt['value'] === $sval ) {
					return (string) $opt['label'];
				}
			}
		}
		return class_exists( 'MNS_Format', true ) ? MNS_Format::digits( $sval ) : $sval;
	}

	/**
	 * Authenticated admin URL for a private MNS file (REST + wp_rest nonce for &lt;img&gt;).
	 */
	public static function file_url( int $file_id ): string {
		if ( $file_id <= 0 || ! class_exists( 'MNS_REST', true ) ) {
			return '';
		}
		return add_query_arg(
			'_wpnonce',
			wp_create_nonce( 'wp_rest' ),
			rest_url( MNS_REST::NS . '/files/' . $file_id )
		);
	}

	/**
	 * Whether a stored file row looks like a raster image (for inline preview).
	 *
	 * @param array<string,mixed>|null $row File row from MNS_Files::get().
	 */
	public static function file_is_image( $row ): bool {
		if ( ! is_array( $row ) ) {
			return false;
		}
		$mime = strtolower( (string) ( $row['mime'] ?? '' ) );
		if ( 0 === strpos( $mime, 'image/' ) ) {
			return true;
		}
		$path = (string) ( $row['path'] ?? $row['rel_path'] ?? '' );
		$ext  = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		return in_array( $ext, array( 'jpg', 'jpeg', 'png', 'webp', 'gif' ), true );
	}

	/**
	 * Iranian national ID checksum (null-safe).
	 *
	 * @param mixed $raw Digits.
	 */
	public static function national_id_valid( $raw ): bool {
		$digits = preg_replace( '/\D+/', '', (string) $raw );
		if ( ! is_string( $digits ) || 10 !== strlen( $digits ) ) {
			return false;
		}
		if ( ! preg_match( '/^\d{10}$/', $digits ) ) {
			return false;
		}
		if ( preg_match( '/^(\d)\1{9}$/', $digits ) ) {
			return false;
		}
		$sum = 0;
		for ( $i = 0; $i < 9; $i++ ) {
			$sum += (int) $digits[ $i ] * ( 10 - $i );
		}
		$r = $sum % 11;
		$check = $r < 2 ? $r : 11 - $r;
		return (int) $digits[9] === $check;
	}

	/**
	 * Display name for lists/headers.
	 * Prefer first+last from the nurse application; else display_name; login-like (mns_*) → phone / پرستار #id.
	 */
	public static function nurse_display_name( int $user_id, string $name = '' ): string {
		if ( $user_id > 0 ) {
			$pending = trim( get_user_meta( $user_id, 'mns_nurse_first_name', true ) . ' ' . get_user_meta( $user_id, 'mns_nurse_last_name', true ) );
			if ( '' !== $pending ) {
				return $pending;
			}
		}
		$u = $user_id > 0 ? get_userdata( $user_id ) : false;
		if ( $u ) {
			$full = trim( (string) $u->first_name . ' ' . (string) $u->last_name );
			if ( '' !== $full ) {
				return $full;
			}
			if ( '' === $name ) {
				$name = (string) $u->display_name;
			}
		}
		if ( '' === $name && $user_id > 0 ) {
			$name = self::user_name( $user_id );
		}
		$loginish = ( '' !== $name && 0 === strpos( $name, 'mns_' ) );
		if ( ! $loginish && $u && 0 === strpos( (string) $u->user_login, 'mns_' ) && ( $name === (string) $u->user_login || '' === $name ) ) {
			$loginish = true;
		}
		if ( $loginish && $user_id > 0 ) {
			$phone = self::user_phone( $user_id );
			if ( '' !== $phone ) {
				return self::phone( $phone );
			}
			return 'پرستار #' . $user_id;
		}
		return $name;
	}

	/**
	 * @return string Raw phone or ''.
	 */
	public static function user_phone( int $user_id ): string {
		if ( $user_id <= 0 ) {
			return '';
		}
		if ( class_exists( '\DrPlus\Utils\User', false ) && is_callable( array( '\DrPlus\Utils\User', 'get_phone' ) ) ) {
			$phone = (string) \DrPlus\Utils\User::get_phone( $user_id );
			if ( '' !== $phone ) {
				return $phone;
			}
		}
		foreach ( array( 'drplus_mobile', 'mobile', 'billing_phone' ) as $mk ) {
			$v = (string) get_user_meta( $user_id, $mk, true );
			if ( '' !== $v ) {
				return $v;
			}
		}
		return '';
	}

	/**
	 * @return array<string,string>
	 */
	public static function qualification_options(): array {
		return array(
			'diploma'   => 'دیپلم',
			'assoc'     => 'کاردانی',
			'associate' => 'کاردانی',
			'bsc'       => 'کارشناسی',
			'msc'       => 'کارشناسی ارشد',
			'phd'       => 'دکتری',
			'nurse'     => 'پرستار',
			'bs_nurse'  => 'کارشناس پرستاری',
			'ms_nurse'  => 'کارشناس ارشد پرستاری',
			'midwife'   => 'ماما',
			'aid'       => 'بهیار',
			'paramedic' => 'پیراپزشک',
			'other'     => 'سایر',
		);
	}

	/**
	 * @return array<string,string>
	 */
	public static function experience_options(): array {
		return array(
			'0-1'  => 'کمتر از ۱ سال',
			'1-3'  => '۱ تا ۳ سال',
			'3-5'  => '۳ تا ۵ سال',
			'5-10' => '۵ تا ۱۰ سال',
			'10+'  => 'بیش از ۱۰ سال',
		);
	}

	/**
	 * @param mixed $raw Raw key.
	 */
	public static function qualification_label( $raw ): string {
		$key = sanitize_key( (string) $raw );
		$opts = self::qualification_options();
		return $opts[ $key ] ?? ( '' !== (string) $raw ? (string) $raw : '—' );
	}

	/**
	 * @param mixed $raw Raw key.
	 */
	public static function experience_label( $raw ): string {
		$key = (string) $raw;
		$opts = self::experience_options();
		return $opts[ $key ] ?? ( '' !== $key ? $key : '—' );
	}

	/**
	 * Persian digits in WP admin list pagination (mns-* screens only).
	 *
	 * @param string $translated Translated.
	 * @param string $text       Original.
	 * @param string $domain     Text domain.
	 */
	public static function filter_gettext_digits( string $translated, string $text, string $domain ): string {
		if ( ! is_admin() || ! class_exists( 'MNS_Format', true ) ) {
			return $translated;
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $page || 0 !== strpos( $page, 'mns-' ) ) {
			return $translated;
		}
		if ( preg_match( '/\d/', $translated ) ) {
			return MNS_Format::digits( $translated );
		}
		return $translated;
	}

	public static function date( ?string $datetime, bool $with_time = false ): string {
		if ( ! $datetime || 0 === strpos( $datetime, '0000' ) ) {
			return '—';
		}
		// Date-only (YYYY-MM-DD) → service day (local), no UTC shift.
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $datetime ) ) {
			return self::service_day( $datetime );
		}
		$local = self::from_utc( $datetime );
		if ( ! $local ) {
			return '—';
		}
		if ( class_exists( 'MNS_Format', true ) ) {
			$out = MNS_Format::jdate_short( $local->getTimestamp() );
			if ( $with_time ) {
				$out .= ' ' . MNS_Format::digits( $local->format( 'H:i' ) );
			}
			return $out ? $out : '—';
		}
		$out = $local->format( 'Y/m/d' );
		if ( $with_time ) {
			$out .= ' ' . $local->format( 'H:i' );
		}
		return $out;
	}

	public static function ago( string $datetime ): string {
		$local = self::from_utc( $datetime );
		if ( ! $local ) {
			return '';
		}
		$ts  = $local->getTimestamp();
		$txt = sprintf( '%s پیش', human_time_diff( $ts, MNS_Time::now() ) );
		return class_exists( 'MNS_Format', true ) ? MNS_Format::digits( $txt ) : $txt;
	}

	public static function user_name( int $user_id ): string {
		$user = $user_id ? get_userdata( $user_id ) : false;
		return $user ? (string) $user->display_name : ( $user_id ? '#' . $user_id : '—' );
	}

	public static function fa_n( $n ): string {
		$s = number_format_i18n( (float) $n );
		return class_exists( 'MNS_Format', true ) ? MNS_Format::digits( $s ) : $s;
	}

	public static function empty_state( string $message, string $icon = 'dashicons-yes-alt' ): void {
		printf(
			'<p class="mns-empty"><span class="dashicons %1$s" aria-hidden="true"></span> %2$s</p>',
			esc_attr( $icon ),
			esc_html( $message )
		);
	}

	/**
	 * Approved nurses for selects: [ ['id'=>, 'name'=>], ... ].
	 *
	 * @return array<int,array{id:int,name:string}>
	 */
	public static function approved_nurse_rows(): array {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$cache = array();
		if ( ! class_exists( 'MNS_DB', true ) || ! MNS_DB::table( 'nurses' ) ) {
			return $cache;
		}
		global $wpdb;
		$t    = MNS_DB::table( 'nurses' );
		$rows = $wpdb->get_results(
			"SELECT n.user_id AS id, u.display_name AS name FROM {$t} n INNER JOIN {$wpdb->users} u ON u.ID = n.user_id WHERE n.status = 'approved' ORDER BY u.display_name ASC LIMIT 500", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$cache[] = array(
					'id'   => (int) $r['id'],
					'name' => (string) $r['name'],
				);
			}
		}
		return $cache;
	}

	/**
	 * Active services for selects.
	 *
	 * @return array<int,array{id:int,name:string}>
	 */
	public static function service_rows(): array {
		if ( ! class_exists( 'MNS_Services', true ) ) {
			return array();
		}
		$out = array();
		foreach ( MNS_Services::list_active() as $row ) {
			$out[] = array(
				'id'   => (int) $row['id'],
				'name' => (string) $row['name'],
			);
		}
		return $out;
	}

	/**
	 * @param array<int,array<string,mixed>> $rows id/name rows.
	 */
	public static function row_select( string $name, array $rows, int $selected, string $all_label, string $extra_class = '', string $html_id = '' ): void {
		$id = '' !== $html_id ? $html_id : $name;
		printf(
			'<label class="screen-reader-text" for="%1$s">%2$s</label><select name="%3$s" id="%1$s"%4$s>',
			esc_attr( $id ),
			esc_html( $all_label ),
			esc_attr( $name ),
			$extra_class ? ' class="' . esc_attr( $extra_class ) . '"' : ''
		);
		printf( '<option value="0">%s</option>', esc_html( $all_label ) );
		foreach ( $rows as $row ) {
			printf(
				'<option value="%1$d"%2$s>%3$s</option>',
				(int) $row['id'],
				selected( $selected, (int) $row['id'], false ),
				esc_html( (string) ( $row['name'] ?? '' ) )
			);
		}
		echo '</select>';
	}

	/**
	 * @param array<string,string> $options value => label.
	 */
	public static function keyed_select( string $name, array $options, string $selected, string $extra_class = '', string $html_id = '' ): void {
		$id = '' !== $html_id ? $html_id : $name;
		printf(
			'<select name="%1$s" id="%2$s"%3$s>',
			esc_attr( $name ),
			esc_attr( $id ),
			$extra_class ? ' class="' . esc_attr( $extra_class ) . '"' : ''
		);
		foreach ( $options as $val => $lab ) {
			printf(
				'<option value="%1$s"%2$s>%3$s</option>',
				esc_attr( (string) $val ),
				selected( $selected, (string) $val, false ),
				esc_html( $lab )
			);
		}
		echo '</select>';
	}

	/**
	 * Manual payment: where did the money go? The admin decides every time (owner decision 2026-11-27);
	 * nothing is pre-selected, so the form cannot be sent without an answer.
	 */
	public static function nurse_share_choice(): void {
		echo '<fieldset class="mns-share-choice"><legend class="screen-reader-text">سهم پرستار</legend>';
		echo '<label><input type="radio" name="credit_nurse" value="1" required /> پول به حساب مدیار آمد؛ سهم پرستار به کیف پولش واریز شود</label><br />';
		echo '<label><input type="radio" name="credit_nurse" value="0" required /> پول دست پرستار است؛ واریز نشود</label>';
		echo '</fieldset>';
	}

	/** The answer to nurse_share_choice(), or null when it was not given. */
	public static function posted_nurse_share_choice(): ?bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- caller checked the nonce.
		$raw = isset( $_POST['credit_nurse'] ) ? sanitize_key( wp_unslash( (string) $_POST['credit_nurse'] ) ) : '';
		if ( '1' === $raw ) {
			return true;
		}
		if ( '0' === $raw ) {
			return false;
		}
		return null;
	}

	/**
	 * Locations payload for cascading province/city/district selects.
	 *
	 * @return array<string,mixed>
	 */
	public static function locations_payload(): array {
		if ( ! class_exists( 'MNS_Locations', true ) ) {
			return array( 'provinces' => array() );
		}
		$raw_list = MNS_Locations::provinces();
		if ( class_exists( 'Collator' ) ) {
			$collator = new Collator( 'fa' );
			usort(
				$raw_list,
				static function ( $a, $b ) use ( $collator ) {
					return $collator->compare( (string) ( $a['name'] ?? '' ), (string) ( $b['name'] ?? '' ) );
				}
			);
		}
		$thr = array();
		$rest = array();
		foreach ( $raw_list as $p ) {
			if ( 'THR' === strtoupper( (string) ( $p['code'] ?? '' ) ) ) {
				$thr[] = $p;
			} else {
				$rest[] = $p;
			}
		}
		$raw_list = array_merge( $thr, $rest );
		$provs = array();
		foreach ( $raw_list as $p ) {
			$cities = array();
			foreach ( $p['cities'] as $c ) {
				$name = (string) $c['name'];
				$dists = MNS_Locations::districts_for( (string) $p['code'], $name );
				$dist_opts = array();
				if ( is_array( $dists ) ) {
					foreach ( $dists as $i => $lab ) {
						$dist_opts[] = array(
							'no'    => $i + 1,
							'label' => $lab,
						);
					}
				}
				$cities[] = array(
					'id'         => (int) $c['id'],
					'name'       => $name,
					'districts'  => $dist_opts,
				);
			}
			$provs[] = array(
				'code'   => (string) $p['code'],
				'name'   => (string) $p['name'],
				'cities' => $cities,
			);
		}
		return array( 'provinces' => $provs );
	}

	/**
	 * Open wrap shell header.
	 *
	 * @param array<int,array{label:string,url:string}> $actions Optional page-title-action links.
	 */
	public static function header( string $title, array $actions = array() ): void {
		// Icons for box headings and key buttons come from one map (decorate()), applied in footer().
		ob_start();
		self::$buffering = true;
		$tabs = '';
		if ( class_exists( 'MNS_Admin_Menu', true ) ) {
			list( $title, $actions, $tabs ) = MNS_Admin_Menu::group_header( $title, $actions );
		}
		echo '<div class="wrap mns-wrap">';
		echo '<h1 class="wp-heading-inline">' . esc_html( $title ) . '</h1>';
		foreach ( $actions as $a ) {
			printf(
				'<a href="%1$s" class="page-title-action">%2$s</a>',
				esc_url( (string) ( $a['url'] ?? '#' ) ),
				esc_html( (string) ( $a['label'] ?? '' ) )
			);
		}
		echo '<hr class="wp-header-end" />';
		self::notices();
		echo $tabs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}

	public static function footer(): void {
		self::render_suppressed_notices_hint();
		echo '</div>';
		if ( self::$buffering ) {
			self::$buffering = false;
			echo self::decorate( (string) ob_get_clean() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/** @var bool header() opened an output buffer. */
	private static $buffering = false;

	/** Box heading text => dashicon (one map for every screen). */
	private const HEADING_ICONS = array(
		'بورد امروز'               => 'calendar-alt',
		'پرستاران هر استان'         => 'location-alt',
		'پرستاران هر شهر'           => 'building',
		'پرستاران هر منطقه'         => 'location',
		'پرستاران شهر'              => 'building',
		'صف بدون تخصیص'            => 'clock',
		'صف تخصیص'                 => 'clock',
		'سفارش انتخاب‌شده'          => 'clipboard',
		'آخرین سفارش‌ها'            => 'list-view',
		'سفارش‌ها'                  => 'list-view',
		'روند ۱۴ روز اخیر'          => 'chart-area',
		'روند درآمد'               => 'chart-bar',
		'به تفکیک وضعیت'           => 'chart-pie',
		'۱۲ هفته خدمت'             => 'chart-bar',
		'خلاصه'                    => 'clipboard',
		'بیمار'                    => 'admin-users',
		'بیماران زیر حساب'          => 'groups',
		'پرستار'                   => 'id',
		'اقلام خدمت'               => 'cart',
		'اجرای خدمت'               => 'yes-alt',
		'مالی'                     => 'money-alt',
		'فاکتورها'                 => 'media-text',
		'آخرین فاکتورها'           => 'media-text',
		'سن معوق'                  => 'hourglass',
		'تایم‌لاین'                 => 'backup',
		'تاریخچه وضعیت'            => 'backup',
		'تغییرات اخیر'             => 'backup',
		'تاریخچهٔ تغییرات این حوزه' => 'backup',
		'اقدامات'                  => 'admin-generic',
		'اقدام'                    => 'admin-generic',
		'یادداشت داخلی'            => 'edit',
		'یادداشت جدید'             => 'edit',
		'ویرایش سفارش'             => 'edit-page',
		'ثبت‌نام'                   => 'id-alt',
		'عکس و مدارک'              => 'media-document',
		'خدمات مجاز'               => 'heart',
		'امتیازها'                 => 'star-filled',
		'نظرسنجی‌ها'                => 'star-filled',
		'پذیرش'                    => 'yes-alt',
		'خاموش‌کردن پذیرش'          => 'controls-pause',
		'تعلیق'                    => 'dismiss',
		'چک‌لیست اعتبار'            => 'shield',
		'مناطق (فقط‌خواندنی)'       => 'location',
		'مناطق قرمز ۳۰ روز اخیر'    => 'warning',
		'برنامه ۱۴ روز آینده (فقط‌خواندنی)' => 'calendar',
		'نشانی‌های استفاده‌شده'      => 'location-alt',
		'دوره‌ای / وفاداری'          => 'awards',
		'لاگ پیامک'                => 'email-alt',
		'ارسال آزمایشی'            => 'email',
		'رویدادها و پترن فراز'      => 'email',
		'راهنمای سریع'             => 'editor-help',
		'اعتبار ناموفق کیف پول'     => 'warning',
		'۱. موبایل و حساب'          => 'phone',
		'۲. ثبت سفارش'             => 'clipboard',
		// Nurse profile.
		'اطلاعات حرفه‌ای'            => 'id-alt',
		'اطلاعات متقاضی'            => 'id',
		'مدارک پیوست'              => 'media-document',
		'رد درخواست'               => 'dismiss',
		'مناطق'                    => 'location',
		'برنامه ۱۴ روز آینده'        => 'calendar',
		// Settings side column and the operations report.
		'وضعیت'                    => 'yes-alt',
		'آخرین تغییرات'             => 'backup',
		'چه چیزی توجه می‌خواهد؟'     => 'flag',
		'سفارش‌ها به نتیجه رسیدند؟'    => 'randomize',
		'سفارش‌ها در چه وضعیتی‌اند؟'   => 'chart-pie',
		'کارها چقدر طول می‌کشد؟'      => 'clock',
		'در هفت روز آینده پرستار کافی داریم؟' => 'location-alt',
		'بیماران تازه‌واردند یا برگشته‌اند؟' => 'admin-users',
		'کدام خدمت‌ها بیشتر درآمد دارند؟' => 'chart-bar',
		'کارنامهٔ پرستاران'           => 'groups',
		// Reports, finance and service editor.
		'سفارش‌ها به تفکیک وضعیت'     => 'chart-pie',
		'تبدیل و لغو'               => 'randomize',
		'سرعت عملیات'              => 'performance',
		'تقاضا و پوشش'             => 'location-alt',
		'عملکرد پرستاران'           => 'groups',
		'ترکیب خدمات و درآمد'        => 'chart-bar',
		'بیماران جدید در برابر تکراری' => 'admin-users',
		'ثبت پرداخت'               => 'money-alt',
		'مشخصات و قیمت'             => 'tag',
		'قواعد عملیاتی'             => 'admin-generic',
		'فرم سفارش بیمار'           => 'forms',
	);

	/** Key button label => dashicon (links, <button>s and primary submits). */
	private const BUTTON_ICONS = array(
		'تماس'                    => 'phone',
		'نقشه'                    => 'location',
		'کپی'                     => 'admin-page',
		'کپی نشانی'               => 'admin-page',
		'تازه‌سازی'                => 'update',
		'تخصیص'                   => 'yes',
		'تخصیص پرستار انتخاب‌شده'  => 'yes',
		'تأیید تخصیص خودکار'      => 'yes',
		'ثبت سفارش تلفنی'         => 'phone',
		'صدور فاکتور'             => 'media-text',
		'ثبت پرداخت'              => 'money-alt',
		'افزودن یادداشت'          => 'edit',
		'ذخیرهٔ تغییرات'           => 'saved',
		'ذخیره تنظیمات'           => 'saved',
		'ذخیره خدمات مجاز'        => 'saved',
		'لغو سفارش'               => 'dismiss',
	);

	/**
	 * Add the mapped dashicon to box headings and key buttons (idempotent; also used for AJAX fragments).
	 */
	public static function decorate( string $html ): string {
		if ( '' === $html ) {
			return $html;
		}
		$html = (string) preg_replace_callback(
			'#(<h2(?:\s[^>]*)?>)\s*([^<]{1,80}?)\s*(</h2>|<span)#u',
			static function ( $m ) {
				$text = trim( html_entity_decode( $m[2], ENT_QUOTES, 'UTF-8' ) );
				if ( ! isset( self::HEADING_ICONS[ $text ] ) ) {
					return $m[0];
				}
				return $m[1] . '<span class="dashicons dashicons-' . self::HEADING_ICONS[ $text ] . ' mns-h-icon" aria-hidden="true"></span>' . $m[2] . ( '<span' === $m[3] ? ' <span' : $m[3] );
			},
			$html
		);
		// Links and <button>s whose whole text is a mapped label (and that carry no icon yet).
		$html = (string) preg_replace_callback(
			'#(<(a|button)\s[^>]*class="(?:[^"]* )?button(?: [^"]*)?"[^>]*>)\s*([^<]{1,40}?)\s*(</(?:a|button)>)#u',
			static function ( $m ) {
				$text = trim( html_entity_decode( $m[3], ENT_QUOTES, 'UTF-8' ) );
				if ( ! isset( self::BUTTON_ICONS[ $text ] ) ) {
					return $m[0];
				}
				return $m[1] . '<span class="dashicons dashicons-' . self::BUTTON_ICONS[ $text ] . '" aria-hidden="true"></span>' . $m[3] . $m[4];
			},
			$html
		);
		// Primary submit inputs (submit_button()) → <button> so they can hold the icon; attributes kept.
		$html = (string) preg_replace_callback(
			'#<input\s+type="submit"([^>]*?)\s*/?>#u',
			static function ( $m ) {
				$attrs = $m[1];
				if ( ! preg_match( '/class="[^"]*button-primary/', $attrs ) || ! preg_match( '/value="([^"]*)"/', $attrs, $v ) ) {
					return $m[0];
				}
				$text = trim( html_entity_decode( $v[1], ENT_QUOTES, 'UTF-8' ) );
				if ( ! isset( self::BUTTON_ICONS[ $text ] ) ) {
					return $m[0];
				}
				return '<button type="submit"' . $attrs . '><span class="dashicons dashicons-' . self::BUTTON_ICONS[ $text ] . '" aria-hidden="true"></span>' . esc_html( $text ) . '</button>';
			},
			$html
		);
		return $html;
	}

	/**
	 * The ONE stat-card row used on every screen (dashboard, finance, nurse profile…).
	 *
	 * Item keys: label (req), value (req, already formatted), unit, meta, url, tone (neutral|warn|danger|ok).
	 *
	 * @param array<int,array<string,string>> $items Cards.
	 */
	public static function stats( array $items ): void {
		echo '<div class="mns-stats">';
		foreach ( $items as $it ) {
			$tone = isset( $it['tone'] ) && in_array( $it['tone'], array( 'warn', 'danger', 'ok' ), true ) ? $it['tone'] : 'neutral';
			$url  = isset( $it['url'] ) ? (string) $it['url'] : '';
			$tag  = '' !== $url ? 'a' : 'div';
			printf(
				'<%1$s class="mns-stat mns-stat--%2$s"%3$s>',
				$tag, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				esc_attr( $tone ),
				'' !== $url ? ' href="' . esc_url( $url ) . '"' : ''
			);
			echo '<span class="mns-stat__label">' . esc_html( (string) $it['label'] ) . '</span>';
			echo '<span class="mns-stat__value">' . esc_html( (string) $it['value'] );
			if ( ! empty( $it['unit'] ) ) {
				echo ' <small>' . esc_html( (string) $it['unit'] ) . '</small>';
			}
			echo '</span>';
			if ( ! empty( $it['meta'] ) ) {
				echo '<span class="mns-stat__meta">' . esc_html( (string) $it['meta'] ) . '</span>';
			}
			echo '</' . $tag . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</div>';
	}

	/**
	 * Amount without the currency word (the stat card prints «تومان» as a small unit).
	 *
	 * @param mixed $amount Amount.
	 */
	public static function money_num( $amount ): string {
		$n   = number_format_i18n( (float) $amount, 0 );
		return class_exists( 'MNS_Format', true ) ? MNS_Format::digits( $n ) : $n;
	}

	/**
	 * Small count pill used next to headings (same look everywhere).
	 *
	 * @param int|string $n Count.
	 */
	public static function count_pill( $n ): string {
		return '<span class="mns-count">' . esc_html( self::fa_n( $n ) ) . '</span>';
	}

	/**
	 * One-line page intro directly under the title (one per screen).
	 */
	public static function lead( string $text ): void {
		echo '<p class="mns-lead">' . esc_html( $text ) . '</p>';
	}

	/**
	 * Short Jalali label for chart axes: «۹ آذر» (drops weekday and year from jdate output).
	 */
	public static function chart_label( string $label ): string {
		$label = trim( $label );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}/', $label ) && class_exists( 'MNS_Format', true ) ) {
			return MNS_Format::jdate_short( substr( $label, 0, 10 ) . ' 12:00:00' );
		}
		$words = preg_split( '/\s+/u', $label );
		if ( is_array( $words ) && 4 === count( $words ) && preg_match( '/^[۰-۹0-9]{4}$/u', (string) $words[3] ) ) {
			// «دوشنبه ۲ آذر ۱۴۰۵» → «۲ آذر».
			return $words[1] . ' ' . $words[2];
		}
		return $label;
	}

	/**
	 * Options for a label group (value => Persian label), for filter selects.
	 *
	 * @return array<string,string>
	 */
	public static function label_options( string $group ): array {
		$group = sanitize_key( $group );
		return isset( self::LABEL_MAP[ $group ] ) ? self::LABEL_MAP[ $group ] : array();
	}

	/**
	 * Order code with Persian digits (codes are numeric strings).
	 *
	 * @param mixed $code Raw code.
	 */
	public static function code( $code ): string {
		$code = (string) $code;
		return class_exists( 'MNS_Format', true ) ? MNS_Format::digits( $code ) : $code;
	}

	/**
	 * Flag chip for catalog / service lists.
	 */
	public static function flag_chip( string $label, string $tone = 'neutral' ): string {
		return sprintf(
			'<span class="mns-chip mns-chip--%1$s">%2$s</span>',
			esc_attr( $tone ),
			esc_html( $label )
		);
	}
}
