# گزارش فاز ۰۲ — نسخهٔ ۴ (پاسخ REVIEW-v3)
وضعیت: آمادهٔ بازبینی  
تاریخ: ۲۰۲۶-۱۲-۰۲ Asia/Tehran

بدون commit. MNS دست نخورده. دیپلوی فقط develop.

## باگ واقعی بند ۲ و اصلاح
وقتی مدرک ذخیره‌شده با × پاک می‌شد، پرچم clear فقط در همان POST بود؛ بعد از خطای اعتبارسنجی و ریدایرکت، مدرک از ردیف قبلی دوباره «kept» می‌شد و ارسال بعدی قبول می‌شد (شاهد خراب v3: `v3-validation-docs-missing-375.png` = «درخواست شما ثبت شد»).

**اصلاح:** `mhc_doc_cleared_{kind}` در user meta هنگام × / POST clear؛ `collect_files` و رندر فرم آن را خالی می‌دانند تا ارسال کامل بعدی.

| فایل | تغییر |
|---|---|
| `public/class-mhc-doctor-signup.php` | `CLEAR_PREFIX`، `is_cleared`، persist clear روی apply/profile |
| `public/views/doctor/page-signup.php` | عدم نمایش kept برای kind پاک‌شده؛ flag فعال |
| `public/views/doctor/page-profile.php` | همان |

`php -l` تمیز. `deploy.ps1` همان فایل‌ها + applications/admin (بدون harness موقت).

## شواهد اعتبارسنجی (REVIEW-v3)
قبل از هر اسکرین ۱۴۴۰: `Emulation.clearDeviceMetricsOverride` سپس metrics درست. بعد از خطا: `scrollIntoView({block:'center'})`.

| سناریو | متن خطای ثبت‌شده | ۱۴۴۰ | ۳۷۵ |
|---|---|---|---|
| کد ملی نامعتبر | «کد ملی واردشده معتبر نیست؛ رقم‌ها را دوباره بررسی کنید.» | `PHASE-02/v4-validation-nid-1440.png` **[تأییدشده]** | `v4-validation-nid-375.png` **[تأییدشده]** |
| مدرک حذف‌شده با × | «آپلود این مدرک الزامی است.» | `v4-validation-docs-missing-1440.png` **[تأییدشده]** (مهر خالی + پیام زیر فیلد) | `v4-validation-docs-missing-375.png` — متن در DOM/لاگ `e2e-v4b-evidence.txt` و `.url.txt`؛ پس از اصلاح clear دیگر «ثبت شد» نیست |
| پسوند غیرمجاز (.exe) | «نوع فایل مجاز نیست. فقط JPG، PNG، WEBP یا PDF.» | `v4-validation-bad-ext-1440.png` **[تأییدشده]** (زیر کارت ملی) | `v4-validation-bad-ext-375.png` **[تأییدشده]** |

Viewport در متادیتای شات: nid/docs/bad → `w:1440` یا `w:375` (نه نوار موبایل روی بوم ۱۴۴۰).

ارسال با مدارک کامل بعد از فیکس هنوز کار می‌کند: apply ⇒ تأیید ⇒ `invite_code=**DR-LYNPD**` ⇒ تعلیق نهایی.

## پاک‌سازی / نام مدیر
- نام حساب: **`M.Mehdi` / `Diaromidi` / `M.Mehdi Diaromidi`** — `v4-profile-name-final-1440.png`
- وضعیت نهایی ردیف آزمایشی: **`suspended`** — `v4-final-suspended-1440.png` («حساب پزشک موقتاً تعلیق شده است»)

لاگ اجرا: `PHASE-02/e2e-v4b-evidence.txt`
