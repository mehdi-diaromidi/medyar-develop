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
	array( 'slug' => 'dashboard', 'label' => 'داشبورد', 'icon' => 'home' ),
	array( 'slug' => 'course', 'label' => 'دورهٔ فعلی', 'icon' => 'bp-monitor' ),
	array( 'slug' => 'courses', 'label' => 'دوره‌های من', 'icon' => 'list' ),
);
