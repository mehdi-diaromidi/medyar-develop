# T-H.6 — پیشخوان عملیاتی

زمان: 2026-11-22 · [فرض] بدون اجرای PHP محلی / بدون دیپلوی

## ساخته‌شده

- `admin/views/dashboard.php` — بورد امروز (ستون/بازه از `slot_options`)، KPI با پیوند فیلتر، نوار هشدار، لیست‌های hydrate‌شده، نمودار SVG ۱۴ روز
- `includes/services/class-mns-admin-stats.php` — `board_chip`, SLA helpers (`order_is_late`, `order_unassigned_near_start`), `today_board_slots`, `unpaid_totals`, `ops_alerts`, `chart_daily_14`, `chart_svg_14`
- `admin/class-mns-dashboard-widget.php` — ویجت `wp-admin/index.php` (الگوی `Arp_Dashboard_Widget`)
- `admin/class-mns-admin.php` — `MNS_Dashboard_Widget::init()`
- `includes/class-mns-autoloader.php` — map ویجت
- `assets/css/admin.css` — alert bar، today board، chart، KPI blue/red

## رفتار کلیدی

| بخش | منبع داده / پیوند |
|-----|-------------------|
| چیپ بورد | بدون پرستار · تخصیص‌یافته · در حال انجام · پایان‌یافته · تأخیر (`admin_alert_late_min`) |
| KPI بدون تخصیص | + شمار «شروع تا N دقیقه» با `admin_alert_unassigned_min` |
| KPI پرداخت‌نشده | جمع مبلغ + تعداد → مالی `tab=unpaid` |
| هشدار پرداخت | فاکتور `unpaid` قدیمی‌تر از `invoice_remind.after_hours` |
| هشدار عضویت | `pending` با `applied_at` > ۲۴h |

## نتوانستم اجرا/تست کنم

- رندر `mns-dashboard` و ویجت wp-admin روی سرور [تست نکردم]
- self-test گروه admin [تست نکردم]

## فرض‌ها

- [فرض] شمارش نمودار سفارش بر اساس `DATE(orders.created_at)` و درآمد بر اساس `DATE(payments.created_at)` (هم‌راستا با `bubbles.today`)
- [فرض] «پایان‌یافته» = `service_ended|invoiced|paid|completed`
- [فرض] پیگیری پرداخت = فاکتور unpaid قدیمی‌تر از آستانه‌ی `invoice_remind`

## تغییرات schema

- ندارد (همان v5 از T-H.1)