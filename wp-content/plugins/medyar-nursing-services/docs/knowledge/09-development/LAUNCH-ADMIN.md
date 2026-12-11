# چک‌لیست لانچ ادمین MNS

قبل از بردن سایت به production:

1. مطمئن شوید هاست production زیررشته‌ی `develop.` ندارد و ثابت `MNS_DEV_TOOLS` تعریف نشده/`false` است.
2. این URLها باید **۴۰۴** شوند و در منوی «خدمات پرستاری» **نباید** دیده شوند:
   - `admin.php?page=mns-dev-tools`
   - `admin.php?page=mns-testcenter`
   - `admin.php?page=mns-selftest`
   - `admin.php?page=mns-e2e`
   - `admin.php?page=mns-db-status`
   - `admin.php?page=mns-reset`
3. Role-switch فرانت فقط روی host مجاز است.
4. داده‌ی دمو / کاربران E2E را purge کنید.
5. خلاصه‌ی هشدار شبانه (`mns_admin_digest_enabled`) را در صورت نیاز تنظیم کنید.
6. نقش‌های عملیاتی را به کاربران واقعی بدهید.

## تست سریع روی production (باید ۴۰۴)

به‌عنوان ادمین وارد شوید و هر URL را باز کنید؛ انتظار: صفحه‌ی «یافت نشد» با HTTP 404 و **بدون** آیتم منو.

```bash
# از ریشه‌ی وردپرس (WP-CLI) — روی production:
wp eval 'echo (class_exists("MNS_Admin_Dev_Hub") && MNS_Admin_Dev_Hub::allowed()) ? "BAD:allowed\n" : "OK:blocked\n";'
```

یا دستی در مرورگر (جایگزین `https://example.com`):

```
https://example.com/wp-admin/admin.php?page=mns-dev-tools
https://example.com/wp-admin/admin.php?page=mns-testcenter
https://example.com/wp-admin/admin.php?page=mns-selftest
https://example.com/wp-admin/admin.php?page=mns-e2e
https://example.com/wp-admin/admin.php?page=mns-db-status
https://example.com/wp-admin/admin.php?page=mns-reset
```

روی develop (یا با `define('MNS_DEV_TOOLS', true);`) این صفحات باید ۲۰۰ باشند و زیرمنوی «ابزار توسعه» دیده شود.
