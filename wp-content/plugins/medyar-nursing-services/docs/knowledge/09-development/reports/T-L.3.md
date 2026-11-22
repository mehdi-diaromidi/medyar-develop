# T-L.3 — نقش‌ها و دسترسی‌ها

## فایل‌ها
- `includes/class-mns-roles.php` — caps جدید + نقش‌های فارسی + `cap_for_page` / `user_can_page`
- گیت منو: `admin/class-mns-admin-menu.php`
- گیت handlerها: Patients / Orders assign / Manual / Finance / Settings / Nurses

## نگاشت slug → cap
| slug | cap |
|------|-----|
| mns-dashboard, monitor, assign, manual-order, patients | mns_manage_orders |
| mns-nurses, coverage | mns_manage_nurses |
| mns-finance | mns_manage_finance |
| mns-reports | mns_view_reports |
| mns-services, settings, sms | mns_manage_settings |
| mns-audit | manage_options |

`manage_options` و `manage_mns` همه را باز می‌کنند. نقش‌ها: `mns_support` / `mns_finance` / `mns_nurse_manager`.

## تست نشده
ورود واقعی با هر نقش؛ AC-L-3 ثابت‌ها و نگاشت را چک می‌کند. Activator از قبل `MNS_Roles::register()` را صدا می‌زند.
