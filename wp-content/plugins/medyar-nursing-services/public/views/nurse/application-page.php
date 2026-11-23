<?php
/**
 * Standalone page /nurse-panel/ — the nurse application (theme header/footer + the form view).
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>
<main class="arp-page-template arp-page-template--dashboard mns-nurse-apply">
	<div class="arp-page-template__inner">
		<?php require MNS_PLUGIN_DIR . 'public/views/nurse/application.php'; ?>
	</div>
</main>
<?php
get_footer();
