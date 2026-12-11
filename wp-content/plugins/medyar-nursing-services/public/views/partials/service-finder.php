<?php
/**
 * Service finder: search (with everyday words), category chips and the grouped list of every service.
 * Shared by the dashboard «همه‌ی خدمات» sheet and the order page when no service was chosen yet.
 *
 * Expects: $qo_cats (MNS_Services::categories() shape), $new_url (order page URL; rows add ?mns_service=).
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$qo_cats = isset( $qo_cats ) && is_array( $qo_cats ) ? $qo_cats : array();
$new_url = isset( $new_url ) ? (string) $new_url : MNS_Pages::panel_url( 'patient', 'new-order' );
$qo_custom = '';
foreach ( $qo_cats as $qo_c ) {
	foreach ( (array) ( $qo_c['services'] ?? array() ) as $qo_s ) {
		if ( 'custom_request' === (string) ( $qo_s['slug'] ?? '' ) ) {
			$qo_custom = add_query_arg( 'mns_service', 'custom_request', $new_url );
		}
	}
}
?>
<div class="mns-qo-sheet__tools">
	<label class="arp-field-block__control mns-qo-sheet__field">
		<span class="screen-reader-text"><?php echo esc_html__( 'جستجو در خدمات', 'medyar-nursing-services' ); ?></span>
		<span class="arp-field-block__icon mns-qo-sheet__field-ico" aria-hidden="true"><?php echo mns_icon( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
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
						<?php /* mns_pick: chosen here, so the order opens on the service step and more can be added */ ?>
						<a href="<?php echo esc_url( add_query_arg( array( 'mns_service' => $qo_slug, 'mns_pick' => '1' ), $new_url ) ); ?>">
							<span class="mns-qo-row__name"><?php echo esc_html( (string) $qo_s['name'] ); ?></span>
							<?php if ( ! empty( $qo_s['manual_assign'] ) ) : ?>
								<span class="mns-qo-tag mns-qo-tag--warm"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 14v-2a8 8 0 0 1 16 0v2"/><rect x="3" y="14" width="4" height="6" rx="1.5"/><rect x="17" y="14" width="4" height="6" rx="1.5"/><path d="M19 20a3 3 0 0 1-3 2h-3"/></svg><?php echo esc_html__( 'هماهنگی با پشتیبانی', 'medyar-nursing-services' ); ?></span>
							<?php elseif ( ! empty( $qo_s['requires_rx'] ) ) : ?>
								<span class="mns-qo-tag mns-qo-tag--rx"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4"/><path d="M9.5 11h2.2a1.6 1.6 0 0 1 0 3.2H9.5V11zm0 3.2V18m2-3.8 2.8 3.8"/></svg><?php echo esc_html__( 'با نسخه', 'medyar-nursing-services' ); ?></span>
							<?php endif; ?>
							<span class="mns-qo-row__go" aria-hidden="true"><?php echo mns_icon( 'chevron' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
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
