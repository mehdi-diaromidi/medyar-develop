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
$club_css = MHC_PLUGIN_URL . 'assets/css/club.css?ver=' . rawurlencode( (string) MHC_VERSION . '.' . (int) @filemtime( MHC_PLUGIN_DIR . 'assets/css/club.css' ) ); // file time: assets are cached for a year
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
<?php if ( ! empty( $print_landscape ) ) : ?>
	/* Prescription: A4 landscape. Page margin 0 drops the browser's own header/footer (URL, date); the body pads instead. */
	@page{size:A4 landscape;margin:0}
<?php else : ?>
	@page{size:A4;margin:12mm}
<?php endif; ?>
	/* The sheet keeps its desktop layout at any width (the site's mobile rules would squeeze the table) */
	.bp-rx--print .bp-rx__meta{grid-template-columns:repeat(4,1fr)!important}
	.bp-rx--print .bp-rx__foot{grid-template-columns:1fr 1fr!important}
	.bp-rx--print table{display:table!important;width:calc(100% - 48px)!important;max-width:none!important;margin:0 24px!important;overflow:hidden}
	.bp-rx--print .bp-rx__top,.bp-rx--print .bp-rx__meta,.bp-rx--print .bp-rx__box,.bp-rx--print .bp-rx__sign,.bp-rx--print tr,.bp-rx--print thead{break-inside:avoid;page-break-inside:avoid}
	.bp-rx--print .bp-rx__foot,.bp-rx--print .bp-rx__sign{break-inside:avoid;page-break-inside:avoid}
	.bp-rx--print thead{display:table-header-group}
	/* row number narrow, drug name wide enough for long Latin names */
	.bp-rx--print th:first-child{width:44px}
	.bp-rx--print th:nth-child(2){width:24%}
	.bp-rx--print td.drug b{overflow-wrap:normal;word-break:normal}
	@media print{
		body{padding:0;-webkit-print-color-adjust:exact;print-color-adjust:exact}
		body.bp-print--rx{padding:9mm 11mm;box-sizing:border-box}
		.bp-print-bar,.bp-no-print,.no-print{display:none!important}
		.bp-rx{border:0;border-radius:0}
		/* compact so a usual prescription (up to ~6 drugs) fits one landscape page */
		.bp-rx--print .bp-rx__top{padding:6px 24px 14px}
		.bp-rx--print .bp-rx__meta{margin:14px 24px}
		.bp-rx--print .bp-rx__meta div{padding:8px 14px}
		.bp-rx--print td{padding:8px 10px;line-height:1.6}
		.bp-rx--print th{padding:9px 10px}
		.bp-rx--print .bp-rx__foot{margin:14px 24px 14px;gap:16px}
		.bp-rx--print .bp-rx__box{padding:12px 16px}
		.bp-rx--print .bp-rx__box ul{line-height:1.8}
		.bp-rx--print .bp-rx__code{height:52px;font-size:1.75rem}
		.bp-rx--print .bp-rx__sign{padding:10px 24px 0}
	}
</style>
<?php
// Expose logo URL for including templates.
$GLOBALS['mhc_print_logo'] = $mhc_print_logo;
