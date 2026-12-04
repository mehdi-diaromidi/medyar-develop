# PHASE-07-REPORT — نسخه، P-08/P-09، پایش بعد از دارو

## خلاصه
D-06 نوشتن نسخه → `prescribed` + SMS (`log_only`)، P-08/P-09، چاپ `mhc_print=rx`، شروع پایش round=2 با الگوی ۴-۳-۲-۱ (۱۰ نوبت)، تیک «داروی فشارم را امروز خورده‌ام»، cron پایان round2 → `review_after` و یادآوری phase2 پیاده‌سازی شد. نسخهٔ افزونه: `0.1.16`.

## ساخته‌شده
| بخش | مسیر |
|---|---|
| مدل نسخه | `includes/services/class-mhc-prescriptions.php` |
| D-06 UI | `public/views/doctor/page-rx.php` |
| REST ثبت | `POST /mhc/v1/doctor/courses/{id}/write-rx` |
| P-08/awaiting | `public/views/patient/page-course.php` |
| P-09 | `public/views/patient/page-rx.php` + `partials/partial-rx-sheet.php` |
| چاپ | `?mhc_print=rx` → `public/views/print/rx.php` |
| round2/repeat | `MHC_Slots::start_phase2` / `start_repeat` |
| cron | پایان round=2 → `review_after` + `doctor_report_phase2`؛ `phase2_reminders` |
| JS/CSS | `assets/js/club.js`, `assets/css/club.css` |

## نکات فنی
- مسیر REST ابتدا `…/prescription` و `…/rx` روی CDN/WAF خطای HTML ۴۰۰ می‌داد؛ مسیر نهایی `…/write-rx` سالم است.
- شمارهٔ نسخه: `MDY-<سال شمسی>-#####` (نمونه: `MDY-1405-00001`).
- تاریخ اعتبار جلالی `YYYY/MM/DD` با `MNS_Format::j2g`.
- نسخه بعد از ثبت immutable (صفحهٔ D-06 فرم ندارد).

## پذیرش (develop + CDP :9533)
| مورد | نتیجه |
|---|---|
| D-06 فرم/افزودن دارو/پیش‌نمایش ۱۴۴۰+۳۷۵ | OK — `D-06-*.png` |
| ثبت نسخه → P-08 badge/مشاهده/شروع | OK — `P-08-*.png`, `P-08-ready-1440.png` |
| P-09 شماره/۲ دارو/کد ۴۸۲۷۳/PDF | OK — `P-09-*.png` |
| چاپ rx | OK — `print-rx-1440.png` |
| start-phase2 → ۱۰ نوبت الگوی `{1:[0,1,2,3],2:[0,2,3],3:[0,3],4:[0]}` | OK — `_r2_dump.txt` `pattern_ok=1` |
| مانیتور «پایش بعد از دارو · روز ۱ از ۴» + تیک دارو | OK — `P-07-r2-*.png`, `P-07-r2-open-1440.png` |
| sms_mode=log_only | OK (تنظیمات) |

شواهد: `docs/bp-club/cursor/reports/PHASE-07/`  
اسکریپت‌ها: `_accept.py`, `_e2e_phase2.py`, `mhc-p7-seed.php` (روی ریشهٔ WP؛ بعداً حذف شود).

## خارج از تصمیم صاحب پروژه
پرداخت واقعی / SMS زنده / main / حذف داده — انجام نشد.

## دیپلوی
FTP develop با resolve DNS از ۸.۸.۸.۸ → `185.164.72.158`.
