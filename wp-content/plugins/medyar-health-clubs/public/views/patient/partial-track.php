<?php
/**
 * Course progress track.
 *
 * @var array<int,string> $track
 * @var int               $step_i
 * @var string            $check_svg
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<?php
$now_label = '';
if ( isset( $track[ $step_i - 1 ] ) ) {
	$now_label = (string) $track[ $step_i - 1 ];
}
?>
<div class="bp-card bp-track-card" style="margin-bottom:24px">
	<nav class="bp-track" style="--n:7" aria-label="<?php echo esc_attr__( 'مراحل دوره', 'medyar-health-clubs' ); ?>">
		<?php foreach ( $track as $i => $t ) : ?>
			<?php
			$n = $i + 1;
			$cls = 'bp-track__step';
			if ( $n < $step_i ) {
				$cls .= ' is-done';
			} elseif ( $n === $step_i ) {
				$cls .= ' is-now';
			}
			?>
			<div class="<?php echo esc_attr( $cls ); ?>">
				<span class="bp-track__dot"><?php echo $n < $step_i ? $check_svg : esc_html( (string) $n ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="bp-track__label"><?php echo esc_html( $t ); ?></span>
			</div>
		<?php endforeach; ?>
	</nav>
	<?php if ( $now_label ) : ?>
		<div class="bp-track__now-label" aria-hidden="true"><?php echo esc_html( $now_label ); ?></div>
	<?php endif; ?>
</div>
<?php if ( $now_label ) : ?>
	<p class="bp-track-now"><?php echo esc_html( $now_label ); ?></p>
<?php endif; ?>
