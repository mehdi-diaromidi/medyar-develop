<?php
/**
 * Patient: saved people. One card per person (who, details, order / delete), add form folds open in place.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

MNS_UI::boot_icons();

$use_real = MNS_Nurse_Access::is_real_panel_user( 'patient' )
	|| ( is_user_logged_in() && current_user_can( 'manage_options' ) && class_exists( 'MNS_Role_Switch', true ) && MNS_Role_Switch::host_allowed() );

if ( $use_real ) {
	$owner = get_current_user_id();
	$items = array();
	foreach ( MNS_Patients::list_for( $owner ) as $p ) {
		$pid     = (int) $p['id'];
		$profile = MNS_Patients::profile( $owner, $pid );
		$is_self = 'self' === $p['kind'];
		$rel     = $is_self ? 'self' : (string) ( $profile['relation'] ?? 'other' );
		$items[] = array(
			'id'             => (string) $pid,
			'name'           => (string) $p['name'],
			'is_self'        => $is_self,
			'relation'       => 'other' === $rel && ! empty( $profile['relation_other'] ) ? (string) $profile['relation_other'] : ( MNS_Patients::RELATIONS[ $rel ] ?? '' ),
			'relation_key'   => $rel,
			'relation_other' => (string) ( $profile['relation_other'] ?? '' ),
			'age'            => isset( $profile['age'] ) ? (string) $profile['age'] : '',
			'gender'         => (string) $p['gender'],
			'gender_label'   => 'male' === $p['gender'] ? 'آقا' : ( 'female' === $p['gender'] ? 'خانم' : '' ),
			'phone'          => (string) $p['phone'],
			'call'           => ! empty( $p['call'] ),
			'conditions'     => (array) ( $profile['conditions'] ?? array() ),
			'comorbidities'  => (string) ( $profile['conditions_other'] ?? '' ),
			'allergy'        => (string) ( $profile['allergy'] ?? 'no' ),
			'allergy_detail' => (string) ( $profile['allergy_detail'] ?? '' ),
			'mobility'       => (string) ( $profile['mobility'] ?? 'independent' ),
			'medications'    => (string) ( $profile['medications'] ?? '' ),
		);
	}
} else {
	$data  = MNS_Static_Fixtures::get( 'patient/patients_list' );
	$items = isset( $data['items'] ) && is_array( $data['items'] ) ? $data['items'] : array();
}

foreach ( $items as $i => $row ) {
	$pid = $use_real ? (int) $row['id'] : 0;
	list( $items[ $i ]['first_name'], $items[ $i ]['last_name'] ) = MNS_Patients::name_parts(
		(string) ( $row['name'] ?? '' ),
		$pid ? MNS_Patients::profile( $owner, $pid ) : array()
	);
}

if ( MNS_Dev::is( 'empty' ) ) {
	$items = array();
}

$show_form = MNS_Dev::is( 'form' ) || ( isset( $_GET['mns_form'] ) && '1' === (string) wp_unslash( $_GET['mns_form'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$new_order = MNS_Pages::panel_url( 'patient', 'new-order' );
$profile_url = function_exists( 'wc_get_account_endpoint_url' )
	? (string) wc_get_account_endpoint_url( 'edit-account' )
	: ( function_exists( 'wc_get_page_permalink' )
		? trailingslashit( (string) wc_get_page_permalink( 'myaccount' ) ) . 'edit-account/'
		: home_url( '/my-account/edit-account/' ) );

/* Medical profile options (product suggestion; in the real backend this list is a setting). */
$conditions      = array(
	'diabetes'     => __( 'دیابت', 'medyar-nursing-services' ),
	'hypertension' => __( 'فشار خون', 'medyar-nursing-services' ),
	'heart'        => __( 'بیماری قلبی', 'medyar-nursing-services' ),
	'kidney'       => __( 'بیماری کلیوی', 'medyar-nursing-services' ),
	'respiratory'  => __( 'آسم و تنفسی', 'medyar-nursing-services' ),
	'epilepsy'     => __( 'صرع', 'medyar-nursing-services' ),
	'bleeding'     => __( 'رقیق‌کنندهٔ خون یا اختلال انعقاد', 'medyar-nursing-services' ),
	'pregnancy'    => __( 'بارداری', 'medyar-nursing-services' ),
);
$mobility_labels = array(
	'assisted'  => __( 'نیازمند کمک', 'medyar-nursing-services' ),
	'bedridden' => __( 'زمین‌گیر', 'medyar-nursing-services' ),
);

ob_start();
?>
<button type="button" class="mns-submit-btn mns-pat__add" data-mns-collapse-toggle aria-expanded="<?php echo $show_form ? 'true' : 'false'; ?>" aria-controls="mns-pat-form">
	<?php echo mns_icon( 'plus' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<span><?php echo esc_html__( 'افزودن کاربر', 'medyar-nursing-services' ); ?></span>
</button>
<?php
$pat_add = ob_get_clean();
?>
<div class="mns-pat-shell">
<?php
MNS_UI::page_header(
	array(
		'title'   => __( 'کاربران من', 'medyar-nursing-services' ),
		'lead'    => __( 'افرادی که می‌توانید برایشان سفارش ثبت کنید.', 'medyar-nursing-services' ),
		'icon'    => 'users',
		'actions' => $pat_add,
	)
);
?>
<div class="mns-pat"<?php if ( $use_real ) : ?> data-mns-patients data-rest="<?php echo esc_url( rest_url( 'mns/v1/patient/patients' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>"<?php endif; ?>>
	<div class="mns-form-notice mns-notice" data-mns-notice hidden tabindex="-1"></div>

	<div class="mns-pat__collapse<?php echo $show_form ? ' is-open' : ''; ?>" id="mns-pat-form"<?php echo $show_form ? '' : ' inert'; ?>>
		<div class="mns-pat__collapse-inner">
			<form class="mns-pat__form" method="post"<?php echo $use_real ? ' data-mns-pat-form novalidate' : ' data-mns-mock="ok" data-mns-success="' . esc_attr__( 'کاربر جدید ذخیره شد.', 'medyar-nursing-services' ) . '"'; ?>>
				<input type="hidden" name="id" value="">
				<h2 class="mns-pat__form-title" data-mns-pat-title data-add="<?php echo esc_attr__( 'افزودن کاربر', 'medyar-nursing-services' ); ?>" data-edit="<?php echo esc_attr__( 'ویرایش کاربر', 'medyar-nursing-services' ); ?>"><?php echo esc_html__( 'افزودن کاربر', 'medyar-nursing-services' ); ?></h2>
				<div class="mns-pat__grid">
					<label class="mns-field-block mns-pat__f-first">
						<span class="mns-field-block__label"><?php echo esc_html__( 'نام', 'medyar-nursing-services' ); ?><span class="mns-req" aria-hidden="true">*</span></span>
						<span class="arp-field-block__control"><input name="first_name" required maxlength="50" autocomplete="off"></span>
					</label>
					<label class="mns-field-block mns-pat__f-last">
						<span class="mns-field-block__label"><?php echo esc_html__( 'نام خانوادگی', 'medyar-nursing-services' ); ?><span class="mns-req" aria-hidden="true">*</span></span>
						<span class="arp-field-block__control"><input name="last_name" required maxlength="49" autocomplete="off"></span>
					</label>
					<label class="mns-field-block mns-pat__f-phone">
						<span class="mns-field-block__label"><?php echo esc_html__( 'موبایل', 'medyar-nursing-services' ); ?><span class="mns-field-block__opt"><?php echo esc_html__( 'اختیاری', 'medyar-nursing-services' ); ?></span></span>
						<span class="arp-field-block__control"><input name="phone" data-mns-iran-mobile dir="ltr" inputmode="tel" autocomplete="off"></span>
					</label>
					<label class="mns-pat__call">
						<input type="checkbox" name="call" value="1">
						<span><?php echo esc_html__( 'برای هماهنگی در مورد سفارش با این شماره تماس گرفته شود.', 'medyar-nursing-services' ); ?></span>
					</label>
					<label class="mns-field-block mns-pat__f-rel">
						<span class="mns-field-block__label"><?php echo esc_html__( 'نسبت', 'medyar-nursing-services' ); ?></span>
						<span class="arp-field-block__control arp-field-block__control--select">
							<select class="arp-select-native" name="relation" data-mns-select>
								<?php if ( $use_real ) : ?>
									<option value=""><?php echo esc_html__( 'انتخاب کنید', 'medyar-nursing-services' ); ?></option>
									<option value="self" disabled><?php echo esc_html__( 'خودم', 'medyar-nursing-services' ); ?></option>
								<?php else : ?>
									<option value="self"><?php echo esc_html__( 'خودم', 'medyar-nursing-services' ); ?></option>
								<?php endif; ?>
								<option value="father"><?php echo esc_html__( 'پدر', 'medyar-nursing-services' ); ?></option>
								<option value="mother"><?php echo esc_html__( 'مادر', 'medyar-nursing-services' ); ?></option>
								<option value="spouse"><?php echo esc_html__( 'همسر', 'medyar-nursing-services' ); ?></option>
								<option value="child"><?php echo esc_html__( 'فرزند', 'medyar-nursing-services' ); ?></option>
								<option value="other"><?php echo esc_html__( 'سایر', 'medyar-nursing-services' ); ?></option>
							</select>
							<span class="arp-field-block__chevron" aria-hidden="true"><?php echo mns_icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						</span>
					</label>
					<label class="mns-field-block mns-pat__f-age">
						<span class="mns-field-block__label"><?php echo esc_html__( 'سن', 'medyar-nursing-services' ); ?><span class="mns-req" aria-hidden="true">*</span></span>
						<span class="arp-field-block__control"><input name="age" type="number" min="0" max="120" required inputmode="numeric"></span>
					</label>
					<label class="mns-field-block mns-pat__f-gender">
						<span class="mns-field-block__label"><?php echo esc_html__( 'جنسیت', 'medyar-nursing-services' ); ?></span>
						<span class="arp-field-block__control arp-field-block__control--select">
							<select class="arp-select-native" name="gender" data-mns-select>
								<option value="female"><?php echo esc_html__( 'خانم', 'medyar-nursing-services' ); ?></option>
								<option value="male"><?php echo esc_html__( 'آقا', 'medyar-nursing-services' ); ?></option>
							</select>
							<span class="arp-field-block__chevron" aria-hidden="true"><?php echo mns_icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						</span>
					</label>
					<label class="mns-field-block mns-pat__f-relother" data-mns-rel-other hidden>
						<span class="mns-field-block__label"><?php echo esc_html__( 'چه نسبتی؟', 'medyar-nursing-services' ); ?><span class="mns-req" aria-hidden="true">*</span></span>
						<span class="arp-field-block__control"><input name="relation_other" maxlength="40" autocomplete="off" placeholder="<?php echo esc_attr__( 'مثلاً خاله یا همسایه', 'medyar-nursing-services' ); ?>"></span>
					</label>
				</div>

				<?php /* Medical profile: optional and folded; the nurse sees it before every visit. */ ?>
				<button type="button" class="mns-pat__med-toggle" data-mns-collapse-toggle aria-expanded="false" aria-controls="mns-pat-med">
					<span class="mns-pat__med-ico" aria-hidden="true"><?php echo mns_icon( 'activity' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<span class="mns-pat__med-text">
						<strong><?php echo esc_html__( 'اطلاعات پزشکی', 'medyar-nursing-services' ); ?></strong>
						<small><?php echo esc_html__( 'بیماری، حساسیت و داروها؛ پرستار قبل از مراجعه می‌بیند', 'medyar-nursing-services' ); ?></small>
					</span>
					<span class="mns-pat__med-chev" aria-hidden="true"><?php echo mns_icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				</button>
				<div class="mns-pat__fold" id="mns-pat-med" inert>
					<div class="mns-pat__fold-inner">
						<div class="mns-pat__med">
							<fieldset class="mns-pat__set">
								<legend><?php echo esc_html__( 'بیماری‌های زمینه‌ای', 'medyar-nursing-services' ); ?></legend>
								<div class="mns-pat__opts">
									<?php foreach ( $conditions as $cv => $cl ) : ?>
										<label class="mns-pat__opt"><input type="checkbox" name="conditions[]" value="<?php echo esc_attr( $cv ); ?>"><span><?php echo esc_html( $cl ); ?></span></label>
									<?php endforeach; ?>
								</div>
								<span class="arp-field-block__control mns-pat__other"><input name="conditions_other" maxlength="120" autocomplete="off" placeholder="<?php echo esc_attr__( 'مورد دیگر؛ مثلاً پارکینسون', 'medyar-nursing-services' ); ?>" aria-label="<?php echo esc_attr__( 'بیماری زمینه‌ای دیگر', 'medyar-nursing-services' ); ?>"></span>
							</fieldset>

							<fieldset class="mns-pat__set mns-pat__allergy">
								<legend><?php echo esc_html__( 'حساسیت دارویی', 'medyar-nursing-services' ); ?></legend>
								<div class="mns-pat__opts">
									<label class="mns-pat__opt"><input type="radio" name="allergy" value="no" checked><span><?php echo esc_html__( 'ندارد', 'medyar-nursing-services' ); ?></span></label>
									<label class="mns-pat__opt"><input type="radio" name="allergy" value="yes"><span><?php echo esc_html__( 'دارد', 'medyar-nursing-services' ); ?></span></label>
									<label class="mns-pat__opt"><input type="radio" name="allergy" value="unknown"><span><?php echo esc_html__( 'نمی‌دانم', 'medyar-nursing-services' ); ?></span></label>
								</div>
								<div class="mns-pat__allergy-detail">
									<div>
										<span class="arp-field-block__control mns-pat__other"><input name="allergy_detail" maxlength="120" autocomplete="off" placeholder="<?php echo esc_attr__( 'به چه دارو یا ماده‌ای؟ مثلاً پنی‌سیلین', 'medyar-nursing-services' ); ?>" aria-label="<?php echo esc_attr__( 'به چه دارو یا ماده‌ای حساسیت دارد؟', 'medyar-nursing-services' ); ?>"></span>
									</div>
								</div>
							</fieldset>

							<fieldset class="mns-pat__set">
								<legend><?php echo esc_html__( 'وضعیت حرکتی', 'medyar-nursing-services' ); ?></legend>
								<div class="mns-pat__opts">
									<label class="mns-pat__opt"><input type="radio" name="mobility" value="independent" checked><span><?php echo esc_html__( 'مستقل', 'medyar-nursing-services' ); ?></span></label>
									<label class="mns-pat__opt"><input type="radio" name="mobility" value="assisted"><span><?php echo esc_html__( 'نیازمند کمک', 'medyar-nursing-services' ); ?></span></label>
									<label class="mns-pat__opt"><input type="radio" name="mobility" value="bedridden"><span><?php echo esc_html__( 'زمین‌گیر', 'medyar-nursing-services' ); ?></span></label>
								</div>
							</fieldset>

							<label class="mns-field-block mns-pat__meds">
								<span class="mns-field-block__label"><?php echo esc_html__( 'داروهای مصرفی', 'medyar-nursing-services' ); ?></span>
								<span class="arp-field-block__control"><input name="medications" maxlength="200" autocomplete="off" placeholder="<?php echo esc_attr__( 'مثلاً متفورمین، آسپرین', 'medyar-nursing-services' ); ?>"></span>
							</label>
						</div>
					</div>
				</div>

				<div class="mns-form-notice mns-notice" data-mns-notice hidden tabindex="-1"></div>
				<div class="mns-pat__form-actions">
					<button class="mns-outline-btn" type="button" data-mns-collapse-toggle aria-controls="mns-pat-form" aria-expanded="true"><?php echo esc_html( MNS_Copy::t( 'action.cancel' ) ); ?></button>
					<button class="mns-submit-btn" type="submit"><span><?php echo esc_html__( 'ذخیره', 'medyar-nursing-services' ); ?></span></button>
				</div>
			</form>
		</div>
	</div>

	<?php if ( empty( $items ) ) : ?>
		<?php
		MNS_UI::empty_state(
			array(
				'title' => __( 'هنوز کاربری ذخیره نشده', 'medyar-nursing-services' ),
				'text'  => __( 'خودتان یا فرد دیگری را اضافه کنید تا ثبت سفارش سریع‌تر شود.', 'medyar-nursing-services' ),
				'icon'  => 'users',
			)
		);
		?>
	<?php else : ?>
		<ul class="mns-pat__list">
			<?php foreach ( $items as $row ) : ?>
				<?php
				$pid       = (string) ( $row['id'] ?? '' );
				$name      = (string) ( $row['name'] ?? '' );
				$is_self   = ! empty( $row['is_self'] );
				$order_url = add_query_arg( 'mns_patient', $pid, $new_order );
				$initial   = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 1 ) : substr( $name, 0, 1 );
				$meta      = array_filter(
					array(
						'' !== (string) ( $row['age'] ?? '' ) ? MNS_Format::digits( (string) $row['age'] ) . ' ' . __( 'سال', 'medyar-nursing-services' ) : '',
						(string) ( $row['gender_label'] ?? '' ),
					)
				);
				?>
				<li class="mns-pat__item">
					<span class="mns-pat__avatar mns-pat__avatar--<?php echo esc_attr( 'male' === (string) ( $row['gender'] ?? '' ) ? 'male' : 'female' ); ?>" aria-hidden="true"><?php echo esc_html( $initial ); ?></span>
					<div class="mns-pat__body">
						<p class="mns-pat__name">
							<span><?php echo esc_html( $name ); ?></span>
							<?php if ( '' !== (string) ( $row['relation'] ?? '' ) ) : ?>
								<span class="mns-pat__chip<?php echo $is_self ? ' is-self' : ''; ?>"><?php echo esc_html( (string) $row['relation'] ); ?></span>
							<?php endif; ?>
						</p>
						<p class="mns-pat__meta">
							<span><?php echo esc_html( implode( ' · ', $meta ) ); ?></span>
							<?php if ( ! empty( $row['phone'] ) ) : ?>
								<span class="mns-pat__phone" dir="ltr"><?php echo esc_html( MNS_Format::mobile( (string) $row['phone'] ) ); ?></span>
							<?php endif; ?>
						</p>
						<?php
						$cond_labels = array();
						foreach ( (array) ( $row['conditions'] ?? array() ) as $cv ) {
							$cond_labels[] = $conditions[ $cv ] ?? (string) $cv;
						}
						if ( ! empty( $row['comorbidities'] ) ) {
							$cond_labels[] = (string) $row['comorbidities'];
						}
						$has_allergy = 'yes' === (string) ( $row['allergy'] ?? '' );
						$mob_label   = $mobility_labels[ (string) ( $row['mobility'] ?? '' ) ] ?? '';
						?>
						<?php if ( ! empty( $cond_labels ) || $has_allergy || '' !== $mob_label ) : ?>
							<p class="mns-pat__tags">
								<?php if ( $has_allergy ) : ?>
									<span class="mns-pat__tag is-allergy"><?php echo mns_icon( 'alert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html( __( 'حساسیت', 'medyar-nursing-services' ) . ( ! empty( $row['allergy_detail'] ) ? ': ' . (string) $row['allergy_detail'] : '' ) ); ?></span>
								<?php endif; ?>
								<?php foreach ( $cond_labels as $cl ) : ?>
									<span class="mns-pat__tag"><?php echo esc_html( $cl ); ?></span>
								<?php endforeach; ?>
								<?php if ( '' !== $mob_label ) : ?>
									<span class="mns-pat__tag is-mob"><?php echo esc_html( $mob_label ); ?></span>
								<?php endif; ?>
							</p>
						<?php endif; ?>
					</div>
					<div class="mns-pat__actions">
						<a class="mns-outline-btn mns-pat__order" href="<?php echo esc_url( $order_url ); ?>">
							<span><?php echo esc_html__( 'ثبت سفارش', 'medyar-nursing-services' ); ?></span>
						</a>
						<?php if ( $is_self ) : ?>
							<a class="mns-pat__edit" href="<?php echo esc_url( $profile_url ); ?>" aria-label="<?php echo esc_attr__( 'ویرایش پروفایل من', 'medyar-nursing-services' ); ?>">
								<?php echo mns_icon( 'edit' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							</a>
						<?php elseif ( $use_real ) : ?>
							<button type="button" class="mns-pat__edit" data-mns-pat-edit="<?php echo esc_attr( (string) wp_json_encode( $row ) ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: patient name */ __( 'ویرایش %s', 'medyar-nursing-services' ), $name ) ); ?>">
								<?php echo mns_icon( 'edit' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							</button>
						<?php endif; ?>
						<?php if ( ! $is_self ) : ?>
							<button type="button" class="mns-pat__del" data-mns-dialog-open="mns-del-patient-<?php echo esc_attr( $pid ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: patient name */ __( 'حذف %s', 'medyar-nursing-services' ), $name ) ); ?>">
								<?php echo mns_icon( 'trash' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							</button>
						<?php endif; ?>
					</div>
				</li>
			<?php endforeach; ?>
		</ul>

		<?php foreach ( $items as $row ) : ?>
			<?php
			if ( ! empty( $row['is_self'] ) ) {
				continue;
			}
			ob_start();
			echo '<p>' . esc_html( sprintf( /* translators: %s: patient name */ __( '«%s» از فهرست کاربران شما حذف می‌شود. سفارش‌های قبلی او باقی می‌مانند.', 'medyar-nursing-services' ), (string) ( $row['name'] ?? '' ) ) ) . '</p>';
			$body = ob_get_clean();
			ob_start();
			echo '<button type="button" class="mns-outline-btn" data-mns-dialog-close>' . esc_html( MNS_Copy::t( 'action.cancel' ) ) . '</button>';
			if ( $use_real ) {
				echo '<button type="button" class="mns-submit-btn mns-submit-btn--auto mns-oview-danger" data-mns-pat-delete="' . esc_attr( (string) ( $row['id'] ?? '' ) ) . '" data-mns-dialog-close>' . esc_html__( 'بله، حذف شود', 'medyar-nursing-services' ) . '</button>';
			} else {
				echo '<button type="button" class="mns-submit-btn mns-submit-btn--auto mns-oview-danger" data-mns-mock-action data-mns-success="' . esc_attr__( 'کاربر حذف شد.', 'medyar-nursing-services' ) . '" data-mns-dialog-close>' . esc_html__( 'بله، حذف شود', 'medyar-nursing-services' ) . '</button>';
			}
			$footer = ob_get_clean();
			MNS_UI::partial(
				'dialog',
				array(
					'id'          => 'mns-del-patient-' . (string) ( $row['id'] ?? '' ),
					'title'       => __( 'حذف کاربر؟', 'medyar-nursing-services' ),
					'body_html'   => $body,
					'footer_html' => $footer,
					'variant'     => 'sheet',
				)
			);
			?>
		<?php endforeach; ?>
	<?php endif; ?>
</div>
</div>
