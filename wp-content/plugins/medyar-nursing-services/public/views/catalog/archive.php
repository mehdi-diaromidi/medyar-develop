<?php
/**
 * The old catalogue address: the live service page («خدمات پرستاری در منزل») is shown here.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo MNS_Care_Landing::render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the class.
