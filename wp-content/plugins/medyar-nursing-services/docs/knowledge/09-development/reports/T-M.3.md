# T-M.3 — فرم زنده‌ی پرستار

## فایل‌ها
- `public/views/nurse/partials/checklist-live.php` — فرم کامل per-service + gated ended + همه عادی
- `public/views/nurse/page-checklist.php` — مسیر زنده → partial
- `assets/js/public.js` — readValue multi/text/note؛ REST draft/final؛ all-normal
- `assets/css/public.css` — `.mns-ncl--live*`
- `includes/services/class-mns-execution.php` — `notes` در payload پرستار
- self-test: `AC-M-6`

## تست‌نشده روی مرورگر
ذخیره‌ی REST زنده، آفلاین، دو خدمت واقعی، ثبت نهایی پس از ended.
