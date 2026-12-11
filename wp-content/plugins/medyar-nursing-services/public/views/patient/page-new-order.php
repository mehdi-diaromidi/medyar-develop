<?php
/**
 * Patient new order — 3-step (non-catalog serum) or 4-step (catalog) wizard + confirmation — desgin/png/ثبت سفارش/*.png + desgin/ui doc/ثبت سفارش.txt.
 *
 * Markup is data-attribute driven (see assets/js/public.js → initOrderForm); styling lives in the
 * "Order wizard (new-order)" block at the end of assets/css/public.css.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

MNS_UI::boot_icons();

$use_real = MNS_Nurse_Access::is_real_panel_user( 'patient' );

/*
 * «درخواست مجدد» (?mns_repeat=<code>): the services (and patient) of the visitor's own earlier order. Its first
 * service then stands in for a deep link, so everything below opens the wizard past the service step.
 */
$repeat = null;
if ( $use_real && class_exists( 'MNS_Orders', true ) && ! empty( $_GET['mns_repeat'] ) && is_string( $_GET['mns_repeat'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	try {
		$repeat    = MNS_Orders::repeat_source( get_current_user_id(), sanitize_text_field( wp_unslash( $_GET['mns_repeat'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$mns_found = array();
		foreach ( $repeat ? MNS_Services::categories() : array() as $mns_rc ) {
			foreach ( (array) ( $mns_rc['services'] ?? array() ) as $mns_rs ) {
				$mns_at = array_search( (int) ( $mns_rs['id'] ?? 0 ), $repeat['service_ids'], true );
				if ( false !== $mns_at ) {
					$mns_found[ $mns_at ] = $mns_rs;
				}
			}
		}
		ksort( $mns_found );
		if ( $mns_found ) {
			$repeat['missing']     = count( $repeat['service_ids'] ) - count( $mns_found );
			$repeat['service_ids'] = array_values( array_map( 'intval', wp_list_pluck( $mns_found, 'id' ) ) );
			unset( $_GET['mns_cat'], $_GET['mns_category'], $_GET['service'] );
			$_GET['mns_service'] = (string) reset( $mns_found )['slug'];
		} else {
			$repeat = null; // none of them is offered any more: choose a service as usual.
		}
	} catch ( \Throwable $e ) {
		$repeat = null;
		MNS_Log::error( 'new_order_repeat: ' . $e->getMessage() );
	}
}

$data = array();
$categories_live = array();
$primary_category = null;
if ( $use_real && class_exists( 'MNS_Patients', true ) ) {
	try {
		MNS_Services_Seed::ensure_slice1();
		$slug = '';
		foreach ( array( 'service', 'mns_service', 'mns_cat', 'mns_category' ) as $mns_qk ) {
			if ( isset( $_GET[ $mns_qk ] ) && '' !== (string) $_GET[ $mns_qk ] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$slug = sanitize_title( wp_unslash( (string) $_GET[ $mns_qk ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				break;
			}
		}
		$categories_live = MNS_Services::categories();
		$services        = MNS_Services::list_active();
		$svc_row         = null;
		foreach ( $categories_live as $mns_cat ) {
			if ( $slug && (string) ( $mns_cat['slug'] ?? '' ) === $slug ) {
				$primary_category = $mns_cat;
				$svc_row          = $mns_cat['services'][0] ?? null;
				break;
			}
			foreach ( (array) ( $mns_cat['services'] ?? array() ) as $mns_sub ) {
				if ( $slug && (string) ( $mns_sub['slug'] ?? '' ) === $slug ) {
					$primary_category = $mns_cat;
					$svc_row          = $mns_sub;
					break 2;
				}
			}
		}
		if ( ! $svc_row && ! empty( $categories_live ) ) {
			$primary_category = $categories_live[0];
			$svc_row          = $primary_category['services'][0] ?? ( $services[0] ?? null );
		}
		if ( ! $svc_row ) {
			$svc_row = $slug ? MNS_Services::get( $slug ) : ( $services[0] ?? null );
		}
		if ( $svc_row && empty( $svc_row['active'] ) ) {
			$svc_row = $services[0] ?? null;
		}
		$phone = '';
		if ( class_exists( '\DrPlus\Utils\User' ) && is_callable( array( '\DrPlus\Utils\User', 'get_phone' ) ) ) {
			$phone = (string) \DrPlus\Utils\User::get_phone( get_current_user_id() );
		}
		$slots_cfg = MNS_Settings::get( 'slots' );
		if ( ! is_array( $slots_cfg ) ) {
			$slots_cfg = MNS_Settings::default_slots();
		}
		$time_slots_live = array();
		foreach ( $slots_cfg as $s ) {
			if ( ! is_array( $s ) || empty( $s['id'] ) ) {
				continue;
			}
			$sh = (int) ( $s['start_hour'] ?? 0 );
			$eh = (int) ( $s['end_hour'] ?? ( $sh + 4 ) );
			$time_slots_live[] = array(
				'id'       => (string) $s['id'],
				'label'    => MNS_Format::digits( 'ساعت ' . $sh . ':00 تا ' . $eh . ':00' ),
				'name'     => (string) ( $s['name'] ?? '' ),
				'disabled' => ! empty( $s['closed'] ),
			);
		}
		$data = array(
			'default_phone'  => $phone,
			'service'        => $svc_row ? array(
				'id'        => (string) $svc_row['id'],
				'slug'      => $svc_row['slug'],
				'name'      => $svc_row['name'],
				'price_min' => $svc_row['price_from'],
				'price_max' => $svc_row['price_to'],
			) : array(),
			'patients'       => MNS_Patients::list_for( get_current_user_id() ),
			'districts'      => MNS_Locations::districts_map(),
			'time_slots'     => $time_slots_live,
			'service_fields' => ( $svc_row && isset( $svc_row['config']['order_fields'] ) ) ? $svc_row['config']['order_fields'] : array(),
			'availability'   => array(),
			'categories'     => $categories_live,
			'live'           => true,
		);
	} catch ( \Throwable $e ) {
		MNS_Log::error( 'new_order_boot: ' . $e->getMessage() );
	}
}
$service      = isset( $data['service'] ) && is_array( $data['service'] ) ? $data['service'] : array();
$patients     = isset( $data['patients'] ) && is_array( $data['patients'] ) ? $data['patients'] : array();
$districts    = isset( $data['districts'] ) && is_array( $data['districts'] ) ? $data['districts'] : array();
$loc_file     = MNS_PLUGIN_DIR . 'assets/data/iran-locations.json';
$loc_data     = is_readable( $loc_file ) ? json_decode( (string) file_get_contents( $loc_file ), true ) : array(); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
$provinces    = isset( $loc_data['provinces'] ) && is_array( $loc_data['provinces'] ) ? $loc_data['provinces'] : array();
if ( class_exists( 'Collator' ) ) {
	$collator = new Collator( 'fa' );
	usort(
		$provinces,
		static function ( $a, $b ) use ( $collator ) {
			return $collator->compare( (string) $a['name'], (string) $b['name'] );
		}
	);
}
$loc_url      = MNS_PLUGIN_URL . 'assets/data/iran-locations.json?v=' . (int) @filemtime( $loc_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
$time_slots   = isset( $data['time_slots'] ) && is_array( $data['time_slots'] ) ? $data['time_slots'] : array();
$fields_cfg   = isset( $data['service_fields'] ) && is_array( $data['service_fields'] ) ? $data['service_fields'] : array();
$availability = isset( $data['availability'] ) && is_array( $data['availability'] ) ? $data['availability'] : array();
$categories   = isset( $data['categories'] ) && is_array( $data['categories'] ) ? $data['categories'] : $categories_live;
// Everyday words per service, for the search in «افزودن خدمت دیگر».
foreach ( $categories as $mns_ci => $mns_cv ) {
	foreach ( (array) ( $mns_cv['services'] ?? array() ) as $mns_si => $mns_sv ) {
		$categories[ $mns_ci ]['services'][ $mns_si ]['search'] = MNS_Services::search_words( (string) ( $mns_sv['slug'] ?? '' ) );
	}
}

/*
 * Deep link from outside (home page categories, campaigns): ?mns_cat=<category> or ?mns_service=<sub-service>.
 * Security: the raw value is only used as a lookup key (sanitize_key + length cap) and is honoured only when it
 * equals a slug of the active catalogue; it is never printed back. Unknown values are ignored silently.
 * UX: a sub-service link, or a category with a single sub-service, completes step 1 and opens step 2;
 * a category with several sub-services opens step 1 with that category already chosen.
 */
$mns_deep_key = static function ( array $keys ): string {
	foreach ( $keys as $k ) {
		if ( isset( $_GET[ $k ] ) && is_string( $_GET[ $k ] ) && '' !== $_GET[ $k ] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return substr( sanitize_key( wp_unslash( $_GET[ $k ] ) ), 0, 40 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
	}
	return '';
};
$svc_row      = $svc_row ?? null;
$deep_cat_raw = $mns_deep_key( array( 'mns_cat', 'mns_category' ) );
$deep_svc_raw = $mns_deep_key( array( 'mns_service', 'service' ) );
$deep_cat     = null;
$deep_svc     = null;
if ( ( '' !== $deep_cat_raw || '' !== $deep_svc_raw ) && ! empty( $categories ) ) {
	foreach ( $categories as $mns_dc ) {
		if ( ! is_array( $mns_dc ) ) {
			continue;
		}
		if ( '' !== $deep_svc_raw ) {
			foreach ( (array) ( $mns_dc['services'] ?? array() ) as $mns_ds ) {
				if ( is_array( $mns_ds ) && (string) ( $mns_ds['slug'] ?? '' ) === $deep_svc_raw ) {
					$deep_cat = $mns_dc;
					$deep_svc = $mns_ds;
					break 2;
				}
			}
		}
		if ( '' !== $deep_cat_raw && (string) ( $mns_dc['slug'] ?? '' ) === $deep_cat_raw ) {
			$deep_cat = $mns_dc;
		}
	}
}
if ( $deep_cat ) {
	$primary_category = $deep_cat;
	if ( $deep_svc ) {
		$svc_row = $deep_svc;
	} elseif ( empty( $svc_row ) || ! in_array( (int) ( $svc_row['id'] ?? 0 ), array_map( 'intval', wp_list_pluck( (array) ( $deep_cat['services'] ?? array() ), 'id' ) ), true ) ) {
		$svc_row = $deep_cat['services'][0] ?? null;
	}
}
if ( ! $primary_category && ! empty( $categories ) ) {
	$primary_category = $categories[0];
	foreach ( $categories as $mns_cat ) {
		if ( $svc_row && isset( $mns_cat['services'] ) && is_array( $mns_cat['services'] ) ) {
			foreach ( $mns_cat['services'] as $mns_sub ) {
				if ( (int) ( $mns_sub['id'] ?? 0 ) === (int) ( $svc_row['id'] ?? 0 ) ) {
					$primary_category = $mns_cat;
					break 2;
				}
			}
		}
	}
}
$use_catalog     = ! empty( $categories );
$catalog_wizard  = $use_catalog && $primary_category;
$manual_category = $primary_category && ! empty( $primary_category['manual_assign'] );
$step_patient    = $catalog_wizard ? 2 : 1;
$step_details    = $catalog_wizard ? 3 : 2;
$step_review     = $catalog_wizard ? 4 : 3;
$review_edit_pt  = $step_patient;
$review_edit_svc = $catalog_wizard ? 1 : $step_details;
$deep_subs       = $deep_cat ? count( (array) ( $deep_cat['services'] ?? array() ) ) : 0;
// A service picked in the in-page list: it replaces the services of an older draft.
$picked_here     = $deep_svc && ! empty( $_GET['mns_pick'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$start_step      = ( $catalog_wizard && $deep_cat && ( $deep_svc || 1 === $deep_subs ) ) ? $step_patient : 1;
$deep_pick_note  = $catalog_wizard && $deep_cat && 1 === $start_step;
$phone        = isset( $data['default_phone'] ) ? (string) $data['default_phone'] : '';
$prepatient   = isset( $_GET['mns_patient'] ) ? sanitize_text_field( wp_unslash( $_GET['mns_patient'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
if ( $repeat ) {
	$prepatient = (string) $repeat['patient_id'];
	// A service coordinated by hand needs its duration; without it the first step still has to be filled in.
	if ( $manual_category && '' === $repeat['shift_note'] ) {
		$start_step = 1;
	}
}

// Dates and «has this window started?» always follow the Tehran clock, whatever the site's time zone is.
$tz_now     = MNS_Time::dt( 'now', new DateTimeZone( MNS_Time::TZ ) );
$months     = MNS_Format::month_names();
$weekdays   = MNS_Format::weekday_names();
$date_slots = array();
for ( $i = 0; $i <= 30; $i++ ) {
	$day  = $tz_now->modify( '+' . $i . ' days' );
	$j    = MNS_Format::g2j( (int) $day->format( 'Y' ), (int) $day->format( 'n' ), (int) $day->format( 'j' ) );
	$wd   = $weekdays[ ( (int) $day->format( 'w' ) + 1 ) % 7 ];
	$rel  = 0 === $i ? __( 'امروز', 'medyar-nursing-services' ) : ( 1 === $i ? __( 'فردا', 'medyar-nursing-services' ) : $wd );
	$date_slots[] = array(
		'id'    => $day->format( 'Y-m-d' ),
		'j'     => sprintf( '%04d/%02d/%02d', $j[0], $j[1], $j[2] ),
		'label' => ( $i < 2 ? $rel : $wd ) . '، ' . MNS_Format::digits( (string) $j[2] ) . ' ' . $months[ $j[1] ],
	);
}

$price_min = isset( $service['price_min'] ) ? (int) $service['price_min'] : 0;
$price_max = isset( $service['price_max'] ) ? (int) $service['price_max'] : 0;
$svc_name  = isset( $service['name'] ) ? (string) $service['name'] : __( 'خدمات پرستاری در منزل', 'medyar-nursing-services' );
$svc_id    = isset( $service['id'] ) ? (string) $service['id'] : '1';
$price_txt = MNS_Format::number( $price_min ) . ' ' . __( 'تا', 'medyar-nursing-services' ) . ' ' . MNS_Format::number( $price_max );

$enc = static function ( $v, string $fallback ): string {
	$out = wp_json_encode( $v );
	return is_string( $out ) ? $out : $fallback;
};
$districts_json = $enc( $districts, '{}' );
$slots_json  = $enc( $date_slots, '[]' );
$times_json  = $enc( $time_slots, '[]' );
$avail_json  = $enc( $availability, '{}' );
$cats_json   = $enc( $categories, '[]' );
$primary_cat_slug = $primary_category ? (string) ( $primary_category['slug'] ?? '' ) : '';

$default_mode    = ( '' !== $prepatient && 'self' !== $prepatient ) ? 'saved' : 'self';
$default_patient = ( 'saved' === $default_mode ) ? $prepatient : 'self';

$track_sample    = 'MD-48215';
$order_track_url = add_query_arg( 'mns_order', $track_sample, MNS_Pages::panel_url( 'patient', 'order-view' ) );

if ( $catalog_wizard ) {
	$leads = array(
		1      => __( 'خدمت و زیرخدمت‌های موردنظر را انتخاب کنید؛ بعد بیمار و زمان را مشخص می‌کنید.', 'medyar-nursing-services' ),
		2      => __( 'چند مرحله کوتاه تا اعزام پرستار به منزل. کاربر، آدرس و زمان را مشخص کنید؛ پیش از ثبت، دسترسی پرستار برای زمان و منطقه شما بررسی می‌شود.', 'medyar-nursing-services' ),
		3      => __( 'جزئیات خدمت را مشخص کنید؛ نسخه و توضیحات تکمیلی در صورت نیاز.', 'medyar-nursing-services' ),
		4      => __( 'قبل از ثبت، همه اطلاعات را یک بار مرور کنید.', 'medyar-nursing-services' ),
		'done' => __( 'درخواست شما ثبت شد و پیگیری آن از همین‌جا ممکن است.', 'medyar-nursing-services' ),
	);
} else {
	$leads = array(
		1      => __( 'چند مرحله کوتاه تا اعزام پرستار به منزل. کاربر، آدرس و زمان را مشخص کنید؛ پیش از ثبت، دسترسی پرستار برای زمان و منطقه شما بررسی می‌شود.', 'medyar-nursing-services' ),
		2      => __( 'جزئیات خدمت را مشخص کنید؛ موارد انتخاب‌شده پیش‌فرض‌اند.', 'medyar-nursing-services' ),
		3      => __( 'قبل از ثبت، همه اطلاعات را یک بار مرور کنید.', 'medyar-nursing-services' ),
		'done' => __( 'درخواست شما ثبت شد و پیگیری آن از همین‌جا ممکن است.', 'medyar-nursing-services' ),
	);
}

$ico = static function ( string $name, string $class = '' ): string {
	return mns_icon( $name, $class );
};

/**
 * Header: title + lead on the start side, service chip on the end side.
 *
 * @param string $lead     Lead text under the title.
 * @param bool   $is_done  Confirmation screen: show service chip without «تغییر».
 */
$render_head = static function ( string $lead, bool $is_done = false ) use ( $ico, $svc_name, $primary_category ): void {
	$chip_label = $is_done
		? __( 'خدمت:', 'medyar-nursing-services' )
		: __( 'دسته:', 'medyar-nursing-services' );
	$chip_name  = $is_done
		? $svc_name
		: ( ! empty( $primary_category['label'] ) ? (string) $primary_category['label'] : $svc_name );
	?>
	<header class="mns-ow-head">
		<div class="arp-refs__head mns-ow-head__intro">
			<div class="arp-refs__intro">
			<h1 class="arp-refs__title mns-ow-head__title">
				<span class="arp-refs__title-icon mns-ow-head__ico" aria-hidden="true"><?php echo $ico( 'nurse' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="arp-refs__title-text"><?php echo esc_html__( 'ثبت درخواست پرستار', 'medyar-nursing-services' ); ?></span>
			</h1>
			<?php if ( ! $is_done ) : ?>
				<p class="arp-refs__lead mns-ow-head__lead" data-mns-ow-lead><?php echo esc_html( $lead ); ?></p>
			<?php else : ?>
				<p class="arp-refs__lead mns-ow-head__lead" data-mns-ow-lead hidden></p>
			<?php endif; ?>
			</div>
		</div>
		<p class="mns-owizard__svc-chip">
			<span class="mns-owizard__svc-chip-ico" aria-hidden="true"><?php echo $ico( ! empty( $primary_category['slug'] ) ? MNS_Services::category_icon( (string) $primary_category['slug'] ) : 'droplet' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<span class="mns-owizard__svc-chip-label"><?php echo esc_html( $chip_label ); ?></span>
			<strong data-mns-svc-name><?php echo esc_html( $chip_name ); ?></strong>
			<?php if ( ! $is_done ) : ?>
				<a class="mns-owizard__svc-change" href="<?php echo esc_url( MNS_Pages::panel_url( 'patient', 'new-order' ) ); ?>"><?php echo esc_html__( 'تغییر', 'medyar-nursing-services' ); ?></a>
			<?php endif; ?>
		</p>
	</header>
	<?php
};

/**
 * Stepper. Non-catalog: $current 1..3, or 4 when done. Catalog: 1..4, or 5 when done.
 */
$render_stepper = static function ( int $current ) use ( $ico, $use_catalog, $primary_category ): void {
	$catalog_wizard = $use_catalog && $primary_category;
	if ( $catalog_wizard ) {
		$steps = array(
			1 => array( 'medkit', __( 'انتخاب خدمت', 'medyar-nursing-services' ) ),
			2 => array( 'user', __( 'بیمار و زمان', 'medyar-nursing-services' ) ),
			3 => array( 'sliders', __( 'جزئیات خدمت', 'medyar-nursing-services' ) ),
			4 => array( 'checklist', __( 'بازبینی و ثبت', 'medyar-nursing-services' ) ),
		);
	} else {
		$steps = array(
			1 => array( 'user', __( 'بیمار و زمان', 'medyar-nursing-services' ) ),
			2 => array( 'sliders', __( 'جزئیات خدمت', 'medyar-nursing-services' ) ),
			3 => array( 'checklist', __( 'بازبینی و ثبت', 'medyar-nursing-services' ) ),
		);
	}

	?>
	<div class="mns-owizard__stepper-wrap" data-mns-stepper>
		<nav class="mns-owizard__stepper mns-stepper" aria-label="<?php echo esc_attr__( 'مراحل ثبت سفارش', 'medyar-nursing-services' ); ?>">
			<?php foreach ( $steps as $n => $s ) : ?>
				<?php
				$cls = 'mns-stepper__item mns-owizard__step';
				if ( $n === $current ) {
					$cls .= ' is-current';
				} elseif ( $n < $current ) {
					$cls .= ' is-done';
				}
				?>
				<button type="button" class="<?php echo esc_attr( $cls ); ?>" data-mns-step-goto="<?php echo esc_attr( (string) $n ); ?>" data-mns-step-label="<?php echo esc_attr( $s[1] ); ?>"<?php echo $n === $current ? ' aria-current="step"' : ''; ?>>
					<span class="mns-owizard__step-ico" aria-hidden="true">
						<span class="mns-owizard__step-ico-main"><?php echo $ico( $s[0] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span class="mns-owizard__step-ico-check"><?php echo $ico( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					</span>
					<span class="mns-stepper__label"><?php echo esc_html( $s[1] ); ?></span>
				</button>
			<?php endforeach; ?>
		</nav>
	</div>
	<?php
};

/**
 * Confirmation card (JS flow + ?mns_state=success preview).
 *
 * @param bool                 $hidden Hidden until JS reveals it.
 * @param string               $code   Tracking code.
 * @param array<int,array{tone?:string,label:string,value:string}> $mini Optional summary cells.
 */
$render_confirm = static function ( bool $hidden, string $code, array $mini = array() ) use ( $ico, $order_track_url ): void {
	/* Keep Latin digits for tracking codes — Persian digits break monospace/tabular feel. */
	$code_show = $hidden ? '' : $code;
	?>
	<section class="mns-oconfirm" data-mns-order-confirm<?php echo $hidden ? ' hidden' : ''; ?>>
		<div class="mns-oconfirm__hero">
			<span class="mns-oconfirm__check" aria-hidden="true"><?php echo $ico( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<h2 class="mns-oconfirm__title"><?php echo esc_html__( 'درخواست شما ثبت شد', 'medyar-nursing-services' ); ?></h2>
			<p class="mns-oconfirm__lead"><?php echo esc_html__( 'پیامک تأیید برایتان ارسال شد. نام پرستار تخصیص‌یافته هم با پیامک اطلاع داده می‌شود.', 'medyar-nursing-services' ); ?></p>
		</div>
		<div class="mns-oconfirm__track">
			<div class="mns-oconfirm__track-text">
				<span class="mns-oconfirm__track-label"><?php echo esc_html( MNS_Copy::t( 'label.tracking_code' ) ); ?></span>
				<strong class="mns-oconfirm__track-code" dir="ltr" lang="en" data-mns-confirm-code><?php echo esc_html( $code_show ); ?></strong>
			</div>
			<button type="button" class="mns-oconfirm__copy" <?php echo $hidden ? 'data-mns-confirm-copy' : 'data-mns-copy="' . esc_attr( $code ) . '"'; ?>>
				<?php echo $ico( 'copy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<span><?php echo esc_html( MNS_Copy::t( 'action.copy' ) ); ?></span>
			</button>
		</div>
		<ol class="mns-oconfirm__timeline">
			<li class="is-done"><span class="mns-oconfirm__tl-ico" aria-hidden="true"><?php echo $ico( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><span class="mns-oconfirm__tl-text"><strong><?php echo esc_html__( 'ثبت‌شده', 'medyar-nursing-services' ); ?></strong><small><?php echo esc_html__( 'همین حالا', 'medyar-nursing-services' ); ?></small></span></li>
			<li data-mns-confirm-assign><span class="mns-oconfirm__tl-ico" aria-hidden="true"><?php echo $ico( 'nurse' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><span class="mns-oconfirm__tl-text"><strong><?php echo esc_html__( 'تخصیص پرستار', 'medyar-nursing-services' ); ?></strong><small data-done="<?php echo esc_attr__( 'پرستار تعیین شد', 'medyar-nursing-services' ); ?>"><?php echo esc_html__( 'با پیامک اطلاع می‌دهیم', 'medyar-nursing-services' ); ?></small></span></li>
			<li><span class="mns-oconfirm__tl-ico" aria-hidden="true"><?php echo $ico( 'activity' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><span class="mns-oconfirm__tl-text"><strong><?php echo esc_html__( 'در حال انجام', 'medyar-nursing-services' ); ?></strong><small data-mns-confirm-when hidden></small></span></li>
			<li><span class="mns-oconfirm__tl-ico" aria-hidden="true"><?php echo $ico( 'check-circle' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><span class="mns-oconfirm__tl-text"><strong><?php echo esc_html__( 'تکمیل‌شده', 'medyar-nursing-services' ); ?></strong></span></li>
		</ol>
		<div class="mns-oconfirm__mini" data-mns-confirm-mini<?php echo empty( $mini ) ? '' : ''; ?>>
			<?php foreach ( $mini as $cell ) : ?>
				<?php
				$tone  = isset( $cell['tone'] ) ? (string) $cell['tone'] : 'blue';
				$label = (string) ( $cell['label'] ?? '' );
				$value = (string) ( $cell['value'] ?? '' );
				?>
				<div class="mns-oconfirm__mini-cell mns-oconfirm__mini-cell--<?php echo esc_attr( $tone ); ?>">
					<span class="mns-oconfirm__mini-label"><?php echo esc_html( $label ); ?></span>
					<strong class="mns-oconfirm__mini-val"><?php echo esc_html( $value ); ?></strong>
				</div>
			<?php endforeach; ?>
		</div>
		<div class="mns-oconfirm__actions">
			<a class="mns-submit-btn" data-mns-confirm-track href="<?php echo esc_url( $order_track_url ); ?>">
				<span><?php echo esc_html__( 'پیگیری سفارش', 'medyar-nursing-services' ); ?></span>
				<span class="mns-btn-ico" aria-hidden="true"><?php echo $ico( 'chevron' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			</a>
			<?php MNS_UI::support_call( array( 'variant' => 'outline' ) ); ?>
		</div>
	</section>
	<?php
};

/*
 * No service chosen yet (no valid ?mns_cat / ?mns_service): show the whole catalogue first instead of silently
 * defaulting to the first category. Picking a service re-opens this page with ?mns_service=<slug>, which the
 * deep-link logic above whitelists and turns into "step 1 done". Other safe params (patient, recurring) carry over.
 */
if ( $use_catalog && ! $deep_cat ) {
	$new_url = MNS_Pages::panel_url( 'patient', 'new-order' );
	if ( '' !== $prepatient ) {
		$new_url = add_query_arg( 'mns_patient', rawurlencode( $prepatient ), $new_url );
	}
	if ( ! empty( $_GET['mns_recurring'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$new_url = add_query_arg( 'mns_recurring', '1', $new_url );
	}
	$qo_cats = $categories;
	?>
	<div class="mns-owizard mns-owizard--pick">
		<header class="mns-ow-head">
			<div class="arp-refs__head mns-ow-head__intro">
			<div class="arp-refs__intro">
				<h1 class="arp-refs__title mns-ow-head__title">
					<span class="arp-refs__title-icon mns-ow-head__ico" aria-hidden="true"><?php echo $ico( 'nurse' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<span class="arp-refs__title-text"><?php echo esc_html__( 'ثبت درخواست پرستار', 'medyar-nursing-services' ); ?></span>
				</h1>
				<p class="arp-refs__lead mns-ow-head__lead"><?php echo esc_html__( 'خدمت موردنیازتان را پیدا کنید؛ بعد فقط کاربر، نشانی و زمان می‌ماند.', 'medyar-nursing-services' ); ?></p>
			</div>
		</div>
		</header>
		<section class="mns-card mns-ow-finder" data-mns-finder-inline aria-label="<?php echo esc_attr__( 'انتخاب خدمت', 'medyar-nursing-services' ); ?>">
			<?php require MNS_PLUGIN_DIR . 'public/views/partials/service-finder.php'; ?>
		</section>
	</div>
	<?php
	return;
}

$serum_types  = isset( $fields_cfg['serum_types'] ) && is_array( $fields_cfg['serum_types'] ) ? $fields_cfg['serum_types'] : array();
$vein_opts    = isset( $fields_cfg['vein_access'] ) && is_array( $fields_cfg['vein_access'] ) ? $fields_cfg['vein_access'] : array();
$allergy_opts = isset( $fields_cfg['allergy'] ) && is_array( $fields_cfg['allergy'] ) ? $fields_cfg['allergy'] : array();
$rx_types     = isset( $fields_cfg['rx_types'] ) && is_array( $fields_cfg['rx_types'] ) ? $fields_cfg['rx_types'] : array();
$rx_json      = $enc( array_values( $rx_types ), '[]' );

$self_p  = null;
$saved_p = array();
foreach ( $patients as $p ) {
	// Live rows use kind=self + numeric id; fixtures may use id="self".
	if ( 'self' === ( $p['kind'] ?? '' ) || 'self' === (string) ( $p['id'] ?? '' ) ) {
		$self_p = $p;
	} else {
		$saved_p[] = $p;
	}
}
$self_patient_id = ( $self_p && isset( $self_p['id'] ) && 'self' !== (string) $self_p['id'] ) ? (string) (int) $self_p['id'] : '';
// Nobody on file yet: skip the "who is it for?" confirmation and open the add-patient form directly.
$has_known = null !== $self_p || ! empty( $saved_p );
$pick_name = '';
$pick_tag  = '';
if ( 'saved' === $default_mode ) {
	foreach ( $saved_p as $p ) {
		if ( (string) ( $p['id'] ?? '' ) === $default_patient ) {
			$pick_name = (string) ( $p['name'] ?? $p['label'] ?? '' );
		}
	}
	if ( '' === $pick_name ) { // Unknown ?mns_patient value: fall back to the account holder.
		$default_mode    = 'self';
		$default_patient = 'self';
	}
}
if ( 'self' === $default_mode && $self_p ) {
	$pick_name = (string) ( $self_p['name'] ?? $self_p['meta'] ?? '' );
	$pick_tag  = __( 'خودم', 'medyar-nursing-services' );
}
if ( ! $has_known ) {
	$default_mode    = 'new';
	$default_patient = '';
}
$self_on = 'self' === $default_mode;
$new_on  = 'new' === $default_mode;

// An account without a first and last name is asked for them when ordering for itself.
$ask_name = is_user_logged_in() && class_exists( 'MNS_Patients', true ) && MNS_Patients::needs_account_name( get_current_user_id() );
if ( $ask_name ) {
	// Whatever stands in for the name now (often the phone number) is not shown as the person's name.
	if ( $self_p ) {
		$self_p['name'] = '';
		$self_p['meta'] = '';
	}
	if ( $self_on ) {
		$pick_name = __( 'خودم', 'medyar-nursing-services' );
		$pick_tag  = '';
	}
}

$saved_geo = array(
	'prov'    => '',
	'city_id' => '',
	'area'    => '',
);
if ( is_user_logged_in() && class_exists( 'MNS_Patients', true ) && method_exists( 'MNS_Patients', 'get_saved_geo' ) ) {
	$saved_geo = MNS_Patients::get_saved_geo( get_current_user_id() );
}
$saved_prov = isset( $saved_geo['prov'] ) ? (string) $saved_geo['prov'] : '';
?>

<?php
// One key for the browser draft, shared by the inline check below and the wizard script.
$draft_key   = 'mns.ow.draft.v4.' . ( $primary_cat_slug ? $primary_cat_slug : 'x' ) . '.' . (int) get_current_user_id();
$step_labels = $catalog_wizard
	? array( 1 => 'انتخاب خدمت', 2 => 'بیمار و زمان', 3 => 'جزئیات خدمت', 4 => 'بازبینی و ثبت' )
	: array( 1 => 'بیمار و زمان', 2 => 'جزئیات خدمت', 3 => 'بازبینی و ثبت' );
?>
<div class="mns-owizard" data-mns-owizard data-mns-current-step="1" data-mns-leads="<?php echo esc_attr( $enc( $leads, '{}' ) ); ?>">
	<div class="mns-ow-restore" data-mns-ow-restore role="status" aria-label="<?php echo esc_attr__( 'در حال بارگذاری', 'medyar-nursing-services' ); ?>">
		<div class="mns-ow-restore__bar" aria-hidden="true"><?php foreach ( $step_labels as $n => $unused ) : ?><i data-step="<?php echo esc_attr( (string) $n ); ?>"></i><?php endforeach; ?></div>
		<div class="mns-ow-restore__card" aria-hidden="true"><b></b><span></span><span></span><span></span><span></span><em></em></div>
	</div>
	<script>
	/* Runs before the first paint: with a saved draft, a placeholder stands in until the wizard has put it back. */
	(function (root) {
		try {
			var d = JSON.parse(window.localStorage.getItem(<?php echo wp_json_encode( $draft_key ); ?>) || 'null');
			if (!d || !d.ts || Date.now() - d.ts > 86400000) return;
			var step = parseInt(d.step, 10) || 1;
			root.classList.add('is-restoring');
			Array.prototype.forEach.call(root.querySelectorAll('.mns-ow-restore__bar i'), function (i) {
				if (parseInt(i.getAttribute('data-step'), 10) <= step) i.className = 'is-done';
			});
			/* Never leave the form hidden if something goes wrong. */
			window.setTimeout(function () { root.classList.remove('is-restoring'); }, 8000);
		} catch (e) {}
	})(document.currentScript.parentNode);
	</script>
	<span hidden data-mns-ow-icon-check><?php echo $ico( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
	<span hidden data-mns-ow-icon-clear><?php echo $ico( 'x' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
	<?php $render_head( $leads[1] ); ?>
	<?php $render_stepper( 1 ); ?>


	<div class="mns-owizard__layout">
		<div class="mns-owizard__main">
			<form
				class="mns-form mns-owizard__form"
				method="post"
				data-mns-mock="ok"
				data-mns-order-form
				data-mns-districts="<?php echo esc_attr( $districts_json ); ?>"
				data-mns-locations="<?php echo esc_url( $loc_url ); ?>"
				data-mns-date-slots="<?php echo esc_attr( $slots_json ); ?>"
				data-mns-time-slots="<?php echo esc_attr( $times_json ); ?>"
				data-mns-now="<?php echo esc_attr( $tz_now->format( 'Y-m-d H:i' ) ); ?>"
				data-mns-verified-phone="<?php echo esc_attr( MNS_Format::normalize_mobile( (string) $phone ) ); ?>"
				data-mns-rx-types="<?php echo esc_attr( $rx_json ); ?>"
				data-mns-availability="<?php echo esc_attr( $avail_json ); ?>"
				data-mns-prepatient="<?php echo esc_attr( $prepatient ); ?>"
				data-mns-price-min="<?php echo esc_attr( (string) $price_min ); ?>"
				data-mns-price-max="<?php echo esc_attr( (string) $price_max ); ?>"
				data-mns-svc-label="<?php echo esc_attr( $svc_name ); ?>"
				data-mns-categories="<?php echo esc_attr( $cats_json ); ?>"
				data-mns-primary-cat="<?php echo esc_attr( $primary_cat_slug ); ?>"
				data-mns-start-step="<?php echo esc_attr( (string) $start_step ); ?>"
				<?php if ( $repeat ) : ?>data-mns-repeat="<?php echo esc_attr( $enc( array( 'services' => $repeat['service_ids'], 'patient' => (string) $repeat['patient_id'], 'missing' => $repeat['missing'] ), '{}' ) ); ?>" data-mns-repeat-url="<?php echo esc_url( add_query_arg( 'mns_service', rawurlencode( (string) ( $deep_svc['slug'] ?? '' ) ), MNS_Pages::panel_url( 'patient', 'new-order' ) ) ); ?>"<?php endif; ?>
				<?php if ( $picked_here ) : ?>data-mns-picked="<?php echo esc_attr( (string) (int) ( $deep_svc['id'] ?? 0 ) ); ?>"<?php endif; ?>
				data-mns-manual-cat="<?php echo $manual_category ? '1' : '0'; ?>"
				data-mns-catalog="<?php echo $use_catalog ? '1' : '0'; ?>"
				data-mns-support-tel="<?php echo esc_attr( MNS_UI::support_tel_href() ); ?>"
				data-mns-live="<?php echo ! empty( $data['live'] ) ? '1' : '0'; ?>"
				data-mns-cat-label="<?php echo esc_attr( ! empty( $primary_category['label'] ) ? (string) $primary_category['label'] : '' ); ?>"
				data-mns-real="<?php echo $use_real ? '1' : '0'; ?>"
				data-mns-self-patient-id="<?php echo esc_attr( $self_patient_id ); ?>"
				data-mns-rest-url="<?php echo esc_url( rest_url( 'mns/v1' ) ); ?>"
				data-mns-rest-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>"
				data-mns-saved-geo="<?php echo esc_attr( $enc( $saved_geo, '{}' ) ); ?>"
				data-mns-draft-key="<?php echo esc_attr( $draft_key ); ?>"
			>
				<div class="mns-form-notice mns-notice" data-mns-notice hidden tabindex="-1"></div>
				<input type="hidden" name="service_id" value="<?php echo esc_attr( $svc_id ); ?>" data-mns-service-id>
				<input type="hidden" name="patient_mode" value="<?php echo esc_attr( $default_mode ); ?>" data-mns-patient-mode>
				<input type="hidden" name="patient_id" value="<?php echo esc_attr( 'saved' === $default_mode ? $default_patient : $self_patient_id ); ?>" data-mns-patient-id>
				<input type="hidden" name="new_age_group" value="" data-mns-age-group>
				<input type="hidden" name="new_patient_gender" value="" data-mns-patient-gender>
				<input type="hidden" name="preferred_date" value="" data-mns-date-value>
				<input type="hidden" name="nurse_gender" value="" data-mns-nurse-gender>
				<input type="hidden" name="vein_access" value="" data-mns-vein-access>
				<input type="hidden" name="allergy" value="" data-mns-allergy>
				<input type="hidden" name="serum_qty" value="2" data-mns-serum-qty>
				<input type="hidden" name="is_recurring" value="0" data-mns-is-recurring<?php echo empty( $_GET['mns_recurring'] ) ? '' : ' data-mns-rep-wanted="1"'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>>

				<?php if ( $catalog_wizard ) : ?>
				<?php /* ============ Step 1 (catalog) — service selection ============ */ ?>
				<section class="mns-step is-active" data-mns-step="1" aria-labelledby="mns-ow-step-1">
					<header class="mns-step__head">
						<span class="mns-step__title-ico" aria-hidden="true"><?php echo $ico( 'medkit' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<div>
							<h2 id="mns-ow-step-1" class="mns-step__title"><?php echo esc_html__( 'چه خدمتی؟', 'medyar-nursing-services' ); ?></h2>
							<p class="mns-step__sub"><?php echo esc_html__( 'زیرخدمت‌های این دسته را انتخاب کنید؛ در صورت نیاز خدمت دیگری از دسته‌های دیگر هم اضافه کنید.', 'medyar-nursing-services' ); ?></p>
						</div>
					</header>
					<?php if ( $deep_pick_note ) : ?>
						<p class="mns-ow-deep-note" role="status">
							<span class="mns-ow-deep-note__ico" aria-hidden="true"><?php echo $ico( 'check-circle' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<span><?php echo esc_html( sprintf( /* translators: category label */ __( 'دسته‌ی «%s» انتخاب شد؛ فقط زیرخدمت‌های موردنظر را علامت بزنید.', 'medyar-nursing-services' ), (string) ( $primary_category['label'] ?? '' ) ) ); ?></span>
						</p>
					<?php endif; ?>
					<div class="mns-ow-catalog" data-mns-ow-catalog>
						<div class="mns-ow-catalog__primary">
							<p class="mns-field-block__label"><?php echo esc_html( sprintf( /* translators: category */ __( 'زیرخدمت‌های %s', 'medyar-nursing-services' ), (string) ( $primary_category['label'] ?? '' ) ) ); ?><span class="mns-req" aria-hidden="true">*</span></p>
							<div class="mns-ow-svc-list" data-mns-primary-svcs>
								<?php foreach ( (array) ( $primary_category['services'] ?? array() ) as $mns_si => $mns_sub ) : ?>
									<?php
									$mns_checked = $deep_svc ? false : ( 0 === $mns_si );
									if ( $svc_row && (int) ( $mns_sub['id'] ?? 0 ) === (int) ( $svc_row['id'] ?? 0 ) ) {
										$mns_checked = true;
									}
									$mns_pfrom = MNS_Format::number( (int) ( $mns_sub['price_from'] ?? 0 ) );
									$mns_pto   = MNS_Format::number( (int) ( $mns_sub['price_to'] ?? 0 ) );
									?>
									<label class="mns-ow-svc-check">
										<input type="checkbox" data-mns-svc-check data-svc-id="<?php echo esc_attr( (string) ( $mns_sub['id'] ?? '' ) ); ?>" data-is-extra="0" data-price-from="<?php echo esc_attr( (string) ( $mns_sub['price_from'] ?? 0 ) ); ?>" data-price-to="<?php echo esc_attr( (string) ( $mns_sub['price_to'] ?? 0 ) ); ?>" data-requires-rx="<?php echo ! empty( $mns_sub['requires_rx'] ) ? '1' : '0'; ?>" data-manual="<?php echo ! empty( $mns_sub['manual_assign'] ) ? '1' : '0'; ?>" <?php checked( $mns_checked ); ?>>
										<span class="mns-ow-svc-check__body">
											<span class="mns-ow-svc-check__name"><?php echo esc_html( (string) ( $mns_sub['name'] ?? '' ) ); ?></span>
											<span class="mns-ow-svc-check__price"><?php echo esc_html( sprintf( /* translators: 1: from 2: to */ __( 'از %1$s تا %2$s تومان', 'medyar-nursing-services' ), $mns_pfrom, $mns_pto ) ); ?></span>
										</span>
									</label>
								<?php endforeach; ?>
							</div>
							<p class="mns-ow-svc-price" data-mns-svc-price-range>
								<span class="mns-ow-svc-price__label"><?php echo esc_html__( 'بازه‌ی جمع انتخاب‌ها', 'medyar-nursing-services' ); ?></span>
								<strong data-mns-svc-price-val><?php echo esc_html( $price_txt ); ?></strong>
								<span class="mns-ow-svc-price__unit"><?php echo esc_html__( 'تومان', 'medyar-nursing-services' ); ?></span>
							</p>
						</div>
						<div class="mns-ow-catalog__extra" data-mns-extra-wrap>
							<button type="button" class="mns-ow-extra-toggle" data-mns-extra-toggle aria-expanded="false">
								<span class="mns-ow-extra-toggle__ico" aria-hidden="true"><?php echo $ico( 'plus' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<span class="mns-ow-extra-toggle__label"><?php echo esc_html__( 'افزودن خدمت دیگر', 'medyar-nursing-services' ); ?></span>
								<span class="mns-ow-extra-toggle__hint"><?php echo esc_html__( 'از دسته‌های دیگر', 'medyar-nursing-services' ); ?></span>
							</button>
							<div class="mns-collapse" data-mns-extra-collapse>
								<div class="mns-collapse__inner mns-ow-extra-panel" data-mns-extra-svcs></div>
							</div>
						</div>
						<label class="mns-field-block" data-mns-shift-note-wrap<?php echo $manual_category ? '' : ' hidden'; ?>>
							<span class="mns-field-block__label"><?php echo esc_html__( 'مدت یا شیفت موردنظر', 'medyar-nursing-services' ); ?><span class="mns-req" aria-hidden="true">*</span></span>
							<span class="arp-field-block__control arp-field-block__control--area">
								<textarea name="shift_note" rows="2" maxlength="500" data-mns-shift-note placeholder="<?php echo esc_attr__( 'مثلاً: ۴ ساعت صبح، یا شب‌کر با پرستار خانم', 'medyar-nursing-services' ); ?>"><?php echo esc_textarea( $repeat ? $repeat['shift_note'] : '' ); ?></textarea>
							</span>
						</label>
					</div>
					<div class="mns-step__nav">
						<button type="button" class="mns-submit-btn" data-mns-step-next>
							<span><?php echo esc_html__( 'ادامه، بیمار و زمان', 'medyar-nursing-services' ); ?></span>
							<span class="mns-btn-ico" aria-hidden="true"><?php echo $ico( 'chevron' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						</button>
					</div>
				</section>
				<?php endif; ?>

				<?php /* ============ Patient, place, time, nurse ============ */ ?>
				<section class="mns-step<?php echo $catalog_wizard ? ' is-hidden' : ' is-active'; ?>" data-mns-step="<?php echo esc_attr( (string) $step_patient ); ?>"<?php echo $catalog_wizard ? ' hidden aria-hidden="true"' : ''; ?> aria-labelledby="mns-ow-step-<?php echo esc_attr( (string) $step_patient ); ?>">
					<?php if ( $catalog_wizard ) : ?>
						<?php /* what was picked, and the way back to the service step to add more */ ?>
						<div class="mns-ow-picked">
							<span class="mns-ow-picked__text">
								<small><?php echo esc_html__( 'خدمت انتخاب‌شده', 'medyar-nursing-services' ); ?></small>
								<b data-mns-picked-names><?php echo esc_html( (string) ( $svc_row['name'] ?? '' ) ); ?></b>
							</span>
							<button type="button" class="mns-btn-outline mns-ow-picked__add" data-mns-add-service>
								<span aria-hidden="true"><?php echo $ico( 'plus' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<span><?php echo esc_html__( 'افزودن خدمت', 'medyar-nursing-services' ); ?></span>
							</button>
						</div>
					<?php endif; ?>
					<header class="mns-step__head">
						<span class="mns-step__title-ico" aria-hidden="true"><?php echo $ico( 'user' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<div>
							<h2 id="mns-ow-step-<?php echo esc_attr( (string) $step_patient ); ?>" class="mns-step__title"><?php echo esc_html__( 'برای چه کسی، کجا و کی؟', 'medyar-nursing-services' ); ?></h2>
							<p class="mns-step__sub"><?php echo esc_html__( 'کاربر، آدرس و زمان را مشخص کنید؛ دسترسی پرستار همان لحظه بررسی می‌شود.', 'medyar-nursing-services' ); ?></p>
						</div>
					</header>

					<h3 class="mns-step__group"><span><?php echo esc_html__( 'کاربر', 'medyar-nursing-services' ); ?></span></h3>
					<?php if ( $ask_name ) : ?>
						<?php $account = wp_get_current_user(); ?>
						<div class="mns-self-name" data-mns-self-name<?php echo $self_on ? '' : ' hidden'; ?>>
							<div class="mns-form-row--2">
								<label class="mns-field-block">
									<span class="mns-field-block__label"><?php echo esc_html__( 'نام شما', 'medyar-nursing-services' ); ?><span class="mns-req" aria-hidden="true">*</span></span>
									<span class="arp-field-block__control">
										<span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( 'user' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
										<input type="text" name="account_first_name" maxlength="60" autocomplete="given-name" value="<?php echo esc_attr( (string) $account->first_name ); ?>">
									</span>
								</label>
								<label class="mns-field-block">
									<span class="mns-field-block__label"><?php echo esc_html__( 'نام خانوادگی شما', 'medyar-nursing-services' ); ?><span class="mns-req" aria-hidden="true">*</span></span>
									<span class="arp-field-block__control">
										<span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( 'user' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
										<input type="text" name="account_last_name" maxlength="60" autocomplete="family-name" value="<?php echo esc_attr( (string) $account->last_name ); ?>">
									</span>
								</label>
							</div>
							<p class="mns-field-hint"><span aria-hidden="true"><?php echo $ico( 'info' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><span class="mns-field-hint__txt"><?php echo esc_html__( 'با ثبت سفارش، این نام روی حساب کاربری شما ذخیره می‌شود.', 'medyar-nursing-services' ); ?></span></p>
						</div>
					<?php endif; ?>
						<div class="mns-pick" data-mns-pick>
					<div class="mns-pick__summary-wrap" data-mns-pick-summary<?php echo $has_known ? '' : ' hidden'; ?>>
						<div class="mns-pick__summary">
							<span class="mns-pick__avatar" aria-hidden="true"><?php echo $ico( 'user' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<span class="mns-pick__text">
								<strong class="mns-pick__name"><span data-mns-pick-name><?php echo esc_html( $pick_name ); ?></span> <span class="mns-pick__tag" data-mns-pick-tag><?php echo '' !== $pick_tag ? esc_html( '· ' . $pick_tag ) : ''; ?></span></strong>
								<span class="mns-pick__phone" dir="ltr" data-mns-pick-phone><?php echo esc_html( MNS_Format::mobile( $phone ) ); ?></span>
							</span>
							<button type="button" class="mns-btn-outline mns-pick__change" data-mns-pick-change aria-expanded="false" aria-controls="mns-pick-edit">
								<span data-mns-pick-change-label><?php echo esc_html__( 'تغییر', 'medyar-nursing-services' ); ?></span>
									<?php echo $ico( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							</button>
						</div>
						<p class="mns-field-hint"><span aria-hidden="true"><?php echo $ico( 'info' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><span class="mns-field-hint__txt" data-mns-pick-hint data-self="<?php echo esc_attr__( 'پرستار با همین شماره با شما تماس می‌گیرد.', 'medyar-nursing-services' ); ?>" data-patient="<?php echo esc_attr__( 'برای هماهنگی با شماره‌ی بیمار تماس گرفته می‌شود.', 'medyar-nursing-services' ); ?>"><?php echo esc_html__( 'پرستار با همین شماره با شما تماس می‌گیرد.', 'medyar-nursing-services' ); ?></span></p>
					</div>

					<div class="mns-collapse mns-pick__edit<?php echo $has_known ? '' : ' is-open'; ?>" id="mns-pick-edit" data-mns-pick-edit>
						<div class="mns-collapse__inner">
					<div class="mns-patient-cards" role="radiogroup" aria-label="<?php echo esc_attr__( 'انتخاب کاربر', 'medyar-nursing-services' ); ?>" data-mns-patient-cards>
						<button type="button" class="mns-patient-cards__item<?php echo $self_on ? ' is-selected' : ''; ?>" role="radio" aria-checked="<?php echo $self_on ? 'true' : 'false'; ?>" data-mns-patient-card="self" data-value="self">
							<span class="mns-patient-cards__ico" aria-hidden="true"><?php echo $ico( 'user' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<strong><?php echo esc_html( $self_p ? (string) ( $self_p['label'] ?? '' ) : __( 'خودم', 'medyar-nursing-services' ) ); ?></strong>
							<span class="mns-patient-cards__meta"><?php echo esc_html( $self_p ? (string) ( $self_p['meta'] ?? '' ) : '' ); ?></span>
						</button>
						<?php foreach ( $saved_p as $p ) : ?>
							<?php
							$pid = (string) ( $p['id'] ?? '' );
							$on  = 'saved' === $default_mode && $default_patient === $pid;
							?>
							<button type="button" class="mns-patient-cards__item<?php echo $on ? ' is-selected' : ''; ?>" role="radio" aria-checked="<?php echo $on ? 'true' : 'false'; ?>" data-mns-patient-card="saved" data-value="<?php echo esc_attr( $pid ); ?>"<?php echo ! empty( $p['call'] ) ? ' data-call-phone="' . esc_attr( MNS_Format::mobile( (string) $p['phone'] ) ) . '"' : ''; ?>>
								<span class="mns-patient-cards__ico" aria-hidden="true"><?php echo $ico( 'users' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<strong><?php echo esc_html( (string) ( $p['label'] ?? $p['name'] ?? '' ) ); ?></strong>
								<span class="mns-patient-cards__meta"><?php echo esc_html( ! empty( $p['last_order'] ) ? sprintf( /* translators: %s: Jalali date */ __( 'آخرین سفارش: %s', 'medyar-nursing-services' ), $p['last_order'] ) : (string) ( $p['meta'] ?? '' ) ); ?></span>
							</button>
						<?php endforeach; ?>
						<button type="button" class="mns-patient-cards__item<?php echo $new_on ? ' is-selected' : ''; ?>" role="radio" aria-checked="<?php echo $new_on ? 'true' : 'false'; ?>" data-mns-patient-card="new">
							<span class="mns-patient-cards__ico" aria-hidden="true"><?php echo $ico( 'user-plus' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<strong><?php echo esc_html__( 'افزودن کاربر جدید', 'medyar-nursing-services' ); ?></strong>
						</button>
					</div>

					<div class="mns-collapse<?php echo $new_on ? ' is-open' : ''; ?>" data-mns-new-collapse><div class="mns-collapse__inner">
					<div class="mns-patient-cards__new" data-mns-new-patient-panel>
						<div class="mns-ow-newname">
							<label class="mns-field-block">
								<span class="mns-field-block__label"><?php echo esc_html__( 'نام کاربر', 'medyar-nursing-services' ); ?><span class="mns-req" aria-hidden="true">*</span></span>
								<span class="arp-field-block__control">
									<span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( 'user' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									<input type="text" name="new_patient_first" maxlength="50" autocomplete="off" placeholder="<?php echo esc_attr__( 'مثال: علی', 'medyar-nursing-services' ); ?>">
								</span>
							</label>
							<label class="mns-field-block">
								<span class="mns-field-block__label"><?php echo esc_html__( 'نام خانوادگی', 'medyar-nursing-services' ); ?><span class="mns-req" aria-hidden="true">*</span></span>
								<span class="arp-field-block__control">
									<span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( 'user' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									<input type="text" name="new_patient_last" maxlength="49" autocomplete="off" placeholder="<?php echo esc_attr__( 'مثال: محمدی', 'medyar-nursing-services' ); ?>">
								</span>
							</label>
						</div>
						<div class="mns-patient-cards__new-row">
							<div class="mns-field-group">
								<p class="mns-field-block__label"><?php echo esc_html__( 'گروه سنی', 'medyar-nursing-services' ); ?><span class="mns-req" aria-hidden="true">*</span></p>
								<div class="mns-chip-row" role="radiogroup" data-mns-age-chips>
									<button type="button" class="mns-chip" role="radio" aria-checked="false" data-value="child"><?php echo esc_html__( 'کودک', 'medyar-nursing-services' ); ?></button>
									<button type="button" class="mns-chip" role="radio" aria-checked="false" data-value="adult"><?php echo esc_html__( 'بزرگسال', 'medyar-nursing-services' ); ?></button>
									<button type="button" class="mns-chip" role="radio" aria-checked="false" data-value="elder"><?php echo esc_html__( 'سالمند', 'medyar-nursing-services' ); ?></button>
								</div>
							</div>
							<div class="mns-field-group">
								<p class="mns-field-block__label"><?php echo esc_html__( 'جنسیت کاربر', 'medyar-nursing-services' ); ?><span class="mns-req" aria-hidden="true">*</span></p>
								<div class="mns-chip-row" role="radiogroup" data-mns-patient-gender-chips>
									<button type="button" class="mns-chip" role="radio" aria-checked="false" data-value="female"><?php echo esc_html__( 'زن', 'medyar-nursing-services' ); ?></button>
									<button type="button" class="mns-chip" role="radio" aria-checked="false" data-value="male"><?php echo esc_html__( 'مرد', 'medyar-nursing-services' ); ?></button>
								</div>
							</div>
						</div>
						<div class="mns-ow-ptphone">
							<label class="mns-field-block">
								<span class="mns-field-block__label"><?php echo esc_html__( 'شماره تماس بیمار', 'medyar-nursing-services' ); ?><span class="mns-field-block__opt"><?php echo esc_html__( 'اختیاری', 'medyar-nursing-services' ); ?></span></span>
								<span class="arp-field-block__control">
									<span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( 'phone' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									<input type="text" name="new_patient_phone" data-mns-iran-mobile inputmode="tel" dir="ltr" placeholder="۰۹۱۲ ۱۲۳ ۴۵۶۷" autocomplete="off">
								</span>
							</label>
							<label class="mns-ow-ptphone__call">
								<input type="checkbox" name="new_patient_call" value="1">
								<span><?php echo esc_html__( 'برای هماهنگی در مورد سفارش با این شماره تماس گرفته شود.', 'medyar-nursing-services' ); ?></span>
							</label>
						</div>
					</div>

					</div></div>
					<div class="mns-ow-phone">
						<label class="mns-field-block">
							<span class="mns-field-block__label"><?php echo esc_html__( 'شماره تماس', 'medyar-nursing-services' ); ?><span class="mns-req" aria-hidden="true">*</span></span>
							<span class="arp-field-block__control arp-field-block__control--phone">
								<span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( 'phone' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<input type="text" name="phone" data-mns-iran-mobile required inputmode="tel" dir="ltr" placeholder="۰۹۱۲ ۱۲۳ ۴۵۶۷" autocomplete="tel" value="<?php echo esc_attr( MNS_Format::mobile( $phone ) ); ?>">
							</span>
						</label>
					</div>
					<p class="mns-ow-phone-warn" data-mns-phone-warn role="status" hidden><span aria-hidden="true"><?php echo $ico( 'alert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><span>دیگر برای هماهنگی با این شماره تماس گرفته نخواهد شد.</span></p>
						</div>
					</div>
					</div>

					<h3 class="mns-step__group"><span><?php echo esc_html__( 'مکان و زمان', 'medyar-nursing-services' ); ?></span></h3>

						<div class="mns-form-row--2">
							<label class="mns-field-block">
								<span class="mns-field-block__label"><?php echo esc_html__( 'استان', 'medyar-nursing-services' ); ?><span class="mns-req" aria-hidden="true">*</span><span class="mns-field-block__opt"><?php echo esc_html__( 'جستجو کنید', 'medyar-nursing-services' ); ?></span></span>
								<span class="arp-field-block__control arp-field-block__control--select">
									<span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( 'map-pin' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									<select class="arp-select-native" name="province_id" data-mns-select data-mns-prov data-mns-select-search required>
										<option value=""><?php echo esc_html__( 'انتخاب کنید', 'medyar-nursing-services' ); ?></option>
										<?php foreach ( $provinces as $p ) : ?>
											<?php $prov_code = (string) ( $p['code'] ?? '' ); ?>
											<option value="<?php echo esc_attr( $prov_code ); ?>"<?php selected( $prov_code, $saved_prov ); ?>><?php echo esc_html( (string) ( $p['name'] ?? '' ) ); ?></option>
										<?php endforeach; ?>
									</select>
									<span class="arp-field-block__chevron" aria-hidden="true"><?php echo $ico( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								</span>
							</label>
							<label class="mns-field-block">
								<span class="mns-field-block__label"><?php echo esc_html__( 'شهر', 'medyar-nursing-services' ); ?><span class="mns-req" aria-hidden="true">*</span><span class="mns-field-block__opt"><?php echo esc_html__( 'جستجو کنید', 'medyar-nursing-services' ); ?></span></span>
								<span class="arp-field-block__control arp-field-block__control--select">
									<span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									<select class="arp-select-native" name="city_id" data-mns-select data-mns-city data-mns-select-search required disabled>
										<option value=""><?php echo esc_html__( 'ابتدا استان را انتخاب کنید', 'medyar-nursing-services' ); ?></option>
									</select>
									<span class="arp-field-block__chevron" aria-hidden="true"><?php echo $ico( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								</span>
							</label>
						</div>

						<div data-mns-area-wrap hidden>
							<div class="mns-form-row--2" data-mns-area-select-wrap>
								<label class="mns-field-block">
									<span class="mns-field-block__label"><?php echo esc_html__( 'منطقه', 'medyar-nursing-services' ); ?><span class="mns-req" aria-hidden="true">*</span></span>
									<span class="arp-field-block__control arp-field-block__control--select">
										<span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( 'map-pin' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
										<select class="arp-select-native" name="area_id" data-mns-select data-mns-area>
											<option value=""><?php echo esc_html__( 'انتخاب کنید', 'medyar-nursing-services' ); ?></option>
										</select>
										<span class="arp-field-block__chevron" aria-hidden="true"><?php echo $ico( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									</span>
								</label>
							</div>
							<div class="mns-nvl__districts" data-mns-area-dcard-wrap hidden></div>
						</div>

					<div class="mns-ow-manual mns-alert mns-alert--info" data-mns-manual-step1-notice<?php echo $manual_category ? '' : ' hidden'; ?>>
						<span class="mns-alert__ico" aria-hidden="true"><?php echo $ico( 'info' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<p><?php echo esc_html__( 'برای این خدمت همکاران ما با شما هماهنگ می‌کنند؛ انتخاب تاریخ و ساعت اختیاری است.', 'medyar-nursing-services' ); ?></p>
					</div>

					<?php
					// «فوری» is the default (owner, 2026-12-01): only «arrive by» today; «زمان‌بندی» opens date + shift.
					$urgent_times = MNS_Urgent::options();
					$urgent_open  = ! empty( $urgent_times );
					?>
					<div class="mns-ow-when" data-mns-when-wrap>
						<p class="mns-field-block__label"><?php echo esc_html__( 'زمان مراجعه', 'medyar-nursing-services' ); ?><span class="mns-req" aria-hidden="true">*</span></p>
						<input type="hidden" name="when_mode" value="<?php echo $urgent_open ? 'urgent' : 'schedule'; ?>" data-mns-when-mode>
						<div class="mns-nurse-gender mns-ow-when__cards" role="radiogroup" aria-label="<?php echo esc_attr__( 'زمان مراجعه', 'medyar-nursing-services' ); ?>" data-mns-when-cards>
							<button type="button" class="mns-nurse-gender__card<?php echo $urgent_open ? ' is-selected' : ''; ?>" role="radio" aria-checked="<?php echo $urgent_open ? 'true' : 'false'; ?>" data-value="urgent"<?php echo $urgent_open ? '' : ' disabled'; ?>>
								<span class="mns-nurse-gender__ico" aria-hidden="true"><?php echo $ico( 'clock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<span class="mns-nurse-gender__text"><strong><?php echo esc_html__( 'سفارش فوری', 'medyar-nursing-services' ); ?></strong><em class="mns-ow-when__note"><?php echo $urgent_open ? esc_html__( 'در سریع‌ترین زمان ممکن', 'medyar-nursing-services' ) : esc_html__( 'برای امروز دیگر وقتی نمانده', 'medyar-nursing-services' ); ?></em></span>
							</button>
							<button type="button" class="mns-nurse-gender__card<?php echo $urgent_open ? '' : ' is-selected'; ?>" role="radio" aria-checked="<?php echo $urgent_open ? 'false' : 'true'; ?>" data-value="schedule">
								<span class="mns-nurse-gender__ico" aria-hidden="true"><?php echo $ico( 'calendar' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<span class="mns-nurse-gender__text"><strong><?php echo esc_html__( 'زمان‌بندی', 'medyar-nursing-services' ); ?></strong><em class="mns-ow-when__note"><?php echo esc_html__( 'انتخاب روز و شیفت', 'medyar-nursing-services' ); ?></em></span>
							</button>
						</div>
						<div class="mns-ow-when__urgent" data-mns-urgent-wrap<?php echo $urgent_open ? '' : ' hidden'; ?>>
							<?php /* Arrive-by: one button per time (earliest first and chosen by default); the select below keeps the form value. */ ?>
							<div class="mns-field-block mns-ow-times-field">
								<span class="mns-field-block__label" id="mns-ow-times-label"><?php echo esc_html__( 'پرستار تا چه ساعتی برسد؟', 'medyar-nursing-services' ); ?><span class="mns-req" aria-hidden="true">*</span></span>
								<select class="mns-ow-times__native" name="arrive_by" data-mns-arrive-by tabindex="-1" aria-labelledby="mns-ow-times-label">
									<option value=""><?php echo esc_html__( 'انتخاب کنید', 'medyar-nursing-services' ); ?></option>
									<?php foreach ( $urgent_times as $ut_i => $ut ) : ?>
										<option value="<?php echo esc_attr( $ut ); ?>"<?php selected( 0, $ut_i ); ?>><?php echo esc_html( MNS_Format::digits( $ut ) ); ?></option>
									<?php endforeach; ?>
								</select>
								<div class="mns-ow-times" role="radiogroup" aria-labelledby="mns-ow-times-label" data-mns-arrive-times>
									<?php foreach ( $urgent_times as $ut_i => $ut ) : ?>
										<button type="button" class="mns-ow-times__btn<?php echo 0 === $ut_i ? ' is-selected' : ''; ?>" role="radio" aria-checked="<?php echo 0 === $ut_i ? 'true' : 'false'; ?>" tabindex="<?php echo 0 === $ut_i ? '0' : '-1'; ?>" data-value="<?php echo esc_attr( $ut ); ?>">
											<b><?php echo esc_html( MNS_Format::digits( $ut ) ); ?></b>
											<?php if ( 0 === $ut_i ) : ?>
												<small><?php echo esc_html__( 'زودترین', 'medyar-nursing-services' ); ?></small>
											<?php endif; ?>
										</button>
									<?php endforeach; ?>
								</div>
							</div>
							<p class="mns-field-hint mns-field-hint--plain"><?php echo esc_html__( 'همکاران ما سفارش فوری را همان لحظه بررسی می‌کنند و پرستار را برایتان تعیین می‌کنند.', 'medyar-nursing-services' ); ?></p>
						</div>
					</div>

					<div class="mns-ow-datetime" data-mns-datetime-wrap<?php echo $urgent_open ? ' hidden' : ''; ?>>
					<div class="mns-form-row--2">
						<label class="mns-field-block">
							<span class="mns-field-block__label"><?php echo esc_html__( 'تاریخ', 'medyar-nursing-services' ); ?><span class="mns-req" data-mns-date-req aria-hidden="true">*</span></span>
							<span class="arp-field-block__control" data-mns-date-anchor>
								<span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( 'calendar' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<input type="text" data-mns-date-input readonly autocomplete="off" dir="ltr" inputmode="numeric" placeholder="<?php echo esc_attr__( '۱۴۰۵/۰۸/۲۰', 'medyar-nursing-services' ); ?>">
							</span>
							<span class="mns-field-block__help" data-mns-date-hint></span>
						</label>
						<label class="mns-field-block">
							<span class="mns-field-block__label"><?php echo esc_html__( 'ساعت', 'medyar-nursing-services' ); ?><span class="mns-req" data-mns-time-req aria-hidden="true">*</span></span>
							<span class="arp-field-block__control arp-field-block__control--select">
								<span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( 'clock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<select class="arp-select-native" name="preferred_time" data-mns-select data-mns-slot-icons data-mns-time-value required>
									<option value=""><?php echo esc_html__( 'انتخاب کنید', 'medyar-nursing-services' ); ?></option>
								</select>
								<span class="arp-field-block__chevron" aria-hidden="true"><?php echo $ico( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							</span>
						</label>
					</div>
					</div>

					<?php require MNS_PLUGIN_DIR . 'public/views/patient/preferred-nurse.php'; ?>

					<p class="mns-field-block__label"><?php echo esc_html__( 'جنسیت پرستار', 'medyar-nursing-services' ); ?><span class="mns-req" aria-hidden="true">*</span></p>
					<div class="mns-nurse-gender" role="radiogroup" data-mns-nurse-gender-cards>
						<button type="button" class="mns-nurse-gender__card" role="radio" aria-checked="false" data-value="female">
							<span class="mns-nurse-gender__ico" aria-hidden="true">
								<img class="mns-nurse-gender__avatar" src="<?php echo esc_url( MNS_Nurse_Avatar::default_url( 'female' ) ); ?>" alt="" width="40" height="40" decoding="async" />
							</span>
							<span class="mns-nurse-gender__text"><strong><?php echo esc_html__( 'پرستار خانم', 'medyar-nursing-services' ); ?></strong><em class="mns-nurse-gender__note" data-mns-gender-note hidden><?php echo esc_html__( 'فعلاً موجود نیست', 'medyar-nursing-services' ); ?></em></span>
						</button>
						<button type="button" class="mns-nurse-gender__card" role="radio" aria-checked="false" data-value="male">
							<span class="mns-nurse-gender__ico" aria-hidden="true">
								<img class="mns-nurse-gender__avatar" src="<?php echo esc_url( MNS_Nurse_Avatar::default_url( 'male' ) ); ?>" alt="" width="40" height="40" decoding="async" />
							</span>
							<span class="mns-nurse-gender__text"><strong><?php echo esc_html__( 'پرستار آقا', 'medyar-nursing-services' ); ?></strong><em class="mns-nurse-gender__note" data-mns-gender-note hidden><?php echo esc_html__( 'فعلاً موجود نیست', 'medyar-nursing-services' ); ?></em></span>
						</button>
					</div>
					<p class="mns-field-hint mns-field-hint--warn"><span aria-hidden="true"><?php echo $ico( 'alert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><span class="mns-field-hint__txt"><?php echo esc_html__( 'این انتخاب قطعی است و فقط پرستاری با همین جنسیت اعزام می‌شود.', 'medyar-nursing-services' ); ?></span></p>

					<div class="mns-avail" data-mns-avail-gender hidden></div>

					<div class="mns-ow-geo" data-mns-geo data-state="nocity">
						<p class="mns-field-block__label"><?php echo esc_html__( 'موقعیت روی نقشه', 'medyar-nursing-services' ); ?><span class="mns-field-block__opt"><?php echo esc_html__( 'اختیاری', 'medyar-nursing-services' ); ?></span></p>
						<div class="mns-ow-geo__box">
							<span class="mns-ow-geo__ico" aria-hidden="true"><?php echo $ico( 'map-pin' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<span class="mns-ow-geo__text" role="status" aria-live="polite">
								<strong data-mns-geo-title></strong>
								<small data-mns-geo-sub></small>
							</span>
							<span class="mns-ow-geo__actions">
								<button type="button" class="mns-ow-geo__btn mns-ow-geo__btn--main" data-mns-geo-open="locate"><?php echo $ico( 'crosshair' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php echo esc_html__( 'موقعیت فعلی من', 'medyar-nursing-services' ); ?></span></button>
								<button type="button" class="mns-ow-geo__btn" data-mns-geo-open="map"><?php echo $ico( 'map-pin' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span data-mns-geo-map-label><?php echo esc_html__( 'انتخاب روی نقشه', 'medyar-nursing-services' ); ?></span></button>
								<button type="button" class="mns-ow-geo__btn mns-ow-geo__btn--trash" data-mns-geo-remove aria-label="<?php echo esc_attr__( 'حذف موقعیت', 'medyar-nursing-services' ); ?>" hidden><?php echo $ico( 'trash' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
							</span>
						</div>
						<div class="mns-ow-geo__moved" data-mns-geo-moved hidden>
							<span><?php echo esc_html__( 'نشانی تغییر کرده است. موقعیت روی نقشه هنوز همان‌جاست؟', 'medyar-nursing-services' ); ?></span>
							<button type="button" class="mns-ow-geo__btn" data-mns-geo-keep><span><?php echo esc_html__( 'بله، همان است', 'medyar-nursing-services' ); ?></span></button>
							<button type="button" class="mns-ow-geo__btn mns-ow-geo__btn--main" data-mns-geo-open="map"><span><?php echo esc_html__( 'ویرایش موقعیت', 'medyar-nursing-services' ); ?></span></button>
						</div>
					</div>

					<label class="mns-field-block">
						<span class="mns-field-block__label"><?php echo esc_html__( 'آدرس دقیق', 'medyar-nursing-services' ); ?><span class="mns-req" aria-hidden="true">*</span></span>
						<span class="arp-field-block__control arp-field-block__control--area">
							<textarea name="address" rows="3" required maxlength="400" placeholder="<?php echo esc_attr__( 'خیابان، کوچه، پلاک، واحد', 'medyar-nursing-services' ); ?>"><?php echo esc_textarea( (string) ( $saved_geo['address'] ?? '' ) ); ?></textarea>
						</span>
					</label>
					<p class="mns-field-hint mns-field-hint--plain"><?php echo esc_html__( 'آدرس دقیق موقعیت شما جهت تسریع فرآیند پیدا کردن آدرس توسط پرستار.', 'medyar-nursing-services' ); ?></p>

					<div class="mns-step__nav">
						<?php if ( $catalog_wizard ) : ?>
						<button type="button" class="mns-btn-outline mns-btn-outline--back" data-mns-step-prev>
							<span class="mns-btn-ico mns-btn-ico--back" aria-hidden="true"><?php echo $ico( 'chevron' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<span><?php echo esc_html__( 'بازگشت', 'medyar-nursing-services' ); ?></span>
						</button>
						<?php endif; ?>
						<button type="button" class="mns-submit-btn" data-mns-step-next data-mns-step-1-next>
							<span><?php echo esc_html__( 'ادامه، جزئیات خدمت', 'medyar-nursing-services' ); ?></span>
							<span class="mns-btn-ico" aria-hidden="true"><?php echo $ico( 'chevron' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						</button>
					</div>
				</section>

				<?php /* ============ Service details (serum and/or rx/notes) ============ */ ?>
				<?php $details_step_icon = $catalog_wizard ? 'activity' : 'droplet'; ?>
				<section class="mns-step is-hidden" data-mns-step="<?php echo esc_attr( (string) $step_details ); ?>" hidden aria-hidden="true" aria-labelledby="mns-ow-step-<?php echo esc_attr( (string) $step_details ); ?>">
					<header class="mns-step__head">
						<span class="mns-step__title-ico" aria-hidden="true"><?php echo $ico( $details_step_icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<div>
							<h2 id="mns-ow-step-<?php echo esc_attr( (string) $step_details ); ?>" class="mns-step__title"><?php echo esc_html__( 'جزئیات خدمت', 'medyar-nursing-services' ); ?></h2>
							<p class="mns-step__sub"><?php echo esc_html( $catalog_wizard ? __( 'نسخه و توضیحات تکمیلی را در صورت نیاز وارد کنید.', 'medyar-nursing-services' ) : __( 'موارد انتخاب‌شده پیش‌فرض‌اند؛ اگر درست نیست تغییر دهید.', 'medyar-nursing-services' ) ); ?></p>
						</div>
					</header>
					<?php /* Questions the selected services ask (admin «فرم سفارش کاربر»); filled by public.js from data-mns-categories. */ ?>
					<div class="mns-ow-questions" data-mns-svc-questions hidden></div>

					<?php if ( $catalog_wizard ) : ?>
					<div class="mns-ow-manual mns-alert mns-alert--info" data-mns-manual-notice<?php echo $manual_category ? '' : ' hidden'; ?>>
						<span class="mns-alert__ico" aria-hidden="true"><?php echo $ico( 'info' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<p><?php echo esc_html__( 'برای این خدمت همکاران ما با شما هماهنگ می‌کنند.', 'medyar-nursing-services' ); ?></p>
					</div>
					<div class="mns-field-group mns-svcd__rx">
						<p class="mns-field-block__label"><?php echo esc_html__( 'عکس نسخه پزشک', 'medyar-nursing-services' ); ?><span class="mns-field-block__opt" data-mns-rx-tag><?php echo esc_html__( 'اختیاری', 'medyar-nursing-services' ); ?></span></p>
						<div class="mns-upload mns-upload--multi" data-mns-upload data-mns-rx-max="5">
							<input type="file" id="mns-rx-file-cat" name="prescription_cat[]" accept="image/*" class="screen-reader-text" data-mns-prescription-file multiple>
							<div class="mns-upload__empty" data-mns-upload-empty>
								<span class="mns-upload__ico" aria-hidden="true"><?php echo $ico( 'camera' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<span class="mns-upload__text"><?php echo esc_html__( 'می‌توانید چند عکس از نسخه اضافه کنید. اگر نسخه ندارید، پرستار هماهنگی می‌کند.', 'medyar-nursing-services' ); ?></span>
								<label class="mns-upload__btn" for="mns-rx-file-cat"><?php echo esc_html__( 'افزودن عکس', 'medyar-nursing-services' ); ?></label>
							</div>
							<ul class="mns-upload__list" data-mns-upload-list hidden></ul>
							<div class="mns-upload__more" data-mns-upload-more hidden>
								<label class="mns-upload__btn" for="mns-rx-file-cat"><?php echo esc_html__( 'افزودن عکس دیگر', 'medyar-nursing-services' ); ?></label>
								<span class="mns-upload__limit" data-mns-upload-limit></span>
							</div>
						</div>
					</div>
					<label class="mns-field-block">
						<span class="mns-field-block__label"><?php echo esc_html__( 'توضیحات تکمیلی', 'medyar-nursing-services' ); ?><span class="mns-field-block__opt"><?php echo esc_html__( 'اختیاری', 'medyar-nursing-services' ); ?></span></span>
						<span class="arp-field-block__control arp-field-block__control--area">
							<textarea name="notes" rows="3" maxlength="400" data-mns-notes placeholder="<?php echo esc_attr__( 'مثلاً: طبقه چهار است و آسانسور ندارد.', 'medyar-nursing-services' ); ?>"></textarea>
							<span class="mns-field-block__count" data-mns-notes-count aria-hidden="true">۰ / ۴۰۰</span>
						</span>
					</label>
					<?php endif; ?>

					<div class="mns-svcd__panel" data-mns-serum-fallback<?php echo $use_catalog ? ' hidden' : ''; ?><?php echo $use_catalog ? ' aria-hidden="true"' : ''; ?>>
						<div class="mns-form-row--2">
								<label class="mns-field-block">
									<span class="mns-field-block__label"><?php echo esc_html__( 'نوع سرم', 'medyar-nursing-services' ); ?></span>
									<span class="arp-field-block__control arp-field-block__control--select">
										<span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( 'droplet' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
										<select class="arp-select-native" name="serum_type" data-mns-select data-mns-serum-type>
											<?php foreach ( $serum_types as $st ) : ?>
												<option value="<?php echo esc_attr( (string) $st ); ?>"><?php echo esc_html( (string) $st ); ?></option>
											<?php endforeach; ?>
										</select>
										<span class="arp-field-block__chevron" aria-hidden="true"><?php echo $ico( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									</span>
								</label>
								<div class="mns-field-block">
									<span class="mns-field-block__label"><?php echo esc_html__( 'تعداد سرم', 'medyar-nursing-services' ); ?></span>
									<div class="mns-qty" data-mns-stepper="serum" data-min="1" data-max="9">
										<button type="button" class="mns-qty__btn" data-step="plus" aria-label="<?php echo esc_attr__( 'افزایش', 'medyar-nursing-services' ); ?>"><?php echo $ico( 'plus' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
										<span class="mns-qty__val" data-step-val><?php echo esc_html( MNS_Format::digits( '2' ) ); ?></span>
										<button type="button" class="mns-qty__btn mns-qty__btn--minus" data-step="minus" aria-label="<?php echo esc_attr__( 'کاهش', 'medyar-nursing-services' ); ?>"><?php echo $ico( 'plus' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
									</div>
								</div>
							</div>

							<div class="mns-form-row--2">
								<div class="mns-field-group">
									<p class="mns-field-block__label"><?php echo esc_html__( 'دسترسی رگ', 'medyar-nursing-services' ); ?></p>
									<div class="mns-chip-row" role="radiogroup" data-mns-vein-chips>
										<?php foreach ( $vein_opts as $vo ) : ?>
											<button type="button" class="mns-chip" role="radio" aria-checked="false" data-value="<?php echo esc_attr( (string) ( $vo['value'] ?? '' ) ); ?>"><?php echo esc_html( (string) ( $vo['label'] ?? '' ) ); ?></button>
										<?php endforeach; ?>
									</div>
								</div>
								<div class="mns-field-group">
									<p class="mns-field-block__label"><?php echo esc_html__( 'سابقه حساسیت دارویی', 'medyar-nursing-services' ); ?></p>
									<div class="mns-chip-row" role="radiogroup" data-mns-allergy-chips>
										<?php foreach ( $allergy_opts as $ao ) : ?>
											<button type="button" class="mns-chip" role="radio" aria-checked="false" data-value="<?php echo esc_attr( (string) ( $ao['value'] ?? '' ) ); ?>"><?php echo esc_html( (string) ( $ao['label'] ?? '' ) ); ?></button>
										<?php endforeach; ?>
									</div>
								</div>
							</div>

							<div class="mns-collapse" data-mns-allergy-collapse>
								<div class="mns-collapse__inner">
									<label class="mns-field-block">
										<span class="mns-field-block__label"><?php echo esc_html__( 'به چه دارو یا ماده‌ای حساسیت دارید؟', 'medyar-nursing-services' ); ?><span class="mns-req" aria-hidden="true">*</span></span>
										<span class="arp-field-block__control">
											<input type="text" name="allergy_detail" maxlength="120" autocomplete="off" data-mns-allergy-detail placeholder="<?php echo esc_attr__( 'مثلاً پنی‌سیلین', 'medyar-nursing-services' ); ?>">
										</span>
									</label>
								</div>
							</div>

							<div class="mns-field-group mns-svcd__rx">
								<p class="mns-field-block__label"><?php echo esc_html__( 'عکس نسخه پزشک', 'medyar-nursing-services' ); ?><span class="mns-field-block__opt" data-mns-rx-tag><?php echo esc_html__( 'اختیاری', 'medyar-nursing-services' ); ?></span></p>
								<div class="mns-upload mns-upload--multi" data-mns-upload data-mns-rx-max="5">
									<input type="file" id="mns-rx-file" name="prescription[]" accept="image/*" class="screen-reader-text" data-mns-prescription-file multiple>
									<div class="mns-upload__empty" data-mns-upload-empty>
										<span class="mns-upload__ico" aria-hidden="true"><?php echo $ico( 'camera' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
										<span class="mns-upload__text"><?php echo esc_html__( 'می‌توانید چند عکس از نسخه اضافه کنید. اگر نسخه ندارید، پرستار هماهنگی می‌کند.', 'medyar-nursing-services' ); ?></span>
										<label class="mns-upload__btn" for="mns-rx-file"><?php echo esc_html__( 'افزودن عکس', 'medyar-nursing-services' ); ?></label>
									</div>
									<ul class="mns-upload__list" data-mns-upload-list hidden></ul>
									<div class="mns-upload__more" data-mns-upload-more hidden>
										<label class="mns-upload__btn" for="mns-rx-file"><?php echo esc_html__( 'افزودن عکس دیگر', 'medyar-nursing-services' ); ?></label>
										<span class="mns-upload__limit" data-mns-upload-limit></span>
									</div>
								</div>
							</div>

							<label class="mns-field-block">
								<span class="mns-field-block__label"><?php echo esc_html__( 'توضیحات تکمیلی', 'medyar-nursing-services' ); ?><span class="mns-field-block__opt"><?php echo esc_html__( 'اختیاری', 'medyar-nursing-services' ); ?></span></span>
								<span class="arp-field-block__control arp-field-block__control--area">
									<textarea name="notes" rows="3" maxlength="400" data-mns-notes placeholder="<?php echo esc_attr__( 'مثلاً: طبقه چهار است و آسانسور ندارد.', 'medyar-nursing-services' ); ?>"></textarea>
									<span class="mns-field-block__count" data-mns-notes-count aria-hidden="true">۰ / ۴۰۰</span>
								</span>
							</label>
					</div>

					<div class="mns-step__nav">
						<button type="button" class="mns-btn-outline mns-btn-outline--back" data-mns-step-prev>
							<span class="mns-btn-ico mns-btn-ico--back" aria-hidden="true"><?php echo $ico( 'chevron' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<span><?php echo esc_html__( 'بازگشت', 'medyar-nursing-services' ); ?></span>
						</button>
						<button type="button" class="mns-submit-btn" data-mns-step-next>
							<span><?php echo esc_html__( 'ادامه، بازبینی', 'medyar-nursing-services' ); ?></span>
							<span class="mns-btn-ico" aria-hidden="true"><?php echo $ico( 'chevron' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						</button>
					</div>
				</section>

				<?php /* ============ Review, repeat, confirm ============ */ ?>
				<section class="mns-step is-hidden" data-mns-step="<?php echo esc_attr( (string) $step_review ); ?>" hidden aria-hidden="true" aria-labelledby="mns-ow-step-<?php echo esc_attr( (string) $step_review ); ?>">
					<header class="mns-step__head">
						<span class="mns-step__title-ico" aria-hidden="true"><?php echo $ico( 'checklist' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<div>
							<h2 id="mns-ow-step-<?php echo esc_attr( (string) $step_review ); ?>" class="mns-step__title"><?php echo esc_html__( 'یک بار همه‌چیز را ببینید', 'medyar-nursing-services' ); ?></h2>
							<p class="mns-step__sub"><?php echo esc_html__( 'هر بخش را با آیکن مداد می‌توانید عوض کنید.', 'medyar-nursing-services' ); ?></p>
						</div>
					</header>

					<?php
					/* One cell of the review grid: tinted icon, label, pencil (edit) on one line; the value under them. */
					$review_cell = static function ( string $key, string $label, string $icon, string $tone, int $edit_step ) use ( $ico ): void {
						?>
						<div class="mns-rv__cell mns-rv__cell--<?php echo esc_attr( $tone ); ?>">
							<div class="mns-rv__cell-head">
								<span class="mns-rv__cell-ico" aria-hidden="true"><?php echo $ico( $icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<span class="mns-rv__cell-label"><?php echo esc_html( $label ); ?></span>
								<button type="button" class="mns-rv__edit" data-mns-review-edit="<?php echo esc_attr( (string) $edit_step ); ?>" data-mns-review-focus="<?php echo esc_attr( $key ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: row label */ __( 'ویرایش %s', 'medyar-nursing-services' ), $label ) ); ?>">
									<?php echo $ico( 'edit' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								</button>
							</div>
							<strong class="mns-rv__val" data-mns-review-val="<?php echo esc_attr( $key ); ?>">—</strong>
						</div>
						<?php
					};
					?>
					<div class="mns-review mns-rv" data-mns-review aria-live="polite">
						<div class="mns-rv__head">
							<div class="mns-rv__head-brand">
								<span class="mns-rv__head-ico" aria-hidden="true"><?php echo $ico( ! empty( $primary_category['slug'] ) ? MNS_Services::category_icon( (string) $primary_category['slug'] ) : 'droplet' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<p class="mns-rv__title" data-mns-review-title><?php echo esc_html( ! empty( $primary_category['label'] ) ? (string) $primary_category['label'] : $svc_name ); ?></p>
							</div>
							<p class="mns-rv__sub" data-mns-review-val="headline">—</p>
							<div class="mns-rv__price">
								<small><?php echo esc_html__( 'بازه‌ی قیمت', 'medyar-nursing-services' ); ?></small>
								<strong data-mns-review-price><?php echo esc_html( $price_txt ); ?> <span><?php echo esc_html__( 'تومان', 'medyar-nursing-services' ); ?></span></strong>
							</div>
						</div>
						<div class="mns-rv__grid">
							<?php $review_cell( 'patient', __( 'کاربر', 'medyar-nursing-services' ), 'user', 'blue', $review_edit_pt ); ?>
							<?php $review_cell( 'time', __( 'زمان', 'medyar-nursing-services' ), 'calendar', 'amber', $review_edit_pt ); ?>
							<?php $review_cell( 'address', __( 'آدرس', 'medyar-nursing-services' ), 'map-pin', 'green', $review_edit_pt ); ?>
							<?php $review_cell( 'nurse', __( 'جنسیت پرستار', 'medyar-nursing-services' ), 'shield', 'violet', $review_edit_pt ); ?>
						</div>
						<div class="mns-rv__cell mns-rv__cell--teal mns-rv__cell--wide">
							<div class="mns-rv__cell-head">
								<span class="mns-rv__cell-ico" aria-hidden="true"><?php echo $ico( 'sliders' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<span class="mns-rv__cell-label"><?php echo esc_html__( 'جزئیات خدمت', 'medyar-nursing-services' ); ?></span>
								<button type="button" class="mns-rv__edit" data-mns-review-edit="<?php echo esc_attr( (string) $review_edit_svc ); ?>" aria-label="<?php echo esc_attr__( 'ویرایش جزئیات خدمت', 'medyar-nursing-services' ); ?>">
									<?php echo $ico( 'edit' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								</button>
							</div>
							<ul class="mns-rv__svcs" data-mns-review-svcs></ul>
							<span class="mns-review__tags" data-mns-review-tags></span>
						</div>
					</div>

					<div class="mns-switch-row">
						<span class="mns-switch-row__ico" aria-hidden="true"><?php echo $ico( 'repeat' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span class="mns-switch-row__text"><strong><?php echo esc_html__( 'این خدمت تکرار شود', 'medyar-nursing-services' ); ?></strong><small><?php echo esc_html__( 'با روشن کردن، هر چند وقت و چند بار را انتخاب می‌کنید.', 'medyar-nursing-services' ); ?></small></span>
						<button type="button" class="mns-switch" data-mns-switch data-mns-recurring-switch aria-pressed="false" aria-label="<?php echo esc_attr__( 'تکرار خدمت', 'medyar-nursing-services' ); ?>"></button>
					</div>
					<div class="mns-collapse" data-mns-recurring-collapse>
						<div class="mns-collapse__inner">
							<div class="mns-recurring">
								<div class="mns-form-row--2">
									<label class="mns-field-block">
										<span class="mns-field-block__label"><?php echo esc_html__( 'هر چند وقت', 'medyar-nursing-services' ); ?></span>
										<span class="arp-field-block__control arp-field-block__control--select">
											<span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( 'repeat' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
											<select class="arp-select-native" name="recurring_pattern" data-mns-select data-mns-rep-pattern>
												<option value="weekly"><?php echo esc_html__( 'هر هفته', 'medyar-nursing-services' ); ?></option>
												<option value="every_other"><?php echo esc_html__( 'یک‌روز در میان', 'medyar-nursing-services' ); ?></option>
												<option value="daily"><?php echo esc_html__( 'هر روز', 'medyar-nursing-services' ); ?></option>
											</select>
											<span class="arp-field-block__chevron" aria-hidden="true"><?php echo $ico( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
										</span>
									</label>
									<div class="mns-field-block">
										<span class="mns-field-block__label"><?php echo esc_html__( 'تعداد تکرار', 'medyar-nursing-services' ); ?></span>
										<div class="mns-qty" data-mns-stepper="repeat" data-min="2" data-max="30">
											<button type="button" class="mns-qty__btn" data-step="plus" aria-label="<?php echo esc_attr__( 'افزایش', 'medyar-nursing-services' ); ?>"><?php echo $ico( 'plus' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
											<span class="mns-qty__val" data-step-val><?php echo esc_html( MNS_Format::digits( '4' ) ); ?></span>
											<button type="button" class="mns-qty__btn mns-qty__btn--minus" data-step="minus" aria-label="<?php echo esc_attr__( 'کاهش', 'medyar-nursing-services' ); ?>"><?php echo $ico( 'plus' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
										</div>
										<input type="hidden" name="recurring_count" value="4" data-mns-rep-count>
									</div>
								</div>
								<div class="mns-recurring__sum" aria-live="polite">
									<strong class="mns-recurring__line" data-mns-rep-line></strong>
									<div class="mns-recurring__dates" data-mns-rep-dates></div>
									<span class="mns-recurring__cost" data-mns-rep-cost></span>
									<span class="mns-recurring__cost"><?php echo esc_html__( 'سفارش هر نوبت ۳ روز قبل از آن ثبت می‌شود و در «خدمات دوره‌ای» می‌توانید آن را متوقف کنید.', 'medyar-nursing-services' ); ?></span>
								</div>
							</div>
						</div>
					</div>

					<div class="mns-verify" data-mns-verify>
						<div class="mns-collapse is-open" data-mns-verify-ok-collapse>
							<div class="mns-collapse__inner">
								<p class="mns-verify__ok"><span class="mns-verify__ok-ico" aria-hidden="true"><?php echo $ico( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><span><?php echo esc_html__( 'شماره‌ی', 'medyar-nursing-services' ); ?> <strong dir="ltr" data-mns-verify-phone></strong> <?php echo esc_html__( 'تأیید شده است.', 'medyar-nursing-services' ); ?></span></p>
							</div>
						</div>
						<div class="mns-collapse" data-mns-otp-collapse>
							<div class="mns-collapse__inner">
								<div class="mns-otp" data-mns-otp>
									<div>
										<p class="mns-otp__title"><?php echo esc_html__( 'شماره‌ی جدید را تأیید کنید', 'medyar-nursing-services' ); ?></p>
										<p class="mns-otp__sent"><?php echo esc_html__( 'کد چهار رقمی را به', 'medyar-nursing-services' ); ?> <strong dir="ltr" data-mns-otp-phone></strong> <?php echo esc_html__( 'می‌فرستیم.', 'medyar-nursing-services' ); ?></p>
									</div>
									<div class="mns-otp__send">
										<button type="button" class="mns-btn-outline" data-mns-otp-send><?php echo esc_html__( 'ارسال کد', 'medyar-nursing-services' ); ?></button>
										<span class="mns-otp__timer" data-mns-otp-timer aria-live="polite"></span>
									</div>
									<div class="mns-collapse" data-mns-otp-code-collapse>
										<div class="mns-collapse__inner">
											<div class="mns-otp__boxes" data-mns-otp-boxes dir="ltr">
												<?php for ( $d = 0; $d < 4; $d++ ) : ?>
													<input type="text" class="mns-otp__digit" inputmode="numeric" autocomplete="<?php echo 0 === $d ? 'one-time-code' : 'off'; ?>" data-mns-otp-digit aria-label="<?php echo esc_attr( sprintf( /* translators: %d: digit index */ __( 'رقم %d', 'medyar-nursing-services' ), $d + 1 ) ); ?>">
												<?php endfor; ?>
											</div>
										</div>
									</div>
								</div>
							</div>
						</div>
					</div>

					<p class="mns-ow-paynote" role="note">
						<span aria-hidden="true"><?php echo $ico( 'card' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span><?php echo wp_kses( __( '<strong>پرداخت بعد از انجام خدمت</strong> و با لینک پیامکی است؛ مبلغ نهایی را قبل از پرداخت می‌بینید.', 'medyar-nursing-services' ), array( 'strong' => array() ) ); ?></span>
					</p>

					<div class="mns-step__nav">
						<button type="button" class="mns-btn-outline mns-btn-outline--back" data-mns-step-prev>
							<span class="mns-btn-ico mns-btn-ico--back" aria-hidden="true"><?php echo $ico( 'chevron' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<span><?php echo esc_html__( 'بازگشت', 'medyar-nursing-services' ); ?></span>
						</button>
						<button type="submit" class="mns-submit-btn" data-mns-order-submit>
							<span class="mns-btn-ico mns-btn-ico--lead" aria-hidden="true"><?php echo $ico( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<span><?php echo esc_html__( 'ثبت درخواست', 'medyar-nursing-services' ); ?></span>
						</button>
					</div>
				</section>
				</form>

			<div class="mns-owizard__done-card" data-mns-done-card hidden>
				<?php $render_confirm( true, $track_sample ); ?>
			</div>
		</div>

		<aside class="mns-osum" data-mns-osum aria-live="polite">
			<div class="mns-osum__how mns-how">
				<h3 class="mns-how__title"><?php echo esc_html__( 'بعد از ثبت چه می‌شود؟', 'medyar-nursing-services' ); ?></h3>
				<ol class="mns-how__steps">
					<li><span class="mns-how__num" aria-hidden="true"><?php echo $ico( 'orders' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><span><strong><?php echo esc_html__( 'ثبت درخواست', 'medyar-nursing-services' ); ?></strong><small><?php echo esc_html__( 'کد پیگیری برایتان پیامک می‌شود.', 'medyar-nursing-services' ); ?></small></span></li>
					<li><span class="mns-how__num" aria-hidden="true"><?php echo $ico( 'nurse' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><span><strong><?php echo esc_html__( 'تخصیص پرستار', 'medyar-nursing-services' ); ?></strong><small><?php echo esc_html__( 'نام پرستار را با پیامک می‌گیرید.', 'medyar-nursing-services' ); ?></small></span></li>
					<li class="mns-how__step--pay"><span class="mns-how__num" aria-hidden="true"><?php echo $ico( 'card' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><span><strong><?php echo esc_html__( 'انجام خدمت و پرداخت', 'medyar-nursing-services' ); ?></strong><small><?php echo esc_html__( 'مبلغ نهایی را قبل از پرداخت می‌بینید.', 'medyar-nursing-services' ); ?></small></span></li>
				</ol>
			</div>
		</aside>
	</div>

	<?php
	/* Map tiles can be replaced (for example with an Iranian provider) through this filter. */
	$map_tiles = (array) apply_filters(
		'mns_map_tiles',
		array(
			'url'         => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
			'attribution' => '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>',
		)
	);
	/* Search service (Nominatim format) and its backup (Photon format); an empty address turns that one off. */
	$map_search = (array) apply_filters(
		'mns_map_search',
		array(
			'url'    => 'https://nominatim.openstreetmap.org/search',
			'backup' => 'https://photon.komoot.io/api/',
		)
	);
	?>
	<div class="mns-dialog mns-geo" id="mns-geo-dialog" hidden data-mns-geo-dialog
		data-search="<?php echo esc_url( (string) ( $map_search['url'] ?? '' ) ); ?>"
		data-search-backup="<?php echo esc_url( (string) ( $map_search['backup'] ?? '' ) ); ?>"
		data-leaflet-js="<?php echo esc_url( MNS_PLUGIN_URL . 'assets/vendor/leaflet/leaflet.js?ver=1.9.4' ); ?>"
		data-leaflet-css="<?php echo esc_url( MNS_PLUGIN_URL . 'assets/vendor/leaflet/leaflet.css?ver=1.9.4' ); ?>"
		data-tiles="<?php echo esc_attr( (string) ( $map_tiles['url'] ?? '' ) ); ?>"
		data-attribution="<?php echo esc_attr( (string) ( $map_tiles['attribution'] ?? '' ) ); ?>">
		<div class="mns-dialog__backdrop" data-mns-geo-cancel></div>
		<div class="mns-dialog__panel mns-geo__panel" role="dialog" aria-modal="true" aria-labelledby="mns-geo-title" tabindex="-1">
			<header class="mns-geo__head">
				<h2 id="mns-geo-title"><?php echo esc_html__( 'موقعیت شما روی نقشه', 'medyar-nursing-services' ); ?></h2>
				<p><?php echo esc_html__( 'نقشه را جابه‌جا کنید تا نوک سنجاق روی درِ ساختمان بایستد.', 'medyar-nursing-services' ); ?></p>
			</header>
			<div class="mns-geo__body">
			<form class="mns-geo__search" role="search" data-mns-geo-search novalidate>
				<input type="search" class="mns-geo__q" data-mns-geo-q enterkeyhint="search" autocomplete="off" maxlength="120" disabled
					aria-label="<?php echo esc_attr__( 'جست‌وجوی نشانی روی نقشه', 'medyar-nursing-services' ); ?>"
					placeholder="<?php echo esc_attr__( 'جست‌وجوی خیابان، میدان یا محله', 'medyar-nursing-services' ); ?>" />
				<button type="submit" class="mns-geo__go" data-mns-geo-go disabled><?php echo $ico( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php echo esc_html__( 'جست‌وجو', 'medyar-nursing-services' ); ?></span></button>
			</form>
			<div class="mns-geo__stage">
				<div class="mns-geo__results" data-mns-geo-results hidden>
					<p class="mns-geo__results-note" data-mns-geo-results-note role="status" aria-live="polite"></p>
					<ul class="mns-geo__results-list" data-mns-geo-results-list></ul>
				</div>
				<div class="mns-geo__map" data-mns-geo-map dir="ltr"></div>
				<span class="mns-geo__pin" data-mns-geo-pin aria-hidden="true" hidden>
					<svg viewBox="0 0 32 42" width="38" height="50"><path d="M16 1C7.7 1 1 7.6 1 15.8 1 26.4 16 41 16 41s15-14.6 15-25.2C31 7.600 24.3 1 16 1z" fill="#0272b1" stroke="#fff" stroke-width="2"/><circle cx="16" cy="15.500" r="5.500" fill="#fff"/></svg>
				</span>
				<p class="mns-geo__loading" data-mns-geo-loading><?php echo esc_html__( 'در حال بارگذاری نقشه…', 'medyar-nursing-services' ); ?></p>
				<button type="button" class="mns-geo__retry" data-mns-geo-retry hidden><span><?php echo esc_html__( 'تلاش دوباره برای نقشه', 'medyar-nursing-services' ); ?></span></button>
				<button type="button" class="mns-geo__me" data-mns-geo-me><?php echo $ico( 'crosshair' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php echo esc_html__( 'موقعیت من', 'medyar-nursing-services' ); ?></span></button>
			</div>
			</div>
			<p class="mns-geo__status" data-mns-geo-status role="status" aria-live="polite"></p>
			<div class="mns-geo__actions">
				<button type="button" class="mns-geo__btn" data-mns-geo-cancel><span><?php echo esc_html__( 'بازگشت', 'medyar-nursing-services' ); ?></span></button>
				<button type="button" class="mns-geo__btn mns-geo__btn--main" data-mns-geo-confirm disabled><span><?php echo esc_html__( 'تأیید موقعیت', 'medyar-nursing-services' ); ?></span></button>
			</div>
		</div>
	</div>

	<div class="mns-owizard__mob-bar" data-mns-owizard-mob-bar>
		<div class="mns-owizard__mob-bar-meta">
			<small data-mns-mob-svc><?php echo esc_html( ! empty( $primary_category['label'] ) ? (string) $primary_category['label'] : $svc_name ); ?></small>
			<strong data-mns-mob-price><?php echo esc_html( $price_txt . ' ' . __( 'تومان', 'medyar-nursing-services' ) ); ?></strong>
		</div>
		<div class="mns-owizard__mob-bar-row">
			<button type="button" class="mns-btn-outline mns-owizard__mob-bar-back" data-mns-mob-back hidden>
				<span class="mns-btn-ico mns-btn-ico--back" aria-hidden="true"><?php echo $ico( 'chevron' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span><?php echo esc_html__( 'بازگشت', 'medyar-nursing-services' ); ?></span>
			</button>
			<button type="button" class="mns-submit-btn mns-owizard__mob-bar-btn" data-mns-mob-continue>
				<span data-mns-mob-label><?php echo esc_html__( 'ادامه', 'medyar-nursing-services' ); ?></span>
				<span class="mns-btn-ico" aria-hidden="true"><?php echo $ico( 'chevron' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			</button>
		</div>
	</div>
</div>
