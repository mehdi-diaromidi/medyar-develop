# ۰۲ — معماری، داده و منطق

## ۱. افزونهٔ جدید
- مسیر: `wp-content/plugins/medyar-health-clubs/` · فایل اصلی `medyar-health-clubs.php` · نام «باشگاه‌های سلامت مدیار» · نویسنده «M.Mehdi Diaromidi» · نسخه از `0.1.0`.
- پیشوند همه‌چیز: کلاس `MHC_`، تابع/هوک/آپشن `mhc_`، CSS `bp-` (ظاهر باشگاه) و `mhc-` (عمومی)، جدول‌ها `{$wpdb->prefix}mhc_*`، text domain `medyar-health-clubs`.
- PHP 8.0 (بدون enum/readonly/never)، وردپرس ۵٫۸+، سبک کدنویسی وردپرس (تب، فاصله داخل پرانتز). `php -l` روی ماشین هست؛ **هر فایل PHP را قبل از دیپلوی lint کن.**
- ساختار پوشه‌ها را از `medyar-nursing-services` الگو بگیر:
  ```
  medyar-health-clubs/
    medyar-health-clubs.php        (هدر افزونه، ثابت‌ها، autoloader، boot)
    includes/class-mhc-autoloader.php
    includes/db/        (schema + migrations افزایشی)
    includes/domain/    (course machine, schedule, assignment, clock)
    includes/services/  (doctors, patients, invites, payments, prescriptions, ratings, earnings, sms, settings, audit)
    includes/rest/      (REST برای AJAX پنل‌ها)
    public/             (pages/router, assets, shortcodes, templates, views/patient, views/doctor, views/public, views/print)
    admin/              (منو، صفحه‌ها، list-tableها)
    assets/css/ assets/js/ assets/img/ (تصویرهای وکتور بعداً این‌جا می‌آیند)
    docs/
  ```
- **وابستگی‌ها:** اگر `medyar-nursing-services` (MNS) فعال نیست، افزونه هیچ کاری نکند و فقط یک notice مدیریتی نشان دهد. از MNS **فقط از راه API عمومی‌اش** استفاده کن و فایل‌هایش را ویرایش نکن (استثنا: بند ۹).

## ۲. چه چیزهایی را از پروژهٔ پرستاری دوباره استفاده می‌کنی (کپی نکن؛ صدا بزن یا enqueue کن)
| نیاز | منبع |
|---|---|
| زمان (همه‌جا) | `MNS_Time::now()` — تا «ساعت آزمایشی» پرستاری روی باشگاه هم کار کند. **هرگز `time()` مستقیم نه.** |
| استان/شهر | `MNS_Locations::provinces()`، `city_name()`… و همان markup و JS فیلدهای استان/شهر `public/views/patient/page-new-order.php` (`data-mns-prov` / `data-mns-city`) |
| CSS پنل | enqueue همان هندل‌ها/فایل‌های MNS: `affiliate-referral/assets/css/public.css`، `medyar-nursing-services/assets/css/public.css`، `dropdown.css`، `fields.css`، `headers.css` و برای صفحهٔ قوانین `nurse-rules.css`. CSS خود باشگاه در `assets/css/club.css` و لندینگ در `assets/css/landing.css` (بعد از آن‌ها). |
| JS پنل (کشو، تاریخ‌نما، لودینگ دکمه، کوتاه کردن…) | `medyar-nursing-services/assets/js/public.js` را enqueue کن و از همان data-attributeها استفاده کن (`data-mns-select`، `data-mns-select-search`، تاریخ‌نمای شمسی پرستاری). JS خود باشگاه در `assets/js/club.js` (بدون کتابخانهٔ خارجی، بدون jQuery اجباری). |
| آیکن | `mns_icon()` برای آیکن‌های موجود؛ ۱۷ آیکن جدید در `docs/bp-club/mockups/icons/*.svg` — آن‌ها را در `MHC_Icons::get( $name )` با همان قالب خروجی `mns_icon` بگذار (کلاس `mns-icon`). |
| پیامک | `MSQ_Client::enqueue()` (افزونهٔ `medyar-sms-queue`) با کد پترن فراز؛ همان الگوی `MNS_Sms` (کاتالوگ رویداد + متن پیش‌فرض + کد پترن قابل‌ذخیره در تنظیمات). **بعد از commit تراکنش، نه داخلش.** |
| پرداخت آنلاین | `MNS_Payment_Gateway::get()` (زرین‌پال؛ merchant از تنظیمات درگاه ووکامرس). منطق تلاش/بازگشت/نهایی‌سازی را از `MNS_Payments` الگو بگیر و برای «دوره» بساز (جدول پرداخت خود باشگاه). |
| کیف پول | `MNS_Payments::wallet_balance()` برای موجودی؛ برداشت/واریز با API کیف پول `medyar-toman-wallet` (`Wallet_Manager::get_instance()->reduce_balance()` / `add_balance()`) — دقیقاً همان‌طور که `MNS_Payments::pay_with_wallet()` و مالی پرستار انجام می‌دهند. |
| پرستار هماهنگ‌کننده | فهرست پرستاران تأییدشده از MNS (`MNS_Nurse_Access` / جدول پرستاران از `MNS_DB::table('nurses')` فقط‌خواندنی) |
| بارگذاری فایل | الگوی امن `MNS_Files` (پوشهٔ محافظت‌شده، نام تصادفی، نوع مجاز) |

## ۳. جدول‌ها (migration افزایشی، `MHC_Schema::LATEST`)
همه با `id BIGINT UNSIGNED AUTO_INCREMENT`، `created_at`/`updated_at` (UTC، `DATETIME`)، و `club VARCHAR(20) DEFAULT 'bp'` هرجا به باشگاه مربوط است.
- `mhc_doctors`: user_id (unique)، status (`pending|approved|rejected|suspended`)، first_name، last_name، national_id، mc_number، specialty، province، city_id، address، files (JSON: national_card, mc_card, office_license, stamp)، available (tinyint، پیش‌فرض ۱)، invite_code (unique)، reject_note، reviewed_by، reviewed_at.
- `mhc_patients`: user_id (unique)، first_name، last_name، national_id، birth_date (شمسی ذخیره نکن؛ میلادی `DATE`)، gender، province، city_id، insurance_base، insurance_no، insurance_extra، consent_version، consent_at.
- `mhc_invites`: doctor_id، channel (`link|sms`)، phone (null)، user_id (null)، clicked_at، registered_at، paid_at، expires_at، status (`sent|clicked|registered|paid|expired`). *(سقف روزانهٔ پیامک = شمارش رکوردهای `channel=sms` امروز برای همان پزشک.)*
- `mhc_courses`: number (شمارهٔ دوره برای همان بیمار: ۱، ۲، ۳…)، patient_user_id، doctor_id (null تا تخصیص)، nurse_user_id (null)، source (`link|auto|manual|previous`)، invite_id، status (بند ۴)، price، paid_amount، wallet_amount، paid_at، start_hour (مثل `08:00`)، decision (`rx|repeat|in_person`)، doctor_message، decided_at، result (`controlled|not_controlled|in_person`)، result_note، closed_at، phase2_reminded_at.
- `mhc_intakes`: course_id (unique)، data (JSON طبق بخش ۷ مشخصات)، submitted_at.
- `mhc_slots`: course_id، round (`1` پایش اولیه، `r1`/`r2`… پایش تکرار، `2` بعد از دارو)، day (۱…)، idx (۰…۳)، due_at (UTC)، closes_at، status (`waiting|open|done|missed`)، recorded_at، r_sys، r_dia، l_sys، l_dia، pulse، states (JSON)، symptoms (JSON)، symptom_other، note، reminded_at.
- `mhc_prescriptions`: course_id، number، items (JSON)، tracking_code، valid_until (DATE)، message، created_by.
- `mhc_payments`: course_id، user_id، amount، wallet_amount، gateway، authority، ref_id، status (`pending|paid|failed|cancelled`)، raw (JSON).
- `mhc_ratings`: course_id (unique)، doctor_id، patient_user_id، speed، clarity، satisfaction، comment.
- `mhc_earnings`: course_id (unique)، doctor_id، amount، status (`pending|paid|cancelled`)، paid_at، wallet_ref.
- `mhc_audit`: actor_id، action، object_type، object_id، before (JSON)، after (JSON).

## ۴. ماشین وضعیت دوره (`MHC_Course_Machine::transition()` — تنها راه تغییر وضعیت)
```
pending_payment ──پرداخت──▶ awaiting_doctor (اگر پزشک ندارد) ──تخصیص──▶ intake
pending_payment ──پرداخت (پزشک دارد)──▶ intake
pending_payment ──۷ روز──▶ expired
intake ──ثبت پرونده──▶ scheduling ──انتخاب شروع──▶ monitoring (round 1)
monitoring ──پایان پنجرهٔ آخرین نوبت (cron)──▶ review
review ──تصمیم rx──▶ prescribed ──دکمهٔ شروع──▶ monitoring (round 2) ──cron──▶ review_after
review ──تصمیم repeat──▶ repeat_pending ──دکمهٔ شروع──▶ monitoring (round r1) ──cron──▶ review
review ──تصمیم in_person──▶ awaiting_result
review_after ──پزشک «گزارش را دیدم» می‌زند (یا بعد از N روز خودکار)──▶ awaiting_result
awaiting_result ──نتیجهٔ مدیر──▶ closed
```
- هر انتقال: تراکنش، audit، و بعد از commit هوک `mhc_course_transitioned` (پیامک‌ها روی این هوک).
- برچسب فارسی همهٔ وضعیت‌ها در یک دیکشنری مرکزی (`MHC_Labels`)؛ هیچ کلید انگلیسی به کاربر نشان داده نشود.
- برچسب‌ها (پیشنهاد): در انتظار پرداخت · در حال انتخاب پزشک · تکمیل پرونده · انتخاب زمان شروع · در حال پایش · آماده بررسی پزشک · نسخه آماده است · در انتظار پایش دوباره · بررسی بعد از دارو · در انتظار نتیجه · پایان دوره · منقضی‌شده.

## ۵. زمان‌بندی نوبت‌ها
- منطقهٔ زمانی `Asia/Tehran`؛ ذخیره UTC.
- `offsets = [0, 4, 8, 14]` ساعت از ساعت شروع (از تنظیمات قابل تغییر). پنجره = `window_minutes` (پیش‌فرض ۳۰).
- round 1 و repeat: ۲ روز × ۴. round 2: الگوی روزانهٔ `[[0,1,2,3],[0,2,3],[0,3],[0]]` (از تنظیمات).
- شروع round 2/repeat با دکمه: اولین روزی که `ساعت شروع` آن روز هنوز نرسیده (امروز یا فردا).
- **cron هر ۵ دقیقه** (`mhc_tick`، با قفل transient تا هم‌پوشانی نشود): باز کردن نوبت‌ها، فرستادن یادآوری (یک بار)، `missed` کردن نوبت‌های گذشته، بستن پایش و رفتن به review، انقضای ۷ روزهٔ پرداخت/لینک، یادآوری شروع پایش بعد از دارو. همه با `MNS_Time::now()`. *(اگر کران سرور واقعی نیست، WP-Cron کافی است؛ کارفرما بعداً کران سرور می‌گذارد.)*

## ۶. تنظیمات (`MHC_Settings`، یک آپشن آرایه‌ای، همه با پیش‌فرض)
price (1500000) · doctor_share_percent (5) · start_hour_from ("06:00") · start_hour_to ("10:00") · offsets ([0,4,8,14]) · window_minutes (30) · round2_pattern · invite_valid_days (7) · invite_sms_daily_limit (10) · phase2_reminder_days (7) · review_after_auto_days (5) · assignment_mode (`manual|auto`) · specialties (فهرست) · insurances (فهرست) · rules_text + rules_version · doctor_rules_text · admin_phones · sms (برای هر رویداد: enabled، text، pattern) · **sms_mode** (`live|log_only`؛ پیش‌فرض `log_only` تا کارفرما روشن کند) · **payment_test_mode** (فقط برای مدیر و فقط وقتی `home_url()` شامل `develop.` است: دکمهٔ «پرداخت آزمایشی موفق»).

## ۷. امنیت و درستی
- هر ورودی: `wp_unslash` + sanitize؛ هر خروجی: escape. هر handler/REST: nonce + capability یا مالکیت (بیمار فقط دورهٔ خودش؛ پزشک فقط دوره‌های خودش). هر کوئری با مقدار: `$wpdb->prepare`.
- اعداد فارسی/عربی ورودی را به لاتین تبدیل کن.
- REST namespace: `mhc/v1`؛ همه با `permission_callback` صریح.
- فایل‌های مدارک خارج از دسترس مستقیم؛ فقط مدیر و خود پزشک ببینند.
- قفل تکرار: ثبت نوبت دوبار ⇒ خطای مؤدبانه؛ پرداخت دوبار ⇒ idempotent.

## ۸. صفحه‌ها و مسیرها
- مثل پرستاری: برگه‌های وردپرس با قالب افزونه که هنگام فعال‌سازی ساخته می‌شوند: `/bp-club/` (پنل‌ها: `?mhc_panel=patient|doctor&mhc_page=...`)، `/blood-pressure-club/` (لندینگ)، `/bp-club-rules/` (قوانین بیمار)، `/bp-club-doctor-rules/`، و rewrite برای `/bp/<CODE>`. الگوی `MNS_Pages` و قالب‌های `public/templates/` پرستاری را دنبال کن.
- صفحهٔ چاپ: `?mhc_print=report|rx&course=..` (HTML قابل چاپ + `window.print()` اختیاری؛ «دانلود PDF» = چاپ مرورگر). الگو: چاپ فاکتور پرستاری.

## ۹. تنها تغییرهای مجاز بیرون از افزونهٔ جدید
1. `medyar-nursing-services/public/class-mns-nav-groups.php` — افزودن `'bp-club' => 'panels'` به `MAP` (تا دکمهٔ «ورود به باشگاه فشار خون» در گروه درست بیاید). فقط همین یک خط.
هیچ فایل دیگری از MNS، قالب، ووکامرس یا افزونه‌های دیگر را تغییر نده.
