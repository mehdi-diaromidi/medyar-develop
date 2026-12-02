# طرح فاز ۰۲
1. فهم: عضویت پزشک D-01/D-02، صف/رد/تعلیق، ادمین تأیید/رد + لیست پزشکان، invite_code، SMS log_only، پروفایل قابل‌ویرایش.
2. الگو: MNS application.php، nurse-signup، nurse-applications، files، page-profile، admin-nurses، nurse-review، MNS_Sms.
3. فایل‌ها: services doctors/applications/files(+reuse MNS)، public doctor signup/pending/profile، admin doctors list/review، settings SMS tab، audit.
4. فرض: فیلدها از PRODUCT §۹؛ استان/شهر و uploader عین پرستاری؛ قوانین `/bp-club-doctor-rules/`.
5. فرض: تأیید ⇒ نقش mhc_doctor + status=approved + `DR-`+۵ کاراکتر یکتا.
6. فرض: SMS همهٔ رویدادهای §۱۱ از حالا در تنظیمات (روشن/متن/پترن/آزمایشی) ولی mode=log_only.
7. فرض: ویرایش پروفایل status را عوض نمی‌کند؛ تغییر نظام/مدارک ⇒ SMS مدیر + audit.
8. فرض: اسکرین ۳۷۵ با CDP Emulation (نه --window-size) طبق REVIEW-v3.
9. پذیرش: D-01/D-02 PNG؛ سناریوهای اعتبارسنجی/رد/تأیید/تعلیق/فایل امن روی develop.
