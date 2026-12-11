# T-I.3 — صف بررسی درخواست

## فایل‌ها
- `admin/views/nurse-review.php` — مدارک کنار هم + چک‌لیست + تأیید/رد و بعدی
- `admin/views/nurse-360.php` — تب review برای pending
- `admin/class-mns-admin-nurses.php` — reject preset + next_pending؛ approve next
- `includes/class-mns-settings.php` — `nurse_reject_reasons` (۵ پیش‌فرض)
- لیست: نشان «در انتظار > ۲۴ ساعت» در `class-mns-nurses-table.php`

## ساخته شد
- چک‌لیست: کدملی چک‌سام، تکراری نبودن، موبایل، نظام، مدارک کامل (سبز/قرمز)
- دلایل آماده‌ی رد از تنظیمات + متن آزاد
- تأیید و بعدی / رد با دلیل و بعدی

## تست‌نشده
- جریان واقعی چند درخواست pending روی develop

## self-test
AC-I-6 (کدملی) · AC-I-5 (دلایل رد) · AC-I-8 (ویو)
