# T-I.2 — پروفایل ۳۶۰

## فایل‌ها
- `admin/views/nurse-360.php` — تب‌های overview/coverage/performance/earnings/orders/notes(+review)
- `admin/class-mns-admin-nurses.php` — render_detail → 360؛ handlers note/accepting_off/photo reject؛ approve+next
- `includes/services/class-mns-admin-stats.php` — `nurse_performance`, `nurse_audit`, `nurse_weeks_svg`
- `admin/class-mns-admin-ui.php` — `national_id_valid`
- `assets/css/admin.css` / `assets/js/admin.js` — UI + فیلتر خدمات

## ساخته شد
- نوار اقدام ثابت: تأیید/تعلیق/پذیرش/بازگردانی؛ login-as-user فقط اگر افزونه فعال
- پوشش فقط‌خواندنی (مناطق + شبکه ۱۴روز)؛ خدمات مجاز قابل ویرایش با دسته/جستجو
- عملکرد ۹۰روز + SVG ۱۲ هفته؛ درآمد/کیف‌پول؛ سفارش‌ها؛ یادداشت‌ها
- دلیل اجباری برای تعلیق و خاموش پذیرش → audit + notes

## تست‌نشده
- UI واقعی روی develop؛ Wallet_Manager اگر نصب نباشد لینک مخفی است

## self-test
AC-I-6 national_id · AC-I-7 performance · AC-I-8 views
