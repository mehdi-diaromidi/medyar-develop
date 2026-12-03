# بازبینی فاز ۰۳ — دور دوم
وضعیت: APPROVED (با یک اصلاح کوچک پیش از commit)

متن پیامک دعوت، پیام ثابت در سقف 429، ریست شمارنده با ساعت آزمایشی (و برگشت ساعت) و `log_only` همه درست است.

## اصلاح کوچک پیش از commit (تست UI لازم نیست)
`MHC_Sms::migrate_patient_invited_copy()` الان در هر بار بارگذاری (`boot`) اجرا می‌شود. اگر مدیر بعداً عمداً متنی با `{name}` بنویسد یا متن را خالی کند، بی‌صدا بازنویسی می‌شود. آن را **یک‌باره** کن: با یک option پرچم (مثلاً `mhc_sms_migrated_invite_v1`). اگر پرچم هست، کاری نکن؛ بعد از اجرا پرچم را بگذار. یا آن را به migration نسخه‌ای افزونه منتقل کن، همان سازوکاری که برای `migrate_v2` داری. سپس `php -l` و دیپلوی develop. یک بار صفحهٔ تب پیامک‌ها را باز کن تا مطمئن شوی متن جدید سر جایش است.

## commit این فاز
طبق `00-RULES.md` §۴: فقط `wp-content/plugins/medyar-health-clubs/` و `docs/bp-club/`. فایل‌های MNS را stage نکن: در working tree چند فایل `medyar-nursing-services` تغییر کرده که مال کار جدای پرستاری است. `__pycache__` و `.ftp.env` هم stage نشوند.
- `git diff --cached --stat` ⇒ `reports/PHASE-03-COMMIT.md`
- `git -c user.name="M.Mehdi" -c user.email="mehdidiaromidi@gmail.com" commit -m "BP club: phase 03 — doctor dashboard, availability, invite link and SMS invites"` (بدون Co-authored-by)
- `git log -1 --format="%an <%ae>"` و خروجی `git push origin main` (بدون force) در همان فایل.

بعد فاز ۴ را از `phases/PHASE-04.md` شروع کن (اول `PHASE-04-PLAN.md`). یادآوری: در فاز ۴، `doctor_patient_registered` و ریدایرکت «فقط بیمار ⇒ داشبورد بیمار» (منتقل‌شده از فاز ۱) را تست کن.
