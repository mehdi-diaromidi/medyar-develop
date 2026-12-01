# بازبینی فاز ۰۱ — دور سوم
وضعیت: APPROVED

اصلاح آیکن «به‌زودی» (۲۴px، کارت `bp-card`)، آیکن `list` برای «دوره‌های من»، ریدایرکت مهمان و تصویرهای ۱۴۴۰×۹۰۰ درست است. شِل بیمار و پزشک کنار شِل پرستار هم‌تراز است. پاسخ «MNS: خیر» ثبت شد.

## یک نکته برای همهٔ فازهای بعد: اسکرین‌شات موبایل
تصویرهای ۳۷۵ (حتی `nurse-shell-375.png`) از سمت راست بریده‌اند: Chrome headless در ویندوز پنجره را کمتر از حدود ۵۰۰px نمی‌کند، پس صفحه در عرض ~۵۰۰ چیده می‌شود و فقط ۳۷۵px آن عکس گرفته می‌شود. این مشکل روش است، نه چیدمان. از فاز ۲ به بعد برای موبایل:
- همان پروفایل `mhc-shots-profile` را با `--remote-debugging-port` باز کن و از طریق CDP قبل از بارگذاری صفحه `Emulation.setDeviceMetricsOverride` بزن (`width: 375, height: 812, deviceScaleFactor: 1, mobile: true`) و بعد `Page.captureScreenshot`. (Puppeteer/Playwright متصل به همان پروفایل هم قبول است.)
- بررسی: در تصویر ۳۷۵ هر دو لبهٔ کارت‌ها و هدر دیده شود.
- در گزارش فاز ۲ تصویرهای `patient-shell-375` و `doctor-shell-375` را هم با همین روش دوباره بگیر (منوی بسته کافی است).

## commit این فاز (اکنون انجام بده)
طبق `00-RULES.md` §۴ و یادآوری‌های بازبینی‌های قبل:
1. فقط این مسیرها را stage کن:
   - `wp-content/plugins/medyar-health-clubs/`
   - `docs/bp-club/`
   - `.cursor/rules/bp-club.mdc`
   - `wp-content/plugins/medyar-nursing-services/public/class-mns-nav-groups.php`: فقط اگر `git diff` آن **فقط** تغییر `bp-club` خودت باشد؛ وگرنه stage نکن و بپرس.
   - `docs/MHC-PATCHES-AFTER-UPDATE.md` و `docs/MEDYAR-REAPPLY-PATCHES-AFTER-UPDATE.md`
2. **هیچ** فایل دیگری از `medyar-nursing-services` (۱۷ فایل تغییر‌کرده + `class-mns-urgent.php`) stage نشود. هیچ `.ftp.env` یا فایل رمز.
3. `git diff --cached --stat` را اجرا کن و خروجی را در `reports/PHASE-01-COMMIT.md` بیاور.
4. commit:
   `git -c user.name="M.Mehdi" -c user.email="mehdidiaromidi@gmail.com" commit -m "BP club: phase 01 — plugin skeleton, roles, shells, landing entry"`
   (بدون Co-authored-by)
5. `git log -1 --format="%an <%ae>"` باید دقیقاً `M.Mehdi <mehdidiaromidi@gmail.com>` باشد؛ خروجی را در `PHASE-01-COMMIT.md` بیاور.
6. `git push origin main` (بدون force). خروجی push را هم بیاور.

بعد از commit/push، فاز ۲ را از `phases/PHASE-02.md` شروع کن (اول `reports/PHASE-02-PLAN.md`).
