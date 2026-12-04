# گزارش فاز ۱۰ — تست سرتاسری، صیقل و تحویل
وضعیت: آمادهٔ بازبینی
تاریخ و ساعت: 2026-12-05 01:11 (+03:30)

## ۱. چه ساختم
- مستندات تحویل در `medyar-health-clubs/docs/`: `README.md`, `DEPLOY.md`, `IMAGES.md`
- دادهٔ نمایشی develop-only: `MHC_Demo` + منوی «داده‌های نمایشی» (`page=mhc-demo`)
- اسلات تصویر `waiting-doctor` در P-04b
- `aria-live="polite"` روی خطاهای تصمیم پزشک (D-05) و نسخه (D-06)
- نسخهٔ افزونه ⇒ **`1.0.0`**
- گالری دیداری CDP (بخشی از ۲۴ صفحه) + مقایسه کنار PNG در `reports/PHASE-10/`
- فهرست فایل‌های افزونه برای دیپلوی: `reports/PHASE-10/_plugin_files.txt` (۱۲۱ فایل غیر از docs)

## ۲. فایل‌ها
| فایل | جدید/تغییر | توضیح |
|---|---|---|
| `medyar-health-clubs.php` | تغییر | Version / `MHC_VERSION` = 1.0.0 |
| `includes/services/class-mhc-demo.php` | جدید | ساخت/حذف دادهٔ نمایشی (فقط develop) |
| `includes/class-mhc-autoloader.php` | تغییر | map برای `MHC_Demo` |
| `includes/class-mhc-plugin.php` | تغییر | `MHC_Demo::boot()` |
| `public/views/patient/page-course.php` | تغییر | `waiting-doctor` picture |
| `public/views/doctor/page-course.php` | تغییر | aria-live روی decision-err |
| `public/views/doctor/page-rx.php` | تغییر | aria-live روی rx-err |
| `docs/README.md` · `DEPLOY.md` · `IMAGES.md` | جدید | مستندات تحویل |
| `docs/bp-club/cursor/reports/PHASE-10-PLAN.md` | جدید | برنامهٔ فاز |
| `docs/bp-club/cursor/reports/PHASE-10/*` | جدید | شواهد CDP / JSON |

## ۳. پذیرش بریف
| بند | وضعیت | شاهد |
|---|---|---|
| مستندات README/DEPLOY/IMAGES | ✅ **[تأییدشده]** | مسیرهای بالا + دیپلوی OK |
| نسخه 1.0.0 | ✅ **[تأییدشده]** | هدر افزونه + ثابت؛ دیپلوی‌شده |
| دادهٔ نمایشی ادمین | ✅ **[تأییدشده]** (صفحه) | `demo_page.ok=true` در `_e2e.json` وقتی ادمین بود؛ ساخت/حذف بعد از قطع نشست ادمین تکرار نشد |
| گالری دیداری ۲۴ صفحه | ⚠️ ناقص | شات‌های L-01,P-01..P-03b,P-10,P-12,D-01..D-04,D-07..D-09,P-04b,P-05 + compare-*؛ کمبود: P-04/P-06/P-07/P-08/P-09/P-11/D-05/D-06 (وضعیت دوره در DB کافی نبود / سوئیچ نقش شکست) |
| موبایل ۳۷۵/۷۶۸ | ✅ جزئی | همان شات‌های موجود؛ `hscroll:false` در چک‌های صفحه |
| سه سناریوی سرتاسری A/B/C | ❌ ناتمام | قطع نشست ادمین + WAF روی `/wp-admin` و بخشی از REST؛ جزئیات §۵ |
| دسترس‌پذیری کیبورد | ⚠️ جزئی | P-03: ۱۳۶ focusable + labels؛ D-05/D-06 aria-live اضافه‌شد؛ پیمایش کامل کیبورد با ادمین تکرار نشد |
| امنیت REST/handler | ⚠️ جزئی | مهمان `GET …/slots` ⇒ **401** (`_e2e.json` / `_front_continue.json`)؛ فهرست permission در §۴؛ تست متقاطع بیمار دیگر بعد از logout ناقص (WAF 403 روی REST) |
| کارایی / N+1 | ⚠️ کدخوانی | بدون Query Monitor (ادمین قطع)؛ List_Tableها صفحه‌بندی‌شده‌اند — اندازه‌گیری زمان/کوئری ثبت نشد |
| حذف کد موقت | ✅ | grep بدون `error_log`/`probe` داخل افزونه |

## ۴. تست‌ها
- **lint:** `php -l` روی همهٔ PHPهای افزونه — بدون خطای syntax (از جمله `class-mhc-demo.php`)
- **دیپلوی:**  
  `medyar-health-clubs.php`, `class-mhc-autoloader.php`, `class-mhc-plugin.php`, `class-mhc-demo.php`, `page-course.php`, `page-course.php`(doctor), `page-rx.php`, `docs/*`
- **سلامت سایت (فرانت):** صفحهٔ اول و لندینگ باز می‌شوند — `front-home-1440.png`, `front-L-01-1440.png`
- **سلامت wp-admin:** در ابتدای `_e2e.py` با کاربر `M.Mehdi Diaromidi` OK (`health-admin-1440.png`)؛ **بعداً** سوئیچ کاربر + WAF ⇒ `/wp-admin` = Upstream 403 (IP گزارش‌شده DE)
- **صفحه‌ها:** جدول شات‌ها در پوشهٔ `PHASE-10/`؛ compare-* برای موارد گرفته‌شده
- **امنیت — فهرست REST (`mhc/v1`) و permission:**

| مسیر | متد | permission |
|---|---|---|
| `courses/{id}/intake` · `schedule` · `schedule-preview` · `slots` · `slots/{id}/record` · `start-phase2` · `start-repeat` · `rate` · `courses/new` | POST/GET | `perm_patient` (لاگین) |
| `courses/{id}/pay` · `pay-wallet` · `pay-test` | POST | `perm_patient` |
| `payments/return` | GET | `__return_true` (بازگشت درگاه) |
| `doctor/me/available` · `invite-sms` · `courses/{id}/decision` · `seen` · `write-rx` | POST | `perm_approved_doctor` |

Handlerهای `admin_post_*` با `check_admin_referer` (close/reassign/settings/tick/demo/signup…).

- **پیامک:** `sms_mode` طبق قواعد باید `log_only` بماند؛ متن انقضا در این دور به‌خاطر قطع ادمین از تب تنظیمات خوانده نشد.
- **رگرسیون:** لندینگ + P-01/P-02/P-03 از گالری؛ پنل پرستاری در این دور جدا شات نشد (تمرکز روی باشگاه).

## ۵. آنچه انجام نشد یا تست نشد (صادقانه)
1. **سناریوهای A/B/C کامل با ساعت آزمایشی** — بعد از `switch_to_user(83)` بازگشت به ادمین شکست؛ نشست روی کاربر فرانت `0901…` ماند؛ سپس WAF برای `/wp-admin` و `/wp-login.php` و بخشی از `/wp-json/` خطای Upstream 403/404 داد. بدون ادمین: tick کران، بستن دوره، لاگ SMS، سوئیچ پزشک ممکن نشد.
2. **پرداخت کیف‌پول واقعی مسیر کامل تا واریز سهم** در این دور اجرا نشد (نیاز pay-test/admin).
3. **Query Monitor / شمارش کوئری.**
4. **شات‌های کمبود وضعیت‌های دوره** (P-04/P-06/P-07/P-08/P-09/P-11/D-05/D-06) — در `course_map` فقط `awaiting_doctor=43` و `intake=44` بود.
5. ساخت/حذف دادهٔ نمایشی end-to-end بعد از قطع ادمین تکرار نشد (صفحه وقتی ادمین بود دیده شد).

## ۶. ریسک‌ها و پیشنهادها
- برای ادامه: یک‌بار **ورود مجدد ادمین** در Chrome پروفایل `mhc-shots-profile` (پورت 9533) و در صورت نیاز اجازهٔ IP در WAF؛ بعد اسکریپت `_e2e_v2.py` / `_fix_session.py` سناریوها را تمام می‌کند.
- WAF روی `wp-login`/`wp-admin` با Ray ID در `_probe_sites` / `_check_login` ثبت شد.

## ۷. سؤال‌های باز
→ برای بازیابی نشست ادمین در CDP نیاز به اقدام دستی روی مرورگر develop است (رمز در مخزن خوانده/استفاده نشد).
