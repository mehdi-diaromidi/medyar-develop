# باشگاه‌های سلامت مدیار — مستندات فنی

اولین باشگاه: **فشار خون** با کلید `bp`. کد باشگاه‌محور نوشته شده؛ کلید در ستون `club` جدا می‌شود.

## معماری
- **Bootstrap:** `medyar-health-clubs.php` → `MHC_Plugin` (نیاز به MNS)
- **دامنه:** ماشین وضعیت دوره (`MHC_Course_Machine`)، برچسب‌ها، ساعت (`MHC_Clock` ← `MNS_Time` / ساعت آزمایشی)
- **سرویس‌ها:** پرداخت، تخصیص، اسلات/کران، نسخه، امتیاز، سهم پزشک، پیامک، audit
- **REST:** `mhc/v1` — بیمار (`MHC_REST_Course` + payments) و پزشک (`MHC_REST_Doctor`) با کوکی + `X-WP-Nonce`
- **پنل عمومی:** شورت‌کد/قالب صفحه روی `/bp-club/` با `?mhc_panel=patient|doctor&mhc_page=…`
- **ادمین:** منوی «باشگاه‌های سلامت» — پیشخوان، دوره‌ها، پزشکان، صف تخصیص، تنظیمات، داده‌های نمایشی (فقط develop)

## جداول (`{$wpdb->prefix}mhc_*`)
`doctors` · `patients` · `invites` · `courses` · `intakes` · `slots` · `prescriptions` · `payments` · `ratings` · `earnings` · `audit`

## وضعیت‌های دوره
`pending_payment` → `awaiting_doctor` | `intake` | `expired`  
`awaiting_doctor` → `intake`  
`intake` → `scheduling` → `monitoring` → `review` | `review_after`  
`review` → `prescribed` | `repeat_pending` | `awaiting_result`  
`prescribed` | `repeat_pending` → `monitoring`  
`review_after` → `awaiting_result` → `closed`

## Cron (`mhc_tick` / هر ۵ دقیقه)
1. انقضای پرداخت‌نشده و دعوت‌ها (`invite_valid_days`)
2. تخصیص خودکار اگر `assignment_mode=auto`
3. باز/یادآوری/ازدست‌رفته اسلات‌ها و بستن پایش → review
4. «دیدم» خودکار برای `review_after` کهنه
5. یادآوری فاز ۲ دارو

## تنظیمات (`mhc_settings`)
`price` · `doctor_share_percent` · `start_hour_from/to` · `offsets` · `window_minutes` · `round2_pattern` · `invite_valid_days` · `invite_sms_daily_limit` · `phase2_reminder_days` · `review_after_auto_days` · `assignment_mode` · `specialties` · `insurances` · `rules_text`/`rules_version` · `doctor_rules_text`/`doctor_rules_version` · `doctor_reject_reasons` · `admin_phones` · `sms` · `sms_mode` · `payment_test_mode`

## رویدادهای پیامک و متغیرها
| رویداد | متغیرها |
|---|---|
| `admin_doctor_applied` | name, mc_number, url |
| `admin_patient_unassigned` | url |
| `admin_doctor_profile_changed` | name, mc_number, url |
| `doctor_applied` | name, url |
| `doctor_approved` | name, url |
| `doctor_rejected` | name, reason, url |
| `doctor_patient_registered` | url |
| `doctor_report_ready` | — |
| `doctor_report_phase2` | — |
| `doctor_assigned` | url |
| `doctor_link_expired` | — |
| `patient_paid` | name, url |
| `patient_doctor_assigned` | name, url |
| `patient_slot_reminder` | name, url |
| `patient_monitoring_closed` | name, url |
| `patient_decision_ready` | name, url |
| `patient_phase2_reminder` | name, url |
| `patient_link_expired` | name, url |
| `patient_course_closed` | name, url |
| `patient_invited` | doctor, url |

حالت پیش‌فرض: `sms_mode=log_only` (متن در لاگ باشگاه، بدون ارسال واقعی).

## افزودن باشگاه جدید
1. کلید کوتاه جدید (مثلاً `dm`) روی ستون `club`
2. پارامتر کردن فیلترها/درج‌های hardcoded `'bp'`
3. لندینگ، کپی پیامک، intake و الگوی اسلات مخصوص باشگاه
4. تصاویر دستگاه طبق `VECTOR-PROMPTS.md`
5. صفحات WP و CSS با پیشوند جدا

## مسیرهای مهم
| مسیر | نقش |
|---|---|
| `/blood-pressure-club/` | لندینگ L-01 |
| `/bp-club/` | پنل بیمار/پزشک |
| `/bp/{CODE}/` | دعوت پزشک |
| `/bp-club-rules/` · `/bp-club-doctor-rules/` | قوانین |

نسخه‌ی افزونه: ثابت `MHC_VERSION` در فایل اصلی افزونه.
