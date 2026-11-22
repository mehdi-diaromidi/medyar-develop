# T-K.3 — پیامک

## فایل‌ها
- `includes/services/class-mns-sms.php` — events_catalog / sample_vars / test_send
- `admin/class-mns-admin-settings.php` — تب SMS: جدول رویداد، پترن، پیش‌نمایش، ارسال آزمایشی، لاگ محلی
- self-test: AC-K-6

## وابسته به ارائه‌دهنده
پترن‌های فراز خالی‌اند؛ بدون پترن ارسال نمی‌شود + log `pattern_missing`. صف واقعی = MSQ؛ لاگ کامل در MSQ، اینجا فقط MNS_Log فیلترشده.
