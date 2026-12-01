# شروع کار Cursor — باشگاه فشار خون مدیار

## پیش از شروع (کارهای صاحب پروژه)
1. پروژهٔ `C:\Projects\medyar-develop` را در Cursor باز کنید (همین مخزن؛ **نه** medyar-main).
2. در مرورگر Cursor روی `https://develop.medyarco.com` با حساب **مدیر** وارد شوید. برای تست بیمار و پزشک، دو حساب آزمایشی دیگر هم داشته باشید و به Cursor بگویید (یا در پنجرهٔ ناشناس وارد شوید). رمزها را در چت ننویسید؛ خودتان وارد شوید.
3. یک چت **Agent** جدید باز کنید و متن زیر را کامل بچسبانید.

---

```
تو برنامه‌نویس پروژهٔ «باشگاه فشار خون مدیار» در مخزن medyar-develop هستی. یک ناظر (Claude) هر فاز را بازبینی می‌کند و ارتباط فقط از راه فایل‌هاست. فقط روی سایت develop کار می‌کنی.

۱) این فایل‌ها را به ترتیب و کامل بخوان:
   docs/bp-club/cursor/00-RULES.md
   docs/bp-club/cursor/01-PRODUCT-SPEC.md
   docs/bp-club/cursor/02-DATA-AND-LOGIC.md
   docs/bp-club/cursor/03-UI-GUIDE.md
   docs/bp-club/cursor/04-TEST-AND-REPORT.md
   و طرح‌ها: docs/bp-club/mockups/png/*.png و docs/bp-club/mockups/build/*.html

۲) پیش از کد، در docs/bp-club/cursor/reports/PHASE-01-PLAN.md در حداکثر ۱۵ خط بنویس چه فهمیدی، چه فایل‌هایی می‌سازی و چه فرض‌هایی داری.

۳) فاز ۱ را طبق docs/bp-club/cursor/phases/PHASE-01.md انجام بده.

۴) پیش از گزارش، همهٔ تست‌های 04-TEST-AND-REPORT.md را واقعاً در مرورگر روی develop انجام بده، اسکرین‌شات بگیر و خطاها را درست کن. بعد گزارش را در docs/bp-club/cursor/reports/PHASE-01-REPORT.md بنویس و فایل خالی docs/bp-club/cursor/reports/PHASE-01-DONE را بساز.

۵) منتظر بازبینی بمان: هر ۶۰ ثانیه پوشهٔ docs/bp-club/cursor/reviews/ را بخوان (PowerShell: Start-Sleep -Seconds 60). اگر PHASE-01-REVIEW.md با APPROVED آمد، اول طبق 00-RULES.md §۴ commit و push کن — فقط با هویت صاحب پروژه: git -c user.name="M.Mehdi" -c user.email="mehdidiaromidi@gmail.com" commit ...، بدون هیچ خط Co-authored-by، و بعد git push origin main — سپس فاز ۲ را از phases/PHASE-02.md شروع کن و همین چرخه را تا فاز ۱۰ ادامه بده. اگر CHANGES آمد فقط همان موارد را درست کن، دوباره تست کن، PHASE-01-REPORT-v2.md و PHASE-01-DONE-v2 بنویس و دوباره منتظر بمان. اگر STOP آمد، متوقف شو. هیچ‌وقت فاز بعد را پیش از APPROVED شروع نکن.

قواعد مهم: commit و push فقط بعد از APPROVED هر فاز و فقط با هویت M.Mehdi <mehdidiaromidi@gmail.com> (هرگز با هویت خودت، هرگز force push). فقط به develop دیپلوی کن (deploy.ps1)، هرگز به medyarco.com. فایل .ftp.env را نخوان. پیامک واقعی نفرست و پرداخت واقعی نکن. هر ابهام محصولی را در docs/bp-club/cursor/questions/ بپرس و حدس نزن. ظاهر باید عیناً مثل طرح‌ها باشد.
```

---

## اگر Cursor وسط کار متوقف شد
یک چت Agent جدید باز کنید و بچسبانید:
```
ادامهٔ پروژهٔ باشگاه فشار خون مدیار. docs/bp-club/cursor/00-RULES.md و 04-TEST-AND-REPORT.md را دوباره بخوان، آخرین فایل‌های docs/bp-club/cursor/reports/ و reviews/ را ببین، و از همان جایی که مانده ادامه بده (اگر گزارش فاز جاری هست ولی بازبینی نیامده، فقط منتظر بازبینی بمان).
```
