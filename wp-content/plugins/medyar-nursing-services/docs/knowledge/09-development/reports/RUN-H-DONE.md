# RUN-H DONE — پایه‌ها + سفارش‌ها + پیشخوان (+ بازبینی Q-6…Q-10)

زمان: 2026-11-22 · commit/push/deploy: **نه** (ناظر)

## کارت‌ها
| کارت | گزارش | وضعیت کد |
|------|--------|----------|
| T-H.1 | `T-H.1.md` | schema v5 audit/notes، label/fail/hydrate، selftest AC-H-* |
| T-H.2 | `T-H.2.md` | Orders_Table views/filters/bulk/CSV + فیلتر شمسی |
| T-H.3 | `T-H.3.md` | جزئیات دوستونه + edit تاریخ/بازه + essentials |
| T-H.4 | `T-H.4.md` | بورد تخصیص دوپنلی + AJAX |
| T-H.5 | `T-H.5.md` | ویزارد تلفنی چندخدمتی |
| T-H.6 | `T-H.6.md` | پیشخوان عملیاتی + WP widget |

## بازبینی ناظر
| Q | موضوع | پاسخ |
|---|--------|------|
| Q-6 | UTC→تهران | `A-6.md` — `from_utc` / `service_day` / AC-H-7 |
| Q-7 | جزئیات | `A-7.md` — phone، essentials، timeline، edit slot |
| Q-8 | بورد+تلفنی | `A-8.md` — منطقه، A-13 متن، AC-H-8/9 |
| Q-9 | لیست | `A-9.md` — فیلتر شمسی، CSV، AC-H-10 |
| Q-10 | پیشخوان | `A-10.md` — cancelled، alerts، AC-H-11 |

## Schema
- `MNS_Schema::LATEST = 5` → جداول `mns_audit`, `mns_notes`
- مهاجرت روی develop: ناظر قبلاً اجرا کرده [تأییدشده در Q-6]

## فرض‌های تأییدنشده (از RUN-H §۱)
1. لغو با مقصر؛ فقط پرستار ⇒ `cancel_counts_for_nurse=1` [فرض]
2. reassign دلیل اجباری [فرض]
3. ویرایش ادمین فقط submitted/assigned؛ بدون SMS بیمار [فرض]/باز]
4. مبلغ پیشنهادی فاکتور = میانگین بازه گرد به ۱۰٬۰۰۰ [فرض]
5. آستانه‌های `admin_alert_unassigned_min` / `admin_alert_late_min` [فرض]

## Self-test گروه admin
- سناریوها: AC-H-1…11
- اجرا روی سرور پس از Q-10: **[تست نکردم]** — ناظر suite `admin` را بزند

## آنچه اجرا/تست نشد
- PHP محلی نیست
- پس از آخرین اصلاحات Q-10، رندر زنده پیشخوان **[تست نکردم]**
- deploy انجام نشد

## فایل‌های کلیدی برای دیپلوی
`admin/` (همه)، `assets/css/admin.css`, `assets/js/admin.js`, `includes/db/class-mns-schema.php`, `includes/db/class-mns-db.php`, `includes/services/class-mns-{audit,notes,admin-stats,orders}.php`, `includes/class-mns-{settings,autoloader,selftest-admin,selftest-scenarios}.php`, `public/class-mns-assets.php`
