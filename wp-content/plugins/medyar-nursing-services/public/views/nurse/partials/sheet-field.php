<?php
/**
 * One element of the nurse sheet (checklist and end-of-visit report).
 *
 * Returns a factory: ( bool $disabled, callable $fa, callable $icon, callable $file_url ) => renderer, where the
 * renderer is ( array $field, array $values, array $acked, string $uid ). $uid keeps ids and radio names unique
 * when two services share field keys.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return static function ( bool $disabled, callable $fa, callable $icon, callable $file_url ): callable {
	return static function ( array $f, array $vals, array $ack, string $uid ) use ( $disabled, $fa, $icon, $file_url ): void {
		$key   = (string) ( $f['key'] ?? '' );
		$type  = (string) ( $f['type'] ?? 'check' );
		$label = (string) ( $f['label'] ?? '' );
		if ( 'guide' === $type ) {
			$warn = 'warn' === ( $f['tone'] ?? '' );
			?>
			<p class="mns-cl__guide<?php echo $warn ? ' mns-cl__guide--warn' : ''; ?>">
				<?php $icon( $warn ? 'alert' : 'info' ); ?>
				<span><?php echo esc_html( $label ); ?></span>
			</p>
			<?php
			return;
		}
		$req = ! empty( $f['required'] );
		$val = $vals[ $key ] ?? '';
		$str = is_array( $val ) ? '' : (string) $val;
		$id  = 'mns-cl-' . $uid . '-' . $key;
		$dis = $disabled ? ' disabled' : '';

		$attrs = ' data-mns-cl-field="' . esc_attr( $key ) . '" data-type="' . esc_attr( $type ) . '" data-label="' . esc_attr( $label ) . '"';
		$attrs .= $req ? ' data-required' : '';
		$attrs .= ! empty( $ack[ $key ] ) ? ' data-acked' : '';
		$attrs .= isset( $f['normal'] ) && '' !== (string) $f['normal'] ? ' data-normal="' . esc_attr( (string) $f['normal'] ) . '"' : '';
		foreach ( (array) ( $f['show_if'] ?? array() ) as $dep => $allowed ) {
			$attrs .= ' data-showif="' . esc_attr( $dep . '=' . implode( '|', (array) $allowed ) ) . '"';
		}
		if ( ! empty( $f['force'] ) ) {
			$attrs .= ' data-force="' . esc_attr( $f['force']['value'] . '|' . $f['force']['key'] . '|' . $f['force']['set'] ) . '"';
		}
		$attrs .= ! empty( $f['hidden'] ) ? ' hidden' : '';
		if ( 'number' === $type ) {
			foreach ( array( 'min', 'max', 'warn_min', 'warn_max' ) as $rk ) {
				if ( isset( $f[ $rk ] ) && '' !== $f[ $rk ] && null !== $f[ $rk ] ) {
					$attrs .= ' data-' . $rk . '="' . esc_attr( (string) $f[ $rk ] ) . '"';
				}
			}
		}

		$tags = '';
		if ( ! empty( $f['prefill'] ) ) {
			$tags .= '<small class="mns-cl__src">از سفارش</small>';
		}
		if ( ! $req ) {
			$tags .= '<small class="mns-cl__opttag">اختیاری</small>';
		}
		$help = ! empty( $f['help'] ) ? '<p class="mns-cl__help">' . esc_html( (string) $f['help'] ) . '</p>' : '';
		$head = static function ( string $for = '' ) use ( $label, $tags, $help, $id ): void {
			$el = '' !== $for ? 'label' : 'span';
			echo '<span class="mns-cl__lab"><' . $el . ( '' !== $for ? ' for="' . esc_attr( $for ) . '"' : ' id="' . esc_attr( $id . '-l' ) . '"' ) . ' class="mns-cl__lab-t">' . esc_html( $label ) . '</' . $el . '>' . $tags . '</span>' . $help; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		};
		$bp_in = static function ( string $raw, string $bid ) use ( $dis, $fa ): void {
			$parts = MNS_Checklist::parse_bp( $raw );
			?>
			<span class="arp-field-block__control mns-cl__bp" dir="ltr">
				<input type="text" inputmode="numeric" autocomplete="off" maxlength="3" data-bp="sys" id="<?php echo esc_attr( $bid ); ?>" aria-label="فشار بالا" placeholder="۱۲۰" value="<?php echo esc_attr( $parts ? $fa( (string) $parts[0] ) : '' ); ?>"<?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
				<span class="mns-cl__bp-sep" aria-hidden="true">/</span>
				<input type="text" inputmode="numeric" autocomplete="off" maxlength="3" data-bp="dia" aria-label="فشار پایین" placeholder="۸۰" value="<?php echo esc_attr( $parts ? $fa( (string) $parts[1] ) : '' ); ?>"<?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
			</span>
			<?php
		};

		if ( 'extra' === $type ) {
			$max   = max( 1, (int) ( $f['max_qty'] ?? 1 ) );
			$qty   = min( $max, max( 0, (int) $str ) );
			$words = (string) ( $values[ $key . MNS_Checklist::NOTE_SUFFIX ] ?? '' );
			?>
			<div class="mns-cl__item mns-cl__xtra"<?php echo $attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> data-max="<?php echo esc_attr( (string) $max ); ?>">
				<?php if ( 1 === $max ) : ?>
					<label class="mns-cl__tick">
						<input type="checkbox" value="1"<?php checked( $qty > 0 ); ?><?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
						<span class="mns-cl__box" aria-hidden="true"><?php $icon( 'check' ); ?></span>
						<span class="mns-cl__tick-t"><?php echo esc_html( $label ); ?></span>
					</label>
				<?php else : ?>
					<div class="mns-cl__count">
						<span class="mns-cl__count-t" id="<?php echo esc_attr( $id . '-l' ); ?>"><?php echo esc_html( $label ); ?></span>
						<span class="mns-cl__stepper" role="group" aria-labelledby="<?php echo esc_attr( $id . '-l' ); ?>">
							<button type="button" class="mns-cl__btn mns-cl__step-btn" data-mns-cl-qty="1" aria-label="یکی بیشتر"<?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>+</button>
							<output data-mns-cl-qtyval data-value="<?php echo esc_attr( (string) $qty ); ?>"><?php echo esc_html( $fa( $qty ) ); ?></output>
							<button type="button" class="mns-cl__btn mns-cl__step-btn" data-mns-cl-qty="-1" aria-label="یکی کمتر"<?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>−</button>
						</span>
					</div>
				<?php endif; ?>
				<div class="mns-cl__xnote" data-mns-cl-xnote<?php echo $qty > 0 ? '' : ' hidden'; ?>>
					<label class="mns-cl__xlab" for="<?php echo esc_attr( $id . '-n' ); ?>">دقیقاً چه بود و چه اتفاقی افتاد؟</label>
					<textarea class="arp-field-block__control" id="<?php echo esc_attr( $id . '-n' ); ?>" rows="2" maxlength="<?php echo esc_attr( (string) MNS_Checklist::NOTE_MAX ); ?>" data-mns-cl-xtext<?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php echo esc_textarea( $words ); ?></textarea>
				</div>
			</div>
			<?php
			return;
		}
		if ( 'check' === $type ) {
			$on = in_array( $str, array( '1', 'yes' ), true );
			?>
			<label class="mns-cl__item mns-cl__tick"<?php echo $attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
				<input type="checkbox" value="yes"<?php checked( $on ); ?><?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
				<span class="mns-cl__box" aria-hidden="true"><?php $icon( 'check' ); ?></span>
				<span class="mns-cl__tick-t"><?php echo esc_html( $label ); ?><?php echo $tags; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			</label>
			<?php
			return;
		}
		?>
		<div class="mns-cl__item mns-cl__field mns-cl__field--<?php echo esc_attr( $type ); ?>"<?php echo $attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo 'photo' === $type ? ' data-max="' . esc_attr( (string) max( 1, (int) ( $f['max_count'] ?? 1 ) ) ) . '"' : ''; ?>>
			<?php
			if ( 'choice' === $type || 'multi' === $type ) {
				$head();
				$opts    = array_values( array_map( 'strval', (array) ( $f['options'] ?? array() ) ) );
				$sel     = is_array( $val ) ? array_map( 'strval', $val ) : ( '' === $str ? array() : array( $str ) );
				$longest = 0;
				foreach ( $opts as $o ) {
					$longest = max( $longest, function_exists( 'mb_strlen' ) ? mb_strlen( $o ) : strlen( $o ) );
				}
				$n     = count( $opts );
				$cols  = ( 3 === $n && $longest <= 26 ) ? 3 : ( ( 3 === $n || $longest > 26 ) ? 1 : 2 );
				$class = 'mns-cl__opts mns-cl__opts--' . $cols . ( 2 === $cols && 1 === $n % 2 ? ' is-odd' : '' );
				?>
				<div class="<?php echo esc_attr( $class ); ?>" style="--mns-cl-n:<?php echo esc_attr( (string) max( 1, min( 5, $n ) ) ); ?>" role="group" aria-labelledby="<?php echo esc_attr( $id . '-l' ); ?>">
					<?php foreach ( $opts as $opt ) : ?>
						<label class="mns-cl__opt">
							<input type="<?php echo 'multi' === $type ? 'checkbox' : 'radio'; ?>" name="<?php echo esc_attr( $id ); ?>" value="<?php echo esc_attr( $opt ); ?>"<?php checked( in_array( $opt, $sel, true ) ); ?><?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
							<span><?php echo esc_html( $opt ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
				<?php
				$other = MNS_Checklist::other_option( $f );
				if ( '' !== $other ) :
					?>
					<div class="mns-cl__other" data-mns-cl-other="<?php echo esc_attr( $other ); ?>"<?php echo in_array( $other, $sel, true ) ? '' : ' hidden'; ?>>
						<input type="text" class="arp-field-block__control" maxlength="200" autocomplete="off" aria-label="<?php echo esc_attr( 'توضیح «سایر» برای ' . $label ); ?>" placeholder="توضیح «سایر» را بنویسید" value="<?php echo esc_attr( (string) ( $vals[ $key . MNS_Checklist::OTHER_SUFFIX ] ?? '' ) ); ?>"<?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
					</div>
					<?php
				endif;
			} elseif ( 'pain' === $type ) {
				$head();
				?>
				<div class="mns-cl__pain" role="group" aria-labelledby="<?php echo esc_attr( $id . '-l' ); ?>">
					<?php for ( $pn = 0; $pn <= 10; $pn++ ) : ?>
						<label class="mns-cl__opt"><input type="radio" name="<?php echo esc_attr( $id ); ?>" value="<?php echo esc_attr( (string) $pn ); ?>"<?php checked( $str, (string) $pn ); ?><?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><span><?php echo esc_html( $fa( $pn ) ); ?></span></label>
					<?php endfor; ?>
				</div>
				<p class="mns-cl__ends" aria-hidden="true"><span>بدون درد</span><span>بیشترین درد</span></p>
				<?php
			} elseif ( 'bp' === $type ) {
				$head( $id );
				$bp_in( $str, $id );
			} elseif ( 'vitals' === $type ) {
				$head();
				$vv = is_array( $val ) ? $val : array();
				?>
				<div class="mns-cl__vitals" role="group" aria-labelledby="<?php echo esc_attr( $id . '-l' ); ?>">
					<?php
					foreach ( (array) ( $f['parts'] ?? array() ) as $part ) :
						$meta = MNS_Checklist::VITAL_PARTS[ $part ] ?? null;
						if ( ! $meta ) {
							continue;
						}
						$pid = $id . '-' . $part;
						$pv  = isset( $vv[ $part ] ) ? (string) $vv[ $part ] : '';
						?>
						<div class="mns-cl__vital" data-part="<?php echo esc_attr( $part ); ?>"<?php echo 'bp' === $part ? '' : ' data-min="' . esc_attr( (string) $meta[2] ) . '" data-max="' . esc_attr( (string) $meta[3] ) . '" data-warn_min="' . esc_attr( (string) $meta[4] ) . '" data-warn_max="' . esc_attr( (string) $meta[5] ) . '"'; ?>>
							<label for="<?php echo esc_attr( $pid ); ?>"><?php echo esc_html( $meta[0] ); ?> <small dir="ltr"><?php echo esc_html( 'bp' === $part ? 'mmHg' : (string) $meta[1] ); ?></small></label>
							<?php if ( 'bp' === $part ) : ?>
								<?php $bp_in( $pv, $pid ); ?>
							<?php else : ?>
								<input class="arp-field-block__control" type="text" inputmode="decimal" autocomplete="off" id="<?php echo esc_attr( $pid ); ?>" value="<?php echo esc_attr( $fa( $pv ) ); ?>"<?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
				<?php
			} elseif ( 'photo' === $type ) {
				$head();
				$ids = array_values( array_filter( array_map( 'intval', is_array( $val ) ? $val : explode( ',', $str ) ) ) );
				$max = max( 1, (int) ( $f['max_count'] ?? 1 ) );
				?>
				<input type="hidden" value="<?php echo esc_attr( implode( ',', $ids ) ); ?>" data-mns-cl-files>
				<div class="mns-cl__photos">
					<ul class="mns-cl__thumbs" data-mns-cl-thumbs>
						<?php foreach ( $ids as $fid ) : ?>
							<li data-id="<?php echo esc_attr( (string) $fid ); ?>">
								<img src="<?php echo esc_url( $file_url( $fid ) ); ?>" alt="" loading="lazy">
								<?php if ( ! $disabled ) : ?>
									<button type="button" class="mns-cl__trash" data-mns-cl-unfile aria-label="حذف عکس"><?php $icon( 'trash' ); ?></button>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
					<?php if ( ! $disabled ) : ?>
						<label class="mns-cl__add" data-mns-cl-pick<?php echo count( $ids ) >= $max ? ' hidden' : ''; ?>>
							<input type="file" accept="image/*" capture="environment" data-mns-cl-file>
							<?php $icon( 'camera' ); ?><span>گرفتن یا انتخاب عکس</span>
						</label>
					<?php elseif ( ! $ids ) : ?>
						<p class="mns-cl__help">عکسی ثبت نشده است.</p>
					<?php endif; ?>
				</div>
				<?php
			} elseif ( 'number' === $type ) {
				$head( $id );
				?>
				<span class="arp-field-block__control mns-cl__num">
					<input id="<?php echo esc_attr( $id ); ?>" type="text" inputmode="decimal" autocomplete="off" value="<?php echo esc_attr( $fa( $str ) ); ?>"<?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
					<?php if ( ! empty( $f['unit'] ) ) : ?>
						<span class="mns-cl__unit"><?php echo esc_html( (string) $f['unit'] ); ?></span>
					<?php endif; ?>
				</span>
				<?php
			} elseif ( 'note' === $type ) {
				$head( $id );
				?>
				<textarea id="<?php echo esc_attr( $id ); ?>" class="arp-field-block__control" rows="3" maxlength="<?php echo esc_attr( (string) (int) ( $f['max_len'] ?? 1000 ) ); ?>"<?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php echo esc_textarea( $str ); ?></textarea>
				<?php
			} else {
				$head( $id );
				?>
				<input id="<?php echo esc_attr( $id ); ?>" type="text" class="arp-field-block__control" maxlength="<?php echo esc_attr( (string) (int) ( $f['max_len'] ?? 200 ) ); ?>" value="<?php echo esc_attr( $str ); ?>"<?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
				<?php
			}
			?>
			<p class="mns-cl__msg" data-mns-cl-msg role="status"></p>
		</div>
		<?php
	};
};
