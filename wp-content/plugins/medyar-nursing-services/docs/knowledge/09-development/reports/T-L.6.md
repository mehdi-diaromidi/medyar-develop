# T-L.6 — هشدارهای ادمین

## فایل‌ها
- `includes/services/class-mns-ops-cron.php` — digest hourly@۲۲ تهران، fingerprint dedupe، `send_digest` / test post
- `includes/services/class-mns-admin-stats.php` — ops_alerts + sms/wallet
- `admin/views/dashboard.php` — دکمه‌ی ارسال آزمایشی
- notices: `digest_sent` / `digest_empty`

## ساخته شد
شمارنده‌ها: بدون پرستار نزدیک، شروع‌نشده، عضویت>۲۴س، پرداخت پیگیری، پیامک ناموفق (آپشن)، کیف پول ناموفق (آپشن).

## تست نشده
cron واقعی و wp_mail؛ AC-L-6 شکل collect را چک می‌کند. شمارنده‌ی sms/wallet تا وقتی لاگ پر نشود صفر می‌ماند.
