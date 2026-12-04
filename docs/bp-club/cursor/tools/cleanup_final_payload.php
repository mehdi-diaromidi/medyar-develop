$hits_before = array();
foreach ( array( 'mhc-p10-e2e.php', 'mhc-p10-cleanup.php', 'mhc-p10-*.php', '*probe*.php' ) as $pat ) {
	foreach ( (array) glob( ABSPATH . $pat ) as $f ) {
		if ( ! is_file( $f ) ) {
			continue;
		}
		$base = basename( $f );
		// Never delete this running file until the end.
		if ( false !== strpos( $base, 'cleanup-final' ) ) {
			continue;
		}
		$hits_before[] = $base;
		@unlink( $f );
	}
}
$hits_after = array();
foreach ( array( 'mhc-p10-*.php', '*probe*.php', '*_test*.php', '*seed*.php' ) as $pat ) {
	foreach ( (array) glob( ABSPATH . $pat ) as $f ) {
		$base = basename( $f );
		if ( false !== strpos( $base, 'cleanup-final' ) ) {
			continue;
		}
		$hits_after[] = $base;
	}
}
$plugin = WP_CONTENT_DIR . '/plugins/medyar-health-clubs';
$plugin_hits = array();
foreach ( array( '*probe*', '*p10*', '*seed*', '*_test*' ) as $pat ) {
	foreach ( (array) glob( $plugin . '/' . $pat ) as $f ) {
		$plugin_hits[] = 'plugins/medyar-health-clubs/' . basename( $f );
	}
}
echo wp_json_encode(
	array(
		'ok'           => true,
		'deleted'      => $hits_before,
		'root_left'    => $hits_after,
		'plugin_left'  => $plugin_hits,
		'empty'        => empty( $hits_after ) && empty( $plugin_hits ),
	),
	JSON_UNESCAPED_UNICODE
);
