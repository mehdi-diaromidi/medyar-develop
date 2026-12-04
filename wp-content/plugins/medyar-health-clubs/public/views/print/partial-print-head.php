<?php
/**
 * Shared print document head: site font + logo helpers + A4 page rules.
 *
 * @var string $print_title Document title.
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$print_title = isset( $print_title ) ? (string) $print_title : 'مدیار';

$mhc_print_logo = '';
$custom_logo_id = (int) get_theme_mod( 'custom_logo' );
if ( $custom_logo_id > 0 ) {
	$mhc_print_logo = (string) wp_get_attachment_image_url( $custom_logo_id, 'medium' );
}
if ( '' === $mhc_print_logo ) {
	$mhc_print_logo = (string) get_site_icon_url( 128 );
}

$font_css = '';
foreach ( array( 'IRANYekanXFANum.min.css', 'IRANYekanX.min.css' ) as $font_file ) {
	$theme_font = get_template_directory() . '/assets/css/fonts/' . $font_file;
	if ( is_readable( $theme_font ) ) {
		$font_css = get_template_directory_uri() . '/assets/css/fonts/' . $font_file;
		break;
	}
}
$club_css = MHC_PLUGIN_URL . 'assets/css/club.css?ver=' . rawurlencode( (string) MHC_VERSION );
$mns_css  = '';
if ( defined( 'MNS_PLUGIN_URL' ) ) {
	$mns_css = MNS_PLUGIN_URL . 'assets/css/public.css';
} elseif ( is_readable( WP_PLUGIN_DIR . '/medyar-nursing-services/assets/css/public.css' ) ) {
	$mns_css = plugins_url( 'medyar-nursing-services/assets/css/public.css' );
}
?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html( $print_title ); ?></title>
<?php if ( $font_css ) : ?>
<link rel="stylesheet" href="<?php echo esc_url( $font_css ); ?>">
<?php endif; ?>
<?php if ( $mns_css ) : ?>
<link rel="stylesheet" href="<?php echo esc_url( $mns_css ); ?>">
<?php endif; ?>
<link rel="stylesheet" href="<?php echo esc_url( $club_css ); ?>">
<style>
	:root{ --mns-font: IRANYekanXFANum, IRANYekanX, Vazirmatn, Tahoma, "Segoe UI", sans-serif; }
	html,body{font-family:var(--mns-font);color:#1f2937;margin:0;background:#fff}
	body{padding:24px}
	.bp-print-bar,.no-print{display:flex;justify-content:flex-end;gap:10px;margin-bottom:16px}
	.bp-rx__logo img,.brand__mark img{height:48px;width:auto;object-fit:contain;display:block}
	.bp-rx__logo{background:transparent!important;width:auto!important;height:auto!important;padding:0}
	.bp-rx table{width:calc(100% - 48px)!important;max-width:calc(100% - 48px)!important;box-sizing:border-box;table-layout:fixed;margin:0 24px}
	.bp-rx table th,.bp-rx table td{word-wrap:break-word;overflow-wrap:anywhere}
	@page{size:A4;margin:12mm}
	@media print{
		body{padding:0;-webkit-print-color-adjust:exact;print-color-adjust:exact}
		.bp-print-bar,.bp-no-print,.no-print{display:none!important}
		.bp-rx{border:0;border-radius:0}
	}
</style>
<?php
// Expose logo URL for including templates.
$GLOBALS['mhc_print_logo'] = $mhc_print_logo;
