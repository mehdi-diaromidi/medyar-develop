# T-L.1 — بیماران (لیست + ۳۶۰)

## فایل‌ها
- `includes/services/class-mns-admin-accounts.php` — query/hydrate/profile/view_counts
- `admin/class-mns-admin-patients.php` — load/render/CSV mns_dl/note
- `admin/list-tables/class-mns-patients-table.php`
- `admin/views/patient-360.php`
- منو: `MNS_Admin_Menu::SLUG_PATIENTS` = `mns-patients`
- boot: `MNS_Backend_Orders` + autoloader

## ساخته شد
لیست حساب‌ها با فیلتر معوق/کهنه/جدید ماه، جستجو، CSV (مns_dl)، نمای ۳۶۰ (بیماران، نشانی، سفارش، فاکتور، نظرسنجی، دوره‌ای/وفاداری، یادداشت، تماس، پیش‌پر سفارش تلفنی).

## تست نشده (بدون PHP محلی)
باز شدن واقعی صفحه در WP؛ فقط AC-L-1 در self-test گروه admin.
