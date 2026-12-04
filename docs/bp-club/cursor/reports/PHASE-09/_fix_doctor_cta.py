# -*- coding: utf-8 -*-
from pathlib import Path

p = Path(r"wp-content/plugins/medyar-health-clubs/public/templates/mhc-landing.php")
t = p.read_text(encoding="utf-8")
needle = "پزشک هستم"
idx = t.find(needle)
assert idx > 0, "پزشک هستم not found"
# find last patient_cta href before this text within 500 chars
window_start = max(0, idx - 500)
chunk = t[window_start:idx]
old = 'esc_url( $patient_cta )'
if old in chunk:
    # replace only the last occurrence in that window
    last = chunk.rfind(old)
    abs_pos = window_start + last
    t = t[:abs_pos] + 'esc_url( $doctor_cta )' + t[abs_pos + len(old) :]
    p.write_text(t, encoding="utf-8")
    print("fixed doctor CTA at", abs_pos)
else:
    print("already ok or pattern missing; chunk ends:", chunk[-120:])
