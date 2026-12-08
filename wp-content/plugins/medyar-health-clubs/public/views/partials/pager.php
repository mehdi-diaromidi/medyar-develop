<?php
/**
 * List pager — same markup as the nursing panel (arp-refs-pager).
 *
 * @var int      $pg_page  Current page (1-based).
 * @var int      $pg_per   Rows per page.
 * @var int      $pg_total Total rows.
 * @var callable $pg_url   function( int $page ): string
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$pg_per   = max( 1, (int) ( $pg_per ?? 10 ) );
$pg_total = max( 0, (int) ( $pg_total ?? 0 ) );
$pg_pages = max( 1, (int) ceil( $pg_total / $pg_per ) );
$pg_page  = min( max( 1, (int) ( $pg_page ?? 1 ) ), $pg_pages );
if ( $pg_total < 1 ) {
	return;
}
$pg_fa = static function ( int $n ): string {
	return class_exists( 'MNS_Format', false ) ? MNS_Format::digits( (string) $n ) : (string) $n;
};
/* Page numbers with gaps: 1 … p-r … p+r … last. */
$pg_items = static function ( int $cur, int $last, int $r ): array {
	$out = array();
	for ( $i = 1; $i <= $last; $i++ ) {
		if ( 1 === $i || $last === $i || abs( $i - $cur ) <= $r ) {
			$out[] = $i;
		} elseif ( '…' !== end( $out ) ) {
			$out[] = '…';
		}
	}
	return $out;
};
$pg_from = ( $pg_page - 1 ) * $pg_per + 1;
$pg_to   = min( $pg_page * $pg_per, $pg_total );
$pg_arr  = array(
	'prev' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>',
	'next' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>',
);
?>
<div class="arp-refs-pager">
	<p class="arp-refs-pager__info">
		<?php if ( $pg_pages <= 1 ) : ?>
			<?php echo esc_html( $pg_fa( $pg_total ) . ' ' . __( 'مورد', 'medyar-health-clubs' ) ); ?>
		<?php else : ?>
			<?php echo esc_html( sprintf( /* translators: 1: first row, 2: last row, 3: total */ __( 'نمایش %1$s تا %2$s از %3$s مورد', 'medyar-health-clubs' ), $pg_fa( $pg_from ), $pg_fa( $pg_to ), $pg_fa( $pg_total ) ) ); ?>
		<?php endif; ?>
	</p>
	<?php if ( $pg_pages > 1 ) : ?>
		<nav class="arp-refs-pager__nav" aria-label="<?php echo esc_attr__( 'صفحه‌بندی', 'medyar-health-clubs' ); ?>">
			<?php if ( $pg_page > 1 ) : ?>
				<a class="arp-refs-pager__btn arp-refs-pager__btn--arrow" href="<?php echo esc_url( $pg_url( $pg_page - 1 ) ); ?>" aria-label="<?php echo esc_attr__( 'صفحه قبل', 'medyar-health-clubs' ); ?>"><?php echo $pg_arr['prev']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
			<?php else : ?>
				<span class="arp-refs-pager__btn arp-refs-pager__btn--arrow is-disabled" aria-hidden="true"><?php echo $pg_arr['prev']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<?php endif; ?>
			<?php foreach ( array( 'full' => 2, 'compact' => 1 ) as $pg_variant => $pg_r ) : ?>
				<span class="arp-refs-pager__pages arp-refs-pager__pages--<?php echo esc_attr( $pg_variant ); ?>">
					<?php foreach ( $pg_items( $pg_page, $pg_pages, $pg_r ) as $pg_item ) : ?>
						<?php if ( '…' === $pg_item ) : ?>
							<span class="arp-refs-pager__ellipsis" aria-hidden="true">…</span>
						<?php elseif ( (int) $pg_item === $pg_page ) : ?>
							<span class="arp-refs-pager__btn is-current" aria-current="page"><?php echo esc_html( $pg_fa( (int) $pg_item ) ); ?></span>
						<?php else : ?>
							<a class="arp-refs-pager__btn" href="<?php echo esc_url( $pg_url( (int) $pg_item ) ); ?>"><?php echo esc_html( $pg_fa( (int) $pg_item ) ); ?></a>
						<?php endif; ?>
					<?php endforeach; ?>
				</span>
			<?php endforeach; ?>
			<?php if ( $pg_page < $pg_pages ) : ?>
				<a class="arp-refs-pager__btn arp-refs-pager__btn--arrow" href="<?php echo esc_url( $pg_url( $pg_page + 1 ) ); ?>" aria-label="<?php echo esc_attr__( 'صفحه بعد', 'medyar-health-clubs' ); ?>"><?php echo $pg_arr['next']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
			<?php else : ?>
				<span class="arp-refs-pager__btn arp-refs-pager__btn--arrow is-disabled" aria-hidden="true"><?php echo $pg_arr['next']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<?php endif; ?>
		</nav>
	<?php endif; ?>
</div>
