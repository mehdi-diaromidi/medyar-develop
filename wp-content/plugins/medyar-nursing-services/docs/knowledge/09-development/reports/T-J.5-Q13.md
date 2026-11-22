# T-J.5 / Q-13 — گزارش‌ها کامل + اصلاحات مالی

## فایل‌ها
- `includes/services/class-mns-admin-finance-reports.php` (جدید)
- `includes/services/class-mns-admin-finance-stats.php` — suggested_amount از order_items + گرد ۱۰k؛ hydrate_invoice_payments
- `admin/class-mns-admin-finance.php` — render_reports کامل؛ Authority/Ref فارسی؛ aging digits
- `admin/list-tables/class-mns-list-table-base.php` (جدید)
- `admin/list-tables/class-mns-{orders,nurses,invoices}-table.php` — extends base؛ payment از hydrate
- `admin/class-mns-admin-monitor.php` — suggested از Finance_Stats
- `includes/class-mns-autoloader.php` — map
- `includes/class-mns-selftest-admin.php` — AC-J-4…7

## تست نشده روی سرور
PHP محلی نیست؛ ناظر دیپلوی + self-test گروه admin.
