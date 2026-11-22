# RUN-I DONE

تمام کارت‌های T-I.1 … T-I.4 پیاده شد.

## خلاصه
- T-I.1: لیست ARP (views/filters/hydrate/bulk/CSV) + آستانه‌ها در settings
- T-I.2: پروفایل ۳۶۰ تب‌دار (پوشش فقط‌خواندنی، عملکرد، درآمد، سفارش، یادداشت)
- T-I.3: صف بررسی + چک‌لیست اعتبار + دلایل رد + بعدی
- T-I.4: schema v6 `demand_misses` + صفحه پوشش ماتریس + CSV

## لازم روی develop
1. اجرای migration تا schema v6
2. self-test گروه admin (AC-H-* + AC-I-1…10)
3. UI smoke: لیست پرستاران، پروفایل، پوشش

## محدودیت
PHP محلی نیست؛ commit/deploy نشد.
