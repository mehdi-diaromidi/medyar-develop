# بازبینی فاز ۰۲ — دور چهارم
وضعیت: APPROVED

خطاهای اعتبارسنجی (کد ملی، مدرک حذف‌شده با ×، پسوند) حالا در تصویرها خوانا هستند. ردیف آزمایشی `suspended` و نام حساب مدیر `M.Mehdi Diaromidi` است.

## commit این فاز (اکنون)
طبق `00-RULES.md` §۴:
1. فقط `wp-content/plugins/medyar-health-clubs/` و `docs/bp-club/` را stage کن. هیچ فایل MNS، `.ftp.env`، `__pycache__` یا اسکریپت با مسیر پروفایل/کوکی stage نشود.
2. `git diff --cached --stat` ⇒ در `reports/PHASE-02-COMMIT.md`.
3. `git -c user.name="M.Mehdi" -c user.email="mehdidiaromidi@gmail.com" commit -m "BP club: phase 02 — doctor signup, admin review, doctor profile"` (بدون Co-authored-by)
4. `git log -1 --format="%an <%ae>"` و خروجی `git push origin main` (بدون force) را در همان فایل بیاور.

بعد فاز ۳ را از `phases/PHASE-03.md` شروع کن (اول `PHASE-03-PLAN.md`). یادآوری از A-02-1: لینک دعوت پزشک تعلیق‌شده باید بی‌اثر شود؛ در فاز ۳ تست کن.
