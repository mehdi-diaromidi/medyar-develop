# T-H.1 — پایه‌های ادمین

زمان: 2026-11-22 · [فرض] بدون اجرای PHP محلی / بدون دیپلوی

## ساخته‌شده
- Schema **v5**: `mns_audit`, `mns_notes` — `includes/db/class-mns-schema.php` (`LATEST=5`, `sql_v5`) · `includes/db/class-mns-db.php` TABLES
- `includes/services/class-mns-audit.php` — `MNS_Audit::log()`
- `includes/services/class-mns-notes.php` — `MNS_Notes::add/list`
- `admin/class-mns-admin-ui.php` — `label()`, `fail()`, `old()`, `jdate()`, `rel()`, `province_name()`, `area_label()`, `slot_options/slot_label` از settings، strip اعلان‌بیگانه
- `admin/class-mns-admin.php` — `boot_notice_guard`
- `includes/services/class-mns-admin-stats.php` — `hydrate_orders()`
- Settings: `admin_alert_unassigned_min`, `admin_alert_late_min`
- Handlers → `fail()` + `MNS_Audit::log` (monitor/orders/manual/nurses/finance/services/settings)
- `assets/js/admin.js` — `data-mns-confirm` dialog، `data-copy`، اسکلت `MNS_Nurse_Picker`
- `assets/css/admin.css` — dialog/picker
- `includes/class-mns-selftest-admin.php` — AC-H-1…6 · suite `admin` در selftest page
- Autoload map + nurses در `mnsAdmin` localize

## نتوانستم اجرا/تست کنم
- Migration v5 روی develop [تست نکردم]
- Self-test گروه admin روی سرور [تست نکردم]
- رندر واقعی صفحات wp-admin [تست نکردم]

## فرض‌ها
- [فرض] ستون‌های audit با نام `before`/`after` (طبق بریف؛ با backtick در SQL)
- [فرض] `label()` برای کلید ناشناخته `—` برمی‌گرداند نه خود کلید
