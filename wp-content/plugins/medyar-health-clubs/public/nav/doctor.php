<?php
/**
 * Doctor panel nav.
 *
 * @return array<int,array{slug:string,label:string,icon:string}>
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	array( 'slug' => 'dashboard', 'label' => 'داشبورد', 'icon' => 'home' ),
	array( 'slug' => 'patients', 'label' => 'بیماران من', 'icon' => 'stethoscope' ),
	array( 'slug' => 'invite', 'label' => 'معرفی بیمار', 'icon' => 'link-invite' ),
	array( 'slug' => 'ratings', 'label' => 'امتیازهای من', 'icon' => 'star' ),
	array( 'slug' => 'finance', 'label' => 'مالی', 'icon' => 'doc-share' ),
	array( 'slug' => 'profile', 'label' => 'پروفایل', 'icon' => 'user' ),
);
