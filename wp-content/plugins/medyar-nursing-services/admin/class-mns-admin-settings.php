<?php
/**
 * Admin settings — task tabs, human editors, SMS matrix (T-K.2 / T-K.3).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Admin_Settings {

	public static function boot(): void {
		add_action( 'admin_post_mns_settings_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_mns_sms_test', array( __CLASS__, 'handle_sms_test' ) );
	}

	public static function handle_save(): void {
		if ( ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_SETTINGS ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_SETTINGS, 'شما اجازهٔ این کار را ندارید.' );
		}
		check_admin_referer( 'mns_settings_save' );

		$defs   = MNS_Settings::definitions();
		$before = MNS_Settings::all();
		$errors = array();
		$saved  = 0;
		$changed = array();
		$tab    = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( (string) $_POST['tab'] ) ) : '';

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw = isset( $_POST['mns'] ) ? wp_unslash( $_POST['mns'] ) : array();
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}

		// Structured editors → normalize into $raw.
		if ( isset( $_POST['mns_slots'] ) && is_array( $_POST['mns_slots'] ) ) {
			$raw['slots'] = self::parse_slots_post( wp_unslash( $_POST['mns_slots'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}
		if ( isset( $_POST['mns_weights'] ) && is_array( $_POST['mns_weights'] ) ) {
			$w = array();
			foreach ( wp_unslash( $_POST['mns_weights'] ) as $k => $v ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$w[ sanitize_key( (string) $k ) ] = (int) $v;
			}
			$raw['asg_weights'] = $w;
		}
		if ( isset( $_POST['mns_districts'] ) && is_array( $_POST['mns_districts'] ) ) {
			$raw['reg_districts'] = self::parse_districts_post( wp_unslash( $_POST['mns_districts'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}
		if ( isset( $_POST['mns_remind'] ) && is_array( $_POST['mns_remind'] ) ) {
			$r = array();
			foreach ( wp_unslash( $_POST['mns_remind'] ) as $k => $v ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$r[ sanitize_key( (string) $k ) ] = (int) $v;
			}
			$raw['invoice_remind'] = $r;
		}

		$tab_keys = array();
		foreach ( $defs as $key => $def ) {
			if ( MNS_Settings::ui_group( $key, $def ) === $tab ) {
				$tab_keys[ $key ] = true;
			}
		}
		if ( 'slots' === $tab ) {
			$tab_keys['slots'] = true;
		}

		foreach ( $defs as $key => $def ) {
			if ( $tab && empty( $tab_keys[ $key ] ) ) {
				continue;
			}
			$type = $def['type'];
			if ( 'bool' === $type ) {
				if ( ! array_key_exists( $key, $raw ) && empty( $_POST['mns_bool_section'] ) ) {
					continue;
				}
				$val = isset( $raw[ $key ] ) ? $raw[ $key ] : '0';
				$old = MNS_Settings::get( $key );
				if ( MNS_Settings::set( $key, $val ) ) {
					++$saved;
					if ( (bool) $old !== (bool) MNS_Settings::get( $key ) ) {
						$changed[ $key ] = array( 'before' => $old, 'after' => MNS_Settings::get( $key ) );
					}
				} else {
					$errors[ $key ] = 'مقدار نامعتبر.';
				}
				continue;
			}

			if ( ! array_key_exists( $key, $raw ) ) {
				continue;
			}
			$value = $raw[ $key ];
			if ( in_array( $type, array( 'json', 'assoc_int', 'assoc_list', 'slots' ), true ) && is_string( $value ) ) {
				$decoded = json_decode( $value, true );
				$value   = ( JSON_ERROR_NONE === json_last_error() ) ? $decoded : $value;
			}

			if ( 'slots' === $type && is_array( $value ) ) {
				$biz = MNS_Settings::slots_business_error( $value );
				if ( null !== $biz ) {
					$errors[ $key ] = $biz;
					continue;
				}
			}
			if ( 'asg_weights' === $key && is_array( $value ) ) {
				$sum = 0;
				foreach ( $value as $wv ) {
					$sum += (int) $wv;
				}
				if ( 100 !== $sum ) {
					$errors[ $key ] = 'مجموع وزن‌ها باید ۱۰۰ باشد (الان ' . $sum . ').';
					continue;
				}
			}

			$old = MNS_Settings::get( $key );
			if ( MNS_Settings::set( $key, $value ) ) {
				++$saved;
				$new = MNS_Settings::get( $key );
				if ( wp_json_encode( $old ) !== wp_json_encode( $new ) ) {
					$changed[ $key ] = array( 'before' => $old, 'after' => $new );
				}
			} else {
				$errors[ $key ] = 'مقدار نامعتبر؛ مقدار قبلی حفظ شد.';
			}
		}

		if ( $errors ) {
			set_transient(
				'mns_settings_errors_' . get_current_user_id(),
				$errors,
				300
			);
			MNS_Admin_Ui::fail(
				MNS_Admin_Menu::SLUG_SETTINGS,
				'برخی فیلدها رد شدند؛ جزئیات کنار همان فیلد.',
				array( 'tab' => $tab ),
				$raw
			);
		}

		if ( class_exists( 'MNS_Audit', true ) && $changed ) {
			MNS_Audit::log( 'settings_save', 'setting', 0, array( 'snapshot_keys' => array_keys( $before ) ), array( 'changed' => array_keys( $changed ), 'detail' => $changed ) );
		}

		set_transient(
			'mns_settings_flash_' . get_current_user_id(),
			array(
				'saved'   => $saved,
				'skipped' => 0,
			),
			60
		);
		MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_SETTINGS, 'saved', array( 'tab' => $tab ) );
	}

	public static function handle_sms_test(): void {
		if ( ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_SMS ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_SETTINGS, 'دسترسی ندارید.', array( 'tab' => 'sms' ) );
		}
		check_admin_referer( 'mns_sms_test' );
		$event = isset( $_POST['event'] ) ? sanitize_key( wp_unslash( (string) $_POST['event'] ) ) : '';
		$phone = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['phone'] ) ) : '';
		$res   = MNS_Sms::test_send( $event, $phone );
		set_transient(
			'mns_sms_test_' . get_current_user_id(),
			$res,
			120
		);
		if ( empty( $res['ok'] ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_SETTINGS, (string) ( $res['message'] ?? 'ناموفق' ), array( 'tab' => 'sms' ), array( 'phone' => $phone, 'event' => $event ) );
		}
		MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_SETTINGS, 'sms_test_ok', array( 'tab' => 'sms' ) );
	}

	/**
	 * @param array<int,mixed> $rows Posted slots.
	 * @return array<int,array<string,mixed>>
	 */
	private static function parse_slots_post( array $rows ): array {
		$out = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$id = sanitize_text_field( (string) ( $row['id'] ?? '' ) );
			if ( '' === $id ) {
				continue;
			}
			$out[] = array(
				'id'         => $id,
				'start_hour' => (int) ( $row['start_hour'] ?? 0 ),
				'end_hour'   => (int) ( $row['end_hour'] ?? 0 ),
				'name'       => sanitize_text_field( (string) ( $row['name'] ?? '' ) ),
				'closed'     => ! empty( $row['closed'] ),
			);
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $posted Posted districts.
	 * @return array<string,array<int,string>>
	 */
	private static function parse_districts_post( array $posted ): array {
		$out = array();
		foreach ( $posted as $city_key => $lines ) {
			$city_key = sanitize_text_field( (string) $city_key );
			$items    = array();
			$text     = is_array( $lines ) ? implode( "\n", $lines ) : (string) $lines;
			foreach ( preg_split( '/\r\n|\r|\n/', $text ) ?: array() as $line ) {
				$line = trim( (string) $line );
				if ( '' !== $line ) {
					$items[] = sanitize_text_field( $line );
				}
			}
			$out[ $city_key ] = $items;
		}
		return $out;
	}

	public static function render_page(): void {
		if ( ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_SETTINGS ) && ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_SMS ) ) {
			wp_die( esc_html( 'شما اجازهٔ این کار را ندارید.' ) );
		}

		$flash = get_transient( 'mns_settings_flash_' . get_current_user_id() );
		if ( false !== $flash ) {
			delete_transient( 'mns_settings_flash_' . get_current_user_id() );
		}
		$errors = get_transient( 'mns_settings_errors_' . get_current_user_id() );
		if ( false !== $errors ) {
			delete_transient( 'mns_settings_errors_' . get_current_user_id() );
		}
		if ( ! is_array( $errors ) ) {
			$errors = array();
		}

		$defs = MNS_Settings::definitions();
		$by_g = array();
		foreach ( $defs as $key => $def ) {
			$g = MNS_Settings::ui_group( $key, $def );
			$by_g[ $g ][ $key ] = $def;
		}
		$group_labels = MNS_Settings::groups();
		$tabs         = array();
		foreach ( $group_labels as $gid => $glabel ) {
			if ( ! empty( $by_g[ $gid ] ) || 'sms' === $gid ) {
				$tabs[ $gid ] = $glabel;
			}
		}
		$tab = MNS_Admin_Ui::current_tab( $tabs );

		MNS_Admin_Ui::header(
			'تنظیمات',
			array(
				array(
					'label' => 'گزارش تغییرات',
					'url'   => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_AUDIT, array( 'entity' => 'setting' ) ),
				),
			)
		);
		if ( is_array( $flash ) ) {
			echo '<div class="notice notice-success inline is-dismissible"><p>ذخیره شد: ' . esc_html( MNS_Admin_Ui::fa_n( (int) $flash['saved'] ) ) . ' مورد.</p></div>';
		}
		echo '<p class="mns-lead">تنظیمات عملیاتی. کلید فنی فقط در تب پیشرفته یا راهنمای فیلد دیده می‌شود.</p>';
		MNS_Admin_Ui::tabs( MNS_Admin_Menu::SLUG_SETTINGS, $tabs, $tab );

		if ( 'sms' === $tab ) {
			self::render_sms_tab( $by_g['sms'] ?? array(), $errors );
			self::render_history_panel( 'sms' );
			MNS_Admin_Ui::footer();
			return;
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mns-tab-body" data-mns-settings-form>';
		wp_nonce_field( 'mns_settings_save' );
		echo '<input type="hidden" name="action" value="mns_settings_save" />';
		echo '<input type="hidden" name="tab" value="' . esc_attr( $tab ) . '" />';
		echo '<input type="hidden" name="mns_bool_section" value="1" />';

		if ( 'slots' === $tab ) {
			self::render_slots_editor( MNS_Settings::get( 'slots' ), $errors['slots'] ?? '' );
		} elseif ( ! empty( $by_g[ $tab ] ) ) {
			echo '<table class="form-table" role="presentation"><tbody>';
			foreach ( $by_g[ $tab ] as $key => $def ) {
				if ( 'slots' === $key ) {
					continue;
				}
				self::render_field_row( $key, $def, $errors[ $key ] ?? '' );
			}
			echo '</tbody></table>';
		}

		submit_button( 'ذخیره تنظیمات' );
		echo '</form>';
		self::render_history_panel( $tab );
		MNS_Admin_Ui::footer();
	}

	/**
	 * @param array<string,mixed> $def Def.
	 */
	private static function render_field_row( string $key, array $def, string $error ): void {
		$val   = MNS_Settings::get( $key );
		$label = isset( $def['label'] ) ? (string) $def['label'] : $key;
		$type  = $def['type'];
		$name  = 'mns[' . $key . ']';
		$help  = isset( $def['help'] ) ? (string) $def['help'] : '';
		$unit  = isset( $def['unit'] ) ? (string) $def['unit'] : '';
		$id    = 'mns-' . $key;

		echo '<tr class="' . ( $error ? 'mns-field-error' : '' ) . '"><th scope="row"><label for="' . esc_attr( $id ) . '">';
		echo esc_html( $label );
		echo '</label>';
		if ( 'advanced' === MNS_Settings::ui_group( $key, $def ) ) {
			echo '<span class="mns-settings-key" title="کلید فنی">' . esc_html( $key ) . '</span>';
		} elseif ( $help || $key ) {
			$tip = $help ? $help : ( 'کلید: ' . $key );
			echo ' <span class="mns-settings-tip dashicons dashicons-editor-help" title="' . esc_attr( $tip ) . '" aria-label="' . esc_attr( $tip ) . '"></span>';
		}
		echo '</th><td>';

		if ( 'asg_weights' === $key && is_array( $val ) ) {
			self::render_weights_editor( $val );
		} elseif ( 'reg_districts' === $key && is_array( $val ) ) {
			self::render_districts_editor( $val );
		} elseif ( 'invoice_remind' === $key && is_array( $val ) ) {
			self::render_remind_editor( $val );
		} elseif ( 'bool' === $type ) {
			echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '" value="1" ' . checked( (bool) $val, true, false ) . ' /> فعال</label>';
		} elseif ( 'enum' === $type ) {
			$labels = isset( $def['labels'] ) && is_array( $def['labels'] ) ? $def['labels'] : array();
			echo '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '">';
			foreach ( (array) ( $def['enum'] ?? array() ) as $opt ) {
				$opt = (string) $opt;
				$lab = isset( $labels[ $opt ] ) ? (string) $labels[ $opt ] : MNS_Admin_Ui::label( $opt, $opt );
				echo '<option value="' . esc_attr( $opt ) . '" ' . selected( (string) $val, $opt, false ) . '>' . esc_html( $lab ) . '</option>';
			}
			echo '</select>';
		} elseif ( in_array( $type, array( 'int', 'float', 'string' ), true ) ) {
			$min = isset( $def['min'] ) ? ' min="' . esc_attr( (string) $def['min'] ) . '"' : '';
			$max = isset( $def['max'] ) ? ' max="' . esc_attr( (string) $def['max'] ) . '"' : '';
			echo '<input class="regular-text" type="' . ( 'string' === $type ? 'text' : 'number' ) . '" name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '" value="' . esc_attr( is_scalar( $val ) ? (string) $val : '' ) . '"' . $min . $max . ' />';
			if ( $unit ) {
				echo ' <span class="description">' . esc_html( $unit ) . '</span>';
			}
		} elseif ( 'list' === $type ) {
			$joined = is_array( $val ) ? implode( ', ', $val ) : '';
			echo '<input class="large-text" type="text" name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '" value="' . esc_attr( $joined ) . '" />';
			echo '<p class="description">با ویرگول جدا کنید</p>';
		} else {
			$json = wp_json_encode( $val, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
			echo '<textarea class="large-text code" rows="6" name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '" dir="ltr">';
			echo esc_textarea( is_string( $json ) ? $json : '' );
			echo '</textarea>';
		}

		if ( $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '<p><button type="button" class="button-link" data-mns-reset-default data-key="' . esc_attr( $key ) . '">بازگشت به پیش‌فرض</button></p>';
		if ( $error ) {
			echo '<p class="mns-field-error__msg">' . esc_html( $error ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * @param mixed $slots Slots.
	 */
	private static function render_slots_editor( $slots, string $error ): void {
		if ( ! is_array( $slots ) ) {
			$slots = MNS_Settings::default_slots();
		}
		echo '<p class="description">هر ردیف یک بازه؛ هم‌پوشانی مجاز نیست. تغییر بازه‌ای که سفارش فعال دارد را با احتیاط انجام دهید.</p>';
		if ( $error ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $error ) . '</p></div>';
		}
		echo '<table class="widefat striped mns-slots-editor"><thead><tr><th>شناسه</th><th>عنوان</th><th>شروع</th><th>پایان</th><th>بسته</th></tr></thead><tbody>';
		foreach ( $slots as $i => $s ) {
			if ( ! is_array( $s ) ) {
				continue;
			}
			$i = (int) $i;
			echo '<tr>';
			printf( '<td><input name="mns_slots[%d][id]" class="small-text" dir="ltr" value="%s" /></td>', $i, esc_attr( (string) ( $s['id'] ?? '' ) ) );
			printf( '<td><input name="mns_slots[%d][name]" class="regular-text" value="%s" /></td>', $i, esc_attr( (string) ( $s['name'] ?? '' ) ) );
			printf( '<td><input name="mns_slots[%d][start_hour]" type="number" min="0" max="24" class="small-text" value="%s" /></td>', $i, esc_attr( (string) (int) ( $s['start_hour'] ?? 0 ) ) );
			printf( '<td><input name="mns_slots[%d][end_hour]" type="number" min="0" max="24" class="small-text" value="%s" /></td>', $i, esc_attr( (string) (int) ( $s['end_hour'] ?? 0 ) ) );
			echo '<td><label><input type="checkbox" name="mns_slots[' . $i . '][closed]" value="1" ' . checked( ! empty( $s['closed'] ), true, false ) . ' /> بسته</label></td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * @param array<string,int> $weights Weights.
	 */
	private static function render_weights_editor( array $weights ): void {
		$labels = array(
			'prev'   => 'سابقه با بیمار',
			'rating' => 'امتیاز',
			'fair'   => 'عدالت نوبت',
			'cancel' => 'جریمه لغو',
		);
		echo '<div class="mns-weights" data-mns-weights>';
		$sum = 0;
		foreach ( $labels as $k => $lab ) {
			$v = isset( $weights[ $k ] ) ? (int) $weights[ $k ] : 0;
			$sum += $v;
			echo '<label class="mns-weights__row">' . esc_html( $lab );
			echo ' <input type="range" min="0" max="100" name="mns_weights[' . esc_attr( $k ) . ']" value="' . esc_attr( (string) $v ) . '" data-mns-weight />';
			echo ' <output>' . esc_html( MNS_Admin_Ui::fa_n( $v ) ) . '</output></label>';
		}
		echo '<p class="description">مجموع زنده: <strong data-mns-weight-sum>' . esc_html( MNS_Admin_Ui::fa_n( $sum ) ) . '</strong> (باید ۱۰۰ باشد)</p></div>';
	}

	/**
	 * @param array<string,array<int,string>> $districts Map.
	 */
	private static function render_districts_editor( array $districts ): void {
		echo '<p class="description">کلید شهر مثل THR|تهران؛ هر خط یک منطقه.</p>';
		foreach ( $districts as $city => $list ) {
			$list = is_array( $list ) ? $list : array();
			echo '<div class="mns-district-block">';
			echo '<strong>' . esc_html( (string) $city ) . '</strong>';
			echo '<textarea name="mns_districts[' . esc_attr( (string) $city ) . ']" rows="6" class="large-text">' . esc_textarea( implode( "\n", $list ) ) . '</textarea>';
			echo '</div>';
		}
	}

	/**
	 * @param array<string,int> $remind Remind map.
	 */
	private static function render_remind_editor( array $remind ): void {
		$after = isset( $remind['after_hours'] ) ? (int) $remind['after_hours'] : 72;
		$count = isset( $remind['count'] ) ? (int) $remind['count'] : 2;
		echo '<label class="mns-remind-row">اولین یادآوری پس از ';
		echo '<input type="number" min="1" max="720" name="mns_remind[after_hours]" value="' . esc_attr( (string) $after ) . '" class="small-text" /> ساعت از صدور</label><br />';
		echo '<label class="mns-remind-row">تعداد یادآوری ';
		echo '<input type="number" min="0" max="10" name="mns_remind[count]" value="' . esc_attr( (string) $count ) . '" class="small-text" /> بار</label>';
	}

	/**
	 * @param array<string,array<string,mixed>> $sms_defs SMS setting defs.
	 * @param array<string,string>              $errors Errors.
	 */
	private static function render_sms_tab( array $sms_defs, array $errors ): void {
		$test = get_transient( 'mns_sms_test_' . get_current_user_id() );
		if ( false !== $test ) {
			delete_transient( 'mns_sms_test_' . get_current_user_id() );
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mns-tab-body">';
		wp_nonce_field( 'mns_settings_save' );
		echo '<input type="hidden" name="action" value="mns_settings_save" />';
		echo '<input type="hidden" name="tab" value="sms" />';
		echo '<input type="hidden" name="mns_bool_section" value="1" />';

		echo '<table class="form-table"><tbody>';
		foreach ( array( 'sms_enabled', 'sms_admins' ) as $key ) {
			if ( isset( $sms_defs[ $key ] ) ) {
				self::render_field_row( $key, $sms_defs[ $key ], $errors[ $key ] ?? '' );
			}
		}
		echo '</tbody></table>';

		$catalog = MNS_Sms::events_catalog();
		echo '<h2>رویدادها و پترن فراز</h2>';
		echo '<table class="widefat striped mns-sms-events"><thead><tr><th>رویداد</th><th>گیرنده</th><th>متغیرها</th><th>کد پترن</th><th>وضعیت</th></tr></thead><tbody>';
		foreach ( $catalog as $evt => $meta ) {
			$pkey = 'sms_pattern_' . $evt;
			$pat  = (string) MNS_Settings::get( $pkey );
			$vars = implode( '، ', array_map( static function ( $v ) { return '{' . $v . '}'; }, (array) ( $meta['vars'] ?? array() ) ) );
			echo '<tr>';
			echo '<td><strong>' . esc_html( (string) $meta['title'] ) . '</strong><div class="mns-muted"><code dir="ltr">' . esc_html( $evt ) . '</code></div></td>';
			echo '<td>' . esc_html( (string) $meta['audience'] ) . '</td>';
			echo '<td dir="ltr">' . esc_html( $vars ) . '</td>';
			echo '<td><input name="mns[' . esc_attr( $pkey ) . ']" class="regular-text" dir="ltr" value="' . esc_attr( $pat ) . '" placeholder="کد پترن" /></td>';
			echo '<td>';
			if ( '' === $pat ) {
				echo MNS_Admin_Ui::flag_chip( 'پترن تنظیم‌نشده', 'warn' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			} else {
				echo MNS_Admin_Ui::flag_chip( 'آماده', 'ok' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			$sample = MNS_Sms::sample_vars( $evt );
			echo '<div class="mns-muted mns-sms-preview">پیش‌نمایش: ';
			foreach ( $sample as $sk => $sv ) {
				echo esc_html( $sk ) . '=' . esc_html( $sv ) . ' ';
			}
			echo '</div></td></tr>';
		}
		echo '</tbody></table>';
		submit_button( 'ذخیره پترن‌ها و تنظیمات پیامک' );
		echo '</form>';

		echo '<div class="postbox mns-box" style="margin-top:16px"><div class="postbox-header"><h2>ارسال آزمایشی</h2></div><div class="inside">';
		if ( is_array( $test ) ) {
			$class = ! empty( $test['ok'] ) ? 'notice-success' : 'notice-error';
			echo '<div class="notice ' . esc_attr( $class ) . ' inline"><p>' . esc_html( (string) ( $test['message'] ?? '' ) ) . '</p></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'mns_sms_test' );
		echo '<input type="hidden" name="action" value="mns_sms_test" />';
		echo '<select name="event">';
		foreach ( $catalog as $evt => $meta ) {
			echo '<option value="' . esc_attr( $evt ) . '">' . esc_html( (string) $meta['title'] ) . '</option>';
		}
		echo '</select> ';
		$admin_phone = '';
		$user = wp_get_current_user();
		if ( $user && $user->ID ) {
			foreach ( array( 'drplus_mobile', 'mobile', 'billing_phone' ) as $mk ) {
				$v = get_user_meta( $user->ID, $mk, true );
				if ( is_string( $v ) && $v ) {
					$admin_phone = $v;
					break;
				}
			}
		}
		printf( '<input name="phone" class="regular-text" dir="ltr" placeholder="09…" value="%s" /> ', esc_attr( $admin_phone ) );
		submit_button( 'ارسال آزمایشی', 'secondary', 'submit', false );
		echo '</form>';
		echo '<p class="description">بدون پترن ارسال نمی‌شود و در لاگ «pattern_missing» ثبت می‌شود. صف ارسال از افزونهٔ medyar-sms-queue خوانده می‌شود.</p>';
		echo '</div></div>';

		self::render_sms_log_hint();
	}

	private static function render_sms_log_hint(): void {
		echo '<div class="postbox mns-box"><div class="postbox-header"><h2>لاگ پیامک</h2></div><div class="inside">';
		if ( class_exists( 'MSQ_Client', false ) ) {
			echo '<p>صف و لاگ ارسال در افزونهٔ <strong>medyar-sms-queue</strong> نگه داشته می‌شود؛ اینجا تکرار نمی‌شود.</p>';
		} else {
			echo '<p class="description">MSQ در دسترس نیست. هشدارهای محلی در لاگ چرخشی MNS (`pattern_missing` / `msq_unavailable`) ثبت می‌شوند.</p>';
		}
		if ( class_exists( 'MNS_Log', true ) && method_exists( 'MNS_Log', 'tail' ) ) {
			// optional
		}
		$lines = array();
		if ( class_exists( 'MNS_Log', true ) && method_exists( 'MNS_Log', 'all' ) ) {
			foreach ( array_reverse( MNS_Log::all() ) as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$msg = (string) ( $row['message'] ?? '' );
				$smsish = ( false !== strpos( $msg, 'sms' ) || false !== strpos( $msg, 'pattern' ) || false !== strpos( $msg, 'msq' ) );
				if ( ! $smsish ) {
					continue;
				}
				$lines[] = $row;
				if ( count( $lines ) >= 30 ) {
					break;
				}
			}
		}
		if ( $lines ) {
			echo '<table class="widefat striped"><thead><tr><th>زمان</th><th>پیام</th><th>جزئیات</th></tr></thead><tbody>';
			foreach ( $lines as $row ) {
				$ts = (int) ( $row['time'] ?? 0 );
				$dt = $ts > 0 ? gmdate( 'Y-m-d H:i:s', $ts ) : '';
				echo '<tr><td>' . esc_html( MNS_Admin_Ui::jdate( $dt, true ) ) . '</td>';
				echo '<td><code>' . esc_html( (string) ( $row['message'] ?? '' ) ) . '</code></td>';
				$ctx = isset( $row['context'] ) ? wp_json_encode( $row['context'], JSON_UNESCAPED_UNICODE ) : '';
				if ( is_string( $ctx ) && false !== strpos( $ctx, 'token' ) ) {
					$ctx = preg_replace( '/"(token|api_key|password)"\s*:\s*"[^"]*"/i', '"$1":"***"', $ctx );
				}
				echo '<td><code dir="ltr">' . esc_html( is_string( $ctx ) ? $ctx : '' ) . '</code></td></tr>';
			}
			echo '</tbody></table>';
		} else {
			MNS_Admin_Ui::empty_state( 'لاگ پیامک محلی خالی است.', 'dashicons-email-alt' );
		}
		echo '</div></div>';
	}

	private static function render_history_panel( string $tab ): void {
		$pack = MNS_Audit::query(
			array(
				'entity' => 'setting',
				'p'      => 1,
				'per'    => 8,
			)
		);
		echo '<div class="postbox mns-box" style="margin-top:16px"><div class="postbox-header"><h2>تاریخچهٔ تغییرات این حوزه</h2></div><div class="inside">';
		if ( empty( $pack['rows'] ) ) {
			MNS_Admin_Ui::empty_state( 'هنوز تغییری ثبت نشده.', 'dashicons-backup' );
		} else {
			echo '<ul class="mns-settings-history">';
			foreach ( $pack['rows'] as $r ) {
				$diff = MNS_Audit::diff_lines(
					is_array( $r['before_arr'] ?? null ) ? $r['before_arr'] : array(),
					is_array( $r['after_arr'] ?? null ) ? $r['after_arr'] : array()
				);
				echo '<li><strong>' . esc_html( MNS_Admin_Ui::jdate( (string) ( $r['created_at'] ?? '' ), true ) ) . '</strong> — ';
				echo esc_html( MNS_Admin_Ui::user_name( (int) ( $r['actor_user_id'] ?? 0 ) ) );
				if ( $diff ) {
					echo '<div class="mns-muted">' . esc_html( implode( ' · ', array_slice( $diff, 0, 3 ) ) ) . '</div>';
				}
				echo '</li>';
			}
			echo '</ul>';
			echo '<p><a href="' . esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_AUDIT, array( 'entity' => 'setting' ) ) ) . '">مشاهدهٔ کامل</a></p>';
		}
		echo '</div></div>';
		unset( $tab );
	}
}
