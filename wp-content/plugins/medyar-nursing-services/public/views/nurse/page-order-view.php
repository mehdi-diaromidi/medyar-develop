<?php
/**
 * Nurse order workspace (P-28): status-driven. Who and where first (call, address, essentials),
 * then the step cards (checklist, medication when the service has it, report), money after the invoice.
 *
 * The forms behind the step cards are separate pages (next round); the cards show their state.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

MNS_UI::boot_icons();

$use_real = MNS_Nurse_Access::is_real_panel_user( 'nurse' );
/* Canonical query is mns_order; accept legacy ?code= and numeric order id. */
$track_q = '';
if ( isset( $_GET['mns_order'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$track_q = sanitize_text_field( wp_unslash( $_GET['mns_order'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
} elseif ( isset( $_GET['code'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$track_q = sanitize_text_field( wp_unslash( $_GET['code'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}
$by      = array();
$d       = array();
$status  = MNS_Order_Status::ASSIGNED;
$loaded  = false;

$can_staff_view = current_user_can( 'manage_options' )
	|| ( class_exists( 'MNS_Roles', true ) && ( current_user_can( MNS_Roles::CAP_MANAGE_NURSES ) || current_user_can( MNS_Roles::CAP_MANAGE_ORDERS ) ) );

// Deep-link: always try the real order first (nurse assigned, or staff preview).
if ( '' !== $track_q && class_exists( 'MNS_Nurse_Orders_Api', true ) && ( $use_real || $can_staff_view ) ) {
	try {
		$d      = MNS_Nurse_Orders_Api::view_model_for( get_current_user_id(), $track_q );
		$status = (string) ( $d['status'] ?? '' );
		$loaded = true;
	} catch ( MNS_Error $e ) {
		if ( $use_real ) {
			MNS_UI::partial( 'not-found', array( 'panel' => 'nurse' ) );
			return;
		}
	} catch ( \Throwable $e ) {
		if ( $use_real ) {
			MNS_UI::partial( 'not-found', array( 'panel' => 'nurse' ) );
			return;
		}
	}
}

if ( ! $loaded ) {
	MNS_UI::partial( 'not-found', array( 'panel' => 'nurse' ) );
	return;
}

$arr = static function ( $value ): array {
	return is_array( $value ) ? $value : array();
};

$list_url   = MNS_Pages::panel_url( 'nurse', 'orders' );
$view_url   = MNS_Pages::panel_url( 'nurse', 'order-view' );
$code       = (string) ( $d['tracking'] ?? $track_q );
$steps      = $arr( $d['steps'] ?? array() );
$needs_drug = ! empty( $d['needs_drug'] );
$restricted = ! empty( $d['restricted'] );
$finance    = $arr( $d['finance'] ?? array() );
$essentials = $arr( $d['essentials'] ?? array() );
$medical    = $arr( $d['patient_profile'] ?? array() );
$session    = $arr( $d['session'] ?? array() );
$timeline   = $arr( $d['timeline'] ?? array() );

$state_url = static function ( string $to ) use ( $view_url, $code ): string {
	return add_query_arg(
		array(
			'mns_order' => $code,
			'mns_state' => $to,
		),
		$view_url
	);
};

$phase_map     = array(
	'assigned'      => 'draft',
	'in_progress'   => 'draft',
	'medication'    => 'draft',
	'service_ended' => 'ended',
	'invoiced'      => 'submitted',
	'paid'          => 'submitted',
	'completed'     => 'submitted',
);
$checklist_url = add_query_arg(
	array(
		'mns_order'   => $code,
		'mns_phase'   => $phase_map[ $status ] ?? 'draft',
		'mns_service' => 'serum',
	),
	MNS_Pages::panel_url( 'nurse', 'checklist' )
);

$report_url = add_query_arg(
	array(
		'mns_order'   => $code,
		'mns_phase'   => in_array( $status, array( 'service_ended' ), true ) ? 'open' : ( in_array( $status, array( 'invoiced', 'paid', 'completed' ), true ) ? 'submitted' : 'early' ),
		'mns_service' => 'serum',
	),
	MNS_Pages::panel_url( 'nurse', 'report' )
);

$drug_url = add_query_arg(
	array(
		'mns_order' => $code,
		'mns_phase' => in_array( $status, array( 'in_progress', 'medication' ), true ) ? 'draft' : ( 'service_ended' === $status ? 'ended' : ( in_array( $status, array( 'invoiced', 'paid', 'completed' ), true ) ? 'submitted' : 'early' ) ),
	),
	MNS_Pages::panel_url( 'nurse', 'drug' )
);

$hh   = static function ( $h ): string {
	return MNS_Format::digits( sprintf( '%02d:00', (int) $h ) );
};
$slot = MNS_Format::human( (string) ( $d['date'] ?? '' ), false ) . ' ' . $hh( $d['from'] ?? 0 ) . ' ' . __( 'تا', 'medyar-nursing-services' ) . ' ' . $hh( $d['to'] ?? 0 );
if ( ! empty( $d['urgent'] ) ) {
	$slot = MNS_Format::human( (string) ( $d['date'] ?? '' ), false ) . ' · ' . (string) $d['urgent']; // «فوری · رسیدن تا ساعت …»
}

$session_tag = '';
if ( count( $session ) >= 2 ) {
	/* translators: 1: session number, 2: total sessions */
	$session_tag = sprintf( __( 'نوبت %1$s از %2$s', 'medyar-nursing-services' ), MNS_Format::digits( (string) $session[0] ), MNS_Format::digits( (string) $session[1] ) );
}

$status_info = MNS_Order_Status::get( $status );
$step_names  = array(
	'checklist' => __( 'چک‌لیست', 'medyar-nursing-services' ),
	'drug'      => __( 'مرحله‌ی دارو', 'medyar-nursing-services' ),
	'report'    => __( 'گزارش', 'medyar-nursing-services' ),
);

/* Next required step after the service ended: first one that is not final yet. */
$next_step = '';
foreach ( array( 'checklist', 'drug', 'report' ) as $key ) {
	if ( 'drug' === $key && ! $needs_drug ) {
		continue;
	}
	if ( 'submitted' !== (string) ( $steps[ $key ]['state'] ?? 'locked' ) ) {
		$next_step = $key;
		break;
	}
}

/* The step track: start → doing the service (checklist and medicine are its tasks) → report. */
$track  = array();
$s_done = in_array( $status, array( 'in_progress', 'medication', 'service_ended', 'invoiced', 'paid', 'completed' ), true );
$e_done = in_array( $status, array( 'service_ended', 'invoiced', 'paid', 'completed' ), true );
$muted  = in_array( $status, array( 'cancelled', 'needs_review' ), true );
$work_done = 'submitted' === (string) ( $steps['checklist']['state'] ?? '' ) && ( ! $needs_drug || 'submitted' === (string) ( $steps['drug']['state'] ?? '' ) );
$track[] = array( 'label' => __( 'شروع', 'medyar-nursing-services' ), 'state' => $muted ? 'todo' : ( $s_done ? 'done' : 'current' ) );
$track[] = array( 'label' => __( 'انجام خدمت', 'medyar-nursing-services' ), 'state' => $muted ? 'todo' : ( $e_done && $work_done ? 'done' : ( $s_done ? 'current' : 'todo' ) ) );
$track[] = array( 'label' => $step_names['report'], 'state' => $muted || ! $e_done ? 'todo' : ( 'submitted' === (string) ( $steps['report']['state'] ?? '' ) ? 'done' : ( $work_done ? 'current' : 'todo' ) ) );

/* One primary action per status. */
$act = array( 'kind' => 'none' );
if ( 'assigned' === $status ) {
	$can    = ! empty( $d['can_start'] );
	$reason = $can ? '' : (string) ( $d['start_reason'] ?? '' );
	$act    = array(
		'kind'    => 'confirm',
		'label'   => __( 'شروع خدمت', 'medyar-nursing-services' ),
		'enabled' => $can,
		'reason'  => $reason,
		'q'       => __( 'با شروع خدمت، بیمار دیگر نمی‌تواند سفارش را لغو کند. خدمت شروع شود؟', 'medyar-nursing-services' ),
		'yes'     => __( 'بله، شروع شود', 'medyar-nursing-services' ),
		'go'      => $state_url( 'in_progress' ),
		'api'     => 'start',
		'next'    => $checklist_url, // a started service continues in its checklist.
	);
} elseif ( in_array( $status, array( 'in_progress', 'medication' ), true ) ) {
	$act = array(
		'kind'    => 'confirm',
		'label'   => __( 'پایان خدمت', 'medyar-nursing-services' ),
		'enabled' => true,
		'reason'  => '',
		'q'       => __( 'پایان خدمت ثبت شود؟ بعد از آن گزارش پایان مراجعه را تکمیل می‌کنید.', 'medyar-nursing-services' ),
		'yes'     => __( 'بله، پایان خدمت', 'medyar-nursing-services' ),
		'go'      => $state_url( 'service_ended' ),
		'api'     => 'end',
	);
} elseif ( 'service_ended' === $status && '' !== $next_step ) {
	$act = array(
		'kind'  => 'step',
		/* translators: %s: step name */
		'label' => sprintf( __( 'ادامه‌ی %s', 'medyar-nursing-services' ), 'report' === $next_step ? $step_names['report'] : __( 'انجام خدمت', 'medyar-nursing-services' ) ),
		'href'  => 'checklist' === $next_step ? $checklist_url : ( 'report' === $next_step ? $report_url : ( 'drug' === $next_step ? $drug_url : '' ) ),
	);
} elseif ( in_array( $status, array( 'cancelled', 'needs_review' ), true ) ) {
	$act = array( 'kind' => 'support' );
}

$render_action = static function ( string $suffix, string $part = 'all' ) use ( $act, $code, $use_real ): void {
	if ( 'confirm' === $act['kind'] ) :
		$cid = 'mns-nv-confirm-' . $suffix;
		$api = (string) ( $act['api'] ?? '' );
		?>
		<?php if ( 'confirm' !== $part ) : ?>
		<button
			type="button"
			class="mns-submit-btn"
			data-mns-confirm-open="<?php echo esc_attr( $cid ); ?>"
			data-mns-needs-net
			aria-expanded="false"
			aria-controls="<?php echo esc_attr( $cid ); ?>"
			<?php echo $act['enabled'] ? '' : ' disabled aria-describedby="mns-nv-reason-' . esc_attr( $suffix ) . '"'; ?>
		><?php echo esc_html( $act['label'] ); ?></button>
		<?php if ( '' !== $act['reason'] ) : ?>
			<p class="mns-nview__reason" id="mns-nv-reason-<?php echo esc_attr( $suffix ); ?>"><?php echo esc_html( $act['reason'] ); ?></p>
		<?php endif; ?>
		<?php endif; ?>
		<?php if ( 'btn' !== $part ) : ?>
		<div class="mns-collapse" id="<?php echo esc_attr( $cid ); ?>" data-mns-confirm inert>
			<div class="mns-collapse__inner">
				<div class="mns-nview__confirm">
					<p class="mns-nview__confirm-q"><?php echo esc_html( $act['q'] ); ?></p>
					<p class="mns-nview__confirm-err" role="alert" data-mns-confirm-error></p>
					<div class="mns-nview__confirm-actions">
						<button
							type="button"
							class="mns-submit-btn"
							data-mns-confirm-ok
							data-mns-go="<?php echo esc_url( $act['go'] ); ?>"
							<?php if ( $use_real && '' !== $api ) : ?>
								data-mns-exec="<?php echo esc_attr( $api ); ?>"
								data-mns-order="<?php echo esc_attr( $code ); ?>"
								<?php if ( ! empty( $act['next'] ) ) : ?>
									data-mns-next="<?php echo esc_url( $act['next'] ); ?>"
								<?php endif; ?>
							<?php endif; ?>
						><span><?php echo esc_html( $act['yes'] ); ?></span></button>
						<button type="button" class="mns-nview__btn" data-mns-confirm-cancel><?php echo esc_html__( 'انصراف', 'medyar-nursing-services' ); ?></button>
					</div>
				</div>
			</div>
		</div>
		<?php endif; ?>
		<?php
	elseif ( 'step' === $act['kind'] && '' !== $act['href'] ) :
		?>
		<a class="mns-submit-btn mns-nview__link" href="<?php echo esc_url( $act['href'] ); ?>"><?php echo esc_html( $act['label'] ); ?></a>
		<?php
	elseif ( 'step' === $act['kind'] ) :
		?>
		<button type="button" class="mns-submit-btn" data-mns-mock-action data-mns-success="<?php echo esc_attr__( 'فرم این مرحله در گام بعدی ساخته می‌شود.', 'medyar-nursing-services' ); ?>"><?php echo esc_html( $act['label'] ); ?></button>
		<?php
	elseif ( 'support' === $act['kind'] ) :
		MNS_UI::support_call( array( 'variant' => 'solid' ) );
	endif;
};

/**
 * One step card (checklist / medication / report).
 */
$render_step = static function ( string $key, string $icon, string $desc ) use ( $steps, $step_names, $status, $arr, $checklist_url, $report_url, $drug_url ): void {
	$st    = $arr( $steps[ $key ] ?? array() );
	$state = (string) ( $st['state'] ?? 'locked' );
	$chips = array(
		'locked'    => array( __( 'قفل', 'medyar-nursing-services' ), 'is-locked' ),
		'todo'      => array( __( 'شروع‌نشده', 'medyar-nursing-services' ), 'is-todo' ),
		'draft'     => array( __( 'پیش‌نویس', 'medyar-nursing-services' ), 'is-draft' ),
		'submitted' => array( __( 'ثبت‌شده', 'medyar-nursing-services' ), 'is-done' ),
	);
	$chip  = $chips[ $state ] ?? $chips['locked'];
	$lock_text = '';
	if ( 'locked' === $state ) {
		$lock_text = 'report' === $key
			? __( 'بعد از پایان خدمت فعال می‌شود.', 'medyar-nursing-services' )
			: __( 'بعد از شروع خدمت فعال می‌شود.', 'medyar-nursing-services' );
	}
	$btn = '';
	if ( 'todo' === $state ) {
		/* translators: %s: step name */
		$btn = sprintf( __( 'شروع %s', 'medyar-nursing-services' ), $step_names[ $key ] );
	} elseif ( 'draft' === $state ) {
		/* translators: %s: step name */
		$btn = sprintf( __( 'ادامه‌ی %s', 'medyar-nursing-services' ), $step_names[ $key ] );
	} elseif ( 'submitted' === $state ) {
		$btn = __( 'مشاهده', 'medyar-nursing-services' );
	}
	$pct = 0;
	if ( 'checklist' === $key && 'draft' === $state && ! empty( $st['total'] ) ) {
		$pct = (int) round( ( (int) $st['done'] / (int) $st['total'] ) * 100 );
	}
	?>
	<section class="mns-card mns-nview__step is-<?php echo esc_attr( $state ); ?>" aria-labelledby="mns-nv-<?php echo esc_attr( $key ); ?>">
		<div class="mns-nview__step-head">
			<span class="mns-nview__ico" aria-hidden="true"><?php echo mns_icon( $icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<h2 class="mns-nview__step-title" id="mns-nv-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $step_names[ $key ] ); ?></h2>
			<span class="mns-nview__chip <?php echo esc_attr( $chip[1] ); ?>"><?php echo esc_html( $chip[0] ); ?></span>
		</div>
		<p class="mns-nview__step-desc"><?php echo esc_html( '' !== $lock_text ? $lock_text : $desc ); ?></p>
		<?php if ( 'draft' === $state && 'checklist' === $key ) : ?>
			<div class="mns-nview__meter" aria-hidden="true"><span style="width:<?php echo esc_attr( (string) $pct ); ?>%"></span></div>
			<p class="mns-nview__step-meta">
				<?php
				/* translators: 1: done, 2: total */
				$done_n  = (int) ( $st['done'] ?? 0 );
				$total_n = (int) ( $st['total'] ?? 0 );
				echo esc_html( sprintf( '%1$s از %2$s مورد الزامی', MNS_Format::digits( (string) $done_n ), MNS_Format::digits( (string) $total_n ) ) );
				?>
			</p>
		<?php endif; ?>
		<?php if ( 'draft' === $state && 'in_progress' === $status && 'checklist' === $key ) : ?>
			<p class="mns-nview__step-meta"><?php echo esc_html__( 'ثبت نهایی بعد از پایان خدمت ممکن است.', 'medyar-nursing-services' ); ?></p>
		<?php endif; ?>
		<?php if ( '' !== $btn && 'checklist' === $key ) : ?>
			<a class="mns-nview__btn<?php echo 'submitted' === $state ? '' : ' mns-nview__btn--primary'; ?>" href="<?php echo esc_url( $checklist_url ); ?>"><?php echo esc_html( $btn ); ?></a>
		<?php elseif ( '' !== $btn && 'drug' === $key ) : ?>
			<a class="mns-nview__btn<?php echo 'submitted' === $state ? '' : ' mns-nview__btn--primary'; ?>" href="<?php echo esc_url( $drug_url ); ?>"><?php echo esc_html( $btn ); ?></a>
		<?php elseif ( '' !== $btn && 'report' === $key ) : ?>
			<a class="mns-nview__btn<?php echo 'submitted' === $state ? '' : ' mns-nview__btn--primary'; ?>" href="<?php echo esc_url( $report_url ); ?>"><?php echo esc_html( $btn ); ?></a>
		<?php elseif ( '' !== $btn ) : ?>
			<button type="button" class="mns-nview__btn<?php echo 'submitted' === $state ? '' : ' mns-nview__btn--primary'; ?>" data-mns-mock-action data-mns-success="<?php echo esc_attr__( 'فرم این مرحله در گام بعدی ساخته می‌شود.', 'medyar-nursing-services' ); ?>"><?php echo esc_html( $btn ); ?></button>
		<?php endif; ?>
	</section>
	<?php
};

/** «انجام خدمت»: the checklist and, when needed, the medicine form — open from the moment the service starts. */
$render_work = static function () use ( $steps, $status, $needs_drug, $checklist_url, $drug_url ): void {
	$open  = ! in_array( $status, array( 'submitted', 'assigned' ), true );
	$tasks = array( array( 'checklist', 'checklist', __( 'چک‌لیست خدمت', 'medyar-nursing-services' ), __( 'علائم، کارهای انجام‌شده و اقلام مصرفی', 'medyar-nursing-services' ), $checklist_url ) );
	if ( $needs_drug ) {
		$tasks[] = array( 'drug', 'pill', __( 'ثبت دارو', 'medyar-nursing-services' ), __( 'مشاوره با پزشک پیش از دادن دارو', 'medyar-nursing-services' ), $drug_url );
	}
	?>
	<section class="mns-card mns-nview__step mns-nview__work" aria-labelledby="mns-nv-work">
		<div class="mns-nview__step-head">
			<span class="mns-nview__ico" aria-hidden="true"><?php echo mns_icon( 'activity' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<h2 class="mns-nview__step-title" id="mns-nv-work"><?php echo esc_html__( 'انجام خدمت', 'medyar-nursing-services' ); ?></h2>
		</div>
		<?php if ( ! $open ) : ?>
			<p class="mns-nview__step-desc"><?php echo esc_html__( 'بعد از شروع خدمت فعال می‌شود.', 'medyar-nursing-services' ); ?></p>
		<?php endif; ?>
		<ul class="mns-nview__tasks">
			<?php foreach ( $tasks as $t ) : ?>
				<?php
				$state = (string) ( $steps[ $t[0] ]['state'] ?? 'locked' );
				$done  = 'submitted' === $state;
				$tag   = $open ? 'a' : 'div';
				$chip  = $done ? __( 'ثبت‌شده', 'medyar-nursing-services' ) : ( 'draft' === $state ? __( 'پیش‌نویس', 'medyar-nursing-services' ) : ( $open ? __( 'شروع', 'medyar-nursing-services' ) : __( 'قفل', 'medyar-nursing-services' ) ) );
				?>
				<li>
					<<?php echo esc_html( $tag ); ?> data-mns-key="<?php echo esc_attr( $t[0] ); ?>" class="mns-nview__task<?php echo $done ? ' is-done' : ''; ?><?php echo $open ? '' : ' is-locked'; ?>"<?php echo $open ? ' href="' . esc_url( $t[4] ) . '"' : ''; ?>>
						<span class="mns-nview__task-ico" aria-hidden="true"><?php echo mns_icon( $done ? 'check' : $t[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span class="mns-nview__task-text"><b><?php echo esc_html( $t[2] ); ?></b><small><?php echo esc_html( $t[3] ); ?></small></span>
						<span class="mns-nview__task-state"><?php echo esc_html( $chip ); ?></span>
					</<?php echo esc_html( $tag ); ?>>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>
	<?php
};

$after_end = in_array( $status, array( 'service_ended', 'invoiced', 'paid', 'completed' ), true );
?>
<div class="mns-nview<?php echo $after_end ? ' is-after' : ''; ?>" data-mns-ndash>
	<p class="mns-breadcrumb mns-nview__back">
		<a href="<?php echo esc_url( $list_url ); ?>">
			<span class="mns-breadcrumb__icon" aria-hidden="true"><?php echo mns_icon( 'chevron', 'mns-icon--dir' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<?php echo esc_html__( 'سفارش‌های من', 'medyar-nursing-services' ); ?>
		</a>
	</p>


	<div class="mns-collapse mns-nview__net" data-mns-net inert>
		<div class="mns-collapse__inner">
			<p class="mns-nview__netmsg" role="status"><?php echo esc_html__( 'اتصال برقرار نیست؛ تا وصل شدن دوباره، ثبت شروع و پایان خدمت ممکن نیست.', 'medyar-nursing-services' ); ?></p>
		</div>
	</div>

	<div class="mns-form-notice mns-notice" data-mns-notice hidden tabindex="-1"></div>

	<section class="mns-card mns-nview__head" aria-labelledby="mns-nv-title">
		<?php /* Same head as the dashboard "now" card: status badge, then the time as a bar chip. */ ?>
		<div class="mns-nview__head-top">
			<?php MNS_UI::status_badge( $status ); ?>
			<span class="mns-nview__slotbar<?php echo in_array( $status, array( 'in_progress', 'medication' ), true ) ? ' is-live' : ''; ?>"><?php echo esc_html( $slot ); ?></span>
		</div>
		<h1 class="mns-nview__title" id="mns-nv-title">
			<?php $head_ico = ! empty( $d['cat_icon'] ) ? (string) $d['cat_icon'] : MNS_Services::category_icon_for_label( (string) ( $d['service'] ?? '' ) ); ?>
			<?php if ( '' !== $head_ico ) : ?>
				<span class="mns-nview__cat-ico" aria-hidden="true"><?php echo mns_icon( $head_ico ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<?php endif; ?>
			<span class="mns-nview__title-text"><?php echo esc_html( (string) ( $d['service'] ?? '' ) ); ?></span>
		</h1>
		<div class="mns-nview__tags">
			<?php if ( '' !== $session_tag ) : ?>
				<span class="mns-nview__tag"><?php echo esc_html( $session_tag ); ?></span>
			<?php endif; ?>
			<?php if ( ! empty( $d['urgent'] ) ) : ?>
				<span class="mns-nview__tag mns-nview__tag--urgent"><?php echo esc_html__( 'فوری', 'medyar-nursing-services' ); ?></span>
			<?php endif; ?>
			<button type="button" class="mns-nview__tag mns-nview__tag--code" dir="ltr" data-mns-copy="<?php echo esc_attr( $code ); ?>" aria-label="<?php echo esc_attr__( 'کپی کد پیگیری', 'medyar-nursing-services' ); ?>">
				<?php echo esc_html( MNS_Format::digits( $code ) ); ?>
				<span aria-hidden="true"><?php echo mns_icon( 'copy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			</button>
		</div>

		<?php if ( ! empty( $d['changed'] ) && ! empty( $d['time_changed'] ) ) : ?>
			<div class="mns-collapse is-open mns-nview__note-wrap" data-mns-note>
				<div class="mns-collapse__inner">
					<div class="mns-nview__note is-warn">
						<span class="mns-nview__note-ico" aria-hidden="true"><?php echo mns_icon( 'clock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span class="mns-nview__note-text">
							<b><?php echo esc_html__( 'زمان این سفارش تغییر کرد', 'medyar-nursing-services' ); ?></b>
							<small><?php echo esc_html( (string) $d['time_changed']['from'] ); ?> ← <?php echo esc_html( (string) $d['time_changed']['to'] ); ?></small>
						</span>
						<button type="button" class="mns-nview__btn mns-nview__btn--sm" data-mns-note-dismiss><?php echo esc_html__( 'دیدم', 'medyar-nursing-services' ); ?></button>
					</div>
				</div>
			</div>
		<?php endif; ?>

		<?php if ( 'cancelled' === $status ) : ?>
			<div class="mns-nview__note">
				<span class="mns-nview__note-ico" aria-hidden="true"><?php echo mns_icon( 'x-circle' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="mns-nview__note-text">
					<b>
						<?php
						/* translators: %s: who cancelled */
						echo esc_html( sprintf( __( 'این سفارش توسط %s لغو شد', 'medyar-nursing-services' ), (string) ( $d['cancelled_by'] ?? '' ) ) );
						?>
					</b>
					<small><?php echo esc_html__( 'اقدامی لازم نیست.', 'medyar-nursing-services' ); ?></small>
				</span>
			</div>
		<?php elseif ( 'needs_review' === $status ) : ?>
			<div class="mns-nview__note is-warn">
				<span class="mns-nview__note-ico" aria-hidden="true"><?php echo mns_icon( 'alert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="mns-nview__note-text">
					<b><?php echo esc_html__( 'این سفارش در حال بررسی همکاران مدیار است', 'medyar-nursing-services' ); ?></b>
					<small><?php echo esc_html( (string) ( $d['review_why'] ?? '' ) ); ?></small>
				</span>
			</div>
		<?php endif; ?>

		<?php if ( 'invoiced' === $status || ( 'service_ended' === $status && '' === $next_step ) ) : ?>
			<div class="mns-nview__note is-warn mns-nview__paywait" data-mns-wait role="status">
				<span class="mns-nview__note-ico" aria-hidden="true"><?php echo mns_icon( 'clock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="mns-nview__note-text">
					<b><?php echo esc_html__( 'در انتظار پرداخت بیمار', 'medyar-nursing-services' ); ?></b>
					<small>
						<?php
						echo esc_html(
							'invoiced' === $status
								? __( 'فاکتور صادر شده است؛ سهم شما پس از پرداخت بیمار واریز می‌شود.', 'medyar-nursing-services' )
								: __( 'کارهای شما تمام شد. فاکتور برای بیمار صادر می‌شود و سهم شما پس از پرداخت او واریز می‌شود.', 'medyar-nursing-services' )
						);
						?>
					</small>
				</span>
			</div>
		<?php endif; ?>

		<?php if ( ! empty( $track ) ) : ?>
			<ol class="mns-nview__track" aria-label="<?php echo esc_attr__( 'مراحل این خدمت', 'medyar-nursing-services' ); ?>">
				<?php foreach ( $track as $ti => $t ) : ?>
					<li data-mns-track="<?php echo esc_attr( (string) ( array( 'start', 'work', 'report' )[ $ti ] ?? '' ) ); ?>" class="mns-nview__track-step is-<?php echo esc_attr( $t['state'] ); ?>"<?php echo 'current' === $t['state'] ? ' aria-current="step"' : ''; ?>>
						<span class="mns-nview__track-bar" aria-hidden="true"></span>
						<span class="mns-nview__track-label"><?php echo esc_html( $t['label'] ); ?></span>
						<?php if ( 'done' === $t['state'] ) : ?>
							<span class="screen-reader-text"><?php echo esc_html__( 'انجام شده', 'medyar-nursing-services' ); ?></span>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ol>
		<?php endif; ?>

		<?php if ( 'none' !== $act['kind'] ) : ?>
			<div class="mns-nview__action mns-nview__action--head<?php echo 'support' === $act['kind'] ? ' is-support' : ''; ?>"><?php $render_action( 'd', 'btn' ); ?></div>
			<?php if ( 'confirm' === $act['kind'] ) : ?>
				<div class="mns-nview__confirm-row"><?php $render_action( 'd', 'confirm' ); ?></div>
			<?php endif; ?>
		<?php endif; ?>
	</section>

	<div class="mns-nview__cols">
		<div class="mns-nview__side">
			<section class="mns-card mns-nview__person" aria-labelledby="mns-nv-person">
				<div class="mns-nview__person-head">
					<span class="mns-nview__ico" aria-hidden="true"><?php echo mns_icon( 'user' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<div class="mns-nview__person-text">
						<h2 class="mns-nview__person-name" id="mns-nv-person"><?php echo esc_html( (string) ( $d['patient'] ?? '' ) ); ?></h2>
						<span class="mns-nview__person-meta"><?php echo esc_html( implode( ' · ', array_filter( array( $restricted ? '' : (string) ( $d['patient_meta'] ?? '' ), (string) ( $d['area'] ?? '' ) ), 'strlen' ) ) ); ?></span>
					</div>
				</div>
				<?php if ( $restricted ) : ?>
					<p class="mns-nview__hint"><?php echo esc_html__( 'تلفن و آدرس بیمار بعد از تکمیل یا لغو سفارش حذف می‌شود.', 'medyar-nursing-services' ); ?></p>
				<?php else : ?>
					<?php
					$nv_address = trim( (string) ( $d['address'] ?? '' ) );
					$nv_phone   = (string) ( $d['phone'] ?? '' );
					/* «مسیریابی» whenever there is somewhere to go: the patient's pin, otherwise the written address. */
					$nv_point = ! empty( $d['location'] ) && is_array( $d['location'] ) ? $d['location'] : null;
					$nv_route = (string) ( $d['map_url'] ?? '' );
					if ( '' === $nv_route && ( $nv_point || '' !== $nv_address ) ) {
						$nv_route = MNS_Geo_Point::map_url( $nv_point, $nv_address );
					}
					?>
					<?php if ( '' !== $nv_address || '' !== $nv_phone ) : ?>
					<ul class="mns-nview__contact">
						<?php if ( '' !== $nv_address ) : ?>
						<li class="mns-nview__line">
							<span class="mns-nview__line-ico" aria-hidden="true"><?php echo mns_icon( 'map-pin' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<span class="mns-nview__line-text">
								<span class="mns-nview__line-main"><?php echo esc_html( $nv_address ); ?></span>
								<span class="mns-nview__line-note<?php echo $nv_point ? ' is-exact' : ''; ?>"><?php echo $nv_point ? esc_html__( 'موقعیت دقیق روی نقشه ثبت شده', 'medyar-nursing-services' ) : esc_html__( 'بدون موقعیت دقیق؛ مسیریابی با همین نشانی', 'medyar-nursing-services' ); ?></span>
							</span>
							<button type="button" class="mns-nview__copy" data-mns-copy="<?php echo esc_attr( $nv_address ); ?>" aria-label="<?php echo esc_attr__( 'کپی آدرس', 'medyar-nursing-services' ); ?>">
								<?php echo mns_icon( 'copy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							</button>
						</li>
						<?php endif; ?>
						<?php if ( '' !== $nv_phone ) : ?>
						<li class="mns-nview__line">
							<span class="mns-nview__line-ico" aria-hidden="true"><?php echo mns_icon( 'phone' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<span class="mns-nview__line-text">
								<span class="mns-nview__line-main mns-nview__line-num"><bdi dir="ltr"><?php echo esc_html( MNS_Format::mobile( $nv_phone ) ); ?></bdi></span>
								<span class="mns-nview__line-note"><?php echo esc_html__( 'شماره‌ی تماس بیمار', 'medyar-nursing-services' ); ?></span>
							</span>
							<button type="button" class="mns-nview__copy" data-mns-copy="<?php echo esc_attr( preg_replace( '/\D+/', '', $nv_phone ) ); ?>" aria-label="<?php echo esc_attr__( 'کپی شماره', 'medyar-nursing-services' ); ?>">
								<?php echo mns_icon( 'copy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							</button>
						</li>
						<?php endif; ?>
					</ul>
					<?php endif; ?>
					<?php if ( '' !== $nv_route || '' !== $nv_phone ) : ?>
					<div class="mns-nview__acts">
						<?php if ( '' !== $nv_route ) : ?>
							<a class="mns-nview__act mns-nview__act--go" href="<?php echo esc_url( $nv_route ); ?>" target="_blank" rel="noopener noreferrer"><?php echo mns_icon( 'navigate' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php echo esc_html__( 'مسیریابی', 'medyar-nursing-services' ); ?></span></a>
						<?php endif; ?>
						<?php if ( '' !== $nv_phone ) : ?>
							<a class="mns-nview__act" href="tel:<?php echo esc_attr( preg_replace( '/\D+/', '', $nv_phone ) ); ?>"><?php echo mns_icon( 'phone' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php echo esc_html__( 'تماس', 'medyar-nursing-services' ); ?></span></a>
						<?php endif; ?>
					</div>
					<?php endif; ?>
					<?php if ( $nv_point ) : ?>
						<?php $nv_pair = MNS_Geo_Point::pair( $nv_point ); ?>
						<div class="mns-nview__more">
							<?php /* «geo:» opens the phone's own map apps (Neshan, Balad, …); the script shows it on Android only. */ ?>
							<a class="mns-nview__morelink" href="<?php echo esc_url( 'geo:' . $nv_pair . '?q=' . $nv_pair, array( 'geo' ) ); ?>" data-mns-geo-app hidden><?php echo mns_icon( 'map' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php echo esc_html__( 'باز کردن در برنامه‌ی مسیریاب', 'medyar-nursing-services' ); ?></span></a>
							<button type="button" class="mns-nview__morelink" data-mns-copy="<?php echo esc_attr( $nv_pair ); ?>"><?php echo mns_icon( 'copy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php echo esc_html__( 'کپی مختصات', 'medyar-nursing-services' ); ?></span></button>
						</div>
					<?php endif; ?>
					<?php if ( '' === $nv_address && '' === $nv_phone ) : ?>
						<p class="mns-nview__hint"><?php echo esc_html__( 'تلفن و نشانی بیمار برای این سفارش دیگر نمایش داده نمی‌شود.', 'medyar-nursing-services' ); ?></p>
					<?php endif; ?>
				<?php endif; ?>
			</section>

			<?php if ( ! $restricted && ( ! empty( $essentials ) || ! empty( $medical ) || ! empty( $d['notes'] ) ) ) : ?>
				<section class="mns-card mns-nview__ess" aria-labelledby="mns-nv-ess">
					<h2 class="mns-nview__ess-title" id="mns-nv-ess">
						<span aria-hidden="true"><?php echo mns_icon( 'alert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<?php echo esc_html__( 'قبل از رفتن بخوانید', 'medyar-nursing-services' ); ?>
					</h2>
					<?php if ( ! empty( $essentials ) ) : ?>
						<ul class="mns-nview__ess-chips">
							<?php foreach ( $essentials as $e ) : ?>
								<li class="mns-nview__ess-chip is-<?php echo esc_attr( (string) ( $e['tone'] ?? 'info' ) ); ?>"><?php echo esc_html( (string) ( $e['label'] ?? '' ) ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
					<?php if ( ! empty( $medical ) ) : ?>
						<ul class="mns-nview__ess-chips">
							<?php foreach ( $medical as $m ) : ?>
								<li class="mns-nview__ess-chip is-<?php echo esc_attr( (string) ( $m['tone'] ?? 'info' ) ); ?>"><?php echo esc_html( (string) ( $m['label'] ?? '' ) ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
					<?php if ( ! empty( $d['notes'] ) ) : ?>
						<p class="mns-nview__ess-note">
							<b><?php echo esc_html__( 'توضیح بیمار:', 'medyar-nursing-services' ); ?></b>
							<?php echo esc_html( (string) $d['notes'] ); ?>
						</p>
					<?php endif; ?>
				</section>
			<?php endif; ?>
		</div>

		<div class="mns-nview__main">
			<?php if ( ! in_array( $status, array( 'cancelled', 'needs_review' ), true ) ) : ?>
				<?php
				$render_work();
				$render_step( 'report', 'report', __( 'بعد از ثبت گزارش، فاکتور صادر و سهم شما محاسبه می‌شود.', 'medyar-nursing-services' ) );
				?>
			<?php endif; ?>

			<?php if ( ! empty( $finance ) ) : ?>
				<section class="mns-card mns-nview__money" aria-labelledby="mns-nv-money">
					<h2 class="mns-nview__step-title" id="mns-nv-money"><?php echo esc_html__( 'سهم شما', 'medyar-nursing-services' ); ?></h2>
					<p class="mns-nview__share"><?php echo esc_html( MNS_Format::toman( $finance['share'] ?? 0 ) ); ?></p>
					<p class="mns-nview__hint"><?php echo esc_html__( '۹۰٪ از مبلغ نهایی فاکتور', 'medyar-nursing-services' ); ?> · <?php echo esc_html( MNS_Format::toman( $finance['total'] ?? 0 ) ); ?></p>
					<?php if ( 'paid' === ( $finance['state'] ?? '' ) ) : ?>
						<p class="mns-nview__paid">
							<span aria-hidden="true"><?php echo mns_icon( 'check-circle' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<?php
							/* translators: 1: date, 2: transaction code */
							echo esc_html( sprintf( __( 'به کیف پول شما اضافه شد · %1$s · کد %2$s', 'medyar-nursing-services' ), (string) ( $finance['paid_at'] ?? '' ), MNS_Format::digits( (string) ( $finance['tx'] ?? '' ) ) ) );
							?>
						</p>
					<?php else : ?>
						<p class="mns-nview__wait">
							<span aria-hidden="true"><?php echo mns_icon( 'clock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<?php echo esc_html__( 'در انتظار پرداخت بیمار؛ بعد از پرداخت به کیف پول شما اضافه می‌شود و تا آن موقع قابل برداشت نیست.', 'medyar-nursing-services' ); ?>
						</p>
					<?php endif; ?>
					<button type="button" class="mns-nview__fold" data-mns-fold aria-expanded="false" aria-controls="mns-nv-rows">
						<?php echo esc_html__( 'ردیف‌های فاکتور', 'medyar-nursing-services' ); ?>
						<span aria-hidden="true"><?php echo mns_icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					</button>
					<div class="mns-collapse" id="mns-nv-rows" inert>
						<div class="mns-collapse__inner">
							<ul class="mns-nview__rows">
								<?php foreach ( $arr( $finance['rows'] ?? array() ) as $row ) : ?>
									<li><span><?php echo esc_html( (string) ( $row['label'] ?? '' ) ); ?></span><b><?php echo esc_html( MNS_Format::toman( $row['amount'] ?? 0 ) ); ?></b></li>
								<?php endforeach; ?>
							</ul>
						</div>
					</div>
					<?php if ( 'paid' === ( $finance['state'] ?? '' ) ) : ?>
						<a class="mns-nview__btn mns-nview__btn--wide" href="<?php echo esc_url( class_exists( 'MTW_MyAccount_UI' ) ? MTW_MyAccount_UI::section_url( 'withdrawal' ) : '#' ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'مشاهده در کیف پول', 'medyar-nursing-services' ); ?><?php echo MNS_UI::exit_icon(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
					<?php endif; ?>
				</section>
			<?php endif; ?>

			<?php if ( ! empty( $timeline ) ) : ?>
				<section class="mns-card mns-nview__tl">
					<button type="button" class="mns-nview__fold" data-mns-fold aria-expanded="false" aria-controls="mns-nv-tl">
						<?php echo esc_html__( 'تایم‌لاین سفارش', 'medyar-nursing-services' ); ?>
						<span aria-hidden="true"><?php echo mns_icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					</button>
					<div class="mns-collapse" id="mns-nv-tl" inert>
						<div class="mns-collapse__inner">
							<ol class="mns-nview__events">
								<?php foreach ( $timeline as $e ) : ?>
									<li><span><?php echo esc_html( (string) ( $e['label'] ?? '' ) ); ?></span><small><?php echo esc_html( MNS_Format::digits( (string) ( $e['at'] ?? '' ) ) ); ?></small></li>
								<?php endforeach; ?>
							</ol>
						</div>
					</div>
				</section>
			<?php endif; ?>

			<?php
			/* Giving the order back: only the assigned nurse, only before the start; locked when the admin forced it. */
			$release = $loaded && class_exists( 'MNS_Nurse_Release', true ) ? MNS_Nurse_Release::state( $code, get_current_user_id() ) : null;
			if ( $release ) {
				foreach ( array( 'css', 'js' ) as $release_type ) {
					$release_file = 'assets/' . $release_type . '/nurse-release.' . $release_type;
					$release_ver  = MNS_VERSION . '.' . (string) @filemtime( MNS_PLUGIN_DIR . $release_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					if ( 'css' === $release_type ) {
						wp_enqueue_style( 'mns-nurse-release', MNS_PLUGIN_URL . $release_file, array(), $release_ver );
					} else {
						wp_enqueue_script( 'mns-nurse-release', MNS_PLUGIN_URL . $release_file, array(), $release_ver, true );
					}
				}
			}
			?>
			<section class="mns-card mns-nview__help">
				<h2 class="mns-nview__help-title"><?php echo esc_html__( 'مشکل دارم یا نیاز به تغییر', 'medyar-nursing-services' ); ?></h2>
				<p class="mns-nview__hint"><?php echo $release ? esc_html__( 'برای تغییر زمان، اصلاح اطلاعات ثبت‌شده یا هر مشکل دیگر با پشتیبانی تماس بگیرید.', 'medyar-nursing-services' ) : esc_html__( 'برای لغو، تغییر زمان، اصلاح اطلاعات ثبت‌شده یا هر مشکل دیگر با پشتیبانی تماس بگیرید.', 'medyar-nursing-services' ); ?></p>
				<?php MNS_UI::support_call( array( 'variant' => 'outline' ) ); ?>
				<?php if ( $release ) : ?>
					<div class="mns-release" data-mns-release data-code="<?php echo esc_attr( $code ); ?>" data-done-url="<?php echo esc_url( $list_url ); ?>">
						<?php if ( $release['forced'] ) : ?>
							<button type="button" disabled aria-describedby="mns-release-why"><?php echo esc_html__( 'لغو سفارش', 'medyar-nursing-services' ); ?></button>
							<p class="mns-release__why" id="mns-release-why">
								<?php
								echo '' !== $release['reason']
									/* translators: %s: the admin's reason */
									? esc_html( sprintf( __( 'تخصیص اجباری توسط ادمین. دلیل: %s', 'medyar-nursing-services' ), $release['reason'] ) )
									: esc_html__( 'این سفارش به‌صورت اجباری توسط ادمین به شما تخصیص داده شده است.', 'medyar-nursing-services' );
								?>
							</p>
						<?php elseif ( ! empty( $release['late'] ) ) : ?>
							<button type="button" disabled aria-describedby="mns-release-why"><?php echo esc_html__( 'لغو سفارش', 'medyar-nursing-services' ); ?></button>
							<p class="mns-release__why" id="mns-release-why">
								<?php
								/* translators: %s: hours before the slot */
								echo esc_html( sprintf( __( 'لغو فقط تا %s ساعت پیش از شروع بازه ممکن است؛ حالا با پشتیبانی تماس بگیرید.', 'medyar-nursing-services' ), MNS_Format::digits( (string) (int) $release['hours'] ) ) );
								?>
							</p>
						<?php else : ?>
							<button type="button" data-mns-release-open aria-expanded="false" aria-controls="mns-release-panel"><?php echo esc_html__( 'لغو سفارش', 'medyar-nursing-services' ); ?></button>
							<div class="mns-release__panel" id="mns-release-panel" data-mns-release-panel hidden>
								<label>
									<span><?php echo esc_html__( 'دلیل لغو', 'medyar-nursing-services' ); ?></span>
									<textarea rows="3" maxlength="300"></textarea>
								</label>
								<p class="mns-release__why is-error" data-mns-release-error role="alert" hidden></p>
								<p class="mns-release__why"><?php echo esc_html__( 'سفارش از فهرست شما برداشته و برای پرستار دیگری در نظر گرفته می‌شود.', 'medyar-nursing-services' ); ?></p>
								<div class="mns-release__row">
									<button type="button" class="mns-release__yes" data-mns-release-yes><?php echo esc_html__( 'بله، لغو شود', 'medyar-nursing-services' ); ?></button>
									<button type="button" class="mns-release__back" data-mns-release-back><?php echo esc_html__( 'بازگشت', 'medyar-nursing-services' ); ?></button>
								</div>
							</div>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</section>
		</div>
	</div>

	<?php
	if ( $use_real ) {
		MNS_Nurse_Review::nurse_card( $code, get_current_user_id() );
	}
	?>

	<?php if ( in_array( $act['kind'], array( 'confirm', 'step' ), true ) ) : ?>
		<div class="mns-nview__bar">
			<?php $render_action( 'm' ); ?>
		</div>
	<?php endif; ?>
</div>
