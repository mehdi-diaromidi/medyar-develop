<?php
/**
 * Doctor invite patients (D-07).
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$doc = MHC_Access::approved_doctor( (int) $user->ID );
if ( ! is_array( $doc ) ) {
	echo '<div class="bp-card"><p class="bp-muted">' . esc_html__( 'دسترسی ندارید.', 'medyar-health-clubs' ) . '</p></div>';
	return;
}

$invite_code = trim( (string) ( $doc['invite_code'] ?? '' ) );
$invite_url  = '' !== $invite_code ? MHC_Pages::invite_url( $invite_code ) : '';
$invite_disp = '' !== $invite_url ? MHC_Invites::display_url( $invite_url ) : '';
$limit       = MHC_Invites::daily_limit();
$sent        = MHC_Invites::sms_sent_today( (int) $doc['id'] );
$pct         = $limit > 0 ? min( 100, (int) round( ( $sent / $limit ) * 100 ) ) : 0;
$at_limit    = $sent >= $limit;
$valid_days  = MHC_Invites::valid_days();
$invites     = MHC_Invites::list_for_doctor( (int) $doc['id'], 200 );

$fa = static function ( $n ) {
	$s = (string) (int) $n;
	return class_exists( 'MNS_Format', false ) ? MNS_Format::digits( $s ) : $s;
};

$format_when = static function ( string $utc ) {
	if ( '' === $utc ) {
		return '—';
	}
	if ( class_exists( 'MNS_Format', false ) ) {
		$bounds = MHC_Invites::today_utc_bounds();
		if ( $utc >= $bounds['start'] && $utc < $bounds['end'] ) {
			return 'امروز ' . MNS_Format::time( $utc );
		}
		return MNS_Format::jdate_short( $utc );
	}
	return $utc;
};
?>
<header class="mns-page-header">
	<div class="arp-refs__head mns-page-header__row">
		<div class="arp-refs__intro mns-page-header__intro">
			<h1 class="arp-refs__title mns-page-header__title">
				<span class="arp-refs__title-icon mns-page-header__title-icon" aria-hidden="true"><?php echo mhc_icon( 'link-invite' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="arp-refs__title-text mns-page-header__title-text"><?php echo esc_html__( 'معرفی بیمار', 'medyar-health-clubs' ); ?></span>
			</h1>
			<p class="arp-refs__lead mns-page-header__lead"><?php echo esc_html__( 'لینک را برای بیمار بفرستید؛ بیمار با همین لینک به شما وصل می‌شود.', 'medyar-health-clubs' ); ?></p>
		</div>
	</div>
</header>

<section class="bp-card bp-invite-hero">
	<div class="bp-invite-hero__body">
		<h2 class="bp-invite-hero__title">
			<span class="bp-invite-hero__ico" aria-hidden="true"><?php echo mhc_icon( 'link-invite' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<?php echo esc_html__( 'لینک اختصاصی شما', 'medyar-health-clubs' ); ?>
		</h2>
		<?php if ( '' !== $invite_disp ) : ?>
			<p class="bp-invite-hero__lead"><?php echo esc_html__( 'این لینک را برای بیمار بفرستید. هر بیماری که با آن ثبت‌نام کند، دوره‌اش با شما خواهد بود.', 'medyar-health-clubs' ); ?></p>
			<div class="bp-invite-hero__link">
				<bdi dir="ltr" title="<?php echo esc_attr( $invite_url ); ?>"><?php echo esc_html( $invite_disp ); ?></bdi>
				<button type="button" class="bp-btn bp-btn--primary" data-mhc-copy="<?php echo esc_attr( $invite_url ); ?>" data-mhc-copy-done="<?php echo esc_attr__( 'کپی شد', 'medyar-health-clubs' ); ?>">
					<?php echo function_exists( 'mns_icon' ) ? mns_icon( 'copy' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span data-mhc-copy-label><?php echo esc_html__( 'کپی لینک', 'medyar-health-clubs' ); ?></span>
				</button>
			</div>
			<p class="bp-invite-hero__note">
				<?php echo function_exists( 'mns_icon' ) ? mns_icon( 'info' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<span><?php echo esc_html( sprintf( 'لینک برای هر بیمار %s روز معتبر است.', $fa( $valid_days ) ) ); ?></span>
			</p>
		<?php else : ?>
			<p class="bp-invite-hero__lead"><?php echo esc_html__( 'لینک دعوت هنوز ساخته نشده است.', 'medyar-health-clubs' ); ?></p>
		<?php endif; ?>
	</div>
	<?php
	$pic = MHC_UI::picture( 'share-link', 360, 300, '' );
	if ( $pic ) {
		echo '<div class="bp-invite-hero__art" aria-hidden="true">' . $pic . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
	?>
</section>

<div class="bp-grid bp-invite-grid" style="grid-template-columns:400px minmax(0,1fr);align-items:start">
	<div class="bp-card mns-na" data-mhc-invite-sms>
		<h2 class="bp-card__title">
			<?php echo function_exists( 'mns_icon' ) ? mns_icon( 'message' ) : mhc_icon( 'message' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php echo esc_html__( 'ارسال لینک با پیامک', 'medyar-health-clubs' ); ?>
		</h2>
		<label class="mns-field-block">
			<span class="mns-field-block__label"><?php echo esc_html__( 'موبایل بیمار', 'medyar-health-clubs' ); ?><span class="mns-req" aria-hidden="true">*</span></span>
			<span class="arp-field-block__control">
				<span class="arp-field-block__icon" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'phone' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<input type="text" name="mhc_invite_phone" data-mhc-invite-phone value="" placeholder="۰۹۱۲ ۰۰۰ ۰۰۰۰" dir="ltr" inputmode="tel" autocomplete="tel" <?php disabled( $at_limit ); ?>>
			</span>
			<span class="mns-field-block__error" data-mhc-invite-err hidden></span>
		</label>
		<div class="bp-quota" style="margin:16px 0" data-mhc-quota data-sent="<?php echo esc_attr( (string) $sent ); ?>" data-limit="<?php echo esc_attr( (string) $limit ); ?>">
			<span><?php echo esc_html__( 'پیامک‌های امروز', 'medyar-health-clubs' ); ?></span>
			<span class="bp-quota__bar"><span data-mhc-quota-bar style="width:<?php echo esc_attr( (string) $pct ); ?>%"></span></span>
			<b style="color:var(--mns-heading)" data-mhc-quota-text><?php echo esc_html( $fa( $sent ) . ' از ' . $fa( $limit ) ); ?></b>
		</div>
		<button type="button" class="mns-submit-btn" data-mhc-invite-send <?php disabled( $at_limit || '' === $invite_url ); ?>>
			<?php echo esc_html__( 'ارسال پیامک دعوت', 'medyar-health-clubs' ); ?>
		</button>
		<p class="bp-small" style="margin:12px 0 0" data-mhc-invite-hint>
			<?php
			if ( $at_limit ) {
				echo esc_html__( 'امروز به سقف پیامک دعوت رسیده‌اید. دکمه تا فردا غیرفعال است و فقط کپی لینک کار می‌کند.', 'medyar-health-clubs' );
			} else {
				echo esc_html(
					sprintf(
						'هر روز تا %s پیامک دعوت می‌توانید بفرستید. بعد از رسیدن به سقف، دکمه تا فردا غیرفعال می‌شود و فقط کپی لینک کار می‌کند.',
						$fa( $limit )
					)
				);
			}
			?>
		</p>
		<p class="bp-note bp-note--ok" data-mhc-invite-ok hidden style="margin-top:12px"></p>
	</div>

	<div class="bp-card bp-card--flush">
		<div class="bp-card__head">
			<h2 class="bp-card__title">
				<?php echo function_exists( 'mns_icon' ) ? mns_icon( 'list' ) : mhc_icon( 'list' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo esc_html__( 'دعوت‌های پیامکی', 'medyar-health-clubs' ); ?>
			</h2>
		</div>
		<?php
		$sms_rows = array_values(
			array_filter(
				$invites,
				static function ( $r ) {
					return is_array( $r ) && 'sms' === (string) ( $r['channel'] ?? '' );
				}
			)
		);
		$inv_total = count( $sms_rows );
		$inv_per   = 10;
		$inv_page  = isset( $_GET['mhc_p'] ) ? max( 1, absint( $_GET['mhc_p'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$inv_page  = min( $inv_page, max( 1, (int) ceil( $inv_total / $inv_per ) ) );
		$sms_rows  = array_slice( $sms_rows, ( $inv_page - 1 ) * $inv_per, $inv_per );
		?>
		<?php if ( $sms_rows ) : ?>
			<table class="bp-table">
				<thead>
					<tr>
						<th><?php echo esc_html__( 'موبایل', 'medyar-health-clubs' ); ?></th>
						<th><?php echo esc_html__( 'ارسال', 'medyar-health-clubs' ); ?></th>
						<th><?php echo esc_html__( 'وضعیت', 'medyar-health-clubs' ); ?></th>
					</tr>
				</thead>
				<tbody data-mhc-invite-tbody>
					<?php foreach ( $sms_rows as $row ) : ?>
						<?php
						$phone = (string) ( $row['phone'] ?? '' );
						$phone_ui = class_exists( 'MNS_Format', false ) ? MNS_Format::mobile( $phone ) : $phone;
						$status = (string) ( $row['status'] ?? 'sent' );
						$badge  = MHC_Invites::status_badge_class( $status );
						?>
						<tr>
							<td><b style="color:var(--mns-heading)" dir="ltr"><?php echo esc_html( $phone_ui ); ?></b></td>
							<td class="bp-small"><?php echo esc_html( $format_when( (string) ( $row['created_at'] ?? '' ) ) ); ?></td>
							<td><span class="bp-badge <?php echo esc_attr( $badge ); ?>"><?php echo esc_html( MHC_Invites::status_label( $status ) ); ?></span></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<?php
			$pg_page  = $inv_page;
			$pg_per   = $inv_per;
			$pg_total = $inv_total;
			$pg_url   = static function ( int $i ): string {
				return add_query_arg( 'mhc_p', $i, MHC_Pages::panel_url( 'doctor', 'invite' ) );
			};
			include MHC_PLUGIN_DIR . 'public/views/partials/pager.php';
			?>
		<?php else : ?>
			<p class="bp-muted" style="padding:20px 24px" data-mhc-invite-empty><?php echo esc_html__( 'هنوز پیامک دعوتی نفرستاده‌اید.', 'medyar-health-clubs' ); ?></p>
			<table class="bp-table" hidden>
				<thead>
					<tr>
						<th><?php echo esc_html__( 'موبایل', 'medyar-health-clubs' ); ?></th>
						<th><?php echo esc_html__( 'ارسال', 'medyar-health-clubs' ); ?></th>
						<th><?php echo esc_html__( 'وضعیت', 'medyar-health-clubs' ); ?></th>
					</tr>
				</thead>
				<tbody data-mhc-invite-tbody></tbody>
			</table>
		<?php endif; ?>
	</div>
</div>
