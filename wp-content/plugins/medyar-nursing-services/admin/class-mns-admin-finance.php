<?php
/**
 * Finance & reports admin (RUN-J tabs).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Admin_Finance {

	public const TABS = array(
		'overview'   => 'نمای کلی',
		'ready'      => 'آمادهٔ صدور',
		'invoices'   => 'فاکتورها',
		'nurses'     => 'پرستاران',
		'attention'  => 'نیازمند پیگیری',
		'reports'    => 'گزارش‌ها',
	);

	/** Legacy tab → new tab. */
	private const LEGACY = array(
		'unpaid'    => 'invoices',
		'share'     => 'nurses',
		'attention' => 'attention',
		'reports'   => 'reports',
	);

	/** @var MNS_Invoices_Table|null */
	private static $table = null;

	public static function boot(): void {
		add_action( 'admin_post_mns_finance_pay', array( __CLASS__, 'handle_pay' ) );
		add_action( 'admin_post_mns_finance_issue', array( __CLASS__, 'handle_issue' ) );
		add_action( 'admin_post_mns_finance_note', array( __CLASS__, 'handle_note' ) );
		add_action( 'admin_post_mns_finance_resolve', array( __CLASS__, 'handle_resolve' ) );
		add_action( 'admin_post_mns_finance_wallet_retry', array( __CLASS__, 'handle_wallet_retry' ) );
		add_filter( 'set_screen_option_mns_invoices_per_page', array( __CLASS__, 'set_per_page' ), 10, 3 );
	}

	/**
	 * @param mixed  $status Unused.
	 * @param string $option Option.
	 * @param mixed  $value Value.
	 * @return mixed
	 */
	public static function set_per_page( $status, string $option, $value ) {
		return ( 'mns_invoices_per_page' === $option ) ? max( 1, min( 100, (int) $value ) ) : $status;
	}

	public static function load(): void {
		// CSV must stream on load-* (before any admin HTML). Q-14.
		if ( isset( $_GET['mns_dl'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$export = sanitize_key( (string) $_GET['mns_dl'] );
			if ( 'invoices' === $export ) {
				check_admin_referer( 'mns_export_invoices' );
				self::stream_invoices_csv();
				return;
			}
			if ( 0 === strpos( $export, 'report_' ) ) {
				check_admin_referer( 'mns_export_report' );
				$range = MNS_Admin_Finance_Stats::resolve_range(
					array(
						'range' => isset( $_GET['range'] ) ? sanitize_key( (string) $_GET['range'] ) : 'month', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
						'from'  => isset( $_GET['from'] ) ? wp_unslash( (string) $_GET['from'] ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
						'to'    => isset( $_GET['to'] ) ? wp_unslash( (string) $_GET['to'] ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					)
				);
				self::stream_report_csv( $export, $range );
				return;
			}
		}
		$tab = self::current_tab();
		if ( 'invoices' !== $tab ) {
			return;
		}
		add_screen_option(
			'per_page',
			array(
				'label'   => 'تعداد در هر صفحه',
				'default' => 20,
				'option'  => 'mns_invoices_per_page',
			)
		);
		if ( ! class_exists( 'WP_List_Table' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		}
		self::$table = new MNS_Invoices_Table();
	}

	private static function current_tab(): string {
		$raw = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( self::LEGACY[ $raw ] ) ) {
			$raw = self::LEGACY[ $raw ];
		}
		return isset( self::TABS[ $raw ] ) ? $raw : 'overview';
	}

	public static function render(): void {
		if ( ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_FINANCE ) && ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_REPORTS ) ) {
			wp_die( esc_html__( 'دسترسی ندارید.', 'medyar-nursing-services' ) );
		}
		$tab = self::current_tab();
		// Legacy redirect.
		$req = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $req && isset( self::LEGACY[ $req ] ) && self::LEGACY[ $req ] !== $req ) {
			wp_safe_redirect( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_FINANCE, array( 'tab' => self::LEGACY[ $req ] ) ) );
			exit;
		}

		$attn_n = class_exists( 'MNS_Payments', true ) ? count( MNS_Payments::list_attention( 200 ) ) : 0;
		$tabs   = self::TABS;
		if ( $attn_n > 0 ) {
			$tabs['attention'] .= ' (' . MNS_Admin_Ui::fa_n( $attn_n ) . ')';
		}

		MNS_Admin_Ui::header(
			'مالی و گزارش',
			array(
				array( 'label' => 'رصد مرکزی', 'url' => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR ) ),
			)
		);
		self::render_tabs( $tabs, $tab );
		echo '<div class="mns-tab-body">';
		if ( 'overview' === $tab ) {
			self::render_overview();
		} elseif ( 'ready' === $tab ) {
			self::render_ready();
		} elseif ( 'invoices' === $tab ) {
			self::render_invoices();
		} elseif ( 'nurses' === $tab ) {
			self::render_nurses();
		} elseif ( 'attention' === $tab ) {
			self::render_attention();
		} else {
			self::render_reports();
		}
		echo '</div>';
		MNS_Admin_Ui::footer();
	}

	/**
	 * @param array<string,string> $tabs Tabs.
	 */
	private static function render_tabs( array $tabs, string $current ): void {
		echo '<nav class="nav-tab-wrapper wp-clearfix mns-tabs">';
		foreach ( $tabs as $slug => $label ) {
			printf(
				'<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>',
				esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_FINANCE, array( 'tab' => $slug ) ) ),
				$slug === $current ? ' nav-tab-active' : '',
				$slug === $current ? ' aria-current="page"' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';
	}

	private static function render_overview(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$args = array(
			'range' => isset( $_GET['range'] ) ? sanitize_key( (string) $_GET['range'] ) : '7d',
			'from'  => isset( $_GET['from'] ) ? wp_unslash( (string) $_GET['from'] ) : '',
			'to'    => isset( $_GET['to'] ) ? wp_unslash( (string) $_GET['to'] ) : '',
		);
		// phpcs:enable
		$range = MNS_Admin_Finance_Stats::resolve_range( $args );
		$kpi   = MNS_Admin_Finance_Stats::overview( $range );

		echo '<form method="get" class="mns-filters">';
		echo '<input type="hidden" name="page" value="' . esc_attr( MNS_Admin_Menu::SLUG_FINANCE ) . '" />';
		echo '<input type="hidden" name="tab" value="overview" />';
		MNS_Admin_Ui::keyed_select(
			'range',
			array(
				'today'      => 'امروز',
				'7d'         => '۷ روز',
				'month'      => 'این ماه',
				'prev_month' => 'ماه قبل',
				'custom'     => 'دلخواه',
			),
			(string) $range['range'],
			'mns-autosubmit'
		);
		if ( 'custom' === $range['range'] ) {
			printf( '<input type="text" class="mns-date-input" name="from" value="%s" placeholder="از" /> ', esc_attr( MNS_Admin_Ui::jalali_ymd_input( $range['from'] ) ) );
			printf( '<input type="text" class="mns-date-input" name="to" value="%s" placeholder="تا" /> ', esc_attr( MNS_Admin_Ui::jalali_ymd_input( $range['to'] ) ) );
			submit_button( 'اعمال', '', 'filter_action', false );
		}
		echo '</form>';

		$chg = $kpi['change_pct'];
		$chg_txt = null === $chg ? '—' : ( ( $chg >= 0 ? '+' : '' ) . MNS_Admin_Ui::fa_n( $chg ) . '٪' );
		$inv_url = MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_FINANCE, array( 'tab' => 'invoices', 'view' => 'paid', 'date_from' => $range['from'], 'date_to' => $range['to'] ) );
		$un_url  = MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_FINANCE, array( 'tab' => 'invoices', 'view' => 'unpaid' ) );
		$at_url  = MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_FINANCE, array( 'tab' => 'attention' ) );

		echo '<div class="mns-summary">';
		echo '<div class="mns-summary__item"><span class="mns-muted">درآمد (' . esc_html( $range['label'] ) . ')</span><strong><a href="' . esc_url( $inv_url ) . '">' . esc_html( MNS_Admin_Ui::money( $kpi['revenue'] ) ) . '</a></strong><div class="mns-muted">نسبت به قبل: ' . esc_html( $chg_txt ) . '</div></div>';
		echo '<div class="mns-summary__item"><span class="mns-muted">تعداد فاکتور</span><strong>' . esc_html( MNS_Admin_Ui::fa_n( $kpi['invoices'] ) ) . '</strong></div>';
		echo '<div class="mns-summary__item"><span class="mns-muted">میانگین</span><strong>' . esc_html( MNS_Admin_Ui::money( $kpi['avg'] ) ) . '</strong></div>';
		echo '<div class="mns-summary__item"><span class="mns-muted">سهم پرستاران</span><strong>' . esc_html( MNS_Admin_Ui::money( $kpi['nurse_share'] ) ) . '</strong></div>';
		echo '<div class="mns-summary__item"><span class="mns-muted">حاشیه پلتفرم</span><strong>' . esc_html( MNS_Admin_Ui::money( $kpi['margin'] ) ) . '</strong></div>';
		echo '<div class="mns-summary__item"><span class="mns-muted">معوق</span><strong><a href="' . esc_url( $un_url ) . '">' . esc_html( MNS_Admin_Ui::money( $kpi['unpaid_amount'] ) ) . '</a></strong><div class="mns-muted">' . esc_html( MNS_Admin_Ui::fa_n( $kpi['unpaid_n'] ) ) . ' فاکتور</div></div>';
		echo '<div class="mns-summary__item"><span class="mns-muted">پیگیری پرداخت</span><strong><a href="' . esc_url( $at_url ) . '">' . esc_html( MNS_Admin_Ui::fa_n( $kpi['attention'] ) ) . '</a></strong></div>';
		echo '</div>';

		echo '<div class="postbox mns-box"><div class="postbox-header"><h2>سن معوق</h2></div><div class="inside"><div class="mns-aging">';
		foreach ( $kpi['aging'] as $bucket => $row ) {
			$bucket_fa = class_exists( 'MNS_Format', true ) ? MNS_Format::digits( (string) $bucket ) : (string) $bucket;
			echo '<div class="mns-aging__item"><span class="mns-muted">' . esc_html( $bucket_fa ) . ' روز</span><strong>' . esc_html( MNS_Admin_Ui::money( $row['amount'] ) ) . '</strong><div class="mns-muted">' . esc_html( MNS_Admin_Ui::fa_n( $row['n'] ) ) . '</div></div>';
		}
		echo '</div></div></div>';

		echo '<div class="postbox mns-box"><div class="postbox-header"><h2>روند درآمد</h2></div><div class="inside">';
		echo MNS_Admin_Finance_Stats::revenue_svg( $kpi['series'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<p class="mns-muted">جمع نمودار: ' . esc_html( MNS_Admin_Ui::money( $kpi['series_sum'] ) ) . ' · جمع KPI: ' . esc_html( MNS_Admin_Ui::money( $kpi['revenue'] ) ) . '</p>';
		echo '</div></div>';
	}

	private static function render_ready(): void {
		$rows = MNS_Admin_Finance_Stats::ready_to_issue( 50 );
		echo '<p class="description">سفارش‌های پایان‌یافته بدون فاکتور. مبلغ پیشنهادی میانهٔ بازهٔ قیمت است؛ صدور مبلغ الزامی دارد.</p>';
		echo '<table class="widefat striped"><thead><tr><th>کد</th><th>خدمت</th><th>بیمار</th><th>پیشنهاد</th><th>صدور</th></tr></thead><tbody>';
		foreach ( $rows as $o ) {
			$sug = MNS_Admin_Finance_Stats::suggested_amount( $o );
			$oid = (int) ( $o['id'] ?? 0 );
			echo '<tr>';
			echo '<td dir="ltr"><a href="' . esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR, array( 'action' => 'view', 'id' => $oid ) ) ) . '">' . esc_html( (string) ( $o['code'] ?? '' ) ) . '</a></td>';
			echo '<td>' . esc_html( (string) ( $o['service_name'] ?? '' ) ) . '</td>';
			echo '<td>' . esc_html( (string) ( $o['patient_name'] ?? '' ) ) . '</td>';
			echo '<td>' . esc_html( $sug > 0 ? MNS_Admin_Ui::money( $sug ) : '—' ) . '</td>';
			echo '<td><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mns-inline-form">';
			wp_nonce_field( 'mns_finance_issue' );
			echo '<input type="hidden" name="action" value="mns_finance_issue" />';
			echo '<input type="hidden" name="order_id" value="' . esc_attr( (string) $oid ) . '" />';
			echo '<input type="text" name="amount" class="small-text mns-money" required inputmode="numeric" value="' . esc_attr( $sug > 0 ? (string) $sug : '' ) . '" placeholder="مبلغ" /> ';
			submit_button( 'صدور', 'secondary small', 'submit', false, array( 'data-mns-confirm' => 'فاکتور صادر شود؟' ) );
			echo '</form></td></tr>';
		}
		if ( ! $rows ) {
			echo '<tr><td colspan="5">';
			MNS_Admin_Ui::empty_state( 'سفارشی آمادهٔ صدور نیست.' );
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	private static function render_invoices(): void {
		if ( ! self::$table ) {
			self::$table = new MNS_Invoices_Table();
		}
		self::$table->prepare_items();
		echo '<form method="get">';
		echo '<input type="hidden" name="page" value="' . esc_attr( MNS_Admin_Menu::SLUG_FINANCE ) . '" />';
		echo '<input type="hidden" name="tab" value="invoices" />';
		self::$table->views();
		self::$table->search_box( 'جستجوی شماره / کد / بیمار / موبایل', 'mns-inv' );
		self::$table->display();
		echo '</form>';
		echo '<p class="mns-totals"><strong>جمع فیلتر:</strong> مبلغ ' . esc_html( MNS_Admin_Ui::money( self::$table->sum_amount ) ) . ' · سهم ' . esc_html( MNS_Admin_Ui::money( self::$table->sum_share ) ) . '</p>';

		// Inline pay forms for unpaid rows.
		foreach ( self::$table->items as $item ) {
			if ( 'unpaid' !== (string) ( $item['status'] ?? '' ) ) {
				continue;
			}
			$id = (int) $item['id'];
			echo '<div id="mns-pay-' . $id . '" class="postbox mns-box" style="margin-top:8px"><div class="inside">';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'mns_finance_pay' );
			echo '<input type="hidden" name="action" value="mns_finance_pay" />';
			echo '<input type="hidden" name="invoice_id" value="' . esc_attr( (string) $id ) . '" />';
			echo '<strong>ثبت پرداخت ' . esc_html( (string) ( $item['number'] ?? '' ) ) . '</strong> ';
			MNS_Admin_Ui::keyed_select( 'method', array( 'cash' => 'نقدی', 'card' => 'کارت‌به‌کارت', 'zarinpal' => 'زرین‌پال (دستی)' ), 'cash' );
			echo ' <input name="tracking" placeholder="کد پیگیری" class="regular-text" /> ';
			submit_button( 'ثبت', 'primary small', 'submit', false, array( 'data-mns-confirm' => 'پرداخت ثبت شود؟' ) );
			echo '</form></div></div>';
		}
	}

	private static function render_nurses(): void {
		$range = MNS_Admin_Finance_Stats::resolve_range(
			array(
				'range' => isset( $_GET['range'] ) ? sanitize_key( (string) $_GET['range'] ) : 'month', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			)
		);
		global $wpdb;
		$it = MNS_DB::table( 'invoices' );
		$pt = MNS_DB::table( 'payments' );
		$tz = new DateTimeZone( MNS_Time::TZ );
		$utc = new DateTimeZone( 'UTC' );
		$a = ( new DateTimeImmutable( $range['from'] . ' 00:00:00', $tz ) )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$b = ( new DateTimeImmutable( $range['to'] . ' 23:59:59', $tz ) )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT i.nurse_user_id,
					COUNT(*) AS services,
					COALESCE(SUM(i.nurse_share),0) AS share_total,
					COALESCE(SUM(CASE WHEN i.status = 'paid' AND i.meta LIKE '%%credited_at%%' THEN i.nurse_share ELSE 0 END),0) AS credited,
					COALESCE(SUM(CASE WHEN i.status = 'unpaid' THEN i.nurse_share ELSE 0 END),0) AS pending_patient,
					COALESCE(SUM(CASE WHEN i.status = 'paid' AND EXISTS(
						SELECT 1 FROM {$pt} p WHERE p.invoice_id = i.id AND p.method IN ('cash','card')
					) THEN i.nurse_share ELSE 0 END),0) AS manual_no_wallet
				FROM {$it} i
				WHERE i.nurse_user_id IS NOT NULL AND i.nurse_user_id > 0
				AND COALESCE(i.paid_at, i.issued_at) BETWEEN %s AND %s
				GROUP BY i.nurse_user_id
				ORDER BY share_total DESC LIMIT 100", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$a,
				$b
			),
			ARRAY_A
		);

		echo '<p class="description">بازه: ' . esc_html( MNS_Admin_Ui::service_day( $range['from'] ) . ' — ' . MNS_Admin_Ui::service_day( $range['to'] ) ) . '. پرداخت دستی به کیف پول اعتبار نمی‌شود (QUESTION-1).</p>';
		echo '<table class="widefat striped"><thead><tr><th>پرستار</th><th>خدمت‌ها</th><th>سهم کل</th><th>اعتبار کیف</th><th>در انتظار بیمار</th><th>پرداخت دستی (بدون کیف)</th><th>موجودی کیف</th></tr></thead><tbody>';
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$uid = (int) ( $r['nurse_user_id'] ?? 0 );
				$bal = null;
				if ( class_exists( 'Wallet_Manager', false ) && is_callable( array( 'Wallet_Manager', 'get_instance' ) ) ) {
					try {
						$bal = (int) Wallet_Manager::get_instance()->get_balance( $uid );
					} catch ( \Throwable $e ) {
						$bal = null;
					}
				}
				$url = MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_FINANCE, array( 'tab' => 'nurses', 'nurse_id' => $uid, 'range' => $range['range'] ) );
				echo '<tr>';
				echo '<td><a href="' . esc_url( $url ) . '">' . esc_html( MNS_Admin_Ui::nurse_display_name( $uid ) ) . '</a></td>';
				echo '<td>' . esc_html( MNS_Admin_Ui::fa_n( (int) ( $r['services'] ?? 0 ) ) ) . '</td>';
				echo '<td>' . esc_html( MNS_Admin_Ui::money( (int) ( $r['share_total'] ?? 0 ) ) ) . '</td>';
				echo '<td>' . esc_html( MNS_Admin_Ui::money( (int) ( $r['credited'] ?? 0 ) ) ) . '</td>';
				echo '<td>' . esc_html( MNS_Admin_Ui::money( (int) ( $r['pending_patient'] ?? 0 ) ) ) . '</td>';
				echo '<td>' . esc_html( MNS_Admin_Ui::money( (int) ( $r['manual_no_wallet'] ?? 0 ) ) ) . '</td>';
				echo '<td>' . esc_html( null === $bal ? '—' : MNS_Admin_Ui::money( $bal ) ) . '</td>';
				echo '</tr>';
			}
		}
		if ( empty( $rows ) ) {
			echo '<tr><td colspan="7">';
			MNS_Admin_Ui::empty_state( 'داده‌ای در این بازه نیست.' );
			echo '</td></tr>';
		}
		echo '</tbody></table>';

		// Wallet followups.
		$fu = $wpdb->get_results( "SELECT * FROM {$it} WHERE meta LIKE '%wallet_followup%' ORDER BY id DESC LIMIT 30", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		echo '<div class="postbox mns-box" style="margin-top:16px"><div class="postbox-header"><h2>اعتبار ناموفق کیف پول</h2></div><div class="inside">';
		if ( empty( $fu ) ) {
			MNS_Admin_Ui::empty_state( 'موردی نیست.' );
		} else {
			echo '<table class="widefat striped"><thead><tr><th>فاکتور</th><th>پرستار</th><th>سهم</th><th>اقدام</th></tr></thead><tbody>';
			foreach ( $fu as $inv ) {
				echo '<tr><td><code>' . esc_html( (string) ( $inv['number'] ?? '' ) ) . '</code></td>';
				echo '<td>' . esc_html( MNS_Admin_Ui::nurse_display_name( (int) ( $inv['nurse_user_id'] ?? 0 ) ) ) . '</td>';
				echo '<td>' . esc_html( MNS_Admin_Ui::money( (int) ( $inv['nurse_share'] ?? 0 ) ) ) . '</td>';
				echo '<td><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mns-inline-form">';
				wp_nonce_field( 'mns_finance_wallet_retry' );
				echo '<input type="hidden" name="action" value="mns_finance_wallet_retry" />';
				echo '<input type="hidden" name="invoice_id" value="' . esc_attr( (string) (int) $inv['id'] ) . '" />';
				submit_button( 'تلاش دوباره', 'secondary small', 'submit', false, array( 'data-mns-confirm' => 'اعتبار کیف پول دوباره تلاش شود؟' ) );
				echo '</form></td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div></div>';
	}

	private static function render_attention(): void {
		$items = class_exists( 'MNS_Payments', true ) ? MNS_Payments::list_attention( 100 ) : array();
		$labels = array(
			'paid_duplicate'  => 'پرداخت تکراری',
			'amount_mismatch' => 'مغایرت مبلغ',
			'paid_error'      => 'خطای پرداخت',
		);
		echo '<p class="mns-lead">تلاش‌های پرداخت مشکل‌دار. «حل شد» فقط یادداشت/audit می‌نویسد و وضعیت پرداخت را عوض نمی‌کند.</p>';
		echo '<table class="widefat striped"><thead><tr><th>شناسه</th><th>فاکتور</th><th>وضعیت</th><th>مبلغ</th><th>شناسهٔ درگاه</th><th>کد مرجع</th><th>زمان</th><th>حل</th></tr></thead><tbody>';
		foreach ( $items as $row ) {
			$st = (string) ( $row['status'] ?? '' );
			$id = (int) ( $row['id'] ?? 0 );
			echo '<tr>';
			echo '<td>' . esc_html( MNS_Admin_Ui::fa_n( $id ) ) . '</td>';
			echo '<td>#' . esc_html( (string) (int) ( $row['invoice_id'] ?? 0 ) ) . '</td>';
			echo '<td>' . MNS_Admin_Ui::flag_chip( $labels[ $st ] ?? $st, 'danger' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<td>' . esc_html( MNS_Admin_Ui::money( $row['amount'] ?? 0 ) ) . '</td>';
			echo '<td><code dir="ltr">' . esc_html( (string) ( $row['authority'] ?? '' ) ) . '</code></td>';
			echo '<td><code dir="ltr">' . esc_html( (string) ( $row['ref_id'] ?? '' ) ) . '</code></td>';
			echo '<td>' . esc_html( MNS_Admin_Ui::jdate( (string) ( $row['updated_at'] ?? '' ), true ) ) . '</td>';
			echo '<td><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'mns_finance_resolve' );
			echo '<input type="hidden" name="action" value="mns_finance_resolve" />';
			echo '<input type="hidden" name="attempt_id" value="' . esc_attr( (string) $id ) . '" />';
			echo '<input type="hidden" name="invoice_id" value="' . esc_attr( (string) (int) ( $row['invoice_id'] ?? 0 ) ) . '" />';
			echo '<input type="text" name="note" required placeholder="یادداشت حل" class="regular-text" /> ';
			submit_button( 'حل شد', 'secondary small', 'submit', false, array( 'data-mns-confirm' => 'به‌عنوان حل‌شده ثبت شود؟' ) );
			echo '</form></td></tr>';
		}
		if ( ! $items ) {
			echo '<tr><td colspan="8">';
			MNS_Admin_Ui::empty_state( 'موردی برای پیگیری نیست.' );
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	private static function render_reports(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$args = array(
			'range' => isset( $_GET['range'] ) ? sanitize_key( (string) $_GET['range'] ) : 'month',
			'from'  => isset( $_GET['from'] ) ? wp_unslash( (string) $_GET['from'] ) : '',
			'to'    => isset( $_GET['to'] ) ? wp_unslash( (string) $_GET['to'] ) : '',
		);
		// phpcs:enable
		$range = MNS_Admin_Finance_Stats::resolve_range( $args );

		echo '<form method="get" class="mns-filters">';
		echo '<input type="hidden" name="page" value="' . esc_attr( MNS_Admin_Menu::SLUG_FINANCE ) . '" />';
		echo '<input type="hidden" name="tab" value="reports" />';
		MNS_Admin_Ui::keyed_select(
			'range',
			array(
				'today'      => 'امروز',
				'7d'         => '۷ روز',
				'month'      => 'این ماه',
				'prev_month' => 'ماه قبل',
				'custom'     => 'دلخواه',
			),
			(string) $range['range'],
			'mns-autosubmit'
		);
		if ( 'custom' === $range['range'] ) {
			printf( '<input type="text" class="mns-date-input" name="from" value="%s" placeholder="از" /> ', esc_attr( MNS_Admin_Ui::jalali_ymd_input( $range['from'] ) ) );
			printf( '<input type="text" class="mns-date-input" name="to" value="%s" placeholder="تا" /> ', esc_attr( MNS_Admin_Ui::jalali_ymd_input( $range['to'] ) ) );
			submit_button( 'اعمال', '', 'filter_action', false );
		}
		echo '</form>';
		echo '<p class="description">بازهٔ شمسی: ' . esc_html( $range['label'] ) . ' · کش ۵ دقیقه برای کوئری‌های سنگین.</p>';

		$catalog = MNS_Admin_Finance_Reports::catalog();
		foreach ( $catalog as $key => $meta ) {
			$pack = MNS_Admin_Finance_Reports::get( $key, $range );
			$csv  = wp_nonce_url(
				add_query_arg(
					array(
						'page'       => MNS_Admin_Menu::SLUG_FINANCE,
						'tab'        => 'reports',
						'mns_dl' => 'report_' . $key,
						'range'      => $range['range'],
						'from'       => $range['from'],
						'to'         => $range['to'],
					),
					admin_url( 'admin.php' )
				),
				'mns_export_report'
			);
			echo '<div class="postbox mns-box mns-box--full"><div class="postbox-header"><h2>' . esc_html( (string) ( $pack['title'] ?? $meta['title'] ) ) . '</h2></div><div class="inside">';
			echo '<p class="mns-lead">' . esc_html( (string) ( $pack['blurb'] ?? $meta['blurb'] ) ) . ' <a class="button button-small" href="' . esc_url( $csv ) . '">CSV</a></p>';
			$series = is_array( $pack['series'] ?? null ) ? $pack['series'] : array();
			if ( $series ) {
				echo MNS_Admin_Finance_Reports::bars_svg( $series, (string) ( $pack['title'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				$series_sum = 0;
				foreach ( $series as $p ) {
					$series_sum += (int) ( $p['value'] ?? 0 );
				}
				echo '<p class="mns-muted">جمع نمودار: ' . esc_html( MNS_Admin_Ui::fa_n( $series_sum ) ) . ' · جمع جدول: ' . esc_html( MNS_Admin_Ui::fa_n( (int) ( $pack['total'] ?? 0 ) ) ) . '</p>';
			}
			$cols = is_array( $pack['columns'] ?? null ) ? $pack['columns'] : array();
			$rows = is_array( $pack['rows'] ?? null ) ? $pack['rows'] : array();
			echo '<table class="widefat striped"><thead><tr>';
			foreach ( $cols as $c ) {
				echo '<th>' . esc_html( (string) $c ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			if ( ! $rows ) {
				echo '<tr><td colspan="' . esc_attr( (string) max( 1, count( $cols ) ) ) . '">';
				MNS_Admin_Ui::empty_state( 'داده‌ای در این بازه نیست.' );
				echo '</td></tr>';
			} else {
				foreach ( $rows as $row ) {
					echo '<tr>';
					foreach ( (array) $row as $i => $cell ) {
						$col_name = (string) ( $cols[ $i ] ?? '' );
						$money_cols = array( 'درآمد', 'میانگین', 'درآمد سهم' );
						if ( is_int( $cell ) || is_float( $cell ) || ( is_string( $cell ) && preg_match( '/^\d+$/', $cell ) ) ) {
							$n = (int) $cell;
							$disp = in_array( $col_name, $money_cols, true )
								? MNS_Admin_Ui::money( $n )
								: MNS_Admin_Ui::fa_n( $n );
							echo '<td>' . esc_html( $disp ) . '</td>';
						} else {
							$txt = (string) $cell;
							if ( class_exists( 'MNS_Format', true ) && preg_match( '/\d/', $txt ) ) {
								$txt = MNS_Format::digits( $txt );
							}
							echo '<td>' . esc_html( $txt ) . '</td>';
						}
					}
					echo '</tr>';
				}
			}
			echo '</tbody></table></div></div>';
		}
	}

	/**
	 * @param array<string,string> $range Range.
	 */
	private static function stream_report_csv( string $export, array $range ): void {
		$key  = substr( $export, 7 );
		$pack = MNS_Admin_Finance_Reports::get( $key, $range );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=mns-report-' . sanitize_file_name( $key ) . '.csv' );
		$out = fopen( 'php://output', 'w' );
		if ( ! $out ) {
			exit;
		}
		fwrite( $out, "\xEF\xBB\xBF" );
		$cols = is_array( $pack['columns'] ?? null ) ? $pack['columns'] : array();
		fputcsv( $out, $cols );
		foreach ( (array) ( $pack['rows'] ?? array() ) as $row ) {
			$line = array();
			foreach ( (array) $row as $cell ) {
				$line[] = is_scalar( $cell ) ? (string) $cell : '';
			}
			fputcsv( $out, $line );
		}
		fclose( $out );
		exit;
	}

	private static function stream_invoices_csv(): void {
		$f = MNS_Invoices_Table::filters_from_request();
		$f['p'] = 1;
		$f['per'] = 5000;
		$pack = MNS_Admin_Finance_Stats::query_invoices( $f );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=mns-invoices.csv' );
		$out = fopen( 'php://output', 'w' );
		if ( ! $out ) {
			exit;
		}
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, array( 'شماره', 'سفارش', 'بیمار', 'پرستار', 'مبلغ', 'سهم', 'وضعیت', 'صدور', 'پرداخت' ) );
		foreach ( $pack['rows'] as $r ) {
			fputcsv(
				$out,
				array(
					(string) ( $r['number'] ?? '' ),
					(string) ( $r['order_code'] ?? '' ),
					(string) ( $r['patient_name'] ?? '' ),
					(int) ( $r['nurse_user_id'] ?? 0 ),
					(int) ( $r['amount'] ?? 0 ),
					(int) ( $r['nurse_share'] ?? 0 ),
					(string) ( $r['status'] ?? '' ),
					(string) ( $r['issued_at'] ?? '' ),
					(string) ( $r['paid_at'] ?? '' ),
				)
			);
		}
		fclose( $out );
		exit;
	}

	public static function handle_pay(): void {
		if ( ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_FINANCE ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_FINANCE, 'دسترسی ندارید.', array( 'tab' => 'invoices' ) );
		}
		check_admin_referer( 'mns_finance_pay' );
		$id       = isset( $_POST['invoice_id'] ) ? (int) $_POST['invoice_id'] : 0;
		$method   = isset( $_POST['method'] ) ? sanitize_key( wp_unslash( (string) $_POST['method'] ) ) : 'cash';
		$tracking = isset( $_POST['tracking'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['tracking'] ) ) : '';
		try {
			MNS_Invoices::record_payment( $id, $method, $tracking, get_current_user_id() );
			if ( class_exists( 'MNS_Audit', true ) ) {
				MNS_Audit::log( 'pay', 'invoice', $id, null, array( 'method' => $method, 'tracking' => $tracking ) );
			}
			MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_FINANCE, 'payment_recorded', array( 'tab' => 'invoices', 'view' => 'unpaid' ) );
		} catch ( MNS_Error $e ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_FINANCE, $e->getMessage(), array( 'tab' => 'invoices' ), wp_unslash( $_POST ) );
		}
	}

	public static function handle_issue(): void {
		if ( ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_FINANCE ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_FINANCE, __( 'دسترسی ندارید.', 'medyar-nursing-services' ), array( 'tab' => 'ready' ) );
		}
		check_admin_referer( 'mns_finance_issue' );
		$oid    = isset( $_POST['order_id'] ) ? (int) $_POST['order_id'] : 0;
		$raw    = isset( $_POST['amount'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['amount'] ) ) : '';
		$raw    = preg_replace( '/[^\d]/', '', $raw );
		$amount = absint( $raw );
		try {
			$inv = MNS_Invoices::issue_for_order( $oid, get_current_user_id(), $amount );
			if ( class_exists( 'MNS_Audit', true ) ) {
				$iid = is_array( $inv ) ? (int) ( $inv['id'] ?? 0 ) : 0;
				MNS_Audit::log( 'invoice', 'order', $oid, null, array( 'invoice_id' => $iid, 'amount' => $amount ) );
			}
			MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_FINANCE, 'invoice_issued', array( 'tab' => 'invoices', 'view' => 'unpaid' ) );
		} catch ( MNS_Error $e ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_FINANCE, $e->getMessage(), array( 'tab' => 'ready' ), wp_unslash( $_POST ) );
		}
	}

	public static function handle_note(): void {
		if ( ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_FINANCE ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_FINANCE, 'دسترسی ندارید.', array( 'tab' => 'invoices' ) );
		}
		check_admin_referer( 'mns_finance_note' );
		$iid  = isset( $_POST['invoice_id'] ) ? absint( $_POST['invoice_id'] ) : 0;
		$note = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['note'] ) ) : '';
		if ( $iid && $note && class_exists( 'MNS_Notes', true ) ) {
			MNS_Notes::add( 'invoice', $iid, $note, get_current_user_id() );
		}
		if ( class_exists( 'MNS_Audit', true ) ) {
			MNS_Audit::log( 'note', 'invoice', $iid, null, array( 'note' => $note ) );
		}
		MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_FINANCE, 'saved', array( 'tab' => 'invoices' ) );
	}

	public static function handle_resolve(): void {
		if ( ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_FINANCE ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_FINANCE, 'دسترسی ندارید.', array( 'tab' => 'attention' ) );
		}
		check_admin_referer( 'mns_finance_resolve' );
		$aid  = isset( $_POST['attempt_id'] ) ? absint( $_POST['attempt_id'] ) : 0;
		$iid  = isset( $_POST['invoice_id'] ) ? absint( $_POST['invoice_id'] ) : 0;
		$note = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['note'] ) ) : '';
		if ( '' === trim( $note ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_FINANCE, 'یادداشت حل الزامی است.', array( 'tab' => 'attention' ) );
		}
		if ( class_exists( 'MNS_Notes', true ) && $iid > 0 ) {
			MNS_Notes::add( 'invoice', $iid, 'حل پیگیری پرداخت #' . $aid . ': ' . $note, get_current_user_id() );
		}
		if ( class_exists( 'MNS_Audit', true ) ) {
			MNS_Audit::log( 'resolve_attempt', 'invoice', $iid, null, array( 'attempt_id' => $aid, 'note' => $note ) );
		}
		MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_FINANCE, 'saved', array( 'tab' => 'attention' ) );
	}

	public static function handle_wallet_retry(): void {
		if ( ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_FINANCE ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_FINANCE, 'دسترسی ندارید.', array( 'tab' => 'nurses' ) );
		}
		check_admin_referer( 'mns_finance_wallet_retry' );
		$iid = isset( $_POST['invoice_id'] ) ? absint( $_POST['invoice_id'] ) : 0;
		global $wpdb;
		$inv = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . MNS_DB::table( 'invoices' ) . ' WHERE id = %d', $iid ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( ! is_array( $inv ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_FINANCE, 'فاکتور یافت نشد.', array( 'tab' => 'nurses' ) );
		}
		$nurse = (int) ( $inv['nurse_user_id'] ?? 0 );
		$share = (int) ( $inv['nurse_share'] ?? 0 );
		if ( $nurse > 0 && $share > 0 && class_exists( 'MNS_Nurse_Wallet', true ) ) {
			MNS_Nurse_Wallet::on_share_credited( $nurse, $share, $iid );
		}
		if ( class_exists( 'MNS_Audit', true ) ) {
			MNS_Audit::log( 'wallet_retry', 'invoice', $iid, null, array( 'nurse' => $nurse, 'share' => $share ) );
		}
		MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_FINANCE, 'saved', array( 'tab' => 'nurses' ) );
	}
}
