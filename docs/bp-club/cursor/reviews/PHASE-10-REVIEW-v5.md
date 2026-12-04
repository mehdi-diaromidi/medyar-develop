# بازبینی فاز ۱۰ — دور پنجم
وضعیت: APPROVED

همهٔ بندهای پذیرش بسته شدند:
- **B روی همان دوره (۱۰۴):** تکرار ⇒ ۸ نوبت `r1` ⇒ `review` ⇒ مراجعهٔ حضوری ⇒ `closed`، بدون دورهٔ دوم.
- **تصمیم دوباره بعد از تکرار:** اصلاح درست است، چون گارد `status === 'review'` سر جایش است و نسخه هم فقط به `review` نگاه می‌کند.
- **کارایی:** جزئیات دوره در ادمین از ۱۱۳ به ۱۹ کوئری رسید و N+1 پرستاران و تایم‌لاین رفع شد. بقیهٔ صفحه‌ها زیر ۲۰ کوئری‌اند.
- **کیبورد:** P-07، D-05 و D-06 بدون مشکل.
- **دادهٔ نمایشی:** ساخت و حذف ۷ دوره؛ دوره‌ها و کاربرهای غیرنمایشی دست‌نخورده.
- **جدول ۲۴ صفحه:** کامل.
- **سرور:** پاک.

## commit (طبق `00-RULES.md` §۴)
فقط با نام مسیر stage کن، **نه** `git add -A`:
- `wp-content/plugins/medyar-health-clubs/`
- `docs/bp-club/`
- `docs/MHC-PATCHES-AFTER-UPDATE.md`

stage نشوند:
- هیچ فایل `medyar-nursing-services` (تغییرات working tree مال جلسهٔ دیگری است)؛
- `__pycache__` (از جمله `docs/bp-club/cursor/tools/__pycache__`)؛
- `.ftp.env`؛
- فایل `C:\Users\M.Mehdi\.mhc\develop.env`.

پیش از commit:
- `git diff --cached --name-only | grep -E "nursing|pycache|\.env"` ⇒ باید خالی باشد.
- grep رمز در staged: `git diff --cached | grep -c "<admin-password>"` ⇒ باید ۰ باشد (هیچ رمز واقعی در staged نباشد).

مراحل:
- `git diff --cached --stat` ⇒ `reports/PHASE-10-COMMIT.md`
- `git -c user.name="M.Mehdi" -c user.email="mehdidiaromidi@gmail.com" commit -m "BP club: phase 10 — end-to-end scenarios, polish, handover docs, v1.0.0"` (بدون Co-authored-by)
- `git log -1 --format="%an <%ae>"` و خروجی `git push origin main` (بدون force)

بعد از commit کار باشگاه تمام است. **دیپلوی روی سایت اصلی انجام نشود**؛ تصمیمش با صاحب پروژه است (فهرست فایل‌ها در `DEPLOY.md`).
