# گزارش فاز ۰۱ — v2 (پاسخ به CHANGES)
وضعیت: آمادهٔ بازبینی مجدد
تاریخ: ۲۰۲۶-۱۲-۰۲ ~۰۰:۱۵ Asia/Tehran

فقط موارد اجباری `PHASE-01-REVIEW.md`.

## باگ‌ها ۱–۵
| # | اصلاح | شاهد |
|---|---|---|
| 1 | `migrate_v2()`: `invite_code` → `DEFAULT NULL` + `''`→NULL | `class-mhc-migrations.php`؛ ادمین: **نسخهٔ اسکیما: 2** |
| 2 | UNIQUE `(club,user_id)` به‌جای `user_id`؛ کوئری‌های Access با `club='bp'` | همان migration + `class-mhc-access.php` |
| 3 | `MNS_Assets::enqueue_public()` سپس `club.css`/`club.js`؛ `nurse-rules` با filemtime | `class-mhc-assets.php` |
| 4 | لندینگ از `mark_uncacheable` خارج شد؛ فقط قالب‌های پنل | `MHC_Access::mark_uncacheable` |
| 5 | `ensure_pages`: قالب بیگانه را عوض نمی‌کند؛ transient + notice | `MHC_Pages::ensure_pages` / `maybe_conflict_notice` |

Schema در پیشخوان باشگاه‌ها: **2**. MNS تغییر نکرد.

## شواهد ۶–۹
### ۶) P-01 دوباره در ۱۴۴۰×۹۰۰ و ۳۷۵×۸۱۲
- `reports/PHASE-01/P-01-1440.png` → **1440×900**
- `reports/PHASE-01/P-01-375.png` → **375×812**
- اسکرول افقی در iframe ۳۷۵: **ندارد** (اندازه‌گیری `scrollWidth <= clientWidth`).

### ۷) شِل بیمار / پزشک کنار پرستار
| فایل | اندازه |
|---|---|
| `patient-shell-1440-closed.png` / `…-open.png` | 1440×900 |
| `patient-shell-375-closed.png` / `…-open.png` | 375×812 |
| `doctor-shell-1440-closed.png` / `…-open.png` | 1440×900 |
| `doctor-shell-375-closed.png` / `…-open.png` | 375×812 |
| `nurse-shell-1440.png` / `nurse-shell-375.png` | 1440×900 / 375×812 |

روی دسکتاپ سایدبار همیشه باز است؛ بنابراین `*-1440-open` با closed یکسان است. تفاوت closed/open روی ۳۷۵ با کلیک «باز کردن منو» ثبت شد. منوها: `منوی باشگاه فشار خون` / `منوی پنل پزشک باشگاه` / `منوی پنل پرستار`.

### ۸) مهمان → ورود
بدون کوکی (curl + Chrome headless):

| درخواست | Location / URL نهایی |
|---|---|
| `/bp-club/` | `https://develop.medyarco.com/?login=1&redirect_to=https%3A%2F%2Fdevelop.medyarco.com%2Fbp-club%2F` |
| `/bp-club/?mhc_panel=doctor&mhc_page=dashboard` | `…/?login=1&redirect_to=…%2Fbp-club%2F%3Fmhc_panel%3Ddoctor%26mhc_page%3Ddashboard` |

فایل‌ها: `guest-redirect-*.url.txt` + `guest-redirect-*.png`.

### ۹) ParseError پرستاری (نقل دقیق از notice ادمین؛ فایل MNS دست نخورد)
منبع: `/wp-admin/admin.php?page=mhc-clubs` — notice «خطا در بارگذاری ماژول‌های بک‌اند MNS». روی دیسک `php -l` تمیز است؛ این‌ها لاگ/کش خطای قدیمی‌اند:

1. `orders` — ParseError — Unclosed '(' — `class-mns-admin-stats.php:1061` — 1405-09-02 03:55:42
2. `nurses` — ParseError — Unclosed '{' on line 78 — `class-mns-care-landing.php:266` — 1405-09-03 01:19:01
3. `files` — ParseError — Unclosed '(' — `class-mns-files.php:48` — 1405-09-04 21:00:00
4. `orders` — ParseError — Unclosed '(' — `class-mns-execution.php:360` — 1405-09-05 19:43:35
5. `domain` — ParseError — Unclosed '{' on line 29 — `class-mns-availability.php:44` — 1405-09-05 20:00:26
6. `orders` — ParseError — Unclosed '(' — `class-mns-patient-orders-api.php:226` — 1405-09-05 21:06:32
7. `orders` — Error — Class "MNS_Admin_Finance" not found — `class-mns-backend-orders.php:54` — 1405-09-05 21:18:51
8. `settings` — ParseError — Unterminated comment starting line 366 — `class-mns-admin-settings.php:366` — 1405-09-06 01:19:50
9. `catalog` — Error — Class "MNS_Admin_Services" not found — `class-mns-backend-catalog.php:17` — 1405-09-06 03:16:35
10. `selftest` — Error — Failed opening required `…/class-mns-backend-selftest.php` — `class-mns-backend.php:215` — 1405-09-06 22:48:06
11. `orders` — Error — Class "MNS_Admin_Dev_Hub" not found — `class-mns-backend-orders.php:60` — 1405-09-06 22:48:06
12. `settings` — ParseError — Unclosed '{' on line 269 — `class-mns-admin-settings.php:271` — 1405-09-07 05:04:38
13. `settings` — ParseError — unexpected string content `"<p class="mns-sms-copy"><butto..."` — `class-mns-admin-settings.php:1061` — 1405-09-07 05:13:00
14. `nurses` — ParseError — Unclosed '(' on line 464 — `class-mns-sms.php:498` — 1405-09-07 22:39:19
15. `nurses` — ParseError — Unclosed '(' — `class-mns-demo.php:147` — 1405-09-07 22:39:25

## تست / دیپلوی
- کد ۱–۵ از قبل روی develop دیپلوی شده؛ schema 2 تأیید شد.
- اسکرین‌شات‌های لاگین‌شده با سشن مدیر در Simple Browser (iframe با عرض دقیق) گرفته شد.
- ریدایرکت مهمان با درخواست بدون کوکی.

## یادداشت commit (بعد از APPROVED)
طبق review: `docs/MHC-PATCHES-AFTER-UPDATE.md` و `docs/MEDYAR-REAPPLY-PATCHES-AFTER-UPDATE.md` هم در commit این فاز بیایند.
