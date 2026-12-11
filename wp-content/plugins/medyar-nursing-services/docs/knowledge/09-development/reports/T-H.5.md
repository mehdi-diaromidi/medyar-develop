# T-H.5 — سفارش تلفنی (ویزارد ادمین)

زمان: 2026-11-22 · [فرض] بدون اجرای PHP محلی / بدون دیپلوی

## انجام‌شده
- `admin/class-mns-admin-manual.php` — بازنویسی کامل: جستجوی GET موبایل، نمایش حساب/بیماران/۵ نشانی اخیر، دسته→چند زیرخدمت + اضافه، تاریخ شمسی (N روز)، بازه با پیش‌نمایش A-13، کارت جنسیت، کارت منطقه تهران، نسخه بعداً [فرض]، پرستار picker، ثبت با `MNS_Orders::create_from_request` و `source=phone`
- `includes/services/class-mns-orders.php` — پارامترهای ادمین: `source`, `actor_*`, `admin_force_avail`, `rx_later`، `id` در خلاصه‌ی سفارش
- `admin/class-mns-admin-orders.php` — `handle_phone_order` فقط redirect به ویزارد جدید
- `assets/js/admin.js` — `initManualOrder` (کاتالوگ، قیمت جمع، A-13 REST، کارت منطقه)
- `assets/css/admin.css` — استایل T-H.5

## Handlers
- `handle()` → `MNS_Admin_Ui::fail()` + `MNS_Audit::log` روی create
- `render()` بدون دسترسی → `fail()` به پیشخوان (نه `wp_die`)

## نتوانستم اجرا/تست کنم
- رندر wp-admin و REST A-13 روی develop [تست نکردم]
- self-test اختصاصی T-H.5 [تست نکردم]

## فرض‌ها
- [فرض] تیک «نسخه بعداً ارسال می‌شود» با کلید `essentials.rx_later` کافی است (بدون آپلود)
- [فرض] اجبار A-13 فقط در UI ادمین؛ بیمار همچنان فقط سبز

## چیزهایی که عمداً نکردم
- T-H.6، commit، deploy