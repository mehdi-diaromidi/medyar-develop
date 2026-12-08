<?php
/**
 * Club hub: role selection (P-01) or patient/doctor panel shells.
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$panel = MHC_Pages::current_panel();

if ( '' === $panel ) {
	$decision = MHC_Access::entry_decision();
	if ( 'login' === $decision['mode'] || 'redirect' === $decision['mode'] ) {
		wp_safe_redirect( $decision['url'] );
		exit;
	}
	$role = isset( $_GET['mhc_role'] ) ? sanitize_key( wp_unslash( (string) $_GET['mhc_role'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( 'patient' === $role ) {
		if ( MHC_Access::is_patient() ) {
			wp_safe_redirect( MHC_Pages::panel_url( 'patient', 'course' ) );
			exit;
		}
		wp_safe_redirect( MHC_Pages::panel_url( 'patient', 'signup' ) );
		exit;
	}
	if ( 'doctor' === $role ) {
		if ( MHC_Access::is_approved_doctor() ) {
			wp_safe_redirect( MHC_Pages::panel_url( 'doctor', 'dashboard' ) );
			exit;
		}
		wp_safe_redirect( MHC_Pages::panel_url( 'doctor', 'signup' ) );
		exit;
	}
	get_header();
	require MHC_PLUGIN_DIR . 'public/views/public/page-entry.php';
	get_footer();
	return;
}

if ( 'doctor' === $panel ) {
	$mhc_user = wp_get_current_user();
	$mhc_doc  = MHC_Access::doctor_row( (int) $mhc_user->ID );
	$mhc_ok   = is_array( $mhc_doc ) && 'approved' === (string) ( $mhc_doc['status'] ?? '' );
	$mhc_pg   = MHC_Pages::current_page( 'doctor' );
	if ( $mhc_ok && 'signup' === $mhc_pg ) {
		wp_safe_redirect( MHC_Pages::panel_url( 'doctor', 'dashboard' ) );
		exit;
	}
	if ( ! $mhc_ok ) {
		// Same page shell as the nurse application (/nurse-panel/): full width, grey edge-to-edge on phones.
		add_filter(
			'body_class',
			static function ( array $classes ): array {
				$classes[] = 'mns-nurse-apply-page';
				return $classes;
			}
		);
		get_header();
		$user = $mhc_user;
		require MHC_PLUGIN_DIR . 'public/views/doctor/page-signup.php';
		get_footer();
		return;
	}
}

if ( 'patient' === $panel ) {
	$mhc_user = wp_get_current_user();
	$mhc_pg   = MHC_Pages::current_page( 'patient' );
	$is_pat   = MHC_Access::is_patient( (int) $mhc_user->ID );
	// Existing patient with an open course leaves signup; without one they may start the next course here.
	if ( $is_pat && 'signup' === $mhc_pg ) {
		$open = MHC_Patients::open_course( (int) $mhc_user->ID );
		if ( $open ) {
			wp_safe_redirect( MHC_Pages::course_url( (int) $open['id'] ) );
			exit;
		}
	}
	if ( ! $is_pat && 'signup' !== $mhc_pg ) {
		wp_safe_redirect( MHC_Pages::panel_url( 'patient', 'signup' ) );
		exit;
	}
}

// Resolve page AFTER get_header — theme headers overwrite $page with the WP page number.
get_header();
$user  = wp_get_current_user();
$page  = MHC_Pages::current_page( $panel );
$panel = in_array( $panel, array( 'patient', 'doctor' ), true ) ? $panel : 'patient';

if ( 'patient' === $panel ) {
	require MHC_PLUGIN_DIR . 'public/views/patient/layout.php';
} else {
	require MHC_PLUGIN_DIR . 'public/views/doctor/layout.php';
}
get_footer();
