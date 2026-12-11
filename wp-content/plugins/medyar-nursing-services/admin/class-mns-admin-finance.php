<?php
/**
 * Finance & reports admin (RUN-J tabs).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Admin_Finance {

	public const TABS = array(
		'overview'  => 'درآمد',
		'invoices'  => 'فاکتورها',
		'nurses'    => 'تسویه با پرستاران',
		'attention' => 'مشکلات پرداخت',
		'reports'   => 'گزارش عملیات',
	);

	/** Legacy tab → new tab. */
	private const LEGACY = array(
		'unpaid' => 'invoices',
		'ready'  => 'invoices',
		'share'  => 'nurses',
	);

	/** One line under the tabs: what this screen is for. */
	private const LEADS = array(
		'overview'  => 'پولی که در بازه‌ی انتخابی از فاکتورهای پرداخت‌شده دریافت شده است.',
		'invoices'  => 'همه‌ی فاکتورها، و سفارش‌های تمام‌شده‌ای که هنوز فاکتور ندارند.',
		'nurses'    => 'سهم هر پرستار: چقدر به کیف پول او واریز شده و چقدر مانده است.',
		'attention' => 'اعتراض بیماران به مبلغ، و پرداخت‌ها و واریزهایی که کامل انجام نشده‌اند.',
		'reports'   => 'گزارش‌های غیرمالی و ترکیبی: وضعیت سفارش‌ها، لغو، سرعت، پوشش و عملکرد.',
	);

	/** @var MNS_Invoices_Table|null */
	private static $table = null;

	public static function boot(): void {
		add_action( 'admin_post_mns_finance_pay', array( __CLASS__, 'handle_pay' ) );
		add_action( 'admin_post_mns_finance_issue', array( __CLASS__, 'handle_issue' ) );
		add_action( 'admin_post_mns_finance_note', array( __CLASS__, 'handle_note' ) );
		add_action( 'admin_post_mns_finance_resolve', array( __CLASS__, 'handle_resolve' ) );
		add_action( 'admin_post_mns_finance_dispute', array( __CLASS__, 'handle_dispute' ) );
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
		if ( isset( $_GET['mns_dl'] ) && 'revenue' === sanitize_key( (string) $_GET['mns_dl'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			check_admin_referer( 'mns_export_revenue' );
			self::stream_revenue_csv();
			return;
		}
		$tab = self::current_tab();
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( MNS_Admin_Menu::SLUG_FINANCE === $page && 'reports' === $tab ) {
			$args = array();
			foreach ( array( 'range', 'from', 'to' ) as $key ) {
				if ( isset( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					$args[ $key ] = sanitize_text_field( wp_unslash( (string) $_GET[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				}
			}
			wp_safe_redirect( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_REPORTS, $args ) );
			exit;
		}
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
		if ( $req && isset( self::LEGACY[ $req ] ) ) {
			$args = array( 'tab' => self::LEGACY[ $req ] );
			if ( 'ready' === $req || 'unpaid' === $req ) {
				$args['view'] = $req;
			}
			wp_safe_redirect( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_FINANCE, $args ) );
			exit;
		}

		MNS_Admin_Ui::header(
			'مالی',
			array(
				array( 'label' => 'سفارش‌ها', 'url' => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR ) ),
			)
		);
		self::render_tabs( $tab );
		echo '<div class="mns-tab-body mns-fin">';
		MNS_Admin_Ui::lead( self::LEADS[ $tab ] );
		if ( 'overview' === $tab ) {
			self::render_revenue();
		} elseif ( 'invoices' === $tab ) {
			self::render_invoices();
		} elseif ( 'nurses' === $tab ) {
			self::render_nurses();
		} elseif ( 'attention' === $tab ) {
			self::render_attention();
		}
		echo '</div>';
		MNS_Admin_Ui::footer();
	}

	/** Tabs; a number marks the work waiting behind one. */
	private static function render_tabs( string $current ): void {
		$counts  = MNS_Admin_Finance_Stats::invoice_view_counts();
		$waiting = array(
			'invoices'  => (int) $counts['unpaid'] + (int) $counts['ready'],
			'attention' => ( class_exists( 'MNS_Payments', true ) ? count( MNS_Payments::list_attention( 200 ) ) : 0 ) + (int) $counts['followup'] + MNS_Invoice_Disputes::open_count(),
		);
		echo '<nav class="nav-tab-wrapper wp-clearfix mns-tabs" aria-label="بخش‌های مالی">';
		foreach ( self::TABS as $slug => $label ) {
			if ( 'reports' === $slug ) {
				continue; // «گزارش عملیات» has its own sidebar entry (MNS_Admin_Reports).
			}
			$n = (int) ( $waiting[ $slug ] ?? 0 );
			printf(
				'<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s%5$s</a>',
				esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_FINANCE, array( 'tab' => $slug ) ) ),
				$slug === $current ? ' nav-tab-active' : '',
				$slug === $current ? ' aria-current="page"' : '',
				esc_html( $label ),
				$n > 0 ? ' <span class="mns-fin-bub' . ( 'attention' === $slug ? ' is-bad' : '' ) . '">' . esc_html( MNS_Admin_Ui::fa_n( $n ) ) . '</span>' : ''
			);
		}
		echo '</nav>';
	}

	/* ---------------------------------------------------------------- «درآمد» */

	/** The chosen period, comparison, step and figure, from the address bar. */
	private static function revenue_state(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$get = static function ( string $key, string $default = '' ): string {
			return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_GET[ $key ] ) ) : $default;
		};
		// phpcs:enable
		$choice = sanitize_key( $get( 'range', '30d' ) );
		$choice = isset( self::ranges()[ $choice ] ) ? $choice : '30d';
		$range  = MNS_Admin_Finance_Stats::resolve_range(
			array(
				'range' => $choice,
				'from'  => $get( 'from' ),
				'to'    => $get( 'to' ),
			)
		);
		$metric = sanitize_key( $get( 'metric', 'total' ) );
		return array(
			'choice'   => $choice,
			'range'    => $range,
			'compare'  => 'year' === $get( 'compare' ) ? 'year' : 'prev',
			'interval' => sanitize_key( $get( 'interval' ) ),
			'metric'   => isset( self::metrics()[ $metric ] ) ? $metric : 'total',
		);
	}

	/** @return array<string,string> */
	private static function ranges(): array {
		return array(
			'today'      => 'امروز',
			'7d'         => '۷ روز',
			'30d'        => '۳۰ روز',
			'month'      => 'این ماه',
			'prev_month' => 'ماه قبل',
			'year'       => 'امسال',
			'custom'     => 'دلخواه',
		);
	}

	/** @return array<string,array{label:string,unit:string}> */
	private static function metrics(): array {
		return array(
			'total'  => array( 'label' => 'کل دریافتی', 'unit' => 'تومان' ),
			'share'  => array( 'label' => 'سهم پرستاران', 'unit' => 'تومان' ),
			'margin' => array( 'label' => 'درآمد مدیار', 'unit' => 'تومان' ),
			'count'  => array( 'label' => 'فاکتورهای پرداخت‌شده', 'unit' => 'فاکتور' ),
			'avg'    => array( 'label' => 'میانگین هر فاکتور', 'unit' => 'تومان' ),
		);
	}

	/** A link to this screen with some choices changed. */
	private static function state_url( array $state, array $change = array() ): string {
		$args = array(
			'tab'      => 'overview',
			'range'    => $state['choice'],
			'compare'  => $state['compare'],
			'metric'   => $state['metric'],
			'interval' => $state['interval'],
		);
		if ( 'custom' === $state['choice'] ) {
			$args['from'] = $state['range']['from'];
			$args['to']   = $state['range']['to'];
		}
		$args = array_merge( $args, $change );
		return MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_FINANCE, array_filter( $args, 'strlen' ) );
	}

	/** A row of choices where one is on. */
	private static function segments( array $options, string $current, callable $url, string $label ): void {
		echo '<span class="mns-seg" role="group" aria-label="' . esc_attr( $label ) . '">';
		foreach ( $options as $key => $text ) {
			printf(
				'<a href="%1$s"%2$s>%3$s</a>',
				esc_url( $url( (string) $key ) ),
				(string) $key === $current ? ' class="is-on" aria-current="true"' : '',
				esc_html( $text )
			);
		}
		echo '</span>';
	}

	private static function render_revenue(): void {
		$state  = self::revenue_state();
		$report = MNS_Admin_Finance_Revenue::report( $state['range'], $state['interval'], $state['compare'] );
		$metric = $state['metric'];
		$meta   = self::metrics()[ $metric ];

		/* the period */
		echo '<div class="mns-fin-card mns-fin-period"><strong>بازه</strong>';
		self::segments(
			self::ranges(),
			$state['choice'],
			static function ( string $key ) use ( $state ): string {
				$change = array( 'range' => $key, 'interval' => '' );
				if ( 'custom' === $key ) {
					$change['from'] = $state['range']['from'];
					$change['to']   = $state['range']['to'];
				} else {
					$change['from'] = '';
					$change['to']   = '';
				}
				return self::state_url( $state, $change );
			},
			'بازه‌ی زمانی'
		);
		echo '<form method="get" class="mns-fin-period__form">';
		$keep = array(
			'page'     => MNS_Admin_Menu::SLUG_FINANCE,
			'tab'      => 'overview',
			'range'    => $state['choice'],
			'metric'   => $metric,
			'interval' => $state['interval'],
		);
		foreach ( $keep as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" />';
		}
		if ( 'custom' === $state['choice'] ) {
			printf( '<label>از <input type="text" class="mns-date-input" name="from" dir="ltr" value="%s" /></label>', esc_attr( MNS_Admin_Ui::jalali_ymd_input( $report['from'] ) ) );
			printf( '<label>تا <input type="text" class="mns-date-input" name="to" dir="ltr" value="%s" /></label>', esc_attr( MNS_Admin_Ui::jalali_ymd_input( $report['to'] ) ) );
		}
		echo '<label for="compare">مقایسه با</label> ';
		MNS_Admin_Ui::keyed_select( 'compare', MNS_Admin_Finance_Revenue::COMPARE, $state['compare'], 'mns-autosubmit' );
		if ( 'custom' === $state['choice'] ) {
			submit_button( 'اعمال', 'secondary', '', false );
		}
		echo '</form>';
		echo '<span class="mns-fin-period__dates">' . esc_html( self::period_text( $report['from'], $report['to'] ) ) . '</span></div>';

		/* the summary: choosing a figure draws it below */
		$cur  = $report['current'];
		$prev = $report['previous'];
		echo '<h2 class="mns-fin-title">خلاصه</h2><div class="mns-fin-card mns-tiles">';
		foreach ( self::metrics() as $key => $m ) {
			$change = MNS_Admin_Finance_Revenue::change( (int) $cur[ $key ], (int) $prev[ $key ] );
			printf(
				'<a class="mns-tile%1$s" href="%2$s"%3$s>',
				$key === $metric ? ' is-on' : '',
				esc_url( self::state_url( $state, array( 'metric' => $key ) ) ),
				$key === $metric ? ' aria-current="true"' : ''
			);
			echo '<span class="mns-tile__label">' . esc_html( 'margin' === $key ? 'درآمد مدیار (دریافتی منهای سهم)' : $m['label'] ) . '</span>';
			echo '<span class="mns-tile__value">' . esc_html( MNS_Admin_Ui::money_num( $cur[ $key ] ) ) . ' <small>' . esc_html( $m['unit'] ) . '</small></span>';
			echo '<span class="mns-tile__meta">';
			if ( null === $change ) {
				echo '<span class="mns-chg">بدون مقایسه</span>';
			} else {
				$tone = $change > 0 ? ' is-up' : ( $change < 0 ? ' is-down' : '' );
				echo '<span class="mns-chg' . esc_attr( $tone ) . '">' . esc_html( ( $change > 0 ? '▲ ' : ( $change < 0 ? '▼ ' : '' ) ) . MNS_Admin_Ui::fa_n( abs( $change ) ) . '٪' ) . '</span>';
			}
			echo ' قبل: ' . esc_html( MNS_Admin_Ui::money_num( $prev[ $key ] ) ) . '</span></a>';
		}
		echo '</div>';

		/* still to be received */
		$open = $report['open'];
		if ( $open['count'] > 0 ) {
			echo '<div class="mns-fin-card mns-fin-open"><span>هنوز دریافت نشده (همه‌ی زمان‌ها):</span><strong>' . esc_html( MNS_Admin_Ui::money( $open['amount'] ) ) . '</strong><span>در ' . esc_html( MNS_Admin_Ui::fa_n( $open['count'] ) ) . ' فاکتور باز</span>';
			echo '<a href="' . esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_FINANCE, array( 'tab' => 'invoices', 'view' => 'unpaid' ) ) ) . '">دیدن فاکتورها</a></div>';
		}

		/* the trend */
		echo '<div class="mns-fin-head"><h2 class="mns-fin-title">روند «' . esc_html( $meta['label'] ) . '»</h2><span class="mns-fin-head__end"><span class="mns-muted">با زدن هر کارت بالا، نمودار همان را نشان می‌دهد.</span>';
		self::segments(
			MNS_Admin_Finance_Revenue::INTERVALS,
			$report['interval'],
			static function ( string $key ) use ( $state ): string {
				return self::state_url( $state, array( 'interval' => $key ) );
			},
			'فاصله‌ی نمودار'
		);
		echo '</span></div><div class="mns-fin-card mns-fin-chart">';
		echo '<p class="mns-fin-legend"><span><i></i>این دوره: ' . esc_html( MNS_Admin_Ui::money_num( $cur[ $metric ] ) . ' ' . $meta['unit'] ) . '</span>';
		echo '<span><i class="is-prev"></i>' . esc_html( MNS_Admin_Finance_Revenue::COMPARE[ $report['compare'] ] . ': ' . MNS_Admin_Ui::money_num( $prev[ $metric ] ) . ' ' . $meta['unit'] ) . '</span></p>';
		echo '<div class="mns-fin-scroll">' . self::trend_svg( $report['buckets'], $report['prev_buckets'], $metric, $meta ) . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		/* how it was paid */
		echo '<h2 class="mns-fin-title">روش پرداخت</h2><div class="mns-fin-methods">';
		foreach ( $report['methods'] as $m ) {
			$pct = $cur['total'] > 0 ? (int) round( 100 * $m['total'] / $cur['total'] ) : 0;
			echo '<div class="mns-fin-card mns-fin-method"><span>' . esc_html( $m['label'] ) . '</span>';
			echo '<strong>' . esc_html( MNS_Admin_Ui::money( $m['total'] ) ) . '</strong>';
			echo '<span class="mns-muted">' . esc_html( MNS_Admin_Ui::fa_n( $pct ) . '٪ · ' . MNS_Admin_Ui::fa_n( $m['count'] ) . ' فاکتور' ) . '</span>';
			echo '<progress max="100" value="' . esc_attr( (string) $pct ) . '" aria-hidden="true"></progress></div>';
		}
		echo '</div>';

		/* the numbers */
		$heads = array( 'day' => 'روز', 'week' => 'هفته', 'month' => 'ماه' );
		$csv   = wp_nonce_url( self::state_url( $state, array( 'interval' => $report['interval'], 'mns_dl' => 'revenue' ) ), 'mns_export_revenue' );
		echo '<div class="mns-fin-head"><h2 class="mns-fin-title">جزئیات به تفکیک ' . esc_html( $heads[ $report['interval'] ] ) . '</h2>';
		echo '<span class="mns-fin-head__end"><a class="button" href="' . esc_url( $csv ) . '"><span class="dashicons dashicons-download" aria-hidden="true"></span> خروجی CSV</a></span></div>';
		echo '<div class="mns-fin-scroll"><table class="widefat striped mns-fin-table"><thead><tr><th>تاریخ</th><th>تعداد فاکتور</th><th>دریافتی</th><th>سهم پرستاران</th><th>درآمد مدیار</th></tr></thead><tbody>';
		foreach ( array_reverse( $report['buckets'] ) as $b ) {
			echo '<tr><td>';
			if ( $b['count'] > 0 ) {
				$url = MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_FINANCE, array( 'tab' => 'invoices', 'view' => 'paid', 'date_from' => $b['from'], 'date_to' => $b['to'] ) );
				echo '<a href="' . esc_url( $url ) . '"><strong>' . esc_html( $b['label'] ) . '</strong></a>';
			} else {
				echo esc_html( $b['label'] );
			}
			echo '</td><td>' . esc_html( MNS_Admin_Ui::fa_n( $b['count'] ) ) . '</td>';
			echo '<td><strong>' . esc_html( MNS_Admin_Ui::money( $b['total'] ) ) . '</strong></td>';
			echo '<td>' . esc_html( MNS_Admin_Ui::money( $b['share'] ) ) . '</td>';
			echo '<td>' . esc_html( MNS_Admin_Ui::money( $b['margin'] ) ) . '</td></tr>';
		}
		echo '</tbody><tfoot><tr><td>جمع بازه</td><td>' . esc_html( MNS_Admin_Ui::fa_n( $cur['count'] ) ) . '</td><td>' . esc_html( MNS_Admin_Ui::money( $cur['total'] ) ) . '</td><td>' . esc_html( MNS_Admin_Ui::money( $cur['share'] ) ) . '</td><td>' . esc_html( MNS_Admin_Ui::money( $cur['margin'] ) ) . '</td></tr></tfoot></table></div>';
	}

	/** «۶ آبان ۱۴۰۵ تا ۵ آذر ۱۴۰۵». */
	private static function period_text( string $from, string $to ): string {
		$one = static function ( string $ymd ): string {
			list( $y, $m, $d ) = array_map( 'intval', explode( '-', $ymd ) );
			$j = MNS_Format::g2j( $y, $m, $d );
			return MNS_Format::digits( $j[2] . ' ' . MNS_Format::month_names()[ $j[1] ] . ' ' . $j[0] );
		};
		return $from === $to ? $one( $from ) : $one( $from ) . ' تا ' . $one( $to );
	}

	/** A round step so that four of them reach the largest value. */
	private static function axis_step( int $max ): int {
		$raw = max( 1, $max / 4 );
		$pow = (int) pow( 10, (int) floor( log10( $raw ) ) );
		foreach ( array( 1, 2, 2.5, 5, 10 ) as $f ) {
			$step = (int) ceil( $f * $pow );
			if ( $step >= $raw ) {
				return $step;
			}
		}
		return (int) ceil( $raw );
	}

	private static function axis_label( int $value ): string {
		if ( $value >= 1000000 ) {
			return MNS_Format::digits( str_replace( '.', '٫', (string) round( $value / 1000000, 2 ) ) ) . ' م';
		}
		if ( $value >= 10000 ) {
			return MNS_Format::digits( (string) round( $value / 1000, 1 ) ) . ' هزار';
		}
		return MNS_Format::digits( (string) $value );
	}

	/**
	 * Two lines over the same steps: this period (solid) and the earlier one (dashed). Time runs right to left.
	 *
	 * @param array<int,array<string,mixed>> $now    Buckets, oldest first.
	 * @param array<int,array<string,mixed>> $before Earlier buckets, aligned by position.
	 * @param string                         $metric Key of the drawn figure.
	 * @param array{label:string,unit:string} $meta  Its name and unit.
	 */
	public static function trend_svg( array $now, array $before, string $metric, array $meta ): string {
		$n = count( $now );
		if ( ! $n ) {
			return '';
		}
		$w   = 1100;
		$h   = 260;
		$l   = 16;
		$r   = 78;
		$t   = 14;
		$b   = 30;
		$iw  = $w - $l - $r;
		$ih  = $h - $t - $b;
		$max = 0;
		foreach ( array( $now, array_slice( $before, 0, $n ) ) as $series ) {
			foreach ( $series as $p ) {
				$max = max( $max, (int) $p[ $metric ] );
			}
		}
		$step = self::axis_step( $max );
		$top  = $step * 4;
		$x    = static function ( int $i ) use ( $n, $l, $iw ): float {
			return $n < 2 ? $l + $iw / 2 : $l + $iw * $i / ( $n - 1 ); // time runs left to right.
		};
		$y    = static function ( int $v ) use ( $t, $ih, $top ): float {
			return $t + $ih - $ih * max( 0, $v ) / $top;
		};
		$out = sprintf( '<svg class="mns-fin-svg" viewBox="0 0 %d %d" direction="rtl" role="img" aria-label="%s">', $w, $h, esc_attr( 'نمودار ' . $meta['label'] ) );
		for ( $k = 0; $k <= 4; $k++ ) {
			$gy   = $y( $step * $k );
			$out .= sprintf( '<line class="mns-fin-svg__grid" x1="%d" x2="%d" y1="%.1f" y2="%.1f"/>', $l, $l + $iw, $gy, $gy );
			$out .= sprintf( '<text x="%d" y="%.1f" text-anchor="start">%s</text>', $w - 8, $gy + 4, esc_html( self::axis_label( $step * $k ) ) );
		}
		$every = max( 1, (int) ceil( $n / 8 ) );
		foreach ( $now as $i => $p ) {
			/* every few steps, counted from the newest so that today is always named */
			if ( 0 === ( $n - 1 - $i ) % $every ) {
				// the text is right-to-left: «end» is its left edge, «start» its right edge.
				$anchor = $n > 1 && 0 === $i ? 'end' : ( $n > 1 && $n - 1 === $i ? 'start' : 'middle' );
				$out   .= sprintf( '<text x="%.1f" y="%d" text-anchor="%s">%s</text>', $x( $i ), $h - 8, $anchor, esc_html( $p['label'] ) );
			}
		}
		$line = static function ( array $series ) use ( $n, $x, $y, $metric ): string {
			$points = array();
			foreach ( array_slice( $series, 0, $n ) as $i => $p ) {
				$points[] = sprintf( '%.1f,%.1f', $x( $i ), $y( (int) $p[ $metric ] ) );
			}
			return implode( ' ', $points );
		};
		$out .= '<polyline class="mns-fin-svg__prev" points="' . esc_attr( $line( $before ) ) . '"/>';
		$out .= '<polyline class="mns-fin-svg__now" points="' . esc_attr( $line( $now ) ) . '"/>';
		foreach ( $now as $i => $p ) {
			$title = $p['label'] . ': ' . MNS_Admin_Ui::money_num( $p[ $metric ] ) . ' ' . $meta['unit'];
			if ( isset( $before[ $i ] ) ) {
				$title .= ' — قبل (' . $before[ $i ]['label'] . '): ' . MNS_Admin_Ui::money_num( $before[ $i ][ $metric ] );
			}
			$out .= sprintf( '<circle class="mns-fin-svg__dot" cx="%.1f" cy="%.1f" r="%d"><title>%s</title></circle>', $x( $i ), $y( (int) $p[ $metric ] ), $n > 45 ? 2 : 4, esc_html( $title ) );
		}
		return $out . '</svg>';
	}

	private static function stream_revenue_csv(): void {
		if ( ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_FINANCE ) ) {
			wp_die( esc_html__( 'دسترسی ندارید.', 'medyar-nursing-services' ), '', array( 'response' => 403 ) );
		}
		$state  = self::revenue_state();
		$report = MNS_Admin_Finance_Revenue::report( $state['range'], $state['interval'], $state['compare'] );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=mns-revenue-' . $report['from'] . '_' . $report['to'] . '.csv' );
		$out = fopen( 'php://output', 'w' );
		if ( ! $out ) {
			exit;
		}
		fwrite( $out, "ï»¿" );
		fputcsv( $out, array( 'تاریخ', 'از', 'تا', 'تعداد فاکتور', 'دریافتی (تومان)', 'سهم پرستاران', 'درآمد مدیار' ) );
		foreach ( $report['buckets'] as $b ) {
			fputcsv( $out, array( $b['label'], MNS_Admin_Ui::jalali_ymd_input( $b['from'] ), MNS_Admin_Ui::jalali_ymd_input( $b['to'] ), $b['count'], $b['total'], $b['share'], $b['margin'] ) );
		}
		fclose( $out );
		exit;
	}

	/** Finished orders without an invoice (a view of the invoices tab). */
	private static function render_ready(): void {
		if ( ! self::$table ) {
			self::$table = new MNS_Invoices_Table();
		}
		self::$table->views();
		echo '<div class="clear"></div>';
		$rows = MNS_Admin_Finance_Stats::ready_to_issue( 50 );
		echo '<p class="description">مبلغ پیشنهادی از هزینه‌ی پایه، خدمات اضافه و اقلام مصرفی حساب شده است؛ پیش از صدور آن را بررسی کنید.</p>';
		echo '<div class="mns-fin-scroll"><table class="widefat striped"><thead><tr><th>کد</th><th>خدمت</th><th>بیمار</th><th>پیشنهاد</th><th>صدور</th></tr></thead><tbody>';
		foreach ( $rows as $o ) {
			$sug = MNS_Admin_Finance_Stats::suggested_amount( $o );
			$oid = (int) ( $o['id'] ?? 0 );
			echo '<tr>';
			echo '<td dir="ltr"><a href="' . esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR, array( 'action' => 'view', 'id' => $oid ) ) ) . '">' . esc_html( MNS_Admin_Ui::code( $o['code'] ?? '' ) ) . '</a></td>';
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
			MNS_Admin_Ui::empty_state( 'سفارشی منتظر صدور فاکتور نیست.' );
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	private static function render_invoices(): void {
		if ( 'ready' === MNS_Invoices_Table::filters_from_request()['view'] ) {
			self::render_ready();
			return;
		}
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
		echo '<p class="mns-totals"><strong>جمع این فهرست:</strong> مبلغ ' . esc_html( MNS_Admin_Ui::money( self::$table->sum_amount ) ) . ' · سهم پرستاران ' . esc_html( MNS_Admin_Ui::money( self::$table->sum_share ) ) . '</p>';

		// Inline pay forms for unpaid rows.
		foreach ( self::$table->items as $item ) {
			if ( 'unpaid' !== (string) ( $item['status'] ?? '' ) ) {
				continue;
			}
			$id = (int) $item['id'];
			echo '<div id="mns-pay-' . $id . '" class="postbox mns-box mns-pay-box"><div class="postbox-header"><h2>ثبت پرداخت</h2><a class="mns-box__link" href="#">بستن</a></div><div class="inside">';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'mns_finance_pay' );
			echo '<input type="hidden" name="action" value="mns_finance_pay" />';
			echo '<input type="hidden" name="invoice_id" value="' . esc_attr( (string) $id ) . '" />';
			echo '<p>فاکتور <bdi dir="ltr"><strong>' . esc_html( (string) ( $item['number'] ?? '' ) ) . '</strong></bdi></p>';
			echo '<p class="description">برای پرداخت زرین‌پالی که خودکار ثبت نشده است. سهم پرستار به کیف پولش واریز می‌شود.</p>';
			echo '<input type="text" name="tracking" placeholder="کد پیگیری زرین‌پال" class="regular-text" /> ';
			submit_button( 'ثبت', 'primary small', 'submit', false, array( 'data-mns-confirm' => 'پرداخت ثبت شود؟' ) );
			echo '</form></div></div>';
		}
	}

	private static function render_nurses(): void {
		$choice = isset( $_GET['range'] ) ? sanitize_key( (string) $_GET['range'] ) : 'month'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$ranges = array_diff_key( self::ranges(), array( 'custom' => true ) );
		$choice = isset( $ranges[ $choice ] ) ? $choice : 'month';
		$range  = MNS_Admin_Finance_Stats::resolve_range( array( 'range' => $choice ) );
		global $wpdb;
		$it = MNS_DB::table( 'invoices' );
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
					COALESCE(SUM(CASE WHEN i.status = 'unpaid' THEN i.nurse_share ELSE 0 END),0) AS pending_patient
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

		echo '<div class="mns-fin-card mns-fin-period"><strong>بازه</strong>';
		self::segments(
			$ranges,
			$choice,
			static function ( string $key ): string {
				return MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_FINANCE, array( 'tab' => 'nurses', 'range' => $key ) );
			},
			'بازه‌ی زمانی'
		);
		echo '<span class="mns-fin-period__dates">' . esc_html( self::period_text( $range['from'], $range['to'] ) ) . '</span></div>';
		echo '<div class="mns-fin-scroll"><table class="widefat striped mns-fin-table"><thead><tr><th>پرستار</th><th>خدمت</th><th>سهم کل</th><th>واریز شده به کیف پول</th><th>منتظر پرداخت بیمار</th><th>موجودی کیف</th></tr></thead><tbody>';
		$money_chip = static function ( int $amount, string $tone ): string {
			return $amount > 0 ? '<span class="mns-fin-chip is-' . esc_attr( $tone ) . '">' . esc_html( MNS_Admin_Ui::money( $amount ) ) . '</span>' : '<span class="mns-muted">—</span>';
		};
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
				$url = MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_FINANCE, array( 'tab' => 'invoices', 'view' => 'all', 'nurse_id' => $uid ) );
				echo '<tr>';
				echo '<td><a href="' . esc_url( $url ) . '"><strong>' . esc_html( MNS_Admin_Ui::nurse_display_name( $uid ) ) . '</strong></a></td>';
				echo '<td>' . esc_html( MNS_Admin_Ui::fa_n( (int) ( $r['services'] ?? 0 ) ) ) . '</td>';
				echo '<td><strong>' . esc_html( MNS_Admin_Ui::money( (int) ( $r['share_total'] ?? 0 ) ) ) . '</strong></td>';
				echo '<td>' . $money_chip( (int) ( $r['credited'] ?? 0 ), 'ok' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '<td>' . $money_chip( (int) ( $r['pending_patient'] ?? 0 ), 'wait' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '<td>' . esc_html( null === $bal ? '—' : MNS_Admin_Ui::money( $bal ) ) . '</td>';
				echo '</tr>';
			}
		}
		if ( empty( $rows ) ) {
			echo '<tr><td colspan="7">';
			MNS_Admin_Ui::empty_state( 'داده‌ای در این بازه نیست.' );
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	private static function render_attention(): void {
		$items    = class_exists( 'MNS_Payments', true ) ? MNS_Payments::list_attention( 100 ) : array();
		$problems = array(
			'paid_duplicate'  => array( 'پرداخت تکراری', 'برای فاکتوری که قبلاً پرداخت شده، پول دوم هم گرفته شده است. مبلغ اضافه را به بیمار برگردانید.' ),
			'amount_mismatch' => array( 'مغایرت مبلغ', 'مبلغ تأییدشده‌ی درگاه با فاکتور یکی نیست. در پنل درگاه بررسی کنید.' ),
			'paid_error'      => array( 'خطای ثبت پرداخت', 'پول بیمار گرفته شده ولی کامل ثبت نشده است. فاکتور و کیف پول او را بررسی کنید.' ),
			'processing'      => array( 'ثبت نیمه‌تمام', 'ثبت پرداخت تمام نشده است. اگر چند دقیقه گذشته، فاکتور و کیف پول بیمار را بررسی کنید.' ),
		);
		$numbers = array();
		$ids     = array_values( array_unique( array_filter( array_map( 'intval', array_column( $items, 'invoice_id' ) ) ) ) );
		if ( $ids ) {
			global $wpdb;
			$table = MNS_DB::table( 'invoices' );
			$found = $wpdb->get_results( "SELECT id, number FROM {$table} WHERE id IN (" . implode( ',', $ids ) . ')', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
			foreach ( (array) $found as $inv ) {
				$numbers[ (int) $inv['id'] ] = (string) $inv['number'];
			}
		}
		self::render_disputes();

		echo '<h2 class="mns-fin-title">پرداخت‌های مشکل‌دار</h2>';
		echo '<p class="description">«ثبت نتیجه» فقط یادداشت شما را نگه می‌دارد و وضعیت پرداخت را تغییر نمی‌دهد.</p>';
		echo '<div class="mns-fin-scroll"><table class="widefat striped mns-fin-table"><thead><tr><th>فاکتور</th><th>مشکل</th><th>یعنی چه و چه کنم</th><th>مبلغ</th><th>زمان</th><th>اقدام</th></tr></thead><tbody>';
		foreach ( $items as $row ) {
			$st      = (string) ( $row['status'] ?? '' );
			$id      = (int) ( $row['id'] ?? 0 );
			$iid     = (int) ( $row['invoice_id'] ?? 0 );
			$problem = $problems[ $st ] ?? array( $st, '' );
			$number  = (string) ( $numbers[ $iid ] ?? '' );
			echo '<tr><td>';
			if ( '' !== $number ) {
				echo '<a href="' . esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_FINANCE, array( 'tab' => 'invoices', 's' => $number ) ) ) . '"><code dir="ltr">' . esc_html( $number ) . '</code></a>';
			} else {
				echo '—';
			}
			$ref = (string) ( $row['ref_id'] ?? '' );
			if ( '' !== $ref ) {
				echo '<div class="mns-muted">کد مرجع: <code dir="ltr">' . esc_html( $ref ) . '</code></div>';
			}
			echo '</td>';
			echo '<td>' . MNS_Admin_Ui::flag_chip( $problem[0], 'danger' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<td class="mns-fin-explain">' . esc_html( $problem[1] );
			$authority = (string) ( $row['authority'] ?? '' );
			if ( '' !== $authority ) {
				echo '<div class="mns-muted">شناسه‌ی درگاه: <code dir="ltr">' . esc_html( $authority ) . '</code></div>';
			}
			echo '</td>';
			echo '<td><strong>' . esc_html( MNS_Admin_Ui::money( $row['amount'] ?? 0 ) ) . '</strong></td>';
			echo '<td>' . esc_html( MNS_Admin_Ui::jdate( (string) ( $row['updated_at'] ?? '' ), true ) ) . '</td>';
			echo '<td><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mns-inline-form" data-mns-ajax data-mns-ajax-remove="tr">';
			wp_nonce_field( 'mns_finance_resolve' );
			echo '<input type="hidden" name="action" value="mns_finance_resolve" />';
			echo '<input type="hidden" name="attempt_id" value="' . esc_attr( (string) $id ) . '" />';
			echo '<input type="hidden" name="invoice_id" value="' . esc_attr( (string) $iid ) . '" />';
			echo '<input type="text" name="note" required placeholder="چه کردید؟" aria-label="نتیجه‌ی بررسی" /> ';
			submit_button( 'ثبت نتیجه', 'secondary small', 'submit', false, array( 'data-mns-confirm' => 'نتیجه‌ی بررسی ثبت شود؟' ) );
			echo '</form></td></tr>';
		}
		if ( ! $items ) {
			echo '<tr><td colspan="6">';
			MNS_Admin_Ui::empty_state( 'پرداخت مشکل‌داری نیست.' );
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';

		// Nurse shares that did not reach the wallet.
		global $wpdb;
		$it = MNS_DB::table( 'invoices' );
		$fu = $wpdb->get_results( "SELECT * FROM {$it} WHERE meta LIKE '%wallet_followup%' ORDER BY id DESC LIMIT 30", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		echo '<div class="postbox mns-box mns-fin-followup"><div class="postbox-header"><h2>اعتبار ناموفق کیف پول</h2></div><div class="inside">';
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
		$method   = 'zarinpal';
		$tracking = isset( $_POST['tracking'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['tracking'] ) ) : '';
		$credit   = true; // the money reached Medyar.
		try {
			MNS_Invoices::record_payment( $id, $method, $tracking, get_current_user_id(), $credit );
			if ( class_exists( 'MNS_Audit', true ) ) {
				MNS_Audit::log( 'pay', 'invoice', $id, null, array( 'method' => $method, 'tracking' => $tracking, 'credit_nurse' => $credit ? 1 : 0 ) );
			}
			MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_FINANCE, 'payment_recorded', array( 'tab' => 'invoices', 'view' => 'unpaid' ) );
		} catch ( MNS_Error $e ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_FINANCE, $e->getMessage(), array( 'tab' => 'invoices' ), wp_unslash( $_POST ) );
		}
	}

	public static function handle_issue(): void {
		if ( ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_FINANCE ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_FINANCE, __( 'دسترسی ندارید.', 'medyar-nursing-services' ), array( 'tab' => 'invoices', 'view' => 'ready' ) );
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
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_FINANCE, $e->getMessage(), array( 'tab' => 'invoices', 'view' => 'ready' ), wp_unslash( $_POST ) );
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

	/** Patients' objections to an invoice amount, with the answer form. */
	private static function render_disputes(): void {
		$rows = MNS_Invoice_Disputes::open_list();
		echo '<h2 class="mns-fin-title">اعتراض بیماران به مبلغ</h2>';
		echo '<p class="description">تا وقتی رسیدگی نکنید، بیمار نمی‌تواند این فاکتور را بپردازد. اگر مبلغ درست است، «مبلغ اصلاح‌شده» را خالی بگذارید. پس از ثبت، فاکتور باز می‌شود و پیامک لینک پرداخت فرستاده می‌شود.</p>';
		echo '<div class="mns-fin-scroll"><table class="widefat striped mns-fin-table mns-fin-disputes"><thead><tr><th>فاکتور و بیمار</th><th>اعتراض بیمار</th><th>مبلغ فاکتور</th><th>زمان ثبت</th><th>رسیدگی</th></tr></thead><tbody>';
		global $wpdb;
		$ot = MNS_DB::table( 'orders' );
		foreach ( $rows as $inv ) {
			$id      = (int) $inv['id'];
			$dispute = (array) $inv['dispute'];
			$order   = $wpdb->get_row( $wpdb->prepare( "SELECT code, contact_phone FROM {$ot} WHERE id = %d", (int) $inv['order_id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$user    = get_userdata( (int) $inv['account_user_id'] );
			echo '<tr><td><a href="' . esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_FINANCE, array( 'tab' => 'invoices', 's' => (string) $inv['number'] ) ) ) . '"><code dir="ltr">' . esc_html( (string) $inv['number'] ) . '</code></a>';
			echo '<div><strong>' . esc_html( $user ? (string) $user->display_name : '—' ) . '</strong></div>';
			if ( $order && '' !== (string) $order['contact_phone'] ) {
				echo '<div class="mns-muted"><a href="' . esc_url( 'tel:' . preg_replace( '/\D+/', '', (string) $order['contact_phone'] ) ) . '" dir="ltr">' . esc_html( MNS_Admin_Ui::phone( (string) $order['contact_phone'] ) ) . '</a></div>';
			}
			if ( $order ) {
				echo '<div class="mns-muted">سفارش ' . esc_html( MNS_Format::digits( (string) $order['code'] ) ) . '</div>';
			}
			echo '</td><td class="mns-fin-explain">' . nl2br( esc_html( (string) ( $dispute['reason'] ?? '—' ) ) );
			if ( ! empty( $dispute['lines'] ) ) {
				echo '<ul class="mns-fin-lines">';
				foreach ( (array) $dispute['lines'] as $line ) {
					echo '<li><span>' . esc_html( (string) ( $line['title'] ?? '' ) ) . '</span><span>' . esc_html( MNS_Admin_Ui::money( (int) ( $line['total'] ?? 0 ) ) ) . '</span></li>';
				}
				echo '</ul>';
			}
			echo '</td><td><strong>' . esc_html( MNS_Admin_Ui::money( (int) $inv['amount'] ) ) . '</strong></td>';
			echo '<td>' . esc_html( MNS_Admin_Ui::jdate( (string) ( $dispute['at'] ?? $inv['updated_at'] ), true ) ) . '</td>';
			echo '<td><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mns-fin-answer">';
			wp_nonce_field( 'mns_finance_dispute' );
			echo '<input type="hidden" name="action" value="mns_finance_dispute" /><input type="hidden" name="invoice_id" value="' . esc_attr( (string) $id ) . '" />';
			echo '<input type="text" name="amount" class="mns-money" dir="ltr" inputmode="numeric" placeholder="مبلغ اصلاح‌شده (تومان)" aria-label="مبلغ اصلاح‌شده؛ خالی یعنی بدون تغییر" />';
			echo '<textarea name="note" rows="2" required maxlength="500" placeholder="نتیجه‌ی بررسی" aria-label="نتیجه‌ی بررسی"></textarea>';
			submit_button( 'ثبت و باز کردن پرداخت', 'primary small', 'submit', false, array( 'data-mns-confirm' => 'اعتراض بسته شود و فاکتور دوباره قابل پرداخت شود؟' ) );
			echo '</form></td></tr>';
		}
		if ( ! $rows ) {
			echo '<tr><td colspan="5">';
			MNS_Admin_Ui::empty_state( 'اعتراضی در انتظار رسیدگی نیست.' );
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	public static function handle_dispute(): void {
		if ( ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_FINANCE ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_FINANCE, 'دسترسی ندارید.', array( 'tab' => 'attention' ) );
		}
		check_admin_referer( 'mns_finance_dispute' );
		$id     = isset( $_POST['invoice_id'] ) ? absint( $_POST['invoice_id'] ) : 0;
		$raw    = isset( $_POST['amount'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['amount'] ) ) : '';
		$amount = (int) preg_replace( '/\D+/', '', MNS_Format::to_latin_digits( $raw ) );
		$note   = isset( $_POST['note'] ) ? wp_unslash( (string) $_POST['note'] ) : '';
		try {
			MNS_Invoice_Disputes::resolve( $id, $amount, $note, get_current_user_id() );
		} catch ( MNS_Error $e ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_FINANCE, $e->getMessage(), array( 'tab' => 'attention' ) );
		}
		// The objection is closed either way; a message that could not be sent only changes what the admin is told.
		$sent = false;
		try {
			$sent = MNS_Sms::dispute_closed( $id );
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'dispute_sms_failed', array( 'invoice_id' => $id, 'err' => $e->getMessage() ) );
		}
		MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_FINANCE, $sent ? 'dispute_closed' : 'dispute_closed_nosms', array( 'tab' => 'attention' ) );
	}

	public static function handle_wallet_retry(): void {
		if ( ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_FINANCE ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_FINANCE, 'دسترسی ندارید.', array( 'tab' => 'attention' ) );
		}
		check_admin_referer( 'mns_finance_wallet_retry' );
		$iid = isset( $_POST['invoice_id'] ) ? absint( $_POST['invoice_id'] ) : 0;
		global $wpdb;
		$inv = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . MNS_DB::table( 'invoices' ) . ' WHERE id = %d', $iid ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( ! is_array( $inv ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_FINANCE, 'فاکتور یافت نشد.', array( 'tab' => 'attention' ) );
		}
		$nurse = (int) ( $inv['nurse_user_id'] ?? 0 );
		$share = (int) ( $inv['nurse_share'] ?? 0 );
		if ( $nurse > 0 && $share > 0 && class_exists( 'MNS_Nurse_Wallet', true ) ) {
			MNS_Nurse_Wallet::on_share_credited( $nurse, $share, $iid );
		}
		if ( class_exists( 'MNS_Audit', true ) ) {
			MNS_Audit::log( 'wallet_retry', 'invoice', $iid, null, array( 'nurse' => $nurse, 'share' => $share ) );
		}
		MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_FINANCE, 'saved', array( 'tab' => 'attention' ) );
	}
}
