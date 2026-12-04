# -*- coding: utf-8 -*-
from pathlib import Path
import json
import re

body = Path(r"docs/bp-club/cursor/reports/PHASE-09/_landing_body.html").read_text(encoding="utf-8")
faqs = json.loads(Path(r"docs/bp-club/cursor/reports/PHASE-09/_faqs.json").read_text(encoding="utf-8"))

body = re.sub(r'<div class="mk-site__in">.*?</div>', "", body, count=1, flags=re.S)
body = body.replace('href="#"', 'href="__MHC_CTA__"')

parts = body.split("__MHC_CTA__")
out = parts[0]
for part in parts[1:]:
    window = part[:500]
    if "پزشک هستم" in window or "عضویت پزشک" in window or "پزشک در باشگاه" in window:
        out += '<?php echo esc_url( $doctor_cta ); ?>' + part
    else:
        out += '<?php echo esc_url( $patient_cta ); ?>' + part

out = out.replace(
    "پایش فشار خون در منزل، با نظارت پزشک متخصص، <em>با نظارت پزشک متخصص</em>",
    "پایش فشار خون در منزل، با نظارت پزشک متخصص",
)

faq_entities = [
    {
        "@type": "Question",
        "name": q,
        "acceptedAnswer": {"@type": "Answer", "text": a},
    }
    for q, a in faqs
]
ld_faq = {
    "@context": "https://schema.org",
    "@type": "FAQPage",
    "mainEntity": faq_entities,
}
ld_med = {
    "@context": "https://schema.org",
    "@type": "MedicalWebPage",
    "name": "پایش فشار خون در منزل با نظارت پزشک متخصص | باشگاه فشار خون مدیار",
    "description": "فشار خون خود را دو روز در خانه ثبت کنید؛ متخصص قلب و عروق گزارش و نمودار شما را بررسی می‌کند، نسخهٔ آنلاین می‌نویسد و اثر دارو را پیگیری می‌کنیم.",
    "inLanguage": "fa-IR",
    "about": {"@type": "MedicalCondition", "name": "فشار خون بالا"},
    "url": "__LANDING_URL__",
}

header = """<?php
/**
 * L-01 Blood pressure club landing.
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$patient_cta = MHC_Pages::panel_url( 'patient', 'signup' );
$doctor_cta  = MHC_Pages::panel_url( 'doctor', 'signup' );
$landing_url = MHC_Pages::landing_url();
$seo_title   = 'پایش فشار خون در منزل با نظارت پزشک متخصص | باشگاه فشار خون مدیار';
$seo_desc    = 'فشار خون خود را دو روز در خانه ثبت کنید؛ متخصص قلب و عروق گزارش و نمودار شما را بررسی می‌کند، نسخهٔ آنلاین می‌نویسد و اثر دارو را پیگیری می‌کنیم.';

add_filter(
	'pre_get_document_title',
	static function () use ( $seo_title ) {
		return $seo_title;
	},
	20
);
add_action(
	'wp_head',
	static function () use ( $seo_desc ) {
		echo '<meta name="description" content="' . esc_attr( $seo_desc ) . '" />' . "\\n";
	},
	1
);
add_filter(
	'rank_math/frontend/title',
	static function () use ( $seo_title ) {
		return $seo_title;
	}
);
add_filter(
	'rank_math/frontend/description',
	static function () use ( $seo_desc ) {
		return $seo_desc;
	}
);

MHC_Assets::enqueue_public( true );

$ld_faq = %s;
$ld_med = %s;
$ld_med = str_replace( '__LANDING_URL__', esc_url_raw( $landing_url ), $ld_med );

get_header();
?>
<script type="application/ld+json"><?php echo $ld_faq; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></script>
<script type="application/ld+json"><?php echo $ld_med; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></script>
<div class="bp-public bp-lp-wrap" dir="rtl">
""" % (
    json.dumps(json.dumps(ld_faq, ensure_ascii=False), ensure_ascii=False),
    json.dumps(json.dumps(ld_med, ensure_ascii=False), ensure_ascii=False),
)

footer = """
</div>
<?php
get_footer();
"""

path = Path(r"wp-content/plugins/medyar-health-clubs/public/templates/mhc-landing.php")
path.write_text(header + out + footer, encoding="utf-8")
print("wrote", path.stat().st_size)
