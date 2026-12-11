# T-L.4 — ناحیه‌ی توسعه

## فایل‌ها
- `admin/class-mns-admin-dev-hub.php` — `allowed()` = `MNS_DEV_TOOLS` یا `MNS_E2E::host_allowed()`
- Selftest / E2E / TestCenter / Reset / Db_Status فقط وقتی allowed؛ منو زیر dashboard؛ URL مستقیم ⇒ ۴۰۴
- `docs/knowledge/09-development/LAUNCH-ADMIN.md`

## URLهای production که باید ۴۰۴ شوند
`mns-dev-tools`, `mns-testcenter`, `mns-selftest`, `mns-e2e`, `mns-db-status`, `mns-reset`

## تست نشده
هاست غیر-develop؛ AC-L-4 لیست ابزار و سازگاری host را چک می‌کند.
