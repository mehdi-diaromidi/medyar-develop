<?php
/**
 * Patient panel nav.
 *
 * @return array<int,array{slug:string,label:string,icon:string}>
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	array( 'slug' => 'course', 'label' => 'دوره‌ی فعلی', 'icon' => 'bp-monitor' ),
	array( 'slug' => 'courses', 'label' => 'دوره‌های من', 'icon' => 'list' ),
	array( 'slug' => 'patients', 'label' => 'بیماران من', 'icon' => 'users' ),
);
