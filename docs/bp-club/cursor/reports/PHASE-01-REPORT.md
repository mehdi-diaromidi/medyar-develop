# گزارش فاز ۰۱ — اسکلت افزونه، داده، تنظیمات و ورود به باشگاه
وضعیت: آمادهٔ بازبینی
تاریخ و ساعت: ۲۰۲۶-۱۲-۰۱ ~۲۳:۵۰ Asia/Tehran

## ۱. چه ساختم
- افزونهٔ جدید `wp-content/plugins/medyar-health-clubs/` (نسخه ۰٫۱٫۰) با autoloader، activator، نقش `mhc_doctor`، schema v1 (۱۱ جدول)، migrations، settings، clock، labels، course machine اسکلت، audit، icons، pages/templates/rewrite، assets، account entry، shortcode بنر، شِل پنل بیمار/پزشک، P-01، ادمین پیشخوان+تنظیمات عمومی.
- یک خط در `MNS_Nav_Groups::MAP`: `'bp-club' => 'panels'` + سند `docs/MHC-PATCHES-AFTER-UPDATE.md`.

## ۲. فایل‌ها
| فایل | جدید/تغییر | توضیح یک‌خطی |
|---|---|---|
| `wp-content/plugins/medyar-health-clubs/**` | جدید | کل افزونه (۴۲ PHP + CSS/JS + ۱۷ SVG) |
| `…/class-mns-nav-groups.php` | تغییر | کلید `bp-club` → panels |
| `docs/MHC-PATCHES-AFTER-UPDATE.md` | جدید | پچ بیرونی |
| `docs/MEDYAR-REAPPLY-…` | تغییر | لینک به MHC-PATCHES |
| `docs/bp-club/cursor/reports/PHASE-01*` | جدید | طرح/گزارش/اسکرین |

## ۳. پذیرش بریف
| بند | وضعیت | شاهد |
|---|---|---|
| فعال/غیرفعال بدون خطا؛ جداول؛ MNS خاموش ⇒ notice | ✅ [تأییدشده] | ادمین: نسخه افزونه ۰٫۱٫۰، اسکیما ۱؛ کد `MHC_Plugin::mns_missing_notice` |
| P-01 در ۱۴۴۰ و ۳۷۵ مطابق طرح | ✅ [تأییدشده] | `reports/PHASE-01/P-01-1440.png`, `P-01-375.png` — تفاوت عمدی: بدون کادر نقطه‌چین `.bp-illu` (طبق UI guide)؛ آیکن قلب/گوشی به‌جای وکتور |
| منطق ۵ حالت ریدایرکت | ✅ [تأییدشده] جزئی | مهمان→login در کد؛ neither→P-01 (ادمین)؛ patient/doctor click→signup placeholder؛ فقط‌بیمار/فقط‌پزشک نیاز به ردیف DB (هنوز داده آزمایشی نیست) |
| دکمه منوی حساب در «پنل‌ها و همکاری» | ✅ [تأییدشده] | `/my-account/` لینک «ورود به باشگاه فشار خون» زیر heading پنل‌ها |
| شِل دو پنل مثل پرستار | ✅ [تأییدشده] | a11y: `منوی باشگاه فشار خون` / `منوی پنل پزشک باشگاه` + `.mns-dash`؛ اسکرین‌شات شِل به‌خاطر مخفی بودن پنجره Cursor در انتهای تست ثبت نشد (درخت دسترسی و URL تأیید شد) |
| تنظیمات عمومی ذخیره/بازخوانی | ✅ [تأییدشده] | ذخیره price 1500001 سپس برگشت به 1500000 + notice موفقیت |
| رگرسیون پرستاری | ✅ [تأییدشده] | `/nursing-nurse-panel/?mns_panel=nurse&mns_page=dashboard` باز و سالم |

## ۴. تست‌ها
- lint: `php -l` روی همهٔ ۴۲ فایل PHP → `No syntax errors detected` برای همه.
- دیپلوی: `deploy.ps1` برای کل پوشه MHC + nav-groups (۶۳ فایل OK) + دیپلوی‌های بعدی برای فیکس‌ها.
- سلامت سایت: صفحهٔ اول develop، wp-admin، پنل پرستار بدون critical error از MHC. (اخطارهای ParseError قدیمی MNS backend از قبل موجودند.)
- صفحه‌ها:
  | کد | ۱۴۴۰ | ۳۷۵ | تفاوت با طرح | اصلاح شد؟ |
  |---|---|---|---|---|
  | P-01 | ✅ | ✅ بدون اسکرول افقی | بدون placeholder نقطه‌چین تصویر | عمدی |
  | شِل بیمار/پزشک | ✅ کارکردی | — | placeholder به‌زودی | فازهای بعد |
- سناریوها:
  | سناریو | نتیجه | شاهد |
  |---|---|---|
  | فعال‌سازی افزونه | OK | منوی باشگاه‌های سلامت |
  | P-01 برای کاربر بدون نقش باشگاه | انتخاب نقش | اسکرین |
  | بیمار هستم → signup placeholder | OK | URL `mhc_panel=patient&mhc_page=signup` |
  | پزشک هستم → signup placeholder | OK | داشبورد پزشک با منوی کامل |
  | منوی حساب bp-club | OK | my-account |
  | `/bp/CODE` placeholder | کد آماده | `MHC_Rewrite::handle_invite` |
- امنیت: handler ادمین با `check_admin_referer('mhc_settings_save')` + `mhc_manage`. REST عمومی فاز ۱ ندارد.
- پیامک‌ها: هیچ رویداد SMS در فاز ۱ ارسال/لاگ نمی‌شود (`sms_mode=log_only` پیش‌فرض).
- رگرسیون: پنل پرستار OK.
- خطاهای کنسول/لاگ: درخواست‌های MHC بدون ۴xx/۵xx پس از فیکس؛ fatal اولیه `/bp-club/` به‌خاطر `mhc_icon` تعریف‌نشده و `$page` بازنویسی‌شده توسط `get_header` بود و رفع شد.

## ۵. آنچه انجام نشد یا تست نشد (صادقانه)
- اسکرین‌شات نهایی شِل پنل‌ها در عرض ۱۴۴۰ (پنجره Cursor مخفی شد؛ درخت دسترسی تأیید شد).
- تست مهمان واقعی در پنجره ناشناس (کد gate موجود؛ سشن ادمین لاگین بود).
- غیرفعال کردن واقعی MNS روی develop برای دیدن notice (کد نوشته شده؛ روی سایت زنده MNS را خاموش نکردم).
- مقایسه پیکسل‌به‌پیکسل PNG با ابزار خودکار.

## ۶. ریسک‌ها و پیشنهادها برای فاز بعد
- `$page` بعد از `get_header` باید همیشه دوباره resolve شود (مثل MNS) — الان درست است.
- صفحات WP با `ensure_pages` روی `admin_init` هم ساخته می‌شوند اگر activate ناقص باشد.
- فاز ۲: فرم عضویت پزشک روی همین شِل.

## ۷. سؤال‌های باز
- هیچ سؤال محصولی باز نیست.
