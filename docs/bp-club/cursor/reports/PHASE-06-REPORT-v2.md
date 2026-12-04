# گزارش فاز ۰۶ — v2 (پس از CHANGES)
وضعیت: آمادهٔ بازبینی  
تاریخ و ساعت: ۲۰۲۶-۱۲-۰۴ ~۰۷:۱۰ Asia/Tehran  
نسخهٔ افزونه: `0.1.13`

## ۱. چه اصلاح شد (نسبت به REVIEW)
1. **`rx` دیگر وضعیت را عوض نمی‌کند** — از نگاشت `decide()` حذف شد؛ REST برای `decision=rx` ⇒ ۴۰۰؛ UI فقط به `mhc_next=rx` می‌رود و پیام «نوشتن نسخه در فاز بعد» می‌ماند؛ پیامک نمی‌رود. **[تأییدشده]**
2. **D-05 نزدیک طرح:** سربرگ با «‹ بیماران من» + نشان «آماده بررسی شما» + نام بیمار؛ `partial-intake-summary.php` (کاشی+dl، بدون فرم)؛ کارت‌های رادیویی تصمیم؛ میانگین‌ها با `round` به عدد صحیح؛ جدول میانگین با ستون‌های ساعت (۸/۱۲/۱۶/۲۲ حتی اگر —)؛ برچسب فارسی حالت/علائم. **[تأییدشده]**
3. **چاپ A4:** ارقام فارسی، عنوان «پایش اولیه / بعد از دارو» (نه round انگلیسی)، خلاصهٔ پرونده، نمودار خط‌دار SVG (همان منطق MhcChart)، لوگو؛ PDF با `Page.printToPDF` + رستر صفحهٔ اول. **[تأییدشده]**
4. **ACL چهار حالت** با `wp_set_current_user` (نه admin bypass): پزشک دیگر / بیمار غیرپزشک / چاپ همان‌ها ⇒ «اجازهٔ این کار را ندارید.»؛ مالک OK. **[تأییدشده]**
5. **تصمیم‌ها:** `repeat→repeat_pending`، `in_person→awaiting_result`، پیام پزشک ذخیره، SMS کامل در لاگ، ثبت دوباره رد. **[تأییدشده]**
6. **`review_after`:** سوییچ پایش اولیه/بعد از دارو + «گزارش را دیدم» ⇒ `awaiting_result`؛ auto با ساعت +۵ روز + `tick_auto_seen` ⇒ `awaiting_result`؛ ساعت و `sms_mode=log_only` برگردانده شد. **[تأییدشده]**
7. **آیکن فیلد P-07:** `padding-inline-end:42px !important` + `text-align:left` تا placeholder روی آیکن ننشیند (DevTools: `pr=42px`, `ta=left`). **[تأییدشده]**
8. **D-04 badge** «آماده بررسی شما»؛ **داشبورد** به `MHC_Doctor_Patients::counts/query` وصل شد. **[تأییدشده]**

## ۲. فایل‌های اصلی تغییر v2
| فایل | توضیح |
|---|---|
| `includes/services/class-mhc-doctor-decisions.php` | بلاک rx؛ بدون prescribed |
| `includes/services/class-mhc-reports.php` | round صحیح؛ ستون همهٔ ساعات |
| `includes/services/class-mhc-print.php` | ACL سخت‌تر |
| `includes/services/class-mhc-doctor-patients.php` | badge آماده بررسی |
| `public/views/doctor/page-course.php` | D-05 بازطراحی |
| `public/views/doctor/partial-intake-summary.php` | خلاصهٔ فشرده |
| `public/views/doctor/page-dashboard.php` | آمار واقعی |
| `public/views/print/report.php` | چاپ کامل |
| `assets/js/club.js` | rx بدون REST؛ کارت رادیو |
| `assets/css/club.css` | decide/intake + آیکن فیلد |
| `medyar-health-clubs.php` | 0.1.13 |

## ۳. پذیرش بندهای REVIEW
| بند | وضعیت | شاهد |
|---|---|---|
| rx بدون prescribed | ✅ | seed: `rx_decide=ERR:…` و `rx_status_after=review`؛ UI `D-05-rx-placeholder-1440.png` |
| D-05 طرح | ✅ | `D-05-1440.png` / `D-05-375.png` — intakeTiles=4، decideCards=3، بدون فرم |
| میانگین گرد | ✅ | UI stats `۱۴۰/۹۰` و `۱۲۸/۸۳`؛ محاسبه دستی زیر |
| چاپ فارسی+نمودار+PDF | ✅ | `print-report-1440.png`، `print-report-a4.pdf`، `print-preview-a4-1440.png` (svg=2، fa digits، بدون round لاتین) |
| ACL×۴ | ✅ | seed: other/patient/print_other/print_patient همگی denied |
| repeat / in_person / double | ✅ | seed + SMS متن کامل در لاگ |
| review_after + auto | ✅ | `D-05-review-after-1440.png` (seenBtn)؛ `auto_seen_status=awaiting_result` |
| ۳۷۵ D-04/D-05 | ✅ | `D-04-375.png` / `D-05-375.png` |
| آیکن فیلد | ✅ | `v3-fields-legend-1440.png` / `P-07-fields-1440.png` + pad 42px |
| داشبورد آمار | ✅ | `D-01-1440.png` stats غیرصفر (`۲`,`۳`,`۰`,`۷`) |

## ۴. اثبات میانگین (با round)
ورودی seed (فقط recorded؛ missed در میانگین نیست):  
صبح = نوبت اول هر روز: روز۱ (۱۴۰+۱۳۸)/۲ و (۹۰+۸۸)/۲ · روز۲ (۱۴۲+۱۴۰)/۲ و (۹۱+۸۹)/۲  
⇒ خلاصهٔ دست‌ها سپس میانگین دو روز با `round` معمولی ⇒ **۱۴۰/۹۰**.  
شب = نوبت آخر هر روز ⇒ **۱۲۸/۸۳**. جاافتاده ۲؛ بالای ۱۴۰/۹۰ = ۳.

## ۵. پیامک‌ها (log_only)
```
علی عزیز، نتیجهٔ بررسی پزشک آماده است.
https://develop.medyarco.com/bp-club/?mhc_panel=patient&mhc_page=course&course=37
```
(و مشابه برای course تکرار پایش)

## ۶. تست‌ها
- lint: `php -l` همهٔ PHPهای تغییرکرده ⇒ بدون خطا **[تأییدشده]**
- دیپلوی develop از طریق FTP با IP از DNS 8.8.8.8
- ساعت آزمایشی بدون shift و `sms_mode=log_only` در پایان seed
- اسکریپت یک‌بارمصرف seed از ریشهٔ develop حذف شد

## ۷. آنچه انجام نشد / ریسک
- پیش‌نمایش چاپ کروم به‌صورت UI دیالوگ Print در CDP در دسترس نبود؛ شاهد = `Page.printToPDF` + رستر صفحهٔ اول با PyMuPDF (`print-preview-a4-1440.png`) به‌اضافهٔ شات وب چاپ.
- روی develop user پزشک و بیمار دورهٔ ۱۲ هر دو uid=۷۹اند؛ ACL بیمار با uid جدا (۸۳، غیرپزشک) تست شد.
