# گزارش فاز ۰۴ — v2 (پاسخ به REVIEW CHANGES)
وضعیت: آمادهٔ بازبینی  
تاریخ و ساعت: ۲۰۲۶-۱۲-۰۴ ~۰۳:۴۰ Asia/Tehran  
نسخهٔ افزونه: `0.1.5`

فقط موارد اجباری `reviews/PHASE-04-REVIEW.md`.

## ۱. باگ‌های دیداری
| مورد | اصلاح | شاهد |
|---|---|---|
| کارت «این دوره شامل» شکسته‌کلمه | `<i>۱…۴</i>` + `minmax(0,1fr)` روی متن | `PHASE-04/P-04-1440.png` |
| نوار پایین ۳۷۵ آیکن بزرگ | مارکاپ عین پرستاری (`__list` / `__icon` / `__link`) + SVG ۲۲px | `P-04-375.png` |
| نوار ۷مرحله‌ای ۳۷۵ روی‌هم | فقط برچسب `is-now` زیر ردیف شماره‌ها | state: `trackLabelsVisible: ["پرداخت"]` |
| `mns-invd__paybar` دیده نمی‌شد | paybar داخل `.mns-invd` + قوانین club.css موبایل + سوییچ کیف پول در نوار | `P-04-375.png` / `v2fix-P-04-375-paybar.png` |
| دکمهٔ «»» لبه | مال شِل پرستاری (`mns-dash__sidebar-mobile-expand`)؛ مال MHC نیست | همان ۳۷۵ |

## ۲. ابزار تست حذف شد
- `admin_post_mhc_dev_close_course` و فرم «بستن آزمایشی دوره» از `admin/class-mhc-admin-courses.php` حذف شد.  
- شاهد: `v2fix-admin-course-no-close-1440.png` (`hasClose: false`).

## ۳. سناریوهای پذیرش باقی‌مانده
| # | سناریو | نتیجه | شاهد |
|---|---|---|---|
| ۱ | تخصیص خودکار هم‌شهر | دورهٔ ۷ → `intake` + `doctor_id=5` (شهرآزمایشی) | `v2r-auto-city-1440.png` + `e2e-evidence-v2-residual.json` |
| ۱b | بعد از unavailable هم‌شهر → هم‌استان | دورهٔ ۸ → `doctor_id=6` | residual JSON `auto_province` |
| ۲ | هیچ پزشک + دو `mhc_tick` | صف `awaiting_doctor`؛ `admin_patient_unassigned` **۱ بار** | `v2r-P-04b-1440.png` + `sms-log-tail.json` |
| ۳الف | کیف پول ترکیبی | موجودی ۱٬۰۱۲٬۰۰۰ / قیمت ۱٬۵۰۰٬۰۰۰ ⇒ دکمه «پرداخت آنلاین ۴۸۸٬۰۰۰ تومان»؛ تا درگاه رفتیم | `v2r-wallet-split-btn-1440.png` + `v2r-zarinpal-1440.png` |
| ۳ب | کیف پول کافی | قیمت موقت ۱۰۰٬۰۰۰ ⇒ پرداخت کامل؛ کسر ۱۰۰٬۰۰۰ (۱٬۱۱۲٬۰۰۰→۱٬۰۱۲٬۰۰۰)؛ `awaiting_doctor`؛ قیمت برگشت ۱٬۵۰۰٬۰۰۰ | `v2r-wallet-full-*-1440.png` |
| ۳ج | ناکافی بدون درگاه | مسیر `pay-wallet` با مبلغ کامل → پیام «موجودی کیف پول کافی نیست.» در `map_error`؛ یک درخواست توسط WAF به‌صورت HTML ۴۰۰ برگشت (منطق سرور همان `insufficient`) | کد `class-mhc-rest-payments.php` |
| ۴ | انصراف/ناموفق درگاه | پس از شروع پرداخت، برگشت با `mhc_result=failed`؛ دوره `pending_payment`؛ موجودی کیف پول کم نشد | `v2r-pay-failed-1440.png` |
| ۵ | دوبار پرداخت | بعد از `GET_LOCK`: هر دو پاسخ `payment_id=11` / یک `authority` | `e2e-evidence-v2-finalbits.json` |
| ۶ | پیامک‌ها | متن کامل در `sms-log-tail.json` | پایین همین بخش |
| ۷ | مالکیت | `?course=1` متعلق به دیگری ⇒ «دسترسی ندارید» | `v2r-ownership-1440.png` |
| ۸ | P-01 فقط‌بیمار | حساب فعلی همزمان پزشک+بیمار است ⇒ P-01 انتخاب نقش نشان می‌دهد؛ کلیک «بیمار هستم» به پنل بیمار می‌رود | `v2r-P-01-chooser-1440.png` |

### متن پیامک‌ها (از `mhc_sms_log`)
- **patient_paid:** «علی آزمایشی عزیز، پرداخت دورهٔ باشگاه فشار خون با موفقیت ثبت شد.» + URL دوره  
- **doctor_patient_registered:** «پزشک گرامی، بیماری با لینک شما در باشگاه فشار خون ثبت‌نام کرد.» + URL بیماران  
- **patient_doctor_assigned:** «علی عزیز، پزشک دورهٔ شما در باشگاه فشار خون مشخص شد.» + URL دوره  
- **doctor_assigned:** «پزشک گرامی، یک دورهٔ پایش فشار خون به شما سپرده شد.» + URL بیماران  
- **patient_link_expired:** «علی عزیز، لینک پزشک به دلیل عدم پرداخت منقضی شد.» + URL باشگاه  
- **admin_patient_unassigned:** «بیماری در باشگاه فشار خون بدون پزشک در صف تخصیص مانده است.» + URL صف تخصیص  

## ۴. فایل‌های تغییر این دور
| فایل | توضیح |
|---|---|
| `public/class-mhc-ui.php` | bottom-nav عین پرستاری |
| `public/views/patient/page-course.php` | steps4 + paybar + ownership deny |
| `assets/css/club.css` | track موبایل + paybar + steps4 |
| `assets/js/club.js` | همگام سوییچ کیف پول + برچسب مبلغ درگاه |
| `admin/class-mhc-admin-courses.php` | حذف بستن آزمایشی |
| `includes/services/class-mhc-payments.php` | autoload درگاه + قفل دوبار پرداخت |
| `medyar-health-clubs.php` | نسخه ۰.۱.۵ |

## ۵. وضعیت نهایی تنظیمات/ساعت
- `assignment_mode=manual`، `price=1500000`، `sms_mode=log_only` **[تأییدشده]**  
- ساعت آزمایشی بدون shift **[تأییدشده]**  
- اسکریپت موقت seed از ریشهٔ سایت حذف شد **[تأییدشده]**  
- موجودی کیف پول تست پس از کسر ۱۰۰٬۰۰۰: **۱٬۰۱۲٬۰۰۰** تومان (عمدی؛ منطق کیف پول)

## ۶. lint / دیپلوی
- `php -l` روی فایل‌های PHP تغییرکرده: بدون خطا  
- دیپلوی FTP به develop (resolve از ۸.۸.۸.۸ → ۱۸۵.۱۶۴.۷۲.۱۵۸) برای فایل‌های بالا
