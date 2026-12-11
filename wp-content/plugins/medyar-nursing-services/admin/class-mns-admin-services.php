<?php
/**
 * Admin services catalog — category cards, AJAX toggle/sort, tabbed editor (T-K.1).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Admin_Services {

	public const SLUG = 'mns-services';

	/** @var array<string,array{label:string,help:string}> */
	public const FLAG_META = array(
		'requires_rx'          => array(
			'label' => 'نیاز به نسخه',
			'help'  => 'بیمار باید تصویر نسخه را آپلود کند.',
		),
		'needs_explicit_nurse' => array(
			'label' => 'صلاحیت صریح',
			'help'  => 'فقط پرستاران تأییدشده برای این خدمت دیده می‌شوند.',
		),
		'manual_assign'        => array(
			'label' => 'تخصیص دستی',
			'help'  => 'تخصیص خودکار پیشنهاد نمی‌دهد؛ ادمین دستی تخصیص می‌دهد.',
		),
		'has_drug_step'        => array(
			'label' => 'مرحله دارو',
			'help'  => 'در اجرای خدمت گام ثبت دارو نمایش داده می‌شود.',
		),
		'checklist_draft'      => array(
			'label' => 'چک‌لیست پیش‌نویس',
			'help'  => 'هنوز برای عملیات تأیید نشده؛ با «تأیید چک‌لیست» برداشته می‌شود.',
		),
	);

	public static function boot(): void {
		add_action( 'admin_post_mns_service_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_mns_service_create', array( __CLASS__, 'handle_create' ) );
		add_action( 'admin_post_mns_service_cat', array( __CLASS__, 'handle_category' ) );
		add_action( 'wp_ajax_mns_service_toggle', array( __CLASS__, 'ajax_toggle' ) );
		add_action( 'wp_ajax_mns_service_sort', array( __CLASS__, 'ajax_sort' ) );
		MNS_Services_Seed::ensure_slice1();
	}

	private static function can_manage(): bool {
		return current_user_can( 'manage_options' ) || current_user_can( MNS_Roles::CAP_MANAGE );
	}

	public static function handle_save(): void {
		try {
			if ( ! self::can_manage() ) {
				throw MNS_Error::forbidden();
			}
			check_admin_referer( 'mns_service_save' );
			$id   = isset( $_POST['service_id'] ) ? (int) $_POST['service_id'] : 0;
			$before = MNS_Services::get( $id );
			$checklist = null;
			if ( isset( $_POST['checklist_json'] ) && '' !== trim( (string) wp_unslash( $_POST['checklist_json'] ) ) ) {
				$decoded = json_decode( (string) wp_unslash( $_POST['checklist_json'] ), true );
				if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
					throw MNS_Error::validation( 'قالب چک‌لیست نامعتبر است.', 'checklist' );
				}
				$checklist = $decoded;
			} elseif ( isset( $_POST['checklist_items'] ) && is_array( $_POST['checklist_items'] ) ) {
				$checklist = array_map( 'sanitize_text_field', wp_unslash( $_POST['checklist_items'] ) );
			} elseif ( isset( $_POST['checklist'] ) ) {
				$checklist = wp_unslash( (string) $_POST['checklist'] );
			}
			$config_raw = isset( $_POST['config'] ) ? wp_unslash( (string) $_POST['config'] ) : '';
			$config     = array();
			if ( '' !== trim( $config_raw ) ) {
				$decoded = json_decode( $config_raw, true );
				if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
					throw MNS_Error::validation( 'JSON پیشرفته نامعتبر است.', 'config' );
				}
				$config = $decoded;
			} elseif ( is_array( $before ) && is_array( $before['config'] ?? null ) ) {
				$config = $before['config'];
			}
			if ( isset( $_POST['order_fields'] ) && is_array( $_POST['order_fields'] ) ) {
				$config['order_fields'] = self::parse_order_fields_post();
			}
			if ( isset( $_POST['questions_json'] ) && '' !== trim( (string) wp_unslash( $_POST['questions_json'] ) ) && class_exists( 'MNS_Service_Questions', true ) ) {
				$q_raw = json_decode( (string) wp_unslash( $_POST['questions_json'] ), true );
				$config['questions'] = MNS_Service_Questions::sanitize_admin( is_array( $q_raw ) ? $q_raw : array() );
			}

			$confirm_cl = ! empty( $_POST['confirm_checklist'] );
			$draft      = ! empty( $_POST['checklist_draft'] );
			if ( $confirm_cl ) {
				$draft = false;
			}

			$payload = array(
				'name'           => isset( $_POST['name'] ) ? wp_unslash( (string) $_POST['name'] ) : '',
				'category_label' => isset( $_POST['category_label'] ) ? wp_unslash( (string) $_POST['category_label'] ) : '',
				'active'         => ! empty( $_POST['active'] ),
				'config'         => $config,
			);
			if ( isset( $_POST['price_from'] ) ) {
				$payload['price_from'] = absint( preg_replace( '/\D+/', '', (string) $_POST['price_from'] ) );
			}
			if ( ! empty( $_POST['flags_section'] ) ) {
				$payload['has_drug_step']        = ! empty( $_POST['has_drug_step'] );
				$payload['requires_rx']          = ! empty( $_POST['requires_rx'] );
				$payload['needs_explicit_nurse'] = ! empty( $_POST['needs_explicit_nurse'] );
				$payload['manual_assign']        = ! empty( $_POST['manual_assign'] );
			}
			if ( null !== $checklist ) {
				$payload['checklist'] = $checklist;
			}
			if ( ! empty( $_POST['checklist_copy_from'] ) ) {
				$src = MNS_Services::get( (int) $_POST['checklist_copy_from'] );
				if ( $src && class_exists( 'MNS_Checklist', true ) ) {
					$res = MNS_Checklist::resolve( $src );
					$payload['checklist'] = array(
						'v'     => 2,
						'mode'  => 'custom',
						'steps' => $res['steps'] ?? array(),
					);
					$payload['checklist_draft'] = true;
				}
			}
			if ( ! empty( $_POST['checklist_apply_ids'] ) && is_array( $_POST['checklist_apply_ids'] ) && null !== $checklist ) {
				// Applied after save of current service.
			}
			if ( $confirm_cl || isset( $_POST['checklist_draft'] ) || ! empty( $_POST['flags_section'] ) ) {
				$payload['checklist_draft'] = $draft;
			}
			if ( isset( $_POST['category'] ) ) {
				$payload['category'] = sanitize_key( wp_unslash( (string) $_POST['category'] ) );
			}
			if ( isset( $_POST['sort'] ) && '' !== (string) $_POST['sort'] ) {
				$payload['sort'] = (int) $_POST['sort'];
			}
			$fresh = MNS_Services::update_admin( $id, $payload );
			if ( class_exists( 'MNS_Audit', true ) ) {
				$action = $confirm_cl ? 'service_checklist_confirm' : ( isset( $payload['checklist'] ) ? 'service_checklist_save' : 'service_save' );
				MNS_Audit::log( $action, 'service', $id, $before, $fresh );
			}
			// Apply checklist template to sibling services (same category preferred).
			if ( ! empty( $_POST['checklist_apply_ids'] ) && is_array( $_POST['checklist_apply_ids'] ) && isset( $payload['checklist'] ) ) {
				$tpl = is_array( $fresh['checklist'] ?? null ) ? $fresh['checklist'] : $payload['checklist'];
				foreach ( $_POST['checklist_apply_ids'] as $oid ) {
					$oid = (int) $oid;
					if ( $oid <= 0 || $oid === $id ) {
						continue;
					}
					try {
						$ob = MNS_Services::get( $oid );
						$nf = MNS_Services::update_admin(
							$oid,
							array(
								'checklist'       => $tpl,
								'checklist_draft' => true,
							)
						);
						if ( class_exists( 'MNS_Audit', true ) ) {
							MNS_Audit::log( 'service_checklist_save', 'service', $oid, $ob, $nf );
						}
					} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
					}
				}
			}
			$msg = $confirm_cl ? 'checklist_confirmed' : 'saved';
			$tab = isset( $_POST['edit_tab'] ) ? sanitize_key( wp_unslash( (string) $_POST['edit_tab'] ) ) : '';
			$args = array( 'edit' => $id );
			if ( $tab ) {
				$args['tab'] = $tab;
			}
			MNS_Admin_Ui::redirect( self::SLUG, $msg, $args );
		} catch ( MNS_Error $e ) {
			MNS_Admin_Ui::fail( self::SLUG, $e->getMessage(), array( 'edit' => isset( $_POST['service_id'] ) ? (int) $_POST['service_id'] : 0 ), wp_unslash( $_POST ) );
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'admin_service_save: ' . $e->getMessage() );
			MNS_Admin_Ui::fail( self::SLUG, 'خطای داخلی.', array(), wp_unslash( $_POST ) );
		}
	}

	public static function handle_create(): void {
		try {
			if ( ! self::can_manage() ) {
				throw MNS_Error::forbidden();
			}
			check_admin_referer( 'mns_service_create' );
			$fresh = MNS_Services::create_admin(
				array(
					'name'           => isset( $_POST['name'] ) ? wp_unslash( (string) $_POST['name'] ) : '',
					'slug'           => isset( $_POST['slug'] ) ? wp_unslash( (string) $_POST['slug'] ) : '',
					'category'       => isset( $_POST['category'] ) ? sanitize_key( wp_unslash( (string) $_POST['category'] ) ) : 'other',
					'category_label' => isset( $_POST['category_label'] ) ? wp_unslash( (string) $_POST['category_label'] ) : '',
					'active'         => ! empty( $_POST['active'] ),
					'price_from'     => isset( $_POST['price_from'] ) ? absint( preg_replace( '/\D+/', '', (string) $_POST['price_from'] ) ) : 0,
				)
			);
			$id = (int) ( $fresh['id'] ?? 0 );
			if ( class_exists( 'MNS_Audit', true ) ) {
				MNS_Audit::log( 'service_create', 'service', $id, null, $fresh );
			}
			MNS_Admin_Ui::redirect( self::SLUG, 'created', array( 'edit' => $id ) );
		} catch ( MNS_Error $e ) {
			MNS_Admin_Ui::fail( self::SLUG, $e->getMessage(), array( 'new' => 1 ), wp_unslash( $_POST ) );
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'admin_service_create: ' . $e->getMessage() );
			MNS_Admin_Ui::fail( self::SLUG, 'خطای داخلی.', array( 'new' => 1 ), wp_unslash( $_POST ) );
		}
	}

	public static function handle_category(): void {
		try {
			if ( ! self::can_manage() ) {
				throw MNS_Error::forbidden();
			}
			check_admin_referer( 'mns_service_cat' );
			$op    = isset( $_POST['cat_op'] ) ? sanitize_key( (string) $_POST['cat_op'] ) : '';
			$label = isset( $_POST['cat_label'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['cat_label'] ) ) : '';
			if ( 'rename' === $op ) {
				$new = isset( $_POST['cat_label_new'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['cat_label_new'] ) ) : '';
				$n   = MNS_Services::rename_category( $label, $new );
				if ( class_exists( 'MNS_Audit', true ) ) {
					MNS_Audit::log( 'category_rename', 'service_category', 0, array( 'label' => $label ), array( 'label' => $new, 'n' => $n ) );
				}
				MNS_Admin_Ui::redirect( self::SLUG, 'cat_renamed' );
			}
			if ( 'deactivate' === $op ) {
				$n = MNS_Services::deactivate_category( $label );
				if ( class_exists( 'MNS_Audit', true ) ) {
					MNS_Audit::log( 'category_deactivate', 'service_category', 0, array( 'label' => $label ), array( 'n' => $n ) );
				}
				MNS_Admin_Ui::redirect( self::SLUG, 'cat_deactivated' );
			}
			throw MNS_Error::validation( 'عملیات دسته نامعتبر است.' );
		} catch ( MNS_Error $e ) {
			MNS_Admin_Ui::fail( self::SLUG, $e->getMessage() );
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'admin_service_cat: ' . $e->getMessage() );
			MNS_Admin_Ui::fail( self::SLUG, 'خطای داخلی.' );
		}
	}

	public static function ajax_toggle(): void {
		if ( ! self::can_manage() ) {
			wp_send_json_error( array( 'message' => 'دسترسی ندارید.' ), 403 );
		}
		check_ajax_referer( 'mns_service_ajax', 'nonce' );
		$id     = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
		$active = ! empty( $_POST['active'] );
		try {
			$before = MNS_Services::get( $id );
			$fresh  = MNS_Services::update_admin( $id, array( 'active' => $active ) );
			if ( class_exists( 'MNS_Audit', true ) ) {
				MNS_Audit::log( 'service_toggle', 'service', $id, array( 'active' => ! empty( $before['active'] ) ), array( 'active' => $active ) );
			}
			wp_send_json_success(
				array(
					'id'     => $id,
					'active' => ! empty( $fresh['active'] ),
					'label'  => ! empty( $fresh['active'] ) ? 'فعال' : 'غیرفعال',
				)
			);
		} catch ( MNS_Error $e ) {
			wp_send_json_error( array( 'message' => $e->getMessage() ), 400 );
		} catch ( \Throwable $e ) {
			wp_send_json_error( array( 'message' => 'خطای داخلی.' ), 500 );
		}
	}

	public static function ajax_sort(): void {
		if ( ! self::can_manage() ) {
			wp_send_json_error( array( 'message' => 'دسترسی ندارید.' ), 403 );
		}
		check_ajax_referer( 'mns_service_ajax', 'nonce' );
		$order = isset( $_POST['order'] ) ? (array) wp_unslash( $_POST['order'] ) : array();
		$map   = array();
		$i     = 10;
		foreach ( $order as $id ) {
			$map[ (int) $id ] = $i;
			$i               += 10;
		}
		MNS_Services::reorder( $map );
		if ( class_exists( 'MNS_Audit', true ) ) {
			MNS_Audit::log( 'service_sort', 'service', 0, null, array( 'order' => array_keys( $map ) ) );
		}
		wp_send_json_success( array( 'n' => count( $map ) ) );
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function parse_order_fields_post(): array {
		$out = array();
		$raw = isset( $_POST['order_fields'] ) && is_array( $_POST['order_fields'] ) ? wp_unslash( $_POST['order_fields'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		foreach ( $raw as $key => $lines ) {
			$key = sanitize_key( (string) $key );
			if ( '' === $key ) {
				continue;
			}
			$items = array();
			if ( is_string( $lines ) ) {
				foreach ( preg_split( '/\r\n|\r|\n/', $lines ) ?: array() as $line ) {
					$line = trim( (string) $line );
					if ( '' !== $line ) {
						$items[] = sanitize_text_field( $line );
					}
				}
			} elseif ( is_array( $lines ) ) {
				foreach ( $lines as $line ) {
					$line = trim( (string) $line );
					if ( '' !== $line ) {
						$items[] = sanitize_text_field( $line );
					}
				}
			}
			$out[ $key ] = $items;
		}
		return $out;
	}

	public static function render_page(): void {
		if ( ! self::can_manage() ) {
			wp_die( esc_html( 'اجازه ندارید.' ) );
		}
		MNS_Services_Seed::ensure_slice1();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$edit_id = isset( $_GET['edit'] ) ? (int) $_GET['edit'] : 0;
		$is_new  = ! empty( $_GET['new'] );
		// phpcs:enable

		if ( $edit_id > 0 ) {
			$edit = MNS_Services::get( $edit_id );
			if ( ! $edit ) {
				MNS_Admin_Ui::header( 'خدمات' );
				MNS_Admin_Ui::empty_state( 'خدمت یافت نشد.', 'dashicons-dismiss' );
				echo '<p><a class="button" href="' . esc_url( MNS_Admin_Ui::url( self::SLUG ) ) . '">بازگشت</a></p>';
				MNS_Admin_Ui::footer();
				return;
			}
			self::render_edit( $edit );
			return;
		}
		if ( $is_new ) {
			self::render_create();
			return;
		}
		self::render_list();
	}

	private static function render_list(): void {
		$list = MNS_Services::list_all();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$q      = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['s'] ) ) : '';
		$f_act  = isset( $_GET['active'] ) ? sanitize_key( (string) $_GET['active'] ) : '';
		$f_flag = isset( $_GET['flag'] ) ? sanitize_key( (string) $_GET['flag'] ) : '';
		$f_cat  = isset( $_GET['cat'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['cat'] ) ) : '';
		// phpcs:enable

		$filtered = array();
		foreach ( $list as $row ) {
			if ( $q ) {
				$hay = mb_strtolower( (string) ( $row['name'] ?? '' ) . ' ' . (string) ( $row['slug'] ?? '' ) . ' ' . (string) ( $row['category_label'] ?? '' ) );
				if ( false === mb_strpos( $hay, mb_strtolower( $q ) ) ) {
					continue;
				}
			}
			if ( '1' === $f_act && empty( $row['active'] ) ) {
				continue;
			}
			if ( '0' === $f_act && ! empty( $row['active'] ) ) {
				continue;
			}
			if ( $f_flag && empty( $row[ $f_flag ] ) ) {
				continue;
			}
			$lab = (string) ( $row['category_label'] !== '' ? $row['category_label'] : ( $row['category'] !== '' ? $row['category'] : '—' ) );
			if ( $f_cat && $lab !== $f_cat ) {
				continue;
			}
			$filtered[] = $row;
		}

		$by_cat = array();
		foreach ( $filtered as $row ) {
			$label = self::category_display_label( $row );
			if ( ! isset( $by_cat[ $label ] ) ) {
				$by_cat[ $label ] = array(
					'rows'     => array(),
					'legacy'   => self::is_legacy_category( $row ),
					'sort_min' => (int) ( $row['sort'] ?? 9999 ),
				);
			}
			$by_cat[ $label ]['rows'][] = $row;
			$by_cat[ $label ]['sort_min'] = min( $by_cat[ $label ]['sort_min'], (int) ( $row['sort'] ?? 9999 ) );
			if ( self::is_legacy_category( $row ) ) {
				$by_cat[ $label ]['legacy'] = true;
			}
		}
		uasort(
			$by_cat,
			static function ( $a, $b ) {
				if ( ! empty( $a['legacy'] ) !== ! empty( $b['legacy'] ) ) {
					return ! empty( $a['legacy'] ) ? 1 : -1;
				}
				return ( (int) $a['sort_min'] ) <=> ( (int) $b['sort_min'] );
			}
		);

		$cats_all = array();
		foreach ( $list as $row ) {
			$lab = (string) ( $row['category_label'] !== '' ? $row['category_label'] : ( $row['category'] !== '' ? $row['category'] : '—' ) );
			$cats_all[ $lab ] = true;
		}

		MNS_Admin_Ui::header(
			'خدمات',
			array(
				array(
					'label' => 'افزودن خدمت',
					'url'   => MNS_Admin_Ui::url( self::SLUG, array( 'new' => 1 ) ),
				),
			)
		);

		echo '<form method="get" class="mns-filters">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '" />';
		printf( '<input type="search" name="s" value="%s" placeholder="جستجوی نام / شناسه" /> ', esc_attr( $q ) );
		MNS_Admin_Ui::keyed_select(
			'active',
			array(
				''  => 'همه وضعیت‌ها',
				'1' => 'فعال',
				'0' => 'غیرفعال',
			),
			$f_act,
			'mns-autosubmit'
		);
		$flag_opts = array( '' => 'همه فلگ‌ها' );
		foreach ( self::FLAG_META as $k => $meta ) {
			$flag_opts[ $k ] = $meta['label'];
		}
		MNS_Admin_Ui::keyed_select( 'flag', $flag_opts, $f_flag, 'mns-autosubmit' );
		$cat_opts = array( '' => 'همه دسته‌ها' );
		foreach ( array_keys( $cats_all ) as $c ) {
			$cat_opts[ $c ] = $c;
		}
		MNS_Admin_Ui::keyed_select( 'cat', $cat_opts, $f_cat, 'mns-autosubmit' );
		submit_button( 'فیلتر', '', 'filter_action', false );
		echo '</form>';
		echo '<div class="screen-reader-text" id="mns-svc-live" aria-live="polite"></div>';

		if ( ! $by_cat ) {
			MNS_Admin_Ui::empty_state( 'خدمتی با این فیلترها نیست.', 'dashicons-products' );
			MNS_Admin_Ui::footer();
			return;
		}

		foreach ( $by_cat as $label => $pack ) {
			$rows = is_array( $pack['rows'] ?? null ) ? $pack['rows'] : array();
			$active_n = 0;
			foreach ( $rows as $r ) {
				if ( ! empty( $r['active'] ) ) {
					++$active_n;
				}
			}
			$total_n = count( $rows );
			$raw_label = (string) ( $rows[0]['category_label'] ?? $rows[0]['category'] ?? $label );
			$heading  = $label;
			if ( ! empty( $pack['legacy'] ) ) {
				$heading .= ' · قدیمی / غیرفعال';
			}
			echo '<div class="postbox mns-box mns-svc-cat-card" data-mns-cat-card>';
			echo '<div class="postbox-header"><h2>' . esc_html( $heading ) . ' <span class="mns-muted">' . esc_html( MNS_Admin_Ui::fa_n( $active_n ) ) . ' فعال از ' . esc_html( MNS_Admin_Ui::fa_n( $total_n ) ) . '</span></h2>';
			// Category tools live in a small header menu instead of a permanent toolbar above every table.
			echo '<details class="mns-menu"><summary class="button button-small"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span>مدیریت دسته</summary><div class="mns-menu__panel">';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mns-menu__row">';
			wp_nonce_field( 'mns_service_cat' );
			echo '<input type="hidden" name="action" value="mns_service_cat" />';
			echo '<input type="hidden" name="cat_op" value="rename" />';
			echo '<input type="hidden" name="cat_label" value="' . esc_attr( $raw_label ) . '" />';
			echo '<label class="mns-label">نام دسته<input type="text" name="cat_label_new" value="' . esc_attr( $raw_label ) . '" class="regular-text" /></label>';
			submit_button( 'تغییر نام', 'secondary', 'submit', false );
			echo '</form>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mns-menu__row mns-menu__row--danger">';
			wp_nonce_field( 'mns_service_cat' );
			echo '<input type="hidden" name="action" value="mns_service_cat" />';
			echo '<input type="hidden" name="cat_op" value="deactivate" />';
			echo '<input type="hidden" name="cat_label" value="' . esc_attr( $raw_label ) . '" />';
			submit_button( 'غیرفعال‌کردن همه‌ی خدمت‌های این دسته', 'delete', 'submit', false, array( 'data-mns-confirm' => 'همه‌ی خدمت‌های این دسته غیرفعال شوند؟' ) );
			echo '</form>';
			echo '</div></details></div>';
			echo '<div class="inside">';

			echo '<table class="widefat striped mns-compact mns-svc-table"><thead><tr>';
			echo '<th class="mns-svc-handle-col"></th><th>نام</th><th>بازه قیمت</th><th>ویژگی‌ها</th><th>فعال</th><th></th></tr></thead>';
			echo '<tbody data-mns-svc-sortable data-nonce="' . esc_attr( wp_create_nonce( 'mns_service_ajax' ) ) . '">';
			foreach ( $rows as $row ) {
				self::render_list_row( $row );
			}
			echo '</tbody></table></div></div>';
		}
		MNS_Admin_Ui::footer();
	}

	/**
	 * @param array<string,mixed> $row Service.
	 */
	private static function is_legacy_category( array $row ): bool {
		$cat = strtolower( (string) ( $row['category'] ?? '' ) );
		$lab = strtolower( (string) ( $row['category_label'] ?? '' ) );
		if ( in_array( $cat, array( 'injection', 'serum' ), true ) ) {
			return true;
		}
		if ( in_array( $lab, array( 'injection', 'serum' ), true ) ) {
			return true;
		}
		// ASCII-only category label looks like a raw key.
		if ( $lab && preg_match( '/^[a-z0-9_\-]+$/', $lab ) ) {
			return true;
		}
		return false;
	}

	/**
	 * @param array<string,mixed> $row Service.
	 */
	private static function category_display_label( array $row ): string {
		$map = array(
			'injection' => 'تزریقات (قدیمی)',
			'serum'     => 'سرم (قدیمی)',
		);
		$cat = (string) ( $row['category'] ?? '' );
		$lab = (string) ( $row['category_label'] ?? '' );
		if ( isset( $map[ strtolower( $cat ) ] ) ) {
			return $map[ strtolower( $cat ) ];
		}
		if ( isset( $map[ strtolower( $lab ) ] ) ) {
			return $map[ strtolower( $lab ) ];
		}
		if ( '' !== $lab ) {
			return $lab;
		}
		if ( '' !== $cat ) {
			return isset( $map[ strtolower( $cat ) ] ) ? $map[ strtolower( $cat ) ] : $cat;
		}
		return '—';
	}

	/**
	 * @param array<string,mixed> $row Service.
	 */
	private static function render_list_row( array $row ): void {
		$id  = (int) ( $row['id'] ?? 0 );
		$url = MNS_Admin_Ui::url( self::SLUG, array( 'edit' => $id ) );
		$chips = '';
		// Only what differs from the normal case is shown: no chip for the default checklist.
		if ( class_exists( 'MNS_Checklist', true ) ) {
			$mode = MNS_Checklist::mode_label( $row );
			if ( 'پیش‌فرض' !== $mode ) {
				$chips .= '<span class="mns-flag-wrap">' . MNS_Admin_Ui::flag_chip( $mode, 'info' ) . '</span>';
			}
		}
		foreach ( self::FLAG_META as $k => $meta ) {
			if ( 'checklist_draft' === $k || empty( $row[ $k ] ) ) {
				continue;
			}
			$chips .= '<span class="mns-flag-wrap" title="' . esc_attr( $meta['help'] ) . '">' . MNS_Admin_Ui::flag_chip( $meta['label'], 'requires_rx' === $k || 'has_drug_step' === $k ? 'info' : 'warn' ) . '</span>';
		}
		echo '<tr data-svc-id="' . esc_attr( (string) $id ) . '">';
		echo '<td class="mns-svc-handle" title="جابه‌جایی"><span class="dashicons dashicons-menu" aria-hidden="true"></span></td>';
		echo '<td><strong>' . esc_html( (string) ( $row['name'] ?? '' ) ) . '</strong><div class="mns-muted"><code dir="ltr">' . esc_html( (string) ( $row['slug'] ?? '' ) ) . '</code></div></td>';
		echo '<td>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mns-inline-form mns-svc-price" data-mns-ajax>';
		wp_nonce_field( 'mns_service_save' );
		echo '<input type="hidden" name="action" value="mns_service_save" />';
		echo '<input type="hidden" name="service_id" value="' . esc_attr( (string) $id ) . '" />';
		echo '<input type="hidden" name="name" value="' . esc_attr( (string) ( $row['name'] ?? '' ) ) . '" />';
		echo '<input type="hidden" name="category_label" value="' . esc_attr( (string) ( $row['category_label'] ?? '' ) ) . '" />';
		if ( ! empty( $row['active'] ) ) {
			echo '<input type="hidden" name="active" value="1" />';
		}
		foreach ( array_keys( self::FLAG_META ) as $fk ) {
			if ( ! empty( $row[ $fk ] ) ) {
				echo '<input type="hidden" name="' . esc_attr( $fk ) . '" value="1" />';
			}
		}
		printf(
			'<input type="text" name="price_from" class="mns-price-input mns-money" inputmode="numeric" dir="ltr" value="%s" aria-label="هزینه‌ی پایه (تومان)" /> <span class="mns-muted">تا %s</span> ',
			esc_attr( number_format( (int) ( $row['price_from'] ?? 0 ) ) ),
			esc_html( MNS_Admin_Ui::money( (int) ( $row['price_to'] ?? 0 ) ) )
		);
		submit_button( 'ذخیره', 'secondary small', 'submit', false );
		echo '</form></td>';
		echo '<td>' . ( $chips ? $chips : '<span class="mns-muted">—</span>' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		$on = ! empty( $row['active'] );
		echo '<td><label class="mns-switch"><input type="checkbox" data-mns-svc-toggle data-id="' . esc_attr( (string) $id ) . '" ' . checked( $on, true, false ) . ' /><span class="mns-switch__ui" aria-hidden="true"></span><span class="screen-reader-text">فعال</span></label></td>';
		echo '<td><a class="button button-small" href="' . esc_url( $url ) . '">ویرایش</a></td></tr>';
	}

	private static function render_create(): void {
		MNS_Admin_Ui::header(
			'افزودن خدمت',
			array(
				array( 'label' => 'بازگشت', 'url' => MNS_Admin_Ui::url( self::SLUG ) ),
			)
		);
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mns-panel">';
		wp_nonce_field( 'mns_service_create' );
		echo '<input type="hidden" name="action" value="mns_service_create" />';
		echo '<table class="form-table" role="presentation"><tbody>';
		$cat_key = (string) MNS_Admin_Ui::old( 'category', '' );
		$cat_lab = (string) MNS_Admin_Ui::old( 'category_label', '' );
		$cat_json = wp_json_encode( MNS_Services::category_choices(), JSON_UNESCAPED_UNICODE );
		printf( '<tr><th><label for="svc-name">نام</label></th><td><input type="text" name="name" id="svc-name" class="regular-text" required value="%s" /></td></tr>', esc_attr( (string) MNS_Admin_Ui::old( 'name', '' ) ) );
		printf( '<tr><th><label for="svc-slug">شناسه (فقط هنگام ساخت)</label></th><td><input type="text" name="slug" id="svc-slug" class="regular-text" dir="ltr" value="%s" /><p class="description">انگلیسی، یکتا؛ بعداً عوض نمی‌شود.</p></td></tr>', esc_attr( (string) MNS_Admin_Ui::old( 'slug', '' ) ) );
		echo '<tr><th><label for="svc-cat-search-new">دسته</label></th><td>';
		echo '<div class="mns-cat-picker" data-mns-cat-picker data-categories="' . esc_attr( (string) $cat_json ) . '">';
		printf( '<input type="hidden" name="category" value="%s" />', esc_attr( $cat_key ) );
		printf( '<input type="hidden" name="category_label" value="%s" />', esc_attr( $cat_lab ) );
		printf(
			'<input type="search" id="svc-cat-search-new" class="regular-text" data-mns-cat-input placeholder="جستجوی دسته…" value="%s" autocomplete="off" aria-autocomplete="list" aria-expanded="false" />',
			esc_attr( $cat_lab !== '' ? $cat_lab : $cat_key )
		);
		echo '<div class="mns-picker-list" data-mns-cat-list hidden role="listbox"></div>';
		echo '</div>';
		echo '<p class="description">از دسته‌های موجود انتخاب کنید.</p>';
		echo '</td></tr>';
		echo '<tr><th>وضعیت</th><td><label><input type="checkbox" name="active" value="1" checked /> فعال</label></td></tr>';
		echo '<tr><th>هزینه‌ی پایه (تومان)</th><td>';
		printf( '<input type="text" name="price_from" class="regular-text mns-money" value="%s" /><p class="description">حداکثر قیمت از «خدمت اضافه»های چک‌لیست حساب می‌شود.</p>', esc_attr( (string) MNS_Admin_Ui::old( 'price_from', '' ) ) );
		echo '</td></tr></tbody></table>';
		submit_button( 'ساخت خدمت' );
		echo '</form>';
		MNS_Admin_Ui::footer();
	}

	/**
	 * @param array<string,mixed> $edit Service.
	 */
	private static function render_edit( array $edit ): void {
		$id = (int) $edit['id'];
		$view = MNS_PLUGIN_DIR . 'admin/views/service-edit.php';
		MNS_Admin_Ui::header(
			'ویرایش: ' . (string) $edit['name'],
			array(
				array( 'label' => 'بازگشت به فهرست', 'url' => MNS_Admin_Ui::url( self::SLUG ) ),
			)
		);
		$used = MNS_Services::used_on_orders( $id );
		if ( $used ) {
			echo '<div class="notice notice-warning"><p>این خدمت در سفارش‌ها استفاده شده؛ برای حذف از فهرست، آن را به زباله‌دان بفرستید (سفارش‌های قبلی می‌مانند).</p></div>';
		}
		if ( is_readable( $view ) ) {
			/** @var array<string,mixed> $edit */
			include $view;
		} else {
			echo '<p>فایل ویرایش یافت نشد.</p>';
		}
		if ( class_exists( 'MNS_Admin_Trash', true ) ) {
			echo '<div class="postbox mns-box"><div class="postbox-header"><h2>حذف (زباله‌دان)</h2></div><div class="inside">';
			MNS_Admin_Trash::render_trash_button(
				'service',
				$id,
				self::SLUG,
				array(),
				'این خدمت به زباله‌دان منتقل شود؟'
			);
			echo '</div></div>';
		}
		MNS_Admin_Ui::footer();
	}
}
