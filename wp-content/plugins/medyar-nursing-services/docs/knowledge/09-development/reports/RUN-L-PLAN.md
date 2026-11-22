# RUN-L-PLAN (≤۱۰ خط)

1. بیماران = حساب WP + ردیف‌های mns_patients؛ لیست+۳۶۰. [فرض]
2. جستجوی سراسری AJAX با debounce + هدایت دقیق. [قطعی بریف]
3. نقش‌های پشتیبانی/مالی/مدیر پرستاران + capهای جزئی؛ CAP_MANAGE سازگار. [فرض]
4. ابزار توسعه فقط host_allowed / MNS_DEV_TOOLS. [قطعی]
5. بهداشت منو: ترتیب کار روزانه + کمک Help. [قطعی]
6. هشدارها از آستانه‌ها + digest cron با dedupe. [فرض]
7. بدون wp_die(403)؛ redirect+notice؛ null-safe؛ ارقام فارسی.
8. PHP محلی نیست ⇒ AC-L-* self-test.
