$front = (int) get_option( 'page_on_front' );
$raw   = get_post_meta( $front, '_elementor_data', true );
$data  = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
if ( ! is_array( $data ) ) { echo wp_json_encode( array( 'ok' => false, 'err' => 'no data' ) ); return; }
if ( ! get_option( 'mhc_home_svc_backup' ) ) {
	add_option( 'mhc_home_svc_backup', is_string( $raw ) ? $raw : wp_json_encode( $raw ), '', 'no' );
}
$url = class_exists( 'MHC_Pages' ) ? MHC_Pages::landing_url() : home_url( '/blood-pressure-club/' );
$css = <<<'CSS'
selector .drplus-services:not(.swiper-wrapper){display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:16px}
selector .drplus-services .drplus-service{max-width:none !important;width:auto}
selector .drplus-service{margin:0 !important;inset:auto !important;box-sizing:border-box;display:grid !important;grid-template-columns:auto 1fr;grid-template-areas:"icon arrow" "texts texts";align-items:center;row-gap:16px;column-gap:12px;min-height:150px;padding:20px;background:#fff;border:1px solid #f0f0f0;border-radius:20px;transition:border-color .2s ease-in-out}
selector .drplus-service::after{content:"\e8c6" !important;grid-area:arrow;justify-self:end;position:static !important;display:block !important;width:auto !important;height:auto;background:none !important;font-family:drplus !important;font-size:24px;line-height:1;color:#a6a6a6;transition:color .2s ease,transform .2s ease}
selector .drplus-service-icon{grid-area:icon;flex:none;box-sizing:border-box;width:56px;height:56px;padding:15px;display:grid;place-items:center;border-radius:16px;background:#eef6fb;color:var(--primary-100);fill:currentColor;font-size:1.625rem;line-height:1;transition:background-color .2s ease,color .2s ease}
selector .drplus-service-texts{grid-area:texts;min-width:0;gap:4px}
selector .drplus-service-title{font-size:1.125rem;font-weight:800;line-height:1.45;color:var(--primary-100)}
selector .drplus-service-subtitle{font-size:.75rem;font-weight:500;line-height:1.6;color:#a6a6a6}
selector .drplus-service:hover{background:#fff;border-color:var(--primary-100)}
selector .drplus-service:hover .drplus-service-icon{background:var(--primary-100);color:#fff}
selector .drplus-service:hover .drplus-service-title{color:var(--primary-100)}
selector .drplus-service:hover .drplus-service-subtitle{color:#a6a6a6}
selector .drplus-service:hover::after{color:var(--primary-100);transform:translateX(-3px)}
selector .drplus-service:focus-visible{outline:none;border-color:var(--primary-100);box-shadow:0 0 0 3px rgba(2,114,177,.2)}
html[data-theme="dark"] selector .drplus-service{background:transparent;border-color:rgba(255,255,255,.12)}
html[data-theme="dark"] selector .drplus-service-icon{background:rgba(255,255,255,.08)}
@media (max-width:1200px){selector .drplus-services:not(.swiper-wrapper){grid-template-columns:repeat(3,minmax(0,1fr))}}
@media (max-width:782px){
selector .drplus-services:not(.swiper-wrapper){grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
selector .drplus-services:not(.swiper-wrapper) .drplus-service:last-child:nth-child(odd){grid-column:1 / -1}
selector .drplus-service{min-height:0;padding:14px;row-gap:10px;border-radius:16px}
selector .drplus-service::after{font-size:20px}
selector .drplus-service-icon{width:44px;height:44px;padding:11px;border-radius:12px;font-size:1.25rem}
selector .drplus-service-title{font-size:.9375rem}
selector .drplus-service-subtitle{font-size:.6875rem}
}
CSS;
$changed = array();
$walk = function ( &$els ) use ( &$walk, $url, $css, &$changed ) {
	foreach ( $els as &$el ) {
		if ( isset( $el['id'] ) && '510a6dc' === $el['id'] ) {
			$has = false;
			foreach ( $el['settings']['items'] as $it ) {
				if ( isset( $it['title'] ) && 'باشگاه فشار خون' === $it['title'] ) { $has = true; }
			}
			if ( ! $has ) {
				$el['settings']['items'][] = array(
					'_id'      => 'b9c1a2e',
					'title'    => 'باشگاه فشار خون',
					'subtitle' => 'پایش فشار خون در منزل',
					'icon'     => array( 'value' => 'fas fa-heartbeat', 'library' => 'fa-solid' ),
					'link'     => array( 'url' => $url, 'is_external' => '', 'nofollow' => '', 'custom_attributes' => '' ),
				);
				$changed[] = 'item';
			}
			$el['settings']['custom_css'] = $css;
			$changed[] = 'css';
			return;
		}
		if ( ! empty( $el['elements'] ) ) { $walk( $el['elements'] ); }
	}
};
$walk( $data );
update_post_meta( $front, '_elementor_data', wp_slash( wp_json_encode( $data ) ) );
if ( class_exists( '\Elementor\Plugin' ) ) { \Elementor\Plugin::$instance->files_manager->clear_cache(); }
if ( function_exists( 'rocket_clean_domain' ) ) { rocket_clean_domain(); }
do_action( 'litespeed_purge_all' );
wp_cache_flush();
echo wp_json_encode( array( 'ok' => true, 'front' => $front, 'changed' => $changed, 'url' => $url ), JSON_UNESCAPED_UNICODE );
