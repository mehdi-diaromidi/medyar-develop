# گزارش فاز ۰۳ — داشبورد پزشک، در دسترس بودن، لینک معرفی و دعوت پیامکی
وضعیت: آمادهٔ بازبینی
تاریخ و ساعت: ۲۰۲۶-۱۲-۰۴ ~۰۲:۳۵ Asia/Tehran

نسخهٔ افزونه: `0.1.2`. commit/push نشده (منتظر APPROVED).

## ۱. چه ساختم
- **D-03** داشبورد پزشک با خوشامد واقعی، ۴ کاشی آمار (فعلاً صفر)، لیست‌های خالی با راهنما، کارت وضعیت + سوییچ، لینک کپی، امتیاز خالی
- REST `POST mhc/v1/doctor/me/available` + JS سوییچ (برگشت در خطا، `navigator.onLine`، همگام‌سازی `localStorage` کلید `mhcDoctorAvailable`)
- **D-07** صفحهٔ معرفی بیمار: لینک + کپی، فرم SMS، شمارندهٔ روزانه، غیرفعال‌سازی در سقف، جدول دعوت‌ها
- REST `POST mhc/v1/doctor/me/invite-sms` + سرویس `MHC_Invites` (سقف روزانه، تکراری همان روز، نرمال‌سازی موبایل)
- **P-02** لندینگ واقعی `/bp/<CODE>` (به‌جای placeholder)، کارت پزشک، روند ۴ مرحله، شروع ثبت‌نام / ورود
- اتصال کلیک: رکورد `mhc_invites` + کوکی امضاشدهٔ HttpOnly `mhc_ref` (۷ روز) + user meta در صورت لاگین
- SMS رویدادهای `patient_invited` و `doctor_patient_registered` (متن/کاتالوگ؛ هوک ثبت‌نام بیمار برای فاز ۴)
- فرض A-02-1: پزشک non-approved ⇒ لینک مؤدبانه بی‌اثر

## ۲. فایل‌ها
| فایل | جدید/تغییر | توضیح یک‌خطی |
|---|---|---|
| `includes/services/class-mhc-invites.php` | جدید | لینک، SMS روزانه، کلیک، کوکی `mhc_ref` |
| `includes/rest/class-mhc-rest.php` | جدید/تکمیل | namespace `mhc/v1` + helper پاسخ |
| `includes/rest/class-mhc-rest-doctor.php` | جدید | `/doctor/me/available` و `/invite-sms` |
| `public/views/doctor/page-dashboard.php` | تغییر | D-03 کامل |
| `public/views/doctor/page-invite.php` | جدید | D-07 |
| `public/views/public/page-invite-landing.php` | جدید | P-02 |
| `public/class-mhc-rewrite.php` | تغییر | `handle_invite` + `record_click` |
| `public/class-mhc-pages.php` | تغییر | URLهای invite/panel |
| `public/class-mhc-assets.php` | تغییر | enqueue `mhcPublic` روی پنل |
| `assets/js/club.js` / `assets/css/club.css` | تغییر | سوییچ، کپی، فرم SMS |
| `includes/class-mhc-plugin.php` / autoloader / bootstrap | تغییر | boot Invites + REST |
| `includes/domain/class-mhc-doctor-fields.php` | تغییر جزئی | کمکی نمایش شهر |
| `includes/services/class-mhc-sms.php` | از قبل | رویدادهای دعوت در کاتالوگ |
| `docs/bp-club/cursor/reports/PHASE-03/*` | جدید | اسکرین/شواهد CDP |
| `docs/bp-club/cursor/reports/PHASE-03-PLAN.md` | از قبل | طرح ≤۱۵ خط |

MNS: هیچ پچ جدیدی روی `medyar-nursing-services` زده نشد.

## ۳. پذیرش بریف
| بند | وضعیت | شاهد |
|---|---|---|
| D-03 شبیه موکاپ ۱۴۴۰/۳۷۵ | ✅ | `PHASE-03/D-03-1440.png`, `D-03-375.png` **[تأییدشده]** |
| D-07 لینک+SMS+سقف | ✅ | `D-07-1440.png`, `D-07-375.png`, `D-07-at-limit-*` (۱۰ از ۱۰، دکمه غیرفعال) **[تأییدشده]** |
| P-02 کارت پزشک + روند | ✅ | `P-02-1440.png`, `P-02-375.png` — تأییدشده / شروع ثبت‌نام **[تأییدشده]** |
| سوییچ رفرش ⇒ همان وضعیت | ✅ | REST نرمال‌سازی OFF→UI ON؛ بعد از رفرش `در دسترس هستم` (`toggle_persist`) **[تأییدشده]** |
| قطع شبکه ⇒ برگشت + خطا | ✅ | `toggle_offline`: hint «ثبت نشد، دوباره تلاش کنید.» + `is-error`؛ `D-03-offline-fail-1440.png` **[تأییدشده]** |
| دو تب / همگام storage | ✅ | `toggle_tab_sync.synced=true` با `StorageEvent` روی `mhcDoctorAvailable` **[تأییدشده]** |
| پیامک یازدهم رد سروری | ✅ | UI در سقف؛ `POST …/invite-sms` ⇒ HTTP **429** (`e2e-evidence.json` → `sms`) **[تأییدشده]**؛ بدنه روی develop به‌صورت HTML لایهٔ میانی برگشت (نه JSON MHC) |
| مهمان + واردشده ⇒ اتصال/`mhc_ref` | ✅ | لاگین: `mhc_ref` HttpOnly؛ مهمان پروفایل موقت: `P-02-guest-1440.png` + کوکی **[تأییدشده]** |
| کد اشتباه ⇒ پیام | ✅ | `P-02-bad-1440/375` «این لینک دعوت معتبر نیست» **[تأییدشده]** |
| پزشک تعلیق‌شده ⇒ پیام مؤدبانه | ✅ | تعلیق ادمین سپس `/bp/DR-W998B/`؛ `P-02-suspended-1440.png` + `p02_suspended.polite` **[تأییدشده]** |
| SMS log_only متن دعوت | ✅ | `admin-sms-log-1440.png`؛ رویداد `patient_invited` **[تأییدشده]** |

## ۴. تست‌ها
- **lint:** `php -l` روی ۱۲ فایل PHP فاز ۰۳ ⇒ بدون syntax error (خروجی در لاگ دیپلوی ترمینال).
- **دیپلوی:** `deploy.ps1` فقط به develop — bootstrap، autoloader، plugin، invites، REST، rewrite، pages، dashboard/invite/landing views، club.js/css، assets، doctor-fields.
- **سلامت سایت:** `home-1440.png`, `wp-admin-1440.png` باز شدند. noticeهای ParseError بک‌اند MNS روی wp-admin همچنان هست (خارج از دامنهٔ MHC؛ پچ نشد).
- **صفحه‌ها:**

| کد | ۱۴۴۰ | ۳۷۵ | روش ۳۷۵ |
|---|---|---|---|
| D-03 | ✅ | ✅ | CDP `Emulation.setDeviceMetricsOverride` width 375 |
| D-07 | ✅ | ✅ | همان |
| D-07 at-limit | ✅ | ✅ | همان |
| P-02 | ✅ | ✅ | همان |
| P-02 bad | ✅ | ✅ | همان |
| P-02 guest | ✅ | — | پروفایل موقت Chrome |
| P-02 suspended | ✅ | — | بعد از `mhc_doctor_suspend` |
| P-01 / profile / home / wp-admin | ✅ | — | رگرسیون |

- **سناریوها:** سوییچ، آفلاین، SMS سقف، مهمان/لاگین، کد بد، تعلیق؛ پزشک نهایی دوباره `تأییدشده` / `DR-W998B`.
- **امنیت:** `POST /doctor/me/available` با `credentials:'omit'` ⇒ **401** **[تأییدشده]**.
- **پیامک‌ها (log_only):**  
  `patient_invited`: «مهدی تست‌پزشک عزیز، پزشک شما را به باشگاه فشار خون مدیار دعوت کرده است.» + `https://develop.medyarco.com/bp/DR-W998B/?mhc_i=…` — حالت `log_only`.  
  `doctor_patient_registered`: در کاتالوگ/تنظیمات هست؛ ارسال واقعی در فاز ۴ (ثبت‌نام بیمار) — این فاز هوک صدا زده نمی‌شود **[فرض بریف]**.
- **رگرسیون:** `P-01-1440.png`, `doctor-profile-1440.png`.
- **شواهد خام:** `PHASE-03/e2e-evidence.json`, `acceptance-run.log`.
- **خطاهای کنسول/لاگ:** noticeهای شکستهٔ MNS روی wp-admin؛ فرانت باشگاه بدون fatal.

## ۵. آنچه انجام نشد یا تست نشد
- ریست شمارنده با «ساعت آزمایشی» به فردا (در UI سقف امروز تأیید شد؛ جابه‌جایی clock این دور اجرا نشد)
- دو تب واقعی کنار هم در دو پنجره (همگام با `StorageEvent` شبیه‌سازی شد)
- ظاهر موکاپ پیکسل‌پرفکت با PNG طرح کنار هم در این گزارش مقایسهٔ بصری کیفی است؛ اختلاف عمدی: آمار/لیست‌ها خالی تا فاز ۴

## ۶. ریسک‌ها و پیشنهادها برای فاز بعد
- پاسخ HTTP 429 مسیر invite-sms روی develop گاهی با `Content-Type: text/html` (صفحهٔ خطا) به‌جای JSON MHC می‌آید؛ کد افزونه `WP_REST_Response` JSON برمی‌گرداند — احتمالاً لایهٔ میانی سرور. UI و شمارش DB درست‌اند.
- noticeهای MNS روی wp-admin بازبینی ادمین را شلوغ می‌کنند.
- فاز ۴ باید `notify_doctor_patient_registered` را هنگام عضویت بیمار صدا بزند و دوره بسازد.

## ۷. سؤال‌های باز
- مورد جدیدی در `questions/` برای این فاز ثبت نشد.
