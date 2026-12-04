$out = array( 'ok' => true, 'hits' => array(), 'time_utc' => gmdate( 'c' ) );
$roots = array(
	ABSPATH,
	WP_CONTENT_DIR . '/plugins/medyar-health-clubs',
);
$patterns = array( '*probe*', '*p10*', '*seed*', '*_test*' );
$hits = array();
foreach ( $roots as $root ) {
	if ( ! is_dir( $root ) ) {
		continue;
	}
	foreach ( $patterns as $pat ) {
		$found = glob( rtrim( $root, '/\\' ) . '/' . $pat );
		foreach ( (array) $found as $f ) {
			if ( ! is_file( $f ) && ! is_dir( $f ) ) {
				continue;
			}
			$rel = str_replace( '\\', '/', substr( $f, strlen( ABSPATH ) ) );
			// Keep legitimate plugin code containing "test" in class names? only root temp files.
			$hits[] = array(
				'path' => $rel,
				'type' => is_dir( $f ) ? 'dir' : 'file',
				'size' => is_file( $f ) ? (int) filesize( $f ) : 0,
			);
		}
		// one-level deeper for plugin folder.
		$found2 = glob( rtrim( $root, '/\\' ) . '/*/' . $pat );
		foreach ( (array) $found2 as $f ) {
			$rel = str_replace( '\\', '/', substr( $f, strlen( ABSPATH ) ) );
			$hits[] = array(
				'path' => $rel,
				'type' => is_dir( $f ) ? 'dir' : 'file',
				'size' => is_file( $f ) ? (int) filesize( $f ) : 0,
			);
		}
	}
}

// Also scan ABSPATH for leftover e2e wrappers.
foreach ( array( 'mhc-p10-e2e.php', 'mhc-p10-*.php', '*probe*.php', '*_test*.php' ) as $pat ) {
	foreach ( (array) glob( ABSPATH . $pat ) as $f ) {
		$rel = basename( $f );
		$hits[] = array( 'path' => $rel, 'type' => 'file', 'size' => (int) filesize( $f ) );
		if ( is_file( $f ) && preg_match( '/^(mhc-p10|.*probe.*|_?.*_test.*)\.php$/i', $rel ) ) {
			@unlink( $f );
			$hits[ count( $hits ) - 1 ]['deleted'] = true;
		}
	}
}

// Dedup.
$uniq = array();
foreach ( $hits as $h ) {
	$uniq[ $h['path'] ] = $h;
}
$out['hits'] = array_values( $uniq );
$out['empty'] = empty( $out['hits'] );
echo wp_json_encode( $out, JSON_UNESCAPED_UNICODE );
