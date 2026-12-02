# طرح فاز ۰۳
1. فهم: D-03 داشبورد پزشک (خوشامد، آمار، آماده بررسی، بیماران دیگر، سوییچ در دسترس، لینک، امتیاز)، D-07 معرفی بیمار (کپی لینک + SMS با سقف روزانه)، P-02 لندینگ `/bp/<CODE>` + اتصال `mhc_invites` / کوکی `mhc_ref`.
2. الگو: MNS `page-dashboard.php` + `initNurseDash` / `/nurse/me/accepting`؛ ARP `class-arp-referral-code.php` + `invite-url.php` برای کوکی/لینک.
3. فایل‌ها: REST `mhc/v1/doctor/me/available`؛ سرویس invites؛ تکمیل `MHC_Rewrite::handle_invite` (به‌جای placeholder)؛ views doctor dashboard / invite؛ SMS رویدادهای دعوت + «بیمار با لینک شما ثبت‌نام کرد» (هوک صدا در فاز ۴).
4. فرض: سوییچ فقط روی تخصیص خودکار اثر دارد؛ لینک خود پزشک برای approved فعال می‌ماند؛ **پزشک suspended/rejected/pending ⇒ لینک بی‌اثر** با پیام مؤدبانه + لینک لندینگ (A-02-1).
5. فرض: سقف SMS از `invite_sms_daily_limit` (پیش‌فرض ۱۰)؛ شمارش رکوردهای `channel=sms` امروز؛ رد سروری دعوت یازدهم و تکراری همان شماره در همان روز؛ ریست با ساعت آزمایشی فردا.
6. فرض: کوکی امضاشده `mhc_ref` ۷ روز (`invite_valid_days`)؛ اگر وارد است user meta هم؛ channel=link یا sms (?param).
7. فرض: تا وقتی دوره نیست (فاز ۴)، لیست‌های داشبورد خالی با متن راهنما؛ آمار صفر درست؛ امتیاز «هنوز امتیازی ندارید».
8. فرض: اسکرین ۳۷۵ فقط با CDP Emulation.setDeviceMetricsOverride؛ ۱۴۴۰ با clearDeviceMetrics قبل از شات.
9. پذیرش: D-03/D-07/P-02 مثل PNG؛ سوییچ رفرش/خطا/دو تب؛ SMS یازدهم رد؛ مهمان و واردشده هر دو اتصال؛ کد اشتباه و پزشک تعلیق‌شده ⇒ پیام.
