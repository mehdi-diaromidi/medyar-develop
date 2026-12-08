if ( function_exists( 'rocket_clean_domain' ) ) {
	rocket_clean_domain();
}
if ( function_exists( 'wp_cache_flush' ) ) {
	wp_cache_flush();
}
if ( function_exists( 'rocket_clean_post' ) ) {
	$ids = get_posts(
		array(
			'name'        => 'blood-pressure-club',
			'post_type'   => 'page',
			'numberposts' => 1,
			'fields'      => 'ids',
		)
	);
	foreach ( $ids as $id ) {
		rocket_clean_post( (int) $id );
	}
}
do_action( 'litespeed_purge_all' );
do_action( 'w3tc_flush_all' );
do_action( 'ce_clear_cache' );

$tpl = WP_PLUGIN_DIR . '/medyar-health-clubs/public/templates/mhc-landing.php';
$assets = WP_PLUGIN_DIR . '/medyar-health-clubs/public/class-mhc-assets.php';
$css = WP_PLUGIN_DIR . '/medyar-health-clubs/assets/css/landing.css';
$js = WP_PLUGIN_DIR . '/medyar-health-clubs/assets/js/landing.js';
$body = is_readable( $tpl ) ? (string) file_get_contents( $tpl ) : '';
$as = is_readable( $assets ) ? (string) file_get_contents( $assets ) : '';

echo wp_json_encode(
	array(
		'ok'                  => true,
		'toc_in_template'     => false !== strpos( $body, 'bp-lp-toc' ),
		'has36'               => false !== strpos( $body, '-36px' ),
		'assets_has_landing'  => false !== strpos( $as, 'HANDLE_LANDING_JS' ),
		'mtime_css'           => is_file( $css ) ? (int) filemtime( $css ) : 0,
		'mtime_js'            => is_file( $js ) ? (int) filemtime( $js ) : 0,
		'js_exists'           => is_file( $js ),
	),
	JSON_UNESCAPED_UNICODE
);
