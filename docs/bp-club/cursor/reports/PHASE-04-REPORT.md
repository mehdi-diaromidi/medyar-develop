# گزارش فاز ۰۴ — عضویت بیمار، قوانین، دوره، پرداخت و تخصیص
وضعیت: آمادهٔ بازبینی  
تاریخ و ساعت: ۲۰۲۶-۱۲-۰۴ ~۰۶:۴۵ Asia/Tehran  
نسخهٔ افزونه: `0.1.3`

## ۱. چه ساختم
- **P-03** فرم عضویت بیمار + ذخیرهٔ `mhc_patients` + دورهٔ `pending_payment` (+ پزشک از لینک) و ریدایرکت به دوره
- **P-03b** صفحهٔ قوانین با ساختار منشور پرستار (`mns-rules__*`) + پارس متن از تنظیمات
- **صفحهٔ دوره** نوار ۷مرحله‌ای (`bp-track` / `is-now`) + P-04 کارت پرداخت شبیه فاکتور پرستاری + نوار موبایل `mns-invd__paybar` + P-04b کارت انتظار پزشک
- **پرداخت** جدول/`MHC_Payments` با `MNS_Payment_Gateways::get()`، کیف پول، `pay-test` (develop+مدیر)، finalize idempotent، انتقال به `intake` یا `awaiting_doctor`
- **کران `mhc_tick`** انقضای ۷روزهٔ `pending_payment` + انقضای دعوت + جاروی تخصیص خودکار؛ دکمهٔ اجرای فوری در ادمین
- **تخصیص** صف ادمین + `assignment_mode` در تنظیمات + رتبه‌بندی هم‌شهر/استان/کم‌دوره/امتیاز
- **ادمین دوره‌ها** لیست+فیلتر+جزئیات/تایم‌لاین (+ بستن آزمایشی develop)
- فیکس مهم: `MNS_Format` در `admin-post` با autoload؛ بیمار برگشتی می‌تواند دورهٔ جدید از signup باز کند

## ۲. فایل‌ها (اصلی)
| فایل | جدید/تغییر | توضیح |
|---|---|---|
| `includes/services/class-mhc-patients.php` | جدید/گسترش | ثبت بیمار + `open_new_course` |
| `includes/services/class-mhc-payments.php` | جدید | کیف پول / درگاه / test_pay / return |
| `includes/services/class-mhc-assignment.php` | جدید | صف + auto/manual |
| `includes/services/class-mhc-cron.php` | جدید | `mhc_tick` + tick_now |
| `includes/services/class-mhc-rules.php` | جدید | پارس قوانین |
| `includes/rest/class-mhc-rest-payments.php` | جدید | REST pay |
| `public/class-mhc-patient-signup.php` | جدید | handler + j2g autoload |
| `public/views/patient/page-signup.php` | جدید | P-03 |
| `public/views/patient/page-course.php` | جدید | P-04 / P-04b |
| `public/templates/mhc-rules.php` | تغییر | P-03b کامل |
| `public/templates/mhc-club.php` | تغییر | اجازهٔ دورهٔ بعدی |
| `admin/class-mhc-admin-assign.php` | جدید | صف تخصیص |
| `admin/class-mhc-admin-courses.php` | جدید | دوره‌ها |
| `admin/class-mhc-admin-settings.php` | تغییر | rules_text + assignment_mode |
| `assets/js/club.js` | تغییر | `initCoursePay` |
| `medyar-health-clubs.php` | تغییر | نسخه ۰.۱.۳ |

## ۳. پذیرش بریف
| بند | وضعیت | شاهد |
|---|---|---|
| P-03 عیناً نزدیک PNG (۱۴۴۰/۳۷۵) | ✅ | `PHASE-04/P-03-1440.png` + فرم در evidence |
| P-03b ساختار منشور | ✅ | `P-03b-1440.png` / `P-03b-375.png` — hero + بخش‌ها |
| P-04 پرداخت + track | ✅ | `P-04-1440.png` / `P-04-375.png` |
| P-04b انتظار پزشک | ✅ | `P-04b-1440.png` / `P-04b-375.png` |
| لینک ⇒ ثبت‌نام ⇒ پرداخت ⇒ intake | ✅ | دورهٔ ۱ قبلاً با پزشک لینک به intake رفت (v3) |
| بدون لینک ⇒ awaiting ⇒ تخصیص دستی ⇒ intake | ✅ | v4: pay-test → «در حال انتخاب پزشک» → assign doctor=1 → «تکمیل پرونده» |
| انقضای ۷روزه | ✅ | v5: ساعت +۷ روز → `mhc_tick` → badge «منقضی‌شده» (`P-04-expired-1440.png`) |
| مالکیت دوره | ✅ | `page-course.php` فقط `patient_user_id` خود کاربر |
| `payment_test_mode` فقط develop+مدیر | ✅ | تنظیمات فعال؛ دکمهٔ آزمایشی روی دوره دیده شد |

## ۴. تست‌ها
- **lint:** `php -l` روی ۲۴ فایل PHP اخیر ⇒ بدون خطا **[تأییدشده]**
- **دیپلوی:** FTP به develop (با resolve از DNS عمومی به‌خاطر قطع resolver محلی) — فایل‌های MHC فاز ۴ + فیکس‌ها
- **سلامت:** home / wp-admin / شِل پزشک و بیمار باز شدند (اسکرین‌های v3/v4)
- **صفحه‌ها:**

| کد | ۱۴۴۰ | ۳۷۵ | تفاوت با طرح | اصلاح؟ |
|---|---|---|---|---|
| P-03b | ✅ | ✅ | نزدیک mockup | — |
| P-04 | ✅ | ✅ | کارت پرداخت + paybar کلاس پرستاری | بله |
| P-04b | ✅ | ✅ | `bp-now-card` | بله |
| ادمین دوره‌ها/صف | ✅ | — | زیر اخطارهای شکستهٔ MNS بک‌اند (خارج از MHC) | نوار MNS از قبل خراب است |

- **سناریوها:**

| سناریو | نتیجه | شاهد |
|---|---|---|
| ثبت‌نام + لینک پزشک | ✅ کارت پزشک + دوره با doctor | probe + course lead |
| پرداخت آزمایشی بدون لینک | ✅ → awaiting_doctor | `e2e-evidence-v4.json` / P-04b |
| تخصیص دستی | ✅ → intake | `P-04b-assigned-1440.png` |
| انقضا با ساعت آزمایشی | ✅ pending→expired | `e2e-evidence-expire.json` |
| دورهٔ جدید بعد از بسته/منقضی | ✅ course #2/#3 | v4/v5 |

- **امنیت:** REST پرداخت فقط مالک دوره + nonce (`MHC_REST_Payments`)؛ صفحهٔ دوره شناسهٔ دیگران را نشان نمی‌دهد **[تأییدشده از کد + رفتار UI]**
- **پیامک:** `sms_mode=log_only`؛ رویدادهای `patient_paid` / `patient_doctor_assigned` / `doctor_assigned` / `patient_link_expired` در مسیر کد وصل‌اند. لاگ ادمین زیر اخطارهای MNS سخت خوانده می‌شود — متن کامل رویدادها از کاتالوگ SMS.
- **رگرسیون:** داشبورد پزشک و home در v3 گرفته شد.
- **ساعت آزمایشی:** بعد از تست انقضا به حالت غیرshifted ریست شد.

## ۵. آنچه انجام نشد یا ضعیف ماند
- تست کامل کیف پول کافی/ناکافی/ترکیبی روی موجودی واقعی جداگانه ثبت نشد (مسیر کد هست؛ UI سوییچ کیف پول در P-04 هست).
- بازگشت ناموفق زرین‌پال تا صفحهٔ درگاه باز شدنی است ولی پرداخت واقعی انجام نشد (طبق قواعد).
- تخصیص خودکار با ۳ پزشک در شهرهای مختلف روی develop به‌صورت e2e جدا اجرا نشد (`assignment_mode` در تنظیمات قابل تنظیم است؛ منطق `rank_doctors` پیاده شده).
- اخطارهای ParseError بک‌اند MNS از کار جدا/شکسته هستند و صفحهٔ ادمین MHC را شلوغ می‌کنند — خارج از محدودهٔ patch فاز ۴.

## ۶. ریسک‌ها / فاز بعد
- بیمار برگشتی فعلاً دوباره فرم signup را می‌بیند (با پیش‌پر)؛ P-10 «شروع دورهٔ جدید» باید UI کوتاه‌تر بدهد.
- `payment_test` فقط با `manage_options` — برای تست بیمار خالص باید از حساب مدیرِ بیمار یا کیف پول استفاده شود (طبق قواعد).

## ۷. سؤال باز
- ندارد برای این فاز.

شواهد خام: `docs/bp-club/cursor/reports/PHASE-04/e2e-evidence-v4.json`، `e2e-evidence-expire.json`.
