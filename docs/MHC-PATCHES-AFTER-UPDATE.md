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

## ۲) سخت‌گیری status کدهای مالکیت REST (فاز ۱۰)

- **Target:** `wp-content/plugins/medyar-health-clubs/includes/services/class-mhc-doctor-decisions.php`
- **Change:** در `MHC_Doctor_Decisions::owned_course` خطاهای «اجازهٔ این کار را ندارید» با `WP_Error(..., array('status' => 403))` برگردانده می‌شوند.
- **Why:** رد دسترسی پزشک غیرمالک باید 403 باشد (نه 400) تا API و گزارش امنیتی درست بماند.
- **Re-apply:** بعد از آپدیت، متد `owned_course` را جستجو کنید و دو مسیر forbidden (doctor row missing / doctor_id mismatch) را چک کنید که `status => 403` دارند.

- **Target:** `wp-content/plugins/medyar-health-clubs/includes/services/class-mhc-slots.php`
- **Change:** در `MHC_Slots::owned_course` برای بیمار غیرمالک، `WP_Error` همراه `status => 403` شد.
- **Why:** `slots/{id}/record` برای کاربر غیرمالک باید 403 برگرداند.
- **Re-apply:** `private static function owned_course` را باز کنید و خطای permission را با `status => 403` نگه دارید.

- **Target:** `wp-content/plugins/medyar-health-clubs/includes/services/class-mhc-ratings.php`
- **Change:** در `MHC_Ratings::submit` حالت عدم مالکیت بیمار روی دوره با `status => 403` برگشت داده می‌شود.
- **Why:** `courses/{id}/rate` برای غیرمالک باید forbidden باشد.
- **Re-apply:** ابتدای `submit` را چک کنید: خطای «اجازه ندارید.» باید data شامل `status=403` داشته باشد.

- **Target:** `wp-content/plugins/medyar-health-clubs/includes/rest/class-mhc-rest-course.php`
- **Change:** map خطا از 400 ثابت به `error_status(WP_Error)` تغییر کرد تا اگر سرویس `status` داده باشد همان status ارسال شود.
- **Why:** حفظ تفکیک validation=400 و ownership=403 در REST response.
- **Re-apply:** وجود helper خصوصی `error_status` و استفاده‌اش در مسیرهای `post_record`, `post_rate`, `post_intake`, `post_schedule`, `post_start_phase2`, `post_start_repeat`, `post_new_course`.

- **Target:** `wp-content/plugins/medyar-health-clubs/includes/rest/class-mhc-rest-doctor.php`
- **Change:** map خطا در `post_decision`, `post_seen`, `post_prescription` به `error_status(WP_Error)` وصل شد.
- **Why:** خطاهای مالکیت پزشک غیرمالک در `decision` و `write-rx` با 403 بازگردند.
- **Re-apply:** helper `error_status` و جایگزینی `400` ثابت در سه endpoint را بعد از آپدیت دوباره اعمال کنید.

## ۳) تصمیم مجدد پزشک بعد از گردش «تکرار» (فاز ۱۰)

- **Target:** `wp-content/plugins/medyar-health-clubs/includes/services/class-mhc-doctor-decisions.php`
- **Change:** در `decide()` اگر تصمیم قبلی `repeat` باشد، پزشک می‌تواند دوباره تصمیم بگیرد (`rx` / `repeat` / `in_person`).
- **Why:** مسیر بریف B: تکرار پایش ⇒ برگشت به `review` ⇒ تصمیم «مراجعه حضوری» روی **همان دوره**.
- **Re-apply:** بلوک چک تصمیم قبلی را پیدا کنید؛ شرط باید `&& 'repeat' !== $prev_decision` باشد.

## ۴) کاهش N+1 در جزئیات دوره ادمین / جستجوی پرستار (فاز ۱۰)

- **Target:** `wp-content/plugins/medyar-health-clubs/includes/services/class-mhc-course-close.php`
- **Change:** در `search_nurses` بعد از SELECT پرستاران تأییدشده، کاربران با یک `get_users(include=…)` بارگذاری می‌شوند (نه `get_userdata`/`is_approved_nurse` در حلقه).
- **Why:** صفحهٔ جزئیات دوره ادمین قبلاً >۱۰۰ کوئری می‌زد.
- **Re-apply:** حلقهٔ قدیمی `foreach ($ids as $nid) { is_approved_nurse; get_userdata }` را نگه ندارید.

- **Target:** `wp-content/plugins/medyar-health-clubs/admin/class-mhc-admin-courses.php`
- **Change:** `warm_detail_caches()` اسلات‌ها و نام بازیگران timeline را از قبل در کش می‌گذارد تا `slot_ordinal_label` / `audit_detail` دوباره به DB نزنند.
- **Why:** جلوگیری از N+1 روی `mhc_slots` و `wp_users` هنگام رندر تایم‌لاین.
- **Re-apply:** بعد از `timeline()` در `render_detail` باید `warm_detail_caches($slots,$events)` صدا زده شود.
