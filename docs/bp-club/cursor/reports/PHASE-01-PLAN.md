# طرح فاز ۰۱
1. فهم: اسکلت `medyar-health-clubs` با جداول، تنظیمات، نقش پزشک، شِل پنل‌ها، P-01، دکمهٔ منوی حساب، بنر، audit؛ بدون منطق پایش/پرداخت.
2. الگو: MNS (activator، schema/migrations، pages/templates، assets، layout، patient-entry برای منو، roles، audit، order-machine برای transition اسکلت).
3. فایل‌ها: `medyar-health-clubs.php` + includes/{autoloader,db,domain,services} + public/{pages,assets,templates,views,nav,shortcodes} + admin/{menu,settings} + assets/{css,js,img,icons} + یک خط `MNS_Nav_Groups::MAP`.
4. فرض: برگه‌ها با `wp_insert_post` روی activate ساخته می‌شوند (طبق بریف؛ برخلاف MNS فعلی).
5. فرض: «بیمار» = ردیف `mhc_patients`؛ «پزشک تأییدشده» = `mhc_doctors.status=approved`.
6. فرض: مهمان → `/?login=1&redirect_to=` مثل پرستاری.
7. فرض: منوی حساب کلید `bp-club` → `/bp-club/`؛ MAP فقط `'bp-club'=>'panels'`.
8. فرض: `sms_mode=log_only` و `payment_test_mode` فقط در settings؛ SMS واقعی نه.
9. club.css = kit تمیز (بدون mk/font-face/bp-illu)؛ آیکن‌ها از `mockups/icons`.
10. پذیرش: activate/جدول/P-01/ریدایرکت/شِل/تنظیمات/رگرسیون روی develop.
