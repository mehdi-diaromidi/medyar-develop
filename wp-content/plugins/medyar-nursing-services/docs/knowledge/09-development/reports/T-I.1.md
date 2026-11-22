# T-I.1 — لیست پرستاران

## فهم
جایگزینی LIMIT 100 با WP_List_Table ARP: views با شمارنده، فیلتر، hydrate، صفحه‌بندی، bulk، CSV.

## فایل‌ها
- `includes/services/class-mns-admin-stats.php` — `query_nurses`, `nurse_view_counts`, `hydrate_nurses`
- `admin/list-tables/class-mns-nurses-table.php` — بازنویسی کامل
- `admin/class-mns-admin-nurses.php` — load/screen option/bulk suspend/CSV/دلیل تعلیق
- `admin/class-mns-admin-menu.php` — hook `load` برای nurses
- `includes/class-mns-settings.php` — `nurse_cancel_rate_warn` (۲۰)، `nurse_rating_warn` (۴٫۰)، `nurse_reject_reasons`
- `includes/class-mns-selftest-admin.php` — AC-I-1…5
- `admin/class-mns-admin-selftest.php` — suite admin شامل AC-I-*
- `assets/css/admin.css` — avatar/dot/warn

## ساخته شد
- Views: همه / pending / approved / accepting / no_schedule / no_region / suspended / rejected
- فیلتر: جنسیت، مدرک، سابقه، استان/منطقه، خدمات محدود، جستجو (نام/موبایل/کدملی/نظام)
- ستون‌ها: cb، نام+عکس+موبایل، وضعیت، جنسیت، مناطق (+N)، پذیرش، سفارش ۳۰روز، امتیاز، نرخ لغو، آخرین فعالیت، درخواست
- Bulk: تأیید (فقط pending با گزارش)، تعلیق با دلیل، CSV انتخابی + CSV فیلتر کامل
- صفحه‌بندی واقعی + per_page؛ pagination ارقام فارسی بدون gettext سراسری
- تعلیق تکی/گروهی با دلیل اجباری → audit + notes

## تست‌نشده (PHP محلی نیست)
- UI واقعی لیست روی develop؛ self-test AC-I-1…5 باید روی سرور اجرا شود

## self-test
- AC-I-1 query_nurses paginates
- AC-I-2 nurse_view_counts keys
- AC-I-3 hydrate fields
- AC-I-4 suspend reason guards
- AC-I-5 settings defaults
