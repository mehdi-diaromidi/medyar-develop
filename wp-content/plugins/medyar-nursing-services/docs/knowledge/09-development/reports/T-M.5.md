# T-M.5 — شیفت ۰–۴

## یافته‌ها
- پیش‌فرض `MNS_Settings::default_slots()`: `0-4` با `closed=false`؛ مهاجرت `migrate_night_slot` موجود.
- CSS شبکه‌های بازه: `repeat(6, …)` برای nvl/slots.
- JS آیکن `0-4` موجود.
- `AC-A13-4` مسیر بسته را موقتاً روی `0-4` می‌آزماید و پیش‌فرض باز را assert می‌کند.

## اصلاح‌شده در این کارت
- فیکسچر پرستار `availability.php`: `0-4` دیگر `closed`
- فیکسچر بیمار `new_order.php`: `0-4` دیگر `disabled`
- selftest سناریو: خاموش‌کردن همه‌ی بازه‌ها شامل `0-4`

## باقی‌مانده‌ی بی‌خطر
- `repeat(5` در CSS مربوط به stamps/qo cats است، نه بازه‌های زمانی.
