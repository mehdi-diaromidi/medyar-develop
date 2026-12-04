<?php
require __DIR__ . "/wp-load.php";
if ( ! current_user_can( "manage_options" ) ) { wp_die("admin"); }
header("Content-Type: text/plain; charset=utf-8");
$cid=12;
$before=(int)MHC_Payments::wallet_balance(79);
$r=MHC_Earnings::ensure_for_course($cid);
$after=(int)MHC_Payments::wallet_balance(79);
if(is_wp_error($r)) echo "ERR=".$r->get_error_message()."\n";
else echo "OK status=".($r["status"]??"")." amount=".($r["amount"]??"")." ref=".($r["wallet_ref"]??"")."\n";
echo "before=$before after=$after delta=".($after-$before)."\n";
echo "ok\n";
