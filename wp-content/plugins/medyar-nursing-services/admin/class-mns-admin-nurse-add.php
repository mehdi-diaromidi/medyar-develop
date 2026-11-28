<?php
/**
 * «افزودن پرستار»: the admin turns an existing site account into an active nurse by filling in the same
 * information the nurse would send with the application form. The nurse gets a text message.
 *
 * Opened from the nurses list (page=mns-nurses&mns_add=1): first pick the account, then fill the form.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Admin_Nurse_Add {

	public const ACTION = 'mns_nurse_add';
	public const NONCE  = 'mns_nurse_add';

	private const QUALIFICATIONS = array(
		'diploma' => 'بهیار / کمک‌پرستار',
		'assoc'   => 'کاردانی پرستاری',
		'bsc'     => 'کارشناس پرستاری',
		'msc'     => 'کارشناس ارشد پرستاری',
		'phd'     => 'دکترای پرستاری',
	);

	private const EXPERIENCE = array(
		'0-1'  => 'کمتر از ۱ سال',
		'1-3'  => '۱ تا ۳ سال',
		'3-5'  => '۳ تا ۵ سال',
		'5-10' => '۵ تا ۱۰ سال',
		'10+'  => 'بیش از ۱۰ سال',
	);

	private const DAYS = array( 'شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه' );

	private const DOCS = array(
		'national_card' => 'کارت ملی',
		'license_card'  => 'کارت نظام پرستاری',
		'military_card' => 'کارت پایان خدمت یا معافیت',
	);

	public static function boot(): void {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	public static function url( array $args = array() ): string {
		return MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_NURSES, array_merge( array( 'mns_add' => 1 ), $args ) );
	}

	private static function allowed(): bool {
		return MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_NURSES );
	}

	/** The account's mobile, read the way text messages read it. */
	private static function phone_of( int $user_id ): string {
		if ( class_exists( '\DrPlus\Utils\User' ) && is_callable( array( '\DrPlus\Utils\User', 'get_phone' ) ) ) {
			$phone = \DrPlus\Utils\User::get_phone( $user_id );
			if ( is_string( $phone ) && '' !== $phone ) {
				return $phone;
			}
		}
		foreach ( array( 'drplus_mobile', 'mobile', 'billing_phone' ) as $key ) {
			$value = get_user_meta( $user_id, $key, true );
			if ( is_string( $value ) && '' !== $value ) {
				return $value;
			}
		}
		return '';
	}

	/** Whether this account can still be added (no nurse file, or a rejected application). */
	private static function open_for( int $user_id ): bool {
		$row = MNS_Nurse_Access::nurse_row( $user_id );
		return ! $row || 'rejected' === (string) $row['status'];
	}

	/* ------------------------------------------------------------- screens */

	public static function render(): void {
		if ( ! self::allowed() ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_NURSES, 'شما اجازهٔ این کار را ندارید.' );
		}
		$user_id = isset( $_GET['user_id'] ) ? absint( $_GET['user_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$user    = $user_id ? get_userdata( $user_id ) : false;
		MNS_Admin_Ui::header(
			'افزودن پرستار',
			array( array( 'label' => 'بازگشت به فهرست پرستاران', 'url' => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_NURSES ) ) )
		);
		echo '<div class="mns-nadd">';
		if ( $user && self::open_for( $user_id ) ) {
			self::render_form( $user );
		} else {
			if ( $user ) {
				echo '<div class="notice notice-warning inline"><p>این حساب از قبل پروندهٔ پرستاری دارد.</p></div>';
			}
			self::render_search();
		}
		echo '</div>';
		MNS_Admin_Ui::footer();
	}

	/** @return array<int,WP_User> Accounts matching the typed name, mobile, email or login. */
	private static function find( string $term ): array {
		$digits = preg_replace( '/\D+/', '', MNS_Format::to_latin_digits( $term ) );
		$found  = array();
		foreach ( get_users(
			array(
				'search'         => '*' . $term . '*',
				'search_columns' => array( 'user_login', 'user_email', 'display_name' ),
				'number'         => 20,
			)
		) as $user ) {
			$found[ (int) $user->ID ] = $user;
		}
		$meta = array( 'relation' => 'OR' );
		if ( strlen( (string) $digits ) >= 4 ) {
			$tail = ltrim( (string) $digits, '0' );
			foreach ( array( 'drplus_mobile', 'mobile', 'billing_phone' ) as $key ) {
				$meta[] = array( 'key' => $key, 'value' => $tail, 'compare' => 'LIKE' );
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

	private static function render_search(): void {
		$term = isset( $_GET['find'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_GET['find'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<section class="mns-set-card"><h2 class="title">۱. حساب کاربری</h2>';
		echo '<p class="mns-set-card__lead">حساب وردپرس پرستار را پیدا کنید. اگر هنوز حساب ندارد، اول ';
		if ( current_user_can( 'create_users' ) ) {
			echo '<a href="' . esc_url( admin_url( 'user-new.php' ) ) . '">برایش کاربر بسازید</a>.</p>';
		} else {
			echo 'مدیر سایت باید برایش کاربر بسازد.</p>';
		}
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="mns-nadd__search">';
		echo '<input type="hidden" name="page" value="' . esc_attr( MNS_Admin_Menu::SLUG_NURSES ) . '" /><input type="hidden" name="mns_add" value="1" />';
		echo '<label class="screen-reader-text" for="mns-nadd-find">نام، موبایل، ایمیل یا نام کاربری</label>';
		echo '<input type="search" id="mns-nadd-find" name="find" class="regular-text" required value="' . esc_attr( $term ) . '" placeholder="نام، موبایل، ایمیل یا نام کاربری" /> ';
		submit_button( 'جستجو', 'secondary', '', false );
		echo '</form>';
		if ( '' !== $term ) {
			$users = self::find( $term );
			if ( ! $users ) {
				echo '<p class="mns-nadd__none">حسابی پیدا نشد.</p>';
			} else {
				echo '<table class="widefat striped mns-nadd__users"><thead><tr><th>نام</th><th>موبایل</th><th>نام کاربری</th><th></th></tr></thead><tbody>';
				foreach ( $users as $user ) {
					$uid = (int) $user->ID;
					echo '<tr><td><strong>' . esc_html( (string) $user->display_name ) . '</strong></td>';
					echo '<td dir="ltr">' . esc_html( self::phone_of( $uid ) ?: '—' ) . '</td>';
					echo '<td dir="ltr">' . esc_html( (string) $user->user_login ) . '</td><td>';
					if ( self::open_for( $uid ) ) {
						echo '<a class="button button-primary" href="' . esc_url( self::url( array( 'user_id' => $uid ) ) ) . '">انتخاب</a>';
					} else {
						echo '<a class="button" href="' . esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_NURSES, array( 'mns_nurse' => $uid ) ) ) . '">پروندهٔ پرستاری دارد</a>';
					}
					echo '</td></tr>';
				}
				echo '</tbody></table>';
			}
		}
		echo '</section>';
	}

	private static function text_field( string $name, string $label, string $value, array $attrs = array() ): void {
		echo '<label class="mns-nadd__field"><span>' . esc_html( $label ) . ' <b aria-hidden="true">*</b></span><input type="text" name="' . esc_attr( $name ) . '" required value="' . esc_attr( $value ) . '"';
		foreach ( $attrs as $key => $val ) {
			echo ' ' . esc_attr( $key ) . '="' . esc_attr( (string) $val ) . '"';
		}
		echo ' /></label>';
	}

	/** @param array<string,string> $options Value => label. */
	private static function select_field( string $name, string $label, array $options, string $value ): void {
		echo '<label class="mns-nadd__field"><span>' . esc_html( $label ) . ' <b aria-hidden="true">*</b></span><select name="' . esc_attr( $name ) . '" required><option value="">انتخاب کنید</option>';
		foreach ( $options as $key => $text ) {
			echo '<option value="' . esc_attr( (string) $key ) . '"' . selected( $value, (string) $key, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select></label>';
	}

	private static function render_form( WP_User $user ): void {
		$uid    = (int) $user->ID;
		$old    = static function ( string $key, string $fallback = '' ): string {
			return (string) MNS_Admin_Ui::old( $key, $fallback );
		};
		$phone  = self::phone_of( $uid );
		$gender = $old( 'gender' );
		$week   = json_decode( $old( 'week_json' ), true );
		$week   = is_array( $week ) ? $week : array();
		$slots  = MNS_Admin_Ui::slot_options();
		$open   = MNS_Nurse_Applications::open_slot_ids();

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" enctype="multipart/form-data" class="mns-nadd__form" data-mns-nadd>';
		wp_nonce_field( self::NONCE );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		echo '<input type="hidden" name="user_id" value="' . esc_attr( (string) $uid ) . '" />';

		echo '<section class="mns-set-card"><h2 class="title">۱. حساب کاربری</h2>';
		echo '<div class="mns-nadd__account"><span class="dashicons dashicons-admin-users" aria-hidden="true"></span><strong>' . esc_html( (string) $user->display_name ) . '</strong><span class="mns-muted" dir="ltr">' . esc_html( (string) $user->user_login ) . '</span>';
		echo '<a href="' . esc_url( self::url() ) . '">انتخاب حساب دیگر</a></div>';
		echo '<div class="mns-nadd__grid">';
		if ( '' !== $phone ) {
			echo '<label class="mns-nadd__field"><span>شماره موبایل</span><input type="text" dir="ltr" disabled value="' . esc_attr( $phone ) . '" /></label>';
		} else {
			self::text_field( 'mobile', 'شماره موبایل', $old( 'mobile' ), array( 'dir' => 'ltr', 'inputmode' => 'numeric', 'maxlength' => 11, 'placeholder' => '09…' ) );
		}
		echo '</div><p class="description">پیامک فعال شدن پنل به همین شماره فرستاده می‌شود.</p></section>';

		echo '<section class="mns-set-card"><h2 class="title">۲. اطلاعات پرستار</h2><div class="mns-nadd__grid">';
		self::text_field( 'first_name', 'نام', $old( 'first_name', (string) $user->first_name ), array( 'maxlength' => 60 ) );
		self::text_field( 'last_name', 'نام خانوادگی', $old( 'last_name', (string) $user->last_name ), array( 'maxlength' => 60 ) );
		echo '<fieldset class="mns-nadd__field"><legend>جنسیت <b aria-hidden="true">*</b></legend><span class="mns-nadd__choices">';
		foreach ( array( 'female' => 'زن', 'male' => 'مرد' ) as $key => $text ) {
			echo '<label class="mns-radio-card"><input type="radio" name="gender" value="' . esc_attr( $key ) . '" required' . checked( $gender, $key, false ) . ' data-mns-nadd-gender /> ' . esc_html( $text ) . '</label>';
		}
		echo '</span></fieldset>';
		self::text_field( 'national_id', 'کد ملی', $old( 'national_id' ), array( 'dir' => 'ltr', 'inputmode' => 'numeric', 'maxlength' => 10 ) );
		self::text_field( 'license_no', 'شماره نظام پرستاری', $old( 'license_no' ), array( 'dir' => 'ltr', 'inputmode' => 'numeric', 'maxlength' => 32 ) );
		self::select_field( 'qualification', 'مدرک پرستاری', self::QUALIFICATIONS, $old( 'qualification' ) );
		self::select_field( 'experience', 'سابقهٔ کار', self::EXPERIENCE, $old( 'experience' ) );
		self::text_field( 'workplace', 'محل کار فعلی', $old( 'workplace' ), array( 'maxlength' => 120 ) );
		echo '</div><label class="mns-nadd__field mns-nadd__field--wide"><span>دربارهٔ پرستار (اختیاری، تا ۲۰۰ نویسه)</span><textarea name="about" rows="3" maxlength="200">' . esc_textarea( $old( 'about' ) ) . '</textarea></label></section>';

		echo '<section class="mns-set-card"><h2 class="title">۳. مدارک</h2><p class="mns-set-card__lead">JPG، PNG، WEBP یا PDF</p><div class="mns-nadd__grid">';
		foreach ( self::DOCS as $kind => $text ) {
			$male = 'military_card' === $kind;
			echo '<label class="mns-nadd__field"' . ( $male ? ' data-mns-nadd-male' . ( 'male' === $gender ? '' : ' hidden' ) : '' ) . '><span>' . esc_html( $text ) . ' <b aria-hidden="true">*</b></span>';
			echo '<input type="file" name="' . esc_attr( $kind ) . '" accept=".jpg,.jpeg,.png,.webp,.pdf"' . ( $male ? ( 'male' === $gender ? ' required' : '' ) : ' required' ) . ' /></label>';
		}
		echo '</div></section>';

		echo '<section class="mns-set-card"><h2 class="title">۴. برنامهٔ دسترسی</h2><p class="mns-set-card__lead">روزها و بازه‌هایی که پرستار سفارش می‌گیرد.</p>';
		echo '<table class="widefat mns-nadd__week"><thead><tr><th>روز</th>';
		foreach ( $open as $sid ) {
			echo '<th>' . esc_html( (string) ( $slots[ $sid ] ?? $sid ) ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( self::DAYS as $wd => $day ) {
			echo '<tr><th scope="row">' . esc_html( $day ) . '</th>';
			foreach ( $open as $sid ) {
				$on = in_array( $sid, array_map( 'strval', (array) ( $week[ $wd ] ?? array() ) ), true );
				echo '<td><label><input type="checkbox" name="week[' . (int) $wd . '][]" value="' . esc_attr( $sid ) . '"' . checked( $on, true, false ) . ' /><span class="screen-reader-text">' . esc_html( $day . ' ' . (string) ( $slots[ $sid ] ?? $sid ) ) . '</span></label></td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table><p><button type="button" class="button" data-mns-nadd-week="1">انتخاب همه</button> <button type="button" class="button" data-mns-nadd-week="0">پاک کردن</button></p></section>';

		$payload = MNS_Admin_Ui::locations_payload();
		echo '<section class="mns-set-card" data-mns-nadd-regions data-locations="' . esc_attr( (string) wp_json_encode( $payload ) ) . '"><h2 class="title">۵. مناطق قابل پوشش</h2>';
		echo '<p class="mns-set-card__lead">استان و شهر را انتخاب و «افزودن» را بزنید.</p>';
		echo '<input type="hidden" name="regions" value="' . esc_attr( $old( 'regions', '[]' ) ) . '" data-mns-nadd-value />';
		echo '<div class="mns-nadd__pick"><select data-mns-nadd-prov aria-label="استان"></select><select data-mns-nadd-city aria-label="شهر"></select><button type="button" class="button" data-mns-nadd-add>افزودن</button></div>';
		echo '<div class="mns-nadd__districts" data-mns-nadd-districts hidden></div><p class="mns-nadd__error" data-mns-nadd-error role="alert" hidden></p><ul class="mns-nadd__list" data-mns-nadd-list></ul></section>';

		echo '<section class="mns-set-card"><h2 class="title">۶. ثبت</h2>';
		echo '<p><label><input type="checkbox" name="accept_rules" value="1" required' . checked( '1', $old( 'accept_rules' ), false ) . ' /> پرستار <a href="' . esc_url( MNS_Pages::nurse_rules_url() ) . '" target="_blank" rel="noopener">قوانین و مقررات همکاری</a> را پذیرفته است.</label></p>';
		echo '<p class="description">با ثبت، حساب بدون مرحلهٔ بررسی فعال می‌شود، نقش پرستار می‌گیرد و پیامک برایش فرستاده می‌شود.</p>';
		echo '<p class="mns-form-actions">';
		submit_button( 'ثبت و فعال‌سازی پرستار', 'primary', 'submit', false, array( 'data-mns-confirm' => 'پرستار فعال شود و پیامک برایش برود؟' ) );
		echo '</p></section></form>';
	}

	/* ------------------------------------------------------------- saving */

	public static function handle(): void {
		if ( ! self::allowed() ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_NURSES, 'شما اجازهٔ این کار را ندارید.' );
		}
		check_admin_referer( self::NONCE );
		$uid  = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		$text = static function ( string $key ): string {
			return isset( $_POST[ $key ] ) ? trim( (string) preg_replace( '/\s+/u', ' ', sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
		};
		$data = array( 'by_admin' => 1 );
		foreach ( array( 'first_name', 'last_name', 'gender', 'national_id', 'license_no', 'qualification', 'experience', 'workplace', 'about' ) as $key ) {
			$data[ $key ] = $text( $key );
		}
		$data['accept_contract'] = empty( $_POST['accept_rules'] ) ? 0 : 1;

		$week = array();
		if ( isset( $_POST['week'] ) && is_array( $_POST['week'] ) ) {
			foreach ( wp_unslash( $_POST['week'] ) as $day => $list ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated by normalize_availability().
				$week[ (int) $day ] = array_map( 'sanitize_text_field', (array) $list );
			}
		}
		$week_json    = (string) wp_json_encode( (object) $week );
		$regions_json = isset( $_POST['regions'] ) ? (string) wp_unslash( $_POST['regions'] ) : '[]'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded and validated.
		$mobile       = preg_replace( '/\D+/', '', MNS_Format::to_latin_digits( $text( 'mobile' ) ) );

		$keep = array_merge(
			$data,
			array( 'week_json' => $week_json, 'regions' => $regions_json, 'mobile' => $mobile, 'accept_rules' => (string) $data['accept_contract'] )
		);
		$fail = static function ( string $message ) use ( $uid, $keep ): void {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_NURSES, $message . ' (فایل‌ها را دوباره انتخاب کنید.)', array( 'mns_add' => 1, 'user_id' => $uid ), $keep );
		};

		if ( ! $uid || ! get_userdata( $uid ) ) {
			$fail( 'حساب کاربری پیدا نشد.' );
		}
		if ( ! self::open_for( $uid ) ) {
			$fail( 'این حساب از قبل پروندهٔ پرستاری دارد.' );
		}
		try {
			foreach ( array( 'first_name' => 'نام را وارد کنید.', 'last_name' => 'نام خانوادگی را وارد کنید.' ) as $key => $message ) {
				if ( '' === $data[ $key ] ) {
					throw MNS_Error::validation( $message, $key );
				}
			}
			$has_phone = '' !== self::phone_of( $uid );
			if ( ! $has_phone && ! preg_match( '/^09\d{9}$/', (string) $mobile ) ) {
				throw MNS_Error::validation( 'شماره موبایل را درست وارد کنید (۱۱ رقم، با ۰۹).', 'mobile' );
			}
			if ( ! $data['accept_contract'] ) {
				throw MNS_Error::validation( 'پذیرش قوانین و مقررات همکاری الزامی است.', 'accept_rules' );
			}
			// The schedule and regions are checked first so a bad pick never leaves a half-saved file.
			$availability = MNS_Nurse_Applications::normalize_availability( $week_json, $regions_json );

			$files = array();
			foreach ( array_keys( self::DOCS ) as $kind ) {
				if ( ! empty( $_FILES[ $kind ] ) && is_array( $_FILES[ $kind ] ) && UPLOAD_ERR_NO_FILE !== (int) ( $_FILES[ $kind ]['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
					$files[ $kind ] = $_FILES[ $kind ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated in MNS_Files.
				}
			}
			if ( ! $has_phone ) {
				update_user_meta( $uid, 'mobile', $mobile );
				update_user_meta( $uid, 'billing_phone', $mobile );
			}

			MNS_Nurse_Applications::apply( $uid, $data, $files );
			MNS_Nurse_Applications::save_availability( $uid, $availability['week'], $availability['regions'] );
			update_user_meta( $uid, 'mns_nurse_rules_accepted_at', gmdate( 'Y-m-d H:i:s' ) );
			update_user_meta( $uid, 'mns_nurse_added_by', get_current_user_id() ); // the text message says «added», not «approved».
			MNS_Nurse_Applications::approve( $uid, get_current_user_id() );
			if ( class_exists( 'MNS_Audit', true ) ) {
				MNS_Audit::log( 'nurse_add', 'nurse', $uid, null, array( 'status' => 'approved', 'by_admin' => 1 ) );
			}
		} catch ( MNS_Error $e ) {
			$fail( $e->getMessage() );
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'admin_nurse_add_failed', array( 'err' => $e->getMessage() ) );
			$fail( 'ثبت پرستار انجام نشد.' );
		}
		MNS_Admin_Ui::redirect(
			MNS_Admin_Menu::SLUG_NURSES,
			MNS_Settings::get( 'sms_enabled' ) ? 'nurse_added' : 'nurse_added_nosms',
			array( 'mns_nurse' => $uid )
		);
	}
}
