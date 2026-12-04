# گزارش فاز ۱۰ — دور سوم (ابزارمحور)
وضعیت: آمادهٔ بازبینی
تاریخ و ساعت: 2026-12-05 01:54 (+03:30)

## ۱) ابزارهای ساخته‌شده (طبق دستور «هر محدودیت ⇒ ابزار»)
مسیر: `docs/bp-club/cursor/tools/`

- `session_guard.py` — تضمین نشست ادمین در Chrome:9533 و login مجدد از `C:\Users\M.Mehdi\.mhc\develop.env`
- `as_user.py` — سوییچ به uid، بازکردن URL، اسکرین، بازگشت امن به ادمین
- `shot.py` — اسکرین با selector اجباری هر کد صفحه
- `srv.py` — آپلود PHP موقت، اجرای remote، جمع‌آوری JSON، و چک حذف
- `waf_retry.py` — retry هوشمند روی پاسخ‌های Upstream
- `check_errors.py` — جمع‌آوری خطاهای JS + `debug.log` از مسیر server-side
- `cdp_lib.py` — کتابخانه‌ی مشترک CDP
- `e2e_driver_payload.php` — driver سمت‌سرور سناریوها/امنیت با `rest_do_request`

همهٔ ابزارها با `--help` اجرا و تست شدند.

## ۲) خروجی سناریوها با driver سمت سرور
### سناریو A
فایل شاهد: `reports/PHASE-10/e2e-A.json`
- دوره جدید: `course_id=45`
- پرداخت (شبیه‌سازی انتقال به intake): OK
- intake: OK
- schedule: OK
- ثبت ۷/۸ نوبت با REST (`slots/{id}/record`): OK
- `write-rx`: OK (`status=prescribed`, `number=MDY-1405-100001`)
- `start_phase2`: OK
- نتیجه: تا اینجا پیش رفته؛ اما `seen`/`close`/`rate` در همین run هنوز به شرط نهایی نرسیده‌اند و وضعیت نهایی `monitoring` مانده است.

### سناریو B
فایل شاهد: `reports/PHASE-10/e2e-B.json`
- دوره جدید: `course_id=51`
- تصمیم «دو روز دیگر» (`repeat_pending`): OK
- `start_repeat`: OK (`monitoring`)
- شاخه‌ی «مراجعه حضوری» در این run کامل نشده (به‌خاطر open-course policy و وضعیت بین‌مرحله‌ای).

### سناریو C
فایل شاهد: `reports/PHASE-10/e2e-C.json`
- این سناریو در payload سمت‌سرور با `500 Upstream` خورد و JSON کامل برنگشت.
- سؤال رسمی ثبت شد: `questions/Q-10-1.md`

## ۳) امنیت متقاطع + payments/return
فایل شاهد: `reports/PHASE-10/e2e-sec.json`
- مهمان روی slots: **401**
- بیمار دیگر روی `pay-wallet`: **403**
- بیمار دیگر روی `rate`: **400 (اجازه ندارید)**
- بیمار دیگر روی `slots/record`: **400 (اجازه ندارید)**
- پزشک دیگر روی `decision` و `write-rx`: **400 (اجازه ندارید)**
- `payments/return` جعلی: `failed`
- `db_unchanged_status`: `true`

توضیح حفاظت `payments/return`:
- مسیر `payments/return` عمومی است، اما در `MHC_Payments::handle_return` حتماً `authority` قبلاً ثبت‌شده پیدا می‌شود و سپس `MNS_Payment_Gateways::verify(...)` باید `ok` برگرداند؛ در غیر این صورت پرداخت `failed` می‌شود و دوره paid نمی‌شود.

## ۴) اسکرین‌شات‌های v3 (واقعی)
در `reports/PHASE-10/`:
- `P-04-1440-v3.png`
- `P-06-1440-v3.png`
- `P-07-1440-v3.png`
- `P-08-1440-v3.png`
- `P-09-1440-v3.png`
- `P-11-1440-v3.png`
- `D-05-1440-v3.png`
- `D-06-1440-v3.png`

شات‌های اشتباه دور قبل با پیشوند `_invalid_` علامت‌گذاری شدند:
- `_invalid_A2-P07-1440.png`
- `_invalid_A2-D05-1440.png`
- `_invalid_A2-D06-1440.png`

## ۵) خطاها / سلامت
- `check_errors.py` اجرا شد؛ خروجی: `reports/PHASE-10/errors-v3.json`
- `debug.log` tail: خالی
- یک resource telemetry خارجی (matomo) در فهرست failed دیده شده که مربوط به افزونه باشگاه نیست.

## ۶) محدودیت‌های باقی‌مانده (صادقانه)
- سناریو C به‌دلیل `500 Upstream` کامل نشده (Q-10-1 ثبت شد).
- سناریو A و B تا انتهای مورد انتظار بریف (از جمله بستن نهایی + امتیاز + واریز سهم در یک مسیر پیوسته) هنوز به شکل کاملاً نهایی نشده‌اند.
- جدول کامل Query Monitor برای همه صفحات خواسته‌شده هنوز تکمیل نشده.
- چرخه‌ی کامل داده نمایشی با شمارش before/after برای non-demo هنوز کامل نشده.

## ۷) مسیر ادامهٔ فوری
- از جواب `A-10-1` بعدی، payload C را مینیمال-دیباگ می‌کنم تا نقطه شکست مشخص شود.
- سپس A/B/C را با همان ابزارها تا انتهای acceptance می‌بندم و `REPORT-v4` می‌دهم.
