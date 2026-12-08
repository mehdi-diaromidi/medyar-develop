<?php
/**
 * Printable prescription A4.
 *
 * @var array<string,mixed> $course
 * @var array<string,mixed> $rx
 * @var array<string,mixed>|null $doctor
 * @var array<string,mixed>|null $patient
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$print_title = (string) ( $rx['number'] ?? 'نسخه' );
$print_landscape = true;
?><!doctype html>
<html lang="fa" dir="rtl">
<head>
	<?php include MHC_PLUGIN_DIR . 'public/views/print/partial-print-head.php'; ?>
</head>
<body class="bp-print--rx">
	<div class="bp-print-bar bp-no-print">
		<button type="button" class="mns-submit-btn" style="width:auto" onclick="window.print()"><?php echo esc_html__( 'چاپ / ذخیره PDF', 'medyar-health-clubs' ); ?></button>
	</div>
	<?php
	$print_mode = true;
	$mhc_print_logo = (string) ( $GLOBALS['mhc_print_logo'] ?? '' );
	include MHC_PLUGIN_DIR . 'public/views/partials/partial-rx-sheet.php';
	?>
</body>
</html>
