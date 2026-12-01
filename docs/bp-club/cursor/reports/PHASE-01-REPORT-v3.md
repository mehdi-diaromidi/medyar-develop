# گزارش فاز ۰۱ — v3 (پاسخ به REVIEW-v2)
وضعیت: آمادهٔ بازبینی مجدد
تاریخ: ۲۰۲۶-۱۲-۰۲ ~۰۰:۵۰ Asia/Tehran

فقط موارد اجباری `PHASE-01-REVIEW-v2.md`.

## ۱. آیکن غول‌پیکر «به‌زودی»
علت: کلاس `mns-page-header__icon` بدون اندازه؛ SVG ستون را پر می‌کرد.

اصلاح:
- `assets/css/club.css`: `.mns-page-header__icon` و `.bp-card__title .mns-icon` → ۲۴px
- `mhc_icon()`: `width="24" height="24"` روی SVG
- داشبورد بیمار/پزشک و `page-soon`: کارت `bp-card` + آیکن `clock` ۲۴px + یک خط متن

شاهد: `patient-shell-1440.png` / `doctor-shell-1440.png` — آیکن clock و عنوان صفحه کوچک و هم‌اندازهٔ طرح.

## ۲. آیکن «دوره‌های من»
`public/nav/patient.php`: `club-card` → `list`. دیپلوی شد.
شاهد: `patient-shell-1440.png` — آیتم «دوره‌های من» با آیکن list.

## ۳. اسکرین‌شات‌های واقعی viewport (A-01-1)
روش: Chrome معمولی همان باینری + پروفایل `%LOCALAPPDATA%\mhc-shots-profile` (لاگین‌شده توسط صاحب پروژه روی `/medlogin`) در `--headless=new` با `--window-size=W,H` و `--screenshot=…`. بدون iframe، بدون چسب‌کاری.

| فایل | اندازه | محتوا |
|---|---|---|
| `PHASE-01/P-01-1440.png` | 1440×900 | لندینگ نقش‌انتخاب؛ admin bar؛ لاگین‌شده |
| `PHASE-01/P-01-375.png` | 375×812 | همان لندینگ موبایل |
| `PHASE-01/patient-shell-1440.png` (+closed/open) | 1440×900 | شِل بیمار + به‌زودی ۲۴px |
| `PHASE-01/patient-shell-375-open.png` (+closed) | 375×812 | شِل بیمار موبایل (منوی بسته؛ A-01-1) |
| `PHASE-01/doctor-shell-1440.png` (+closed/open) | 1440×900 | شِل پزشک + به‌زودی ۲۴px |
| `PHASE-01/doctor-shell-375-open.png` (+closed) | 375×812 | شِل پزشک موبایل |
| `PHASE-01/nurse-shell-1440.png` | 1440×900 | شِل پرستار (مرجع هم‌تراز) |

گوشه‌های تصویر نوار سیاه ندارند؛ ابعاد فایل = viewport.

مهمان (پروفایل پرتاب‌شدنی بدون کوکی):
| درخواست | URL نهایی |
|---|---|
| `/bp-club/` | `/?login=1&redirect_to=…/bp-club/` |
| `/bp-club/?mhc_panel=doctor&mhc_page=dashboard` | `/?login=1&redirect_to=…doctor…` |

فایل‌ها: `guest-redirect-*.png` + `guest-redirect-*.url.txt`.

## MNS
آیا در این دور (و کل فاز ۱) به فایل دیگری از MNS غیر از خط `bp-club` در `public/class-mns-nav-groups.php` دست زدم؟ **خیر.**

## دیپلوی این دور
اصلاح آیکن‌ها از قبل روی develop بود؛ این دور فقط اسکرین‌شات تازه با پروفایل `mhc-shots-profile`.
