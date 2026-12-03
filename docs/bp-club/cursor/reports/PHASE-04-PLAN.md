# طرح فاز ۰۴
1. فهم: P-03 عضویت بیمار (+ کارت پزشک اگر لینک)، P-03b قوانین، صفحهٔ دوره با track، پرداخت P-04، صف تخصیص P-04b، انقضای ۷روزه، admin دوره‌ها.
2. الگو: MNS invoice pay + gateway/wallet REST؛ nurse-rules؛ new-order استان/شهر؛ assignment هم‌شهر/استان.
3. فایل‌ها: patients/courses/payments سرویس‌ها؛ REST پرداخت؛ views patient signup/rules/course؛ admin courses+queue؛ cron `mhc_tick`.
4. فرض: یک دورهٔ باز همزمان؛ لینک معتبر ⇒ doctor_id + source=link؛ بعد پرداخت intake یا awaiting_doctor.
5. فرض: `payment_test_mode` فقط develop+مدیر؛ زرین‌پال تا درگاه بدون پرداخت واقعی؛ idempotent finalize.
6. فرض: assignment_mode auto/manual طبق §۴؛ بی‌پزشک ⇒ صف + یک SMS مدیر؛ SMS ثبت‌نام پزشک در ثبت‌نام (نه فقط پرداخت).
7. فرض: pending_payment و invite بدون signup بعد از ۷ روز (ساعت آزمایشی) ⇒ expired / انقضای لینک.
8. فرض: اسکرین ۳۷۵ با CDP Emulation؛ نوار پرداخت موبایل مثل MNS.
9. پذیرش: موکاپ‌ها + سناریوهای لینک/بدون‌لینک/auto/کیف‌پول/شکست درگاه/دوبار کلیک/انقضا.
