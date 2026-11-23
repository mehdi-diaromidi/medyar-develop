<?php
/**
 * Live nurse checklist form (T-M.3).
 *
 * @var array  $ord API order
 * @var int    $oid Order id
 * @var array  $steps_db Execution steps
 * @var string $code_q Order code
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

MNS_UI::boot_icons();

$status   = (string) ( $ord['status'] ?? '' );
$cl_step  = isset( $steps_db['checklist'] ) && is_array( $steps_db['checklist'] ) ? $steps_db['checklist'] : array();
$cl_state = (string) ( $cl_step['state'] ?? 'todo' );
$locked   = 'done' === $cl_state;
$ended_ok = in_array( $status, array( 'service_ended', 'needs_review' ), true );
$phase    = $locked ? 'submitted' : ( $ended_ok ? 'ended' : 'draft' );
$groups   = isset( $ord['checklist_groups'] ) && is_array( $ord['checklist_groups'] ) ? $ord['checklist_groups'] : array();
$by_svc   = isset( $cl_step['by_service'] ) && is_array( $cl_step['by_service'] ) ? $cl_step['by_service'] : array();
$tpl_snap = isset( $cl_step['tpl'] ) && is_array( $cl_step['tpl'] ) ? $cl_step['tpl'] : array();

$fa = static function ( $v ): string {
	return class_exists( 'MNS_Format', true ) ? MNS_Format::digits( (string) $v ) : (string) $v;
};

$numbers_cfg = array();
$render_field = static function ( array $f, array $vals, bool $locked, callable $fa ) use ( &$numbers_cfg ): void {
	$key  = (string) ( $f['key'] ?? '' );
	$type = (string) ( $f['type'] ?? 'check' );
	if ( 'choice' === $type ) {
		$type = 'chips'; // reuse fixture chip UI/CSS.
	}
	$req  = ! empty( $f['required'] );
	$val  = isset( $vals[ $key ] ) ? ( is_array( $vals[ $key ] ) ? $vals[ $key ] : (string) $vals[ $key ] ) : '';
	$dis  = $locked ? ' disabled' : '';
	$label = (string) ( $f['label'] ?? '' );
	$attrs = ' data-mns-ncl-field="' . esc_attr( $key ) . '" data-type="' . esc_attr( $type ) . '" data-label="' . esc_attr( $label ) . '"';
	$attrs .= $req ? ' data-required' : '';
	$attrs .= ! empty( $f['normal'] ) ? ' data-normal="' . esc_attr( (string) $f['normal'] ) . '"' : '';
	$attrs .= ! empty( $f['unit'] ) ? ' data-unit="' . esc_attr( (string) $f['unit'] ) . '"' : '';
	$src    = ! empty( $f['prefill'] ) ? '<small class="mns-ncl__src">از سفارش</small>' : '';
	if ( 'number' === $type ) {
		foreach ( array( 'min', 'max', 'warn_min', 'warn_max' ) as $rk ) {
			if ( isset( $f[ $rk ] ) && '' !== $f[ $rk ] && null !== $f[ $rk ] ) {
				$attrs .= ' data-' . $rk . '="' . esc_attr( (string) $f[ $rk ] ) . '"';
			}
		}
		$numbers_cfg[ $key ] = array(
			'min'      => $f['min'] ?? null,
			'max'      => $f['max'] ?? null,
			'warn_min' => $f['warn_min'] ?? null,
			'warn_max' => $f['warn_max'] ?? null,
		);
	}
	if ( 'check' === $type ) :
		$on = ( '1' === (string) $val || 'yes' === (string) $val || true === $val );
		?>
		<label class="mns-ncl__tick"<?php echo $attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
			<input type="checkbox" name="<?php echo esc_attr( $key ); ?>" value="yes"<?php checked( $on ); ?><?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
			<span class="mns-ncl__box" aria-hidden="true"><?php echo mns_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<span class="mns-ncl__tick-text"><?php echo esc_html( $label ); ?></span>
		</label>
		<?php
	elseif ( 'chips' === $type ) :
		$opts = (array) ( $f['options'] ?? array() );
		?>
		<fieldset class="mns-ncl__field"<?php echo $attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
			<legend class="mns-ncl__label"><?php echo esc_html( $label ); ?> <?php echo $src; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></legend>
			<div class="mns-ncl__chips">
				<?php foreach ( $opts as $opt ) : ?>
					<label class="mns-ncl__chip"><input type="radio" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( (string) $opt ); ?>"<?php checked( (string) $val, (string) $opt ); ?><?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><span><?php echo esc_html( (string) $opt ); ?></span></label>
				<?php endforeach; ?>
			</div>
		</fieldset>
		<?php
	elseif ( 'multi' === $type ) :
		$opts = (array) ( $f['options'] ?? array() );
		$sel  = is_array( $val ) ? $val : ( '' === $val ? array() : array( $val ) );
		?>
		<fieldset class="mns-ncl__field"<?php echo $attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> data-type="multi">
			<legend class="mns-ncl__label"><?php echo esc_html( $label ); ?></legend>
			<div class="mns-ncl__chips">
				<?php foreach ( $opts as $opt ) : ?>
					<label class="mns-ncl__chip"><input type="checkbox" name="<?php echo esc_attr( $key ); ?>[]" value="<?php echo esc_attr( (string) $opt ); ?>"<?php checked( in_array( (string) $opt, array_map( 'strval', $sel ), true ) ); ?><?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><span><?php echo esc_html( (string) $opt ); ?></span></label>
				<?php endforeach; ?>
			</div>
		</fieldset>
		<?php
	elseif ( 'number' === $type ) :
		?>
		<div class="mns-ncl__field mns-ncl__field--num"<?php echo $attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
			<label class="mns-ncl__label" for="mns-ncl-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?> <?php echo $src; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
			<span class="mns-ncl__num">
				<input id="mns-ncl-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" type="text" inputmode="decimal" autocomplete="off" value="<?php echo esc_attr( $fa( (string) $val ) ); ?>"<?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
				<?php if ( ! empty( $f['unit'] ) ) : ?>
					<span class="mns-ncl__unit"><?php echo esc_html( (string) $f['unit'] ); ?></span>
				<?php endif; ?>
			</span>
			<p class="mns-ncl__msg" data-mns-ncl-msg role="status"></p>
		</div>
		<?php
	elseif ( 'text' === $type ) :
		?>
		<div class="mns-ncl__field"<?php echo $attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
			<label class="mns-ncl__label" for="mns-ncl-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
			<input id="mns-ncl-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" type="text" class="mns-ncl__input" value="<?php echo esc_attr( (string) $val ); ?>" maxlength="<?php echo esc_attr( (string) (int) ( $f['max_len'] ?? 200 ) ); ?>"<?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
		</div>
		<?php
	elseif ( 'note' === $type ) :
		?>
		<div class="mns-ncl__field"<?php echo $attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
			<label class="mns-ncl__label" for="mns-ncl-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
			<textarea id="mns-ncl-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" rows="3" class="mns-ncl__input" maxlength="<?php echo esc_attr( (string) (int) ( $f['max_len'] ?? 500 ) ); ?>"<?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php echo esc_textarea( (string) $val ); ?></textarea>
		</div>
		<?php
	endif;
};

foreach ( $groups as $g_pre ) {
	$use_pre = isset( $tpl_snap[ (string) (int) ( $g_pre['service_id'] ?? 0 ) ]['steps'] )
		? (array) $tpl_snap[ (string) (int) ( $g_pre['service_id'] ?? 0 ) ]['steps']
		: (array) ( $g_pre['steps'] ?? array() );
	foreach ( $use_pre as $st_pre ) {
		foreach ( (array) ( $st_pre['fields'] ?? array() ) as $f_pre ) {
			if ( ! is_array( $f_pre ) || (string) ( $f_pre['type'] ?? '' ) !== 'number' ) {
				continue;
			}
			$nk = (string) ( $f_pre['key'] ?? '' );
			if ( '' === $nk ) {
				continue;
			}
			$numbers_cfg[ $nk ] = array(
				'min'      => $f_pre['min'] ?? null,
				'max'      => $f_pre['max'] ?? null,
				'warn_min' => $f_pre['warn_min'] ?? null,
				'warn_max' => $f_pre['warn_max'] ?? null,
			);
		}
	}
}
$config = array(
	'numbers' => $numbers_cfg,
	'catalog' => array(),
	'rows'    => array(),
);
$back_url = MNS_Pages::panel_url( 'nurse', 'order-view' );
$back_url = add_query_arg( array( 'mns_order' => $code_q ), $back_url );
$rest_url = esc_url_raw( rest_url( 'mns/v1/nurse/orders/' . rawurlencode( $code_q ) . '/steps/checklist' ) );
?>
<div
	class="mns-ncl mns-ncl--form mns-ncl--live<?php echo $locked ? ' is-locked' : ''; ?>"
	data-mns-ncl
	data-mns-ncl-live
	data-mns-ndash
	data-phase="<?php echo esc_attr( $phase ); ?>"
	data-order="<?php echo esc_attr( $code_q ); ?>"
	data-rest="<?php echo esc_url( $rest_url ); ?>"
	data-key="<?php echo esc_attr( 'mns-ncl-live-' . $code_q ); ?>"
	data-config="<?php echo esc_attr( (string) wp_json_encode( $config ) ); ?>"
>
	<p class="mns-breadcrumb mns-ncl__back">
		<a href="<?php echo esc_url( $back_url ); ?>">
			<span class="mns-breadcrumb__icon" aria-hidden="true"><?php echo mns_icon( 'chevron', 'mns-icon--dir' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			بازگشت به سفارش
		</a>
	</p>

	<header class="mns-ncl__top">
		<h1 class="mns-ncl__title">چک‌لیست خدمت</h1>
		<p class="mns-ncl__sub"><?php echo esc_html( (string) ( $ord['service'] ?? '' ) ); ?> · کد <?php echo esc_html( $fa( $code_q ) ); ?></p>
		<p class="mns-ncl__dirty" data-mns-ncl-dirty hidden>ذخیره‌نشده</p>
		<?php if ( $locked ) : ?>
			<p class="mns-ncl__lock"><span aria-hidden="true"><?php echo mns_icon( 'lock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span> ثبت نهایی شده و فقط‌خواندنی است.</p>
		<?php endif; ?>
	</header>

	<div class="mns-collapse is-open mns-ncl__view" data-mns-ncl-formview>
		<div class="mns-collapse__inner">
			<form class="mns-ncl__form" data-mns-ncl-form novalidate onsubmit="return false;">
				<?php
				$gi = 0;
				foreach ( $groups as $g ) :
					$sid   = (string) (int) ( $g['service_id'] ?? 0 );
					$gname = (string) ( $g['name'] ?? '' );
					if ( ! empty( $g['is_extra'] ) ) {
						$gname .= ' — مورد اضافه';
					}
					$use_steps = isset( $tpl_snap[ $sid ]['steps'] ) && is_array( $tpl_snap[ $sid ]['steps'] )
						? $tpl_snap[ $sid ]['steps']
						: (array) ( $g['steps'] ?? array() );
					$vals = isset( $by_svc[ $sid ]['values'] ) && is_array( $by_svc[ $sid ]['values'] ) ? $by_svc[ $sid ]['values'] : array();
					++$gi;
					?>
					<details class="mns-ncl__svc" open data-mns-ncl-service="<?php echo esc_attr( $sid ); ?>">
						<summary class="mns-ncl__svc-sum"><?php echo esc_html( $gname ); ?></summary>
						<ol class="mns-ncl__steps">
							<?php
							foreach ( $use_steps as $i => $st ) :
								$skey  = (string) ( $st['key'] ?? ( 's' . $i ) );
								$needs = (string) ( $st['needs'] ?? '' );
								$gate  = ( 'ended' === $needs && ! $ended_ok );
								?>
								<li
									class="mns-ncl__step"
									data-mns-step="<?php echo esc_attr( $sid . '__' . $skey ); ?>"
									data-hint="<?php echo esc_attr( (string) ( $st['hint'] ?? '' ) ); ?>"
									<?php echo $gate ? 'data-gated data-locked-hint="' . esc_attr( (string) ( $st['locked_hint'] ?? 'بعد از پایان خدمت باز می‌شود' ) ) . '"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								>
									<div class="mns-ncl__sh">
										<span class="mns-ncl__badge" aria-hidden="true"><b><?php echo esc_html( $fa( $i + 1 ) ); ?></b></span>
										<span class="mns-ncl__st">
											<span class="mns-ncl__st-title"><?php echo esc_html( (string) ( $st['title'] ?? '' ) ); ?></span>
											<span class="mns-ncl__st-sum" data-mns-step-sum></span>
										</span>
									</div>
									<div class="mns-collapse<?php echo $gate ? '' : ' is-open'; ?>"<?php echo $gate ? ' inert' : ''; ?>>
										<div class="mns-collapse__inner">
											<div class="mns-ncl__body">
												<?php
												$st_fields = (array) ( $st['fields'] ?? array() );
												$has_normal = false;
												foreach ( $st_fields as $f ) {
													if ( is_array( $f ) && isset( $f['normal'] ) && '' !== (string) $f['normal'] ) {
														$has_normal = true;
													}
													if ( is_array( $f ) ) {
														$render_field( $f, $vals, $locked, $fa );
													}
												}
												if ( $has_normal && ! $locked ) :
													?>
													<p class="mns-ncl__normal-row">
														<button type="button" class="mns-btn mns-btn--ghost mns-ncl__all-normal" data-mns-ncl-all-normal>همه عادی</button>
													</p>
												<?php endif; ?>
											</div>
										</div>
									</div>
								</li>
							<?php endforeach; ?>
						</ol>
					</details>
				<?php endforeach; ?>

				<?php if ( ! $groups ) : ?>
					<p class="mns-muted">چک‌لیستی برای این سفارش تعریف نشده.</p>
				<?php endif; ?>

				<div class="mns-ncl__notes">
					<label for="mns-ncl-notes">یادداشت</label>
					<textarea id="mns-ncl-notes" data-mns-ncl-notes rows="3" <?php disabled( $locked ); ?>><?php echo esc_textarea( (string) ( $cl_step['notes'] ?? '' ) ); ?></textarea>
				</div>

				<?php if ( ! $locked ) : ?>
					<div class="mns-ncl__actions">
						<button type="button" class="mns-btn mns-btn--ghost" data-mns-ncl-draft>ذخیرهٔ پیش‌نویس</button>
						<?php if ( $ended_ok ) : ?>
							<button type="button" class="mns-btn mns-btn--primary" data-mns-ncl-final-live>ثبت نهایی</button>
						<?php else : ?>
							<p class="mns-muted">ثبت نهایی پس از پایان خدمت فعال می‌شود.</p>
						<?php endif; ?>
					</div>
					<p class="mns-ncl__status" data-mns-ncl-status role="status" aria-live="polite"></p>
				<?php endif; ?>
			</form>
		</div>
	</div>
</div>
<?php
// Patch numbers into data-config via inline is avoided; JS reads from field attrs for live mode.
?>
