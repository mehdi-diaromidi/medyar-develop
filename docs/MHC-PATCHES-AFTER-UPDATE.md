# پچ‌های وابسته به باشگاه‌های سلامت (MHC)

پلاگین اصلی `medyar-health-clubs` اختصاصی است و با آپدیت پلاگین‌های دیگر پاک نمی‌شود. تنها پچ بیرونی مجاز فاز ۱:

## ۱) گروه‌بندی منوی حساب — کلید `bp-club`

- **Target:** `wp-content/plugins/medyar-nursing-services/public/class-mns-nav-groups.php`
- **Change:** در `MNS_Nav_Groups::MAP` این خط را اضافه کنید (کنار `nurse-panel` / `nurse`):

```php
'bp-club' => 'panels',
```

- **Before:** بدون کلید `bp-club` (آیتم به گروه «حساب کاربری» می‌افتد).
- **After:** `'bp-club' => 'panels'` تا زیر «پنل‌ها و همکاری» بیاید.
- **Why:** دکمهٔ «ورود به باشگاه فشار خون» باید در همان گروه پنل‌ها باشد (بریف فاز ۱ / `02-DATA-AND-LOGIC` §۹).
- **Re-apply:** بعد از آپدیت `medyar-nursing-services`، `private const MAP` را باز کنید و وجود `'bp-club' => 'panels'` را چک کنید.
