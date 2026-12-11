<?php
/**
 * Admin assign board + legacy phone helpers.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Admin_Orders {

	public static function boot(): void {
		add_action( 'admin_post_mns_order_assign', array( __CLASS__, 'handle_assign' ) );
		add_action( 'admin_post_mns_order_cancel', array( __CLASS__, 'handle_cancel' ) );
		add_action( 'admin_post_mns_order_bulk_assign', array( __CLASS__, 'handle_bulk_assign' ) );
		add_action( 'wp_ajax_mns_assign_board', array( __CLASS__, 'ajax_assign' ) );
	}

	public static function handle_assign(): void {
		$back = self::filter_args_from_request( wp_unslash( $_POST ), 'filter_' );
		try {
			if ( ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_ASSIGN ) ) {
				throw MNS_Error::forbidden();
			}
			check_admin_referer( 'mns_order_assign' );
			$oid          = isset( $_POST['order_id'] ) ? (int) $_POST['order_id'] : 0;
			$nurse        = isset( $_POST['nurse_id'] ) ? (int) $_POST['nurse_id'] : 0;
			$force        = ! empty( $_POST['force'] );
			$force_reason = isset( $_POST['force_reason'] ) ? trim( sanitize_textarea_field( wp_unslash( (string) $_POST['force_reason'] ) ) ) : '';
			if ( $nurse <= 0 ) {
				throw MNS_Error::validation( 'پرستار را انتخاب کنید.' );
			}
			if ( $force && '' === $force_reason ) {
				throw MNS_Error::validation( 'برای تخصیص اجباری، دلیل را وارد کنید.' );
			}
			MNS_Assignment::admin_set_nurse( $oid, $nurse, get_current_user_id(), $force );
			if ( class_exists( 'MNS_Audit', true ) ) {
				MNS_Audit::log(
					'assign',
					'order',
					$oid,
					null,
					array(
						'nurse_user_id' => $nurse,
						'force'         => $force,
						'force_reason'  => $force_reason,
					)
				);
			}
			$next = isset( $_POST['next_oid'] ) ? (int) $_POST['next_oid'] : 0;
			if ( $next > 0 ) {
				$back['oid'] = $next;
			} else {
				unset( $back['oid'] );
			}
			MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_ASSIGN, 'assigned', $back );
		} catch ( MNS_Error $e ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_ASSIGN, $e->getMessage(), $back, wp_unslash( $_POST ) );
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'admin_assign: ' . $e->getMessage() );
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_ASSIGN, __( 'خطای داخلی.', 'medyar-nursing-services' ), $back, wp_unslash( $_POST ) );
		}
	}

	public static function ajax_assign(): void {
		if ( ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_ASSIGN ) ) {
			wp_send_json_error( array( 'message' => __( 'اجازه ندارید.', 'medyar-nursing-services' ) ), 403 );
		}
		check_ajax_referer( 'mns_order_assign', 'nonce' );
		$oid          = isset( $_POST['order_id'] ) ? (int) $_POST['order_id'] : 0;
		$nurse        = isset( $_POST['nurse_id'] ) ? (int) $_POST['nurse_id'] : 0;
		$force        = ! empty( $_POST['force'] );
		$force_reason = isset( $_POST['force_reason'] ) ? trim( sanitize_textarea_field( wp_unslash( (string) $_POST['force_reason'] ) ) ) : '';
		if ( $nurse <= 0 ) {
			wp_send_json_error( array( 'message' => 'پرستار را انتخاب کنید.' ), 400 );
		}
		if ( $force && '' === $force_reason ) {
			wp_send_json_error( array( 'message' => 'برای تخصیص اجباری، دلیل را وارد کنید.' ), 400 );
		}
		try {
			MNS_Assignment::admin_set_nurse( $oid, $nurse, get_current_user_id(), $force );
			if ( class_exists( 'MNS_Audit', true ) ) {
				MNS_Audit::log(
					'assign',
					'order',
					$oid,
					null,
					array(
						'nurse_user_id' => $nurse,
						'force'         => $force,
						'force_reason'  => $force_reason,
					)
				);
			}
			$next = isset( $_POST['next_oid'] ) ? (int) $_POST['next_oid'] : 0;
			$html = '';
			if ( $next > 0 ) {
				$row = MNS_Order_Machine::get_order( $next );
				if ( is_array( $row ) ) {
					$pack    = MNS_Admin_Stats::hydrate_orders( array( $row ) );
					$row     = $pack[0] ?? $row;
					$filters = self::filter_from_post( wp_unslash( $_POST ) );
					ob_start();
					self::render_context_body( $row, $next, self::next_oid_after( $next, $filters ), $filters );
					$html = MNS_Admin_Ui::decorate( (string) ob_get_clean() );
				}
			}
			wp_send_json_success(
				array(
					'removed_oid'  => $oid,
					'next_oid'     => $next,
					'context_html' => $html,
					'message'      => 'پرستار تخصیص داده شد.',
				)
			);
		} catch ( MNS_Error $e ) {
			wp_send_json_error( array( 'message' => $e->getMessage() ), 400 );
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'ajax_assign: ' . $e->getMessage() );
			wp_send_json_error( array( 'message' => __( 'خطای داخلی.', 'medyar-nursing-services' ) ), 500 );
		}
	}

	public static function handle_bulk_assign(): void {
		$back = self::filter_args_from_request( wp_unslash( $_POST ), 'filter_' );
		try {
			if ( ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_ASSIGN ) ) {
				throw MNS_Error::forbidden();
			}
			check_admin_referer( 'mns_order_bulk_assign' );
			$map = isset( $_POST['assign'] ) && is_array( $_POST['assign'] ) ? wp_unslash( $_POST['assign'] ) : array();
			$ok  = 0;
			foreach ( $map as $oid_raw => $nid_raw ) {
				$oid = (int) $oid_raw;
				$nid = (int) $nid_raw;
				if ( $oid <= 0 || $nid <= 0 ) {
					continue;
				}
				try {
					MNS_Assignment::admin_set_nurse( $oid, $nid, get_current_user_id(), false );
					if ( class_exists( 'MNS_Audit', true ) ) {
						MNS_Audit::log( 'assign', 'order', $oid, null, array( 'nurse_user_id' => $nid, 'bulk' => true ) );
					}
					++$ok;
				} catch ( MNS_Error $e ) {
					MNS_Log::error( 'bulk_assign order ' . $oid . ': ' . $e->getMessage() );
				}
			}
			if ( $ok <= 0 ) {
				throw MNS_Error::validation( 'هیچ سفارشی تخصیص نشد.' );
			}
			unset( $back['oid'] );
			$back['mns_count'] = $ok;
			MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_ASSIGN, 'bulk_updated', $back );
		} catch ( MNS_Error $e ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_ASSIGN, $e->getMessage(), $back, wp_unslash( $_POST ) );
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'bulk_assign: ' . $e->getMessage() );
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_ASSIGN, __( 'خطای داخلی.', 'medyar-nursing-services' ), $back, wp_unslash( $_POST ) );
		}
	}

	public static function handle_cancel(): void {
		$back = self::filter_args_from_request( wp_unslash( $_POST ), 'filter_' );
		try {
			if ( ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_ASSIGN ) ) {
				throw MNS_Error::forbidden();
			}
			check_admin_referer( 'mns_order_cancel' );
			$oid    = isset( $_POST['order_id'] ) ? (int) $_POST['order_id'] : 0;
			$reason = isset( $_POST['reason'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['reason'] ) ) : '';
			MNS_Order_Machine::transition(
				'cancel_admin',
				array(
					'order_id'      => $oid,
					'reason'        => $reason,
					'actor_user_id' => get_current_user_id(),
					'actor_role'    => 'admin',
				)
			);
			if ( class_exists( 'MNS_Audit', true ) ) {
				MNS_Audit::log( 'cancel_admin', 'order', $oid, null, array( 'reason' => $reason ) );
			}
			$next = isset( $_POST['next_oid'] ) ? (int) $_POST['next_oid'] : 0;
			if ( $next > 0 ) {
				$back['oid'] = $next;
			} else {
				unset( $back['oid'] );
			}
			MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_ASSIGN, 'cancelled', $back );
		} catch ( MNS_Error $e ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_ASSIGN, $e->getMessage(), $back, wp_unslash( $_POST ) );
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'admin_cancel: ' . $e->getMessage() );
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_ASSIGN, __( 'خطای داخلی.', 'medyar-nursing-services' ), $back, wp_unslash( $_POST ) );
		}
	}

	public static function render_page(): void {
		if ( ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_ASSIGN ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_DASHBOARD, 'اجازه ندارید.' );
		}

		$filters = self::filter_from_request();
		$queue   = self::fetch_queue( $filters );
		$queue   = MNS_Admin_Stats::hydrate_orders( $queue );

		$selected_id = isset( $_GET['oid'] ) ? absint( $_GET['oid'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$selected    = null;
		if ( $selected_id > 0 ) {
			foreach ( $queue as $row ) {
				if ( (int) $row['id'] === $selected_id ) {
					$selected = $row;
					break;
				}
			}
		}
		if ( ! $selected && ! empty( $queue ) ) {
			$selected    = $queue[0];
			$selected_id = (int) $selected['id'];
		}

		$mode   = (string) MNS_Settings::get( 'assignment_mode' );
		$filter            = self::filter_query_args( $filters );
		$next_for_selected = $selected ? self::next_oid_after( $selected_id, $filters ) : 0;

		MNS_Admin_Ui::header(
			'تخصیص سفارش‌ها',
			array(
				array( 'label' => 'سفارش تلفنی', 'url' => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MANUAL ) ),
				array( 'label' => 'سفارش‌ها', 'url' => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR ) ),
			)
		);
		MNS_Admin_Ui::lead( 'سفارش را از صف انتخاب کنید، پرستار را تخصیص دهید؛ سفارش بعدی خودکار باز می‌شود.' );

		echo '<div class="mns-assign-board" data-mns-assign-board>';

		/* Queue (inline-start / راست در RTL) */
		echo '<aside class="mns-assign-board__queue postbox mns-box"><div class="postbox-header"><h2>صف تخصیص ' . MNS_Admin_Ui::count_pill( count( $queue ) ) . '</h2></div><div class="inside">';

		echo '<form method="get" class="mns-assign-filters">';
		echo '<input type="hidden" name="page" value="' . esc_attr( MNS_Admin_Menu::SLUG_ASSIGN ) . '" />';
		echo '<div class="mns-assign-filters__grid">';
		echo '<label class="mns-assign-field" for="mns-af-date"><span class="mns-assign-field__label">تاریخ خدمت</span>';
		echo '<input type="text" class="mns-date-input" name="date" id="mns-af-date" dir="ltr" autocomplete="off" placeholder="۱۴۰۵/۰۹/۰۱" value="' . esc_attr( MNS_Admin_Ui::jalali_ymd_input( (string) $filters['date'] ) ) . '" /></label>';
		$dist_opts = array( '0' => 'همه مناطق' );
		for ( $d = 1; $d <= 22; ++$d ) {
			$dist_opts[ (string) $d ] = MNS_Admin_Ui::area_label( 'THR', 1, $d );
		}
		echo '<label class="mns-assign-field"><span class="mns-assign-field__label">منطقه</span>';
		MNS_Admin_Ui::keyed_select( 'district', $dist_opts, (string) $filters['district'], 'mns-autosubmit' );
		echo '</label>';
		echo '<label class="mns-assign-field"><span class="mns-assign-field__label">دسته</span>';
		MNS_Admin_Ui::keyed_select( 'category', self::category_filter_options(), $filters['category'], 'mns-autosubmit' );
		echo '</label>';
		echo '<label class="mns-assign-field"><span class="mns-assign-field__label">مرتب‌سازی</span>';
		MNS_Admin_Ui::keyed_select(
			'sort',
			array(
				'wait'  => 'قدیمی‌ترین انتظار',
				'start' => 'نزدیک‌ترین شروع',
			),
			$filters['sort'],
			'mns-autosubmit'
		);
		echo '</label>';
		echo '<div class="mns-assign-filters__actions">';
		submit_button( 'اعمال فیلتر', 'secondary', 'filter_action', false );
		echo '</div></div></form>';
		$deadline = (int) MNS_Settings::get( 'admin_alert_unassigned_min' );
		echo '<p class="mns-assign-config"><span class="dashicons dashicons-admin-settings" aria-hidden="true"></span><span>حالت: <strong>' . esc_html( 'auto' === $mode ? 'خودکار' : 'دستی' ) . '</strong> · مهلت: <strong>' . esc_html( MNS_Admin_Ui::fa_n( $deadline > 0 ? $deadline : 120 ) ) . ' دقیقه</strong></span></p>';

		self::render_bulk_block( $queue, $filters );

		echo '<ul class="mns-assign-queue" role="list">';
		if ( empty( $queue ) ) {
			echo '<li class="mns-assign-queue__empty">';
			MNS_Admin_Ui::empty_state( 'صف خالی است — همه سفارش‌ها تخصیص یافته‌اند.' );
			echo '</li>';
		} else {
			foreach ( $queue as $row ) {
				$oid    = (int) $row['id'];
				$url    = MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_ASSIGN, array_merge( $filter, array( 'oid' => $oid ) ) );
				$active = $oid === $selected_id;
				echo '<li class="mns-assign-queue__item' . ( $active ? ' is-active' : '' ) . '">';
				echo '<a class="mns-assign-queue__link" href="' . esc_url( $url ) . '" data-mns-queue-link data-oid="' . esc_attr( (string) $oid ) . '">';
				echo '<span class="mns-assign-queue__top"><strong class="mns-assign-queue__code">' . esc_html( MNS_Admin_Ui::code( $row['code'] ) ) . '</strong><span class="mns-assign-queue__ago">' . esc_html( MNS_Admin_Ui::ago( (string) $row['created_at'] ) ) . '</span></span>';
				echo '<span class="mns-assign-queue__svc">' . esc_html( (string) ( $row['service_name'] ?? '—' ) ) . '</span>';
				$urgent_txt = MNS_Urgent::label( (array) $row );
				echo '<span class="mns-assign-queue__when">' . esc_html( MNS_Admin_Ui::jdate( (string) $row['service_date'] ) . ' · ' . ( '' !== $urgent_txt ? $urgent_txt : MNS_Admin_Ui::slot_label( (string) $row['slot_id'] ) ) ) . '</span>';
				echo '<span class="mns-assign-queue__chips">' . self::sla_chips_html( $row ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '</a></li>';
			}
		}
		echo '</ul></div></aside>';

		/* Context (inline-end / چپ در RTL) */
		echo '<div class="mns-assign-board__context postbox mns-box" data-mns-assign-context>';
		echo '<div class="postbox-header"><h2>سفارش انتخاب‌شده</h2></div>';
		echo '<div class="inside" data-mns-assign-context-body>';
		if ( $selected ) {
			self::render_context_body( $selected, $selected_id, $next_for_selected, $filters );
		} else {
			MNS_Admin_Ui::empty_state( 'سفارشی برای تخصیص نیست.', 'dashicons-portfolio' );
		}
		echo '</div></div>';

		echo '</div>';
		MNS_Admin_Ui::footer();
	}

	/**
	 * @param array<string,mixed> $row      Hydrated order.
	 * @param array<string,mixed> $filters Filter state.
	 */
	private static function render_context_body( array $row, int $order_id, int $next_oid, array $filters = array() ): void {
		if ( empty( $filters ) ) {
			$filters = self::filter_from_request();
		}
		$filter_hiddens = self::filter_hidden_fields( $filters );
		$detail         = MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR, array( 'action' => 'view', 'id' => $order_id ) );
		$sugs           = MNS_Assignment::suggestions( $order_id );

		echo '<div class="mns-assign-zone mns-assign-zone--detail">';
		echo '<div class="mns-assign-detail-head">';
		echo '<p class="mns-assign-detail-title"><a class="row-title" href="' . esc_url( $detail ) . '"><strong>' . esc_html( MNS_Admin_Ui::code( $row['code'] ) ) . '</strong></a>';
		echo MNS_Admin_Ui::status_badge( (string) $row['status'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<span class="mns-assign-detail-chips">' . self::sla_chips_html( $row ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</p>';
		echo '<dl class="mns-assign-meta">';
		echo '<div><dt>بیمار</dt><dd>' . esc_html( (string) ( $row['patient_name'] ?? '—' ) ) . '</dd></div>';
		echo '<div><dt>خدمت</dt><dd>' . esc_html( (string) ( $row['service_name'] ?? '—' ) ) . '</dd></div>';
		$urgent_txt = MNS_Urgent::label( (array) $row );
		echo '<div><dt>زمان</dt><dd>' . esc_html( MNS_Admin_Ui::jdate( (string) $row['service_date'] ) . ' · ' . MNS_Admin_Ui::slot_label( (string) $row['slot_id'] ) . ( '' !== $urgent_txt ? ' · ' . $urgent_txt : '' ) ) . '</dd></div>';
		echo '<div><dt>محل</dt><dd>' . esc_html( MNS_Admin_Ui::area_label( (string) $row['province_code'], (int) $row['city_id'], (int) $row['district_no'] ) ) . '</dd></div>';
		echo '<div><dt>جنسیت</dt><dd>' . esc_html( MNS_Admin_Ui::label( 'gender', (string) $row['gender_pref'] ) ) . '</dd></div>';
		echo '<div><dt>تماس</dt><dd class="mns-assign-meta__phone"><a class="mns-phone" href="tel:' . esc_attr( (string) $row['contact_phone'] ) . '" dir="ltr">' . esc_html( MNS_Admin_Ui::phone( (string) $row['contact_phone'] ) ) . '</a>';
		echo '<button type="button" class="button button-small mns-copy" data-copy="' . esc_attr( (string) $row['contact_phone'] ) . '">کپی</button></dd></div>';
		echo '</dl>';
		echo '</div></div>';

		echo '<div class="mns-assign-zone mns-assign-zone--suggest">';
		echo '<h3 class="mns-assign-subtitle">پیشنهاد سیستم</h3>';
		echo '<p class="mns-assign-suggest-lead">پرستاران واجد شرایط، بر اساس سابقه با همین بیمار، رضایت، ظرفیت فعلی و پایبندی (لغو کمتر) مرتب شده‌اند.</p>';
		echo '<ul class="mns-assign-suggestions">';
		foreach ( $sugs as $i => $s ) {
			$nid = (int) ( $s['user_id'] ?? 0 );
			echo '<li class="mns-assign-suggestion' . ( 0 === $i ? ' is-best' : '' ) . '">';
			echo '<div class="mns-assign-suggestion__head"><strong>' . esc_html( MNS_Admin_Ui::nurse_display_name( $nid, (string) ( $s['name'] ?? '' ) ) ) . '</strong>';
			echo '<span class="mns-assign-suggestion__chips">' . self::suggestion_chips_html( $s, $i ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			$reasons = isset( $s['reasons'] ) && is_array( $s['reasons'] ) ? $s['reasons'] : array();
			if ( $reasons ) {
				echo '<ul class="mns-assign-suggestion__reasons">';
				foreach ( $reasons as $line ) {
					$line = trim( (string) $line );
					if ( '' === $line ) {
						continue;
					}
					echo '<li>' . esc_html( $line ) . '</li>';
				}
				echo '</ul>';
			}
			$score_lines = isset( $s['breakdown_lines'] ) && is_array( $s['breakdown_lines'] ) ? $s['breakdown_lines'] : array();
			if ( $score_lines ) {
				echo '<details class="mns-assign-suggestion__scorefold"><summary>جزئیات امتیاز تناسب</summary><ul>';
				foreach ( $score_lines as $line ) {
					echo '<li>' . esc_html( (string) $line ) . '</li>';
				}
				echo '<li class="mns-assign-suggestion__score-total">جمع تناسب: ' . esc_html( MNS_Admin_Ui::fa_n( (int) ( $s['score'] ?? 0 ) ) ) . ' از ۱۰۰</li>';
				echo '</ul></details>';
			}
			echo '</div>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mns-assign-suggest-form">';
			wp_nonce_field( 'mns_order_assign' );
			echo '<input type="hidden" name="action" value="mns_order_assign" />';
			echo $filter_hiddens; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<input type="hidden" name="order_id" value="' . esc_attr( (string) $order_id ) . '" />';
			echo '<input type="hidden" name="nurse_id" value="' . esc_attr( (string) $nid ) . '" />';
			if ( $next_oid > 0 ) {
				echo '<input type="hidden" name="next_oid" value="' . esc_attr( (string) $next_oid ) . '" />';
			}
			submit_button( 'تخصیص', 'primary', 'submit', false );
			echo '</form></li>';
		}
		if ( ! $sugs ) {
			echo '<li class="mns-assign-gap">';
			echo '<p class="mns-assign-gap__msg">' . esc_html( self::assign_gap_message( $order_id ) ) . '</p>';
			echo '<button type="button" class="button button-secondary" data-mns-focus-nurse-picker>انتخاب دستی پرستار</button>';
			echo '</li>';
		}
		echo '</ul></div>';

		$first_nid = ! empty( $sugs[0]['user_id'] ) ? (int) $sugs[0]['user_id'] : 0;
		echo '<div class="mns-assign-zone mns-assign-zone--action">';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mns-assign-main" data-mns-assign-main data-order-id="' . esc_attr( (string) $order_id ) . '">';
		wp_nonce_field( 'mns_order_assign' );
		echo '<input type="hidden" name="action" value="mns_order_assign" />';
		echo $filter_hiddens; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<input type="hidden" name="order_id" value="' . esc_attr( (string) $order_id ) . '" />';
		if ( $next_oid > 0 ) {
			echo '<input type="hidden" name="next_oid" value="' . esc_attr( (string) $next_oid ) . '" data-mns-next-oid />';
		}
		echo '<h3 class="mns-assign-subtitle">پرستار دیگر</h3>';
		self::render_nurse_picker( 'nurse_id', $first_nid );
		$force_on = ! empty( MNS_Admin_Ui::old( 'force' ) );
		echo '<details class="mns-fold"' . ( $force_on ? ' open' : '' ) . '><summary>تخصیص خارج از شرایط (اجباری)</summary>';
		echo '<p><label><input type="checkbox" name="force" value="1" ' . checked( $force_on, true, false ) . ' /> پرستار واجد شرایط نیست؛ با این حال تخصیص داده شود</label></p>';
		echo '<label class="mns-label" for="assign_force_reason">دلیل اجبار</label>';
		echo '<textarea class="large-text" name="force_reason" id="assign_force_reason" rows="2" placeholder="برای تخصیص اجباری الزامی است">' . esc_textarea( (string) MNS_Admin_Ui::old( 'force_reason' ) ) . '</textarea>';
		echo '</details>';
		echo '<p class="mns-form-actions mns-assign-main__actions">';
		submit_button( 'تخصیص پرستار انتخاب‌شده', 'primary large', 'submit', false );
		echo '</p>';
		echo '</form></div>';

		echo '<div class="mns-assign-zone mns-assign-zone--danger">';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mns-assign-cancel">';
		wp_nonce_field( 'mns_order_cancel' );
		echo '<input type="hidden" name="action" value="mns_order_cancel" />';
		echo $filter_hiddens; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<input type="hidden" name="order_id" value="' . esc_attr( (string) $order_id ) . '" />';
		if ( $next_oid > 0 ) {
			echo '<input type="hidden" name="next_oid" value="' . esc_attr( (string) $next_oid ) . '" />';
		}
		echo '<details class="mns-fold mns-fold--danger"' . ( '' !== (string) MNS_Admin_Ui::old( 'reason' ) ? ' open' : '' ) . '><summary>لغو سفارش</summary>';
		echo '<label class="mns-label" for="cancel_reason_assign">دلیل لغو</label>';
		echo '<textarea name="reason" id="cancel_reason_assign" class="large-text" rows="2" required placeholder="مثلاً: بیمار تماس گرفت و منصرف شد">' . esc_textarea( (string) MNS_Admin_Ui::old( 'reason' ) ) . '</textarea>';
		echo '<p class="mns-form-actions">';
		submit_button( 'لغو سفارش', 'delete', 'submit', false, array( 'data-mns-confirm' => 'این سفارش لغو شود؟' ) );
		echo '</p></details>';
		echo '</form></div>';
	}

	/**
	 * @param array<int,array<string,mixed>> $queue   Hydrated orders.
	 * @param array<string,mixed>          $filters Filters.
	 */
	private static function render_bulk_block( array $queue, array $filters ): void {
		if ( empty( $queue ) ) {
			return;
		}
		$plan = array();
		foreach ( $queue as $row ) {
			$sugs = MNS_Assignment::suggestions( (int) $row['id'] );
			$plan[] = array(
				'row'  => $row,
				'best' => $sugs[0] ?? null,
			);
		}
		$assignable = 0;
		foreach ( $plan as $p ) {
			if ( ! empty( $p['best']['user_id'] ) ) {
				++$assignable;
			}
		}
		if ( $assignable <= 0 ) {
			echo '<p class="mns-muted">تخصیص خودکار: پیشنهادی برای صف فعلی نیست.</p>';
			return;
		}
		echo '<details class="mns-assign-bulk">';
		echo '<summary>تخصیص خودکار همه‌ی صف (' . esc_html( MNS_Admin_Ui::fa_n( $assignable ) ) . ')</summary>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mns-assign-bulk-form">';
		wp_nonce_field( 'mns_order_bulk_assign' );
		echo '<input type="hidden" name="action" value="mns_order_bulk_assign" />';
		echo self::filter_hidden_fields( $filters ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<table class="widefat striped mns-compact"><thead><tr><th>سفارش</th><th>پرستار پیشنهادی</th><th>امتیاز</th></tr></thead><tbody>';
		foreach ( $plan as $p ) {
			$row  = $p['row'];
			$best = $p['best'];
			$oid  = (int) $row['id'];
			echo '<tr>';
			echo '<td dir="ltr">' . esc_html( MNS_Admin_Ui::code( $row['code'] ) ) . '</td>';
			if ( $best && ! empty( $best['user_id'] ) ) {
				echo '<td>' . esc_html( MNS_Admin_Ui::nurse_display_name( (int) $best['user_id'], (string) ( $best['name'] ?? '' ) ) );
				echo '<input type="hidden" name="assign[' . esc_attr( (string) $oid ) . ']" value="' . esc_attr( (string) (int) $best['user_id'] ) . '" /></td>';
				echo '<td>' . esc_html( MNS_Admin_Ui::fa_n( (int) ( $best['score'] ?? 0 ) ) ) . '</td>';
			} else {
				echo '<td class="mns-muted">—</td><td>—</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
		submit_button( 'تأیید تخصیص خودکار', 'secondary', 'submit', false, array( 'data-mns-confirm' => 'همه‌ی سطرهای پیشنهاد‌دار بدون پرستار تخصیص شوند؟' ) );
		echo '</form></details>';
	}

	private static function render_nurse_picker( string $input_name, int $selected_id ): void {
		$rows   = MNS_Admin_Ui::approved_nurse_rows();
		$sel_nm = '';
		foreach ( $rows as $r ) {
			if ( (int) $r['id'] === $selected_id ) {
				$sel_nm = (string) $r['name'];
				break;
			}
		}
		$nurses_json = wp_json_encode( $rows );
		?>
		<div class="mns-nurse-picker" data-mns-nurse-picker data-nurses="<?php echo esc_attr( $nurses_json ); ?>">
			<label class="mns-label" for="<?php echo esc_attr( $input_name ); ?>_search">پرستار</label>
			<input type="search" id="<?php echo esc_attr( $input_name ); ?>_search" data-mns-picker-input placeholder="جستجو…" value="<?php echo esc_attr( $sel_nm ); ?>" autocomplete="off" />
			<input type="hidden" name="<?php echo esc_attr( $input_name ); ?>" value="<?php echo esc_attr( (string) $selected_id ); ?>" />
			<div class="mns-picker-list" data-mns-picker-list hidden></div>
		</div>
		<?php
	}

	/**
	 * @param array<string,mixed> $suggestion Suggestion row.
	 */
	private static function suggestion_chips_html( array $suggestion, int $index ): string {
		$out = '';
		if ( 0 === $index ) {
			$out .= MNS_Admin_Ui::flag_chip( 'بهترین گزینه', 'ok' );
		}
		$score = (int) ( $suggestion['score'] ?? 0 );
		$out  .= MNS_Admin_Ui::flag_chip( 'تناسب ' . MNS_Admin_Ui::fa_n( $score ) . '٪', 'info' );
		$open  = array_values( array_filter( array_map( 'intval', (array) ( $suggestion['open_ids'] ?? array() ) ) ) );
		if ( $open ) {
			$one  = 1 === count( $open );
			$url  = MNS_Admin_Ui::url(
				MNS_Admin_Menu::SLUG_MONITOR,
				$one
					? array( 'action' => 'view', 'id' => $open[0] )
					: array( 'view' => 'open', 'nurse_id' => (int) ( $suggestion['user_id'] ?? 0 ) )
			);
			$label = $one
				? ( '۱ سفارش باز' )
				: ( MNS_Admin_Ui::fa_n( count( $open ) ) . ' سفارش باز' );
			$chip = MNS_Admin_Ui::flag_chip( $label, 'warn' );
			$out .= '<a class="mns-chip-link" href="' . esc_url( $url ) . '" title="' . esc_attr( $one ? 'دیدن سفارش باز' : 'دیدن سفارش‌های باز این پرستار' ) . '">' . $chip . '</a>';
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $row Order row.
	 */
	private static function assign_gap_message( int $order_id ): string {
		$order = MNS_Order_Machine::get_order( $order_id );
		if ( ! is_array( $order ) ) {
			return 'پیشنهادی نیست — پرستار دیگر را دستی انتخاب کنید.';
		}
		if ( ! class_exists( 'MNS_Eligibility', true ) ) {
			return 'هیچ پرستار واجدی برای این سفارش نیست.';
		}
		$scope_row = array(
			'service_id'    => (int) $order['service_id'],
			'province_code' => (string) ( $order['province_code'] ?? '' ),
			'city_id'       => (int) ( $order['city_id'] ?? 0 ),
			'district_no'   => (int) ( $order['district_no'] ?? 0 ),
			'service_date'  => (string) ( $order['service_date'] ?? '' ),
			'slot_id'       => (string) ( $order['slot_id'] ?? '' ),
			'gender_pref'   => (string) ( $order['gender_pref'] ?? '' ),
			'urgent_at'     => MNS_Urgent::scope_time( $order ),
		);
		$list = MNS_Eligibility::nurses_for( $scope_row );
		if ( empty( $list ) ) {
			if ( class_exists( 'MNS_Availability', true ) ) {
				$chk = MNS_Availability::check( $scope_row );
				$msg = isset( $chk['message'] ) ? trim( (string) $chk['message'] ) : '';
				if ( '' !== $msg ) {
					return $msg;
				}
			}
			return 'هیچ پرستار واجدی برای این منطقه/جنسیت/بازه نیست.';
		}
		return 'پرستار واجد هست اما ظرفیت این بازه پر است — انتخاب دستی یا اجبار.';
	}

	private static function sla_chips_html( array $row ): string {
		$out    = '';
		$thresh = (int) MNS_Settings::get( 'admin_alert_unassigned_min' );
		if ( $thresh <= 0 ) {
			$thresh = 120;
		}
		$slot  = (string) ( $row['slot_id'] ?? '' );
		$date  = (string) ( $row['service_date'] ?? '' );
		$start = ( $date && $slot ) ? MNS_Time::slot_start_ts( $date, $slot ) : 0;
		if ( $start > 0 && $start > MNS_Time::now() && ( $start - MNS_Time::now() ) <= ( $thresh * 60 ) ) {
			$out .= MNS_Admin_Ui::flag_chip( 'شروع نزدیک', 'warn' );
		}
		// created_at is stored in UTC.
		$created = ! empty( $row['created_at'] ) ? (int) strtotime( (string) $row['created_at'] . ' UTC' ) : 0;
		$days    = max( 1, (int) MNS_Settings::get( 'long_wait_days' ) );
		if ( $created > 0 && ( MNS_Time::now() - $created ) >= ( $days * DAY_IN_SECONDS ) ) {
			$out .= MNS_Admin_Ui::flag_chip( 'انتظار طولانی', 'danger' );
		}
		$out .= MNS_Admin_Ui::flag_chip( 'بدون پرستار', 'danger' );
		return $out;
	}

	/**
	 * @return array{date:string,district:int,category:string,sort:string}
	 */
	private static function filter_from_request(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return self::filter_from_get( wp_unslash( $_GET ) );
	}

	/**
	 * @param array<string,mixed> $src GET/POST.
	 * @return array{date:string,district:int,category:string,sort:string}
	 */
	private static function filter_from_get( array $src ): array {
		$sort = isset( $src['sort'] ) ? sanitize_key( (string) $src['sort'] ) : 'wait';
		if ( ! in_array( $sort, array( 'wait', 'start' ), true ) ) {
			$sort = 'wait';
		}
		return array(
			'date'     => isset( $src['date'] ) ? MNS_Admin_Ui::parse_service_date_filter( sanitize_text_field( (string) $src['date'] ) ) : '',
			'district' => isset( $src['district'] ) ? (int) $src['district'] : 0,
			'category' => isset( $src['category'] ) ? sanitize_key( (string) $src['category'] ) : '',
			'sort'     => $sort,
		);
	}

	/**
	 * @param array<string,mixed> $src POST body (ajax).
	 * @return array{date:string,district:int,category:string,sort:string}
	 */
	private static function filter_from_post( array $src ): array {
		$out = self::filter_from_get( $src );
		foreach ( array( 'date', 'district', 'category', 'sort' ) as $k ) {
			$fk = 'filter_' . $k;
			if ( isset( $src[ $fk ] ) ) {
				if ( 'district' === $k ) {
					$out[ $k ] = (int) $src[ $fk ];
				} elseif ( 'category' === $k ) {
					$out[ $k ] = sanitize_key( (string) $src[ $fk ] );
				} elseif ( 'sort' === $k ) {
					$out[ $k ] = sanitize_key( (string) $src[ $fk ] );
				} else {
					$out[ $k ] = sanitize_text_field( (string) $src[ $fk ] );
				}
			}
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $filters Filters.
	 * @return array<string,scalar>
	 */
	private static function filter_query_args( array $filters ): array {
		$out = array();
		if ( '' !== $filters['date'] ) {
			$out['date'] = $filters['date'];
		}
		if ( $filters['district'] > 0 ) {
			$out['district'] = $filters['district'];
		}
		if ( '' !== $filters['category'] ) {
			$out['category'] = $filters['category'];
		}
		if ( 'wait' !== $filters['sort'] ) {
			$out['sort'] = $filters['sort'];
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $src Request array.
	 * @param string              $pfx Hidden field prefix.
	 * @return array<string,scalar>
	 */
	private static function filter_args_from_request( array $src, string $pfx = '' ): array {
		$keys = array( 'date', 'district', 'category', 'sort', 'oid' );
		$out  = array();
		foreach ( $keys as $k ) {
			$key = $pfx . $k;
			if ( ! isset( $src[ $key ] ) && ! isset( $src[ $k ] ) ) {
				continue;
			}
			$val = isset( $src[ $key ] ) ? $src[ $key ] : $src[ $k ];
			if ( 'district' === $k || 'oid' === $k ) {
				$out[ $k ] = (int) $val;
			} elseif ( 'category' === $k || 'sort' === $k ) {
				$out[ $k ] = sanitize_key( (string) $val );
			} else {
				$out[ $k ] = sanitize_text_field( (string) $val );
			}
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $filters Filters.
	 */
	private static function filter_hidden_fields( array $filters ): string {
		$out = '';
		foreach ( self::filter_query_args( $filters ) as $k => $v ) {
			$out .= '<input type="hidden" name="filter_' . esc_attr( $k ) . '" value="' . esc_attr( (string) $v ) . '" />';
		}
		return $out;
	}

	/**
	 * @return array<string,string>
	 */
	private static function category_filter_options(): array {
		$out = array( '' => 'همه دسته‌ها' );
		if ( ! class_exists( 'MNS_Services', true ) ) {
			return $out;
		}
		foreach ( MNS_Services::list_active() as $svc ) {
			$cat = (string) ( $svc['category'] ?? '' );
			if ( '' === $cat || isset( $out[ $cat ] ) ) {
				continue;
			}
			$out[ $cat ] = (string) ( $svc['category_label'] ?? $cat );
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $filters Filters.
	 * @return array<int,array<string,mixed>>
	 */
	private static function fetch_queue( array $filters, int $limit = 250 ): array {
		global $wpdb;
		$table  = MNS_DB::table( 'orders' );
		$where  = array( 'status = %s', '(nurse_user_id IS NULL OR nurse_user_id = 0)' );
		$params = array( MNS_Order_Status::SUBMITTED );

		if ( '' !== $filters['date'] ) {
			$where[]  = 'service_date = %s';
			$params[] = $filters['date'];
		}
		if ( $filters['district'] > 0 ) {
			$where[]  = 'district_no = %d';
			$params[] = (int) $filters['district'];
		}
		if ( '' !== $filters['category'] && class_exists( 'MNS_Services', true ) ) {
			$sids = array();
			foreach ( MNS_Services::list_active() as $svc ) {
				if ( (string) ( $svc['category'] ?? '' ) === $filters['category'] ) {
					$sids[] = (int) $svc['id'];
				}
			}
			if ( ! $sids ) {
				return array();
			}
			$in     = implode( ',', array_map( 'intval', $sids ) );
			$where[] = "service_id IN ({$in})"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		$order_sql = 'start' === $filters['sort']
			? 'service_date ASC, slot_id ASC, created_at ASC'
			: 'created_at ASC';

		$sql     = 'SELECT * FROM ' . $table . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY ' . $order_sql . ' LIMIT %d';
		$params[] = $limit;
		$prepared = $wpdb->prepare( $sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows     = $wpdb->get_results( $prepared, ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Next queue item after current id (same filter/sort).
	 *
	 * @param array<string,mixed> $filters Filters.
	 */
	private static function next_oid_after( int $current_oid, array $filters ): int {
		$queue = self::fetch_queue( $filters );
		$found = false;
		foreach ( $queue as $row ) {
			$oid = (int) $row['id'];
			if ( $found ) {
				return $oid;
			}
			if ( $oid === $current_oid ) {
				$found = true;
			}
		}
		return 0;
	}

	public static function find_or_create_account_public( string $mobile ): int {
		return self::find_or_create_account( $mobile );
	}

	private static function find_or_create_account( string $mobile ): int {
		if ( class_exists( '\DrPlus\Utils\User' ) && is_callable( array( '\DrPlus\Utils\User', 'get_user_by_phone' ) ) ) {
			$uid = (int) \DrPlus\Utils\User::get_user_by_phone( $mobile );
			if ( $uid > 0 ) {
				return $uid;
			}
		}
		$login    = 'mns_p_' . substr( $mobile, -10 );
		$existing = get_user_by( 'login', $login );
		if ( $existing ) {
			return (int) $existing->ID;
		}
		$uid = wp_insert_user(
			array(
				'user_login' => $login,
				'user_pass'  => wp_generate_password( 16 ),
				'user_email' => $login . '@medyar.invalid',
				'role'       => 'subscriber',
			)
		);
		if ( is_wp_error( $uid ) ) {
			throw MNS_Error::server( $uid->get_error_message() );
		}
		$uid = (int) $uid;
		if ( class_exists( '\DrPlus\Utils\User' ) && is_callable( array( '\DrPlus\Utils\User', 'set_phone' ) ) ) {
			\DrPlus\Utils\User::set_phone( $uid, $mobile );
		} else {
			update_user_meta( $uid, 'billing_phone', $mobile );
		}
		return $uid;
	}
}