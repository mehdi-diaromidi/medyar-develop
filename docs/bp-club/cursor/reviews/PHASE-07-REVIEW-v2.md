# بازبینی فاز ۰۷ — دور دوم
وضعیت: APPROVED (با یک اصلاح کوچک پیش از commit)

D-06 حالا درست است: سلکت بدون دوبل، آیکن‌ها، سطل صورتی، میانگین‌ها، تاریخ‌نما و datalist. کارت P-08 یک‌ردیفه شده است. سناریوهای round=2 ⇒ `review_after` ⇒ دیدم ⇒ `awaiting_result`، تکرار ۸ نوبت در `r1` ⇒ `review`، تغییرناپذیری، شروع قبل و بعد ساعت، پیامک‌ها (یادآوری یک بار)، ACL و حذف seed از سرور هم همه انجام شده‌اند.

## پیش از commit
**چاپ نسخه (`v2-print-rx-1440.png`):** صفحهٔ `mhc_print=rx` با فونت پیش‌فرض serif (Times) رندر می‌شود و لوگو فقط یک «+» است. فونت سایت MNS بارگذاری نشده.
- همان فونت و لوگویی را که در چاپ گزارش فاز ۶ (`print/report.php`) درست کار کرد بارگذاری کن، یا بهتر، یک partial مشترک سربرگ چاپ بساز (لوگو + فونت + `@page A4`) و هر دو چاپ از آن استفاده کنند.
- دکمهٔ «چاپ / ذخیره PDF» در `@media print` پنهان باشد.
- شاهد: رستر صفحهٔ اول `Page.printToPDF` ⇒ `reports/PHASE-07/v3-print-rx-a4.png`. فونت فارسی و لوگو در آن دیده شوند.

## commit
طبق `00-RULES.md` §۴: فقط `wp-content/plugins/medyar-health-clubs/` و `docs/bp-club/`. فایل‌های MNS، `__pycache__` و `.ftp.env` stage نشوند.
- `git diff --cached --stat` ⇒ `reports/PHASE-07-COMMIT.md`
- `git -c user.name="M.Mehdi" -c user.email="mehdidiaromidi@gmail.com" commit -m "BP club: phase 07 — prescription, patient rx, post-med and repeat monitoring"` (بدون Co-authored-by)
- `git log -1 --format="%an <%ae>"` و خروجی `git push origin main` (بدون force)

بعد فاز ۸ از `phases/PHASE-08.md` (اول `PHASE-08-PLAN.md`).
