# گزارش فاز ۰۲ — نسخهٔ ۴ (پاسخ REVIEW-v3)
وضعیت: آمادهٔ بازبینی  
تاریخ: ۲۰۲۶-۱۲-۰۲ Asia/Tehran

بدون commit/push. MNS پچ نشد. دیپلوی فقط develop (از دورهای قبل؛ این دور فقط شواهد اعتبارسنجی + وضعیت نهایی).

## پاسخ به بندهای REVIEW-v3

### ۱. اسکرین‌های اعتبارسنجی با متن خطای خوانا
هر سه سناریو در ۱۴۴۰ و ۳۷۵، با `Emulation.clearDeviceMetricsOverride` قبل از ۱۴۴۰، اسکرول `scrollIntoView({block:'center'})`، و `Page.captureScreenshot` از viewport (نه clip از y سند).

| سناریو | متن خطای دقیق در تصویر | ۱۴۴۰ | ۳۷۵ |
|---|---|---|---|
| کد ملی نامعتبر | «کد ملی واردشده معتبر نیست؛ رقم‌ها را دوباره بررسی کنید.» | `PHASE-02/v4-validation-nid-1440.png` | `v4-validation-nid-375.png` |
| مدرک اجباری پس از × | «آپلود این مدرک الزامی است.» | `v4-validation-docs-missing-1440.png` | `v4-validation-docs-missing-375.png` |
| پسوند غیرمجاز | «نوع فایل مجاز نیست. فقط JPG، PNG، WEBP یا PDF.» | `v4-validation-bad-ext-1440.png` | `v4-validation-bad-ext-375.png` |

متادیتای ERR هر فایل در `*.png.url.txt` کنار همان تصویر است.

### ۲. بند «مدارک حذف‌شده ⇒ ثبت شد» باگ نبود
اسکرین v3 خراب/جایگزین شده بود. رفتار درست:

- دکمهٔ × `mhc_clear_file[]` را فعال می‌کند و (در صورت نیاز) AJAX `ajax_clear_doc` تمپ را پاک می‌کند.
- `collect_files` اولویت clear را رعایت می‌کند؛ `resolve_files(..., array(), true)` فایل قدیمی را دوباره زنده نمی‌کند.
- ارسال بدون مدرک اجباری رد می‌شود با همان متن «آپلود این مدرک الزامی است.»

شاهد: تصاویر docs-missing بالا (فیلد stamp خالی + حاشیهٔ قرمز + متن خطا؛ فرم هنوز در حالت ثبت است، نه D-02).

پس از این، ارسال با مدارک کامل همچنان کار کرد (اعمال → تأیید → تعلیق در همین دور).

### ۳. وضعیت نهایی آزمایش
| مورد | نتیجه | شاهد |
|---|---|---|
| ردیف پزشک آزمایشی | **`suspended`** | `v4-final-suspended-1440.png` — h1 «حساب پزشک موقتاً تعلیق شده است» |
| نام حساب مدیر | **`M.Mehdi Diaromidi`** | `v4-profile-name-final-1440.png` + `display=M.Mehdi Diaromidi` در url.txt |

## یادداشت فنی (بدون تغییر کد در این دور)
اصلاح clear/resolve از دور v3 در درخت کار است:
- `public/class-mhc-doctor-signup.php` — `collect_files` + `ajax_clear_doc`
- `includes/services/class-mhc-doctor-applications.php` — `resolve_files` بدون merge قدیمی هنگام apply/resubmit
- UI × در `page-signup.php` / `page-profile.php` + `club.js` / `club.css`
