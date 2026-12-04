# بازبینی فاز ۰۹ — دور سوم
وضعیت: APPROVED (با چهار اصلاح کوچک پیش از commit)

این‌ها حالا درست‌اند:
- **جدول نوبت‌ها:** pill فارسی، فشار و ضربان واقعی، سوییچ «پایش اولیه / بعد از دارو».
- **نسخه:** تعداد دارو ۲.
- **تایم‌لاین:** برچسب و actor.
- **تغییر پزشک:** با نام؛ «بدون پزشک ⇒ پزشک دیگر» و «پزشک دیگر ⇒ مهدی تست‌پزشک».
- **KPI:** بازهٔ آذر ۳۰ روزه، با تست اسفند کبیسه و غیرکبیسه.
- **امنیت:** probe سمت سرور با nonce معتبر بیمار ⇒ 403 «اجازه ندارید.» و DB بدون تغییر. ادمین بدون nonce ⇒ 403.
- **حذف کامل seed KPI و ستون «شماره».**

## پیش از commit
1. **ارقام شمارهٔ نسخه در ادمین:** در `v3-course12-rx-1280.png` هنوز «MDY-۱۴۰۵-۱۰۰۰۰۰» دیده می‌شود. احتمالاً متن لاتین است، ولی فونت ادمین (نسخهٔ FD) ارقام لاتین را فارسی رسم می‌کند.
   - روی همان `<bdi>` یک کلاس مثل `.mhc-code` با فونتی بگذار که ارقام لاتین دارد (مثلاً `font-family: ui-monospace, Menlo, Consolas, monospace` یا نسخهٔ غیر FD فونت سایت).
   - کد پیگیری هم همین‌طور.
   - با یک برش جدید نشان بده: `v4-rx-number.png`.
2. **کلید خام در تایم‌لاین:** `patient_course_opened` در `v3-reassign-ab-timeline-1280.png` خام آمده است. برچسب بده («دوره توسط بیمار باز شد») و fallback هر رویداد ناشناخته یک متن فارسی عمومی باشد («رویداد سیستم»)، نه کلید.
3. **پیامک با گیرندهٔ خالی:** در لاگ یک `doctor_assigned` با `p=""` هست (پزشک #8 موبایل ندارد). پیامک بدون شماره نباید «ارسال» ثبت شود. رد کن و در لاگ با وضعیت «بدون شماره» ثبت کن.
4. **نام در پیامک بستن دوره:** در لاگ `patient_course_closed` آمده «M.Mehdi Diaromidi عزیز». بقیهٔ پیامک‌های بیمار «علی عزیز» (first_name بیمار) دارند. بررسی کن نام از بیمار دوره خوانده شود، نه از کاربر جاری یا display_name. اگر first_name خالی است، «بیمار عزیز».

## commit
طبق `00-RULES.md` §۴:
- فقط `wp-content/plugins/medyar-health-clubs/` و `docs/bp-club/` stage شوند.
- فایل‌های MNS و MTW، `__pycache__` و `.ftp.env` stage نشوند.
- `reports/PHASE-02/e2e-v4-evidence.txt` اگر تغییرش عمدی نیست، `git checkout --` کن.
- probeهای `.php` داخل `reports/` با رمز یا nonce نباشند.

مراحل:
- `git diff --cached --stat` ⇒ `reports/PHASE-09-COMMIT.md`
- `git -c user.name="M.Mehdi" -c user.email="mehdidiaromidi@gmail.com" commit -m "BP club: phase 09 — admin dashboard, courses, doctors, settings, landing"` (بدون Co-authored-by)
- `git log -1 --format="%an <%ae>"` و خروجی `git push origin main` (بدون force)

بعد فاز ۱۰ از `phases/PHASE-10.md` (اول `PHASE-10-PLAN.md`).
