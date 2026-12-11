<?php
/**
 * Patient dashboard: what needs me now, where my order is, how to order again.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

MNS_UI::boot_icons();

$use_real = MNS_Nurse_Access::is_real_panel_user( 'patient' );
$new_url  = MNS_Pages::panel_url( 'patient', 'new-order' );

$action     = array();
$categories = array();
$upcoming   = array();
$loyalty    = array();
$last       = array();
$stats      = array();

$mns_new_user_action = array(
	'type'      => 'new_user',
	'title'     => __( 'اولین سفارش پرستاری', 'medyar-nursing-services' ),
	'text'      => __( 'خدمت و زمان مناسب را انتخاب کنید؛ پرستار به نشانی شما می‌آید.', 'medyar-nursing-services' ),
	'context'   => '',
	'cta_label' => __( 'شروع ثبت سفارش', 'medyar-nursing-services' ),
	'cta_url'   => $new_url,
	'icon'      => 'plus',
);

if ( $use_real && class_exists( 'MNS_Patient_Orders_Api', true ) ) {
	$upcoming   = array();
	$loyalty    = array();
	$last       = array();
	$stats      = array();
	$categories = array();
	try {
		$pack = MNS_Patient_Orders_Api::list_for(
			get_current_user_id(),
			array(
				'tab' => 'active',
				'p'   => 1,
				'per' => 10,
			)
		);
		foreach ( (array) ( $pack['data']['items'] ?? array() ) as $it ) {
			$upcoming[] = array(
				'service'  => MNS_Patient_Orders::service_label( (array) $it ),
				'when'     => (string) ( $it['when'] ?? '' ),
				'patient'  => (string) ( $it['patient'] ?? $it['patient_name'] ?? '' ),
				'nurse'    => is_array( $it['nurse'] ?? null ) ? (string) ( $it['nurse']['name'] ?? '' ) : (string) ( $it['nurse_name'] ?? '' ),
				'nurse_av' => is_array( $it['nurse'] ?? null ) ? (string) ( $it['nurse']['avatar'] ?? ( $it['nurse']['photo'] ?? '' ) ) : '',
				'status'   => (string) ( $it['status'] ?? 'submitted' ),
				'tracking' => (string) ( $it['code'] ?? '' ),
				'url'      => (string) ( $it['url'] ?? MNS_Patient_Orders::view_url( $it ) ),
			);
		}
		// A brand-new patient gets a real welcome card (title, text, button); with orders the list itself is the answer.
		$action = empty( $upcoming ) ? $mns_new_user_action : array();
	} catch ( \Throwable $e ) {
		$upcoming = array();
		$action   = $mns_new_user_action;
	}
	// Quick-order chips come from the active services, never from the fixture.
	$mns_cat_icons = array(
		'inj_serum'  => 'droplet',
		'wound'      => 'bandage',
		'catheter'   => 'droplet',
		'tube_stoma' => 'activity',
		'vitals'     => 'activity',
		'post_dis'   => 'shield',
		'hourly'     => 'clock',
		'respiratory'=> 'activity',
		'education'  => 'file-text',
		'other'      => 'list',
		'serum'      => 'pill',
		'injection'  => 'activity',
		'dressing'   => 'bandage',
		'care'       => 'users',
	);
	if ( class_exists( 'MNS_Services', true ) ) {
		MNS_Services_Seed::ensure_slice1();
		foreach ( MNS_Services::categories() as $mns_cat ) {
			$categories[] = array(
				'slug'  => (string) ( $mns_cat['slug'] ?? '' ),
				'label' => (string) ( $mns_cat['label'] ?? '' ),
				'icon'  => MNS_Services::category_icon( (string) ( $mns_cat['slug'] ?? '' ) ),
				'count' => count( (array) ( $mns_cat['services'] ?? array() ) ),
				'manual' => ! empty( $mns_cat['manual_assign'] ),
			);
		}
	}
}

// The category list always comes from the real catalog (also in the admin preview), never from the old sample data.
if ( class_exists( 'MNS_Services', true ) ) {
	$mns_live_cats = array();
	foreach ( MNS_Services::categories() as $mns_cat ) {
		$mns_live_cats[] = array(
			'slug'   => (string) ( $mns_cat['slug'] ?? '' ),
			'label'  => (string) ( $mns_cat['label'] ?? '' ),
			'icon'   => MNS_Services::category_icon( (string) ( $mns_cat['slug'] ?? '' ) ),
			'count'  => count( (array) ( $mns_cat['services'] ?? array() ) ),
			'manual' => ! empty( $mns_cat['manual_assign'] ),
		);
	}
	if ( ! empty( $mns_live_cats ) ) {
		$categories = $mns_live_cats;
	}
}

$action_type = (string) ( $action['type'] ?? '' );

/**
 * One upcoming order as a list row.
 *
 * @param array<string,mixed> $row Order row.
 */
$render_order = static function ( array $row ): void {
	ob_start();
	MNS_UI::status_badge( (string) ( $row['status'] ?? 'submitted' ) );
	$badge = (string) ob_get_clean();
	$meta  = implode(
		' · ',
		array_filter(
			array(
				MNS_Format::human( (string) ( $row['when'] ?? '' ) ),
				(string) ( $row['patient'] ?? '' ),
			)
		)
	);
	$meta2 = ! empty( $row['nurse'] )
		? sprintf( /* translators: nurse */ __( 'پرستار: %s', 'medyar-nursing-services' ), (string) $row['nurse'] )
		: '';
	$svc = (string) ( $row['service'] ?? '' );
	MNS_UI::list_item(
		array(
			'url'        => (string) ( $row['url'] ?? '#' ),
			'title'      => $svc,
			'meta'       => $meta,
			'meta2'      => $meta2,
			'meta2_img'  => '' !== $meta2 ? (string) ( $row['nurse_av'] ?? '' ) : '',
			'code'       => (string) ( $row['tracking'] ?? '' ),
			'badge_html' => $badge,
			'icon'       => MNS_Services::category_icon_for_label( $svc ) ?: 'orders',
		)
	);
};

/**
 * "Where is my order?" The nearest order carries the 5-stage track; the rest are plain rows.
 */
$render_upcoming = static function () use ( $upcoming, $new_url, $render_order ): void {
	?>
	<section class="mns-card mns-pdash__up" aria-labelledby="mns-up-title">
		<?php
		MNS_UI::section_head(
			array(
				'title'      => __( 'سفارش‌های پیش‌رو', 'medyar-nursing-services' ),
				'title_id'   => 'mns-up-title',
				'link_label' => empty( $upcoming ) ? '' : MNS_Copy::t( 'action.view_all' ),
				'link_url'   => empty( $upcoming ) ? '' : MNS_Pages::panel_url( 'patient', 'orders' ),
			)
		);
		?>
		<?php if ( empty( $upcoming ) ) : ?>
			<?php
			MNS_UI::empty_state(
				array(
					'title'     => __( 'سفارش پیش‌رویی نیست', 'medyar-nursing-services' ),
					'text'      => __( 'وقتی سفارشی ثبت کنید، اینجا نمایش داده می‌شود.', 'medyar-nursing-services' ),
					'cta_label' => __( 'ثبت سفارش', 'medyar-nursing-services' ),
					'cta_url'   => $new_url,
					'icon'      => 'orders',
				)
			);
			?>
		<?php else : ?>
			<?php
			$next = array_shift( $upcoming );
			?>
			<div class="mns-pdash__next">
				<ul class="mns-list mns-list--flush">
					<?php $render_order( $next ); ?>
				</ul>
				<div class="mns-pdash__track">
					<?php MNS_UI::order_timeline( (string) ( $next['status'] ?? 'submitted' ), array( 'variant' => 'compact' ) ); ?>
				</div>
			</div>
			<?php if ( ! empty( $upcoming ) ) : ?>
				<ul class="mns-list mns-list--flush">
					<?php
					foreach ( $upcoming as $row ) {
						$render_order( $row );
					}
					?>
				</ul>
			<?php endif; ?>
		<?php endif; ?>
	</section>
	<?php
};

/**
 * "How do I order again?" Repeat shortcut + service categories.
 */
$render_quick = static function () use ( $last, $categories, $new_url ): void {
	/* The full catalog (category → services) feeds the "all services" sheet; the card itself stays short. */
	$qo_cats   = class_exists( 'MNS_Services', true ) ? MNS_Services::categories() : array();
	$has_sheet = ! empty( $qo_cats );
	?>
	<section class="mns-card mns-card--quick mns-qo" id="mns-quick" aria-labelledby="mns-quick-title"<?php echo $has_sheet ? ' data-mns-qo' : ''; ?>>
		<div class="mns-qo__head">
			<h2 class="mns-card__title mns-section-head__title" id="mns-quick-title"><?php echo esc_html__( 'ثبت سریع سفارش', 'medyar-nursing-services' ); ?></h2>
			<?php if ( $has_sheet ) : ?>
				<button type="button" class="mns-qo__all" data-mns-qo-open>
					<span><?php echo esc_html__( 'همه‌ی خدمات', 'medyar-nursing-services' ); ?></span>
					<span class="mns-qo__all-ico" aria-hidden="true"><?php echo mns_icon( 'chevron' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				</button>
			<?php endif; ?>
		</div>
		<?php if ( ! empty( $last['slug'] ) ) : ?>
			<?php
			$repeat_label = (string) ( $last['label'] ?? __( 'آخرین خدمت', 'medyar-nursing-services' ) );
			if ( 0 !== strpos( $repeat_label, 'تکرار' ) ) {
				$repeat_label = sprintf(
					/* translators: service name */
					__( 'تکرار %s', 'medyar-nursing-services' ),
					$repeat_label
				);
			}
			$repeat_sub = ! empty( $last['patient'] )
				? sprintf(
					/* translators: patient name */
					__( 'برای %s · اطلاعات از قبل پر می‌شود', 'medyar-nursing-services' ),
					(string) $last['patient']
				)
				: __( 'اطلاعات از قبل پر می‌شود', 'medyar-nursing-services' );
			?>
			<a class="mns-repeat-tile" href="<?php echo esc_url( add_query_arg( 'mns_service', (string) $last['slug'], $new_url ) ); ?>">
				<span class="mns-repeat-tile__icon" aria-hidden="true"><?php echo mns_icon( 'repeat' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="mns-repeat-tile__text">
					<strong><?php echo esc_html( $repeat_label ); ?></strong>
					<small><?php echo esc_html( $repeat_sub ); ?></small>
				</span>
				<span class="mns-repeat-tile__go" aria-hidden="true"><?php echo mns_icon( 'chevron' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			</a>
		<?php endif; ?>
		<?php if ( $has_sheet ) : ?>
			<button type="button" class="mns-qo__search" data-mns-qo-open="search">
				<span class="mns-qo__search-ico" aria-hidden="true"><?php echo mns_icon( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span><?php echo esc_html__( 'دنبال چه خدمتی هستید؟ مثلاً سرم، فشار خون', 'medyar-nursing-services' ); ?></span>
			</button>
		<?php endif; ?>
		<?php /* 4-col wrap on phones (no horizontal scroll), 5-col grid on wide screens. Without JS each tile still opens the order page for that category. */ ?>
		<div class="mns-qo__cats">
			<?php foreach ( $categories as $cat ) : ?>
				<?php
				$url = add_query_arg(
					array(
						'service'      => (string) ( $cat['slug'] ?? '' ),
						'mns_category' => (string) ( $cat['slug'] ?? '' ),
					),
					$new_url
				);
				?>
				<a class="mns-qo__cat" href="<?php echo esc_url( $url ); ?>" data-mns-qo-cat="<?php echo esc_attr( (string) ( $cat['slug'] ?? '' ) ); ?>">
					<span class="mns-qo__cat-ico" aria-hidden="true"><?php echo mns_icon( (string) ( $cat['icon'] ?? 'list' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<span class="mns-qo__cat-name"><?php echo esc_html( (string) ( $cat['label'] ?? '' ) ); ?></span>
				</a>
			<?php endforeach; ?>
		</div>
	</section>
	<?php if ( $has_sheet ) : ?>
		<div class="mns-qo-sheet" id="mns-all-services" hidden data-mns-qo-sheet role="dialog" aria-modal="true" aria-labelledby="mns-qo-sheet-title">
			<div class="mns-qo-sheet__backdrop" data-mns-qo-close></div>
			<div class="mns-qo-sheet__panel" tabindex="-1">
				<span class="mns-qo-sheet__handle" aria-hidden="true"></span>
				<header class="mns-qo-sheet__head">
					<h2 class="mns-qo-sheet__title" id="mns-qo-sheet-title"><?php echo esc_html__( 'همه‌ی خدمات', 'medyar-nursing-services' ); ?></h2>
					<button type="button" class="mns-qo-sheet__close" data-mns-qo-close aria-label="<?php echo esc_attr( MNS_Copy::t( 'action.close' ) ); ?>">
						<?php echo mns_icon( 'x' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</button>
				</header>
				<?php require MNS_PLUGIN_DIR . 'public/views/partials/service-finder.php'; ?>
			</div>
		</div>
	<?php endif; ?>
	<?php
};
?>
<div class="mns-pdash">
	<?php
	MNS_UI::page_header(
		array(
			'title' => __( 'داشبورد', 'medyar-nursing-services' ),
			'icon'  => 'home',
		)
	);
	?>
	<section class="mns-mobile-profile" aria-label="<?php echo esc_attr__( 'پروفایل', 'medyar-nursing-services' ); ?>">
		<span class="mns-mobile-profile__badge"><?php echo esc_html__( 'پنل کاربر', 'medyar-nursing-services' ); ?></span>
		<div class="mns-mobile-profile__row">
			<span class="mns-mobile-profile__avatar mns-mobile-profile__avatar--photo" aria-hidden="true"><img src="<?php echo esc_url( MNS_User_Avatar::url( get_current_user_id() ) ); ?>" alt="" width="40" height="40" loading="lazy" decoding="async" /></span>
			<div class="mns-mobile-profile__text">
				<strong class="mns-mobile-profile__name"><?php echo esc_html( $display ); ?></strong>
				<?php if ( '' !== $phone_ui ) : ?>
					<span class="mns-mobile-profile__phone" dir="ltr"><?php echo esc_html( $phone_ui ); ?></span>
				<?php endif; ?>
			</div>
		</div>
		<a class="mns-mobile-profile__wallet" href="<?php echo esc_url( $wallet_url ); ?>">
			<span class="mns-mobile-profile__wallet-name"><?php echo mns_icon( 'wallet' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php echo esc_html__( 'کیف پول من', 'medyar-nursing-services' ); ?></span></span>
			<?php if ( '' !== $wallet_text ) : ?>
				<strong><?php echo esc_html( $wallet_text ); ?></strong>
			<?php endif; ?>
		</a>
	</section>
	<?php
	if ( ! empty( $action ) ) {
		$has_amount = isset( $action['amount'] ) && is_numeric( $action['amount'] );
		$cta        = (string) ( $action['cta_label'] ?? '' );
		if ( $has_amount && ( '' === $cta || false === strpos( $cta, 'تومان' ) ) ) {
			$cta = sprintf(
				/* translators: %s: amount */
				__( 'پرداخت %s', 'medyar-nursing-services' ),
				MNS_Format::toman( $action['amount'] )
			);
		}
		$context = (string) ( $action['context'] ?? '' );
		/* The button already carries the amount and the context line says which order: no second amount, no filler sentence. */
		MNS_UI::alert_card(
			array(
				'tone'      => '' !== $action_type ? $action_type : 'info',
				'title'     => (string) ( $action['title'] ?? '' ),
				'text'      => '' !== $context ? '' : (string) ( $action['text'] ?? '' ),
				'context'   => $context,
				'cta_label' => $cta,
				'cta_url'   => (string) ( $action['cta_url'] ?? '' ),
				'icon'      => (string) ( $action['icon'] ?? 'alert' ),
			)
		);
	}

	/* Order of the three questions: what waits for me, where is my order, how do I order again. */
	if ( ! empty( $upcoming ) ) {
		$render_upcoming();
		$render_quick();
	} else {
		$render_quick();
		$render_upcoming();
	}
	?>

	<?php
	// Nurses who visited before: one tap repeats that visit with the same nurse.
	$mns_nurses = $use_real ? array_slice( MNS_Preferred_Nurse::history( get_current_user_id() ), 0, 3 ) : array();
	if ( $mns_nurses ) :
		$mns_pn_css = 'assets/css/preferred-nurse.css';
		wp_enqueue_style( 'mns-preferred-nurse', plugins_url( $mns_pn_css, MNS_PLUGIN_DIR . 'medyar-nursing-services.php' ), array(), (string) filemtime( MNS_PLUGIN_DIR . $mns_pn_css ) );
		?>
		<section class="mns-card" aria-labelledby="mns-my-nurses">
			<?php MNS_UI::section_head( array( 'title' => __( 'پرستاران شما', 'medyar-nursing-services' ), 'title_id' => 'mns-my-nurses' ) ); ?>
			<ul class="mns-pdash__nurses">
				<?php foreach ( $mns_nurses as $mns_n ) : ?>
					<li>
						<span class="mns-pn__ico" aria-hidden="true"><img src="<?php echo esc_url( $mns_n['avatar'] ); ?>" alt="" width="40" height="40" decoding="async"></span>
						<span class="mns-pn__text">
							<strong><?php echo esc_html( $mns_n['name'] ); ?></strong>
							<small><?php echo esc_html( $mns_n['accepting'] ? $mns_n['last_service'] . ' · ' . MNS_Format::jdate_short( $mns_n['last_date'] . ' 12:00:00' ) : __( 'فعلاً سفارش تازه نمی‌پذیرد', 'medyar-nursing-services' ) ); ?></small>
						</span>
						<?php if ( $mns_n['accepting'] && '' !== $mns_n['last_code'] ) : ?>
							<a class="mns-pdash__again" href="<?php echo esc_url( add_query_arg( array( 'mns_repeat' => rawurlencode( $mns_n['last_code'] ), 'mns_same_nurse' => '1' ), $new_url ) ); ?>"><?php echo esc_html__( 'درخواست دوباره', 'medyar-nursing-services' ); ?></a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endif; ?>

	<?php if ( ! empty( $loyalty ) ) : ?>
		<?php
		MNS_UI::stamp_card(
			array(
				'filled'     => (int) ( $loyalty['filled'] ?? 0 ),
				'total'      => (int) ( $loyalty['total'] ?? 5 ),
				'title'      => MNS_Copy::t( 'label.loyalty' ),
				'hint'       => (string) ( $loyalty['hint'] ?? '' ),
				'link_url'   => MNS_Pages::panel_url( 'patient', 'loyalty' ),
				'link_label' => __( 'جزئیات کارت و کدهای تخفیف', 'medyar-nursing-services' ),
			)
		);
		?>
	<?php endif; ?>

	<?php
	$unpaid_n = (int) ( $stats['unpaid_invoices'] ?? 0 );
	$pat_n    = (int) ( $stats['patients'] ?? 0 );
	/* A single unpaid invoice is already the alert card at the top; repeat it here only when there are more. */
	if ( 'unpaid' === $action_type && $unpaid_n <= 1 ) {
		$unpaid_n = 0;
	}
	if ( $unpaid_n > 0 || $pat_n > 0 ) :
		?>
		<section class="mns-stats-row<?php echo ( $unpaid_n > 0 && $pat_n > 0 ) ? '' : ' mns-stats-row--single'; ?>" aria-label="<?php echo esc_attr__( 'خلاصه‌ی حساب', 'medyar-nursing-services' ); ?>">
			<?php if ( $unpaid_n > 0 ) : ?>
				<a class="mns-stat-card" href="<?php echo esc_url( MNS_Pages::panel_url( 'patient', 'invoices' ) ); ?>">
					<span class="mns-stat-card__icon mns-stat-card__icon--warn" aria-hidden="true"><?php echo mns_icon( 'invoice' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<span class="mns-stat-card__value"><?php echo esc_html( MNS_Format::digits( (string) $unpaid_n ) ); ?></span>
					<span class="mns-stat-card__label"><?php echo esc_html__( 'فاکتور پرداخت‌نشده', 'medyar-nursing-services' ); ?></span>
					<span class="mns-stat-card__chevron" aria-hidden="true"><?php echo mns_icon( 'chevron' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				</a>
			<?php endif; ?>
			<?php if ( $pat_n > 0 ) : ?>
				<a class="mns-stat-card" href="<?php echo esc_url( MNS_Pages::panel_url( 'patient', 'patients' ) ); ?>">
					<span class="mns-stat-card__icon" aria-hidden="true"><?php echo mns_icon( 'users' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<span class="mns-stat-card__value"><?php echo esc_html( MNS_Format::digits( (string) $pat_n ) ); ?></span>
					<span class="mns-stat-card__label"><?php echo esc_html__( 'کاربر ذخیره‌شده', 'medyar-nursing-services' ); ?></span>
					<span class="mns-stat-card__chevron" aria-hidden="true"><?php echo mns_icon( 'chevron' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				</a>
			<?php endif; ?>
		</section>
	<?php endif; ?>
</div>
