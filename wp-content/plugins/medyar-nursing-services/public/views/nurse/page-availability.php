<?php
/**
 * Nurse "schedule and access" (P-06 / P-07): status + accept switch, the nurse's own monthly schedule
 * (day by day, slot by slot: "I'm not available that day / those slots"), and the working regions across Iran
 * (a province dropdown + a city dropdown, both searchable; add city by city or a whole province).
 *
 * Static UI preview cases: ok, off, away, none (`mns_case`).
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

MNS_UI::boot_icons();

$arr = static function ( $value ): array {
	return is_array( $value ) ? $value : array();
};

$use_real = MNS_Nurse_Access::is_real_panel_user( 'nurse' );

$bundle     = null;
$data       = array();
$case       = 'ok';
$slots      = array();
$days       = array();
$regions    = array();
$urgent_off = array();
$accepting  = true;
$status     = array( 'tone' => 'ok', 'text' => '', 'sub' => '' );
$live_status = null;

if ( $use_real ) {
	$bundle      = MNS_Nurse_Schedule::availability_bundle( get_current_user_id() );
	$slots       = $arr( $bundle['slots'] ?? array() );
	$days        = $arr( $bundle['days'] ?? array() );
	$regions     = $arr( $bundle['regions'] ?? array() );
	$accepting   = ! empty( $bundle['accepting'] );
	$urgent_off  = $arr( $bundle['urgent_off'] ?? array() );
	$live_status = isset( $bundle['status'] ) && is_array( $bundle['status'] ) ? $bundle['status'] : null;
	$data        = array_merge(
		is_array( $data ) ? $data : array(),
		array(
			'districts'     => $arr( $bundle['districts'] ?? array() ),
			'region_orders' => $arr( $bundle['region_orders'] ?? array() ),
			'support_tel'   => (string) ( $data['support_tel'] ?? 'tel:02188607015' ),
		)
	);
}

/* Status line for the case (the accept switch can still turn it into "paused"). */
$statuses = array(
	'ok'   => array( 'tone' => 'ok', 'text' => __( 'در دسترس', 'medyar-nursing-services' ), 'sub' => __( 'الان در بازه‌ی کاری شما هستید.', 'medyar-nursing-services' ) ),
	'off'  => array( 'tone' => 'warn', 'text' => __( 'خارج از بازه‌ی کاری', 'medyar-nursing-services' ), 'sub' => __( 'نزدیک‌ترین بازه‌ی بعدی: امروز، ۱۶ تا ۲۰.', 'medyar-nursing-services' ) ),
	'away' => array( 'tone' => 'warn', 'text' => __( 'امروز در دسترس نیستید', 'medyar-nursing-services' ), 'sub' => __( 'بازه‌های این چند روز را خاموش کرده‌اید.', 'medyar-nursing-services' ) ),
	'none' => array( 'tone' => 'warn', 'text' => __( 'برنامه یا منطقه ندارید', 'medyar-nursing-services' ), 'sub' => __( 'تا بازه و منطقه‌ای مشخص نکنید، سفارش جدید نمی‌گیرید.', 'medyar-nursing-services' ) ),
);
if ( $live_status ) {
	$status = array(
		'tone' => (string) ( $live_status['tone'] ?? 'ok' ),
		'text' => (string) ( $live_status['text'] ?? '' ),
		'sub'  => (string) ( $live_status['sub'] ?? '' ),
	);
	$statuses['ok'] = $status;
	$case           = 'ok';
} else {
	$status = $statuses[ $case ];
}

$loc_file  = MNS_PLUGIN_DIR . 'assets/data/iran-locations.json';
$loc_data  = is_readable( $loc_file ) ? json_decode( (string) file_get_contents( $loc_file ), true ) : array(); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
$provinces = isset( $loc_data['provinces'] ) && is_array( $loc_data['provinces'] ) ? $loc_data['provinces'] : array();
if ( class_exists( 'Collator' ) ) {
	$collator = new Collator( 'fa' );
	usort(
		$provinces,
		static function ( $a, $b ) use ( $collator ) {
			return $collator->compare( (string) $a['name'], (string) $b['name'] );
		}
	);
}

$config = array(
	'case'         => $case,
	'statuses'     => $statuses,
	'pausedText'   => __( 'پذیرش درخواست خاموش است', 'medyar-nursing-services' ),
	'pausedSub'    => __( 'تا روشن نکنید سفارش جدید نمی‌گیرید.', 'medyar-nursing-services' ),
	'slots'        => array_values(
		array_filter(
			$slots,
			static function ( $s ) {
				return empty( $s['closed'] );
			}
		)
	),
	'days'         => $days,
	'monthNames'   => array_values( MNS_Format::month_names() ),
	'regions'      => $regions,
	'urgentOff'    => array_values( $urgent_off ),
	'nowMin'       => MNS_Urgent::now_minutes(),
	'districts'    => $arr( $data['districts'] ?? array() ),
	'regionOrders' => $arr( $data['region_orders'] ?? array() ),
	'locationsUrl' => MNS_PLUGIN_URL . 'assets/data/iran-locations.json?v=' . (int) @filemtime( $loc_file ), // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	'restUrl'      => esc_url_raw( rest_url( 'mns/v1' ) ),
	'restNonce'    => wp_create_nonce( 'wp_rest' ),
	'live'         => $use_real,
);

$self_url = MNS_Pages::panel_url( 'nurse', 'availability' );
$cases    = array(
	'ok'   => __( 'در دسترس', 'medyar-nursing-services' ),
	'off'  => __( 'خارج از بازه', 'medyar-nursing-services' ),
	'away' => __( 'امروز نیستم', 'medyar-nursing-services' ),
	'none' => __( 'بدون برنامه و منطقه', 'medyar-nursing-services' ),
);

$tabs = array(
	'schedule' => array(
		'label' => __( 'برنامه‌ی ماهانه', 'medyar-nursing-services' ),
		'hint'  => __( 'هر روز و هر بازه‌ای که نیستید را خودتان مشخص کنید', 'medyar-nursing-services' ),
	),
	'regions'  => array(
		'label' => __( 'مناطق فعالیت', 'medyar-nursing-services' ),
		'hint'  => __( 'فقط سفارش‌های همین شهرها و مناطق به شما می‌رسد', 'medyar-nursing-services' ),
	),
	'urgent'   => array(
		'label' => __( 'برای سفارش فوری', 'medyar-nursing-services' ),
		'hint'  => __( 'ساعت‌هایی از شبانه‌روز که سفارش فوری نمی‌گیرید؛ هر روز اعمال می‌شود. سفارشی که ساعت رسیدنش در این بازه‌ها باشد به شما داده نمی‌شود.', 'medyar-nursing-services' ),
	),
);
$active_tab = 'schedule';
// phpcs:disable WordPress.Security.NonceVerification.Recommended
if ( isset( $_GET['mns_tab'] ) ) {
	$t = sanitize_key( wp_unslash( (string) $_GET['mns_tab'] ) );
	if ( isset( $tabs[ $t ] ) ) {
		$active_tab = $t;
	}
}
// phpcs:enable WordPress.Security.NonceVerification.Recommended
?>
<div
	class="mns-ncl mns-ncl--form mns-nrp mns-ndr mns-nvl"
	data-mns-ndash
	data-mns-nvl
	data-mns-avail-tabs
	data-config="<?php echo esc_attr( (string) wp_json_encode( $config ) ); ?>"
>
	<span hidden data-mns-nvl-trash><?php echo mns_icon( 'trash' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
	<span hidden data-mns-nvl-x><?php echo mns_icon( 'x' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
	<span hidden data-mns-nvl-lock><?php echo mns_icon( 'lock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
	<span hidden data-mns-nvl-check-all><?php echo mns_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
	<span hidden data-mns-nvl-clear-all><?php echo mns_icon( 'x' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>


	<div class="mns-collapse mns-ncl__net" data-mns-net inert>
		<div class="mns-collapse__inner">
			<p class="mns-ncl__netmsg" role="status"><?php echo esc_html__( 'اتصال برقرار نیست؛ تغییرات بدون اینترنت ثبت نمی‌شود.', 'medyar-nursing-services' ); ?></p>
		</div>
	</div>

	<header class="arp-refs__head mns-ncl__top">
		<div class="arp-refs__intro">
		<h1 class="arp-refs__title mns-ncl__title"><span class="arp-refs__title-icon" aria-hidden="true"><?php echo mns_icon( 'schedule' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><span class="arp-refs__title-text"><?php echo esc_html__( 'برنامه و دسترسی', 'medyar-nursing-services' ); ?></span></h1>
		<p class="arp-refs__lead mns-ncl__sub"><?php echo esc_html__( 'چه موقع و کجا سفارش می‌گیرید.', 'medyar-nursing-services' ); ?></p>
		</div>
	</header>

	<?php /* Status + accept switch: always visible above the tabs. */ ?>
	<section class="mns-nvl__strip" data-mns-sec="status" aria-label="<?php echo esc_attr__( 'وضعیت و پذیرش', 'medyar-nursing-services' ); ?>">
		<div class="mns-nvl__now">
			<div class="mns-ndash mns-nvl__accept">
				<button
					type="button"
					class="mns-ndash__accept<?php echo $accepting ? ' is-on' : ''; ?>"
					role="switch"
					aria-checked="<?php echo $accepting ? 'true' : 'false'; ?>"
					data-mns-accept
					data-live="<?php echo $use_real ? '1' : '0'; ?>"
					data-on-text="<?php echo esc_attr__( 'در دسترس هستم', 'medyar-nursing-services' ); ?>"
					data-off-text="<?php echo esc_attr__( 'درخواست جدید نمی‌گیرم', 'medyar-nursing-services' ); ?>"
					data-fail-text="<?php echo esc_attr__( 'ثبت نشد، دوباره تلاش کنید.', 'medyar-nursing-services' ); ?>"
				>
					<span class="mns-ndash__accept-text">
						<span class="mns-ndash__accept-label"><?php echo esc_html__( 'پذیرش درخواست جدید', 'medyar-nursing-services' ); ?></span>
						<span class="mns-ndash__accept-state" data-mns-accept-state><?php echo $accepting ? esc_html__( 'در دسترس هستم', 'medyar-nursing-services' ) : esc_html__( 'درخواست جدید نمی‌گیرم', 'medyar-nursing-services' ); ?></span>
					</span>
					<span class="mns-ndash__switch" aria-hidden="true"></span>
				</button>
				<div class="mns-collapse mns-ndash__accept-more<?php echo $accepting ? '' : ' is-open'; ?>" data-mns-accept-hint<?php echo $accepting ? ' inert' : ''; ?>>
					<div class="mns-collapse__inner">
						<p class="mns-ndash__hint" data-mns-accept-hint-text data-default="<?php echo esc_attr__( 'سفارش‌های قبلی شما تغییری نمی‌کند.', 'medyar-nursing-services' ); ?>"><?php echo esc_html__( 'سفارش‌های قبلی شما تغییری نمی‌کند.', 'medyar-nursing-services' ); ?></p>
					</div>
				</div>
			</div>
			<div class="mns-nvl__state">
				<p class="mns-nvl__status is-<?php echo esc_attr( $status['tone'] ); ?>" data-mns-nvl-status><span class="mns-nvl__dot" aria-hidden="true"></span><span data-mns-nvl-status-text><?php echo esc_html( $status['text'] ); ?></span></p>
				<p class="mns-nvl__sub" data-mns-nvl-status-sub><?php echo esc_html( $status['sub'] ); ?></p>
			</div>
		</div>
	</section>

	<div class="mns-tabs mns-nvl__tabs" role="tablist" aria-label="<?php echo esc_attr__( 'بخش‌های برنامه و دسترسی', 'medyar-nursing-services' ); ?>">
		<?php foreach ( $tabs as $slug => $tab ) : ?>
			<?php $is_active = ( $slug === $active_tab ); ?>
			<button
				type="button"
				class="mns-tabs__btn<?php echo $is_active ? ' is-active' : ''; ?>"
				role="tab"
				id="mns-avail-tab-<?php echo esc_attr( $slug ); ?>"
				aria-controls="mns-avail-panel-<?php echo esc_attr( $slug ); ?>"
				aria-selected="<?php echo $is_active ? 'true' : 'false'; ?>"
				tabindex="<?php echo $is_active ? '0' : '-1'; ?>"
				data-mns-tab="<?php echo esc_attr( $slug ); ?>"
			><?php echo esc_html( $tab['label'] ); ?><?php if ( 'regions' === $slug ) : ?> <span class="mns-nvl__cnt" data-mns-rg-count><?php echo $regions ? esc_html( sprintf( /* translators: %s: number of cities */ __( '%s شهر', 'medyar-nursing-services' ), MNS_Format::digits( (string) count( $regions ) ) ) ) : ''; ?></span><?php endif; ?></button>
		<?php endforeach; ?>
	</div>

	<?php /* 2) Monthly schedule. */ ?>
	<section
		class="mns-nvl__panel-wrap"
		role="tabpanel"
		id="mns-avail-panel-schedule"
		aria-labelledby="mns-avail-tab-schedule"
		data-mns-tab-panel="schedule"
		data-mns-sec="schedule"
		<?php echo 'schedule' === $active_tab ? '' : ' hidden'; ?>
	>
		<p class="mns-nvl__tab-hint"><?php echo esc_html( $tabs['schedule']['hint'] ); ?></p>
		<div class="mns-ncl__body" data-mns-sc>
			<div class="mns-nvl__sched">
			<div class="mns-nvl__cal">
				<div class="mns-nvl__calhead">
					<button type="button" class="mns-nvl__nav" data-mns-sc-prev aria-label="<?php echo esc_attr__( 'ماه قبل', 'medyar-nursing-services' ); ?>"><?php echo mns_icon( 'chevron', 'mns-icon--dir' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
					<b data-mns-sc-title></b>
					<button type="button" class="mns-nvl__nav is-next" data-mns-sc-next aria-label="<?php echo esc_attr__( 'ماه بعد', 'medyar-nursing-services' ); ?>"><?php echo mns_icon( 'chevron', 'mns-icon--dir' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
				</div>
				<div class="mns-nvl__dow" aria-hidden="true"><span>ش</span><span>ی</span><span>د</span><span>س</span><span>چ</span><span>پ</span><span>ج</span></div>
				<div class="mns-nvl__grid" data-mns-sc-grid></div>
				<ul class="mns-nvl__legend" aria-hidden="true">
					<li><i class="is-on"></i><?php echo esc_html__( 'بازه‌ی در دسترس', 'medyar-nursing-services' ); ?></li>
					<li><i class="is-off"></i><?php echo esc_html__( 'نیستم', 'medyar-nursing-services' ); ?></li>
					<li><i class="is-order"></i><?php echo esc_html__( 'سفارش دارید', 'medyar-nursing-services' ); ?></li>
					<li><i class="is-changed"></i><?php echo esc_html__( 'تغییرکرده', 'medyar-nursing-services' ); ?></li>
				</ul>
			</div>

			<div class="mns-nvl__side">
			<div class="mns-collapse" data-mns-sc-panel inert>
				<div class="mns-collapse__inner">
					<div class="mns-nvl__panel">
						<div class="mns-nvl__panelhead">
							<b data-mns-sc-ptitle></b>
							<button type="button" class="mns-nvl__close" data-mns-sc-close aria-label="<?php echo esc_attr__( 'بستن', 'medyar-nursing-services' ); ?>"><?php echo mns_icon( 'x' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
						</div>
						<div class="mns-nvl__slots" data-mns-sc-slots></div>
						<p class="mns-ncl__lead" data-mns-sc-lock hidden><?php echo esc_html__( 'بازه‌ای که سفارش دارد روشن می‌ماند و خاموش نمی‌شود.', 'medyar-nursing-services' ); ?></p>
						<div class="mns-nvl__quick">
							<button type="button" class="mns-nvl__btn" data-mns-sc-allon><?php echo esc_html__( 'همه‌ی بازه‌ها در دسترس', 'medyar-nursing-services' ); ?></button>
							<button type="button" class="mns-nvl__btn" data-mns-sc-alloff><?php echo esc_html__( 'کل روز نیستم', 'medyar-nursing-services' ); ?></button>
							<button type="button" class="mns-nvl__btn" data-mns-sc-reset><?php echo esc_html__( 'برگشت به برنامه‌ی پایه', 'medyar-nursing-services' ); ?></button>
						</div>
					</div>
				</div>
			</div>

			<p class="mns-nvl__tip" data-mns-sc-hint><?php echo esc_html__( 'یک روز را کلیک کنید، یا برای چند روز، روز شروع و روز پایان را انتخاب کنید.', 'medyar-nursing-services' ); ?></p>
			</div>
			</div>

			<div class="mns-nvl__savebar" data-mns-sc-bar hidden>
				<p class="mns-nvl__savetext" data-mns-sc-bartext></p>
				<div class="mns-nvl__saveactions">
					<button type="button" class="mns-ncl__btn" data-mns-sc-undo><?php echo esc_html__( 'لغو تغییرها', 'medyar-nursing-services' ); ?></button>
					<button type="button" class="mns-submit-btn" data-mns-sc-save><span><?php echo esc_html__( 'ذخیره‌ی برنامه', 'medyar-nursing-services' ); ?></span></button>
				</div>
			</div>
			<p class="mns-ncl__reason" data-mns-sc-error role="alert"></p>
			<p class="mns-nvl__done" data-mns-sc-done hidden><?php echo esc_html__( 'برنامه ذخیره شد و از همین حالا برای سفارش‌های جدید اعمال می‌شود.', 'medyar-nursing-services' ); ?></p>

			<p class="mns-nvl__note"><?php echo esc_html__( 'روزهای هر ماه از برنامه‌ی پایه‌ی هفتگی که در ابتدا تنظیم کرده‌اید مشخص می‌شود. برای عوض کردن خود برنامه‌ی پایه با پشتیبانی تماس بگیرید.', 'medyar-nursing-services' ); ?>
				<a class="mns-nvl__link" href="<?php echo esc_attr( (string) ( $data['support_tel'] ?? '' ) ); ?>" data-mns-needs-net><?php echo esc_html__( 'تماس با پشتیبانی', 'medyar-nursing-services' ); ?></a>
			</p>
		</div>
	</section>

	<?php /* 3) Regions — same chrome/order as nurse-apply: add box (+ draft districts) then selected list. */ ?>
	<section
		class="mns-nvl__panel-wrap"
		role="tabpanel"
		id="mns-avail-panel-regions"
		aria-labelledby="mns-avail-tab-regions"
		data-mns-tab-panel="regions"
		data-mns-sec="regions"
		<?php echo 'regions' === $active_tab ? '' : ' hidden'; ?>
	>
		<p class="mns-nvl__tab-hint"><?php echo esc_html( $tabs['regions']['hint'] ); ?></p>
		<div class="mns-ncl__body" data-mns-rg>
			<div class="mns-nvl__addbox">
				<div class="mns-form-row--2">
					<label class="mns-field-block">
						<span class="mns-field-block__label"><?php echo esc_html__( 'استان', 'medyar-nursing-services' ); ?><span class="mns-field-block__opt"><?php echo esc_html__( 'جستجو کنید', 'medyar-nursing-services' ); ?></span></span>
						<span class="arp-field-block__control arp-field-block__control--select">
							<span class="arp-field-block__icon" aria-hidden="true"><?php echo mns_icon( 'map-pin' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<select class="arp-select-native" data-mns-select data-mns-rg-prov data-mns-select-search>
								<option value=""><?php echo esc_html__( 'انتخاب کنید', 'medyar-nursing-services' ); ?></option>
								<?php foreach ( $provinces as $p ) : ?>
									<option value="<?php echo esc_attr( (string) ( $p['code'] ?? '' ) ); ?>"><?php echo esc_html( (string) ( $p['name'] ?? '' ) ); ?></option>
								<?php endforeach; ?>
							</select>
							<span class="arp-field-block__chevron" aria-hidden="true"><?php echo mns_icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						</span>
					</label>
					<label class="mns-field-block">
						<span class="mns-field-block__label"><?php echo esc_html__( 'شهر', 'medyar-nursing-services' ); ?><span class="mns-field-block__opt"><?php echo esc_html__( 'جستجو کنید', 'medyar-nursing-services' ); ?></span></span>
						<span class="arp-field-block__control arp-field-block__control--select">
							<span class="arp-field-block__icon" aria-hidden="true"><?php echo mns_icon( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<select class="arp-select-native" data-mns-select data-mns-rg-city data-mns-select-search disabled>
								<option value=""><?php echo esc_html__( 'ابتدا استان را انتخاب کنید', 'medyar-nursing-services' ); ?></option>
							</select>
							<span class="arp-field-block__chevron" aria-hidden="true"><?php echo mns_icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						</span>
					</label>
				</div>
				<div class="mns-nvl__draft" data-mns-rg-draft></div>
				<div class="mns-nvl__addrow">
					<button type="button" class="mns-nvl__btn is-primary" data-mns-rg-add>
						<span class="mns-nvl__btn-ico" aria-hidden="true"><?php echo mns_icon( 'plus' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span data-mns-rg-add-label><?php echo esc_html__( 'افزودن شهر', 'medyar-nursing-services' ); ?></span>
					</button>
					<button type="button" class="mns-nvl__btn" data-mns-rg-addall>
						<span class="mns-nvl__btn-ico" aria-hidden="true"><?php echo mns_icon( 'grid' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span><?php echo esc_html__( 'افزودن همه‌ی شهرهای این استان', 'medyar-nursing-services' ); ?></span>
					</button>
				</div>
				<p class="mns-ncl__reason" data-mns-rg-addreason role="alert"></p>
			</div>

			<div class="mns-nvl__sel" data-mns-rg-sel>
				<p class="mns-nvl__sel-h" data-mns-rg-sel-h><?php echo esc_html__( 'هنوز شهری اضافه نکرده‌اید.', 'medyar-nursing-services' ); ?></p>
				<div class="mns-nvl__groups" data-mns-rg-groups></div>
			</div>

			<div class="mns-nrp__banner is-review" data-mns-rg-none hidden><span aria-hidden="true"><?php echo mns_icon( 'info' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><span><?php echo esc_html__( 'تا منطقه‌ای اضافه نکنید، سفارش جدید نمی‌گیرید.', 'medyar-nursing-services' ); ?></span></div>
			<div class="mns-nrp__banner is-review" data-mns-rg-warn hidden><span aria-hidden="true"><?php echo mns_icon( 'info' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><span data-mns-rg-warn-text></span></div>
			<p class="mns-ncl__reason" data-mns-rg-reason role="alert"></p>
			<div class="mns-nvl__savebar mns-nvl__savebar--plain">
				<button type="button" class="mns-submit-btn" data-mns-rg-save hidden><span><?php echo esc_html__( 'ذخیره‌ی مناطق', 'medyar-nursing-services' ); ?></span></button>
				<p class="mns-nvl__done" data-mns-rg-done hidden><?php echo esc_html__( 'ذخیره شد. از همین حالا برای سفارش‌های جدید اعمال می‌شود.', 'medyar-nursing-services' ); ?></p>
			</div>
		</div>
	</section>

	<?php /* 4) Urgent orders: hour ranges (every day) in which the nurse takes no urgent order. */ ?>
	<section
		class="mns-nvl__panel-wrap"
		role="tabpanel"
		id="mns-avail-panel-urgent"
		aria-labelledby="mns-avail-tab-urgent"
		data-mns-tab-panel="urgent"
		data-mns-sec="urgent"
		<?php echo 'urgent' === $active_tab ? '' : ' hidden'; ?>
	>
		<p class="mns-nvl__tab-hint"><?php echo esc_html( $tabs['urgent']['hint'] ); ?></p>
		<div class="mns-ncl__body" data-mns-ug>
			<?php /* A template row: the panel copies it for each range (same dropdowns as the rest of the panel). */ ?>
			<template data-mns-ug-tpl>
				<div class="mns-nvl__ugrow">
					<?php foreach ( array( 'from' => __( 'از ساعت', 'medyar-nursing-services' ), 'to' => __( 'تا ساعت', 'medyar-nursing-services' ) ) as $ug_key => $ug_label ) : ?>
						<?php if ( 'to' === $ug_key ) : ?>
							<span class="mns-nvl__ugto" aria-hidden="true"><?php echo esc_html__( 'تا', 'medyar-nursing-services' ); ?></span>
						<?php endif; ?>
						<span class="arp-field-block__control arp-field-block__control--select mns-nvl__ugsel">
							<select class="arp-select-native" data-mns-select data-mns-select-nosearch data-mns-ug-<?php echo esc_attr( $ug_key ); ?> aria-label="<?php echo esc_attr( $ug_label ); ?>">
								<?php for ( $m = 0; $m < 24 * 60; $m += 30 ) : ?>
									<?php $ug_t = sprintf( '%02d:%02d', intdiv( $m, 60 ), $m % 60 ); ?>
									<option value="<?php echo esc_attr( $ug_t ); ?>"><?php echo esc_html( MNS_Format::digits( $ug_t ) ); ?></option>
								<?php endfor; ?>
							</select>
							<span class="arp-field-block__chevron" aria-hidden="true"><?php echo mns_icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						</span>
					<?php endforeach; ?>
					<button type="button" class="mns-nvl__ugrm" data-mns-ug-rm aria-label="<?php echo esc_attr__( 'حذف این بازه', 'medyar-nursing-services' ); ?>"><?php echo mns_icon( 'trash' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
				</div>
			</template>

			<div class="mns-nvl__ug">
				<div class="mns-nvl__ugbar-h">
					<b><?php echo esc_html__( 'شبانه‌روز شما', 'medyar-nursing-services' ); ?></b>
					<span class="mns-nvl__ugnow" data-mns-ug-now hidden></span>
				</div>
				<div class="mns-nvl__ugbar" data-mns-ug-bar role="img"></div>
				<div class="mns-nvl__ugticks" aria-hidden="true">
					<?php foreach ( array( 0, 3, 6, 9, 12, 15, 18, 21, 24 ) as $ug_h ) : ?>
						<span<?php echo ( 0 !== $ug_h % 6 ) ? ' class="is-minor"' : ''; ?>><?php echo esc_html( MNS_Format::digits( (string) $ug_h ) ); ?></span>
					<?php endforeach; ?>
				</div>

				<p class="mns-nvl__ugsum-h"><?php echo esc_html__( 'بازه‌هایی که سفارش فوری نمی‌گیرم', 'medyar-nursing-services' ); ?></p>
				<div class="mns-nvl__ugrows" data-mns-ug-rows></div>
				<p class="mns-nvl__ug-empty" data-mns-ug-empty><?php echo esc_html__( 'بازه‌ای ندارید؛ در همه‌ی ساعت‌ها سفارش فوری به شما داده می‌شود.', 'medyar-nursing-services' ); ?></p>
				<button type="button" class="mns-nvl__ugadd" data-mns-ug-add>
					<span aria-hidden="true"><?php echo mns_icon( 'plus' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<span><?php echo esc_html__( 'افزودن بازه', 'medyar-nursing-services' ); ?></span>
				</button>
			</div>

			<p class="mns-ncl__reason" data-mns-ug-reason role="alert"></p>
			<div class="mns-nvl__savebar mns-nvl__savebar--plain">
				<button type="button" class="mns-submit-btn" data-mns-ug-save hidden><span><?php echo esc_html__( 'ذخیره‌ی ساعت‌ها', 'medyar-nursing-services' ); ?></span></button>
				<p class="mns-nvl__done" data-mns-ug-done hidden><?php echo esc_html__( 'ذخیره شد. از همین حالا برای سفارش‌های فوری جدید اعمال می‌شود.', 'medyar-nursing-services' ); ?></p>
			</div>
		</div>
	</section>
</div>
