# گزارش فاز ۰۹ — ادمین کامل و لندینگ
وضعیت: آمادهٔ بازبینی
تاریخ: ۲۰۲۶-۱۲-۰۴ · افزونه `0.1.24`

## ۱. چه ساختم
- پیشخوان KPI با لینک فیلتر (فعال / بررسی / نتیجه / صف) + درآمد ماه شمسی و زیرنویس «سهم پزشکان» [تأییدشده]
- `WP_List_Table` دوره‌ها: views با تعداد، جست‌وجو، فیلتر پزشک/تاریخ/پرداخت، صفحه‌بندی، CSV با BOM [تأییدشده]
- جزئیات دوره دوستونه: پرونده/نوبت/نسخه/تایم‌لاین + تغییر پزشک (`MHC_Assignment::reassign` طبق A-09-3) / پرستار / نتیجه / کارت شخص [تأییدشده]
- پزشکان: ستون در دسترس + صفحهٔ جزئیات (آمار، فرم، آخرین دوره‌ها، مدارک، تعلیق با دلیل) [تأییدشده]
- تنظیمات ۷ تب: عمومی و قیمت · زمان‌بندی · تخصیص · پیامک‌ها · متن‌ها · فهرست‌ها · سلامت [تأییدشده]
- L-01 از طرح + `landing.css` + SEO title/desc + Rank Math filters + JSON-LD (`FAQPage` + `MedicalWebPage`) + CTA واقعی بیمار/پزشک + `MHC_UI::picture` برای اسلات تصویر [تأییدشده]
- پاسخ‌های A-09-1..3 اعمال شد

## ۲. فایل‌ها
| فایل | جدید/تغییر | توضیح |
|------|------------|--------|
| `admin/list-tables/class-mhc-courses-table.php` | جدید | List_Table + CSV |
| `admin/class-mhc-admin-courses.php` | تغییر | list/detail/handlers |
| `admin/class-mhc-admin-menu.php` | تغییر | KPI + ماه جلالی |
| `admin/class-mhc-admin-ui.php` | تغییر | استایل KPI/کارت |
| `admin/class-mhc-admin-settings.php` | تغییر | تب‌های کامل |
| `admin/class-mhc-admin-doctors.php` | تغییر | جزئیات پزشک |
| `admin/views/doctor-detail.php` | جدید | UI جزئیات پزشک |
| `includes/services/class-mhc-assignment.php` | تغییر | `reassign()` |
| `includes/services/class-mhc-doctor-applications.php` | تغییر | `admin_update` + تعلیق با دلیل |
| `includes/class-mhc-autoloader.php` | تغییر | map جدول |
| `public/templates/mhc-landing.php` | تغییر | L-01 + SEO/JSON-LD |
| `assets/css/landing.css` | تغییر/کپی | استایل لندینگ |
| `medyar-health-clubs.php` | تغییر | نسخه 0.1.24 |

## ۳. پذیرش بریف
| بند | وضعیت | شاهد |
|-----|--------|------|
| پیشخوان KPI + لینک | ✅ | `PHASE-09/final-dashboard-1280.png` · `_probe_final.json` |
| List_Table دوره‌ها + CSV | ✅ | `final-courses-1280.png` · views با تعداد · csv_button |
| جزئیات دوره | ✅ | `final-course-detail-1280.png` · grid/10 کارت |
| پزشکان + جزئیات | ✅ | `final-doctors-1280.png` · `final-doctor-detail-1280.png` |
| تنظیمات تب‌دار | ✅ | ۷ تب در `final-settings-health-1280.png` |
| L-01 + SEO/JSON-LD | ✅ | title فارسی · types FAQPage+MedicalWebPage · `L-01-1440.png`/`375` · `compare-L-01-1440.png` |
| ادمین ۱۲۸۰ و ۷۸۲ بدون critical | ✅ | شات‌ها؛ بدون `#error-page` |
| CSV فیلترها | ✅ | دکمه CSV با nonce روی همان فیلترها |

## ۴. تست‌ها
- lint: `php -l` روی همهٔ PHPهای تغییرکرده → No syntax errors
- دیپلوی develop: curl `--resolve` → `185.164.72.158` (۱۳ فایل اولیه + ۲ آپدیت courses)
- سلامت: لندینگ و wp-admin باز؛ بدون critical MHC
- CDP :9533: شات‌های ادمین/لندینگ در `docs/bp-club/cursor/reports/PHASE-09/`
- JSON-LD: `FAQPage`, `MedicalWebPage` در DOM [تأییدشده]
- CTA: بیمار → `mhc_panel=patient&mhc_page=signup`؛ پزشک → `doctor&signup` [تأییدشده]
- پیامک واقعی: ارسال نشد (`sms_mode=log_only`؛ تغییر به live نکردیم)
- پرداخت واقعی: انجام نشد

## ۵. آنچه انجام نشد یا تست نشد (صادقانه)
- نمودار هیرو لندینگ همان SVG نمونهٔ طرح است (نه کامپوننت chart زندهٔ پنل)؛ دادهٔ ثابت طبق بریف.
- تصاویر وکتور هنوز خالی‌اند؛ اسلات با `MHC_UI::picture` آماده است.
- فیلتر تاریخ جلالی UI در لیست دوره‌ها فعلاً `<input type="date">` میلادی است (مقدار از KPI با Y-m-d میلادی می‌آید).
- noticeهای از پیش موجود MNS backend (ParseError در nursing) صفحهٔ ادمین را شلوغ می‌کنند؛ خارج از دامنهٔ MHC و طبق قواعد دست‌نخورده ماند.
- خروجی CSV در اکسل با دانلود واقعی از مرورگر باز نشد؛ فقط وجود لینک/nonce و اشتراک فیلترها تأیید شد.
- امنیت handlerهای جدید (change_doctor / csv / doctor_admin_save) با درخواست بدون nonce به‌صورت دستی جدا شات نشد؛ همان الگوی `check_admin_referer` + `CAP_MANAGE` به‌کار رفته.

## ۶. ریسک‌ها / فاز بعد
- noticeهای MNS در ادمین ممکن است شات‌ها را شلوغ کند؛ پاک‌سازی در nursing جداگانه.
- فاز ۱۰: سناریوهای سرتاسری + صیقل + docs تحویل.

## ۷. سؤال‌ها
پاسخ‌ها در `questions/A-09-1.md` (برای Q-09-1..3) اعمال شد؛ سؤال باز جدید نیست.
