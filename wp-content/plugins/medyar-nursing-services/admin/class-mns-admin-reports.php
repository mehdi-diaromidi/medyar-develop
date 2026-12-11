<?php
/**
 * «گزارش عملیات»: the operations report in plain language, for readers without a statistics background.
 * Numbers come from MNS_Admin_Finance_Reports; this class only explains them.
 *
 * Every box asks one question, answers it in a sentence, shows a simple picture and says what the number means.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Admin_Reports {

	/** Fewer cases than this are too few to draw a conclusion from. */
	private const FEW = 5;

	/** Cancelled share (percent) above which the report asks for attention. */
	private const CANCEL_WARN = 15;

	private const RANGES = array(
		'today'      => 'امروز',
		'7d'         => '۷ روز اخیر',
		'30d'        => '۳۰ روز اخیر',
		'month'      => 'این ماه',
		'prev_month' => 'ماه قبل',
		'year'       => 'امسال',
	);

	public static function render(): void {
		if ( ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_REPORTS ) && ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_FINANCE ) ) {
			wp_die( esc_html__( 'دسترسی ندارید.', 'medyar-nursing-services' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$range = MNS_Admin_Finance_Stats::resolve_range(
			array(
				'range' => isset( $_GET['range'] ) ? sanitize_key( (string) $_GET['range'] ) : 'month',
				'from'  => isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['from'] ) ) : '',
				'to'    => isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['to'] ) ) : '',
			)
		);
		// phpcs:enable

		$packs = array();
		foreach ( array_keys( MNS_Admin_Finance_Reports::catalog() ) as $key ) {
			$packs[ $key ] = MNS_Admin_Finance_Reports::get( $key, $range );
		}
		$flow  = self::flow( $packs['funnel'] );
		$speed = array_values( (array) ( $packs['speed']['rows'] ?? array() ) );

		MNS_Admin_Ui::header( 'گزارش عملیات' );
		MNS_Admin_Ui::lead( 'اینجا می‌بینید کارها در بازه‌ی انتخابی چطور پیش رفته است. زیر هر کادر نوشته شده که عدد آن یعنی چه.' );
		self::period( $range );
		self::summary( $flow, $speed );
		self::findings( $flow, $speed, $packs );

		echo '<div class="mns-rep-grid">';
		self::box_flow( $flow, $range );
		self::box_status( $packs['orders'], $range );
		// Hidden for now (owner decision, 2026-11-28). Remove the slashes to bring «کارها چقدر طول می‌کشد؟» back.
		// self::box_speed( $speed, $range );
		self::box_coverage( $packs['coverage'], $range );
		self::box_patients( $packs['patients'], $range );
		self::box_services( $packs['services'], $range );
		self::box_nurses( $packs['nurses_perf'], $range );
		echo '</div>';
		MNS_Admin_Ui::footer();
	}

	/* ------------------------------------------------------------ data in plain shape */

	/**
	 * @param array<string,mixed> $pack Funnel pack: four fixed rows, then cancellation reasons.
	 * @return array{all:int,assigned:int,done:int,cancelled:int,open:int,reasons:array<int,array<int,mixed>>}
	 */
	private static function flow( array $pack ): array {
		$rows      = array_values( (array) ( $pack['rows'] ?? array() ) );
		$all       = (int) ( $rows[0][1] ?? 0 );
		$done      = (int) ( $rows[2][1] ?? 0 );
		$cancelled = (int) ( $rows[3][1] ?? 0 );
		return array(
			'all'       => $all,
			'assigned'  => (int) ( $rows[1][1] ?? 0 ),
			'done'      => $done,
			'cancelled' => $cancelled,
			'open'      => max( 0, $all - $done - $cancelled ),
			'reasons'   => array_slice( $rows, 4 ),
		);
	}

	private static function n( int $n ): string {
		return MNS_Admin_Ui::fa_n( $n );
	}

	private static function pct( int $part, int $whole ): int {
		return $whole > 0 ? (int) round( 100 * $part / $whole ) : 0;
	}

	/** «۲ ساعت و ۱۵ دقیقه» instead of a bare number of minutes. */
	private static function duration( int $minutes ): string {
		if ( $minutes < 1 ) {
			return 'کمتر از یک دقیقه';
		}
		if ( $minutes < 60 ) {
			return self::n( $minutes ) . ' دقیقه';
		}
		if ( $minutes < 1440 ) {
			$h = intdiv( $minutes, 60 );
			$m = $minutes % 60;
			return self::n( $h ) . ' ساعت' . ( $m ? ' و ' . self::n( $m ) . ' دقیقه' : '' );
		}
		$d = intdiv( $minutes, 1440 );
		$h = intdiv( $minutes % 1440, 60 );
		return self::n( $d ) . ' روز' . ( $h ? ' و ' . self::n( $h ) . ' ساعت' : '' );
	}

	/* ------------------------------------------------------------ top of the page */

	/**
	 * @param array<string,string> $range Range.
	 */
	private static function period( array $range ): void {
		echo '<div class="mns-rep-period"><nav class="mns-seg" aria-label="بازه‌ی گزارش">';
		foreach ( self::RANGES as $key => $label ) {
			$current = $key === $range['range'];
			printf(
				'<a href="%1$s" class="%2$s"%3$s>%4$s</a>',
				esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_REPORTS, array( 'range' => $key ) ) ),
				$current ? 'is-on' : '',
				$current ? ' aria-current="true"' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';
		echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( MNS_Admin_Menu::SLUG_REPORTS ) . '" /><input type="hidden" name="range" value="custom" />';
		printf( '<label>از <input type="text" class="mns-date-input" name="from" dir="ltr" autocomplete="off" value="%s" /></label>', esc_attr( MNS_Admin_Ui::jalali_ymd_input( (string) $range['from'] ) ) );
		printf( '<label>تا <input type="text" class="mns-date-input" name="to" dir="ltr" autocomplete="off" value="%s" /></label>', esc_attr( MNS_Admin_Ui::jalali_ymd_input( (string) $range['to'] ) ) );
		submit_button( 'نمایش', 'secondary', '', false );
		echo '</form>';
		echo '<span class="mns-rep-period__label">گزارش از <strong>' . esc_html( MNS_Admin_Ui::jdate( (string) $range['from'] ) ) . '</strong> تا <strong>' . esc_html( MNS_Admin_Ui::jdate( (string) $range['to'] ) ) . '</strong></span>';
		echo '</div>';
	}

	/**
	 * @param array<string,mixed>    $flow  Order flow.
	 * @param array<int,mixed>       $speed Speed rows.
	 */
	private static function summary( array $flow, array $speed ): void {
		$wait_n = (int) ( $speed[0][1] ?? 0 );
		MNS_Admin_Ui::stats(
			array(
				array(
					'label' => 'سفارش‌های این بازه',
					'value' => self::n( $flow['all'] ),
					'meta'  => self::n( $flow['open'] ) . ' تا هنوز در جریان است',
				),
				array(
					'label' => 'انجام‌شده',
					'value' => self::n( $flow['done'] ),
					'meta'  => $flow['all'] ? self::n( self::pct( $flow['done'], $flow['all'] ) ) . '٪ از همه‌ی سفارش‌ها' : 'هنوز سفارشی نیست',
					'tone'  => 'ok',
				),
				array(
					'label' => 'لغوشده',
					'value' => self::n( $flow['cancelled'] ),
					'meta'  => $flow['all'] ? self::n( self::pct( $flow['cancelled'], $flow['all'] ) ) . '٪ از همه‌ی سفارش‌ها' : 'هنوز سفارشی نیست',
					'tone'  => self::pct( $flow['cancelled'], $flow['all'] ) > self::CANCEL_WARN ? 'danger' : 'neutral',
				),
				array(
					'label' => 'معمولاً پرستار تعیین می‌شود پس از',
					'value' => $wait_n ? self::duration( (int) ( $speed[0][2] ?? 0 ) ) : '—',
					'meta'  => $wait_n ? 'بر اساس ' . self::n( $wait_n ) . ' سفارش' : 'داده‌ای نیست',
				),
			)
		);
	}

	/**
	 * Plain sentences about what needs a look. Only facts that follow directly from the numbers.
	 *
	 * @param array<string,mixed>               $flow  Order flow.
	 * @param array<int,mixed>                  $speed Speed rows.
	 * @param array<string,array<string,mixed>> $packs Report packs.
	 */
	private static function findings( array $flow, array $speed, array $packs ): void {
		$list = array(); // array( tone, sentence, link label, link url ).
		if ( ! $flow['all'] ) {
			$list[] = array( 'wait', 'در این بازه سفارشی نیست. بازه‌ی بزرگ‌تری (مثلاً «امسال») را انتخاب کنید.', '', '' );
		} else {
			if ( $flow['all'] < self::FEW ) {
				$list[] = array( 'wait', 'تعداد سفارش‌ها خیلی کم است؛ درصدها را با احتیاط بخوانید.', '', '' );
			}
			$cancel = self::pct( $flow['cancelled'], $flow['all'] );
			if ( $cancel > self::CANCEL_WARN ) {
				$list[] = array( 'bad', sprintf( '%s٪ سفارش‌ها لغو شده است. دلیل‌ها را در کادر «سفارش‌ها به نتیجه رسیدند؟» ببینید.', self::n( $cancel ) ), '', '' );
			}
			$waiting = 0;
			foreach ( (array) ( $packs['orders']['rows'] ?? array() ) as $row ) {
				if ( MNS_Admin_Ui::status_label( 'submitted' ) === (string) $row[0] ) {
					$waiting = (int) $row[1];
				}
			}
			if ( $waiting > 0 ) {
				$list[] = array(
					'wait',
					sprintf( '%s سفارش این بازه هنوز پرستار ندارد.', self::n( $waiting ) ),
					MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_ASSIGN ) ? 'رفتن به تخصیص' : '',
					MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_ASSIGN ),
				);
			}
		}
		$short = (int) ( $packs['coverage']['rows'][2][1] ?? 0 );
		if ( $short > 0 ) {
			$list[] = array(
				'bad',
				sprintf( 'در هفت روز آینده در %s موقعیت، سفارش‌ها از پرستاران بیشتر است.', self::n( $short ) ),
				MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_COVERAGE ) ? 'دیدن جدول ظرفیت' : '',
				MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_COVERAGE ),
			);
		}
		$empty = (array) ( $packs['coverage']['empty_districts'] ?? array() );
		if ( $empty ) {
			$list[] = array(
				'wait',
				self::empty_sentence( $empty ),
				MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_COVERAGE ) ? 'دیدن جدول ظرفیت' : '',
				MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_COVERAGE ),
			);
		}
		if ( ! $list ) {
			$list[] = array( 'ok', 'مورد نگران‌کننده‌ای در این بازه دیده نمی‌شود.', '', '' );
		}

		$icons = array( 'ok' => 'yes-alt', 'bad' => 'warning', 'wait' => 'info' );
		echo '<div class="postbox mns-box"><div class="postbox-header"><h2>چه چیزی توجه می‌خواهد؟</h2></div><div class="inside"><ul class="mns-rep-findings">';
		foreach ( $list as $item ) {
			echo '<li class="is-' . esc_attr( $item[0] ) . '"><span class="dashicons dashicons-' . esc_attr( $icons[ $item[0] ] ) . '" aria-hidden="true"></span><span>' . esc_html( $item[1] ) . '</span>';
			if ( '' !== $item[2] ) {
				echo '<a href="' . esc_url( $item[3] ) . '">' . esc_html( $item[2] ) . '</a>';
			}
			echo '</li>';
		}
		echo '</ul></div></div>';
	}

	/** @param array<int,int> $districts Tehran districts nobody covers in the coming seven days. */
	private static function empty_sentence( array $districts ): string {
		return sprintf(
			count( $districts ) > 1 ? 'مناطق %s تهران در هفت روز آینده هیچ پرستاری ندارند.' : 'منطقه‌ی %s تهران در هفت روز آینده هیچ پرستاری ندارد.',
			implode( '، ', array_map( array( __CLASS__, 'n' ), array_map( 'intval', $districts ) ) )
		);
	}

	/* ------------------------------------------------------------ boxes */

	/**
	 * @param array<string,string> $range Range.
	 */
	private static function box_start( string $title, string $report, array $range, bool $wide = false ): void {
		$csv = wp_nonce_url(
			MNS_Admin_Ui::url(
				MNS_Admin_Menu::SLUG_REPORTS,
				array(
					'mns_dl' => 'report_' . $report,
					'range'  => $range['range'],
					'from'   => $range['from'],
					'to'     => $range['to'],
				)
			),
			'mns_export_report'
		);
		echo '<div class="postbox mns-box' . ( $wide ? ' is-wide' : '' ) . '"><div class="postbox-header"><h2>' . esc_html( $title ) . '</h2>';
		echo '<a class="mns-box__link" href="' . esc_url( $csv ) . '">خروجی CSV</a></div><div class="inside">';
	}

	private static function box_end( string $note ): void {
		echo '<p class="mns-rep-note"><span class="dashicons dashicons-info" aria-hidden="true"></span><span>' . esc_html( $note ) . '</span></p></div></div>';
	}

	private static function answer( string $text ): void {
		echo '<p class="mns-rep-answer">' . esc_html( $text ) . '</p>';
	}

	/**
	 * Horizontal bars; each row is array( label, count, tone ). The share is of $whole.
	 *
	 * @param array<int,array<int,mixed>> $rows Rows.
	 */
	private static function bars( array $rows, int $whole ): void {
		echo '<ul class="mns-rep-bars">';
		foreach ( $rows as $row ) {
			$pct = self::pct( (int) $row[1], $whole );
			echo '<li><span>' . esc_html( (string) $row[0] ) . '</span>';
			echo '<span class="mns-rep-bars__track" aria-hidden="true"><span class="mns-rep-bars__fill is-' . esc_attr( (string) ( $row[2] ?? 'info' ) ) . '" style="width:' . esc_attr( (string) min( 100, $pct ) ) . '%"></span></span>';
			echo '<span class="mns-rep-bars__value"><strong>' . esc_html( self::n( (int) $row[1] ) ) . '</strong> <small>(' . esc_html( self::n( $pct ) ) . '٪)</small></span></li>';
		}
		echo '</ul>';
	}

	private static function box_flow( array $flow, array $range ): void {
		self::box_start( 'سفارش‌ها به نتیجه رسیدند؟', 'funnel', $range );
		if ( ! $flow['all'] ) {
			MNS_Admin_Ui::empty_state( 'در این بازه سفارشی نیست.', 'dashicons-info' );
		} else {
			self::answer( sprintf( 'از هر ۱۰ سفارش، حدود %s تا انجام شده است.', self::n( (int) round( 10 * $flow['done'] / $flow['all'] ) ) ) );
			self::bars(
				array(
					array( 'انجام شد', $flow['done'], 'ok' ),
					array( 'هنوز در جریان', $flow['open'], 'wait' ),
					array( 'لغو شد', $flow['cancelled'], 'bad' ),
				),
				$flow['all']
			);
			if ( $flow['reasons'] ) {
				echo '<h3 class="mns-rep-sub">چرا لغو شد؟</h3><table class="widefat striped mns-compact"><thead><tr><th>دلیل</th><th>چه کسی لغو کرد</th><th>تعداد</th></tr></thead><tbody>';
				foreach ( array_slice( $flow['reasons'], 0, 6 ) as $row ) {
					echo '<tr><td>' . esc_html( preg_replace( '/^علت: /u', '', (string) $row[0] ) ) . '</td>';
					echo '<td>' . esc_html( preg_replace( '/^مقصر: /u', '', (string) $row[2] ) ) . '</td>';
					echo '<td>' . esc_html( self::n( (int) $row[1] ) ) . '</td></tr>';
				}
				echo '</tbody></table>';
			}
		}
		self::box_end( '«هنوز در جریان» یعنی سفارشی که نه تمام شده و نه لغو شده است. سفارش‌ها بر اساس تاریخ انجام خدمت شمرده می‌شوند.' );
	}

	private static function box_status( array $pack, array $range ): void {
		self::box_start( 'سفارش‌ها در چه وضعیتی‌اند؟', 'orders', $range );
		$rows  = (array) ( $pack['rows'] ?? array() );
		$total = (int) ( $pack['total'] ?? 0 );
		if ( ! $total ) {
			MNS_Admin_Ui::empty_state( 'در این بازه سفارشی نیست.', 'dashicons-info' );
		} else {
			self::answer( sprintf( 'بیشترین تعداد: «%1$s» با %2$s سفارش.', (string) $rows[0][0], self::n( (int) $rows[0][1] ) ) );
			self::bars(
				array_map(
					static function ( $row ): array {
						return array( $row[0], (int) $row[1], 'info' );
					},
					$rows
				),
				$total
			);
		}
		self::box_end( 'وضعیتِ همین حالای سفارش‌هایی که تاریخ خدمتشان در این بازه است. درصد، سهم هر وضعیت از کل است.' );
	}

	private static function box_speed( array $speed, array $range ): void {
		self::box_start( 'کارها چقدر طول می‌کشد؟', 'speed', $range, true );
		$names = array(
			'از ثبت سفارش تا تعیین پرستار',
			'از تعیین پرستار تا شروع خدمت',
			'خود خدمت (از شروع تا پایان)',
			'از پایان خدمت تا صدور فاکتور',
			'از صدور فاکتور تا پرداخت',
		);
		echo '<table class="widefat striped"><thead><tr><th>مرحله</th><th>معمولاً</th><th>۹ مورد از هر ۱۰ مورد، حداکثر</th><th>تعداد موردها</th></tr></thead><tbody>';
		foreach ( $speed as $i => $row ) {
			$n = (int) ( $row[1] ?? 0 );
			echo '<tr><td><strong>' . esc_html( $names[ $i ] ?? (string) $row[0] ) . '</strong></td>';
			echo '<td>' . esc_html( $n ? self::duration( (int) $row[2] ) : '—' ) . '</td>';
			echo '<td>' . esc_html( $n >= self::FEW ? self::duration( (int) $row[3] ) : '—' ) . '</td>';
			echo '<td>' . esc_html( self::n( $n ) );
			if ( $n < self::FEW ) {
				echo ' ' . MNS_Admin_Ui::flag_chip( $n ? 'داده کم است' : 'داده‌ای نیست', 'warn' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		self::box_end( '«معمولاً» یعنی نیمی از موردها زودتر از این زمان و نیمی دیرتر انجام شده‌اند. ستون بعد نشان می‌دهد موردهای کُند تا کجا طول کشیده‌اند و فقط وقتی دست‌کم ۵ مورد باشد نمایش داده می‌شود.' );
	}

	private static function box_coverage( array $pack, array $range ): void {
		self::box_start( 'در هفت روز آینده پرستار کافی داریم؟', 'coverage', $range );
		$short  = (int) ( $pack['rows'][2][1] ?? 0 );
		$enough = (int) ( $pack['rows'][3][1] ?? 0 );
		$all    = $short + $enough;
		$empty  = (array) ( $pack['empty_districts'] ?? array() );
		if ( ! $all ) {
			MNS_Admin_Ui::empty_state( 'برای هفت روز آینده هنوز سفارشی ثبت نشده است.', 'dashicons-info' );
		} else {
			self::answer( $short ? sprintf( 'نه همه‌جا: در %s موقعیت، سفارش‌ها از پرستاران بیشتر است.', self::n( $short ) ) : 'بله، برای همه‌ی سفارش‌های ثبت‌شده پرستار کافی است.' );
			self::bars(
				array(
					array( 'کافی', $enough, 'ok' ),
					array( 'کمبود', $short, 'bad' ),
				),
				$all
			);
		}
		echo '<h3 class="mns-rep-sub">مناطق بدون پرستار</h3><p>' . esc_html( $empty ? self::empty_sentence( $empty ) : 'همه‌ی مناطق تهران دست‌کم یک پرستار دارند.' ) . '</p>';
		self::box_end( 'هر «موقعیت» یعنی یک روز، یک بازه‌ی ساعتی و یک منطقه‌ی تهران که سفارش دارد؛ «کمبود» یعنی سفارش‌هایش از پرستاران آماده‌ی همان‌جا بیشتر است. این کادر همیشه هفت روز آینده را نشان می‌دهد و به بازه‌ی انتخابی وابسته نیست.' );
	}

	private static function box_patients( array $pack, array $range ): void {
		self::box_start( 'بیماران تازه‌واردند یا برگشته‌اند؟', 'patients', $range );
		$new  = (int) ( $pack['rows'][0][1] ?? 0 );
		$back = (int) ( $pack['rows'][1][1] ?? 0 );
		$all  = $new + $back;
		if ( ! $all ) {
			MNS_Admin_Ui::empty_state( 'در این بازه سفارشی نیست.', 'dashicons-info' );
		} else {
			self::answer( sprintf( 'از %1$s مشتری این بازه، %2$s نفر قبلاً هم سفارش داده بودند.', self::n( $all ), self::n( $back ) ) );
			self::bars(
				array(
					array( 'بار اول', $new, 'info' ),
					array( 'برگشته', $back, 'ok' ),
				),
				$all
			);
		}
		self::box_end( 'هر حساب کاربری یک مشتری شمرده می‌شود. «برگشته» یعنی پیش از این بازه هم سفارش داشته است.' );
	}

	private static function box_services( array $pack, array $range ): void {
		self::box_start( 'کدام خدمت‌ها بیشتر درآمد دارند؟', 'services', $range, true );
		$rows = array_values( (array) ( $pack['rows'] ?? array() ) );
		if ( ! $rows ) {
			MNS_Admin_Ui::empty_state( 'در این بازه فاکتور پرداخت‌شده‌ای نیست.', 'dashicons-info' );
		} else {
			self::answer( sprintf( 'پردرآمدترین خدمت: «%1$s» با %2$s.', (string) $rows[0][0], MNS_Admin_Ui::money( (int) $rows[0][2] ) ) );
			echo '<table class="widefat striped"><thead><tr><th>خدمت</th><th>تعداد فاکتور</th><th>درآمد</th><th>سهم از درآمد</th><th>هر فاکتور به‌طور متوسط</th></tr></thead><tbody>';
			foreach ( array_slice( $rows, 0, 10 ) as $row ) {
				echo '<tr><td><strong>' . esc_html( (string) $row[0] ) . '</strong></td>';
				echo '<td>' . esc_html( self::n( (int) $row[1] ) ) . '</td>';
				echo '<td>' . esc_html( MNS_Admin_Ui::money( (int) $row[2] ) ) . '</td>';
				echo '<td>' . esc_html( MNS_Format::digits( (string) $row[3] ) ) . '</td>';
				echo '<td>' . esc_html( MNS_Admin_Ui::money( (int) $row[4] ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		self::box_end( 'فقط پولی که پرداخت شده حساب می‌شود. اگر فاکتوری چند خدمت داشته باشد، مبلغ آن زیر هر کدام می‌آید. ده خدمت اول نمایش داده می‌شود؛ بقیه در خروجی CSV است.' );
	}

	private static function box_nurses( array $pack, array $range ): void {
		self::box_start( 'کارنامه‌ی پرستاران', 'nurses_perf', $range, true );
		$rows = array_values( (array) ( $pack['rows'] ?? array() ) );
		if ( ! $rows ) {
			MNS_Admin_Ui::empty_state( 'در این بازه خدمتی برای پرستاران ثبت نشده است.', 'dashicons-info' );
		} else {
			echo '<table class="widefat striped"><thead><tr><th>پرستار</th><th>خدمت انجام‌شده</th><th>امتیاز بیماران (از ۵)</th><th>سفارش لغوشده</th><th>سهم پرداخت‌شده</th></tr></thead><tbody>';
			foreach ( array_slice( $rows, 0, 10 ) as $row ) {
				echo '<tr><td><strong>' . esc_html( (string) $row[0] ) . '</strong></td>';
				echo '<td>' . esc_html( self::n( (int) $row[1] ) ) . '</td>';
				echo '<td>' . esc_html( '—' === $row[2] ? 'هنوز امتیازی نیست' : str_replace( '.', '٫', MNS_Format::digits( (string) $row[2] ) ) ) . '</td>';
				echo '<td>' . esc_html( self::n( (int) $row[3] ) ) . '</td>';
				echo '<td>' . esc_html( MNS_Admin_Ui::money( (int) $row[4] ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		self::box_end( 'به ترتیب تعداد خدمت. «سفارش لغوشده» هر لغوی است که روی سفارش آن پرستار رخ داده، حتی اگر بیمار لغو کرده باشد. ده نفر اول نمایش داده می‌شوند؛ بقیه در خروجی CSV است.' );
	}
}
