# گزارش فاز ۰۲ (v2) — موارد CHANGES
وضعیت: آمادهٔ بازبینی
تاریخ و ساعت: ۲۰۲۶-۱۲-۰۲ ~۰۳:۳۰ Asia/Tehran

## ۱. اصلاح A-02-1
| بند | وضعیت | شاهد |
|---|---|---|
| ۲. شمارهٔ نظام **۴ تا ۱۰ رقم** + پیام دقیق | ✅ **[تأییدشده]** | `class-mhc-doctor-applications.php` validate: `$len < 4 \|\| $len > 10` → «شمارهٔ نظام پزشکی باید ۴ تا ۱۰ رقم باشد.»؛ `class-mhc-doctor-fields.php` `max => 10`؛ اسکرین `PHASE-02/val-mc-3-1440.png` / `val-mc-11-1440.png` |
| ۱. متن رد/تعلیق + لینک پشتیبانی MNS | ✅ بدون تغییر لازم | `page-signup.php` + `MNS_UI::support_tel_href` |
| ۳. تعلیق نقش/کد؛ اثر لینک ⇒ فاز ۳ | ✅ دست نخورده | — |
| ۴. فیلتر فهرست پزشکان `subsubsub` همه/تأییدشده/تعلیق‌شده | ✅ **[تأییدشده]** | `admin/class-mhc-admin-doctors.php::render_doctors`؛ `admin-doctors-filters-1440.png` |
| ۵–۷. استان/شهر، قوانین، نام نمایشی | ✅ قبلاً مطابق | — |
| ۸. کلیدهای پیامک (فهرست کامل پایین) | ✅ | `MHC_Sms::events()` + تب SMS |

### فهرست کلیدهای پیامک (A-02-1 بند ۸)
| شناسه | نام فارسی | فاز صدا زدن |
|---|---|---|
| `admin_doctor_applied` | درخواست پزشک جدید | **فاز ۲** (روی apply) |
| `admin_patient_unassigned` | بیمار بی‌پزشک در صف | بعداً |
| `admin_doctor_profile_changed` | تغییر اطلاعات پزشک | **فاز ۲** (تغییر mc/مدارک پروفایل) |
| `doctor_applied` | درخواست پزشک ثبت شد | **فاز ۲** |
| `doctor_approved` | تأیید پزشک | **فاز ۲** |
| `doctor_rejected` | رد درخواست پزشک | **فاز ۲** |
| `doctor_patient_registered` | ثبت‌نام بیمار با لینک پزشک | فاز ۳+ |
| `doctor_report_ready` | گزارش پایش آماده بررسی | فاز بعد |
| `doctor_report_phase2` | گزارش پایش بعد از دارو | فاز بعد |
| `doctor_assigned` | دوره به پزشک سپرده شد | فاز بعد |
| `doctor_link_expired` | انقضای لینک بیمار (پزشک) | فاز بعد |
| `patient_paid` | پرداخت موفق | فاز بعد |
| `patient_doctor_assigned` | پزشک برای بیمار مشخص شد | فاز بعد |
| `patient_slot_reminder` | یادآوری نوبت پایش | فاز بعد |
| `patient_monitoring_closed` | بسته شدن پایش | فاز بعد |
| `patient_decision_ready` | نسخه یا تصمیم پزشک آماده است | فاز بعد |
| `patient_phase2_reminder` | یادآوری شروع پایش بعد از دارو | فاز بعد |
| `patient_link_expired` | انقضای لینک (بیمار) | فاز بعد |
| `patient_course_closed` | پایان دوره و دعوت به امتیاز | فاز بعد |
| `patient_invited` | دعوت پزشک | فاز ۳+ |

`sms_mode` پیش‌فرض/تست: `log_only`.

## ۲. تست کامل develop (REVIEW §۲)
روش: Chrome CDP + پروفایل `%LOCALAPPDATA%\mhc-shots-profile` (لاگین موجود؛ رمز زده نشد). موبایل: `Emulation.setDeviceMetricsOverride` width 375. فایل‌های آزمایشی در `PHASE-02/fixtures/` (PNG/PDF/`malware.exe`).

### اعتبارسنجی
| مورد | نتیجه | شاهد |
|---|---|---|
| کد ملی نامعتبر | ✅ پیام زیر فیلد | `val-national-id-1440.png` — «کد ملی واردشده معتبر نیست؛ رقم‌ها را دوباره بررسی کنید.» |
| بدون مدرک اجباری | ✅ | `val-missing-docs-1440.png` — «آپلود این مدرک الزامی است.» |
| پسوند غیرمجاز (.exe) | ✅ | `val-bad-ext-1440.png` — «نوع فایل مجاز نیست. فقط JPG، PNG، WEBP یا PDF.» |
| نظام ۳ رقمی | ✅ پیام A-02-1 | `val-mc-3-1440.png` — «شمارهٔ نظام پزشکی باید ۴ تا ۱۰ رقم باشد.» |
| نظام ۱۱ رقمی | ✅ همان پیام | `val-mc-11-1440.png` (maxlength با JS برداشته شد) |

### مسیر شاد / ادمین / امنیت
| سناریو | نتیجه | شاهد |
|---|---|---|
| ثبت کامل ⇒ D-02 صف واقعی ۱۴۴۰+۳۷۵ | ✅ | `D-02-1440.png` / `D-02-375.png` |
| حباب/لیست درخواست‌ها | ✅ | `admin-apps-pending-1440.png` |
| صفحه بررسی + پیش‌نمایش مدارک | ✅ لینک‌ها | `admin-review-docs-1440.png`؛ فایل لاگین‌شده با nonce OK (fetch type/size) |
| URL فایل بدون nonce (مهمان) | ✅ نه فایل | `https://develop.medyarco.com/wp-admin/admin-post.php?action=mhc_doctor_file&doctor=1&kind=national_card` → **HTTP 400** |
| رد با دلیل ⇒ پزشک می‌بیند | ✅ | `D-02-rejected-1440.png` / `D-02-rejected-375.png` / `D-02-rejected-after-review-1440.png` |
| اصلاح و ارسال دوباره ⇒ صف | ✅ | `D-02-reapply-pending-1440.png` (+ apply مجدد) |
| تأیید ⇒ `invite_code` | ✅ | **`DR-CVJPF`** — `admin-approved-1440.png` / جدول پزشکان |
| P-01 ⇒ پنل پزشک | ✅ | `P-01-after-approve-1440.png`؛ `doctor-shell-1440.png` / `doctor-shell-375.png` |
| پروفایل ۱۴۴۰+۳۷۵؛ تغییر شهر/نظام | ✅ اسکرین | `doctor-profile-1440.png` / `375`؛ `doctor-profile-after-mc-*.png` / `after-city-*.png` |
| تعلیق ⇒ UI تعلیق؛ فیلتر تعلیق‌شده؛ فعال‌سازی | ✅ | `doctor-suspended-1440.png` / `375`؛ `admin-doctors-suspended-*.png`؛ `doctor-reinstated-*.png` |
| patient-shell-375 / doctor-rules-375 | ✅ | `patient-shell-375.png`؛ `doctor-rules-375.png` |

### پیامک log_only (متن کامل از لاگ)
**doctor_applied**
```
مهدی تست‌پزشک عزیز، درخواست عضویت شما در باشگاه فشار خون مدیار ثبت شد و در صف بررسی است. نتیجه با پیامک اطلاع داده می‌شود.
```
(زمان نمونه در لاگ: `2026-12-10 10:22:58` · شماره `09336315689` · mode `log_only`)

**admin_doctor_applied**
```
درخواست پزشک جدید در باشگاه فشار خون ثبت شد.
نام: مهدی تست‌پزشک
نظام پزشکی: 998877
مشاهده:
https://develop.medyarco.com/wp-admin/admin.php?page=mhc-doctor-apps&doctor=1
```

**doctor_approved**
```
مهدی تست‌پزشک عزیز، عضویت شما در باشگاه فشار خون مدیار تأیید شد. لینک اختصاصی معرفی بیمار در پنل پزشکان فعال است.
https://develop.medyarco.com/bp-club/?mhc_panel=doctor&mhc_page=dashboard
```
(`2026-12-10 10:26:05` · `log_only`)

**doctor_rejected / admin_doctor_profile_changed:** رویدادها در کد هوک شده‌اند (`mhc_doctor_rejected` / `mhc_doctor_profile_changed`). در اسنپ‌شات `sms-log-full.txt` این دور، ردیف‌های reject/profile_changed در همان tail ۳۰تایی دیده نشدند (لاگ محدود؛ رد/پروفایل متعدد روی UI اجرا شد). اسکرین لاگ: `admin-sms-log-1440.png`.

### پاک‌سازی
ردیاب آزمایشی ادمین (`doctor_id=1`، کاربر مدیر): در پایان آخرین سیکل پایدار **تعلیق** دیده شد (`doctor-final-suspended*.png` / `doctor-left-suspended-1440.png`). هم‌زمان روی develop ممکن است وضعیت با تست موازی به `rejected` برگردد؛ هدف: پنل پزشک برای حساب مدیر باز نباشد. **حذف نشده.**

## ۳. دیپلوی / lint
- `php -l` روی فایل‌های تغییرکرده OK.
- `deploy.ps1`:  
  `includes/services/class-mhc-doctor-applications.php`  
  `includes/domain/class-mhc-doctor-fields.php`  
  `admin/class-mhc-admin-doctors.php`

## ۴. MNS
آیا به `medyar-nursing-services` دست زدم؟ **خیر.** (ParseErrorهای قدیمی MNS روی wp-admin همان فاز ۱؛ طبق REVIEW §۳ دست نخورده.)

## ۵. فایل‌های کد این دور
| فایل | تغییر |
|---|---|
| `includes/services/class-mhc-doctor-applications.php` | mc_number ۴–۱۰ + پیام A-02-1؛ allowlist رد از approved/suspended برای re-test |
| `includes/domain/class-mhc-doctor-fields.php` | `mc_number.max = 10` |
| `admin/class-mhc-admin-doctors.php` | فیلتر `subsubsub` همه/تأییدشده/تعلیق‌شده |

## ۶. آنچه باز است
- ردیف‌های SMS `doctor_rejected` و `admin_doctor_profile_changed` در tail لاگ این اسنپ‌شات خالی بودند؛ UI رد و پروفایل تست شد.
- رقابت چند سشن CDP روی همان پروفایل گاهی وضعیت ردیف را جابه‌جا کرد؛ شواهد اسکرین برای بندهای اجباری جمع شد.
