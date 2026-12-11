# RUN-M DONE

## فایل‌های اصلی (دیپلوی‌شده)
- `includes/services/class-mns-checklist.php` (+Templates)
- `admin/views/service-checklist-builder.php`, `service-edit.php`, `class-mns-admin-services.php`
- `public/views/nurse/partials/checklist-live.php`, `page-checklist.php`, `page-order-view.php`
- `assets/js/{admin,public}.js`, `assets/css/{admin,public}.css`
- `includes/services/class-mns-{execution,order-items,nurse-orders-api,services}.php`
- `admin/class-mns-admin-monitor.php`, `admin/views/nurse-360.php`
- فیکسچرها + `class-mns-selftest-{admin,scenarios}.php`

## الگوهای builtin
serum_therapy, injection, wound_dressing, urinary_catheter, tube_stoma, vitals_monitoring, post_discharge, hourly_shift, respiratory, patient_education, generic — چندتایی «نیازمند تأیید تیم بالینی».

## جدول تست (develop)

| چه چیزی | نتیجه | عدد/جزئیات |
|---|---|---|
| Self-test suite=admin | PASS | PASS=51 FAIL=0؛ AC-M-1…7 همه PASS |
| صفحات ادمین MNS (۱۱ صفحه) | PASS | همه HTTP 200 |
| سازنده چک‌لیست (خدمت ۳۲) | PASS | UI سه حالت؛ سفارشی با بخش/فیلد دیده شد |
| تنظیمات بازه‌ها | PASS | ids=`0-4`…`20-24`؛ closed همه false |
| پوشش تهران | PASS | ستون «۰ تا ۴» در ماتریس |
| E2E سفارش+پرستار | PASS | کد ۹۲۱۹۸؛ شروع خدمت OK |
| فرم زنده چک‌لیست | PASS | data-mns-ncl-live؛ ۴ تیک |
| ذخیره پیش‌نویس REST | PASS | «پیش‌نویس ذخیره شد»؛ reload با checked |
| قفل پس از done | PASS | draft پس از final → «ثبت نهایی شده…» |
| پایان خدمت | PASS | status=`service_ended` |
| فقط‌خواندنی پس از final | PASS | disabled + پیام قفل |
| موبایل ۳۷۵px | PASS | overflowX=false؛ rootW=314 |
| برنامه پرستار ۰–۴ | PASS | دکمه «بامداد، 0:00 – 4:00» (پایه‌ی این پرستار: نیستم) |
| Unlock ادمین + نمایش اسنپ‌شات در رصد | ناتمام | ورود E2E سشن ادمین را عوض کرد؛ نیاز به ورود مجدد ادمین |
| ثبت سفارش بیمار در بازه ۰–۴ | ناتمام | همان علت (سشن ادمین/بیمار) |
| سازنده: هر ۶ نوع فیلد + کپی builtin + invalid notice | ناتمام | UI دیده شد؛ ذخیره‌ی کامل ۶نوع در مرورگر کامل نشد |

## باگ‌های رفع‌شده حین تست
- `page-order-view` warning روی `done`/`total` → null-safe + progress از API
- state `done` → UI `submitted`
- legacy `from_legacy`: `required=true` (قبلاً false بود و final خالی قبول می‌شد)

## commit/push
انجام نشد (طبق دستور).
