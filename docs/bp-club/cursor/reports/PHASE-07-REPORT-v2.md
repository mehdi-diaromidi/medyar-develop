# گزارش فاز ۰۷ — v2 (پس از CHANGES)
وضعیت: آمادهٔ بازبینی
تاریخ و ساعت: ۲۰۲۶-۱۲-۰۴ · افزونه `0.1.18`

## ۱. چه ساختم / اصلاح کردم
- D-06: سلکت با `arp-select-native` (بدون متن دوبل)، آیکن داخل فیلدها، سطل صورتی `bp-trash`، میانگین صبح/شب از `MHC_Reports::summarize`، BMI از `height_cm/weight_kg`، تاریخ‌نمای `data-mns-jdate`، datalist پیشنهاد نام دارو.
- P-08: کارت فلکس یک‌ردیفه (حذف `display:contents` خراب‌کننده)؛ عرض متن کامل.
- P-07: placeholder فقط عدد (`۱۲۰`/`۸۰`/`۷۵`).
- تغییرناپذیری: چک `for_course` قبل از وضعیت؛ رد دوم با «قبلاً نسخه ثبت شده…».
- تکرار: نوبت‌ها در `round=r1`؛ D-05 بعد از پایان تکرار پیش‌فرض همان `r1` را میانگین می‌گیرد + چیپ «تکرار».
- پاک‌کاری: `mhc-p7-seed.php` از ریشهٔ develop حذف شد (HTTP ۴۰۴).

## ۲. فایل‌ها
| فایل | تغییر | توضیح |
|---|---|---|
| `public/views/doctor/page-rx.php` | تغییر | میانگین/BMI/jdate/partial دارو |
| `public/views/doctor/partial-rx-drug.php` | جدید | کارت دارو + آیکن + select بومی |
| `public/views/doctor/page-course.php` | تغییر | round پیش‌فرض rN + چیپ تکرار |
| `public/views/patient/page-course.php` | تغییر | P-08 فلکس / awaiting |
| `public/views/patient/partial-monitor.php` | تغییر | placeholder عددی + med_taken |
| `includes/services/class-mhc-prescriptions.php` | تغییر | ترتیب گارد immutable |
| `assets/css/club.css` | تغییر | P-08 flex / trash |
| `assets/js/club.js` | تغییر | enhanceSelects بعد از افزودن دارو |
| `medyar-health-clubs.php` | تغییر | نسخه ۰.۱.۱۸ |

## ۳. پذیرش بریف / CHANGES
| بند | وضعیت | شاهد |
|---|---|---|
| D-06 سلکت بدون دوبل | ✅ | `nativeHidden=true`, `doubleText=[]` در `_accept_v2.json` · `v2-D-06-1440.png` |
| D-06 آیکن‌ها | ✅ | `icons=8` · همان شات |
| D-06 سطل صورتی | ✅ | `trashBg=rgb(253,232,236)` |
| میانگین صبح/شب | ✅ | `۱۴۰/۹۰` و `۱۲۸/۸۳` · `v2b-D-06-bmi-1440.png` |
| BMI خط دوم | ✅ | `BMI ۲۸٫۱` · همان |
| اعتبار تا jdate | ✅ | `hasJdate=true`, مقدار `۱۴۰۵/۱۲/۱۳` |
| datalist Los | ✅ | `opts=['Losartan 50 mg']` · `v2b-D-06-datalist-Los-1440.png` |
| P-08 ردیف فلکس | ✅ | `display=flex`, `titleNarrow=false` · `v2-P-08-*.png` |
| P-07 placeholder عدد | ✅ | `۱۲۰/۸۰/۷۵` · `v2-P-07-fields-1440.png` |
| round2 کامل → review_after → seen → awaiting | ✅ | `close_r2=review_after`, `seen→awaiting_result`, کارت «پیگیری مدیار» · `v2-awaiting-*.png` |
| الگوی ۱۰ نوبت | ✅ | `pattern_ok=1` در `dump_before/after` |
| تکرار r1 هشت نوبت → review + D-05 تکرار | ✅ | `slot_count=8`, چیپ تکرار on · `v2b-D-05-repeat-r1-1440.png` |
| due_at قبل/بعد ساعت شروع | ✅ | قبل: روز اول `2026-12-04 08:00`؛ بعد: `2026-12-05 08:00` |
| immutable write-rx | ✅ | `double_rx=REJECTED` / `قبلاً نسخه ثبت شده…` |
| فقط endpoint write-rx (بدون edit/delete) | ✅ | grep REST: فقط `write-rx` |
| SMS decision / phase2 / reminder | ✅ | متن کامل در `_accept_v2.json` |
| ACL uid=83 | ✅ | `acl_rx=DENIED` |
| چاپ PDF | ✅ | `v2-print-rx.pdf` + `v2-print-rx-1440.png` |
| seed حذف شد | ✅ | DELE + HTTP ۴۰۴ |
| ساعت/SMS پایان | ✅ | `clock_offset=0`, `sms_mode=log_only` |

### تکرار — کجا ذخیره / چه میانگین؟
- نوبت‌های تکرار در `mhc_slots.round = r1` (بعدی `r2`…).
- D-05 وقتی `status=review` و حداقل یک round `r*` وجود داشته باشد، پیش‌فرض همان آخرین تکرار را خلاصه می‌کند؛ چیپ‌های «پایش اولیه / تکرار / بعد از دارو» برای سوییچ دستی.

### پیامک‌ها (متن کامل، log_only)
**patient_decision_ready**
```
علی عزیز، نتیجهٔ بررسی پزشک آماده است.
https://develop.medyarco.com/bp-club/?mhc_panel=patient&mhc_page=course&course=12
```
**doctor_report_phase2**
```
پزشک گرامی، گزارش پایش بعد از دارو یکی از بیماران شما آماده بررسی است. برای مشاهده گزارش وارد پنل پزشکان مدیار شوید.
```
**patient_phase2_reminder** (یک‌بار پس از دو tick)
```
علی عزیز، پایش بعد از دارو را از پنل باشگاه شروع کنید.
https://develop.medyarco.com/bp-club/?mhc_panel=patient&mhc_page=course&course=12
```

## ۴. تست‌ها
- lint: `php -l` روی `page-rx.php`, `partial-rx-drug.php`, `page-course.php` (patient+doctor), `partial-monitor.php`, `class-mhc-prescriptions.php` → No syntax errors.
- دیپلوی develop (curl `--resolve` → `185.164.72.158`): فایل‌های جدول بالا + CSS/JS.
- CDP :9533 · اسکریپت‌ها: `_accept_v2.py`, `_accept_v2b.py` · JSON: `_accept_v2.json`, `_accept_v2b.json`.
- سلامت: wp-admin و bp-club در طول تست باز بودند.

## ۵. آنچه انجام نشد
- لاگین واقعی «بیمار دیگر» در مرورگر برای P-09 (به‌جایش ACL محاسبه‌شده + کد `MHC_Print::load_course_acl`؛ uid=83 ⇒ DENIED). پزشک دوره و بیمار هر دو user_id=79 در این دیتای آزمایشی‌اند.
- رستر صفحهٔ دوم PDF نسخه (فایل PDF گرفته شد؛ شات صفحه یکم کافی است).

## ۶. ریسک‌ها
- WAF هنوز بعضی POSTهای `write-rx` را گاهی با HTML ۴۰۰ قطع می‌کند؛ مسیر نام امن است ولی بدنهٔ بزرگ ممکن است حساس باشد.
- اسکریپت seed فقط موقتی روی سرور بود و حذف شد؛ کپی در `reports/PHASE-07/mhc-p7-seed.php` برای بازتولید محلی مانده.

## ۷. سؤال باز
ندارد.
