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

$data     = MNS_Static_Fixtures::get( 'patient/dashboard' );
$variants = isset( $data['variants'] ) && is_array( $data['variants'] ) ? $data['variants'] : array();
$action   = isset( $data['primary_action'] ) && is_array( $data['primary_action'] ) ? $data['primary_action'] : array();

$state = MNS_Dev::state();
if ( isset( $variants[ $state ] ) && is_array( $variants[ $state ] ) ) {
	$action = $variants[ $state ];
} elseif ( MNS_Dev::is( 'empty' ) && isset( $variants['new_user'] ) ) {
	$action = $variants['new_user'];
}

$categories = isset( $data['categories'] ) && is_array( $data['categories'] ) ? $data['categories'] : array();
$upcoming   = isset( $data['upcoming'] ) && is_array( $data['upcoming'] ) ? $data['upcoming'] : array();
$loyalty    = isset( $data['loyalty'] ) && is_array( $data['loyalty'] ) ? $data['loyalty'] : array();
$last       = isset( $data['last_service'] ) && is_array( $data['last_service'] ) ? $data['last_service'] : array();
$stats      = isset( $data['stats'] ) && is_array( $data['stats'] ) ? $data['stats'] : array();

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
				'service'  => (string) ( $it['service'] ?? '' ),
				'when'     => (string) ( $it['when'] ?? '' ),
				'patient'  => (string) ( $it['patient'] ?? $it['patient_name'] ?? '' ),
				'nurse'    => is_array( $it['nurse'] ?? null ) ? (string) ( $it['nurse']['name'] ?? '' ) : (string) ( $it['nurse_name'] ?? '' ),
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
} elseif ( MNS_Dev::is( 'empty' ) || ( isset( $action['type'] ) && 'new_user' === $action['type'] ) ) {
	$upcoming = array();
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
	$icon_map = array(
		'سرم‌تراپی'     => 'droplet',
		'پانسمان و زخم' => 'bandage',
		'تزریقات'       => 'pill',
	);
	$svc = (string) ( $row['service'] ?? '' );
	MNS_UI::list_item(
		array(
			'url'        => (string) ( $row['url'] ?? '#' ),
			'title'      => $svc,
			'meta'       => $meta,
			'meta2'      => $meta2,
			'code'       => (string) ( $row['tracking'] ?? '' ),
			'badge_html' => $badge,
			'icon'       => $icon_map[ $svc ] ?? 'list',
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
					'icon'      => 'calendar',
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
					<span><?php echo esc_html__( 'همهٔ خدمات', 'medyar-nursing-services' ); ?></span>
					<span class="mns-qo__all-ico" aria-hidden="true"><?php echo mns_icon( 'chevron', 'mns-icon--dir' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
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
		<?php /* One swipeable row on phones, a 5 x 2 grid on wide screens. Without JS each tile still opens the order page for that category. */ ?>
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
		<?php
		$qo_custom = '';
		foreach ( $qo_cats as $qo_c ) {
			foreach ( (array) ( $qo_c['services'] ?? array() ) as $qo_s ) {
				if ( 'custom_request' === (string) ( $qo_s['slug'] ?? '' ) ) {
					$qo_custom = add_query_arg( 'mns_service', 'custom_request', $new_url );
				}
			}
		}
		?>
		<div class="mns-qo-sheet" id="mns-all-services" hidden data-mns-qo-sheet role="dialog" aria-modal="true" aria-labelledby="mns-qo-sheet-title">
			<div class="mns-qo-sheet__backdrop" data-mns-qo-close></div>
			<div class="mns-qo-sheet__panel" tabindex="-1">
				<span class="mns-qo-sheet__handle" aria-hidden="true"></span>
				<header class="mns-qo-sheet__head">
					<h2 class="mns-qo-sheet__title" id="mns-qo-sheet-title"><?php echo esc_html__( 'همهٔ خدمات', 'medyar-nursing-services' ); ?></h2>
					<button type="button" class="mns-qo-sheet__close" data-mns-qo-close aria-label="<?php echo esc_attr( MNS_Copy::t( 'action.close' ) ); ?>">
						<?php echo mns_icon( 'x' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</button>
				</header>
				<div class="mns-qo-sheet__tools">
					<label class="mns-qo-sheet__field">
						<span class="screen-reader-text"><?php echo esc_html__( 'جستجو در خدمات', 'medyar-nursing-services' ); ?></span>
						<span class="mns-qo-sheet__field-ico" aria-hidden="true"><?php echo mns_icon( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<input type="search" data-mns-qo-q placeholder="<?php echo esc_attr__( 'نام خدمت یا آنچه نیاز دارید', 'medyar-nursing-services' ); ?>" autocomplete="off" enterkeyhint="search" maxlength="60">
					</label>
				</div>
				<div class="mns-qo-sheet__chips" role="group" aria-label="<?php echo esc_attr__( 'دسته‌بندی', 'medyar-nursing-services' ); ?>">
					<button type="button" class="mns-qo-sheet__chip is-active" data-mns-qo-chip="" aria-pressed="true"><?php echo esc_html__( 'همه', 'medyar-nursing-services' ); ?></button>
					<?php foreach ( $qo_cats as $qo_c ) : ?>
						<button type="button" class="mns-qo-sheet__chip" data-mns-qo-chip="<?php echo esc_attr( (string) $qo_c['slug'] ); ?>" aria-pressed="false"><?php echo esc_html( (string) $qo_c['label'] ); ?></button>
					<?php endforeach; ?>
				</div>
				<p class="mns-qo-sheet__count" data-mns-qo-count role="status" aria-live="polite"></p>
				<div class="mns-qo-sheet__list" data-mns-qo-list>
					<?php foreach ( $qo_cats as $qo_c ) : ?>
						<section class="mns-qo-group" data-mns-qo-group="<?php echo esc_attr( (string) $qo_c['slug'] ); ?>">
							<h3 class="mns-qo-group__title">
								<span class="mns-qo-group__ico" aria-hidden="true"><?php echo mns_icon( MNS_Services::category_icon( (string) $qo_c['slug'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<span><?php echo esc_html( (string) $qo_c['label'] ); ?></span>
							</h3>
							<ul class="mns-qo-group__rows">
								<?php foreach ( (array) $qo_c['services'] as $qo_s ) : ?>
									<?php
									$qo_slug = (string) ( $qo_s['slug'] ?? '' );
									$qo_kw   = trim( (string) $qo_s['name'] . ' ' . (string) $qo_c['label'] . ' ' . MNS_Services::search_words( $qo_slug ) );
									?>
									<li class="mns-qo-row" data-mns-qo-row data-text="<?php echo esc_attr( $qo_kw ); ?>">
										<a href="<?php echo esc_url( add_query_arg( 'mns_service', $qo_slug, $new_url ) ); ?>">
											<span class="mns-qo-row__name"><?php echo esc_html( (string) $qo_s['name'] ); ?></span>
											<?php if ( ! empty( $qo_s['manual_assign'] ) ) : ?>
												<span class="mns-qo-tag mns-qo-tag--warm"><?php echo esc_html__( 'هماهنگی با پشتیبانی', 'medyar-nursing-services' ); ?></span>
											<?php elseif ( ! empty( $qo_s['requires_rx'] ) ) : ?>
												<span class="mns-qo-tag"><?php echo esc_html__( 'با نسخه', 'medyar-nursing-services' ); ?></span>
											<?php endif; ?>
											<span class="mns-qo-row__go" aria-hidden="true"><?php echo mns_icon( 'chevron', 'mns-icon--dir' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
										</a>
									</li>
								<?php endforeach; ?>
							</ul>
						</section>
					<?php endforeach; ?>
					<div class="mns-qo-sheet__empty" data-mns-qo-empty hidden>
						<strong><?php echo esc_html__( 'خدمتی با این نام پیدا نکردیم', 'medyar-nursing-services' ); ?></strong>
						<p><?php echo esc_html__( 'اشکالی ندارد؛ پشتیبانی همان را برایتان هماهنگ می‌کند.', 'medyar-nursing-services' ); ?></p>
						<div class="mns-qo-sheet__empty-actions">
							<?php if ( '' !== $qo_custom ) : ?>
								<a class="mns-submit-btn mns-qo-sheet__empty-btn" href="<?php echo esc_url( $qo_custom ); ?>"><?php echo esc_html__( 'درخواست خدمت خارج از فهرست', 'medyar-nursing-services' ); ?></a>
							<?php endif; ?>
							<a class="mns-qo-sheet__empty-call" href="<?php echo esc_url( MNS_UI::support_tel_href() ); ?>"><?php echo esc_html__( 'تماس با پشتیبانی', 'medyar-nursing-services' ); ?></a>
						</div>
					</div>
				</div>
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
		<section class="mns-stats-row<?php echo ( $unpaid_n > 0 && $pat_n > 0 ) ? '' : ' mns-stats-row--single'; ?>" aria-label="<?php echo esc_attr__( 'خلاصهٔ حساب', 'medyar-nursing-services' ); ?>">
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
					<span class="mns-stat-card__label"><?php echo esc_html__( 'بیمار ذخیره‌شده', 'medyar-nursing-services' ); ?></span>
					<span class="mns-stat-card__chevron" aria-hidden="true"><?php echo mns_icon( 'chevron' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				</a>
			<?php endif; ?>
		</section>
	<?php endif; ?>
</div>
