# گزارش فاز ۰۲ — نسخهٔ ۳ (پاسخ REVIEW-v2)
وضعیت: آمادهٔ بازبینی  
تاریخ: ۲۰۲۶-۱۲-۰۲ Asia/Tehran

بدون commit/push. MNS پچ نشد. دیپلوی فقط develop.

## ۱. `[CLEAR_FILES]` حذف شد
بلوک کمکی در `class-mhc-doctor-applications.php` (reject) کامل حذف شد. `reject` فقط از `pending` است.

شاهد باگ‌نبودن رد از غیر pending: POST عمدی `mhc_doctor_reject` روی ردیف تعلیق‌شده ⇒ ریدایرکت `mhc_msg=error` (نه تغییر وضعیت). لاگ: `e2e-v3-files.txt` → `REJECT_NON_PENDING`.

## ۲. خطای کد ملی و پسوند / مدرک
| مورد | نتیجه | شاهد |
|---|---|---|
| کد ملی نامعتبر | ✅ متن زیر فیلد: «کد ملی واردشده معتبر نیست؛ رقم‌ها را دوباره بررسی کنید.» | `PHASE-02/v3-validation-nid-1440.png`, `v3-validation-nid-375.png` (+ متن در `e2e-v3-evidence.txt`) |
| پسوند غیرمجاز | ✅ زیر مدرک: «نوع فایل مجاز نیست. فقط JPG، PNG، WEBP یا PDF.» | `v3-validation-bad-ext-1440.png`, `v3-validation-bad-ext-375.png` |
| مدرک اجباری با دکمهٔ حذف × | ✅ بارگذار دکمهٔ × گرفت؛ حذف stamp ⇒ «آپلود این مدرک الزامی است.» | کد: `page-signup.php` / `club.js` / `ajax_clear_doc`؛ اسکرین `v3-validation-docs-missing-1440.png` (+ `v3-file-remove-1440.png`) |

اسکرین ۳۷۵ مدرک ناقص هم در پوشه هست (`v3-validation-docs-missing-375.png`).

## ۳. نام حساب مدیر
قبل از تست‌ها: `first=مهدی`, `last=تست‌پزشک`, `display=مهدی تست‌پزشک`  
برگشت به: **`first_name=M.Mehdi`**, **`last_name=Diaromidi`**, **`display_name=M.Mehdi Diaromidi`**  
شاهد: `v3-profile-after-restore-1440.png`, `v3-profile-name-final-1440.png` و لاگ `NAME_AFTER` / `NAME_RESTORED`.

## ۴. اجرای تمیز پشت‌سرهم
یک پروسهٔ CDP (پورت 9470)، بدون اجرای موازی روی همان ردیف:

رد ⇒ ارسال دوباره ⇒ تأیید (`DR-HX9SZ`) ⇒ تعلیق ⇒ **فعال‌سازی موفق (داشبورد)** ⇒ تعلیق نهایی.

| گام | شاهد |
|---|---|
| رد | `v3-D-02-rejected-1440.png` / `375` |
| ارسال دوباره / صف | `v3-D-02-resubmit-1440.png` |
| تأیید + invite | `v3-admin-approved-1440.png` — **DR-HX9SZ** |
| شل پزشک | `v3-doctor-shell-1440.png` / `375` |
| تعلیق | `v3-doctor-suspended-1440.png` / `375` |
| فیلتر تعلیق | `v3-admin-suspended-filter-1440.png` |
| فعال‌سازی ⇒ داشبورد | `v3-doctor-after-reinstate-1440.png` — h1 «داشبورد» |
| تعلیق نهایی | `v3-doctor-final-suspended-1440.png` — «حساب پزشک موقتاً تعلیق شده است» |

وضعیت نهایی ردیف آزمایشی: **`suspended`**.

لاگ کامل: `PHASE-02/e2e-v3-evidence.txt`, `e2e-v3-files.txt`.

## ۵. فایل‌های کد این دور
- `includes/services/class-mhc-doctor-applications.php` — حذف CLEAR_FILES؛ reject فقط pending
- `public/class-mhc-doctor-signup.php` — `ajax_clear_doc` + `mhc_clear_file[]` در `collect_files`
- `public/views/doctor/page-signup.php` / `page-profile.php` — دکمهٔ × حذف فایل
- `assets/js/club.js` / `assets/css/club.css` — حذف، فوکوس خطا، استایل ×

`php -l` تمیز؛ `deploy.ps1` به develop.
