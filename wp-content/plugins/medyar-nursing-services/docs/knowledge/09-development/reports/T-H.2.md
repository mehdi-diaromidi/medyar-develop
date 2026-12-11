# T-H.2 — لیست سفارش‌ها (رصد مرکزی)

زمان: 2026-11-22 · [فرض] بدون PHP محلی / بدون دیپلوی

## ساخته‌شده
- `admin/list-tables/class-mns-orders-table.php` — بازنویسی ARP: `get_views` با شمارنده، `extra_tablenav` (تاریخ/پرستار picker/دسته/منبع/استان/هشدار)، ستون‌های بیمار+خدمات+محل+مالی، مرتب‌سازی، bulk (auto_assign پیش‌نمایش / cancel / CSV انتخابی)، screen option `mns_orders_per_page`
- `includes/services/class-mns-admin-stats.php` — `query_orders` فیلتر view/جغرافیا/دسته/هشدار/جستجوی نام؛ `order_view_counts()`
- `admin/class-mns-admin-monitor.php` — views به‌جای فیلتر تکراری؛ پیش‌نمایش bulk assign؛ فرم bulk cancel؛ handlers bulk
- `admin/class-mns-export-csv.php` — CSV فارسی با همان فیلترها، سقف ۵۰٬۰۰۰، hydrate

## نتوانستم اجرا/تست کنم
- رندر list-table روی develop [تست نکردم]
- Bulk assign/cancel روی داده‌ی واقعی [تست نکردم]
- Screen option persistence [تست نکردم]

## فرض‌ها
- [فرض] «alerts_only» = needs_review ∪ بدون‌پرستار امروز/گذشته ∪ urgent_flag (آستانه‌های دقیق در چیپ UI)
