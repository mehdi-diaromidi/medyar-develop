<?php
/**
 * Global audit log admin (T-K.4) — manage_options only.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Admin_Audit {

	public const SLUG = 'mns-audit';

	public static function boot(): void {
		// No admin-post handlers; CSV via load.
	}

	public static function load(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( isset( $_GET['mns_dl'] ) && 'audit' === sanitize_key( (string) $_GET['mns_dl'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			check_admin_referer( 'mns_export_audit' );
			self::stream_csv();
		}
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( 'فقط مدیرکل می‌تواند گزارش تغییرات را ببیند.' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$f = array(
			'actor'     => isset( $_GET['actor'] ) ? absint( $_GET['actor'] ) : 0,
			'entity'    => isset( $_GET['entity'] ) ? sanitize_key( (string) $_GET['entity'] ) : '',
			'action'    => isset( $_GET['action_key'] ) ? sanitize_key( (string) $_GET['action_key'] ) : '',
			'date_from' => isset( $_GET['date_from'] ) ? MNS_Admin_Ui::parse_service_date_filter( wp_unslash( (string) $_GET['date_from'] ) ) : '',
			'date_to'   => isset( $_GET['date_to'] ) ? MNS_Admin_Ui::parse_service_date_filter( wp_unslash( (string) $_GET['date_to'] ) ) : '',
			'p'         => isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1,
			'per'       => 20,
		);
		// phpcs:enable
		$pack  = MNS_Audit::query( $f );
		$total = (int) $pack['total'];
		$pages = max( 1, (int) ceil( $total / $f['per'] ) );

		MNS_Admin_Ui::header( 'گزارش تغییرات' );

		echo '<form method="get" class="mns-filters">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '" />';
		printf( '<input type="number" name="actor" class="mns-num-wide" placeholder="شناسه‌ی کاربر" aria-label="شناسه‌ی کاربر انجام‌دهنده" value="%s" /> ', esc_attr( $f['actor'] ? (string) $f['actor'] : '' ) );
		MNS_Admin_Ui::keyed_select(
			'entity',
			array(
				''         => 'همه موجودیت‌ها',
				'order'    => 'سفارش',
				'nurse'    => 'پرستار',
				'service'  => 'خدمت',
				'invoice'  => 'فاکتور',
				'setting'  => 'تنظیمات',
				'service_category' => 'دسته خدمت',
			),
			$f['entity']
		);
		// UI polish: pick the action by its Persian label instead of typing a technical key.
		$act_opts = array( '' => 'همه عملیات‌ها' ) + MNS_Admin_Ui::label_options( 'audit_action' );
		if ( '' !== (string) $f['action'] && ! isset( $act_opts[ (string) $f['action'] ] ) ) {
			$act_opts[ (string) $f['action'] ] = MNS_Admin_Ui::label( 'audit_action', (string) $f['action'] );
		}
		echo '<label class="screen-reader-text" for="mns-audit-action">عملیات</label>';
		MNS_Admin_Ui::keyed_select( 'action_key', $act_opts, (string) $f['action'], '', 'mns-audit-action' );
		echo ' ';
		printf( '<input type="text" class="mns-date-input" name="date_from" value="%s" placeholder="از تاریخ" dir="ltr" autocomplete="off" aria-label="از تاریخ" /> ', esc_attr( MNS_Admin_Ui::jalali_ymd_input( $f['date_from'] ) ) );
		printf( '<input type="text" class="mns-date-input" name="date_to" value="%s" placeholder="تا تاریخ" dir="ltr" autocomplete="off" aria-label="تا تاریخ" /> ', esc_attr( MNS_Admin_Ui::jalali_ymd_input( $f['date_to'] ) ) );
		submit_button( 'فیلتر', '', 'filter_action', false );
		$export = wp_nonce_url(
			add_query_arg(
				array_filter(
					array(
						'page'       => self::SLUG,
						'mns_dl' => 'audit',
						'actor'      => $f['actor'],
						'entity'     => $f['entity'],
						'action_key' => $f['action'],
						'date_from'  => $f['date_from'],
						'date_to'    => $f['date_to'],
					)
				),
				admin_url( 'admin.php' )
			),
			'mns_export_audit'
		);
		echo ' <a class="button" href="' . esc_url( $export ) . '">CSV</a>';
		echo '</form>';

		echo '<p class="mns-muted">' . esc_html( MNS_Admin_Ui::fa_n( $total ) ) . ' مورد · برگه‌ی ' . esc_html( MNS_Admin_Ui::fa_n( $f['p'] ) ) . ' از ' . esc_html( MNS_Admin_Ui::fa_n( $pages ) ) . '</p>';

		echo '<table class="widefat striped"><thead><tr><th>زمان</th><th>عامل</th><th>عملیات</th><th>موجودیت</th><th>تغییر</th></tr></thead><tbody>';
		if ( ! $pack['rows'] ) {
			echo '<tr><td colspan="5">';
			MNS_Admin_Ui::empty_state( 'رویدادی با این فیلترها نیست.', 'dashicons-backup' );
			echo '</td></tr>';
		}
		foreach ( $pack['rows'] as $r ) {
			$actor = (int) ( $r['actor_user_id'] ?? 0 );
			$ent   = (string) ( $r['entity'] ?? '' );
			$eid   = (int) ( $r['entity_id'] ?? 0 );
			$link  = self::entity_url( $ent, $eid );
			$diff  = MNS_Audit::diff_lines(
				is_array( $r['before_arr'] ?? null ) ? $r['before_arr'] : array(),
				is_array( $r['after_arr'] ?? null ) ? $r['after_arr'] : array()
			);
			echo '<tr>';
			echo '<td>' . esc_html( MNS_Admin_Ui::jdate( (string) ( $r['created_at'] ?? '' ), true ) ) . '</td>';
			echo '<td>' . esc_html( MNS_Admin_Ui::user_name( $actor ) ) . '</td>';
			echo '<td>' . esc_html( MNS_Admin_Ui::label( 'audit_action', (string) ( $r['action'] ?? '' ) ) ) . '</td>';
			echo '<td>';
			$ent_lab = MNS_Admin_Ui::label( 'audit_entity', $ent );
			if ( $link ) {
				echo '<a href="' . esc_url( $link ) . '">' . esc_html( $ent_lab . ' #' . $eid ) . '</a>';
			} else {
				echo esc_html( $ent_lab . ( $eid ? ' #' . $eid : '' ) );
			}
			echo '</td><td>';
			if ( $diff ) {
				echo '<ul class="mns-audit-diff">';
				foreach ( $diff as $line ) {
					echo '<li>' . esc_html( $line ) . '</li>';
				}
				echo '</ul>';
			} else {
				echo '<span class="mns-muted">—</span>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';

		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">';
			echo paginate_links(
				array(
					'base'      => add_query_arg( 'paged', '%#%' ),
					'format'    => '',
					'current'   => $f['p'],
					'total'     => $pages,
					'prev_text' => '‹',
					'next_text' => '›',
				)
			);
			echo '</div></div>';
		}
		MNS_Admin_Ui::footer();
	}

	private static function entity_url( string $entity, int $id ): string {
		if ( $id <= 0 ) {
			return '';
		}
		if ( 'order' === $entity ) {
			return MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR, array( 'action' => 'view', 'id' => $id ) );
		}
		if ( 'nurse' === $entity ) {
			return MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_NURSES, array( 'action' => 'view', 'id' => $id ) );
		}
		if ( 'service' === $entity ) {
			return MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_SERVICES, array( 'edit' => $id ) );
		}
		if ( 'invoice' === $entity ) {
			return MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_FINANCE, array( 'tab' => 'invoices' ) );
		}
		return '';
	}

	private static function stream_csv(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$f = array(
			'actor'     => isset( $_GET['actor'] ) ? absint( $_GET['actor'] ) : 0,
			'entity'    => isset( $_GET['entity'] ) ? sanitize_key( (string) $_GET['entity'] ) : '',
			'action'    => isset( $_GET['action_key'] ) ? sanitize_key( (string) $_GET['action_key'] ) : '',
			'date_from' => isset( $_GET['date_from'] ) ? (string) $_GET['date_from'] : '',
			'date_to'   => isset( $_GET['date_to'] ) ? (string) $_GET['date_to'] : '',
			'p'         => 1,
			'per'       => 5000,
		);
		// phpcs:enable
		$pack = MNS_Audit::query( $f );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=mns-audit.csv' );
		$out = fopen( 'php://output', 'w' );
		if ( ! $out ) {
			exit;
		}
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, array( 'زمان', 'عامل', 'عملیات', 'موجودیت', 'شناسه', 'تغییر' ) );
		foreach ( $pack['rows'] as $r ) {
			$diff = MNS_Audit::diff_lines(
				is_array( $r['before_arr'] ?? null ) ? $r['before_arr'] : array(),
				is_array( $r['after_arr'] ?? null ) ? $r['after_arr'] : array()
			);
			fputcsv(
				$out,
				array(
					(string) ( $r['created_at'] ?? '' ),
					(string) (int) ( $r['actor_user_id'] ?? 0 ),
					(string) ( $r['action'] ?? '' ),
					(string) ( $r['entity'] ?? '' ),
					(string) (int) ( $r['entity_id'] ?? 0 ),
					implode( ' | ', $diff ),
				)
			);
		}
		fclose( $out );
		exit;
	}
}
