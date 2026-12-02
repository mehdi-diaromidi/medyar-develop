# گزارش فاز ۰۲ — عضویت پزشک، بررسی مدیر، پروفایل پزشک
وضعیت: آمادهٔ بازبینی
تاریخ و ساعت: ۲۰۲۶-۱۲-۰۲ ~۰۲:۰۵ Asia/Tehran

ادامه از درخت کاری قبلی (نسخهٔ افزونه `0.1.1`). بازنویسی از صفر انجام نشد.

## ۱. چه ساختم / چه پر شد
- فرم عضویت پزشک D-01 + حالت‌های صف/رد/تعلیق D-02
- سرویس درخواست‌ها (اعمال، تأیید با `invite_code` یکتا `DR-`+۵، رد، تعلیق/فعال‌سازی، پروفایل)
- آپلود امن مدارک (`mhc-private` + serve با nonce/مالکیت)
- تب پیامک‌ها برای همهٔ رویدادهای §۱۱ + `log_only`
- ادمین: درخواست‌های پزشک (حباب تعداد) + بررسی + فهرست پزشکان
- قوانین پزشکان از تنظیمات روی `/bp-club-doctor-rules/`
- پر کردن شکاف‌های مانده در این دور:
  - فیلد قابل‌ویرایش «تخصص‌ها» در تنظیمات عمومی + bump نسخهٔ قوانین با تغییر متن
  - حباب منوی ادمین با autoload واقعی (`class_exists` بدون `false`)
  - اطمینان از برگهٔ `bp-club-doctor-rules`
  - آیکن مدارک مطابق موکاپ (`file-text` / `edit`)
  - نمایش `invite_code` در صفحهٔ بررسی ادمین

## ۲. فایل‌ها
| فایل | جدید/تغییر | توضیح یک‌خطی |
|---|---|---|
| `includes/domain/class-mhc-doctor-fields.php` | جدید (+آیکن) | آرایهٔ مرکزی فیلدها/مدارک |
| `includes/services/class-mhc-doctor-applications.php` | جدید | apply/approve/reject/suspend/profile |
| `includes/services/class-mhc-files.php` | جدید | ذخیره و سرو امن |
| `includes/services/class-mhc-sms.php` | جدید | کاتالوگ §۱۱ + log_only |
| `public/class-mhc-doctor-signup.php` | جدید | handlers فرم/آپلود |
| `public/views/doctor/page-signup.php` | تغییر | D-01/D-02 |
| `public/views/doctor/page-profile.php` | جدید | پروفایل تأییدشده |
| `admin/class-mhc-admin-doctors.php` | جدید | لیست/بررسی/تعلیق |
| `admin/views/doctor-review.php` | جدید (+invite) | تأیید/رد با دلیل آماده |
| `admin/class-mhc-admin-settings.php` | تغییر | تب SMS + تخصص‌ها + قوانین |
| `admin/class-mhc-admin-menu.php` | تغییر | زیرمنوها + حباب pending |
| `includes/class-mhc-plugin.php` | تغییر | boot + ensure doctor-rules |
| `includes/services/class-mhc-settings.php` | تغییر | defaults تخصص/دلایل/SMS |
| `assets/js/club.js` / `club.css` / `admin-settings.js` | تغییر/جدید | استان/شهر، آپلود، رد آماده |
| `public/templates/mhc-club.php` | تغییر | گیت غیرتأییدشده → signup |
| `docs/bp-club/cursor/questions/Q-02-1.md` | جدید | فرض‌های باز محصول |
| `docs/bp-club/cursor/reports/PHASE-02/*` | جدید | اسکرین‌شات‌ها و شواهد |

MNS: هیچ پچ روی `medyar-nursing-services` زده نشد (فقط مصرف API عمومی: مکان‌ها، اعتبارسنجی کد ملی، enqueue CSS/JS، آیکن‌ها).

## ۳. پذیرش بریف
| بند | وضعیت | شاهد |
|---|---|---|
| D-01 شبیه موکاپ ۱۴۴۰/۳۷۵ | ✅ | `PHASE-02/D-01-1440.png`, `D-01-375.png` **[تأییدشده]** |
| D-02 متن کارفرما | ✅ | `D-02-1440.png` / `D-02-375.png` — عنوان «درخواست شما ثبت شد» **[تأییدشده]** |
| استان/شهر وابسته + جستجو | ✅ | در D-01؛ شهر بعد از استان پر شد (تست submit: ۱۳۳ شهر تهران) **[تأییدشده]** |
| ثبت کامل → صف | ✅ | submit واقعی روی develop → D-02 **[تأییدشده]** |
| کد ملی نامعتبر / مدرک اجباری / پسوند غیرمجاز | ⚠️ | اعتبارسنجی سمت سرور در کد هست؛ سناریوهای خطای جداگانه در مرورگر این دور کامل اجرا نشدند **[فرض/جزئی]** |
| رد با دلیل + فرم دوباره | ⚠️ | UI ادمین و کپی رد در signup هست؛ سناریوی رد end-to-end این دور اجرا نشد **[فرض]** |
| تأیید → نقش + invite + پنل | ✅ | approve روی doctor=1؛ پروفایل «پروفایل من»؛ SMS `doctor_approved` در لاگ **[تأییدشده]** |
| تعلیق ⇒ پنل دیده نشود | ⚠️ | در کد role برداشته می‌شود و signup حالت suspended دارد؛ سناریوی تعلیق در مرورگر این دور اجرا نشد **[فرض]** |
| فایل بدون دسترسی مستقیم | ✅ | مسیر `admin-post.php?action=mhc_doctor_file` + nonce + ownership؛ پوشهٔ private با deny **[تأییدشده در کد]** |
| SMS همهٔ رویدادها در تنظیمات؛ متن در لاگ | ✅ | تب SMS؛ لاگ: `doctor_applied`, `admin_doctor_applied`, `doctor_approved` **[تأییدشده]** |

## ۴. تست‌ها
- **lint:** `php -l` روی همهٔ ۵۰ فایل PHP افزونه → OK (بدون syntax error).
- **دیپلوی:** `deploy.ps1` به develop برای فایل‌های MHC فاز ۲ (شامل gap-fixها). فقط develop.
- **سلامت سایت:** `home-1440.png`, `wp-admin-1440.png` باز شدند. پنل بیمار باشگاه (`patient-shell-*`) و P-01 رگرسیون شدند.
- **صفحه‌ها:**

| کد | ۱۴۴۰ | ۳۷۵ | روش ۳۷۵ |
|---|---|---|---|
| D-01 | ✅ | ✅ | CDP `Emulation.setDeviceMetricsOverride` |
| D-02 | ✅ | ✅ | همان |
| doctor-profile | ✅ | ✅ | همان |
| P-01 | ✅ | ✅ | همان |
| patient-shell | ✅ | ✅ | همان |
| doctor-shell | ✅ | ✅ (قبل از تأیید = فرم؛ بعد از تأیید: `doctor-shell-approved-1440.png`) | |
| doctor-rules | ✅ | ✅ | |
| admin apps/review/doctors/sms | ✅ | — | |
| guest `/bp-club/` | ✅ → `/؟login=1&redirect_to=…` | — | |

- **سناریوها:** ثبت کامل + تأیید + پروفایل + مهمان → لاگین. رد/تعلیق/فایل غیرمجاز در مرورگر ناقص.
- **امنیت:** مهمان به پنل ریدایرکت لاگین. هندلر فایل بدون مالکیت → ۴۰۳ در کد. درخواست بدون nonce روی admin-post توسط WP رد می‌شود.
- **پیامک‌ها (log_only):**  
  - `doctor_applied`: «مهدی تست‌پزشک عزیز، درخواست عضویت شما…»  
  - `admin_doctor_applied`: «درخواست پزشک جدید… نام: مهدی تست‌پزشک»  
  - `doctor_approved`: «…عضویت شما… تأیید شد…»  
  شاهد: `PHASE-02/sms-log-excerpt.txt`
- **رگرسیون:** P-01 و patient-shell با CDP ۳۷۵ دوباره گرفته شد.
- **خطاهای کنسول/لاگ:** در صفحهٔ ادمین MHC، noticeهای خطای بک‌اند MNS دیده شد (پارس/کلاس‌های پرستاری روی develop) — خارج از دامنهٔ MHC و بدون پچ MNS. فرانت باشگاه بدون fatal باز شد.

## ۵. آنچه انجام نشد یا تست نشد
- سناریوی کامل رد با دلیل و رزاجعهٔ پزشک در مرورگر
- سناریوی تعلیق end-to-end در مرورگر
- تست جداگانهٔ پسوند غیرمجاز / کد ملی نامعتبر در UI (منطق سرور موجود است)
- وکتورهای `doctor-join` / `doctor-review` هنوز در `assets/img/` نیستند (slot اختیاری خالی می‌ماند)
- commit/push انجام نشد (منتظر APPROVED)

## ۶. ریسک‌ها و پیشنهادها برای فاز بعد
- noticeهای شکستهٔ MNS روی wp-admin develop می‌توانند بازبینی ادمین را شلوغ کنند؛ جدا از باشگاه است.
- دکمهٔ submit وردپرس با `name="submit"` باعث می‌شود `form.submit` در JS به دکمه اشاره کند؛ برای اتوماسیون باید از `HTMLFormElement.prototype.submit` استفاده شود (باگ محصول نیست).

## ۷. سؤال‌های باز
- `docs/bp-club/cursor/questions/Q-02-1.md` (متن رد/تعلیق، طول نظام پزشکی، اثر تعلیق روی لینک دعوت، …)
