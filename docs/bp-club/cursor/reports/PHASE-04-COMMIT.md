
# PHASE-04 commit evidence

## Pre-commit cleanup (REVIEW-v2)
- Expired orphan/test courses on develop: **4** (was closed, doctor_id=2 missing), **7** (closed, doctor_id=5), **8** (closed, doctor_id=6) → all `expired`.
- Courses **9** and **10** already `closed`; no open courses left (`open_left=[]`).
- One-shot expire script uploaded as `mhc-p4-expire-v3.php`, run, then deleted from server.
- `club.js` `initCoursePay`: non-JSON responses show «پرداخت انجام نشد، دوباره تلاش کنید.» and clear loading.

## git diff --cached --stat

 docs/bp-club/cursor/reports/PHASE-04-DONE          |   0
 docs/bp-club/cursor/reports/PHASE-04-DONE-v2       |   0
 docs/bp-club/cursor/reports/PHASE-04-REPORT-v2.md  |  63 +++
 docs/bp-club/cursor/reports/PHASE-04-REPORT.md     |  90 +++
 .../cursor/reports/PHASE-04/P-02-link-1440.png     | Bin 0 -> 130051 bytes
 .../reports/PHASE-04/P-02-link-1440.png.url.txt    |   1 +
 docs/bp-club/cursor/reports/PHASE-04/P-03-1440.png | Bin 0 -> 114104 bytes
 docs/bp-club/cursor/reports/PHASE-04/P-03-375.png  | Bin 0 -> 51274 bytes
 .../cursor/reports/PHASE-04/P-03-before-1440.png   | Bin 0 -> 130232 bytes
 .../bp-club/cursor/reports/PHASE-04/P-03b-1440.png | Bin 0 -> 170483 bytes
 .../cursor/reports/PHASE-04/P-03b-1440.png.url.txt |   1 +
 docs/bp-club/cursor/reports/PHASE-04/P-03b-375.png | Bin 0 -> 78773 bytes
 .../cursor/reports/PHASE-04/P-03b-375.png.url.txt  |   1 +
 docs/bp-club/cursor/reports/PHASE-04/P-04-1440.png | Bin 0 -> 152220 bytes
 docs/bp-club/cursor/reports/PHASE-04/P-04-375.png  | Bin 0 -> 59113 bytes
 .../reports/PHASE-04/P-04-after-pay-1440.png       | Bin 0 -> 131449 bytes
 .../reports/PHASE-04/P-04-expire-before-1440.png   | Bin 0 -> 140246 bytes
 .../cursor/reports/PHASE-04/P-04-expired-1440.png  | Bin 0 -> 115276 bytes
 .../bp-club/cursor/reports/PHASE-04/P-04b-1440.png | Bin 0 -> 270906 bytes
 docs/bp-club/cursor/reports/PHASE-04/P-04b-375.png | Bin 0 -> 56963 bytes
 .../reports/PHASE-04/P-04b-after-assign-1440.png   | Bin 0 -> 131508 bytes
 .../reports/PHASE-04/P-04b-assigned-1440.png       | Bin 0 -> 122557 bytes
 .../reports/PHASE-04/P-04b-or-intake-1440.png      | Bin 0 -> 130516 bytes
 .../reports/PHASE-04/P-04b-or-intake-375.png       | Bin 0 -> 63208 bytes
 .../bp-club/cursor/reports/PHASE-04/_acceptance.py | 535 ++++++++++++++++++
 .../cursor/reports/PHASE-04/_acceptance_expire.py  | 225 ++++++++
 .../cursor/reports/PHASE-04/_acceptance_v2.py      | 574 +++++++++++++++++++
 .../reports/PHASE-04/_acceptance_v2_changes.py     | 553 +++++++++++++++++++
 .../reports/PHASE-04/_acceptance_v2_finalbits.py   | 124 +++++
 .../reports/PHASE-04/_acceptance_v2_residual.py    | 378 +++++++++++++
 .../cursor/reports/PHASE-04/_acceptance_v3.py      | 331 +++++++++++
 .../cursor/reports/PHASE-04/_acceptance_v4.py      | 341 ++++++++++++
 .../reports/PHASE-04/_mhc-p4-expire-orphans.php    |  84 +++
 .../cursor/reports/PHASE-04/_mhc-p4-seed.php       | 353 ++++++++++++
 .../cursor/reports/PHASE-04/_probe_pay_rest.py     |  78 +++
 .../cursor/reports/PHASE-04/_probe_pay_rest2.py    |  84 +++
 .../cursor/reports/PHASE-04/_probe_register.py     | 104 ++++
 .../cursor/reports/PHASE-04/_probe_state.py        |  88 +++
 .../cursor/reports/PHASE-04/_probe_state2.py       |  53 ++
 .../cursor/reports/PHASE-04/_reset_clock.py        |  58 ++
 .../cursor/reports/PHASE-04/_reset_clock_v2.py     |  38 ++
 .../bp-club/cursor/reports/PHASE-04/_run_expire.py |  31 ++
 .../cursor/reports/PHASE-04/_run_expire_v3.py      |  31 ++
 .../cursor/reports/PHASE-04/admin-assign-1440.png  | Bin 0 -> 225960 bytes
 .../reports/PHASE-04/admin-assign-queue-1440.png   | Bin 0 -> 228686 bytes
 .../cursor/reports/PHASE-04/admin-courses-1440.png | Bin 0 -> 224204 bytes
 .../PHASE-04/admin-courses-expired-1440.png        | Bin 0 -> 226605 bytes
 .../reports/PHASE-04/admin-settings-1440.png       | Bin 0 -> 229272 bytes
 .../cursor/reports/PHASE-04/admin-sms-1440.png     | Bin 0 -> 229182 bytes
 .../cursor/reports/PHASE-04/clock-plus7-1440.png   | Bin 0 -> 232169 bytes
 .../cursor/reports/PHASE-04/clock-reset-1440.png   | Bin 0 -> 230288 bytes
 .../cursor/reports/PHASE-04/doctor-shell-1440.png  | Bin 0 -> 141135 bytes
 .../reports/PHASE-04/doctor-shell-1440.png.url.txt |   1 +
 .../reports/PHASE-04/e2e-evidence-expire.json      |  36 ++
 .../PHASE-04/e2e-evidence-v2-finalbits.json        |  28 +
 .../reports/PHASE-04/e2e-evidence-v2-residual.json | 609 +++++++++++++++++++++
 .../cursor/reports/PHASE-04/e2e-evidence-v2.json   |  74 +++
 .../reports/PHASE-04/e2e-evidence-v2fix.json       | 408 ++++++++++++++
 .../cursor/reports/PHASE-04/e2e-evidence-v3.json   |  24 +
 .../cursor/reports/PHASE-04/e2e-evidence-v4.json   |  84 +++
 .../cursor/reports/PHASE-04/e2e-evidence.json      |  78 +++
 docs/bp-club/cursor/reports/PHASE-04/home-1440.png | Bin 0 -> 293125 bytes
 .../cursor/reports/PHASE-04/home-1440.png.url.txt  |   1 +
 .../cursor/reports/PHASE-04/patient-shell-1440.png | Bin 0 -> 128026 bytes
 .../PHASE-04/patient-shell-1440.png.url.txt        |   1 +
 .../cursor/reports/PHASE-04/sms-log-tail.json      | 386 +++++++++++++
 .../cursor/reports/PHASE-04/v2-P-02-1440.png       | Bin 0 -> 127812 bytes
 .../reports/PHASE-04/v2-P-02-1440.png.url.txt      |   1 +
 .../cursor/reports/PHASE-04/v2-P-03b-1440.png      | Bin 0 -> 170514 bytes
 .../reports/PHASE-04/v2-P-03b-1440.png.url.txt     |   1 +
 .../cursor/reports/PHASE-04/v2-P-03b-375.png       | Bin 0 -> 78773 bytes
 .../reports/PHASE-04/v2-P-03b-375.png.url.txt      |   1 +
 .../cursor/reports/PHASE-04/v2-P-04-1440.png       | Bin 0 -> 127939 bytes
 .../cursor/reports/PHASE-04/v2-P-04-375.png        | Bin 0 -> 61167 bytes
 .../cursor/reports/PHASE-04/v2-P-04-after-1440.png | Bin 0 -> 127357 bytes
 .../cursor/reports/PHASE-04/v2-P-04b-375.png       | Bin 0 -> 61175 bytes
 .../reports/PHASE-04/v2-admin-assign-1440.png      | Bin 0 -> 225223 bytes
 .../PHASE-04/v2-admin-assign-queue-1440.png        | Bin 0 -> 225446 bytes
 .../reports/PHASE-04/v2-admin-courses-1440.png     | Bin 0 -> 224204 bytes
 .../reports/PHASE-04/v2-admin-settings-1440.png    | Bin 0 -> 225495 bytes
 .../cursor/reports/PHASE-04/v2-admin-sms-1440.png  | Bin 0 -> 226218 bytes
 .../reports/PHASE-04/v2-after-assign-1440.png      | Bin 0 -> 128008 bytes
 .../reports/PHASE-04/v2-clock-final-1440.png       | Bin 0 -> 170418 bytes
 .../reports/PHASE-04/v2fix-P-01-redirect-1440.png  | Bin 0 -> 100274 bytes
 .../cursor/reports/PHASE-04/v2fix-P-03-1440.png    | Bin 0 -> 114104 bytes
 .../cursor/reports/PHASE-04/v2fix-P-03-375.png     | Bin 0 -> 51274 bytes
 .../cursor/reports/PHASE-04/v2fix-P-03b-1440.png   | Bin 0 -> 170483 bytes
 .../cursor/reports/PHASE-04/v2fix-P-03b-375.png    | Bin 0 -> 78773 bytes
 .../cursor/reports/PHASE-04/v2fix-P-04-1440.png    | Bin 0 -> 152220 bytes
 .../reports/PHASE-04/v2fix-P-04-375-paybar.png     | Bin 0 -> 59113 bytes
 .../cursor/reports/PHASE-04/v2fix-P-04-375.png     | Bin 0 -> 60071 bytes
 .../cursor/reports/PHASE-04/v2fix-P-04b-375.png    | Bin 0 -> 51274 bytes
 .../reports/PHASE-04/v2fix-P-04b-awaiting-1440.png | Bin 0 -> 114102 bytes
 .../PHASE-04/v2fix-admin-course-no-close-1440.png  | Bin 0 -> 224700 bytes
 .../PHASE-04/v2fix-admin-course-timeline-1440.png  | Bin 0 -> 225156 bytes
 .../reports/PHASE-04/v2fix-auto-city-1440.png      | Bin 0 -> 114067 bytes
 .../reports/PHASE-04/v2fix-auto-province-1440.png  | Bin 0 -> 114186 bytes
 .../reports/PHASE-04/v2fix-ownership-1440.png      | Bin 0 -> 114309 bytes
 .../reports/PHASE-04/v2fix-sms-mns-sms-1440.png    | Bin 0 -> 225207 bytes
 .../PHASE-04/v2fix-wallet-full-after-1440.png      | Bin 0 -> 157406 bytes
 .../PHASE-04/v2fix-wallet-full-before-1440.png     | Bin 0 -> 152184 bytes
 .../reports/PHASE-04/v2fix-wallet-split-1440.png   | Bin 0 -> 156295 bytes
 .../reports/PHASE-04/v2r-P-01-chooser-1440.png     | Bin 0 -> 99991 bytes
 .../PHASE-04/v2r-P-01-patient-dest-1440.png        | Bin 0 -> 99987 bytes
 .../cursor/reports/PHASE-04/v2r-P-04b-1440.png     | Bin 0 -> 270906 bytes
 .../cursor/reports/PHASE-04/v2r-P-04b-375.png      | Bin 0 -> 56963 bytes
 .../cursor/reports/PHASE-04/v2r-auto-city-1440.png | Bin 0 -> 276422 bytes
 .../reports/PHASE-04/v2r-auto-province-1440.png    | Bin 0 -> 273313 bytes
 .../cursor/reports/PHASE-04/v2r-ownership-1440.png | Bin 0 -> 96547 bytes
 .../reports/PHASE-04/v2r-pay-failed-1440.png       | Bin 0 -> 147739 bytes
 .../cursor/reports/PHASE-04/v2r-pending-1440.png   | Bin 0 -> 152114 bytes
 .../PHASE-04/v2r-wallet-full-after-1440.png        | Bin 0 -> 119012 bytes
 .../PHASE-04/v2r-wallet-full-before-1440.png       | Bin 0 -> 151841 bytes
 .../reports/PHASE-04/v2r-wallet-split-btn-1440.png | Bin 0 -> 157681 bytes
 .../cursor/reports/PHASE-04/v2r-zarinpal-1440.png  | Bin 0 -> 27923 bytes
 .../cursor/reports/PHASE-04/v3-P-03b-1440.png      | Bin 0 -> 171414 bytes
 .../cursor/reports/PHASE-04/v3-P-03b-375.png       | Bin 0 -> 76162 bytes
 .../cursor/reports/PHASE-04/v3-P-04-1440.png       | Bin 0 -> 122560 bytes
 .../cursor/reports/PHASE-04/v3-P-04-375.png        | Bin 0 -> 55235 bytes
 .../reports/PHASE-04/v3-P-04-after-pay-1440.png    | Bin 0 -> 122564 bytes
 .../reports/PHASE-04/v3-P-04-reopen-1440.png       | Bin 0 -> 141858 bytes
 .../cursor/reports/PHASE-04/v3-P-04b-375.png       | Bin 0 -> 55235 bytes
 .../PHASE-04/v3-admin-course-detail-1440.png       | Bin 0 -> 225521 bytes
 .../reports/PHASE-04/v3-admin-courses-1440.png     | Bin 0 -> 224308 bytes
 .../reports/PHASE-04/v3-admin-expired-1440.png     | Bin 0 -> 226266 bytes
 .../cursor/reports/PHASE-04/v3-admin-sms-1440.png  | Bin 0 -> 226533 bytes
 .../reports/PHASE-04/v3-clock-plus7-1440.png       | Bin 0 -> 138190 bytes
 .../reports/PHASE-04/v3-course-expired-1440.png    | Bin 0 -> 143070 bytes
 .../reports/PHASE-04/v3-doctor-dash-1440.png       | Bin 0 -> 141136 bytes
 .../PHASE-04/v3-doctor-dash-1440.png.url.txt       |   1 +
 .../cursor/reports/PHASE-04/v3-home-1440.png       | Bin 0 -> 289814 bytes
 .../reports/PHASE-04/v3-home-1440.png.url.txt      |   1 +
 .../cursor/reports/PHASE-04/v4-P-03b-1440.png      | Bin 0 -> 170480 bytes
 .../cursor/reports/PHASE-04/v4-P-03b-375.png       | Bin 0 -> 78773 bytes
 .../reports/PHASE-04/v4-P-04-nolink-1440.png       | Bin 0 -> 140899 bytes
 .../reports/PHASE-04/v4-P-04-pending-1440.png      | Bin 0 -> 141724 bytes
 .../reports/PHASE-04/v4-P-04-pending-375.png       | Bin 0 -> 58717 bytes
 .../cursor/reports/PHASE-04/v4-P-04b-1440.png      | Bin 0 -> 129852 bytes
 .../cursor/reports/PHASE-04/v4-P-04b-375.png       | Bin 0 -> 55897 bytes
 .../reports/PHASE-04/v4-admin-assign-1440.png      | Bin 0 -> 225960 bytes
 .../reports/PHASE-04/v4-admin-expired-1440.png     | Bin 0 -> 226051 bytes
 .../reports/PHASE-04/v4-after-assign-1440.png      | Bin 0 -> 122557 bytes
 .../reports/PHASE-04/v4-clock-plus7-1440.png       | Bin 0 -> 138190 bytes
 .../reports/PHASE-04/v4-course-expired-1440.png    | Bin 0 -> 143974 bytes
 .../cursor/reports/PHASE-04/v4-sms-final-1440.png  | Bin 0 -> 226824 bytes
 .../reports/PHASE-04/v5-admin-expired-1440.png     | Bin 0 -> 226579 bytes
 .../reports/PHASE-04/v5-clock-plus7-1440.png       | Bin 0 -> 297984 bytes
 .../reports/PHASE-04/v5-clock-reset-1440.png       | Bin 0 -> 260172 bytes
 .../reports/PHASE-04/v5-course-after-tick-1440.png | Bin 0 -> 115276 bytes
 .../cursor/reports/PHASE-04/v5-pending-1440.png    | Bin 0 -> 140246 bytes
 .../cursor/reports/PHASE-04/wp-admin-1440.png      | Bin 0 -> 224585 bytes
 .../reports/PHASE-04/wp-admin-1440.png.url.txt     |   1 +
 docs/bp-club/cursor/reviews/PHASE-04-REVIEW-v2.md  |  16 +
 docs/bp-club/cursor/reviews/PHASE-04-REVIEW.md     |  34 ++
 .../admin/class-mhc-admin-assign.php               |  78 +++
 .../admin/class-mhc-admin-courses.php              | 234 ++++++++
 .../admin/class-mhc-admin-menu.php                 |  23 +
 .../admin/class-mhc-admin-settings.php             |  32 +-
 .../medyar-health-clubs/assets/css/club.css        |  51 +-
 .../plugins/medyar-health-clubs/assets/js/club.js  | 195 +++++++
 .../includes/class-mhc-autoloader.php              |   9 +
 .../includes/class-mhc-plugin.php                  |   5 +
 .../includes/rest/class-mhc-rest-payments.php      | 165 ++++++
 .../includes/rest/class-mhc-rest.php               |   1 +
 .../includes/services/class-mhc-assignment.php     | 252 +++++++++
 .../includes/services/class-mhc-cron.php           | 159 ++++++
 .../includes/services/class-mhc-patients.php       | 472 ++++++++++++++++
 .../includes/services/class-mhc-payments.php       | 504 +++++++++++++++++
 .../includes/services/class-mhc-rules.php          |  85 +++
 .../includes/services/class-mhc-settings.php       |  18 +
 .../medyar-health-clubs/medyar-health-clubs.php    |   4 +-
 .../medyar-health-clubs/public/class-mhc-pages.php |  12 +
 .../public/class-mhc-patient-signup.php            | 124 +++++
 .../medyar-health-clubs/public/class-mhc-ui.php    |  23 +-
 .../public/templates/mhc-club.php                  |  18 +
 .../public/templates/mhc-doctor-rules.php          |  66 ++-
 .../public/templates/mhc-rules.php                 |  77 ++-
 .../public/views/patient/page-course.php           | 276 +++++++++-
 .../public/views/patient/page-signup.php           | 261 ++++++++-
 179 files changed, 9110 insertions(+), 39 deletions(-)
