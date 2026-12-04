# گزارش فاز ۰۵ — پرونده، زمان شروع، پایش و نمودار
وضعیت: آمادهٔ بازبینی  
تاریخ و ساعت: ۲۰۲۶-۱۲-۰۴ ~۰۵:۵۰ Asia/Tehran  
نسخهٔ افزونه: `0.1.8`

## ۱. چه ساختم
- **P-05** پروندهٔ اولیه یک‌برگه (۶ بخش، داروهای پویا، BMI/سن زنده، ذخیرهٔ صریح) ⇒ `scheduling`
- **P-06** انتخاب شروع + کارت برنامهٔ زنده ⇒ ۸ نوبت `mhc_slots` round=1 ⇒ `monitoring`
- **P-07** کارت ثبت در پنجره، اعتبارسنجی کنار فیلد (کلاینت+سرور)، REST record، نمودار `MhcChart` در `club.js`، جدول نوبت‌ها با «ثبت نشد»
- **`mhc_tick`:** open + یادآوری یک‌باره + missed + پایان پایش ⇒ `review` + SMS بیمار/پزشک
- **P-12** داشبورد بیمار با دادهٔ واقعی دوره/نوبت/پزشک
- فیکس ثبت: `UPDATE … WHERE status IN ('waiting','open')` تا race با tick رد نشود

## ۲. فایل‌ها (اصلی)
| فایل | جدید/تغییر | توضیح |
|---|---|---|
| `includes/services/class-mhc-intakes.php` | جدید | ذخیره/خواندن پرونده |
| `includes/services/class-mhc-slots.php` | جدید | preview/start/record/tick/chart |
| `includes/rest/class-mhc-rest-course.php` | جدید | REST intake/schedule/record |
| `public/views/patient/partial-intake.php` | جدید | P-05 |
| `public/views/patient/partial-schedule.php` | جدید | P-06 |
| `public/views/patient/partial-monitor.php` | جدید | P-07 |
| `public/views/patient/partial-track.php` | جدید | نوار ۷مرحله‌ای |
| `public/views/patient/page-dashboard.php` | تغییر | P-12 واقعی |
| `public/views/patient/page-course.php` | تغییر | شاخه‌های intake/scheduling/monitoring/review |
| `assets/js/club.js` | تغییر | MhcChart + intake/schedule/monitor + اعتبارسنجی BP |
| `assets/css/club.css` | تغییر | استایل پایش/نمودار |
| `includes/services/class-mhc-cron.php` | تغییر | `MHC_Slots::tick` |
| `medyar-health-clubs.php` | تغییر | نسخه ۰.۱.۸ |

## ۳. پذیرش بریف
| بند | وضعیت | شاهد |
|---|---|---|
| P-05 عیناً نزدیک PNG (۱۴۴۰/۳۷۵) | ✅ | `PHASE-05/P-05-1440.png` / `P-05-375.png` |
| P-06 برنامه + شروع | ✅ | `P-06-1440.png` / `P-06-375.png` |
| P-07 پایش + نمودار | ✅ | `P-07-1440.png` / `P-07-375.png` + `p07-chart-bridge-1440.png` |
| P-12 داشبورد واقعی | ✅ | `P-12-1440.png` / `P-12-375.png` — badge «آماده بررسی پزشک» |
| شبیه‌سازی ۲روزه: ۶ ثبت + ۲ جاافتاده ⇒ review | ✅ | `_p5_quick6.json` — `DONE recorded 6`؛ missed=2؛ final wait «پایش تمام شد…» |
| نمودار با پل/نوبت ازدست‌رفته | ✅ | `p07-chart-bridge-1440.png` + reads با `status:missed` |
| اعتبارسنجی فیلد (بالا≤پایین / خارج محدوده) | ✅ | `p07-validate-final-1440.png` + JSON validate fields |
| SMS یادآوری + پایان در لاگ | ✅ | `sms-log-final-1440.png` + متن‌ها پایین |

## ۴. تست‌ها
- **lint:** `php -l` روی intakes/slots/rest-course/partials/dashboard/plugin ⇒ بدون خطا **[تأییدشده]**
- **دیپلوی:** FTP به develop (resolve از ۸.۸.۸.۸ → ۱۸۵.۱۶۴.۷۲.۱۵۸) — حداقل `medyar-health-clubs.php`، `club.js`، `class-mhc-slots.php` و بقیهٔ فایل‌های فاز در طول پیاده‌سازی
- **سلامت:** home / wp-admin / پنل بیمار باشگاه باز شدند (اسکرین‌های پذیرش)
- **صفحه‌ها:**

| کد | ۱۴۴۰ | ۳۷۵ | تفاوت با طرح | اصلاح؟ |
|---|---|---|---|---|
| P-05 | ✅ | ✅ | نزدیک mockup | — |
| P-06 | ✅ | ✅ | کارت برنامه زنده | — |
| P-07 | ✅ | ✅ | نمودار SVG + جدول | — |
| P-12 | ✅ | ✅ | دادهٔ واقعی دوره ۱۲ | — |

- **سناریوها:**

| سناریو | نتیجه | شاهد |
|---|---|---|
| intake → scheduling → monitoring | ✅ دوره ۱۲ | `_intake_sched.json` |
| ۶ ثبت + ۲ miss → review | ✅ | `_p5_quick6.json` / `p07-review-done-*.png` |
| اعتبارسنجی کلاینت | ✅ پیام کنار `r_sys`/`l_sys` | `p07-validate-final-1440.png` |
| REST record در پنجره | ✅ HTTP 200 `ok:true` | `rec_0`…`rec_7` در JSON |
| مالکیت/وضعیت پایش | ✅ فقط مالک در REST | کد `owned_course` |

- **امنیت:** REST intake/schedule/record با nonce + مالک دوره **[تأییدشده از کد]**
- **پیامک‌ها (`sms_mode=log_only`):** متن کامل از لاگ ادمین:
  - **patient_slot_reminder:** «علی عزیز، زمان ثبت فشار خون این نوبت رسیده است.» + URL دوره
  - **patient_monitoring_closed:** «علی عزیز، پنجرهٔ پایش بسته شد و گزارش برای پزشک ارسال شد.» + URL دوره
  - **doctor_report_ready:** «پزشک گرامی، گزارش پایش اولیه فشار خون یکی از بیماران معرفی‌شده توسط شما آماده بررسی است. برای مشاهده گزارش وارد پنل پزشکان مدیار شوید.» (بدون نام بیمار)
- **رگرسیون:** داشبورد بیمار و دورهٔ قبلی در P-12 دیده شد
- **ساعت آزمایشی:** پس از تست reset شد **[تأییدشده در اسکریپت]**
- **seed موقت:** `mhc-p5-reslot*.php` از ریشهٔ develop حذف شد **[تأییدشده]**

## ۵. آنچه انجام نشد یا ضعیف ماند
- متن SMS پایان با کپی UI («پایش تمام شد…») یکی نیست؛ کاتالوگ SMS همان متن تنظیمات است (بالا). اگر کارفرما عین جملهٔ UI را می‌خواهد باید در تنظیمات SMS عوض شود.
- مقایسهٔ پیکسلی با PNG طرح برای هر حالت میانی جداگانه انجام نشد؛ تفاوت عمدی گزارش‌نشده جز موارد بالا.

## ۶. ریسک‌ها و پیشنهادها برای فاز بعد
- ثبت از UI گاهی با WAF/HTML روی REST می‌خورد؛ مسیر کلاینت+REST مستقیم در تست تأیید شد. فاز پزشک (بررسی) باید همان قفل‌ها را حفظ کند.
- نوبت‌های `waiting` که `closes_at` گذشته و هنوز tick نخورده‌اند در جدول ردیف خالی می‌شوند تا missed شوند — بعد از tick درست است.

## ۷. سؤال‌های باز
- هیچ `questions/Q-05-*.md` باز نیست.
