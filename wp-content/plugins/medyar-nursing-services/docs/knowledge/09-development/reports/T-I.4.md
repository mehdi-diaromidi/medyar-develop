# T-I.4 — نقشه پوشش و تقاضا

## فایل‌ها
- `includes/db/class-mns-schema.php` — LATEST=6، جدول `demand_misses`
- `includes/db/class-mns-db.php` — TABLES + demand_misses
- `includes/services/class-mns-demand-misses.php` — record / top_districts
- `includes/domain/class-mns-availability.php` — record روی state=red
- `admin/class-mns-admin-coverage.php` — ماتریس + CSV + کش ۵دقیقه
- `admin/class-mns-admin-menu.php` — زیرمنو `mns-coverage`
- autoloader + backend nurses boot
- CSS coverage cells
- AC-I-9 / AC-I-10

## تصمیم
لاگ جداگانه‌ی ERR_NO_NURSE وجود نداشت → جدول سبک `mns_demand_misses` (schema v6) از A-13 قرمز پر می‌شود.

## ساخته شد
- ماتریس منطقه×بازه برای روز انتخاب‌شده از ۷ روز آینده (آزاد/سفارش + رنگ)
- فیلتر استان/روز/جنسیت/دسته؛ CSV هفت‌روزه
- فهرست مناطق قرمز ۳۰ روز با تعداد hits

## تست‌نشده
- باید migration v6 روی develop اجرا شود؛ تا قبل از آن `tables_ready` false است
- بار واقعی ماتریس با ۱۰۰+ پرستار

## self-test
AC-I-9 schema v6 · AC-I-10 matrix shape
