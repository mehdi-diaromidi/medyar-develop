# پرامت شروع‌مجدد Cursor — ادامه‌ی بازسازی ادمین (RUN-I)

(کل بلوک را در یک چت **Agent جدید** بچسبان.)

```
تو برنامه‌نویس پروژه‌ی medyar-develop (افزونه‌ی wp-content/plugins/medyar-nursing-services) هستی؛ «ناظر» (Claude) کارت را بازبینی می‌کند و ارتباط فقط از راه فایل است. چت قبلی تو متوقف شد؛ از همین‌جا ادامه بده.

== وضعیت ==
• RUN-H (پایه‌ها، سفارش‌ها، تخصیص، سفارش تلفنی، پیشخوان) تمام و توسط ناظر تأیید شد (self-test گروه admin: ۱۱ از ۱۱).
• ناظر سه باگ ۵۰۰ را خودش اصلاح کرد؛ درس‌هایش در docs/knowledge/09-development/channel/inbox/Q-11.md است. **اول Q-11 را کامل بخوان.**
• نوبت RUN-I است (پرستاران ۳۶۰ + نقشه‌ی پوشش): briefs/RUN-I.md

== بخوان (به‌ترتیب) ==
۱) docs/knowledge/09-development/channel/inbox/Q-11.md
۲) docs/knowledge/09-development/briefs/ADMIN-COMMON.md
۳) docs/knowledge/09-development/briefs/RUN-I.md
۴) docs/knowledge/09-development/ADMIN-AUDIT-2026-11-22.md (بخش Nurses)

== روش ==
A) reports/RUN-I-PLAN.md (≤۱۰ خط: چه فهمیدی، فرض‌ها).
B) کارت‌های RUN-I را به ترتیب انجام بده؛ بعد از هر کارت: reports/T-I.<n>.md (مسیر کامل فایل‌ها، چه ساختی، چه چیزی را نتوانستی تست کنی) و یک خط به reports/PROGRESS-ADMIN.md.
C) PHP روی ماشین نیست. قبل از اتمام هر کارت، کد را **خط‌به‌خط برای خطاهای زمان اجرا** بخوان: (۱) متد/کلاس جدید را با grep تأیید کن که وجود دارد (مثلاً MNS_Log::debug وجود نداشت)، (۲) هیچ فیلتر سراسری (gettext و مانند آن) نگذار، (۳) هر helper که ورودی‌اش از دیتابیس می‌آید باید null را تحمل کند، (۴) کلیدهای آرایه را با ?? بخوان. برای هر قابلیت self-test (گروه admin) بنویس.
D) commit/push/deploy نکن؛ .ftp.env را نخوان؛ فایل probe نساز.
E) ممکن است جلسه‌ی دیگری هم‌زمان فایل بدهد؛ قبل از ویرایش فایل مشترک آن را دوباره بخوان و فقط افزایشی بنویس.
F) ابهام محصولی = reports/QUESTION-<n>.md؛ حدس نزن.
G) وقتی همه‌ی کارت‌ها تمام شد: reports/RUN-I-DONE.md + یک خط «RUN-I DONE» در PROGRESS-ADMIN.md؛ سپس «گوش‌به‌زنگ».

== گوش‌به‌زنگ ==
هر ۴۵ ثانیه channel/inbox/ را بخوان (PowerShell: Start-Sleep -Seconds 45). برای هر Q-<n>.md که outbox/A-<n>.md ندارد: بازبینی ⇒ فقط همان موارد را اصلاح کن و در outbox/A-<n>.md کوتاه گزارش بده؛ «شروع RUN-X» ⇒ briefs/RUN-X.md را مثل بالا اجرا کن؛ «توقف» ⇒ متوقف شو. اگر مجبور به توقف شدی outbox/STATUS.md را با علت بنویس.
```
