# RUN-H PLAN

1. هدف: عمق ادمین ARP برای سفارش‌ها/تخصیص/تلفنی/پیشخوان؛ پوسته‌ی ARP حفظ می‌شود. [قطعی]
2. اول T-H.1: schema v5 (`audit`/`notes`)، دیکشنری `label()`، `fail/old`، hydrate، اعلان‌بیگانه، اسکلت nurse picker. [فرض]
3. سپس T-H.2→H.6 به ترتیب؛ فایل‌های مشترک فقط افزایشی. [قطعی]
4. فرض‌های محصولی §۱ RUN-H (علت لغو، reassign اجباری، ویرایش فقط submitted/assigned، میانگین قیمت، آستانه‌های هشدار) تا تأیید مالک اعمال می‌شوند. [فرض]
5. پیامک بیمار روی ویرایش ادمین فعلاً نه. [باز]
6. PHP محلی نیست؛ امضاها با grep؛ self-test گروه `admin`؛ commit/deploy نمی‌کنم. [قطعی]
7. گزارش‌ها در `docs/knowledge/09-development/reports/` + `PROGRESS-ADMIN.md`. [فرض مسیر مطابق RUNهای قبلی]
8. جداول v1–v4 دست‌نخورده؛ فقط `LATEST=5` و `sql_v5`. [قطعی]
9. `handle_phone_order` در T-H.5 حذف؛ مسیر `create_from_request`. [قطعی]
10. ابهام محصولی → `QUESTION-n.md`؛ حدس محصولی نمی‌زنم. [قطعی]
