<?php
/**
 * Admin: زباله‌دان — list / restore / purge soft-deleted batches.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Admin_Trash {

	public const SLUG = 'mns-trash';

	public static function boot(): void {
		add_action( 'admin_post_mns_trash_restore', array( __CLASS__, 'handle_restore' ) );
		add_action( 'admin_post_mns_trash_purge', array( __CLASS__, 'handle_purge' ) );
		add_action( 'admin_post_mns_trash_item', array( __CLASS__, 'handle_trash_item' ) );
	}

	public static function can_access(): bool {
		return current_user_can( 'manage_options' )
			|| current_user_can( MNS_Roles::CAP_MANAGE )
			|| current_user_can( MNS_Roles::CAP_MANAGE_ORDERS );
	}

	public static function load(): void {
		// Reserved for future CSV export.
	}

	public static function render(): void {
		if ( ! self::can_access() ) {
			wp_die( esc_html( 'دسترسی ندارید.' ) );
		}

		if ( ! MNS_Trash::ready() ) {
			MNS_Admin_Ui::header( 'زباله‌دان' );
			echo '<div class="notice notice-warning"><p>برای فعال‌شدن زباله‌دان، مهاجرت پایگاه‌داده (نسخه‌ی ۷) باید اجرا شده باشد؛ یک صفحه‌ی پیشخوان را دوباره باز کنید.</p></div>';
			MNS_Admin_Ui::footer();
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$f = array(
			'entity' => isset( $_GET['entity'] ) ? sanitize_key( (string) $_GET['entity'] ) : '',
			's'      => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['s'] ) ) : '',
			'p'      => isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1,
			'per'    => 20,
		);
		// phpcs:enable
		$pack  = MNS_Trash::query_roots( $f );
		$total = (int) $pack['total'];
		$pages = max( 1, (int) ceil( $total / $f['per'] ) );

		$batch = isset( $_GET['batch'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['batch'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $batch ) {
			self::render_batch( $batch );
			return;
		}

		MNS_Admin_Ui::header( 'زباله‌دان' );

		echo '<form method="get" class="mns-filters">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '" />';
		$opts = array( '' => 'همه انواع' );
		foreach ( MNS_Trash::ENTITIES as $k => $lab ) {
			$opts[ $k ] = $lab;
		}
		MNS_Admin_Ui::keyed_select( 'entity', $opts, $f['entity'] );
		printf( '<input type="search" name="s" value="%s" placeholder="جستجو…" /> ', esc_attr( $f['s'] ) );
		submit_button( 'فیلتر', '', 'filter_action', false );
		echo '</form>';

		echo '<p class="mns-muted">' . esc_html( MNS_Admin_Ui::fa_n( $total ) ) . ' مورد · برگه‌ی ' . esc_html( MNS_Admin_Ui::fa_n( $f['p'] ) ) . ' از ' . esc_html( MNS_Admin_Ui::fa_n( $pages ) ) . '</p>';

		echo '<table class="widefat striped"><thead><tr><th>زمان</th><th>نوع</th><th>عنوان</th><th>مرتبط</th><th>حذف‌کننده</th><th>اقدام</th></tr></thead><tbody>';
		if ( ! $pack['rows'] ) {
			echo '<tr><td colspan="6">';
			MNS_Admin_Ui::empty_state( 'زباله‌دان خالی است.', 'dashicons-trash' );
			echo '</td></tr>';
		}
		foreach ( $pack['rows'] as $r ) {
			$bid = (string) $r['batch_id'];
			echo '<tr>';
			echo '<td>' . esc_html( MNS_Admin_Ui::jdate( (string) ( $r['trashed_at'] ?? '' ), true ) ) . '</td>';
			echo '<td>' . esc_html( (string) ( $r['entity_label'] ?? $r['entity'] ) ) . '</td>';
			echo '<td><a href="' . esc_url( MNS_Admin_Ui::url( self::SLUG, array( 'batch' => $bid ) ) ) . '">' . esc_html( (string) $r['label'] ) . '</a></td>';
			$cc = (int) ( $r['cascade_count'] ?? 0 );
			echo '<td>' . esc_html( $cc > 0 ? MNS_Admin_Ui::fa_n( $cc ) . ' مورد مرتبط' : '—' ) . '</td>';
			echo '<td>' . esc_html( MNS_Admin_Ui::user_name( (int) ( $r['trashed_by'] ?? 0 ) ) ) . '</td>';
			echo '<td class="mns-row-actions">';
			self::action_forms( $bid );
			echo '</td>';
			echo '</tr>';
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

	private static function render_batch( string $batch ): void {
		$rows = MNS_Trash::batch_rows( $batch );
		MNS_Admin_Ui::header(
			'جزئیات حذف',
			array(
				array( 'label' => 'بازگشت به زباله‌دان', 'url' => MNS_Admin_Ui::url( self::SLUG ) ),
			)
		);
		if ( ! $rows ) {
			echo '<div class="notice notice-error"><p>بسته یافت نشد.</p></div>';
			MNS_Admin_Ui::footer();
			return;
		}
		echo '<p class="mns-row-actions">';
		self::action_forms( $batch );
		echo '</p>';
		echo '<table class="widefat striped"><thead><tr><th>نقش</th><th>نوع</th><th>شناسه</th><th>عنوان</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$lab = MNS_Trash::ENTITIES[ (string) $r['entity'] ] ?? (string) $r['entity'];
			echo '<tr>';
			echo '<td>' . esc_html( ! empty( $r['is_root'] ) ? 'اصلی' : 'مرتبط' ) . '</td>';
			echo '<td>' . esc_html( $lab ) . '</td>';
			echo '<td>' . esc_html( MNS_Admin_Ui::fa_n( (int) $r['entity_id'] ) ) . '</td>';
			echo '<td>' . esc_html( (string) $r['label'] ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
		MNS_Admin_Ui::footer();
	}

	private static function action_forms( string $batch ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
		wp_nonce_field( 'mns_trash_restore' );
		echo '<input type="hidden" name="action" value="mns_trash_restore" />';
		echo '<input type="hidden" name="batch_id" value="' . esc_attr( $batch ) . '" />';
		submit_button( 'بازیابی', 'secondary', 'submit', false, array( 'data-mns-confirm' => 'این مورد و موارد مرتبط بازیابی شوند؟' ) );
		echo '</form> ';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
		wp_nonce_field( 'mns_trash_purge' );
		echo '<input type="hidden" name="action" value="mns_trash_purge" />';
		echo '<input type="hidden" name="batch_id" value="' . esc_attr( $batch ) . '" />';
		submit_button( 'حذف دائمی', 'delete', 'submit', false, array( 'data-mns-confirm' => 'حذف دائمی غیرقابل بازگشت است. ادامه؟' ) );
		echo '</form>';
	}

	public static function handle_restore(): void {
		if ( ! self::can_access() ) {
			wp_die( esc_html( 'دسترسی ندارید.' ) );
		}
		check_admin_referer( 'mns_trash_restore' );
		$batch = isset( $_POST['batch_id'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['batch_id'] ) ) : '';
		try {
			MNS_Trash::restore( $batch );
			MNS_Admin_Ui::redirect( self::SLUG, 'restored' );
		} catch ( MNS_Error $e ) {
			MNS_Admin_Ui::fail( self::SLUG, $e->getMessage() );
		}
	}

	public static function handle_purge(): void {
		if ( ! self::can_access() ) {
			wp_die( esc_html( 'دسترسی ندارید.' ) );
		}
		check_admin_referer( 'mns_trash_purge' );
		$batch = isset( $_POST['batch_id'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['batch_id'] ) ) : '';
		try {
			MNS_Trash::purge( $batch );
			MNS_Admin_Ui::redirect( self::SLUG, 'purged' );
		} catch ( MNS_Error $e ) {
			MNS_Admin_Ui::fail( self::SLUG, $e->getMessage() );
		}
	}

	/**
	 * Generic trash from other admin screens: entity + entity_id (+ redirect).
	 */
	public static function handle_trash_item(): void {
		if ( ! self::can_access() ) {
			wp_die( esc_html( 'دسترسی ندارید.' ) );
		}
		check_admin_referer( 'mns_trash_item' );
		$entity = isset( $_POST['entity'] ) ? sanitize_key( (string) $_POST['entity'] ) : '';
		$id     = isset( $_POST['entity_id'] ) ? absint( $_POST['entity_id'] ) : 0;
		$redir  = isset( $_POST['redirect_page'] ) ? sanitize_key( (string) $_POST['redirect_page'] ) : self::SLUG;
		$args   = array();
		if ( ! empty( $_POST['redirect_args'] ) && is_string( $_POST['redirect_args'] ) ) {
			$decoded = json_decode( wp_unslash( (string) $_POST['redirect_args'] ), true );
			if ( is_array( $decoded ) ) {
				$args = $decoded;
			}
		}
		try {
			MNS_Trash::trash( $entity, $id, get_current_user_id() );
			MNS_Admin_Ui::redirect( $redir ?: self::SLUG, 'trashed', $args );
		} catch ( MNS_Error $e ) {
			MNS_Admin_Ui::fail( $redir ?: self::SLUG, $e->getMessage(), $args );
		}
	}

	/**
	 * Compact trash form for embedding on detail screens.
	 *
	 * @param array<string,scalar> $redirect_args Extra redirect query args.
	 */
	public static function render_trash_button( string $entity, int $id, string $redirect_page, array $redirect_args = array(), string $confirm = '' ): void {
		if ( ! self::can_access() || ! MNS_Trash::ready() || $id <= 0 || MNS_Trash::is_trashed( $entity, $id ) ) {
			return;
		}
		if ( '' === $confirm ) {
			$confirm = 'این مورد و موارد مرتبط به زباله‌دان منتقل شوند؟';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'mns_trash_item' );
		echo '<input type="hidden" name="action" value="mns_trash_item" />';
		echo '<input type="hidden" name="entity" value="' . esc_attr( $entity ) . '" />';
		echo '<input type="hidden" name="entity_id" value="' . esc_attr( (string) $id ) . '" />';
		echo '<input type="hidden" name="redirect_page" value="' . esc_attr( $redirect_page ) . '" />';
		echo '<input type="hidden" name="redirect_args" value="' . esc_attr( wp_json_encode( $redirect_args ) ) . '" />';
		submit_button( 'حذف (زباله‌دان)', 'delete', 'submit', false, array( 'data-mns-confirm' => $confirm ) );
		echo '</form>';
	}
}
