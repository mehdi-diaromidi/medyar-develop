# گزارش فاز ۰۶ — بررسی پزشک، گزارش، PDF و تصمیم
وضعیت: آمادهٔ بازبینی  
تاریخ و ساعت: ۲۰۲۶-۱۲-۰۴ ~۰۷:۲۰ Asia/Tehran  
نسخهٔ افزونه: `0.1.12`

## ۱. چه ساختم
- **D-04** `page-patients.php` + `MHC_Doctor_Patients` (چیپ فیلتر+تعداد، جست‌وجو، جدول، صفحه‌بندی، CTA بررسی/مشاهده)
- **D-05** `page-course.php` پزشک: پرونده فقط‌خواندنی، کاشی میانگین‌ها، جدول میانگین نوبت، نمودار `MhcChart`، جدول نوبت‌ها، کارت تصمیم / «گزارش را دیدم»
- **`MHC_Reports`:** میانگین صبح=اولین نوبت هر روز، شب=آخرین؛ بدون missed؛ شمارش بالای ۱۴۰/۹۰
- **`MHC_Doctor_Decisions`:** `rx→prescribed`، `repeat→repeat_pending`، `in_person→awaiting_result` + SMS `patient_decision_ready`؛ seen برای `review_after`؛ کران auto بعد از `review_after_auto_days`
- **چاپ** `?mhc_print=report&course=` (`MHC_Print` + `views/print/report.php`) A4 + چاپ مرورگر
- REST: `POST /doctor/courses/{id}/decision` و `/seen`

## ۲. فایل‌ها (اصلی)
| فایل | جدید/تغییر |
|---|---|
| `includes/services/class-mhc-reports.php` | جدید |
| `includes/services/class-mhc-doctor-patients.php` | جدید |
| `includes/services/class-mhc-doctor-decisions.php` | جدید |
| `includes/services/class-mhc-print.php` | جدید |
| `public/views/doctor/page-patients.php` | جدید |
| `public/views/doctor/page-course.php` | جدید |
| `public/views/print/report.php` | جدید |
| `includes/rest/class-mhc-rest-doctor.php` | تغییر |
| `assets/js/club.js` / `club.css` | تغییر |
| `public/class-mhc-pages.php` | slug `course` پزشک |
| `includes/services/class-mhc-cron.php` | auto seen |

## ۳. پذیرش بریف
| بند | وضعیت | شاهد |
|---|---|---|
| D-04 ۱۴۴۰/۳۷۵ | ✅ | `PHASE-06/D-04-1440.png` / `D-04-375.png` — ۶ ردیف، چیپ‌ها، ۱× «بررسی و نسخه» |
| D-05 ۱۴۴۰/۳۷۵ | ✅ | `D-05-1440.png` / `D-05-375.png` — میانگین‌ها، نمودار، تصمیم |
| اثبات دستی میانگین | ✅ | ورودی seed: صبح‌ها (۱۴۰/۹۰)+(۱۴۲/۹۱) و چپ… ⇒ **صبح ۱۴۰/۸۹.۵**؛ شب **۱۲۸/۸۲.۸**؛ جاافتاده ۲؛ بالای ۱۴۰/۹۰ = ۳ — `_accept2.json` / seed text |
| PDF/چاپ | ✅ | `print-report-1440.png` |
| دسترسی | ✅ | پنل بیمار بدون کارت تصمیم؛ دوره ناموجود ⇒ «دوره پیدا نشد.»؛ REST id نامعتبر روی لبه WAF HTML (مثل فاز۵) |

## ۴. تست‌ها
- **lint:** `php -l` روی همهٔ فایل‌های جدید/تغییر ⇒ بدون خطا **[تأییدشده]**
- **دیپلوی:** FTP develop (IP از ۸.۸.۸.۸) — فایل‌های بالا + `0.1.12`
- **سلامت:** پنل پزشک/بیمار و چاپ باز شدند
- **تصمیم:** قبلاً `repeat` ⇒ `repeat_pending` با REST ۲۰۰ (`_accept.json`)
- **sms_mode=log_only** در seed تأیید شد
- seed یک‌بار مصرف بعد از تست حذف شد

## ۵. اثبات میانگین (دستی)
نوبت‌های صبح (idx اول هر روز، فقط recorded):  
روز۱ راست ۱۴۰/۹۰ چپ ۱۳۸/۸۸ · روز۲ راست ۱۴۲/۹۱ چپ ۱۴۰/۸۹  
⇒ راست (۱۴۱ / ۹۰.۵) · چپ (۱۳۹ / ۸۸.۵) · خلاصه **(۱۴۰ / ۸۹.۵)** — مطابق UI/چاپ.

## ۶. ریسک / فاز بعد
- D-06 نوشتن نسخه هنوز فاز ۷ است؛ بعد از `rx` ریدایرکت با `mhc_next=rx` روی همان course.
- UI داشبورد پزشک هنوز آمار صفر قدیمی دارد (فاز جدا در صورت نیاز).
