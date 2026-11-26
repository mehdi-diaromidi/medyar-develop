<?php
/**
 * Nurse sidebar nav fixture.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	array( 'slug' => 'dashboard', 'label' => 'داشبورد', 'icon' => 'home' ),
	array( 'slug' => 'orders', 'label' => 'سفارش‌های من', 'icon' => 'orders' ),
	array( 'slug' => 'availability', 'label' => 'برنامه و دسترسی', 'icon' => 'schedule' ),
	array( 'slug' => 'finance', 'label' => 'مالی', 'icon' => 'earnings' ),
	array( 'slug' => 'ratings', 'label' => 'امتیازهای من', 'icon' => 'star' ),
	array( 'slug' => 'profile', 'label' => 'پروفایل', 'icon' => 'user' ),
);
