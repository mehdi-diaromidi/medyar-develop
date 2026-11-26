<?php
/**
 * Page header — ARP `arp-refs__head` structure.
 *
 * @var string $title
 * @var string $lead
 * @var string $actions   Raw HTML for actions (already escaped by caller).
 * @var string $back_url
 * @var string $back_label
 * @var string $badge_html Raw HTML for a status badge.
 * @var string $icon       Optional leading icon name.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$title      = isset( $title ) ? (string) $title : '';
$lead       = isset( $lead ) ? (string) $lead : '';
$actions    = isset( $actions ) ? (string) $actions : '';
$back_url   = isset( $back_url ) ? (string) $back_url : '';
$back_label = isset( $back_label ) ? (string) $back_label : MNS_Copy::t( 'action.back' );
$badge_html = isset( $badge_html ) ? (string) $badge_html : '';
$icon       = isset( $icon ) && '' !== (string) $icon ? (string) $icon : 'grid'; // every header has its icon tile
?>
<header class="mns-page-header">
	<?php if ( '' !== $back_url ) : ?>
		<p class="mns-breadcrumb">
			<a href="<?php echo esc_url( $back_url ); ?>">
				<span class="mns-breadcrumb__icon" aria-hidden="true"><?php echo mns_icon( 'chevron', 'mns-icon--dir' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<?php echo esc_html( $back_label ); ?>
			</a>
		</p>
	<?php endif; ?>
	<div class="arp-refs__head mns-page-header__row">
		<div class="arp-refs__intro mns-page-header__intro">
			<?php if ( '' !== $badge_html ) : ?>
				<div class="mns-page-header__badge"><?php echo $badge_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
			<?php endif; ?>
			<h1 class="arp-refs__title mns-page-header__title">
				<?php if ( '' !== $icon ) : ?>
					<span class="arp-refs__title-icon mns-page-header__title-icon" aria-hidden="true"><?php echo mns_icon( $icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<?php endif; ?>
				<span class="arp-refs__title-text mns-page-header__title-text"><?php echo esc_html( $title ); ?></span>
			</h1>
			<?php if ( '' !== $lead ) : ?>
				<p class="arp-refs__lead mns-page-header__lead"><?php echo esc_html( $lead ); ?></p>
			<?php endif; ?>
		</div>
		<?php if ( '' !== $actions ) : ?>
			<div class="mns-page-header__actions"><?php echo $actions; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		<?php endif; ?>
	</div>
</header>
