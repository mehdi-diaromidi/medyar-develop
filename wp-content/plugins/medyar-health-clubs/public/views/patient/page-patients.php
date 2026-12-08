<?php
/**
 * Patient: «بیماران من» — the nursing panel's own page, so the look and the data (MNS_Patients) are one.
 *
 * @var WP_User $user
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mhc_mns_view = WP_PLUGIN_DIR . '/medyar-nursing-services/public/views/patient/page-patients.php';
if ( class_exists( 'MNS_Patients' ) && class_exists( 'MNS_UI' ) && is_readable( $mhc_mns_view ) ) {
	require $mhc_mns_view;
	return;
}
require MHC_PLUGIN_DIR . 'public/views/patient/page-soon.php';
