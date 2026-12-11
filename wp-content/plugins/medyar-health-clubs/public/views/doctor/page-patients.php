<?php
/**
 * D-04 My patients.
 *
 * @var WP_User $user
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$doc = MHC_Access::approved_doctor( (int) $user->ID );
if ( ! is_array( $doc ) && current_user_can( 'manage_options' ) ) {
	$doc = MHC_Access::doctor_row( (int) $user->ID );
}
$doctor_id = is_array( $doc ) ? (int) ( $doc['id'] ?? 0 ) : 0;
$filter    = isset( $_GET['mhc_filter'] ) ? sanitize_key( wp_unslash( (string) $_GET['mhc_filter'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$q         = isset( $_GET['mhc_q'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['mhc_q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$page_n    = isset( $_GET['mhc_p'] ) ? max( 1, absint( $_GET['mhc_p'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$result    = MHC_Doctor_Patients::query( $doctor_id, $filter, $q, $page_n, 10 );
$filters   = MHC_Doctor_Patients::filters();
$counts    = $result['counts'];
$fa        = static function ( $n ) {
	$s = (string) (int) $n;
	return class_exists( 'MNS_Format', false ) ? MNS_Format::digits( $s ) : $s;
};
$base = MHC_Pages::panel_url( 'doctor', 'patients' );
?>
<?php
// Colour group per course status: the badge, the initial circle and the row edge share it.
$tone_of = static function ( string $status ): string {
	if ( in_array( $status, array( 'review', 'review_after' ), true ) ) {
		return 'navy';
	}
	if ( in_array( $status, array( 'pending_payment', 'awaiting_doctor' ), true ) ) {
		return 'warn';
	}
	if ( 'closed' === $status ) {
		return 'ok';
	}
	if ( in_array( $status, array( 'expired', 'awaiting_result' ), true ) ) {
		return 'muted';
	}
	return 'blue';
};
$initial_of = static function ( string $name ): string {
	$name = trim( $name );
	if ( '' === $name ) {
		return '؟';
	}
	return function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 1, 'UTF-8' ) : substr( $name, 0, 1 );
};
$total_all = (int) ( $counts['all'] ?? 0 );
?>
<section class="bp-patients" data-mhc-patients>
<header class="mns-page-header">
	<div class="arp-refs__head mns-page-header__row">
		<div class="arp-refs__intro mns-page-header__intro">
			<h1 class="arp-refs__title mns-page-header__title">
				<span class="arp-refs__title-icon mns-page-header__title-icon" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'users' ) : mhc_icon( 'stethoscope' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="arp-refs__title-text mns-page-header__title-text"><?php echo esc_html__( 'بیماران من', 'medyar-health-clubs' ); ?></span>
				<?php if ( $total_all > 0 ) : ?>
					<span class="mns-orders__count"><?php echo esc_html( $fa( $total_all ) ); ?></span>
				<?php endif; ?>
			</h1>
			<p class="arp-refs__lead mns-page-header__lead"><?php echo esc_html__( 'همه‌ی بیمارانی که با لینک شما آمده‌اند یا به شما سپرده شده‌اند.', 'medyar-health-clubs' ); ?></p>
		</div>
	</div>
</header>

<div class="mns-orders__card bp-patients__card">
	<nav class="mns-otabs" aria-label="<?php echo esc_attr__( 'وضعیت بیماران', 'medyar-health-clubs' ); ?>" data-mhc-swap="tabs">
		<?php foreach ( $filters as $key => $meta ) : ?>
			<?php
			$url    = add_query_arg(
				array(
					'mhc_filter' => $key,
					'mhc_q'      => '' !== $q ? $q : null,
				),
				$base
			);
			$n      = (int) ( $counts[ $key ] ?? 0 );
			$active = $filter === $key;
			$warn   = 'review' === $key && $n > 0;
			?>
			<a class="mns-otabs__tab<?php echo $active ? ' is-active' : ''; ?><?php echo $warn ? ' is-warn' : ''; ?>" href="<?php echo esc_url( $url ); ?>" data-mhc-patients-nav<?php echo $active ? ' aria-current="page"' : ''; ?>>
				<?php if ( $warn ) : ?>
					<span class="mns-otabs__dot" aria-hidden="true"></span>
				<?php endif; ?>
				<span class="mns-otabs__label"><?php echo esc_html( (string) $meta['label'] ); ?></span>
				<span class="mns-otabs__count"><?php echo esc_html( $fa( $n ) ); ?></span>
			</a>
		<?php endforeach; ?>
	</nav>

	<form class="mns-otools__bar" method="get" action="<?php echo esc_url( strtok( $base, '?' ) ); ?>" role="search" data-mhc-patients-form>
		<input type="hidden" name="mhc_panel" value="doctor">
		<input type="hidden" name="mhc_page" value="patients">
		<input type="hidden" name="mhc_filter" value="<?php echo esc_attr( $filter ); ?>" data-mhc-patients-filter>
		<label class="arp-field-block__control mns-otools__search">
			<span class="screen-reader-text"><?php echo esc_html__( 'جست‌وجو با نام یا موبایل بیمار', 'medyar-health-clubs' ); ?></span>
			<span class="arp-field-block__icon mns-otools__search-icon" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'search' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<input type="search" name="mhc_q" value="<?php echo esc_attr( $q ); ?>" placeholder="<?php echo esc_attr__( 'جست‌وجو با نام یا شماره موبایل بیمار', 'medyar-health-clubs' ); ?>" maxlength="60" autocomplete="off" data-mhc-patients-q>
		</label>
	</form>

	<div class="bp-patients__list" data-mhc-swap="list" aria-live="polite">
	<?php if ( ! $result['rows'] ) : ?>
		<div class="bp-patients__empty" role="status">
			<span class="bp-patients__empty-ico" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( '' !== $q ? 'search' : 'users' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<b><?php echo esc_html( '' !== $q ? sprintf( 'بیماری با «%s» پیدا نشد', $q ) : 'بیماری در این بخش نیست' ); ?></b>
			<span><?php echo esc_html( '' !== $q ? 'نام یا شماره را کوتاه‌تر بنویسید یا تب دیگری را ببینید.' : 'وقتی بیماری با لینک شما وارد شود، اینجا نشان داده می‌شود.' ); ?></span>
		</div>
	<?php else : ?>
	<div class="bp-table-wrap">
		<table class="bp-table bp-ptable">
			<thead>
				<tr>
					<th><?php echo esc_html__( 'بیمار', 'medyar-health-clubs' ); ?></th>
					<th><?php echo esc_html__( 'وضعیت دوره', 'medyar-health-clubs' ); ?></th>
					<th><?php echo esc_html__( 'جزئیات', 'medyar-health-clubs' ); ?></th>
					<th><?php echo esc_html__( 'آخرین تغییر', 'medyar-health-clubs' ); ?></th>
					<th><?php echo esc_html__( 'PDF', 'medyar-health-clubs' ); ?></th>
					<th></th>
				</tr>
			</thead>
			<tbody>
				<?php $pdf_map = MHC_Print::pdf_links( array_column( $result['rows'], 'course' ) ); ?>
				<?php foreach ( $result['rows'] as $row ) : ?>
					<?php
					$updated    = (string) ( $row['updated'] ?? '' );
					$updated_fa = $updated;
					if ( $updated && class_exists( 'MNS_Format', false ) ) {
						$ts         = strtotime( $updated . ' UTC' );
						$updated_fa = $ts ? MNS_Format::human( $ts, false ) : $updated;
					}
					$tone = $tone_of( (string) ( $row['status'] ?? '' ) );
					$name = (string) ( $row['name'] ?? '' );
					$pdfs = $pdf_map[ (int) ( $row['course']['id'] ?? 0 ) ] ?? array();
					?>
					<tr class="bp-ptable__row bp-tone--<?php echo esc_attr( $tone ); ?><?php echo ! empty( $row['reviewable'] ) ? ' is-due' : ''; ?>">
						<td>
							<span class="bp-ptable__who">
								<span class="bp-ptable__ini" aria-hidden="true"><?php echo esc_html( $initial_of( $name ) ); ?></span>
								<span class="bp-ptable__name">
									<b><?php echo esc_html( $name ); ?></b>
									<?php if ( ! empty( $row['meta'] ) ) : ?>
										<small><?php echo esc_html( class_exists( 'MNS_Format', false ) ? MNS_Format::digits( (string) $row['meta'] ) : (string) $row['meta'] ); ?></small>
									<?php endif; ?>
								</span>
							</span>
						</td>
						<td><span class="bp-badge bp-badge--dot"><i aria-hidden="true"></i><?php echo esc_html( (string) ( $row['badge'] ?? '' ) ); ?></span></td>
						<td class="bp-small"><?php echo esc_html( class_exists( 'MNS_Format', false ) ? MNS_Format::digits( (string) ( $row['detail'] ?? '' ) ) : (string) ( $row['detail'] ?? '' ) ); ?></td>
						<td class="bp-small bp-ptable__when"><?php echo esc_html( $updated_fa ); ?></td>
						<td class="bp-ptable__pdf<?php echo $pdfs ? '' : ' is-empty'; ?>"><?php echo MHC_Print::pdf_cell( $pdfs ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
						<td class="bp-ptable__act">
							<?php if ( ! empty( $row['reviewable'] ) ) : ?>
								<a class="bp-btn bp-btn--sm bp-btn--primary" href="<?php echo esc_url( (string) ( $row['url'] ?? '#' ) ); ?>"><?php echo esc_html__( 'بررسی و نسخه', 'medyar-health-clubs' ); ?></a>
							<?php else : ?>
								<a class="bp-btn bp-btn--sm bp-btn--quiet" href="<?php echo esc_url( (string) ( $row['url'] ?? '#' ) ); ?>"><?php echo esc_html__( 'مشاهده', 'medyar-health-clubs' ); ?></a>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php endif; ?>
<?php
$pg_page  = $page_n;
$pg_per   = 10;
$pg_total = (int) ( $result['total'] ?? 0 );
$pg_url   = static function ( int $i ) use ( $filter, $q, $base ): string {
	return add_query_arg( array( 'mhc_filter' => $filter, 'mhc_q' => '' !== $q ? $q : null, 'mhc_p' => $i > 1 ? $i : null ), $base );
};
include MHC_PLUGIN_DIR . 'public/views/partials/pager.php';
?>
	</div>
</div>
</section>
