<?php
define( 'ABSPATH', __DIR__ );
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
require dirname( __DIR__, 4 ) . '/wp-content/plugins/medyar-nursing-services/public/views/partials/icons.php';
$names = array( 'home','plus','list','users','invoice','calendar','star','heart','grid','user','user-check','wallet','clock','logout','external','chevron','chevron-down','check','check-circle','x','x-circle','alert','info','phone','copy','lock','upload','file','trash','edit','activity','pill','flag','shield','search','more','timer','repeat','download','card','user-plus','file-text','doc-list','cap','orders','report','earnings','schedule','calendar-check','survey','id-card','license','building','briefcase','login','medkit','sliders','map-pin' );
$out = array();
foreach ( $names as $n ) { $out[ $n ] = mns_icon( $n ); }
echo json_encode( $out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
