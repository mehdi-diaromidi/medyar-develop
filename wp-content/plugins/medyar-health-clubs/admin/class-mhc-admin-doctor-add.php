<?php
/**
 * «افزودن پزشک»: the admin turns a site account into an active club doctor, the same way «افزودن پرستار»
 * works in the nursing plugin (same screens, same components). A doctor can also be taken straight from the
 * site's specialists («متخصصان»); whatever their file lacks simply stays empty.
 *
 * Opened from the doctors list (page=mhc-doctors&mhc_add=1).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Admin_Doctor_Add {

	public const ACTION        = 'mhc_doctor_add';
	public const ACTION_IMPORT = 'mhc_doctor_import';
	public const NONCE         = 'mhc_doctor_add';

	public static function boot(): void {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_' . self::ACTION_IMPORT, array( __CLASS__, 'handle_import' ) );
		add_action( 'wp_ajax_mhc_dadd_find', array( __CLASS__, 'ajax_find' ) );
	}

	public static function url( array $args = array() ): string {
		return MHC_Admin_Doctors::list_url( array_merge( array( 'mhc_add' => 1 ), $args ) );
	}

	public static function is_screen(): bool {
		return ! empty( $_GET['mhc_add'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	private static function allowed(): bool {
		return current_user_can( MHC_Roles::CAP_MANAGE );
	}

	/** Whether this account can still be added (no club doctor file, or a rejected request). */
	private static function open_for( int $user_id ): bool {
		$row = MHC_Access::doctor_row( $user_id );
		return ! $row || 'rejected' === (string) $row['status'];
	}

	private static function doctor_link( int $user_id ): string {
		$row = MHC_Access::doctor_row( $user_id );
		return $row ? MHC_Admin_Doctors::detail_url( (int) $row['id'] ) : MHC_Admin_Doctors::list_url();
	}

	/** A typed mobile as 09xxxxxxxxx, or '' when it is not one. */
	private static function mobile_of( string $raw ): string {
		$digits = (string) preg_replace( '/\D+/', '', class_exists( 'MNS_Format', false ) ? MNS_Format::to_latin_digits( $raw ) : $raw );
		if ( preg_match( '/^(?:0098|98)(9\d{9})$/', $digits, $m ) || preg_match( '/^(9\d{9})$/', $digits, $m ) ) {
			$digits = '0' . $m[1];
		}
		return preg_match( '/^09\d{9}$/', $digits ) ? $digits : '';
	}

	private static function account_by_mobile( string $mobile ): int {
		if ( class_exists( '\DrPlus\Utils\User' ) && is_callable( array( '\DrPlus\Utils\User', 'get_user_by_phone' ) ) ) {
			$uid = (int) \DrPlus\Utils\User::get_user_by_phone( $mobile );
			if ( $uid > 0 ) {
				return $uid;
			}
		}
		$user = get_user_by( 'login', 'mhc_d_' . substr( $mobile, -10 ) );
		return $user ? (int) $user->ID : 0;
	}

	private static function create_account( string $mobile, string $first, string $last ): int {
		$login = 'mhc_d_' . substr( $mobile, -10 );
		$uid   = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_pass'    => wp_generate_password( 20 ),
				'user_email'   => $login . '@medyar.invalid',
				'first_name'   => $first,
				'last_name'    => $last,
				'display_name' => $first . ' ' . $last,
				'role'         => 'subscriber',
			)
		);
		if ( is_wp_error( $uid ) ) {
			throw MNS_Error::server( $uid->get_error_message() );
		}
		$uid = (int) $uid;
		if ( class_exists( '\DrPlus\Utils\User' ) && is_callable( array( '\DrPlus\Utils\User', 'set_phone' ) ) ) {
			\DrPlus\Utils\User::set_phone( $uid, $mobile );
		}
		update_user_meta( $uid, 'mobile', $mobile );
		update_user_meta( $uid, 'billing_phone', $mobile );
		return $uid;
	}

	/** @return array<int,WP_User> Accounts matching the typed name, mobile, email or login. */
	private static function find( string $term ): array {
		$digits = (string) preg_replace( '/\D+/', '', class_exists( 'MNS_Format', false ) ? MNS_Format::to_latin_digits( $term ) : $term );
		$found  = array();
		foreach ( get_users( array( 'search' => '*' . $term . '*', 'search_columns' => array( 'user_login', 'user_email', 'display_name' ), 'number' => 20 ) ) as $user ) {
			$found[ (int) $user->ID ] = $user;
		}
		$meta = array( 'relation' => 'OR' );
		if ( strlen( $digits ) >= 4 ) {
			foreach ( array( 'drplus_mobile', 'mobile', 'billing_phone' ) as $key ) {
				$meta[] = array( 'key' => $key, 'value' => ltrim( $digits, '0' ), 'compare' => 'LIKE' );
			}
		} else {
			foreach ( array( 'first_name', 'last_name' ) as $key ) {
				$meta[] = array( 'key' => $key, 'value' => $term, 'compare' => 'LIKE' );
			}
		}
		foreach ( get_users( array( 'meta_query' => $meta, 'number' => 20 ) ) as $user ) { // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			$found[ (int) $user->ID ] = $user;
		}
		return array_slice( array_values( $found ), 0, 20 );
	}

	public static function ajax_find(): void {
		if ( ! self::allowed() ) {
			wp_send_json_error( array( 'message' => 'دسترسی ندارید.' ) );
		}
		check_ajax_referer( self::NONCE, 'nonce' );
		$term   = isset( $_REQUEST['q'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_REQUEST['q'] ) ) ) : '';
		$mobile = self::mobile_of( $term );
		$rows   = array();
		if ( mb_strlen( $term ) >= 2 ) {
			$users = self::find( $term );
			$exact = $mobile ? self::account_by_mobile( $mobile ) : 0;
			if ( $exact && ! in_array( $exact, array_map( static function ( $u ) { return (int) $u->ID; }, $users ), true ) && get_userdata( $exact ) ) {
				array_unshift( $users, get_userdata( $exact ) );
			}
			foreach ( $users as $user ) {
				$uid    = (int) $user->ID;
				$open   = self::open_for( $uid );
				$rows[] = array(
					'name'  => (string) $user->display_name,
					'phone' => MHC_Specialist_Import::phone_of( $uid ),
					'login' => (string) $user->user_login,
					'open'  => $open,
					'url'   => $open ? self::url( array( 'user_id' => $uid ) ) : self::doctor_link( $uid ),
				);
			}
		}
		wp_send_json_success(
			array(
				'users' => $rows,
				'new'   => $mobile && ! $rows ? array( 'mobile' => $mobile, 'url' => self::url( array( 'new' => $mobile ) ) ) : null,
			)
		);
	}

	/* ------------------------------------------------------------- screens */

	public static function render(): void {
		if ( ! self::allowed() ) {
			wp_die( esc_html__( 'شما اجازه‌ی این صفحه را ندارید.', 'medyar-health-clubs' ) );
		}
		$user_id = isset( $_GET['user_id'] ) ? absint( $_GET['user_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$user    = $user_id ? get_userdata( $user_id ) : false;
		$new     = isset( $_GET['new'] ) ? self::mobile_of( sanitize_text_field( wp_unslash( (string) $_GET['new'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$added   = isset( $_GET['added'] ) ? absint( $_GET['added'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		MHC_Admin_Doctors::header( 'افزودن پزشک', array( array( 'label' => 'بازگشت به فهرست پزشکان', 'url' => MHC_Admin_Doctors::list_url() ) ) );
		MHC_Admin_Doctors::flash();
		echo '<div class="mns-nadd mhc-dadd">';
		$last = $added ? get_userdata( $added ) : false;
		if ( $last ) {
			echo '<div class="notice notice-success inline"><p><strong>' . esc_html( (string) $last->display_name ) . '</strong> ثبت و فعال شد. <a href="' . esc_url( self::doctor_link( $added ) ) . '">دیدن پرونده</a></p></div>';
		}
		if ( $user && self::open_for( $user_id ) ) {
			self::render_form( $user, '' );
		} elseif ( $new && ! self::account_by_mobile( $new ) ) {
			self::render_form( null, $new );
		} else {
			if ( $user ) {
				echo '<div class="notice notice-warning inline"><p>این حساب از قبل پرونده‌ی پزشک دارد. <a href="' . esc_url( self::doctor_link( $user_id ) ) . '">دیدن پرونده</a></p></div>';
			}
			self::render_search();
			self::render_import();
		}
		echo '</div>';
		MHC_Admin_Doctors::footer();
	}

	private static function render_search(): void {
		echo '<section class="mns-set-card" data-mhc-dadd-finder data-nonce="' . esc_attr( wp_create_nonce( self::NONCE ) ) . '"><h2 class="title">پزشک کیست؟</h2>';
		echo '<p class="mns-set-card__lead">موبایل یا نام را بنویسید. اگر حسابی با آن موبایل نباشد، همین‌جا ساخته می‌شود.</p>';
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="mns-nadd__search">';
		echo '<input type="hidden" name="page" value="' . esc_attr( MHC_Admin_Menu::SLUG_DOCTORS ) . '" /><input type="hidden" name="mhc_add" value="1" />';
		echo '<label class="screen-reader-text" for="mhc-dadd-find">موبایل، نام، ایمیل یا نام کاربری</label>';
		echo '<input type="search" id="mhc-dadd-find" name="find" required autofocus autocomplete="off" placeholder="۰۹۱۲… یا نام" data-mhc-dadd-q /> ';
		submit_button( 'جستجو', 'secondary', '', false );
		echo '<span class="mhc-dadd__spin" role="status" aria-label="در حال جستجو" data-mhc-dadd-spin hidden></span>';
		echo '</form><div class="mns-nadd__results" aria-live="polite" data-mhc-dadd-results></div></section>';
	}

	/** The site's specialists that are not club doctors yet. */
	private static function render_import(): void {
		if ( ! MHC_Specialist_Import::available() ) {
			return;
		}
		$rows = MHC_Specialist_Import::candidates();
		echo '<section class="mns-set-card mhc-dadd__import" data-mhc-dadd-import><h2 class="title">از متخصصان سایت</h2>';
		echo '<p class="mns-set-card__lead">متخصصانی که هنوز پزشک باشگاه نیستند. «ایمپورت» همان لحظه پزشک را ثبت و فعال می‌کند؛ هر چه در پرونده‌ی متخصص نباشد خالی می‌ماند و بعداً کامل می‌شود.</p>';
		if ( ! $rows ) {
			echo '<p class="mns-nadd__none">همه‌ی متخصصان سایت پزشک باشگاه هستند.</p></section>';
			return;
		}
		$counts = array();
		foreach ( $rows as $row ) {
			$key            = '' !== $row['specialty'] ? $row['specialty'] : '-';
			$counts[ $key ] = ( $counts[ $key ] ?? 0 ) + 1;
		}
		echo '<div class="mhc-dadd__filter"><label class="screen-reader-text" for="mhc-dadd-filter">جستجو در متخصصان</label><input type="search" id="mhc-dadd-filter" placeholder="جستجو در ' . esc_attr( MHC_Admin_Doctors::fa( count( $rows ) ) ) . ' متخصص" data-mhc-dadd-filter />';
		echo '<label class="screen-reader-text" for="mhc-dadd-spec">تخصص</label><select id="mhc-dadd-spec" data-mhc-dadd-spec><option value="">همه‌ی تخصص‌ها (' . esc_html( MHC_Admin_Doctors::fa( count( $rows ) ) ) . ')</option>';
		foreach ( MHC_Settings::specialties() as $label ) {
			if ( isset( $counts[ $label ] ) ) {
				echo '<option value="' . esc_attr( $label ) . '">' . esc_html( $label . ' (' . MHC_Admin_Doctors::fa( $counts[ $label ] ) . ')' ) . '</option>';
			}
		}
		if ( isset( $counts['-'] ) ) {
			echo '<option value="-">بدون تخصص باشگاه (' . esc_html( MHC_Admin_Doctors::fa( $counts['-'] ) ) . ')</option>';
		}
		echo '</select></div>';
		echo '<table class="widefat striped mns-nadd__users"><thead><tr><th>نام</th><th>عنوان در سایت</th><th>تخصص در باشگاه</th><th>موبایل</th><th>ناقص</th><th></th></tr></thead><tbody>';
		$nonce = wp_create_nonce( self::NONCE );
		foreach ( $rows as $row ) {
			$uid = (int) $row['user_id'];
			echo '<tr data-mhc-dadd-row data-spec="' . esc_attr( '' !== $row['specialty'] ? $row['specialty'] : '-' ) . '"><td><strong>' . esc_html( '' !== $row['name'] ? $row['name'] : '—' ) . '</strong></td>';
			echo '<td>' . esc_html( '' !== $row['subtitle'] ? $row['subtitle'] : '—' ) . '</td>';
			echo '<td>' . ( '' !== $row['specialty'] ? esc_html( $row['specialty'] ) : '<span class="mhc-muted">—</span>' ) . '</td>';
			echo '<td dir="ltr">' . esc_html( '' !== $row['phone'] ? $row['phone'] : '—' ) . '</td>';
			echo '<td>' . ( $row['missing'] ? '<span class="mhc-muted">' . esc_html( implode( '، ', $row['missing'] ) ) . '</span>' : '<span class="mhc-pill mhc-pill--ok">کامل</span>' ) . '</td><td class="mhc-dadd__acts">';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::ACTION_IMPORT ) . '" /><input type="hidden" name="_wpnonce" value="' . esc_attr( $nonce ) . '" /><input type="hidden" name="user_id" value="' . esc_attr( (string) $uid ) . '" />';
			echo '<button type="submit" class="button button-primary">ایمپورت</button></form>';
			echo '<a class="button" href="' . esc_url( self::url( array( 'user_id' => $uid ) ) ) . '">بازبینی و ایمپورت</a></td></tr>';
		}
		echo '</tbody></table><p class="mns-nadd__none" data-mhc-dadd-empty hidden>متخصصی با این جستجو پیدا نشد.</p></section>';
	}

	private static function text_field( string $name, string $label, string $value, bool $required, array $attrs = array() ): void {
		echo '<label class="mns-nadd__field" data-field="' . esc_attr( $name ) . '"><span>' . esc_html( $label ) . ( $required ? ' <b aria-hidden="true">*</b>' : '' ) . '</span><input type="text" name="' . esc_attr( $name ) . '"' . ( $required ? ' required' : '' ) . ' value="' . esc_attr( $value ) . '"';
		foreach ( $attrs as $key => $val ) {
			echo ' ' . esc_attr( $key ) . '="' . esc_attr( (string) $val ) . '"';
		}
		echo ' /></label>';
	}

	private static function render_form( ?WP_User $user, string $new_mobile ): void {
		$uid   = $user ? (int) $user->ID : 0;
		$pre   = $uid ? MHC_Specialist_Import::prefill( $uid ) : array();
		$from  = ! empty( $pre );
		$v     = static function ( string $key ) use ( $pre, $user ): string {
			if ( isset( $pre[ $key ] ) && is_string( $pre[ $key ] ) && '' !== $pre[ $key ] ) {
				return $pre[ $key ];
			}
			if ( $user && in_array( $key, array( 'first_name', 'last_name' ), true ) ) {
				return (string) $user->{$key};
			}
			if ( $user && 'gender' === $key ) {
				return (string) get_user_meta( (int) $user->ID, 'gender', true );
			}
			if ( $user && 'national_id' === $key ) {
				return (string) get_user_meta( (int) $user->ID, 'nid', true );
			}
			return '';
		};
		$phone = $uid ? MHC_Specialist_Import::phone_of( $uid ) : $new_mobile;
		$docs  = isset( $pre['docs'] ) && is_array( $pre['docs'] ) ? $pre['docs'] : array();

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" enctype="multipart/form-data" class="mns-nadd__form" data-mhc-dadd>';
		wp_nonce_field( self::NONCE );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		echo '<input type="hidden" name="user_id" value="' . esc_attr( (string) $uid ) . '" />';
		echo '<input type="hidden" name="new_mobile" value="' . esc_attr( $new_mobile ) . '" />';

		echo '<div class="mns-nadd__account' . ( $uid ? '' : ' is-new' ) . '"><span class="dashicons dashicons-' . ( $uid ? 'admin-users' : 'plus-alt' ) . '" aria-hidden="true"></span>';
		echo '<strong>' . esc_html( $user ? (string) $user->display_name : 'حساب تازه' ) . '</strong>';
		echo '<span dir="ltr">' . esc_html( $phone ?: ( $user ? (string) $user->user_login : '' ) ) . '</span>';
		if ( ! $uid ) {
			echo '<span class="mns-muted">با ثبت فرم، حساب ساخته می‌شود.</span>';
		} elseif ( $from ) {
			echo '<span class="mns-muted">اطلاعات از پرونده‌ی متخصص سایت پر شد.</span>';
		}
		echo '<a href="' . esc_url( self::url() ) . '">انتخاب پزشک دیگر</a></div>';

		echo '<section class="mns-set-card"><h2 class="title">۱. اطلاعات پزشک</h2><p class="mns-set-card__lead">فقط نام و نام خانوادگی لازم است؛ بقیه را اگر ندارید خالی بگذارید و بعداً کامل کنید.</p><div class="mns-nadd__grid">';
		if ( '' === $phone ) {
			self::text_field( 'mobile', 'شماره موبایل', '', true, array( 'dir' => 'ltr', 'inputmode' => 'numeric', 'maxlength' => 14, 'placeholder' => '09…', 'data-digits' => 11 ) );
		}
		self::text_field( 'first_name', 'نام', $v( 'first_name' ), true, array( 'maxlength' => 80, 'autofocus' => 'autofocus' ) );
		self::text_field( 'last_name', 'نام خانوادگی', $v( 'last_name' ), true, array( 'maxlength' => 80 ) );
		$gender = $v( 'gender' );
		echo '<fieldset class="mns-nadd__field" data-field="gender"><legend>جنسیت</legend><span class="mns-nadd__choices">';
		foreach ( array( 'female' => 'زن', 'male' => 'مرد' ) as $key => $text ) {
			echo '<label class="mns-radio-card"><input type="radio" name="gender" value="' . esc_attr( $key ) . '"' . checked( $gender, $key, false ) . ' /> ' . esc_html( $text ) . '</label>';
		}
		echo '</span></fieldset>';
		self::text_field( 'national_id', 'کد ملی', $v( 'national_id' ), false, array( 'dir' => 'ltr', 'inputmode' => 'numeric', 'maxlength' => 10, 'data-digits' => 10 ) );
		self::text_field( 'mc_number', 'شماره‌ی نظام پزشکی', $v( 'mc_number' ), false, array( 'dir' => 'ltr', 'inputmode' => 'numeric', 'maxlength' => 10, 'data-digits' => 10 ) );

		$specialty = $v( 'specialty' );
		echo '<label class="mns-nadd__field" data-field="specialty"><span>تخصص</span><select name="specialty"><option value="">انتخاب کنید</option>';
		foreach ( MHC_Settings::specialties() as $label ) {
			echo '<option value="' . esc_attr( $label ) . '"' . selected( $specialty, $label, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label>';

		$prov = strtoupper( $v( 'province' ) );
		$city = $v( 'city_id' );
		echo '<label class="mns-nadd__field" data-field="province"><span>استان</span><select name="province" data-mhc-prov><option value="">انتخاب کنید</option>';
		foreach ( MHC_Doctor_Fields::provinces() as $p ) {
			echo '<option value="' . esc_attr( $p['code'] ) . '"' . selected( $prov, $p['code'], false ) . '>' . esc_html( $p['name'] ) . '</option>';
		}
		echo '</select></label>';
		echo '<label class="mns-nadd__field" data-field="city_id"><span>شهر</span><select name="city_id" data-mhc-city' . ( '' === $prov ? ' disabled' : '' ) . '><option value="">انتخاب کنید</option>';
		foreach ( class_exists( 'MNS_Locations', false ) ? MNS_Locations::all_provinces() : array() as $p ) {
			$code = strtoupper( (string) ( $p['code'] ?? '' ) );
			foreach ( (array) ( $p['cities'] ?? array() ) as $c ) {
				if ( ! is_array( $c ) ) {
					continue;
				}
				$cid = (string) ( $c['id'] ?? '' );
				echo '<option value="' . esc_attr( $cid ) . '" data-prov="' . esc_attr( $code ) . '"' . ( $code !== $prov ? ' hidden' : '' ) . selected( $code === $prov && $cid === $city, true, false ) . '>' . esc_html( (string) ( $c['name'] ?? $cid ) ) . '</option>';
			}
		}
		echo '</select></label>';
		self::text_field( 'address', 'آدرس مطب', $v( 'address' ), false, array( 'maxlength' => 500 ) );
		echo '</div></section>';

		echo '<section class="mns-set-card"><h2 class="title">۲. مدارک</h2><p class="mns-set-card__lead">اختیاری است. فایل را روی کادر بکشید یا انتخاب کنید. JPG، PNG، WEBP یا PDF</p><div class="mns-nadd__docs">';
		foreach ( MHC_Doctor_Fields::files() as $kind => $def ) {
			$site = isset( $docs[ $kind ] ) ? (int) $docs[ $kind ] : 0;
			echo '<label class="mns-nadd__doc' . ( $site ? ' is-filled' : '' ) . '" data-field="' . esc_attr( $kind ) . '" data-mhc-dadd-doc>';
			echo '<span class="mns-nadd__thumb" aria-hidden="true">';
			if ( $site && wp_attachment_is_image( $site ) ) {
				echo wp_get_attachment_image( $site, 'thumbnail', false, array( 'alt' => '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			} else {
				echo '<span class="dashicons dashicons-' . ( $site ? 'media-document' : 'upload' ) . '"></span>';
			}
			echo '</span><span class="mns-nadd__doc-text"><strong>' . esc_html( (string) $def['label'] ) . '</strong><small data-mhc-dadd-file>' . ( $site ? 'از پرونده‌ی متخصص' : 'انتخاب نشده' ) . '</small></span>';
			echo '<input type="file" name="' . esc_attr( $kind ) . '" accept=".jpg,.jpeg,.png,.webp,.pdf" /></label>';
		}
		echo '</div></section>';

		echo '<div class="mns-nadd__bar"><div class="mns-nadd__status"><p class="mns-nadd__error" role="alert" data-mhc-dadd-error hidden></p><p class="mns-nadd__left" data-mhc-dadd-left></p></div>';
		echo '<div class="mns-nadd__go"><button type="submit" class="button button-primary button-hero" name="then" value="profile">ثبت، فعال‌سازی و ارسال پیامک</button>';
		echo '<button type="submit" class="button button-hero" name="then" value="next">ثبت و افزودن پزشک بعدی</button></div></div></form>';
	}

	/* ------------------------------------------------------------- saving */

	private static function refuse( string $message, string $field = '' ): void {
		$message = class_exists( 'MNS_Format', false ) ? MNS_Format::digits( $message ) : $message;
		if ( ! empty( $_SERVER['HTTP_X_MNS_AJAX'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			wp_send_json( array( 'success' => false, 'data' => array( 'message' => $message, 'field' => $field ) ) );
		}
		set_transient( 'mhc_admin_error_' . get_current_user_id(), $message, 120 );
		wp_safe_redirect( self::url( array( 'mhc_msg' => 'error' ) ) );
		exit;
	}

	public static function handle(): void {
		if ( ! self::allowed() ) {
			self::refuse( 'شما اجازه‌ی این کار را ندارید.' );
		}
		check_admin_referer( self::NONCE );
		$uid  = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		$text = static function ( string $key ): string {
			return isset( $_POST[ $key ] ) ? trim( (string) preg_replace( '/\s+/u', ' ', sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
		};
		$data = array();
		foreach ( array( 'first_name', 'last_name', 'gender', 'national_id', 'mc_number', 'specialty', 'province', 'city_id', 'address' ) as $key ) {
			$data[ $key ] = $text( $key );
		}
		$new_mobile = self::mobile_of( $text( 'new_mobile' ) );
		$mobile     = self::mobile_of( $text( 'mobile' ) );
		if ( ! $uid && $new_mobile ) {
			$uid = self::account_by_mobile( $new_mobile );
		}
		if ( $uid && ! get_userdata( $uid ) ) {
			self::refuse( 'حساب کاربری پیدا نشد.' );
		}
		if ( ! $uid && ! $new_mobile ) {
			self::refuse( 'اول پزشک را انتخاب کنید.' );
		}
		if ( $uid && ! self::open_for( $uid ) ) {
			self::refuse( 'این حساب از قبل پرونده‌ی پزشک دارد.' );
		}
		$stored = array();
		try {
			if ( '' === $data['first_name'] ) {
				throw MNS_Error::validation( 'نام را وارد کنید.', 'first_name' );
			}
			if ( '' === $data['last_name'] ) {
				throw MNS_Error::validation( 'نام خانوادگی را وارد کنید.', 'last_name' );
			}
			$has_phone = $uid && '' !== MHC_Specialist_Import::phone_of( $uid );
			if ( ! $has_phone && ! $new_mobile && ! $mobile ) {
				throw MNS_Error::validation( 'شماره موبایل را درست وارد کنید (۱۱ رقم، با ۰۹).', 'mobile' );
			}
			// Uploaded files first; documents the specialist file already has fill the rest.
			foreach ( MHC_Doctor_Fields::file_kinds() as $kind ) {
				if ( ! empty( $_FILES[ $kind ] ) && is_array( $_FILES[ $kind ] ) && UPLOAD_ERR_NO_FILE !== (int) ( $_FILES[ $kind ]['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
					try {
						$stored[ $kind ] = MHC_Files::store_upload( $_FILES[ $kind ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
					} catch ( MNS_Error $e ) {
						throw MNS_Error::validation( $e->getMessage(), $kind );
					}
				}
			}
			if ( $uid ) {
				$pre  = MHC_Specialist_Import::prefill( $uid );
				$site = array_diff_key( isset( $pre['docs'] ) ? (array) $pre['docs'] : array(), $stored );
				$stored += MHC_Specialist_Import::copy_docs( $site );
			}
			if ( ! $uid ) {
				$uid = self::create_account( $new_mobile, $data['first_name'], $data['last_name'] );
			} elseif ( ! $has_phone ) {
				update_user_meta( $uid, 'mobile', $mobile ? $mobile : $new_mobile );
				update_user_meta( $uid, 'billing_phone', $mobile ? $mobile : $new_mobile );
			}
			MHC_Doctor_Applications::admin_add( $uid, $data, $stored, get_current_user_id() );
		} catch ( MNS_Error $e ) {
			foreach ( $stored as $meta ) {
				MHC_Files::delete_meta( $meta );
			}
			self::refuse( $e->getMessage(), (string) $e->field() );
		} catch ( \Throwable $e ) {
			foreach ( $stored as $meta ) {
				MHC_Files::delete_meta( $meta );
			}
			self::refuse( 'ثبت پزشک انجام نشد.' );
		}
		$next = 'next' === $text( 'then' ) ? self::url( array( 'added' => $uid ) ) : add_query_arg( 'mhc_msg', 'added', self::doctor_link( $uid ) );
		if ( ! empty( $_SERVER['HTTP_X_MNS_AJAX'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			wp_send_json_success( array( 'next' => $next ) );
		}
		wp_safe_redirect( $next );
		exit;
	}

	/**
	 * One-click import of a site specialist: whatever the specialist file has is used, a value that is
	 * wrong or already used by another doctor is left out instead of stopping the import.
	 */
	public static function handle_import(): void {
		if ( ! self::allowed() ) {
			self::refuse( 'شما اجازه‌ی این کار را ندارید.' );
		}
		check_admin_referer( self::NONCE );
		$uid = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		if ( ! $uid || ! get_userdata( $uid ) || ! MHC_Specialist_Import::row_of( $uid ) ) {
			self::refuse( 'این متخصص پیدا نشد.' );
		}
		if ( ! self::open_for( $uid ) ) {
			self::refuse( 'این حساب از قبل پرونده‌ی پزشک دارد.' );
		}
		$data = MHC_Specialist_Import::prefill( $uid );
		if ( '' === (string) ( $data['first_name'] ?? '' ) || '' === (string) ( $data['last_name'] ?? '' ) ) {
			$user               = get_userdata( $uid );
			$data['first_name'] = '' !== (string) ( $data['first_name'] ?? '' ) ? $data['first_name'] : 'دکتر';
			$data['last_name']  = '' !== (string) ( $data['last_name'] ?? '' ) ? $data['last_name'] : (string) $user->display_name;
		}
		$stored = MHC_Specialist_Import::copy_docs( (array) ( $data['docs'] ?? array() ) );
		$done   = false;
		for ( $try = 0; $try < 6 && ! $done; $try++ ) {
			try {
				MHC_Doctor_Applications::admin_add( $uid, $data, $stored, get_current_user_id() );
				$done = true;
			} catch ( MNS_Error $e ) {
				$field = (string) $e->field();
				if ( '' === $field || ! array_key_exists( $field, $data ) || '' === (string) $data[ $field ] || in_array( $field, array( 'first_name', 'last_name' ), true ) ) {
					foreach ( $stored as $meta ) {
						MHC_Files::delete_meta( $meta );
					}
					self::refuse( $e->getMessage(), $field );
				}
				$data[ $field ] = '';
			}
		}
		if ( ! $done ) {
			self::refuse( 'ایمپورت انجام نشد.' );
		}
		$row = MHC_Access::doctor_row( $uid );
		$msg = $row && MHC_Doctor_Applications::missing_labels( $row ) ? 'imported_partial' : 'imported';
		wp_safe_redirect( add_query_arg( 'mhc_msg', $msg, self::doctor_link( $uid ) ) );
		exit;
	}
}
