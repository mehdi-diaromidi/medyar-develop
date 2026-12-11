# T-L.2 — جستجوی سراسری

## فایل‌ها
- `admin/class-mns-admin-search.php` — AJAX + صفحه‌ی نتایج + admin bar
- `assets/js/admin.js` — نوار جستجو، debounce، میان‌بر `/`
- `assets/css/admin.css` — `.mns-global-search*`
- `public/class-mns-assets.php` — `searchNonce` / `searchPage`

## ساخته شد
جستجوی دسته‌بندی‌شده (سفارش/بیمار/پرستار/فاکتور)، سقف ۸، تطابق دقیق ⇒ `direct` redirect، نقش‌ها با `user_can_page`.

## تست نشده
AJAX زنده در مرورگر؛ AC-L-2 شکل خروجی را چک می‌کند.
