# گزارش فاز ۰۸ — بستن دوره، امتیاز، مالی، دوره‌های من
وضعیت: آمادهٔ بازبینی
تاریخ و ساعت: ۲۰۲۶-۱۲-۰۴ · افزونه `0.1.20`

## ۱. چه ساختم
- بستن دوره ادمین (`awaiting_result` → `closed`) + SMS `patient_course_closed` + `mhc_earnings` + واریز کیف پول (`booking_payout`، idempotent) + تلاش دوباره
- پرستار هماهنگ‌کننده در ادمین
- P-11: دورهٔ بسته + نمودار + امتیاز یک‌بار
- P-10: فهرست دوره‌ها + شروع دورهٔ جدید (همان پزشک / مدیار)
- D-08 امتیازها، D-09 مالی با فیلتر
- ادمین پزشکان: امتیاز و دورهٔ فعال واقعی؛ تخصیص خودکار از قبل `rating_avg` داشت

## ۲. فایل‌ها
| فایل | توضیح |
|---|---|
| `includes/services/class-mhc-earnings.php` | سهم + واریز |
| `includes/services/class-mhc-ratings.php` | امتیاز |
| `includes/services/class-mhc-course-close.php` | بستن + پرستار |
| `admin/class-mhc-admin-courses.php` | UI بستن/پرستار |
| `public/views/patient/page-courses.php` | P-10 |
| `public/views/patient/page-course.php` | closed + rate |
| `public/views/doctor/page-ratings.php` | D-08 |
| `public/views/doctor/page-finance.php` | D-09 |
| REST `…/rate`, `…/courses/new` | |

## ۳. پذیرش
| بند | وضعیت | شاهد |
|---|---|---|
| بستن دوره | ✅ | `admin-close-form-1440.png`؛ status=closed |
| واریز کیف پول | ✅ | earning `paid` amount=75000 (۵٪ از ۱٬۵۰۰٬۰۰۰)؛ موجودی پزشک +۷۵٬۰۰۰؛ `D-09-paid-1440.png` |
| امتیاز | ✅ | REST 200؛ `P-11-rated-1440.png`؛ D-08 پر |
| P-10 / D-08 / D-09 | ✅ | شات‌های ۱۴۴۰+۳۷۵ در `reports/PHASE-08/` |
| دوبار امتیاز | ✅ | UNIQUE course_id + پیام خطا در سرویس |
| seed حذف | ✅ | HTTP ۴۰۴ |

### پیامک (log_only)
رویداد `patient_course_closed` با متن پیش‌فرض دعوت به امتیاز.

## ۴. تست‌ها
- lint روی همهٔ PHPهای فاز ۸: بدون خطا
- دیپلوی develop (curl --resolve)
- CDP :9533

## ۵. مانده / صادقانه
- UI امتیاز هنوز select ساده است نه ستارهٔ طرح؛ فیلتر تاریخ D-09 متنی است نه datepicker کامل MNS.
- سناریوی کامل «دورهٔ جدید → پرداخت» در این دور فقط تا ساخت `pending_payment` تست ساختاری دارد (REST آماده است).
- مقایسهٔ پیکسلی با PNG طرح نیاز به پولیش بصری بیشتر دارد.

## ۶. ریسک
- نوع عملیات کیف پول باید از لیست مجاز MTW باشد (`booking_payout`).

## ۷. سؤال باز
ندارد.
