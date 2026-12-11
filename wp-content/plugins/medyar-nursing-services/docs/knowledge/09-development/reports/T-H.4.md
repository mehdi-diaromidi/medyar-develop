# T-H.4 — بورد تخصیص

زمان: 2026-11-22 · [فرض] بدون اجرای PHP محلی / بدون دیپلوی

## انجام‌شده
- `admin/class-mns-admin-orders.php` — بازنویسی `render_page()` به چیدمان دو‌پنلی (صف راست / زمینه‌ی چپ در RTL)
  - فیلتر تاریخ خدمت، منطقه، دسته‌ی خدمت؛ مرتب‌سازی انتظار یا نزدیک‌ترین شروع
  - چیپ SLA با `admin_alert_unassigned_min` (شروع نزدیک، انتظار + SLA، بدون پرستار)
  - پیشنهادها با `MNS_Assignment::suggestions()` + چیپ امتیاز/علت + فرم تخصیص هر ردیف
  - `MNS_Nurse_Picker` برای پرستار دیگر؛ اجبار + دلیل؛ لغو با `data-mns-confirm`
  - تخصیص خودکار صف: `<details>` + جدول پیش‌نمایش + `admin_post_mns_order_bulk_assign`
  - پس از تخصیص: `next_oid` در POST؛ AJAX `mns_assign_board` با fallback فرم
- `assets/css/admin.css` — استایل‌های `.mns-assign-board*`
- `assets/js/admin.js` — `initAssignBoard()` برای AJAX فرم اصلی
- `public/class-mns-assets.php` — `ajaxUrl` + `assignNonce` در `mnsAdmin`

## Handlers
- `mns_order_assign` / `mns_order_cancel` — گسترش یافته (فیلترها، `next_oid`، `force_reason`)
- `mns_order_bulk_assign` — جدید
- `wp_ajax_mns_assign_board` — جدید

## نتوانستم اجرا/تست کنم
- رندر wp-admin صفحه‌ی `mns-assign` [تست نکردم]
- AJAX روی سرور develop [تست نکردم]
- self-test اختصاصی T-H.4 [تست نکردم]

## فرض‌ها
- [فرض] فیلتر «دسته» = `services.category` (نه parent service)
- [فرض] چیپ «بارکم‌تر امروز» روی بهترین پیشنهاد تا زمان غنی‌سازی `suggestions()` با دلایل جزئی‌تر
- [فرض] AJAX فقط فرم «پرستار دیگر»؛ پیشنهادهای ردیفی و bulk همچنان `admin-post`

## چیزهایی که عمداً نکردم
- T-H.5 / T-H.6
- commit / deploy