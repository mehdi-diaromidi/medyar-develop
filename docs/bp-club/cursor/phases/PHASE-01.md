# فاز ۰۱ — اسکلت افزونه، داده، تنظیمات و ورود به باشگاه

## هدف
افزونهٔ `medyar-health-clubs` نصب‌شدنی و امن، با همهٔ جدول‌ها، تنظیمات، نقش پزشک، مسیر صفحه‌ها، شِل پنل‌ها و صفحهٔ انتخاب نقش (P-01) و دکمهٔ ورود در منوی حساب.

## اول بخوان (پرستاری)
`medyar-nursing-services.php`، `includes/class-mns-autoloader.php`، `includes/db/class-mns-schema.php` + migrations، `includes/class-mns-settings.php` (یا معادل)، `public/class-mns-pages.php`، `public/templates/mns-nurse.php`، `public/views/nurse/layout.php`، `public/class-mns-assets.php`، `public/views/partials/icons.php`، `public/class-mns-nav-groups.php`، `includes/domain/class-mns-time.php`.

## بساز
1. هدر افزونه، ثابت‌ها (`MHC_VERSION`، `MHC_PLUGIN_DIR/URL`)، autoloader، boot؛ بررسی فعال بودن MNS (اگر نه: notice و هیچ کار دیگری).
2. `MHC_Schema` با همهٔ جدول‌های `02-DATA-AND-LOGIC.md` §۳ و سازوکار migration افزایشی.
3. `MHC_Settings` با همهٔ کلیدهای §۶ و پیش‌فرض‌ها (هنوز صفحهٔ تنظیمات کامل لازم نیست؛ فقط یک صفحهٔ ادمین «تنظیمات» با تب «عمومی» که price، doctor_share_percent، sms_mode و payment_test_mode را ذخیره کند).
4. نقش `mhc_doctor` و capabilityهای `mhc_doctor_panel`، `mhc_manage`.
5. `MHC_Course_Machine` (فقط اسکلت: دیکشنری وضعیت‌ها، برچسب‌های فارسی `MHC_Labels`، متد `transition()` با تراکنش + audit + هوک؛ انتقال‌ها در فازهای بعد پر می‌شوند).
6. `MHC_Clock` = پوستهٔ نازک روی `MNS_Time::now()`.
7. `MHC_Icons::get()` با ۱۷ آیکن جدید (`docs/bp-club/mockups/icons/`) + fallback به `mns_icon()`.
8. `MHC_Pages`: ساخت برگه‌ها هنگام فعال‌سازی (`/bp-club/`، `/blood-pressure-club/`، `/bp-club-rules/`، `/bp-club-doctor-rules/`) + rewrite `/bp/<CODE>` (فعلاً فقط placeholder) + URL ساز `panel_url( $panel, $page )`.
9. شِل پنل بیمار و پزشک (`public/views/patient/layout.php`، `public/views/doctor/layout.php`) عیناً با ساختار شِل پرستار (سایدبار، منوی طرح‌ها، نسخهٔ موبایل). صفحه‌های داشبورد فعلاً یک کارت «به‌زودی» ساده.
10. assets: enqueue CSS/JS پرستاری که در `02` §۲ آمده + `assets/css/club.css` (انتقال تمیز kit.css؛ `03-UI-GUIDE` §۱) + `assets/js/club.js` (خالی ولی آماده).
11. **P-01** صفحهٔ انتخاب نقش (داخل قالب سایت، مثل طرح). منطق: مهمان ⇒ ورود؛ فقط بیمار ⇒ پنل بیمار؛ فقط پزشک تأییدشده ⇒ پنل پزشک؛ هر دو ⇒ صفحهٔ انتخاب؛ هیچ‌کدام ⇒ صفحهٔ انتخاب («بیمار هستم» ⇒ عضویت بیمار [فاز ۴، فعلاً placeholder]، «پزشک هستم» ⇒ عضویت پزشک [فاز ۲]).
12. آیتم منوی حساب «ورود به باشگاه فشار خون» (کلید `bp-club`) + همان یک خط در `MNS_Nav_Groups::MAP`.
13. شورت‌کد `[mhc_bp_banner]`: یک بنر ساده هم‌سبک لندینگ (عنوان، یک خط توضیح، دکمه) که به لندینگ لینک می‌دهد.
14. `MHC_Audit::log()`.

## پذیرش
- فعال/غیرفعال کردن افزونه روی develop بدون خطا؛ جدول‌ها ساخته می‌شوند؛ غیرفعال کردن MNS ⇒ فقط notice.
- P-01 در ۱۴۴۰ و ۳۷۵ مطابق طرح؛ منطق ریدایرکت‌ها برای ۵ حالت کاربر درست.
- دکمهٔ منوی حساب در گروه «پنل‌ها و همکاری» هم در سایدبار و هم در منوی هدر.
- شِل هر دو پنل عیناً مثل پنل پرستار (اسکرین‌شات کنار هم).
- تنظیمات عمومی ذخیره و بازخوانی می‌شود.
- هیچ تغییری در رفتار/ظاهر پرستاری و همکاران (رگرسیون).
