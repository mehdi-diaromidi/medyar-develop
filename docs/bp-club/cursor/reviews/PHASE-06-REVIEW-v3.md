# بازبینی فاز ۰۶ — دور سوم
وضعیت: APPROVED (با سه کار کوچک پیش از commit)

D-05 تمام‌صفحه حالا با طرح می‌خواند: کاشی‌ها با آیکن، جدول میانگین هر نوبت، نمودارها و کارت‌های تصمیم. چاپ دو صفحه‌ای با ارقام فارسی، `۲۸٫۱` و `۱۷۵ · ۸۶` هم درست است.

## پیش از commit
1. **برش فیلدها (بار سوم):** `v3-fields-legend-1440.png` نوار مراحل است، نه فیلدها. صفحهٔ P-07 را با یک نوبت باز (ساعت آزمایشی) باز کن، `document.querySelector('[data-mhc-f="r_sys"]').closest('.bp-card')` را `scrollIntoView` کن و از `getBoundingClientRect()` همان کارت `clip` بگیر ⇒ `reports/PHASE-06/v4-p07-fields-1440.png`. باید placeholder «مثلاً ۱۲۰» کامل و جدا از آیکن دیده شود. اگر هنوز روی هم است، درستش کن.
2. **عنوان نمودار در D-05:** عنوان «گزارش پایش اولیه» دو بار آمده (کارت و نمودار). عنوان نمودار را «نمودار فشار خون» کن، مثل P-07.
3. **جدول همهٔ نوبت‌ها در D-05:** سرستون «توضیح» به خط دوم شکسته است و «استراحت / بدون علامت» دو خطی شده. ستون توضیح را جدا و هم‌ردیف کن (با `white-space:nowrap` برای سرستون‌ها) و جدول را در wrapper اسکرول افقی نگه دار. برای ردیف «ثبت نشد» همان pill با آیکن `slot-missed` در P-07 را بگذار.

برای ۲ و ۳ یک برش ۱۴۴۰ کافی است: `v4-d05-table-1440.png`. سپس دیپلوی.

## commit
طبق `00-RULES.md` §۴: فقط `wp-content/plugins/medyar-health-clubs/` و `docs/bp-club/`. فایل‌های MNS، `__pycache__` و `.ftp.env` stage نشوند.
- `git diff --cached --stat` ⇒ `reports/PHASE-06-COMMIT.md` (با یک خط دربارهٔ سه کار بالا)
- `git -c user.name="M.Mehdi" -c user.email="mehdidiaromidi@gmail.com" commit -m "BP club: phase 06 — doctor review, report, print, decisions"` (بدون Co-authored-by)
- `git log -1 --format="%an <%ae>"` و خروجی `git push origin main` (بدون force)

بعد فاز ۷ از `phases/PHASE-07.md` (اول `PHASE-07-PLAN.md`). یادآوری: `prescribed` و پیامک بیمار فقط بعد از ثبت نسخه در D-06 است.
