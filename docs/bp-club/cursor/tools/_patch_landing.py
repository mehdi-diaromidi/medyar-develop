from pathlib import Path

p = Path(r"wp-content/plugins/medyar-health-clubs/public/templates/mhc-landing.php")
t = p.read_text(encoding="utf-8")

# Chips: nudge نوبت further to the physical right, نسخه further to the physical left (RTL).
t2 = t.replace(
    'class="bp-lp-chip" style="top:-18px;inset-inline-start:28px"',
    'class="bp-lp-chip" style="top:-18px;inset-inline-start:-12px"',
    1,
).replace(
    'class="bp-lp-chip" style="bottom:-20px;inset-inline-end:28px"',
    'class="bp-lp-chip" style="bottom:-20px;inset-inline-end:-12px"',
    1,
)

# Remove TOC nav entirely.
old_toc = (
    '<nav class="bp-lp-toc"><b>در این راهنما</b><ol>'
    '<li class="on"><span>۱</span>اندازه‌گیری درست فشار خون در خانه</li>'
    '<li><span>۲</span>کدام فشارسنج مناسب است؟</li>'
    '<li><span>۳</span>بهترین زمان اندازه‌گیری فشار</li>'
    '<li><span>۴</span>چه زمانی باید فوری اقدام کرد؟</li>'
    "</ol></nav>"
)
if old_toc not in t2:
    raise SystemExit("toc not found")
t2 = t2.replace(old_toc, "", 1)

# FAQ: only first item open (like nursing landing).
t2 = t2.replace('<details open>', "<details>", t2.count("<details open>"))
# Re-open first FAQ only.
t2 = t2.replace('<div class="bp-lp-faq"><details>', '<div class="bp-lp-faq"><details open>', 1)

if t2 == t:
    raise SystemExit("no changes applied")
p.write_text(t2, encoding="utf-8")
print("landing php patched")
print("chips", "inset-inline-start:-12px" in t2, "inset-inline-end:-12px" in t2)
print("toc gone", "bp-lp-toc" not in t2)
print("details open count", t2.count("<details open>"))
