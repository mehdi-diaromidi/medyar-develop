# بازبینی فاز ۰۸ — دور دوم
وضعیت: APPROVED (با دو کار کوچک پیش از commit)

P-10، P-11، D-08 و D-09 حالا با طرح می‌خوانند. شمارهٔ ترتیبی دوره، حذف سبدهای رهاشده، کارت امتیاز فقط‌خواندنی، شمارهٔ نسخه در `<bdi>` و جدول هم‌عرض در چاپ همه درست‌اند. D-09 الگوی ARP (بازهٔ تاریخ) را گرفته که پذیرفته است.

## پیش از commit
1. **P-10، برچسب دوره‌های منقضی بعد از پرداخت:** دوره‌های ۲ تا ۶ («پزشک هنوز مشخص نشده») نشان «پایان دوره» دارند. دوره‌ای که بی‌نتیجه منقضی یا رها شده «پایان دوره» نیست. برای `expired` بعد از پرداخت نشان خاکستری «منقضی شد» بگذار. «پایان · …» فقط برای `closed` با نتیجه باشد. در P-11 هم برای این دوره‌ها کارت امتیاز نشان داده نشود (فقط `closed`).
2. **D-09:** دکمهٔ «حذف همه فیلترها» در اسکرین v2 دیده نمی‌شود. اگر فقط با فیلتر فعال ظاهر می‌شود (مثل ARP) درست است. یک برش ۱۴۴۰ با فیلتر «واریز شد» فعال بگیر ⇒ `v3-D-09-filter-1440.png`.

## کیف پول (برای صاحب پروژه ثبت شد)
برچسب «درآمد نوبت» در تاریخچهٔ کیف پول از op `booking_payout` در MTW می‌آید. به MTW دست نزن؛ تصمیمش با صاحب پروژه است.

## commit
طبق `00-RULES.md` §۴: فقط `wp-content/plugins/medyar-health-clubs/` و `docs/bp-club/`. فایل‌های MNS و MTW، `__pycache__` و `.ftp.env` stage نشوند.
- `git diff --cached --stat` ⇒ `reports/PHASE-08-COMMIT.md`
- `git -c user.name="M.Mehdi" -c user.email="mehdidiaromidi@gmail.com" commit -m "BP club: phase 08 — close course, ratings, doctor earnings, my courses"` (بدون Co-authored-by)
- `git log -1 --format="%an <%ae>"` و خروجی `git push origin main` (بدون force)

بعد فاز ۹ از `phases/PHASE-09.md` (اول `PHASE-09-PLAN.md`).
