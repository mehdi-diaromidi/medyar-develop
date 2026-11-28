<?php
/**
 * «افزودن پرستار»: the admin turns an existing site account into an active nurse by filling in the same
 * information the nurse would send with the application form. The nurse gets a text message.
 *
 * Opened from the nurses list (page=mns-nurses&mns_add=1): first pick the account (or start one from a mobile
 * number), then fill the form. Built for daily use: live search, checks while typing, quick picks, and saving
 * without leaving the page, so nothing typed or attached is lost when something is wrong.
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
		add_action( 'wp_ajax_mns_nadd_find', array( __CLASS__, 'ajax_find' ) );
		add_action( 'wp_ajax_mns_nadd_nid', array( __CLASS__, 'ajax_national_id' ) );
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

	/** A typed mobile as 09xxxxxxxxx, or '' when it is not one. */
	private static function mobile_of( string $raw ): string {
		$digits = (string) preg_replace( '/\D+/', '', MNS_Format::to_latin_digits( $raw ) );
		if ( preg_match( '/^(?:0098|98)(9\d{9})$/', $digits, $m ) || preg_match( '/^(9\d{9})$/', $digits, $m ) ) {
			$digits = '0' . $m[1];
		}
		return preg_match( '/^09\d{9}$/', $digits ) ? $digits : '';
	}

	/** The account that signs in with this mobile, or 0. */
	private static function account_by_mobile( string $mobile ): int {
		if ( class_exists( '\DrPlus\Utils\User' ) && is_callable( array( '\DrPlus\Utils\User', 'get_user_by_phone' ) ) ) {
			$uid = (int) \DrPlus\Utils\User::get_user_by_phone( $mobile );
			if ( $uid > 0 ) {
				return $uid;
			}
		}
		$user = get_user_by( 'login', 'mns_n_' . substr( $mobile, -10 ) );
		return $user ? (int) $user->ID : 0;
	}

	/** A plain site account for a nurse who has none yet. */
	private static function create_account( string $mobile, string $first, string $last ): int {
		$login = 'mns_n_' . substr( $mobile, -10 );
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

	/** Why this national ID cannot be used ('' when it can). */
	private static function national_id_problem( string $raw, int $user_id ): string {
		$error = MNS_Nurse_Applications::national_id_error( $raw );
		if ( '' !== $error ) {
			return $error;
		}
		global $wpdb;
		$nid   = (string) preg_replace( '/\D+/', '', MNS_Format::to_latin_digits( $raw ) );
		$owner = $wpdb->get_var( $wpdb->prepare( 'SELECT user_id FROM ' . MNS_DB::table( 'nurses' ) . ' WHERE national_id = %s AND user_id <> %d LIMIT 1', $nid, $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return null === $owner ? '' : 'این کد ملی برای پرستار دیگری ثبت شده است.';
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
			if ( $exact && ! in_array( $exact, array_map( static function ( $u ) { return (int) $u->ID; }, $users ), true ) ) {
				$user = get_userdata( $exact );
				if ( $user ) {
					array_unshift( $users, $user );
				}
			}
			foreach ( $users as $user ) {
				$uid    = (int) $user->ID;
				$open   = self::open_for( $uid );
				$rows[] = array(
					'name'  => (string) $user->display_name,
					'phone' => self::phone_of( $uid ),
					'login' => (string) $user->user_login,
					'open'  => $open,
					'url'   => $open ? self::url( array( 'user_id' => $uid ) ) : MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_NURSES, array( 'mns_nurse' => $uid ) ),
				);
			}
		}
		wp_send_json_success(
			array(
				'users' => $rows,
				// A mobile nobody has: the account can be started right from here.
				'new'   => $mobile && ! $rows ? array( 'mobile' => $mobile, 'url' => self::url( array( 'new' => $mobile ) ) ) : null,
			)
		);
	}

	public static function ajax_national_id(): void {
		if ( ! self::allowed() ) {
			wp_send_json_error( array( 'message' => 'دسترسی ندارید.' ) );
		}
		check_ajax_referer( self::NONCE, 'nonce' );
		$raw = isset( $_REQUEST['nid'] ) ? sanitize_text_field( wp_unslash( (string) $_REQUEST['nid'] ) ) : '';
		$uid = isset( $_REQUEST['user_id'] ) ? absint( $_REQUEST['user_id'] ) : 0;
		wp_send_json_success( array( 'problem' => self::national_id_problem( $raw, $uid ) ) );
	}

	/* ------------------------------------------------------------- screens */

	public static function render(): void {
		if ( ! self::allowed() ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_NURSES, 'شما اجازهٔ این کار را ندارید.' );
		}
		$user_id = isset( $_GET['user_id'] ) ? absint( $_GET['user_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$user    = $user_id ? get_userdata( $user_id ) : false;
		$new     = isset( $_GET['new'] ) ? self::mobile_of( sanitize_text_field( wp_unslash( (string) $_GET['new'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$added   = isset( $_GET['added'] ) ? absint( $_GET['added'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		MNS_Admin_Ui::header(
			'افزودن پرستار',
			array( array( 'label' => 'بازگشت به فهرست پرستاران', 'url' => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_NURSES ) ) )
		);
		echo '<div class="mns-nadd">';
		$last = $added ? get_userdata( $added ) : false;
		if ( $last ) {
			echo '<div class="notice notice-success inline"><p><strong>' . esc_html( (string) $last->display_name ) . '</strong> ثبت و فعال شد. <a href="' . esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_NURSES, array( 'mns_nurse' => $added ) ) ) . '">دیدن پرونده</a></p></div>';
		}
		if ( $user && self::open_for( $user_id ) ) {
			self::render_form( $user, '' );
		} elseif ( $new && ! self::account_by_mobile( $new ) ) {
			self::render_form( null, $new );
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
		echo '<section class="mns-set-card" data-mns-nadd-finder data-nonce="' . esc_attr( wp_create_nonce( self::NONCE ) ) . '"><h2 class="title">پرستار کیست؟</h2>';
		echo '<p class="mns-set-card__lead">موبایل یا نام را بنویسید. اگر حسابی با آن موبایل نباشد، همین‌جا ساخته می‌شود.</p>';
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="mns-nadd__search">';
		echo '<input type="hidden" name="page" value="' . esc_attr( MNS_Admin_Menu::SLUG_NURSES ) . '" /><input type="hidden" name="mns_add" value="1" />';
		echo '<label class="screen-reader-text" for="mns-nadd-find">موبایل، نام، ایمیل یا نام کاربری</label>';
		echo '<input type="search" id="mns-nadd-find" name="find" required autofocus autocomplete="off" value="' . esc_attr( $term ) . '" placeholder="۰۹۱۲… یا نام" data-mns-nadd-q /> ';
		submit_button( 'جستجو', 'secondary', '', false );
		echo '</form><div class="mns-nadd__results" aria-live="polite" data-mns-nadd-results>';
		if ( '' !== $term ) {
			$users  = self::find( $term );
			$mobile = self::mobile_of( $term );
			if ( ! $users ) {
				echo '<p class="mns-nadd__none">حسابی پیدا نشد.</p>';
				if ( $mobile ) {
					echo '<p><a class="button button-primary" href="' . esc_url( self::url( array( 'new' => $mobile ) ) ) . '">ساخت حساب با ' . esc_html( $mobile ) . ' و ادامه</a></p>';
				}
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
		echo '</div></section>';
	}

	private static function text_field( string $name, string $label, string $value, array $attrs = array() ): void {
		echo '<label class="mns-nadd__field" data-field="' . esc_attr( $name ) . '"><span>' . esc_html( $label ) . ' <b aria-hidden="true">*</b></span><input type="text" name="' . esc_attr( $name ) . '" required data-label="' . esc_attr( $label ) . '" value="' . esc_attr( $value ) . '"';
		foreach ( $attrs as $key => $val ) {
			echo ' ' . esc_attr( $key ) . '="' . esc_attr( (string) $val ) . '"';
		}
		echo ' /><small class="mns-nadd__msg" data-mns-nadd-msg hidden></small></label>';
	}

	/** @param array<string,string> $options Value => label. */
	private static function select_field( string $name, string $label, array $options, string $value ): void {
		echo '<label class="mns-nadd__field" data-field="' . esc_attr( $name ) . '"><span>' . esc_html( $label ) . ' <b aria-hidden="true">*</b></span><select name="' . esc_attr( $name ) . '" required data-label="' . esc_attr( $label ) . '"><option value="">انتخاب کنید</option>';
		foreach ( $options as $key => $text ) {
			echo '<option value="' . esc_attr( (string) $key ) . '"' . selected( $value, (string) $key, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select></label>';
	}

	private static function render_form( ?WP_User $user, string $new_mobile ): void {
		$uid    = $user ? (int) $user->ID : 0;
		$old    = static function ( string $key, string $fallback = '' ): string {
			return (string) MNS_Admin_Ui::old( $key, $fallback );
		};
		$phone  = $uid ? self::phone_of( $uid ) : $new_mobile;
		$gender = $old( 'gender' );
		$week   = json_decode( $old( 'week_json' ), true );
		$week   = is_array( $week ) ? $week : array();
		$slots  = MNS_Admin_Ui::slot_options();
		$open   = MNS_Nurse_Applications::open_slot_ids();
		$max    = (int) MNS_Settings::get( 'fil_doc_max' );

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" enctype="multipart/form-data" class="mns-nadd__form" data-mns-nadd data-nonce="' . esc_attr( wp_create_nonce( self::NONCE ) ) . '" data-max="' . esc_attr( (string) $max ) . '">';
		wp_nonce_field( self::NONCE );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		echo '<input type="hidden" name="user_id" value="' . esc_attr( (string) $uid ) . '" />';
		echo '<input type="hidden" name="new_mobile" value="' . esc_attr( $new_mobile ) . '" />';

		echo '<div class="mns-nadd__account' . ( $uid ? '' : ' is-new' ) . '"><span class="dashicons dashicons-' . ( $uid ? 'admin-users' : 'plus-alt' ) . '" aria-hidden="true"></span>';
		echo '<strong>' . esc_html( $user ? (string) $user->display_name : 'حساب تازه' ) . '</strong>';
		echo '<span dir="ltr">' . esc_html( $phone ?: ( $user ? (string) $user->user_login : '' ) ) . '</span>';
		if ( ! $uid ) {
			echo '<span class="mns-muted">با ثبت فرم، حساب ساخته می‌شود.</span>';
		}
		echo '<a href="' . esc_url( self::url() ) . '">انتخاب پرستار دیگر</a></div>';

		echo '<section class="mns-set-card"><h2 class="title">۱. اطلاعات پرستار</h2><div class="mns-nadd__grid">';
		if ( '' === $phone ) {
			self::text_field( 'mobile', 'شماره موبایل', $old( 'mobile' ), array( 'dir' => 'ltr', 'inputmode' => 'numeric', 'maxlength' => 14, 'placeholder' => '09…', 'data-digits' => 11 ) );
		}
		self::text_field( 'first_name', 'نام', $old( 'first_name', $user ? (string) $user->first_name : '' ), array( 'maxlength' => 60, 'autofocus' => 'autofocus' ) );
		self::text_field( 'last_name', 'نام خانوادگی', $old( 'last_name', $user ? (string) $user->last_name : '' ), array( 'maxlength' => 60 ) );
		echo '<fieldset class="mns-nadd__field" data-field="gender"><legend>جنسیت <b aria-hidden="true">*</b></legend><span class="mns-nadd__choices">';
		foreach ( array( 'female' => 'زن', 'male' => 'مرد' ) as $key => $text ) {
			echo '<label class="mns-radio-card"><input type="radio" name="gender" value="' . esc_attr( $key ) . '" required data-label="جنسیت"' . checked( $gender, $key, false ) . ' data-mns-nadd-gender /> ' . esc_html( $text ) . '</label>';
		}
		echo '</span></fieldset>';
		self::text_field( 'national_id', 'کد ملی', $old( 'national_id' ), array( 'dir' => 'ltr', 'inputmode' => 'numeric', 'maxlength' => 10, 'data-digits' => 10 ) );
		self::text_field( 'license_no', 'شماره نظام پرستاری', $old( 'license_no' ), array( 'dir' => 'ltr', 'inputmode' => 'numeric', 'maxlength' => 32, 'data-digits' => 32 ) );
		self::select_field( 'qualification', 'مدرک پرستاری', self::QUALIFICATIONS, $old( 'qualification' ) );
		self::select_field( 'experience', 'سابقهٔ کار', self::EXPERIENCE, $old( 'experience' ) );
		self::text_field( 'workplace', 'محل کار فعلی', $old( 'workplace' ), array( 'maxlength' => 120, 'list' => 'mns-nadd-workplaces' ) );
		echo '<datalist id="mns-nadd-workplaces">';
		global $wpdb;
		foreach ( (array) $wpdb->get_col( 'SELECT workplace FROM ' . MNS_DB::table( 'nurses' ) . " WHERE workplace <> '' GROUP BY workplace ORDER BY COUNT(*) DESC LIMIT 30" ) as $place ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			echo '<option value="' . esc_attr( (string) $place ) . '"></option>';
		}
		echo '</datalist></div><details class="mns-nadd__more"' . ( '' !== $old( 'about' ) ? ' open' : '' ) . '><summary>دربارهٔ پرستار (اختیاری)</summary><label class="screen-reader-text" for="mns-nadd-about">دربارهٔ پرستار</label><textarea id="mns-nadd-about" name="about" rows="3" maxlength="200" placeholder="تا ۲۰۰ نویسه">' . esc_textarea( $old( 'about' ) ) . '</textarea></details></section>';

		echo '<section class="mns-set-card"><h2 class="title">۲. مدارک</h2><p class="mns-set-card__lead">فایل را روی کادر بکشید یا انتخاب کنید. JPG، PNG، WEBP یا PDF</p><div class="mns-nadd__docs">';
		foreach ( self::DOCS as $kind => $text ) {
			$male = 'military_card' === $kind;
			echo '<label class="mns-nadd__doc" data-field="' . esc_attr( $kind ) . '" data-mns-nadd-doc' . ( $male ? ' data-mns-nadd-male' . ( 'male' === $gender ? '' : ' hidden' ) : '' ) . '>';
			echo '<span class="mns-nadd__thumb" aria-hidden="true"><span class="dashicons dashicons-upload"></span></span><span class="mns-nadd__doc-text"><strong>' . esc_html( $text ) . ' <b aria-hidden="true">*</b></strong><small data-mns-nadd-file>انتخاب نشده</small></span>';
			echo '<input type="file" name="' . esc_attr( $kind ) . '" data-label="' . esc_attr( $text ) . '" accept=".jpg,.jpeg,.png,.webp,.pdf"' . ( $male ? ( 'male' === $gender ? ' required' : '' ) : ' required' ) . ' /></label>';
		}
		echo '</div></section>';

		echo '<section class="mns-set-card" data-field="week"><h2 class="title">۳. برنامهٔ دسترسی</h2><p class="mns-set-card__lead">با زدن نام روز یا ساعت، همهٔ آن ردیف یا ستون انتخاب می‌شود.</p>';
		echo '<p class="mns-nadd__quick"><button type="button" class="button" data-mns-nadd-week="day">هر روز، ۸ تا ۲۰</button><button type="button" class="button" data-mns-nadd-week="work">شنبه تا چهارشنبه، ۸ تا ۱۶</button><button type="button" class="button" data-mns-nadd-week="all">همه</button><button type="button" class="button" data-mns-nadd-week="none">پاک کردن</button></p>';
		echo '<div class="mns-fin-scroll"><table class="widefat mns-nadd__week"><thead><tr><th>روز</th>';
		foreach ( $open as $sid ) {
			echo '<th><button type="button" class="button-link" data-mns-nadd-col="' . esc_attr( $sid ) . '">' . esc_html( (string) ( $slots[ $sid ] ?? $sid ) ) . '</button></th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( self::DAYS as $wd => $day ) {
			echo '<tr><th scope="row"><button type="button" class="button-link" data-mns-nadd-row="' . (int) $wd . '">' . esc_html( $day ) . '</button></th>';
			foreach ( $open as $sid ) {
				$on = in_array( $sid, array_map( 'strval', (array) ( $week[ $wd ] ?? array() ) ), true );
				echo '<td><label><input type="checkbox" name="week[' . (int) $wd . '][]" value="' . esc_attr( $sid ) . '" data-day="' . (int) $wd . '"' . checked( $on, true, false ) . ' /><span class="screen-reader-text">' . esc_html( $day . ' ' . (string) ( $slots[ $sid ] ?? $sid ) ) . '</span></label></td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div></section>';

		$payload = MNS_Admin_Ui::locations_payload();
		echo '<section class="mns-set-card" data-field="regions" data-mns-nadd-regions data-locations="' . esc_attr( (string) wp_json_encode( $payload ) ) . '"><h2 class="title">۴. مناطق قابل پوشش</h2>';
		echo '<p class="mns-set-card__lead">شهر را انتخاب کنید؛ اگر منطقه دارد، مناطق را بزنید. هر تغییر خودش اضافه می‌شود.</p>';
		echo '<input type="hidden" name="regions" value="' . esc_attr( $old( 'regions', '[]' ) ) . '" data-mns-nadd-value />';
		echo '<div class="mns-nadd__pick"><select data-mns-nadd-prov aria-label="استان"></select><select data-mns-nadd-city aria-label="شهر"></select><button type="button" class="button" data-mns-nadd-add>افزودن شهر</button></div>';
		echo '<div class="mns-nadd__districts" data-mns-nadd-districts hidden></div><ul class="mns-nadd__list" data-mns-nadd-list></ul>';
		echo '<p><button type="button" class="button" data-mns-nadd-reuse hidden>برنامه و مناطق مثل پرستار قبلی</button></p></section>';

		echo '<div class="mns-nadd__bar"><div class="mns-nadd__status"><p class="mns-nadd__error" role="alert" data-mns-nadd-error hidden></p><p class="mns-nadd__left" data-mns-nadd-left></p>';
		echo '<label data-field="accept_rules"><input type="checkbox" name="accept_rules" value="1" required data-label="پذیرش قوانین"' . checked( '1', $old( 'accept_rules' ), false ) . ' /> پرستار <a href="' . esc_url( MNS_Pages::nurse_rules_url() ) . '" target="_blank" rel="noopener">قوانین و مقررات همکاری</a> را پذیرفته است.</label></div>';
		echo '<div class="mns-nadd__go"><button type="submit" class="button button-primary button-hero" name="then" value="profile">ثبت، فعال‌سازی و ارسال پیامک</button>';
		echo '<button type="submit" class="button button-hero" name="then" value="next">ثبت و افزودن پرستار بعدی</button></div></div></form>';
	}

	/* ------------------------------------------------------------- saving */

	/**
	 * A refusal: the script gets the words and the field (status 200, the host replaces 4xx answers with its own
	 * page); without a script the form comes back with what was typed.
	 *
	 * @param array<string,string> $args Query of the form.
	 * @param array<string,mixed>  $keep Typed values.
	 */
	private static function refuse( string $message, string $field, array $args, array $keep ): void {
		if ( MNS_Admin_Ui::is_ajax_form() ) {
			wp_send_json( array( 'success' => false, 'data' => array( 'message' => MNS_Format::digits( $message ), 'field' => $field ) ) );
		}
		MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_NURSES, $message . ' (فایل‌ها را دوباره انتخاب کنید.)', $args, $keep );
	}

	public static function handle(): void {
		if ( ! self::allowed() ) {
			self::refuse( 'شما اجازهٔ این کار را ندارید.', '', array(), array() );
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
		$data['license_no']      = MNS_Format::to_latin_digits( $data['license_no'] );
		$data['accept_contract'] = empty( $_POST['accept_rules'] ) ? 0 : 1;
		$new_mobile              = self::mobile_of( $text( 'new_mobile' ) );

		$week = array();
		if ( isset( $_POST['week'] ) && is_array( $_POST['week'] ) ) {
			foreach ( wp_unslash( $_POST['week'] ) as $day => $list ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated by normalize_availability().
				$week[ (int) $day ] = array_map( 'sanitize_text_field', (array) $list );
			}
		}
		$week_json    = (string) wp_json_encode( (object) $week );
		$regions_json = isset( $_POST['regions'] ) ? (string) wp_unslash( $_POST['regions'] ) : '[]'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded and validated.
		$mobile       = self::mobile_of( $text( 'mobile' ) );

		$keep = array_merge(
			$data,
			array( 'week_json' => $week_json, 'regions' => $regions_json, 'mobile' => $mobile, 'accept_rules' => (string) $data['accept_contract'] )
		);
		$args = array_filter( array( 'mns_add' => 1, 'user_id' => $uid, 'new' => $new_mobile ) );
		$fail = static function ( string $message, string $field = '' ) use ( $args, $keep ): void {
			self::refuse( $message, $field, $args, $keep );
		};

		if ( ! $uid && $new_mobile ) {
			$uid = self::account_by_mobile( $new_mobile );
		}
		if ( $uid && ! get_userdata( $uid ) ) {
			$fail( 'حساب کاربری پیدا نشد.' );
		}
		if ( ! $uid && ! $new_mobile ) {
			$fail( 'اول پرستار را انتخاب کنید.' );
		}
		if ( $uid && ! self::open_for( $uid ) ) {
			$fail( 'این حساب از قبل پروندهٔ پرستاری دارد.' );
		}
		try {
			// Everything is checked before an account or a file is created.
			foreach ( array( 'first_name' => 'نام را وارد کنید.', 'last_name' => 'نام خانوادگی را وارد کنید.' ) as $key => $message ) {
				if ( '' === $data[ $key ] ) {
					throw MNS_Error::validation( $message, $key );
				}
			}
			if ( ! in_array( $data['gender'], array( 'female', 'male' ), true ) ) {
				throw MNS_Error::validation( 'جنسیت را انتخاب کنید.', 'gender' );
			}
			$has_phone = $uid && '' !== self::phone_of( $uid );
			if ( ! $has_phone && ! $new_mobile && ! $mobile ) {
				throw MNS_Error::validation( 'شماره موبایل را درست وارد کنید (۱۱ رقم، با ۰۹).', 'mobile' );
			}
			$problem = self::national_id_problem( $data['national_id'], $uid );
			if ( '' !== $problem ) {
				throw MNS_Error::validation( $problem, 'national_id' );
			}
			foreach ( array( 'license_no' => 'شماره نظام پرستاری', 'qualification' => 'مدرک پرستاری', 'experience' => 'سابقهٔ کار', 'workplace' => 'محل کار' ) as $key => $label ) {
				if ( '' === $data[ $key ] ) {
					throw MNS_Error::validation( $label . ' را کامل کنید.', $key );
				}
			}
			$files = array();
			foreach ( self::DOCS as $kind => $label ) {
				if ( ! empty( $_FILES[ $kind ] ) && is_array( $_FILES[ $kind ] ) && UPLOAD_ERR_NO_FILE !== (int) ( $_FILES[ $kind ]['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
					$files[ $kind ] = $_FILES[ $kind ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated in MNS_Files.
				} elseif ( 'military_card' !== $kind || 'male' === $data['gender'] ) {
					throw MNS_Error::validation( 'فایل «' . $label . '» را انتخاب کنید.', $kind );
				}
			}
			// The schedule and regions are checked first so a bad pick never leaves a half-saved file.
			$availability = MNS_Nurse_Applications::normalize_availability( $week_json, $regions_json );
			if ( ! $data['accept_contract'] ) {
				throw MNS_Error::validation( 'پذیرش قوانین و مقررات همکاری الزامی است.', 'accept_rules' );
			}

			if ( ! $uid ) {
				$uid = self::create_account( $new_mobile, $data['first_name'], $data['last_name'] );
			} elseif ( ! $has_phone ) {
				$number = $mobile ? $mobile : $new_mobile;
				update_user_meta( $uid, 'mobile', $number );
				update_user_meta( $uid, 'billing_phone', $number );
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
			$fail( $e->getMessage(), (string) $e->field() );
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'admin_nurse_add_failed', array( 'err' => $e->getMessage() ) );
			$fail( 'ثبت پرستار انجام نشد.' );
		}
		$notice = MNS_Settings::get( 'sms_enabled' ) ? 'nurse_added' : 'nurse_added_nosms';
		$next   = 'next' === $text( 'then' );
		if ( MNS_Admin_Ui::is_ajax_form() ) {
			wp_send_json_success(
				array( 'next' => $next ? self::url( array( 'added' => $uid, 'mns_notice' => $notice ) ) : MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_NURSES, array( 'mns_nurse' => $uid, 'mns_notice' => $notice ) ) )
			);
		}
		if ( $next ) {
			MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_NURSES, $notice, array( 'mns_add' => 1, 'added' => $uid ) );
		}
		MNS_Admin_Ui::redirect(
			MNS_Admin_Menu::SLUG_NURSES,
			MNS_Settings::get( 'sms_enabled' ) ? 'nurse_added' : 'nurse_added_nosms',
			array( 'mns_nurse' => $uid )
		);
	}
}
