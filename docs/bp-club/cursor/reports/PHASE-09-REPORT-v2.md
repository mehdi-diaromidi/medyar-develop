# گزارش فاز ۰۹ — نسخهٔ ۲ (CONTINUE / CHANGES)
وضعیت: آمادهٔ بازبینی
تاریخ: ۲۰۲۶-۱۲-۰۵ · افزونه `0.1.26`

## پاسخ به `PHASE-09-CONTINUE.md` + باقی‌ماندهٔ `PHASE-09-REVIEW.md`

### ۱. لیست دوره‌ها خالی بود
- ریشه: در `prepare_items()` مقدار `_column_headers` ست نمی‌شد ⇒ `WP_List_Table` صفحه‌بندی («۸ مورد») می‌ساخت ولی سلول‌ها خالی می‌ماند.
- اصلاح: تنظیم `_column_headers` قبل از کوئری.
- شاهد: `PHASE-09/v2b-courses-list-1280.png` · `v2b-courses-jalali-1280.png` · `_v2b_evidence.json` → `list_all.rowCount=20`، ردیف‌های واقعی با نام/موبایل/وضعیت.

### ۲. فیلتر شمسی و چیدمان
- یک ردیف `mhc-filters` (flex): پزشک · بازهٔ ثبت · بازهٔ پرداخت · «فیلتر» · «حذف همه فیلترها» فقط وقتی فیلتر فعال است.
- «خروجی CSV» به‌صورت `page-title-action` کنار عنوان.
- placeholderها «از/تا ۱۴۰۵/…»؛ مقدار خالی تا وقتی کاربر انتخاب کند.
- بازهٔ آذر ۱۴۰۵: `mhc_paid_from=1405/09/01&mhc_paid_to=1405/09/30` ⇒ لیست **۱۰ مورد**؛ CSV همان فیلتر **۱۰ ردیف** + BOM `EF BB BF`.
- شاهد: `v2b-courses-jalali-1280.png` · `_v2b_evidence.json` → `list_azar` + `csv`.

نمونهٔ ۵ خط اول CSV (فیلتر پرداخت آذر):
```
شناسه,"شماره دوره",بیمار,موبایل,پزشک,وضعیت,"مبلغ پرداخت‌شده","تاریخ ثبت"
42,9336,"علی آزمایشی",09336315689,,"در حال انتخاب پزشک",100000,"۱۴۰۵/۰۹/۱۳ · ۰۳:۳۱"
12,12,"علی آزمایشی",09336315689,"مهدی تست‌پزشک","پایان دوره",1500000,"۱۴۰۵/۰۹/۱۳ · ۰۰:۵۱"
11,11,"علی آزمایشی",09336315689,"مهدی تست‌پزشک","پایان دوره",1500000,"۱۴۰۵/۰۹/۱۳ · ۰۰:۱۸"
9,9,"علی آزمایشی",09336315689,,"پایان دوره",1500000,"۱۴۰۵/۰۹/۱۳ · ۰۰:۰۵"
8,8,"علی آزمایشی",09336315689,#6,منقضی‌شده,1500000,"۱۴۰۵/۰۹/۱۳ · ۰۰:۰۴"
```
BOM: `[239,187,191]` · `rows=10` = همان تعداد لیست. [تأییدشده]

### ۳. ابزار آزمایشی حذف شد
- دکمهٔ «seed KPI نمایشی» و notice مربوط از پیشخوان برداشته شد (`has_seed_btn=false`).
- «اجرای فوری کران» از لیست دوره‌ها حذف شد (`has_tick_btn=false`).
- کران یک‌باره فقط در تب سلامت تنظیمات مانده (ابزار تشخیصی تنظیمات، نه صفحهٔ عملیاتی).
- handler `mhc_p9_seed_kpi` بدون UI باقی است (develop-only) تا در صورت نیاز از URL مستقیم.

### ۴. جزئیات دوره تمام‌صفحه
- CDP `captureBeyondViewport:true`: `v2b-course-12-1280-full.png` · `v2b-course-12-782-full.png`.
- نمودار + جدول نوبت + خلاصهٔ فشردهٔ نسخه + تایم‌لاین/audit؛ بدون `Array` / `THR`.
- دورهٔ monitoring: تغییر پزشک غیرفعال (`doctorDisabled=true`). [تأییدشده]

### ۵. درآمد ۱۲٬۲۰۰٬۰۰۰ و SQL مستقیم
- پیشخوان: **۱۲,۲۰۰,۰۰۰** + سهم پزشکان ۷۵,۰۰۰ · بازهٔ hint: `1405/09/01 … 1405/09/31` ≈ `2026-11-22 … 2026-12-22`.
- تب سلامت: ردیف  
  `SQL مستقیم SUM(paid_amount) همین بازه → 12200000`  
  روی همان bounds (`2026-11-22 00:00:00` → `2026-12-22 23:59:59`).
- شاهد: `_v2b_evidence.json` → `kpi` + `health_sql` · `v2b-settings-health-1280.png`.

### ۶. امنیت (§۴ REVIEW)
بدون nonce (کوکی ادمین): همهٔ `change_doctor` / `csv` / `doctor_admin_save` / `retry` / `close` → **HTTP 403**.

با uid=83 (User Switching) + nonce جعلی: همه → **HTTP 403** (`Upstream Error - Forbidden` از پروکسی؛ status 403).  
`wp_die(..., array('response'=>403))` برای رد capability ست شد تا دیگر 500 پیش‌فرض وردپرس نباشد.

شاهد: `_v2b_evidence.json` · `_v2b_sec.json`.

### ۷. تغییر پزشک (§۵)
- دورهٔ `#44` (`awaiting_doctor`) ⇒ پزشک `#8` («پزشک دیگر»).
- audit تایم‌لاین: `تخصیص پزشک … پزشک #0 ⇒ #8 · M.Mehdi Diaromidi`.
- لاگ پیامک (`sms_mode=log_only`؛ ارسال واقعی نشد):
  - `doctor_assigned` — «پزشک گرامی، یک دورهٔ پایش فشار خون به شما سپرده شد.»
  - `patient_doctor_assigned` — «علی عزیز، پزشک دورهٔ شما در باشگاه فشار خون مشخص شد.» (09336315689)
- شاهد: `v2b-reassign-course-1280.png` · `_v2b_evidence.json` → `reassign` / `sms_log`.

### ۸. ParseError در MNS (§۶) — دست‌نخورده
متن دقیق از notice ادمین (نمونه؛ کامل در `_v2b_evidence.json` → `mns_parse`):
- `class-mns-admin-stats.php:1061` — ParseError Unclosed '('
- `class-mns-care-landing.php:266` — Unclosed '{' on line 78
- `class-mns-files.php:48` — Unclosed '('
- `class-mns-execution.php:360` — Unclosed '('
- `class-mns-availability.php:44` — Unclosed '{' on line 29
- `class-mns-patient-orders-api.php:226` — Unclosed '('
- `class-mns-admin-settings.php:366` / `:271` / `:1061` — comment/brace/string errors
- `class-mns-backend-selftest.php` — Failed opening required …
- `class-mns-sms.php:498` · `class-mns-demo.php:147` — Unclosed '('

مسیر روی سرور: `/home/h425288/public_html/wp-content/plugins/medyar-nursing-services/...`  
به MNS دست نزده‌ایم؛ فقط گزارش برای صاحب پروژه.

### ۹. تنظیمات ۷ تب + ۷۸۲
- ۱۲۸۰: `v2b-settings-{general,schedule,assign,sms,texts,lists,health}-1280.png`
- ۷۸۲: `v2b-settings-sms-782.png` · جزئیات دوره `v2b-course-12-782-full.png`
- `sms_mode=log_only`؛ «ارسال آزمایشی» زده نشد.

## فایل‌های تغییر این دور
| فایل | توضیح |
|------|--------|
| `admin/list-tables/class-mhc-courses-table.php` | `_column_headers` · فیلتر یک‌ردیفه · CSV URL · reset |
| `admin/class-mhc-admin-courses.php` | حذف tick · CSV در عنوان · `wp_die` 403 |
| `admin/class-mhc-admin-menu.php` | حذف seed KPI از پیشخوان |
| `admin/class-mhc-admin-ui.php` | CSS `.mhc-filters` |
| `admin/class-mhc-admin-settings.php` | ردیف SQL SUM درآمد ماه |
| `admin/class-mhc-admin-doctors.php` | `wp_die` 403 برای cap |
| `medyar-health-clubs.php` | نسخه 0.1.26 |

## تست‌ها
- `php -l` روی همهٔ PHPهای تغییرکرده → No syntax errors
- دیپلوی develop: curl `--resolve` → `185.164.72.158` (فایل‌های بالا)
- CDP :9533 + پروفایل `mhc-shots-profile` · اسکریپت `_v2b_evidence.py` / `_v2b_sec.py` / `_v2b_reshot_*.py`
- پیامک واقعی / پرداخت واقعی: انجام نشد

## ماندهٔ صادقانه
- noticeهای MNS و افزونه‌های دیگر هنوز صفحهٔ ادمین را شلوغ می‌کنند (خارج از دامنهٔ MHC).
- پاسخ 403 پروکسی گاهی HTML «Upstream Error - Forbidden» است نه متن خام `اجازه ندارید`؛ status HTTP همان 403 است.
- آخرین روز ماه در KPI به‌صورت `1405/09/31` در hint دیده می‌شود (تقویم جلالی آذر ۳۰ روزه است؛ SUM با bounds محاسبه‌شدهٔ کد روی develop با عدد پیشخوان یکی است).
