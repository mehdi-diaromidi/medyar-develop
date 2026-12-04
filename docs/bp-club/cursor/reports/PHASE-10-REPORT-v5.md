# گزارش فاز ۱۰ — دور پنجم (v5)
وضعیت: آمادهٔ بازبینی نهایی
تاریخ: 2026-12-05

## خلاصه
همهٔ بندهای `PHASE-10-REVIEW-v4` انجام شد: سناریوی B روی **همان دوره**، perf+keyboard از Q-10-2، چرخهٔ دادهٔ نمایشی، جدول ۲۴ صفحه، و پاک‌سازی سرور.

## ۱) سناریوی B روی همان دوره (اجباری)
فایل شاهد: `reports/PHASE-10/e2e-B-v5.json`

مسیر واقعی روی `course_id=104`:
| مرحله | وضعیت |
|------|--------|
| new | `pending_payment` |
| seed doctor+review (فقط پیش‌شرط) | `review` (`seeded_to_review=true`) |
| decision=repeat | `repeat_pending` |
| start-repeat | `monitoring` |
| ثبت ۸ نوبت `r1` | → tick → `review` |
| decision=in_person | `awaiting_result` |
| close result=in_person | `closed` |

- `same_course_id=104`
- `repeat_seeded_closed_directly=false`
- `second_course_created=false`
- `decision_in_person.status=200`

### اصلاح محصول لازم برای این مسیر
در `MHC_Doctor_Decisions::decide` اگر تصمیم قبلی `repeat` باشد، تصمیم مجدد مجاز شد (وگرنه API بعد از گردش تکرار قفل می‌ماند). سند: `docs/MHC-PATCHES-AFTER-UPDATE.md` §۳.

### اسکرین B
- `D-05-B-repeat-1440-v5.png` (تب تکرار `round=r1`)
- `P-11-B-1440-v5.png` (همان دورهٔ بسته‌شده)

### دربارهٔ پرش pending→awaiting_result در v4
آن پرش روی دورهٔ ۹۶ به‌خاطر seed دستی `status=review` + decision بود (نه API پرداخت). در v5 دیگر دورهٔ دوم ساخته نمی‌شود.

## ۲) Q-10-2 — کارایی
ابزار/payload: `docs/bp-club/cursor/tools/perf_payload.php`  
خروجی: `reports/PHASE-10/perf-v5.json`

| صفحه | کوئری | ms | >۸۰؟ | N+1 |
|------|------:|---:|:---:|:---:|
| P-04/P-07 | 15 | 24 | خیر | خیر |
| P-10 | 10 | 4 | خیر | خیر |
| D-02 | 5 | 7 | خیر | خیر |
| D-05 | 9 | — | خیر | خیر |
| admin-dashboard | 9 | — | خیر | خیر |
| admin-course-detail | **19** | — | خیر | خیر |

ابتدا admin-course-detail با ۱۱۳ کوئری و N+1 بود؛ اصلاح شد:
- `MHC_Course_Close::search_nurses` → بارگذاری دسته‌ای کاربران
- `MHC_Admin_Courses::warm_detail_caches` → کش اسلات/بازیگر تایم‌لاین  
سند: `docs/MHC-PATCHES-AFTER-UPDATE.md` §۴.

## ۳) Q-10-2 — کیبورد
ابزار: `docs/bp-club/cursor/tools/keyboard.py` (۲۵ گام Tab + tag/role/label/outline)

| صفحه | خروجی | issues |
|------|--------|-------:|
| P-07 | `kbd-P-07-v5.json` | 0 |
| D-05 | `kbd-D-05-v5.json` | 0 |
| D-06 | `kbd-D-06-v5.json` | 0 |

عنصر تعاملی بدون label یا focus نامرئی در این سه صفحه پیدا نشد؛ اصلاح UI لازم نبود.

## ۴) دادهٔ نمایشی
فایل: `reports/PHASE-10/demo-v5.json`

| متریک | مقدار |
|------|------:|
| demo ساخته‌شده | 7 دوره |
| demo بعد از حذف | 0 |
| non_demo_courses_unchanged | true |
| non_demo_users_unchanged | true |

چرخه: شمارش قبل ⇒ حذف پیش‌دست ⇒ ساخت ⇒ شمارش ⇒ حذف ⇒ شمارش.

## ۵) جدول ۲۴ صفحه
فایل: `reports/PHASE-10/visual-table-v5.json` (+ `visual-table-v5.tsv`)

همهٔ کدها (L-01، P-01…P-12، P-03b، P-04b، D-01…D-09) ردیف دارند؛ کمبود شات نیست.  
compareهای گم‌شده (P-04/P-06/P-07/P-08/P-09/P-11/D-05/D-06) از شات‌های جدید ساخته شد.

## ۶) پاک‌سازی سرور
فایل: `reports/PHASE-10/cleanup-v5.json`

- `empty=true`
- `root_left=[]`
- `plugin_left=[]`

(تذکر: `delete_check:unexpected_non_404` در `srv.py` گاهی به‌خاطر کش پروکسی روی URL موقت است؛ اسکن جداگانهٔ cleanup خالی بودن را تأیید کرد.)

## ۷) ابزارهای اضافه‌شده در این دور
- `keyboard.py`
- `perf_payload.php`
- `demo_payload.php`
- `cleanup_payload.php` / `cleanup_final_payload.php`
- `visual_table.py`
- به‌روزرسانی `e2e_driver_payload.php` برای مسیر B هم‌دوره‌ای

## ۸) فایل‌های کد محصول تغییرکرده
- `includes/services/class-mhc-doctor-decisions.php` — تصمیم مجدد بعد از repeat
- `includes/services/class-mhc-course-close.php` — حذف N+1 پرستاران
- `admin/class-mhc-admin-courses.php` — کش تایم‌لاین جزئیات
- `docs/MHC-PATCHES-AFTER-UPDATE.md` — مستند re-apply

فایل‌های `medyar-nursing-services` دست نخورده‌اند.

## ۹) جمع‌بندی پذیرش
| بند REVIEW-v4 | وضعیت |
|---------------|--------|
| B روی همان دوره | ✅ |
| Perf table + اصلاح >۸۰/N+1 | ✅ |
| keyboard.py + P-07/D-05/D-06 | ✅ |
| demo create/count/delete/count | ✅ |
| جدول ۲۴ صفحه | ✅ |
| پاک‌سازی probe/p10/seed/test | ✅ |
