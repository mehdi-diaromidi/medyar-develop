<?php
/**
 * Printable A4 monitoring report.
 *
 * @var array<string,mixed> $course
 * @var array<string,mixed> $report
 * @var array<string,mixed>|null $intake
 * @var array<string,mixed>|null $patient
 * @var int $patient_uid
 * @var string $round
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cid = (int) ( $course['id'] ?? 0 );
$name = trim( (string) get_user_meta( $patient_uid, 'first_name', true ) . ' ' . (string) get_user_meta( $patient_uid, 'last_name', true ) );
if ( '' === $name ) {
	$u = get_userdata( $patient_uid );
	$name = $u ? (string) $u->display_name : 'بیمار';
}
$gender = is_array( $patient ) ? (string) ( $patient['gender'] ?? '' ) : '';
$gender_fa = ( 'female' === $gender ) ? 'زن' : ( ( 'male' === $gender ) ? 'مرد' : '—' );
$birth = is_array( $patient ) ? (string) ( $patient['birth_date'] ?? '' ) : '';
$age = '—';
if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $birth ) ) {
	try {
		$b = new DateTimeImmutable( $birth . ' 00:00:00', new DateTimeZone( 'UTC' ) );
		$age = (string) (int) $b->diff( new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) )->y;
	} catch ( \Throwable $e ) {
		$age = '—';
	}
}
$fa = static function ( $n ) {
	if ( null === $n || '' === $n ) {
		return '—';
	}
	$s = strtr( (string) $n, array( '.' => '٫' ) );
	$map = array( '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹' );
	if ( class_exists( 'MNS_Format', false ) && is_callable( array( 'MNS_Format', 'digits' ) ) ) {
		$s = MNS_Format::digits( $s );
	}
	return strtr( $s, $map );
};
$pair = static function ( $arm ) use ( $fa ) {
	if ( ! is_array( $arm ) || null === ( $arm['sys'] ?? null ) ) {
		return '—';
	}
	return $fa( (int) $arm['sys'] ) . '/' . $fa( (int) $arm['dia'] );
};
$chart = $report['chart'] ?? array();
$doc_row = null;
$did = (int) ( $course['doctor_id'] ?? 0 );
if ( $did > 0 ) {
	global $wpdb;
	$doc_row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . MHC_DB::table( 'doctors' ) . ' WHERE id=%d', $did ), ARRAY_A ); // phpcs:ignore
}
$doc_name = is_array( $doc_row ) ? trim( (string) ( $doc_row['first_name'] ?? '' ) . ' ' . (string) ( $doc_row['last_name'] ?? '' ) ) : 'پزشک';
$round_fa = ( '2' === (string) $round ) ? 'پایش بعد از دارو' : 'پایش اولیه';
$logo_url = '';
$custom_logo_id = (int) get_theme_mod( 'custom_logo' );
if ( $custom_logo_id > 0 ) {
	$logo_url = (string) wp_get_attachment_image_url( $custom_logo_id, 'medium' );
}
if ( '' === $logo_url ) {
	$logo_url = (string) get_site_icon_url( 128 );
}
$club_js = MHC_PLUGIN_URL . 'assets/js/club.js?ver=' . rawurlencode( (string) MHC_VERSION );
$club_css = MHC_PLUGIN_URL . 'assets/css/club.css?ver=' . rawurlencode( (string) MHC_VERSION );
$slots = MHC_Slots::for_course( $cid, $round );
?><!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo esc_html( 'گزارش پایش · ' . $name ); ?></title>
	<link rel="stylesheet" href="<?php echo esc_url( $club_css ); ?>">
	<style>
		body{font-family:Tahoma,Arial,sans-serif;color:#1f2937;margin:0;background:#fff}
		.wrap{max-width:800px;margin:0 auto;padding:24px}
		h1{font-size:1.25rem;margin:0 0 4px;color:#114b5f}
		h2{font-size:1rem;margin:18px 0 10px;color:#114b5f}
		.muted{color:#64748b;font-size:.875rem}
		.grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin:16px 0}
		.tile{border:1px solid #e5e7eb;border-radius:10px;padding:12px}
		.tile b{display:block;font-size:1.1rem;margin-top:4px}
		.bp-intake-sum__tiles{display:grid!important;grid-template-columns:repeat(4,minmax(0,1fr))!important;gap:10px!important;margin:0 0 14px!important}
		.bp-intake-sum__tile{border:1px solid #e5e7eb;border-radius:10px;padding:10px 12px;background:#fafafa}
		.bp-intake-sum__dl > div{display:grid;grid-template-columns:140px 1fr;gap:10px;padding:6px 0;border-bottom:1px solid #e5e7eb}
		/* club.css may collapse tiles under 900px; keep print compact 4-col regardless of viewport */
		body .bp-intake-sum__tiles{grid-template-columns:repeat(4,minmax(0,1fr))!important}
		table{width:100%;border-collapse:collapse;font-size:.8125rem;margin-top:12px}
		th,td{border:1px solid #e5e7eb;padding:8px;text-align:right}
		th{background:#f8fafc}
		.brand{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;border-bottom:2px solid #114b5f;padding-bottom:12px;margin-bottom:16px}
		.brand__mark{display:flex;align-items:center;gap:12px}
		.brand__mark img{height:48px;width:auto;object-fit:contain}
		.bp-legend{display:flex;flex-wrap:wrap;gap:10px 14px;font-size:.75rem;color:#64748b;margin:8px 0 12px}
		.bp-legend i{display:inline-block;width:18px;height:3px;vertical-align:middle;margin-left:6px;background:#d60043}
		.bp-legend .l i{background:#16a34a}
		.bp-legend .ref i{background:#b7791f}
		.bp-legend .dash{border-top:2px dashed currentColor;height:0;background:transparent!important}
		.bp-legend .miss-dot{width:8px;height:8px;border-radius:50%;border:2px solid #c4c4c4;background:#fff}
		@media print{
			body{-webkit-print-color-adjust:exact;print-color-adjust:exact}
			.no-print{display:none!important}
			.wrap{padding:0;max-width:none}
		}
	</style>
</head>
<body>
<div class="wrap" data-mhc-print-report data-mhc-chart="<?php echo esc_attr( wp_json_encode( $chart ) ?: '{}' ); ?>">
	<div class="brand">
		<div class="brand__mark">
			<?php if ( $logo_url ) : ?>
				<img src="<?php echo esc_url( $logo_url ); ?>" alt="مدیار" width="120" height="48">
			<?php endif; ?>
			<div>
				<h1>مدیار · گزارش پایش فشار خون</h1>
				<div class="muted">دورهٔ شمارهٔ <?php echo esc_html( $fa( (int) ( $course['number'] ?? 1 ) ) ); ?> · <?php echo esc_html( $round_fa ); ?></div>
			</div>
		</div>
		<button class="no-print" type="button" onclick="window.print()" style="padding:8px 14px;border-radius:8px;border:1px solid #114b5f;background:#114b5f;color:#fff;cursor:pointer">چاپ / PDF</button>
	</div>
	<p><b><?php echo esc_html( $name ); ?></b> · <?php echo esc_html( $fa( $age ) ); ?> سال · <?php echo esc_html( $gender_fa ); ?></p>
	<p class="muted">پزشک: <?php echo esc_html( $doc_name ); ?></p>

	<h2>پروندهٔ اولیه</h2>
	<?php include MHC_PLUGIN_DIR . 'public/views/doctor/partial-intake-summary.php'; ?>

	<div class="grid">
		<div class="tile"><span class="muted">میانگین صبح</span><b><?php echo esc_html( $fa( (string) ( $report['morning']['summary'] ?? '—' ) ) ); ?></b><span class="muted">راست <?php echo esc_html( $pair( $report['morning']['r'] ?? null ) ); ?> · چپ <?php echo esc_html( $pair( $report['morning']['l'] ?? null ) ); ?></span></div>
		<div class="tile"><span class="muted">میانگین شب</span><b><?php echo esc_html( $fa( (string) ( $report['night']['summary'] ?? '—' ) ) ); ?></b><span class="muted">راست <?php echo esc_html( $pair( $report['night']['r'] ?? null ) ); ?> · چپ <?php echo esc_html( $pair( $report['night']['l'] ?? null ) ); ?></span></div>
		<div class="tile"><span class="muted">بیشترین راست</span><b><?php echo esc_html( $fa( $report['max']['r_sys'] ?? null ) . '/' . $fa( $report['max']['r_dia'] ?? null ) ); ?></b></div>
		<div class="tile"><span class="muted">نوبت بالای ۱۴۰/۹۰</span><b><?php echo esc_html( $fa( (int) ( $report['high_n'] ?? 0 ) ) ); ?></b><span class="muted">جاافتاده: <?php echo esc_html( $fa( (int) ( $report['missed_n'] ?? 0 ) ) ); ?></span></div>
	</div>

	<table>
		<thead>
			<tr>
				<th>میانگین هر نوبت</th>
				<?php foreach ( (array) ( $report['by_idx_table']['cols'] ?? array() ) as $col ) : ?>
					<th><?php echo esc_html( $fa( $col ) ); ?></th>
				<?php endforeach; ?>
			</tr>
		</thead>
		<tbody>
		<?php foreach ( (array) ( $report['by_idx_table']['rows'] ?? array() ) as $rrow ) : ?>
			<tr>
				<td><?php echo esc_html( (string) ( $rrow['label'] ?? '' ) ); ?></td>
				<?php foreach ( (array) ( $rrow['cells'] ?? array() ) as $cell ) : ?>
					<td dir="ltr"><?php echo esc_html( $fa( $cell ) ); ?></td>
				<?php endforeach; ?>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>

	<h2><?php echo esc_html( $round_fa ); ?></h2>
	<div data-mhc-chart-bp></div>
	<div class="bp-legend">
		<span class="r"><i></i><b>دست راست · بالا</b></span>
		<span class="r"><i class="dash"></i><b>دست راست · پایین</b></span>
		<span class="l"><i></i><b>دست چپ · بالا</b></span>
		<span class="l"><i class="dash"></i><b>دست چپ · پایین</b></span>
		<span class="ref"><i class="dash"></i><b>مرز ۱۴۰ / ۹۰</b></span>
		<span class="miss"><i class="miss-dot" aria-hidden="true"></i><b>نوبت ثبت‌نشده</b></span>
	</div>
	<h2>ضربان قلب</h2>
	<div data-mhc-chart-hr></div>

	<table>
		<thead><tr><th>نوبت</th><th>وضعیت</th><th>راست</th><th>چپ</th><th>ضربان</th><th>حالت / علائم</th><th>توضیح</th></tr></thead>
		<tbody>
		<?php foreach ( $slots as $s ) : ?>
			<?php
			$st = (string) ( $s['status'] ?? '' );
			$due = MHC_Slots::utc_to_tehran( (string) ( $s['due_at'] ?? '' ) );
			$hm = $due ? $due->format( 'G:i' ) : '';
			$mix = trim( MHC_Reports::fa_list( $s['states'] ?? array(), 'states' ) . ( ( $s['symptoms'] ?? null ) ? ' / ' . MHC_Reports::fa_list( $s['symptoms'], 'symptoms' ) : '' ) );
			?>
			<tr>
				<td><?php echo esc_html( 'روز ' . $fa( (int) ( $s['day'] ?? 1 ) ) . ' · ' . $fa( $hm ) ); ?></td>
				<td><?php echo esc_html( 'recorded' === $st ? 'ثبت شد' : ( 'missed' === $st ? 'ثبت نشد' : $st ) ); ?></td>
				<td dir="ltr"><?php echo esc_html( 'recorded' === $st ? ( $fa( (int) $s['r_sys'] ) . '/' . $fa( (int) $s['r_dia'] ) ) : '—' ); ?></td>
				<td dir="ltr"><?php echo esc_html( 'recorded' === $st ? ( $fa( (int) $s['l_sys'] ) . '/' . $fa( (int) $s['l_dia'] ) ) : '—' ); ?></td>
				<td dir="ltr"><?php echo esc_html( 'recorded' === $st ? $fa( (int) $s['pulse'] ) : '—' ); ?></td>
				<td><?php echo esc_html( $mix ); ?></td>
				<td><?php echo esc_html( (string) ( $s['note'] ?? '' ) ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
</div>
<script src="<?php echo esc_url( $club_js ); ?>"></script>
<script>
(function(){
	function faDigits(v){
		return String(v==null?'':v).replace(/[0-9]/g, function(d){ return '۰۱۲۳۴۵۶۷۸۹'[d]; });
	}
	function bridgeLines(reads, X, Y, series){
		var out='';
		series.forEach(function(ser){
			var pts=[];
			reads.forEach(function(r,i){ var val=ser.get(r); if(val!=null) pts.push({i:i,x:X(i),y:Y(val)}); });
			for (var j=0;j<pts.length-1;j++){
				var a=pts[j], b=pts[j+1];
				var gap=b.i-a.i>1;
				out+='<line x1="'+a.x.toFixed(1)+'" y1="'+a.y.toFixed(1)+'" x2="'+b.x.toFixed(1)+'" y2="'+b.y.toFixed(1)+'" stroke="'+ser.color+'" stroke-width="'+(gap?'1.6':'2.2')+'"'+(gap?' stroke-opacity=".45" stroke-dasharray="1.5 4"':(ser.dash?' stroke-dasharray="6 5"':''))+' stroke-linecap="round"/>';
			}
			pts.forEach(function(p){ out+='<circle cx="'+p.x.toFixed(1)+'" cy="'+p.y.toFixed(1)+'" r="3.6" fill="#fff" stroke="'+ser.color+'" stroke-width="2"/>'; });
		});
		return out;
	}
	function buildBp(reads,w,h){
		var pl=46,pr=16,pt=14,pb=40,n=Math.max(reads.length,1),lo=60,hi=180;
		function X(i){return pl+(w-pl-pr)*(i+0.5)/n;}
		function Y(v){return pt+(h-pt-pb)*(hi-v)/(hi-lo);}
		var s='<svg class="bp-chart" viewBox="0 0 '+w+' '+h+'" xmlns="http://www.w3.org/2000/svg" font-size="11">';
		for(var v=60;v<=180;v+=20){ s+='<line x1="'+pl+'" x2="'+(w-pr)+'" y1="'+Y(v).toFixed(1)+'" y2="'+Y(v).toFixed(1)+'" stroke="#eeeeee"/>'; s+='<text x="'+(pl-8)+'" y="'+Y(v).toFixed(1)+'" fill="#a6a6a6" text-anchor="end" dominant-baseline="middle">'+faDigits(v)+'</text>'; }
		[140,90].forEach(function(ref){ s+='<line x1="'+pl+'" x2="'+(w-pr)+'" y1="'+Y(ref).toFixed(1)+'" y2="'+Y(ref).toFixed(1)+'" stroke="#b7791f" stroke-dasharray="2 4" stroke-width="1.5"/>'; });
		reads.forEach(function(r,i){
			s+='<text x="'+X(i).toFixed(1)+'" y="'+(h-22)+'" fill="'+(r.missed?'#c4c4c4':'#747474')+'" text-anchor="middle">'+faDigits(r.time||'')+'</text>';
			if(r.missed) s+='<circle cx="'+X(i).toFixed(1)+'" cy="'+(h-pb)+'" r="4.5" fill="#fff" stroke="#c4c4c4" stroke-width="2"/>';
			if((r.idx||0)===0){ s+='<text x="'+X(i).toFixed(1)+'" y="'+(h-4)+'" fill="#383838" font-weight="700" text-anchor="middle">روز '+faDigits(r.day||1)+'</text>'; }
		});
		s+=bridgeLines(reads,X,Y,[
			{get:function(r){return r.r?r.r[0]:null;},color:'#d60043',dash:false},
			{get:function(r){return r.r?r.r[1]:null;},color:'#d60043',dash:true},
			{get:function(r){return r.l?r.l[0]:null;},color:'#16a34a',dash:false},
			{get:function(r){return r.l?r.l[1]:null;},color:'#16a34a',dash:true}
		]);
		return s+'</svg>';
	}
	function buildHr(reads,w,h){
		var pl=46,pr=16,pt=14,pb=40,n=Math.max(reads.length,1),lo=50,hi=110;
		function X(i){return pl+(w-pl-pr)*(i+0.5)/n;}
		function Y(v){return pt+(h-pt-pb)*(hi-v)/(hi-lo);}
		var s='<svg class="bp-chart" viewBox="0 0 '+w+' '+h+'" xmlns="http://www.w3.org/2000/svg" font-size="11">';
		for(var v=50;v<=110;v+=20){ s+='<line x1="'+pl+'" x2="'+(w-pr)+'" y1="'+Y(v).toFixed(1)+'" y2="'+Y(v).toFixed(1)+'" stroke="#eeeeee"/>'; s+='<text x="'+(pl-8)+'" y="'+Y(v).toFixed(1)+'" fill="#a6a6a6" text-anchor="end" dominant-baseline="middle">'+faDigits(v)+'</text>'; }
		reads.forEach(function(r,i){
			s+='<text x="'+X(i).toFixed(1)+'" y="'+(h-22)+'" fill="'+(r.missed?'#c4c4c4':'#747474')+'" text-anchor="middle">'+faDigits(r.time||'')+'</text>';
			if(r.missed) s+='<circle cx="'+X(i).toFixed(1)+'" cy="'+(h-pb)+'" r="4.5" fill="#fff" stroke="#c4c4c4" stroke-width="2"/>';
			if((r.idx||0)===0) s+='<text x="'+X(i).toFixed(1)+'" y="'+(h-4)+'" fill="#383838" font-weight="700" text-anchor="middle">روز '+faDigits(r.day||1)+'</text>';
		});
		s+=bridgeLines(reads,X,Y,[{get:function(r){return r.pulse!=null?r.pulse:null;},color:'#114b5f',dash:false}]);
		return s+'</svg>';
	}
	var root = document.querySelector('[data-mhc-print-report]');
	if (!root) return;
	var data = {};
	try { data = JSON.parse(root.getAttribute('data-mhc-chart') || '{}') || {}; } catch (e) { data = {}; }
	var reads = data.reads || [];
	var bp = root.querySelector('[data-mhc-chart-bp]');
	var hr = root.querySelector('[data-mhc-chart-hr]');
	if (window.MhcChart) {
		window.MhcChart.bp(bp, data);
		window.MhcChart.hr(hr, data);
	} else {
		if (bp) bp.innerHTML = buildBp(reads, 760, 280);
		if (hr) hr.innerHTML = buildHr(reads, 760, 180);
	}
	if (/mhc_autoprint=1/.test(location.search)) setTimeout(function(){ window.print(); }, 500);
})();
</script>
</body>
</html>
