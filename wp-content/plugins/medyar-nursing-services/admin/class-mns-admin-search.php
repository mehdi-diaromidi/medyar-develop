<?php
/**
 * Global admin search (T-L.2).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Admin_Search {

	public const PAGE = 'mns-search';

	public static function boot(): void {
		add_action( 'wp_ajax_mns_admin_search', array( __CLASS__, 'ajax' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 80 );
	}

	/**
	 * @param WP_Admin_Bar $bar Bar.
	 */
	public static function admin_bar( $bar ): void {
		if ( ! is_admin() ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( MNS_Roles::CAP_MANAGE ) && ! current_user_can( MNS_Roles::CAP_MANAGE_ORDERS ) && ! current_user_can( MNS_Roles::CAP_MANAGE_NURSES ) && ! current_user_can( MNS_Roles::CAP_MANAGE_FINANCE ) ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'mns-global-search',
				'title' => 'جستجوی خدمات پرستاری',
				'href'  => MNS_Admin_Ui::url( self::PAGE ),
			)
		);
		$bar->add_node(
			array(
				'id'     => 'mns-quick-manual',
				'parent' => 'mns-global-search',
				'title'  => 'سفارش تلفنی',
				'href'   => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MANUAL ),
			)
		);
		$bar->add_node(
			array(
				'id'     => 'mns-quick-today',
				'parent' => 'mns-global-search',
				'title'  => 'بورد امروز',
				'href'   => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR, array( 'view' => 'today' ) ),
			)
		);
	}

	public static function ajax(): void {
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( MNS_Roles::CAP_MANAGE ) && ! current_user_can( MNS_Roles::CAP_MANAGE_ORDERS ) && ! current_user_can( MNS_Roles::CAP_MANAGE_NURSES ) && ! current_user_can( MNS_Roles::CAP_MANAGE_FINANCE ) ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
		check_ajax_referer( 'mns_admin_search', 'nonce' );
		$q = isset( $_REQUEST['q'] ) ? sanitize_text_field( wp_unslash( (string) $_REQUEST['q'] ) ) : '';
		wp_send_json_success( self::search( $q ) );
	}

	/**
	 * @return array{q:string,direct:?string,groups:array<string,array<int,array{label:string,url:string}>>}
	 */
	public static function search( string $q ): array {
		$q = trim( $q );
		$out = array(
			'q'      => $q,
			'direct' => null,
			'groups' => array(
				'orders'  => array(),
				'patients'=> array(),
				'nurses'  => array(),
				'invoices'=> array(),
			),
		);
		if ( mb_strlen( $q ) < 2 ) {
			return $out;
		}
		global $wpdb;
		$digits = preg_replace( '/\D+/', '', $q );
		$like   = '%' . $wpdb->esc_like( $q ) . '%';

		if ( MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_MONITOR ) ) {
			$ot = MNS_DB::table( 'orders' );
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, code, status FROM {$ot} WHERE code = %s OR code LIKE %s OR CAST(id AS CHAR) = %s ORDER BY id DESC LIMIT 8", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$q,
					$like,
					$q
				),
				ARRAY_A
			);
			foreach ( (array) $rows as $r ) {
				$url = MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR, array( 'action' => 'view', 'id' => (int) $r['id'] ) );
				$out['groups']['orders'][] = array(
					'label' => (string) ( $r['code'] ?? $r['id'] ),
					'url'   => $url,
				);
				if ( isset( $r['code'] ) && strcasecmp( (string) $r['code'], $q ) === 0 ) {
					$out['direct'] = $url;
				}
			}
		}

		if ( MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_PATIENTS ) && class_exists( 'MNS_Admin_Accounts', true ) ) {
			$pack = MNS_Admin_Accounts::query( array( 's' => $q, 'p' => 1, 'per' => 8 ) );
			foreach ( $pack['rows'] as $r ) {
				$uid = (int) ( $r['id'] ?? 0 );
				$url = MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_PATIENTS, array( 'mns_account' => $uid ) );
				$out['groups']['patients'][] = array(
					'label' => trim( (string) ( $r['display_name'] ?? '' ) . ' ' . (string) ( $r['phone'] ?? '' ) ),
					'url'   => $url,
				);
				$ph = preg_replace( '/\D+/', '', (string) ( $r['phone'] ?? '' ) );
				if ( $digits && $ph && $digits === $ph ) {
					$out['direct'] = $url;
				}
			}
		}

		if ( MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_NURSES ) ) {
			$nt = MNS_DB::table( 'nurses' );
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT user_id, national_id FROM {$nt} WHERE national_id = %s OR CAST(user_id AS CHAR) = %s LIMIT 8", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$q,
					$q
				),
				ARRAY_A
			);
			foreach ( (array) $rows as $r ) {
				$uid  = (int) ( $r['user_id'] ?? 0 );
				$user = get_userdata( $uid );
				$url  = MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_NURSES, array( 'mns_nurse' => $uid ) );
				$out['groups']['nurses'][] = array(
					'label' => $user ? (string) $user->display_name : ( '#' . $uid ),
					'url'   => $url,
				);
				if ( ! empty( $r['national_id'] ) && (string) $r['national_id'] === $q ) {
					$out['direct'] = $url;
				}
			}
			// Name search via WP users with nurse role — limited.
			$users = get_users(
				array(
					'role'   => MNS_Roles::ROLE_NURSE,
					'search' => '*' . $q . '*',
					'number' => 8,
					'fields' => array( 'ID', 'display_name' ),
				)
			);
			foreach ( $users as $u ) {
				$url = MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_NURSES, array( 'mns_nurse' => (int) $u->ID ) );
				$out['groups']['nurses'][] = array(
					'label' => (string) $u->display_name,
					'url'   => $url,
				);
			}
			$out['groups']['nurses'] = array_slice( $out['groups']['nurses'], 0, 8 );
		}

		if ( MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_FINANCE ) && class_exists( 'MNS_Migrations', true ) && MNS_Migrations::current_version() >= 2 ) {
			$it = MNS_DB::table( 'invoices' );
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, number, amount, status FROM {$it} WHERE number = %s OR number LIKE %s OR CAST(id AS CHAR) = %s ORDER BY id DESC LIMIT 8", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$q,
					$like,
					$q
				),
				ARRAY_A
			);
			foreach ( (array) $rows as $r ) {
				$url = MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_FINANCE, array( 'tab' => 'invoices', 's' => (string) ( $r['number'] ?? '' ) ) );
				$out['groups']['invoices'][] = array(
					'label' => (string) ( $r['number'] ?? $r['id'] ) . ' — ' . MNS_Admin_Ui::money( (int) ( $r['amount'] ?? 0 ) ),
					'url'   => $url,
				);
				if ( isset( $r['number'] ) && (string) $r['number'] === $q ) {
					$out['direct'] = $url;
				}
			}
		}

		return $out;
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( MNS_Roles::CAP_MANAGE ) && ! current_user_can( MNS_Roles::CAP_MANAGE_ORDERS ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_DASHBOARD, 'دسترسی ندارید.' );
		}
		$q    = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$pack = self::search( $q );
		if ( ! empty( $pack['direct'] ) && $q ) {
			wp_safe_redirect( $pack['direct'] );
			exit;
		}
		MNS_Admin_Ui::header( 'جستجو' );
		echo '<form method="get" class="mns-search-page">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '" />';
		echo '<input type="search" name="q" value="' . esc_attr( $q ) . '" class="regular-text" placeholder="کد سفارش، موبایل، نام، کد ملی، فاکتور" autofocus /> ';
		submit_button( 'جستجو', 'primary', '', false );
		echo '</form>';
		$labels = array(
			'orders'   => 'سفارش‌ها',
			'patients' => 'بیماران',
			'nurses'   => 'پرستاران',
			'invoices' => 'فاکتورها',
		);
		$any = false;
		foreach ( $labels as $key => $lab ) {
			$rows = $pack['groups'][ $key ] ?? array();
			if ( ! $rows ) {
				continue;
			}
			$any = true;
			echo '<section class="mns-search-group">';
			echo '<h2>' . esc_html( $lab ) . ' <span class="mns-muted">(' . esc_html( MNS_Admin_Ui::fa_n( count( $rows ) ) ) . ')</span></h2>';
			echo '<ul>';
			foreach ( $rows as $row ) {
				echo '<li><a href="' . esc_url( $row['url'] ) . '">' . esc_html( $row['label'] ) . '</a></li>';
			}
			echo '</ul></section>';
		}
		if ( $q && ! $any ) {
			echo '<p class="mns-muted">موردی یافت نشد.</p>';
		}
		MNS_Admin_Ui::footer();
	}
}
