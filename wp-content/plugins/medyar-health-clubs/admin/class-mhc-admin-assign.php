<?php
/**
 * Admin: doctor assignment for awaiting_doctor courses — same board as the nurse «تخصیص سفارش‌ها»
 * (mns-assign): queue with filters on one side, the selected course with system suggestions on the other.
 * After each assignment the next course in the queue opens.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Admin_Assign {

	public const SLUG = 'mhc-assign';

	public static function boot(): void {
		add_action( 'admin_post_mhc_assign_doctor', array( __CLASS__, 'handle_assign' ) );
		add_action( 'admin_post_mhc_assign_bulk', array( __CLASS__, 'handle_bulk' ) );
	}

	/**
	 * @return array{province:string,sort:string}
	 */
	private static function filters(): array {
		// phpcs:disable WordPress.Security.NonceVerification
		$src  = 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ? $_POST : $_GET;
		$prov = isset( $src['province'] ) ? strtoupper( sanitize_text_field( wp_unslash( (string) $src['province'] ) ) ) : '';
		$sort = isset( $src['sort'] ) && 'new' === $src['sort'] ? 'new' : 'wait';
		// phpcs:enable
		return array(
			'province' => $prov,
			'sort'     => $sort,
		);
	}

	/**
	 * @param array{province:string,sort:string} $f Filters.
	 * @return array<string,string>
	 */
	private static function filter_args( array $f ): array {
		return array_filter(
			array(
				'province' => $f['province'],
				'sort'     => 'wait' !== $f['sort'] ? $f['sort'] : '',
			)
		);
	}

	private static function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Queue rows with patient data attached.
	 *
	 * @param array{province:string,sort:string} $f Filters.
	 * @return array<int,array<string,mixed>>
	 */
	private static function queue( array $f ): array {
		$rows = MHC_Assignment::awaiting_list( 200 );
		$out  = array();
		foreach ( $rows as $row ) {
			$uid  = (int) ( $row['patient_user_id'] ?? 0 );
			$pat  = MHC_Patients::for_course( $row ) ?: array();
			$prov = strtoupper( (string) ( $pat['province'] ?? '' ) );
			if ( '' !== $f['province'] && $prov !== $f['province'] ) {
				continue;
			}
			$name = trim( (string) ( $pat['first_name'] ?? '' ) . ' ' . (string) ( $pat['last_name'] ?? '' ) );
			if ( '' === $name ) {
				$user = get_userdata( $uid );
				$name = $user ? (string) $user->display_name : '#' . $uid;
			}
			$row['patient']      = $pat;
			$row['patient_name'] = $name;
			$row['wait_from']    = (string) ( $row['paid_at'] ?? '' ) ?: (string) $row['created_at'];
			$out[]               = $row;
		}
		usort(
			$out,
			static function ( $a, $b ) use ( $f ) {
				$cmp = strcmp( (string) $a['wait_from'], (string) $b['wait_from'] );
				return 'new' === $f['sort'] ? -$cmp : $cmp;
			}
		);
		return $out;
	}

	/**
	 * @param array<int,array<string,mixed>> $queue Queue.
	 */
	private static function next_after( array $queue, int $course_id ): int {
		$ids = array_map( static fn( $r ) => (int) $r['id'], $queue );
		$pos = array_search( $course_id, $ids, true );
		if ( false === $pos ) {
			return 0;
		}
		return $ids[ $pos + 1 ] ?? ( $ids[ $pos - 1 ] ?? 0 );
	}

	private static function fa( $n ): string {
		return MHC_Admin_Doctors::fa( $n );
	}

	private static function source_label( string $source ): string {
		if ( 'link' === $source ) {
			return 'لینک پزشک';
		}
		return 'manual' === $source ? 'ثبت دستی' : 'ثبت خودکار';
	}

	private static function place( array $pat ): string {
		$place = MHC_Doctor_Fields::place_labels( (string) ( $pat['province'] ?? '' ), (string) ( $pat['city_id'] ?? '' ) );
		$txt   = trim( implode( '، ', array_filter( array( (string) $place[1], (string) $place[0] ) ) ) );
		return '' !== $txt ? $txt : '—';
	}

	/**
	 * Wait chips (same tones as the nurse queue SLA chips).
	 *
	 * @param array<string,mixed> $row Course.
	 */
	private static function wait_chips( array $row ): string {
		$from = strtotime( (string) $row['wait_from'] . ' UTC' );
		if ( ! $from ) {
			return '';
		}
		$hours = (int) floor( ( time() - $from ) / HOUR_IN_SECONDS );
		if ( $hours >= 24 ) {
			return MHC_Admin_Doctors::chip( 'منتظر > ۲۴س', 'danger' );
		}
		if ( $hours >= 4 ) {
			return MHC_Admin_Doctors::chip( 'منتظر ' . self::fa( $hours ) . ' ساعت', 'warn' );
		}
		return MHC_Admin_Doctors::chip( 'تازه', 'ok' );
	}

	/* ------------------------------------------------------------------ screen */

	public static function render_page(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'شما اجازه‌ی این صفحه را ندارید.', 'medyar-health-clubs' ) );
		}
		$f     = self::filters();
		$fargs = self::filter_args( $f );
		$queue = self::queue( $f );

		$selected_id = isset( $_GET['cid'] ) ? absint( $_GET['cid'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$selected    = null;
		foreach ( $queue as $row ) {
			if ( (int) $row['id'] === $selected_id ) {
				$selected = $row;
				break;
			}
		}
		if ( ! $selected && $queue ) {
			$selected    = $queue[0];
			$selected_id = (int) $selected['id'];
		}

		MHC_Admin_Doctors::header(
			'تخصیص پزشک',
			array( array( 'label' => 'دوره‌ها', 'url' => admin_url( 'admin.php?page=' . MHC_Admin_Courses::SLUG ) ) )
		);
		self::flash();
		echo '<p class="mns-lead">دوره را از صف انتخاب کنید و پزشک را تخصیص دهید؛ دوره‌ی بعدی خودکار باز می‌شود.</p>';

		echo '<div class="mns-assign-board">';

		/* Queue */
		echo '<aside class="mns-assign-board__queue postbox mns-box"><div class="postbox-header"><h2>صف تخصیص <span class="mns-count">' . esc_html( self::fa( count( $queue ) ) ) . '</span></h2></div><div class="inside">';
		echo '<form method="get" class="mns-assign-filters">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '" />';
		echo '<div class="mns-assign-filters__grid">';
		$provs = array( '' => 'همه استان‌ها' );
		if ( class_exists( 'MNS_Locations', true ) ) {
			foreach ( MNS_Locations::all_provinces() as $p ) {
				if ( is_array( $p ) && ! empty( $p['code'] ) ) {
					$provs[ strtoupper( (string) $p['code'] ) ] = (string) ( $p['name'] ?? $p['code'] );
				}
			}
		}
		echo '<label class="mns-assign-field"><span class="mns-assign-field__label">استان بیمار</span>';
		self::select( 'province', $provs, $f['province'] );
		echo '</label>';
		echo '<label class="mns-assign-field"><span class="mns-assign-field__label">مرتب‌سازی</span>';
		self::select(
			'sort',
			array(
				'wait' => 'قدیمی‌ترین انتظار',
				'new'  => 'تازه‌ترین',
			),
			$f['sort']
		);
		echo '</label>';
		echo '<div class="mns-assign-filters__actions">';
		submit_button( 'اعمال فیلتر', 'secondary', 'filter_action', false );
		echo '</div></div></form>';

		$mode = (string) MHC_Settings::get( 'assignment_mode' );
		echo '<p class="mns-assign-config"><span class="dashicons dashicons-admin-settings" aria-hidden="true"></span><span>حالت: <strong>' . esc_html( 'auto' === $mode ? 'خودکار' : 'دستی' ) . '</strong>';
		echo ' · <a href="' . esc_url( admin_url( 'admin.php?page=' . MHC_Admin_Menu::SLUG_SETTINGS ) ) . '">تغییر در تنظیمات</a></span></p>';

		self::render_bulk_block( $queue, $f );

		echo '<ul class="mns-assign-queue" role="list">';
		if ( ! $queue ) {
			echo '<li class="mns-assign-queue__empty"><p class="mns-empty"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> صف خالی است — همه‌ی دوره‌ها پزشک دارند.</p></li>';
		}
		foreach ( $queue as $row ) {
			$cid    = (int) $row['id'];
			$active = $cid === $selected_id;
			echo '<li class="mns-assign-queue__item' . ( $active ? ' is-active' : '' ) . '">';
			echo '<a class="mns-assign-queue__link" href="' . esc_url( self::url( array_merge( $fargs, array( 'cid' => $cid ) ) ) ) . '"' . ( $active ? ' aria-current="true"' : '' ) . '>';
			echo '<span class="mns-assign-queue__top"><strong class="mns-assign-queue__code">' . esc_html( (string) $row['patient_name'] ) . '</strong><span class="mns-assign-queue__ago">' . esc_html( self::ago( (string) $row['wait_from'] ) ) . '</span></span>';
			echo '<span class="mns-assign-queue__svc">دوره ' . esc_html( self::fa( (string) (int) $row['number'] ) ) . ' · ' . esc_html( self::source_label( (string) $row['source'] ) ) . '</span>';
			echo '<span class="mns-assign-queue__when">' . esc_html( self::place( (array) $row['patient'] ) ) . '</span>';
			echo '<span class="mns-assign-queue__chips">' . self::wait_chips( $row ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '</a></li>';
		}
		echo '</ul></div></aside>';

		/* Selected course */
		echo '<div class="mns-assign-board__context postbox mns-box">';
		echo '<div class="postbox-header"><h2>دوره‌ی انتخاب‌شده</h2></div><div class="inside">';
		if ( $selected ) {
			self::render_context( $selected, self::next_after( $queue, $selected_id ), $fargs );
		} else {
			echo '<p class="mns-empty"><span class="dashicons dashicons-portfolio" aria-hidden="true"></span> دوره‌ای برای تخصیص نیست.</p>';
		}
		echo '</div></div>';

		echo '</div>';
		MHC_Admin_Doctors::footer();
	}

	/**
	 * @param array<string,mixed>  $row   Course + patient.
	 * @param array<string,string> $fargs Filter args to keep after posting.
	 */
	private static function render_context( array $row, int $next_cid, array $fargs ): void {
		$cid    = (int) $row['id'];
		$pat    = (array) $row['patient'];
		$uid    = (int) $row['patient_user_id'];
		$phone  = MHC_Sms::user_phone( $uid );
		$detail = admin_url( 'admin.php?page=' . MHC_Admin_Courses::SLUG . '&course=' . $cid );
		$ranked = MHC_Assignment::rank_doctors( $pat );
		$p_prov = strtoupper( (string) ( $pat['province'] ?? '' ) );
		$p_city = (string) ( $pat['city_id'] ?? '' );
		$hidden = '';
		foreach ( $fargs as $k => $v ) {
			$hidden .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '" />';
		}
		$hidden .= '<input type="hidden" name="course_id" value="' . esc_attr( (string) $cid ) . '" />';
		if ( $next_cid > 0 ) {
			$hidden .= '<input type="hidden" name="next_cid" value="' . esc_attr( (string) $next_cid ) . '" />';
		}
		$ins = trim( (string) ( $pat['insurance_base'] ?? '' ) );
		if ( '' !== trim( (string) ( $pat['insurance_extra'] ?? '' ) ) ) {
			$ins .= ( '' !== $ins ? ' + ' : '' ) . trim( (string) $pat['insurance_extra'] );
		}

		echo '<div class="mns-assign-zone mns-assign-zone--detail"><div class="mns-assign-detail-head">';
		echo '<p class="mns-assign-detail-title"><a class="row-title" href="' . esc_url( $detail ) . '"><strong>' . esc_html( (string) $row['patient_name'] ) . ' — دوره ' . esc_html( self::fa( (string) (int) $row['number'] ) ) . '</strong></a>';
		echo '<span class="mns-assign-detail-chips">' . self::wait_chips( $row ) . '</span></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<dl class="mns-assign-meta">';
		echo '<div><dt>محل بیمار</dt><dd>' . esc_html( self::place( $pat ) ) . '</dd></div>';
		echo '<div><dt>بیمه</dt><dd>' . esc_html( '' !== $ins ? $ins : '—' ) . '</dd></div>';
		echo '<div><dt>منبع</dt><dd>' . esc_html( self::source_label( (string) $row['source'] ) ) . '</dd></div>';
		echo '<div><dt>پرداخت</dt><dd>' . esc_html( (string) ( $row['paid_at'] ?? '' ) ? MHC_Admin_UI::jdate( (string) $row['paid_at'], true ) : '—' ) . '</dd></div>';
		echo '<div><dt>تماس</dt><dd class="mns-assign-meta__phone">';
		if ( '' !== $phone ) {
			echo '<a class="mns-phone" href="tel:' . esc_attr( (string) preg_replace( '/\D+/', '', $phone ) ) . '" dir="ltr">' . esc_html( MHC_Admin_Doctors::phone( $phone ) ) . '</a>';
			echo '<button type="button" class="button button-small mns-copy" data-copy="' . esc_attr( $phone ) . '">کپی</button>';
		} else {
			echo '—';
		}
		echo '</dd></div></dl></div></div>';

		/* Suggestions */
		echo '<div class="mns-assign-zone mns-assign-zone--suggest">';
		echo '<h3 class="mns-assign-subtitle">پیشنهاد سیستم</h3>';
		echo '<p class="mns-assign-suggest-lead">پزشکان در دسترس، بر اساس نزدیکی به بیمار (هم‌شهر، هم‌استان)، دوره‌های فعال کمتر و امتیاز بالاتر مرتب شده‌اند.</p>';
		echo '<ul class="mns-assign-suggestions">';
		foreach ( array_slice( $ranked, 0, 5 ) as $i => $d ) {
			$did   = (int) $d['id'];
			$name  = trim( (string) $d['first_name'] . ' ' . (string) $d['last_name'] );
			$chips = '';
			if ( 0 === $i ) {
				$chips .= MHC_Admin_Doctors::chip( 'بهترین گزینه', 'ok' );
			}
			if ( '' !== $p_city && (string) $d['city_id'] === $p_city ) {
				$chips .= MHC_Admin_Doctors::chip( 'هم‌شهر', 'info' );
			} elseif ( '' !== $p_prov && strtoupper( (string) $d['province'] ) === $p_prov ) {
				$chips .= MHC_Admin_Doctors::chip( 'هم‌استان', 'info' );
			}
			$avg     = (float) ( $d['rating_avg'] ?? 0 );
			$reasons = array(
				'تخصص: ' . ( '' !== (string) $d['specialty'] ? (string) $d['specialty'] : '—' ),
				'دوره‌ی فعال: ' . self::fa( (int) ( $d['active_courses'] ?? 0 ) ),
				'امتیاز: ' . ( $avg > 0 ? self::fa( number_format( $avg, 1 ) ) . ' از ۵' : 'هنوز امتیازی ندارد' ),
			);
			echo '<li class="mns-assign-suggestion' . ( 0 === $i ? ' is-best' : '' ) . '">';
			echo '<div class="mns-assign-suggestion__head">' . MHC_Doctor_Photo::img( (int) ( $d['user_id'] ?? 0 ), 28, 'mhc-mini-photo' ) . '<strong><a href="' . esc_url( MHC_Admin_Doctors::detail_url( $did ) ) . '">' . esc_html( $name ) . '</a></strong>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<span class="mns-assign-suggestion__chips">' . $chips . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<ul class="mns-assign-suggestion__reasons">';
			foreach ( $reasons as $line ) {
				echo '<li>' . esc_html( $line ) . '</li>';
			}
			echo '</ul></div>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mns-assign-suggest-form">';
			wp_nonce_field( 'mhc_assign_doctor' );
			echo '<input type="hidden" name="action" value="mhc_assign_doctor" />' . $hidden; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<input type="hidden" name="doctor_id" value="' . esc_attr( (string) $did ) . '" />';
			submit_button( 'تخصیص', 'primary', 'submit', false );
			echo '</form></li>';
		}
		if ( ! $ranked ) {
			echo '<li class="mns-assign-gap"><p class="mns-assign-gap__msg">پزشک در دسترسی نیست. پذیرش بیمار را برای یک پزشک تأییدشده روشن کنید یا درخواست‌های در انتظار را بررسی کنید.</p>';
			echo '<a class="button button-secondary" href="' . esc_url( MHC_Admin_Doctors::list_url() ) . '">رفتن به پزشکان</a></li>';
		}
		echo '</ul></div>';

		/* Manual pick */
		if ( count( $ranked ) > 1 ) {
			echo '<div class="mns-assign-zone mns-assign-zone--action">';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mns-assign-main">';
			wp_nonce_field( 'mhc_assign_doctor' );
			echo '<input type="hidden" name="action" value="mhc_assign_doctor" />' . $hidden; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<h3 class="mns-assign-subtitle">پزشک دیگر</h3>';
			echo '<label class="screen-reader-text" for="mhc-assign-doctor">پزشک</label>';
			echo '<select name="doctor_id" id="mhc-assign-doctor" class="widefat" required>';
			echo '<option value="">انتخاب پزشک…</option>';
			foreach ( $ranked as $d ) {
				$label = trim( (string) $d['first_name'] . ' ' . (string) $d['last_name'] ) . ' — ' . (string) $d['specialty'] . ' · ' . self::place( $d ) . ' · فعال: ' . self::fa( (int) ( $d['active_courses'] ?? 0 ) );
				echo '<option value="' . esc_attr( (string) (int) $d['id'] ) . '">' . esc_html( $label ) . '</option>';
			}
			echo '</select>';
			echo '<p class="mns-form-actions mns-assign-main__actions">';
			submit_button( 'تخصیص پزشک انتخاب‌شده', 'primary large', 'submit', false );
			echo '</p></form></div>';
		}
	}

	/**
	 * «تخصیص خودکار همه‌ی صف»: best suggestion per course, one click (same as the nurse board).
	 *
	 * @param array<int,array<string,mixed>>    $queue Queue.
	 * @param array{province:string,sort:string} $f     Filters.
	 */
	private static function render_bulk_block( array $queue, array $f ): void {
		if ( ! $queue ) {
			return;
		}
		$plan = array();
		foreach ( $queue as $row ) {
			$ranked = MHC_Assignment::rank_doctors( (array) $row['patient'] );
			if ( $ranked ) {
				$plan[] = array( $row, $ranked[0] );
			}
		}
		if ( ! $plan ) {
			echo '<p class="mns-muted">تخصیص خودکار: پیشنهادی برای صف فعلی نیست.</p>';
			return;
		}
		echo '<details class="mns-assign-bulk"><summary>تخصیص خودکار همه‌ی صف (' . esc_html( self::fa( count( $plan ) ) ) . ')</summary>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mns-assign-bulk-form">';
		wp_nonce_field( 'mhc_assign_bulk' );
		echo '<input type="hidden" name="action" value="mhc_assign_bulk" />';
		foreach ( self::filter_args( $f ) as $k => $v ) {
			echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '" />';
		}
		$plan_inputs = '';
		echo '<table class="widefat striped mns-compact"><thead><tr><th>بیمار</th><th>پزشک پیشنهادی</th></tr></thead><tbody>';
		foreach ( $plan as $p ) {
			echo '<tr><td>' . esc_html( (string) $p[0]['patient_name'] ) . '</td><td>' . esc_html( trim( (string) $p[1]['first_name'] . ' ' . (string) $p[1]['last_name'] ) ) . '</td></tr>';
			$plan_inputs .= '<input type="hidden" name="plan[' . esc_attr( (string) (int) $p[0]['id'] ) . ']" value="' . esc_attr( (string) (int) $p[1]['id'] ) . '" />';
		}
		echo '</tbody></table>' . $plan_inputs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<p class="mns-form-actions">';
		submit_button( 'تخصیص همه', 'primary', 'submit', false, array( 'data-mns-confirm' => 'همه‌ی این دوره‌ها به پزشک پیشنهادی تخصیص داده شوند؟' ) );
		echo '</p></form></details>';
	}

	/**
	 * @param array<string,string> $options Value => label.
	 */
	private static function select( string $name, array $options, string $selected ): void {
		echo '<select name="' . esc_attr( $name ) . '" class="mns-autosubmit">';
		foreach ( $options as $val => $lab ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( (string) $val ), selected( $selected, (string) $val, false ), esc_html( $lab ) );
		}
		echo '</select>';
	}

	private static function ago( string $mysql ): string {
		if ( class_exists( 'MNS_Admin_Ui', true ) ) {
			return MNS_Admin_Ui::ago( $mysql );
		}
		return MHC_Admin_UI::jdate( $mysql, true );
	}

	private static function flash(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_GET['mhc_err'] ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( sanitize_text_field( wp_unslash( (string) $_GET['mhc_err'] ) ) ) . '</p></div>';
		} elseif ( ! empty( $_GET['mhc_ok'] ) ) {
			$n = absint( $_GET['mhc_ok'] );
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $n > 1 ? self::fa( $n ) . ' دوره به پزشک تخصیص داده شد.' : 'پزشک تخصیص داده شد.' ) . '</p></div>';
		}
		// phpcs:enable
	}

	/* ------------------------------------------------------------------ actions */

	public static function handle_assign(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'شما اجازه‌ی این کار را ندارید.', 'medyar-health-clubs' ) );
		}
		check_admin_referer( 'mhc_assign_doctor' );
		$course_id = isset( $_POST['course_id'] ) ? absint( $_POST['course_id'] ) : 0;
		$doctor_id = isset( $_POST['doctor_id'] ) ? absint( $_POST['doctor_id'] ) : 0;
		$next      = isset( $_POST['next_cid'] ) ? absint( $_POST['next_cid'] ) : 0;
		$res       = MHC_Assignment::assign( $course_id, $doctor_id, get_current_user_id() );
		$args      = self::filter_args( self::filters() );
		if ( is_wp_error( $res ) ) {
			$args['cid']     = $course_id;
			$args['mhc_err'] = rawurlencode( $res->get_error_message() );
		} else {
			$args['mhc_ok'] = 1;
			if ( $next > 0 ) {
				$args['cid'] = $next;
			}
		}
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	public static function handle_bulk(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'شما اجازه‌ی این کار را ندارید.', 'medyar-health-clubs' ) );
		}
		check_admin_referer( 'mhc_assign_bulk' );
		$plan = isset( $_POST['plan'] ) && is_array( $_POST['plan'] ) ? wp_unslash( $_POST['plan'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$ok   = 0;
		$errs = array();
		foreach ( $plan as $cid => $did ) {
			$res = MHC_Assignment::assign( absint( $cid ), absint( $did ), get_current_user_id() );
			if ( is_wp_error( $res ) ) {
				$errs[] = $res->get_error_message();
			} else {
				++$ok;
			}
		}
		$args = self::filter_args( self::filters() );
		if ( $errs ) {
			$args['mhc_err'] = rawurlencode( sprintf( '%1$s دوره تخصیص یافت؛ %2$s دوره نه: %3$s', self::fa( $ok ), self::fa( count( $errs ) ), $errs[0] ) );
		} else {
			$args['mhc_ok'] = max( 1, $ok );
		}
		wp_safe_redirect( self::url( $args ) );
		exit;
	}
}
