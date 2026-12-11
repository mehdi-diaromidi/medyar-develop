<?php
/**
 * Phone order admin — patient-wizard parity for operators (T-H.5).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Admin_Manual {

	public static function boot(): void {
		add_action( 'admin_post_mns_manual_order', array( __CLASS__, 'handle' ) );
	}

	public static function render(): void {
		if ( ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_MANUAL ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_DASHBOARD, 'دسترسی ندارید.' );
		}

		MNS_Services_Seed::ensure_slice1();
		$categories = MNS_Services::categories();
		$horizon    = (int) MNS_Settings::get( 'order_horizon' );
		if ( $horizon < 1 ) {
			$horizon = 30;
		}
		$date_opts = self::date_options( $horizon );
		$slots     = MNS_Admin_Ui::slot_options();
		$lookup_m  = isset( $_GET['lookup_mobile'] ) ? self::normalize_mobile( wp_unslash( (string) $_GET['lookup_mobile'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $lookup_m ) {
			$lookup_m = self::normalize_mobile( (string) MNS_Admin_Ui::old( 'mobile', '' ) );
		}
		$account = ( strlen( $lookup_m ) >= 10 ) ? self::lookup_account( $lookup_m ) : null;

		$sel_cat     = (string) MNS_Admin_Ui::old( 'category', ! empty( $categories[0]['slug'] ) ? (string) $categories[0]['slug'] : '' );
		$payload     = MNS_Admin_Ui::locations_payload();
		$default_prov = 'THR';
		$cats_json   = wp_json_encode( $categories );
		$slots_json  = wp_json_encode( array_values( array_map(
			static function ( $id, $lab ) {
				return array( 'id' => $id, 'label' => $lab );
			},
			array_keys( $slots ),
			array_values( $slots )
		) ) );

		MNS_Admin_Ui::header(
			'سفارش تلفنی',
			array(
				array( 'label' => 'سفارش‌ها', 'url' => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR ) ),
				array( 'label' => 'تخصیص', 'url' => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_ASSIGN ) ),
			)
		);
		?>
		<?php MNS_Admin_Ui::lead( 'سفارشی را که پشتیبانی تلفنی گرفته ثبت کنید. اول موبایل را جستجو کنید تا حساب و نشانی‌های قبلی پیدا شود.' ); ?>

		<div class="mns-mo">
			<section class="mns-set-card mns-mo__lookup">
				<h2 class="title">۱. حساب مشتری</h2>
				<p class="mns-set-card__lead">موبایل را جستجو کنید تا حساب، بیماران و نشانی‌های قبلی پیدا شود.</p>
				<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="mns-mo__search">
					<input type="hidden" name="page" value="<?php echo esc_attr( MNS_Admin_Menu::SLUG_MANUAL ); ?>" />
					<label for="lookup_mobile" class="screen-reader-text">موبایل</label>
					<input type="tel" class="regular-text" dir="ltr" name="lookup_mobile" id="lookup_mobile" value="<?php echo esc_attr( $lookup_m ); ?>" placeholder="0912…" autocomplete="tel" required />
					<?php submit_button( 'جستجوی حساب', 'secondary', 'submit', false ); ?>
				</form>
				<?php if ( $account ) : ?>
					<div class="mns-mo-account is-found">
						<p class="mns-mo-account__head"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><strong><?php echo esc_html( $account['name'] ); ?></strong><span class="mns-muted" dir="ltr"><?php echo esc_html( MNS_Admin_Ui::phone( $lookup_m ) ); ?></span></p>
						<?php if ( ! empty( $account['patients'] ) ) : ?>
							<?php
							$names = array();
							foreach ( $account['patients'] as $p ) {
								$names[] = (string) $p['name'] . ( 'self' === (string) $p['kind'] ? ' (خودم)' : '' );
							}
							?>
							<p class="mns-mo-account__line"><span class="mns-muted">بیماران ثبت‌شده:</span> <?php echo esc_html( implode( '، ', $names ) ); ?></p>
						<?php endif; ?>
						<?php if ( ! empty( $account['addresses'] ) ) : ?>
							<p class="mns-mo-account__line mns-muted">نشانی‌های اخیر (با انتخاب هر کدام، فرم پایین پر می‌شود):</p>
							<ul class="mns-mo-addresses">
								<?php foreach ( $account['addresses'] as $adr ) : ?>
									<li>
										<button type="button" class="mns-addr-pick" data-prov="<?php echo esc_attr( (string) $adr['prov'] ); ?>" data-city="<?php echo esc_attr( (string) $adr['city_id'] ); ?>" data-district="<?php echo esc_attr( (string) $adr['district_no'] ); ?>" data-address="<?php echo esc_attr( (string) $adr['address'] ); ?>">
											<strong><?php echo esc_html( MNS_Admin_Ui::area_label( (string) $adr['prov'], (int) $adr['city_id'], (int) $adr['district_no'] ) ); ?></strong>
											<span><?php echo esc_html( mb_substr( (string) $adr['address'], 0, 60 ) ); ?></span>
										</button>
									</li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
					</div>
				<?php elseif ( strlen( $lookup_m ) >= 10 ) : ?>
					<div class="mns-mo-account is-new">
						<p class="mns-mo-account__head"><span class="dashicons dashicons-info" aria-hidden="true"></span><span>حسابی با این موبایل نیست؛ نام مشتری را پایین بنویسید تا حساب ساخته شود.</span></p>
					</div>
				<?php endif; ?>
			</section>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mns-manual-order mns-set" data-mns-manual-order data-mns-categories="<?php echo esc_attr( is_string( $cats_json ) ? $cats_json : '[]' ); ?>" data-mns-rest="<?php echo esc_url( rest_url( 'mns/v1' ) ); ?>" data-mns-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>">
				<?php wp_nonce_field( 'mns_manual_order' ); ?>
				<input type="hidden" name="action" value="mns_manual_order" />

				<div class="mns-set__main">
					<section class="mns-set-card">
						<h2 class="title">۲. بیمار</h2>
						<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="mobile">موبایل بیمار</label></th>
							<td>
								<input type="tel" class="regular-text" dir="ltr" name="mobile" id="mobile" required placeholder="0912…" value="<?php echo esc_attr( $lookup_m ); ?>" autocomplete="tel" />
							</td>
						</tr>
						<?php if ( ! $account ) : ?>
						<tr data-mns-new-account>
							<th scope="row"><label for="account_name">نام مشتری</label></th>
							<td>
								<input type="text" class="regular-text" name="account_name" id="account_name" value="<?php echo esc_attr( (string) MNS_Admin_Ui::old( 'account_name', '' ) ); ?>" placeholder="نام و نام خانوادگی" />
								<p class="description">برای ساخت حساب جدید الزامی است.</p>
							</td>
						</tr>
						<?php endif; ?>
						<?php if ( $account && count( $account['patients'] ) > 1 ) : ?>
						<tr>
							<th scope="row">بیمار</th>
							<td>
								<fieldset class="mns-manual-patient-pick">
									<?php
									$sel_pat = (int) MNS_Admin_Ui::old( 'patient_id', (int) $account['patients'][0]['id'] );
									foreach ( $account['patients'] as $p ) :
										$pid = (int) $p['id'];
										?>
										<label class="mns-radio-card">
											<input type="radio" name="patient_id" value="<?php echo esc_attr( (string) $pid ); ?>" <?php checked( $sel_pat, $pid ); ?> />
											<span><?php echo esc_html( (string) $p['name'] ); ?></span>
										</label>
									<?php endforeach; ?>
								</fieldset>
							</td>
						</tr>
						<?php elseif ( $account ) : ?>
							<input type="hidden" name="patient_id" value="<?php echo esc_attr( (string) (int) $account['patients'][0]['id'] ); ?>" />
						<?php endif; ?>
						</table>
					</section>

					<section class="mns-set-card">
						<h2 class="title">۳. خدمت</h2>
						<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="mns-cat">دسته‌ی خدمت</label></th>
							<td>
								<select name="category" id="mns-cat" data-mns-category>
									<?php foreach ( $categories as $cat ) : ?>
										<option value="<?php echo esc_attr( (string) $cat['slug'] ); ?>" <?php selected( $sel_cat, (string) $cat['slug'] ); ?> data-manual="<?php echo ! empty( $cat['manual_assign'] ) ? '1' : '0'; ?>">
											<?php echo esc_html( (string) $cat['label'] ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row">زیرخدمت‌ها</th>
							<td>
								<div data-mns-primary-svcs class="mns-manual-svc-list"></div>
								<div class="mns-manual-extras-wrap" data-mns-extras-wrap hidden>
									<label for="mns-extra-search" class="mns-label">جستجوی خدمات اضافه</label>
									<input type="search" id="mns-extra-search" class="regular-text" data-mns-extra-search placeholder="نام خدمت…" autocomplete="off" />
									<div data-mns-extra-groups class="mns-manual-extra-groups"></div>
								</div>
								<p class="description mns-manual-manual-note" data-mns-manual-assign-note hidden>این خدمت با هماهنگی پشتیبانی تخصیص می‌یابد — بررسی در دسترس بودن پرستار در ثبت اعمال نمی‌شود.</p>
							</td>
						</tr>
						<tr data-mns-rx-row hidden>
							<th scope="row">نسخه</th>
							<td>
								<label>
									<input type="checkbox" name="rx_later" value="1" <?php checked( (bool) MNS_Admin_Ui::old( 'rx_later', '' ) ); ?> data-mns-rx-later />
									نسخه بعداً ارسال می‌شود
								</label>
							</td>
						</tr>
						<tr data-mns-shift-row hidden>
							<th scope="row"><label for="shift_note">مدت / شیفت</label></th>
							<td>
								<textarea class="large-text" name="shift_note" id="shift_note" rows="2" maxlength="500"><?php echo esc_textarea( (string) MNS_Admin_Ui::old( 'shift_note', '' ) ); ?></textarea>
							</td>
						</tr>
						</table>
					</section>

					<section class="mns-set-card">
						<h2 class="title">۴. نشانی</h2>
						<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="mns-prov">استان / شهر</label></th>
							<td class="mns-filters" data-mns-locations>
								<select name="prov" id="mns-prov" data-mns-prov>
									<?php foreach ( $payload['provinces'] as $p ) : ?>
										<option value="<?php echo esc_attr( (string) $p['code'] ); ?>" <?php selected( (string) MNS_Admin_Ui::old( 'prov', $default_prov ), (string) $p['code'] ); ?>><?php echo esc_html( (string) $p['name'] ); ?></option>
									<?php endforeach; ?>
								</select>
								<select name="city_id" id="mns-city" data-mns-city></select>
								<input type="hidden" name="district" id="mns-dist-hidden" value="<?php echo esc_attr( (string) MNS_Admin_Ui::old( 'district', '0' ) ); ?>" data-mns-dist-value />
								<div class="mns-manual-dist-select" data-mns-dist-select-wrap>
									<select id="mns-dist" data-mns-dist></select>
								</div>
								<div class="mns-manual-dist-cards" data-mns-dist-cards hidden></div>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="address">نشانی کامل</label></th>
							<td>
								<textarea class="large-text" name="address" id="address" rows="2" required placeholder="خیابان، کوچه، پلاک، واحد"><?php echo esc_textarea( (string) MNS_Admin_Ui::old( 'address', '' ) ); ?></textarea>
							</td>
						</tr>
						</table>
					</section>

					<section class="mns-set-card">
						<h2 class="title">۵. زمان و پرستار</h2>
						<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="date">تاریخ خدمت</label></th>
							<td>
								<?php
								$day_map = array(); // Jalali (latin digits) => the date the form sends.
								foreach ( $date_opts as $d ) {
									$day_map[ MNS_Format::to_latin_digits( MNS_Admin_Ui::jalali_ymd_input( (string) $d['id'] ) ) ] = (string) $d['id'];
								}
								$sel_day = (string) MNS_Admin_Ui::old( 'date', MNS_Time::today_tehran() );
								$day_min = (string) array_key_first( $day_map );
								$day_max = (string) array_key_last( $day_map );
								?>
								<input type="text" id="date" class="mns-date-input" dir="ltr" autocomplete="off" value="<?php echo esc_attr( MNS_Admin_Ui::jalali_ymd_input( $sel_day ) ); ?>" data-mns-date-text data-min="<?php echo esc_attr( $day_min ); ?>" data-max="<?php echo esc_attr( $day_max ); ?>" data-days="<?php echo esc_attr( (string) wp_json_encode( $day_map ) ); ?>" />
								<input type="hidden" name="date" value="<?php echo esc_attr( $sel_day ); ?>" data-mns-date />
								<p class="description" data-mns-date-msg role="alert"></p>
							</td>
						</tr>
						<tr>
							<th scope="row">بازه‌ی زمانی</th>
							<td>
								<div class="mns-manual-slots" data-mns-slots data-slots="<?php echo esc_attr( is_string( $slots_json ) ? $slots_json : '[]' ); ?>">
									<?php
									$old_slot = (string) MNS_Admin_Ui::old( 'slot', '8-12' );
									foreach ( $slots as $sid => $slab ) :
										?>
										<label class="mns-slot-pill">
											<input type="radio" name="slot" value="<?php echo esc_attr( $sid ); ?>" <?php checked( $old_slot, $sid ); ?> data-mns-slot />
											<span class="mns-slot-pill__dot" data-mns-slot-dot aria-hidden="true"></span>
											<span><?php echo esc_html( $slab ); ?></span>
										</label>
										<?php
									endforeach;
									?>
								</div>
								<p class="mns-mo-check"><button type="button" class="button button-secondary" data-mns-a13-btn><span class="dashicons dashicons-update" aria-hidden="true"></span><span data-mns-a13-label>بررسی بازه‌ها</span></button></p>
								<p class="mns-mo-legend" aria-label="راهنمای رنگ‌ها"><span><i class="is-green"></i>پرستار هست</span><span><i class="is-yellow"></i>ظرفیت محدود</span><span><i class="is-red"></i>پرستار نیست</span></p>
								<p class="description" data-mns-a13-msg aria-live="polite"></p>
								<p class="mns-manual-force" data-mns-force-wrap hidden>
									<label>
										<input type="checkbox" name="force_avail" value="1" <?php checked( (bool) MNS_Admin_Ui::old( 'force_avail', '' ) ); ?> data-mns-force />
										<strong>اجبار ثبت</strong> — با وجود وضعیت قرمز/زرد، سفارش ثبت شود.
									</label>
								</p>
							</td>
						</tr>

						<tr>
							<th scope="row">ترجیح جنسیت پرستار</th>
							<td>
								<fieldset class="mns-gender-cards" data-mns-gender>
									<?php
									$og = (string) MNS_Admin_Ui::old( 'gender', 'female' );
									foreach ( array( 'female' => 'زن', 'male' => 'مرد' ) as $gk => $gl ) :
										?>
										<label class="mns-radio-card">
											<input type="radio" name="gender" value="<?php echo esc_attr( $gk ); ?>" <?php checked( $og, $gk ); ?> />
											<span><?php echo esc_html( $gl ); ?></span>
										</label>
									<?php endforeach; ?>
								</fieldset>
							</td>
						</tr>
						<tr>
							<th scope="row">پرستار (اختیاری)</th>
							<td>
								<?php self::render_nurse_picker( 'nurse_id', (int) MNS_Admin_Ui::old( 'nurse_id', '0' ) ); ?>
								<p class="description">خالی = صف تخصیص.</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="notes">یادداشت اپراتور</label></th>
							<td>
								<textarea class="large-text" name="notes" id="notes" rows="2" placeholder="توضیح کوتاه برای پشتیبانی"><?php echo esc_textarea( (string) MNS_Admin_Ui::old( 'notes', '' ) ); ?></textarea>
							</td>
						</tr>
						</table>
					</section>
				</div>

				<aside class="mns-set__side mns-mo__side">
					<div class="postbox">
						<div class="postbox-header"><h2>خلاصه‌ی سفارش</h2></div>
						<div class="inside">
							<dl class="mns-mo-sum">
								<div><dt>خدمت‌ها</dt><dd data-mns-sum="services">—</dd></div>
								<div><dt>نشانی</dt><dd data-mns-sum="area">—</dd></div>
								<div><dt>زمان</dt><dd data-mns-sum="when">—</dd></div>
							</dl>
							<p class="mns-mo-total"><span>بازه‌ی قیمت</span><strong data-mns-price-range>—</strong></p>
							<button type="submit" class="button button-primary button-large">ثبت سفارش تلفنی</button>
							<p class="description">اگر پرستار انتخاب نکنید، سفارش به <a href="<?php echo esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_ASSIGN ) ); ?>">صف تخصیص</a> می‌رود. وقتی نقطه‌ی بازه قرمز است، فقط با «اجبار ثبت» یا انتخاب پرستار ثبت می‌شود.</p>
						</div>
					</div>
				</aside>
			</form>
		</div>
		<?php
		MNS_Admin_Ui::footer();
	}

	public static function handle(): void {
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( MNS_Roles::CAP_MANAGE ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_MANUAL, __( 'دسترسی ندارید.', 'medyar-nursing-services' ) );
		}
		check_admin_referer( 'mns_manual_order' );
		try {
			$mobile = isset( $_POST['mobile'] ) ? self::normalize_mobile( wp_unslash( (string) $_POST['mobile'] ) ) : '';
			if ( strlen( $mobile ) < 10 || ! preg_match( '/^09\d{9}$/', $mobile ) ) {
				throw MNS_Error::validation( 'موبایل نامعتبر است.', 'mobile' );
			}

			$existing = self::lookup_account( $mobile );
			$is_new   = ! $existing;
			$user_id  = MNS_Admin_Orders::find_or_create_account_public( $mobile );

			if ( $is_new ) {
				$acc_name = isset( $_POST['account_name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['account_name'] ) ) : '';
				if ( '' === trim( $acc_name ) ) {
					throw MNS_Error::validation( 'نام مشتری برای حساب جدید الزامی است.', 'account_name' );
				}
				wp_update_user(
					array(
						'ID'           => $user_id,
						'display_name' => $acc_name,
						'first_name'   => $acc_name,
					)
				);
			}

			$patient_id = isset( $_POST['patient_id'] ) ? (int) $_POST['patient_id'] : 0;
			if ( $patient_id <= 0 ) {
				$patient = MNS_Patients::ensure_self( $user_id );
				$patient_id = (int) $patient['id'];
			} else {
				MNS_Patients::get_owned( $patient_id, $user_id );
			}

			MNS_Services_Seed::ensure_slice1();

			$primary = isset( $_POST['primary_services'] ) && is_array( $_POST['primary_services'] ) ? array_map( 'absint', wp_unslash( $_POST['primary_services'] ) ) : array();
			$primary = array_values( array_filter( $primary ) );
			if ( ! $primary ) {
				throw MNS_Error::validation( 'حداقل یک زیرخدمت را انتخاب کنید.', 'primary_services' );
			}
			$extras = isset( $_POST['extra_services'] ) && is_array( $_POST['extra_services'] ) ? array_map( 'absint', wp_unslash( $_POST['extra_services'] ) ) : array();
			$extras = array_values( array_filter( $extras ) );

			$items = array();
			foreach ( $primary as $sid ) {
				$items[] = array( 'service_id' => $sid, 'is_extra' => 0 );
			}
			foreach ( $extras as $sid ) {
				$items[] = array( 'service_id' => $sid, 'is_extra' => 1 );
			}

			$pack = MNS_Order_Items::validate_items( $items );
			$manual_assign = ! empty( $pack['manual_assign'] );

			$prov     = isset( $_POST['prov'] ) ? strtoupper( sanitize_text_field( wp_unslash( (string) $_POST['prov'] ) ) ) : 'THR';
			$city_id  = isset( $_POST['city_id'] ) ? (int) $_POST['city_id'] : 0;
			$district = isset( $_POST['district'] ) ? (int) $_POST['district'] : 0;
			$address  = isset( $_POST['address'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['address'] ) ) : '';
			$date     = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['date'] ) ) : '';
			$slot     = isset( $_POST['slot'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['slot'] ) ) : '';
			$gender   = isset( $_POST['gender'] ) ? sanitize_key( wp_unslash( (string) $_POST['gender'] ) ) : '';
			$notes    = isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['notes'] ) ) : '';
			$shift    = isset( $_POST['shift_note'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['shift_note'] ) ) : '';
			$force    = ! empty( $_POST['force_avail'] );
			$nurse_id = isset( $_POST['nurse_id'] ) ? (int) $_POST['nurse_id'] : 0;

			$essentials = array();
			if ( ! empty( $_POST['rx_later'] ) ) {
				$essentials['rx_later'] = '1';
			}

			$service_ids = array();
			foreach ( $pack['rows'] as $r ) {
				$service_ids[] = (int) $r['service']['id'];
			}
			$scope = array(
				'service_id'    => (int) $pack['primary']['id'],
				'service_ids'   => $service_ids,
				'province_code' => $prov,
				'city_id'       => $city_id,
				'district_no'   => $district,
				'service_date'  => $date,
				'slot_id'       => $slot,
				'gender_pref'   => $gender,
			);

			$admin_force = false;
			if ( ! $manual_assign ) {
				$check = MNS_Availability::check( $scope );
				if ( 'green' !== $check['state'] ) {
					if ( ! $force ) {
						$msg = isset( $check['message'] ) ? (string) $check['message'] : 'برای این زمان پرستار موجود نیست.';
						throw MNS_Error::conflict( 'ERR_NO_NURSE', $msg );
					}
					$admin_force = true;
				}
			}

			$params = array(
				'patient_id'        => $patient_id,
				'items'             => $items,
				'prov'              => $prov,
				'city_id'           => $city_id,
				'district'          => $district,
				'address'           => $address,
				'contact_phone'     => $mobile,
				'date'              => $date,
				'slot'              => $slot,
				'gender'            => $gender,
				'notes'             => $notes,
				'essentials'        => $essentials,
				'shift_note'        => $shift,
				'source'            => 'phone',
				'actor_user_id'     => get_current_user_id(),
				'actor_role'        => 'admin',
				'admin_force_avail' => $admin_force,
			);

			$result   = MNS_Orders::create_from_request( $user_id, $params );
			$order_id = (int) ( $result['order']['id'] ?? 0 );
			if ( $order_id <= 0 && ! empty( $result['order']['code'] ) ) {
				global $wpdb;
				$order_id = (int) $wpdb->get_var(
					$wpdb->prepare(
						'SELECT id FROM ' . MNS_DB::table( 'orders' ) . ' WHERE code = %s LIMIT 1', // phpcs:ignore WordPress.DB.PreparedSQL
						(string) $result['order']['code']
					)
				);
			}

			if ( $nurse_id > 0 && $order_id > 0 ) {
				MNS_Assignment::admin_set_nurse( $order_id, $nurse_id, get_current_user_id(), true );
			}
			if ( class_exists( 'MNS_Audit', true ) && $order_id > 0 ) {
				MNS_Audit::log(
					'create',
					'order',
					$order_id,
					null,
					array(
						'source' => 'phone',
						'code'   => $result['order']['code'] ?? '',
						'force'  => $admin_force,
					)
				);
			}

			MNS_Admin_Ui::redirect(
				MNS_Admin_Menu::SLUG_MONITOR,
				'created',
				array(
					'action' => 'view',
					'id'     => $order_id,
				)
			);
		} catch ( MNS_Error $e ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_MANUAL, $e->getMessage(), array(), wp_unslash( $_POST ) );
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'admin_manual_order: ' . $e->getMessage() );
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_MANUAL, __( 'خطای داخلی.', 'medyar-nursing-services' ), array(), wp_unslash( $_POST ) );
		}
	}

	/**
	 * @return array<int,array{id:string,label:string}>
	 */
	private static function date_options( int $horizon ): array {
		$tz  = wp_timezone();
		$now = MNS_Time::dt( 'now', $tz );
		$out = array();
		for ( $i = 0; $i <= $horizon; $i++ ) {
			$day = $now->modify( '+' . $i . ' days' );
			$rel = 0 === $i ? 'امروز' : ( 1 === $i ? 'فردا' : '' );
			$label = MNS_Format::jdate_short( $day->format( 'Y-m-d' ) . ' 12:00:00' ) . ( '' !== $rel ? ' (' . $rel . ')' : '' );
			$out[] = array(
				'id'    => $day->format( 'Y-m-d' ),
				'label' => $label,
			);
		}
		return $out;
	}

	private static function normalize_mobile( string $raw ): string {
		$m = preg_replace( '/\D+/', '', $raw );
		if ( ! is_string( $m ) ) {
			return '';
		}
		if ( 0 === strpos( $m, '98' ) && strlen( $m ) >= 12 ) {
			$m = '0' . substr( $m, 2 );
		}
		return $m;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private static function lookup_account( string $mobile ): ?array {
		$user_id = 0;
		if ( class_exists( '\DrPlus\Utils\User' ) && is_callable( array( '\DrPlus\Utils\User', 'get_user_by_phone' ) ) ) {
			$user_id = (int) \DrPlus\Utils\User::get_user_by_phone( $mobile );
		}
		if ( $user_id <= 0 ) {
			$login = 'mns_p_' . substr( $mobile, -10 );
			$u     = get_user_by( 'login', $login );
			if ( $u ) {
				$user_id = (int) $u->ID;
			}
		}
		if ( $user_id <= 0 ) {
			return null;
		}
		$user = get_userdata( $user_id );
		return array(
			'user_id'   => $user_id,
			'name'      => $user ? (string) $user->display_name : '#' . $user_id,
			'patients'  => MNS_Patients::list_for( $user_id ),
			'addresses' => self::recent_addresses( $user_id ),
		);
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private static function recent_addresses( int $user_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT address, province_code, city_id, district_no, created_at FROM ' . MNS_DB::table( 'orders' ) . ' WHERE account_user_id = %d AND address <> %s ORDER BY created_at DESC LIMIT 5', // phpcs:ignore WordPress.DB.PreparedSQL
				$user_id,
				''
			),
			ARRAY_A
		);
		$out = array();
		$seen = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$key = (string) $row['address'] . '|' . (string) $row['city_id'];
				if ( isset( $seen[ $key ] ) ) {
					continue;
				}
				$seen[ $key ] = true;
				$out[] = array(
					'address'      => (string) $row['address'],
					'prov'         => (string) $row['province_code'],
					'city_id'      => (int) $row['city_id'],
					'district_no'  => (int) $row['district_no'],
					'created_at'   => (string) $row['created_at'],
				);
			}
		}
		return $out;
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
		<div class="mns-nurse-picker" data-mns-nurse-picker data-nurses="<?php echo esc_attr( is_string( $nurses_json ) ? $nurses_json : '[]' ); ?>">
			<input type="search" data-mns-picker-input placeholder="جستجوی پرستار…" value="<?php echo esc_attr( $sel_nm ); ?>" autocomplete="off" />
			<input type="hidden" name="<?php echo esc_attr( $input_name ); ?>" value="<?php echo esc_attr( (string) $selected_id ); ?>" />
			<div class="mns-picker-list" data-mns-picker-list hidden></div>
		</div>
		<?php
	}
}