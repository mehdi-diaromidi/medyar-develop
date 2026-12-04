# گزارش فاز ۰۵ — v2 (پاسخ به CHANGES)
وضعیت: آمادهٔ بازبینی  
تاریخ و ساعت: ۲۰۲۶-۱۲-۰۴ ~۰۶:۱۵ Asia/Tehran  
نسخهٔ افزونه: `0.1.10`

فقط موارد `PHASE-05-REVIEW.md` (CHANGES).

## ۱. باگ‌های دیداری (اجباری)

| # | مورد | اصلاح | شاهد |
|---|---|---|---|
| 1 | خطای فیلد داخل کادر | `span.mns-na__err` بعد از `arp-field-block__control` داخل `mns-field-block`؛ CSS `.mns-field-block > .mns-na__err` | `PHASE-05/v2-validate-err-1440.png` — DOM: `errOutside=true` |
| 2 | آیکن داخل فیلد + قلب عنوان ~۱۸px | `mhc-field-ico` + `pulse-heart` در فیلدها؛ `.bp-card__title/.bp-arm__head .mns-icon{18px}`؛ داخل فیلد `16px` | همان + `fieldIco=5` در `_v2_evidence_run.log` / `_v2_rest_mid.json` |
| 3 | ۳۷۵ برچسب «پایش ا…» | `.bp-track__now-label` زیر ردیف، کامل «پایش اولیه» | mid_state `nowLabel=پایش اولیه`؛ شات‌های ۳۷۵ |

فایل‌ها: `partial-monitor.php`, `partial-track.php`, `club.css`, `page-course.php` (بارگذاری intake برای فقط‌خواندنی + charts در review).

## ۲. شاهدهای پذیرش (اجباری)

### ۲.۱ P-07 تمام‌صفحه با مخلوط ثبت/جاافتاده/باز
`captureBeyondViewport:true` — کارت ثبت باز + نمودار فشار/ضربان + جدول (ثبت‌شده / ثبت نشد / الان باز است / بعداً باز می‌شود).

- `PHASE-05/v2-P-07-full-1440.png`
- `PHASE-05/v2-P-07-full-375.png`
- state: `record=true`, `recorded=3`, `missed=1`, `chart=true` (`_v2_rest_mid.json`)

### ۲.۲ نمودار پایان (`review`) تمام‌صفحه با پل جاافتاده
۶ ثبت + ۲ جاافتاده، badge بررسی پزشک، نمودار روی صفحهٔ review (`charts_only`).

- `PHASE-05/v2-P-07-review-chart-1440.png`
- `PHASE-05/v2-P-07-review-chart-375.png`
- final: `recorded=6`, `missed=2`, `review=true` (`_v2_evidence_run.log`)

### ۲.۳ رد سمت سرور (JSON REST)
فراخوانی مستقیم مرورگر به `/wp-json/.../record` روی develop توسط WAF با HTML «Upstream Error - Bad Request» قطع می‌شود (حتی برای body نامعتبر). شاهد JSON واقعی از **همان handler REST** با `rest_do_request` (مسیر ثبت‌شدهٔ `MHC_REST_Course::post_record` → `MHC_Slots::record`):

منبع: `PHASE-05/_v2_rest_probe.json`

| مورد | status | error.code | message / fields |
|---|---|---|---|
| عدد خارج محدوده (`r_sys=10`) | 400 | `mhc_slot_fields` | «فشار بالای دست راست باید بین 60 و 260 باشد.» + `fields.r_sys` |
| بالا ≤ پایین (`80/90`) | 400 | `mhc_slot_fields` | «فشار بالای دست راست باید از پایین بیشتر باشد.» + `fields.r_sys` |
| ثبت دوباره | 400 | `mhc_slot` | «این نوبت قبلاً ثبت شده است.» |
| بیرون از پنجره | 400 | `mhc_slot_window` | «الان پنجرهٔ این نوبت باز نیست.» |

ثبت موفق همان endpoint از مرورگر در اجرای اصلی: `rec0 status=200 ok=true` (WAF فقط روی payload نامعتبر سخت‌گیر است).

### ۲.۴ هشت پیامک یادآوری
پس از purge لاگ course=12 و اجرای کامل ۸ نوبت:

- `reminders12=8` · `closed12=1` · `sms_mode=log_only`
- دو `mhc_tick` پشت‌سرهم تکراری نساخت (`double_tick` هر دو ۲۰۰)
- `doctor_report_ready` در متن/vars شناسهٔ دوره ندارد؛ شمارش تاریخی در لاگ می‌ماند؛ این اجرا با dedupe `mhc:monitor_closed_doctor:12` یک‌بار ارسال شد و `closed12=1` تأیید پایان بیمار است
- شات ادمین: `PHASE-05/v2-sms-log-1440.png` · شمارش کامل: `_v2_evidence_run.log` → `sms_count_raw`

### ۲.۵ P-06 «امروز» غیرفعال
بعد از جلو بردن ساعت آزمایشی تا ساعات امروز گذشته:

- `today[0].disabled=true` («امروز · …»)
- `PHASE-05/v2-P-06-today-disabled-1440.png` / `…-375.png`

### ۲.۶ یادداشت ۱۱۵
پس از انتخاب «درد قفسه سینه…»: `noteHidden=false`, متن ۱۱۵، `noneOn=false`, `chestOn=true`

- `PHASE-05/v2-chest-115-1440.png`

### ۲.۷ P-12 و P-05 فقط‌خواندنی تمام‌صفحه
- P-12: `v2-P-12-full-1440.png` / `v2-P-12-full-375.png`
- P-05 readonly: course ۱۴ با intake؛ `data-mhc-readonly=1`، ۱۷ کنترل disabled، متن «پرونده ثبت شده و فقط‌خواندنی است.»  
  `v2-P-05-readonly-1440.png` / `v2-P-05-readonly-375.png`

## ۳. lint / دیپلوی / ساعت
- **lint:** `php -l` روی `medyar-health-clubs.php`, `page-course.php`, seed موقت ⇒ بدون خطا **[تأییدشده]**
- **دیپلوی develop (FTP IP):** `medyar-health-clubs.php` (۰.۱.۱۰), `page-course.php`, `partial-monitor.php`, `partial-track.php`, `club.css`
- **ساعت آزمایشی:** در پایان اسکریپت‌ها `reset` زده شد؛ `sms_mode=log_only` تأیید شد **[تأییدشده]**
- seed یک‌بار مصرف (`mhc-p5-v2-seed.php`) بعد از تست از سرور حذف شد

## ۴. آنچه عمداً باقی ماند
- فراخوانی browser `fetch` مستقیم برای body نامعتبر همچنان HTML WAF می‌دهد؛ منطق و JSON پاسخ افزونه با `rest_do_request` روی همان route تأیید شد.
