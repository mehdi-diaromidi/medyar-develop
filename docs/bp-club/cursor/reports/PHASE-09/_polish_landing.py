# -*- coding: utf-8 -*-
from pathlib import Path
import re

p = Path(r"wp-content/plugins/medyar-health-clubs/public/templates/mhc-landing.php")
t = p.read_text(encoding="utf-8")

t2 = re.sub(
    r"\n\$css_rel = 'assets/css/landing\.css';\nwp_enqueue_style\(\n\t'mhc-landing',.*?\n\);\n",
    "\n",
    t,
    count=1,
    flags=re.S,
)
print("enqueue stripped", t != t2)


def fa_int(s: str) -> int:
    return int(s.translate(str.maketrans("۰۱۲۳۴۵۶۷۸۹", "0123456789")))


def repl(m: re.Match) -> str:
    block = m.group(0)
    if "MHC_UI::picture" in block:
        return block
    bm = re.search(r"<b>([a-z0-9\-]+)</b>", block)
    if not bm:
        return block
    name = bm.group(1)
    w, h = 1200, 900
    wh = re.search(r"([۰-۹0-9]+)\s*[×x]\s*([۰-۹0-9]+)", block)
    if wh:
        w, h = fa_int(wh.group(1)), fa_int(wh.group(2))
    return (
        f"<?php $__pic = MHC_UI::picture( '{name}', {w}, {h}, '' ); if ( $__pic ) {{ echo $__pic; }} else {{ ?>"
        + block
        + "<?php } ?>"
    )


t3 = re.sub(r'<div class="bp-illu"[^>]*>.*?</div>', repl, t2, flags=re.S)
print("illu picture wraps", t3.count("MHC_UI::picture"))
p.write_text(t3, encoding="utf-8")
