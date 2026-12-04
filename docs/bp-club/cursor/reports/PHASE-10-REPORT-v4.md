# گزارش فاز ۱۰ — دور چهارم (v4)
وضعیت: CHANGES (major done)
تاریخ: 2026-12-05

## 1) اجرای دستورها و پیش‌نیازها
- `A-10-1` خوانده شد و راهکار trace/timeout در payload اعمال شد.
- `PHASE-10-REVIEW-v3` خوانده شد و بندهای آن روی ابزار/کد/سناریو اجرا شد.
- نشست ادمین Chrome:9533 با `session_guard.py` در حالت `ok_already` نگه داشته شد.

## 2) اصلاحات کد (واقعی)
### 2.1 کد وضعیت دسترسی 403 (به‌جای 400)
- `wp-content/plugins/medyar-health-clubs/includes/services/class-mhc-doctor-decisions.php`
  - `owned_course()` برای عدم مالکیت/عدم دسترسی: `WP_Error(..., ['status'=>403])`
- `wp-content/plugins/medyar-health-clubs/includes/services/class-mhc-slots.php`
  - `owned_course()` برای بیمار غیرمالک: `status=>403`
- `wp-content/plugins/medyar-health-clubs/includes/services/class-mhc-ratings.php`
  - `submit()` برای بیمار غیرمالک: `status=>403`
- `wp-content/plugins/medyar-health-clubs/includes/rest/class-mhc-rest-course.php`
  - map خطاها از 400 ثابت به `error_status(WP_Error)`
- `wp-content/plugins/medyar-health-clubs/includes/rest/class-mhc-rest-doctor.php`
  - map خطاها از 400 ثابت به `error_status(WP_Error)`

نتیجه شاهد: `reports/PHASE-10/e2e-sec-v4.json` (همه مسیرهای مالکیت غیرمجاز = 403)

### 2.2 ابزارها
- `docs/bp-club/cursor/tools/shot.py`
  - selector `P-11` دقیق‌تر شد.
  - guard تکراری اضافه شد: اگر hash عکس صفحه‌ای با کد متفاوت یکسان باشد، خطا می‌دهد.
- `docs/bp-club/cursor/tools/as_user.py`
  - پارامتر `--width` / `--height` اضافه شد (برای شات واقعی 375).
- `docs/bp-club/cursor/tools/e2e_driver_payload.php`
  - trace پایدار (`mhc_p10_trace`) + shutdown logging بدون echo
  - `set_time_limit/memory_limit`
  - مسیر واقعی پرداخت A با `pay-wallet` و شارژ کیف پول تستی
  - ثبت داده‌ی گردش ۲ (۹ از ۱۰) برای نمودار/گزارش بعد از دارو
  - تکمیل B با شاخه in_person روی دوره جدید
  - اصلاح C با context لینک پزشک + expiry + same_doctor + sms log tail

## 3) خروجی سناریوها (v4)
### A — مسیر اصلی تا انتها
فایل: `reports/PHASE-10/e2e-A-v4.json`
- new_course: OK
- pay-wallet: OK (مسیر واقعی)
- intake/schedule/round1: OK
- write-rx: OK
- start_phase2: OK
- round2 records: 9/10 ثبت شد
- seen: OK
- close: OK (`status=closed`, `result=controlled`)
- rate: OK (`status=200`)
- wallet doctor before/after: `0 -> 75000` (سهم واریز شد)

### B — repeat + in_person
فایل: `reports/PHASE-10/e2e-B-v4.json`
- decision=repeat: OK
- start_repeat: OK
- شاخه in_person روی دوره جدید: OK
- close in_person: OK (`status=closed`)
- توضیح policy: برای ساخت دوره دوم، دوره قبلی به‌صورت seed بسته شد (`repeat_seeded_closed_directly=true`) تا محدودیت open-course دور زده شود.

### C — expiry + same_doctor
فایل: `reports/PHASE-10/e2e-C-v4.json`
- pending از context لینک پزشک: `source=link`
- بعد از 8 روز + tick: `status=expired`
- دوره جدید با same_doctor: OK (`doctor_id` همان پزشک A، `source=previous`)
- 500 قبلی رفع شد.

### SEC — امنیت متقاطع + payments/return
فایل: `reports/PHASE-10/e2e-sec-v4.json`
- guest slots = 401
- other patient pay-wallet/rate/record = 403
- other doctor decision/write-rx = 403
- forged payments/return = failed
- DB status unchanged = true

## 4) اسکرین‌شات‌های v4
مسیر: `docs/bp-club/cursor/reports/PHASE-10/`

### Desktop (1440)
- `P-07-1440-v4.png`
- `P-11-1440-v4.png`
- `D-05-1440-v4.png`
- `D-06-1440-v4.png`

### Mobile (375 واقعی)
- `P-07-375-v4.png`
- `P-11-375-v4.png`
- `D-05-375-v4.png`
- `D-06-375-v4.png`

تأیید رفع ایراد P-11==P-07: hash دو تصویر v4 متفاوت است.

## 5) خطاها / سلامت
- خروجی: `reports/PHASE-10/errors-v4.json`
- `debug.log` tail خالی
- خطای بحرانی جدید مرتبط با MHC در این ران ثبت نشد.

## 6) مستندسازی patch برای re-apply
طبق قاعده workspace، برای تغییرات plugin قابل آپدیت، سند پچ هم آپدیت شد:
- `docs/MHC-PATCHES-AFTER-UPDATE.md`
  - بخش جدید فاز ۱۰ برای 403 ownership و map status در REST

## 7) موارد باقی‌مانده برای بستن 100٪ acceptance
- Query Monitor/perf table همه صفحات در قالب جدول ثابت هنوز کامل نشده.
- keyboard evidence سیستماتیک (Tab sequence) برای P-07/D-05/D-06 هنوز کامل نشده.

برای این دو مورد، سؤال/اقدام تکمیلی ثبت شد:
- `docs/bp-club/cursor/questions/Q-10-2.md`

## 8) جمع‌بندی
- blocker اصلی (500 سناریو C) رفع شد.
- چهار سناریوی اصلی (A/B/C/sec) با خروجی v4 عملیاتی شدند.
- کد امنیتی 403 در endpointهای خواسته‌شده اصلاح و deploy شد.
- شات‌های v4 (desktop+mobile) تولید شد.
