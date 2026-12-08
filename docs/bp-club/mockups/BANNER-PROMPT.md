# بنر باشگاه فشار خون برای صفحهٔ اصلی — پرامپت تصویر (بدون متن)

زبان تصویری صفحهٔ اصلی مدیار (develop.medyarco.com) این است و بنر باید همین باشد:

- **پنل آبی یکدست برند** با گوشه‌های گرد، چند **قوس سفید خیلی نازک** و چند نقطهٔ ریز سفید روی آن؛
- **عکس واقعی انسان** (پزشک با روپوش سفید و گوشی پزشکی)، دوربُری‌شده، داخل یک **قاب قوسی (arch)**
  به رنگ فیروزه‌ای/آبیِ روشن‌تر؛
- **کاشی‌های کوچک سفید گوشه‌گرد** با یک آیکون آبی، شناور دور عکس؛
- اشیای **سه‌بعدی براق** (مثل قرص و تخته‌شاسی صفحهٔ اصلی) با **قرمز** به‌عنوان رنگ تأکید؛
- متن سفید روی آبی؛ دکمه‌ها سفید با نوشتهٔ آبی.

تصویر مرجع را ضمیمه کنید: اسکرین‌شات بخش بالای صفحهٔ اصلی (hero) و
`wp-content/uploads/2025/01/hero-img.png`.

متن را خودم بعداً روی تصویر می‌گذارم.

---

## نسخهٔ دسکتاپ — `bp-banner-desktop.webp` (۲۰۰۰ × ۶۶۷)

```
Web banner 2000 x 667 px, matching the attached Medyar home-page hero exactly in look and layout.

BACKGROUND: one solid brand-blue panel (#0272B1, slightly lighter #0A84C6 toward the top-left) filling the
whole canvas, with 5–7 very thin white curved arc lines sweeping across it (15–25% opacity) and a few tiny
white dots — the same decoration as the attached hero. No other background objects.

LEFT 45% (x = 0 to ~900 px):
- a tall rounded ARCH shape (rounded top, flat bottom touching the bottom edge) in a lighter teal-blue
  (#1FA3C9 to #19B5C4), about 440 px wide;
- inside / in front of the arch: a REAL PHOTOGRAPH, clean studio cut-out, of a friendly Iranian doctor,
  about 40, waist-up, white coat over a light-blue shirt, stethoscope around the neck, smiling warmly at the
  viewer, holding a modern white digital upper-arm blood-pressure monitor with a navy cuff (blank screen,
  no digits). Natural skin, soft studio light, sharp, professional stock-photo quality. The figure may
  overlap the arch edges and is cut by the bottom edge; head fully inside the frame with top margin.
- next to the doctor, slightly in front: a glossy 3D-rendered RED heart (#D60043, soft highlights, like the
  3D pill and clipboard renders on the home page) with a thin white heartbeat line on it;
- 3 small white rounded-square tiles floating around the arch, each with one simple blue line icon:
  a heart-pulse, a small line chart, a check-mark (no text).

RIGHT 55% (x = ~900 to 2000 px): ONLY the blue panel with the thin white arcs — no objects, no people,
no tiles. White headline text will go here.

STRICTLY: no text, letters, numbers, logos or watermarks anywhere (the monitor screen is blank). No red cross,
no blood, no needles. Correct hands (five fingers), natural face, no distortion. No frame or border.
```

## نسخهٔ موبایل — `bp-banner-mobile.webp` (۱۰۸۰ × ۱۳۵۰)

```
Mobile banner 1080 x 1350 px (4:5), same look as the desktop version: solid brand-blue panel #0272B1 with
thin white arcs and tiny dots.

LOWER 55% (y = ~600 to 1350 px), centred slightly to the left: the teal arch, the same real-photo doctor
cut-out holding the blood-pressure monitor, the glossy 3D red heart with the white heartbeat line beside
him, 2–3 small white rounded tiles with blue line icons floating at the sides. Head fully visible, below
y = 640 px.

UPPER 45% (y = 0 to ~600 px): ONLY the blue panel with thin white arcs — no objects. White text goes here.

STRICTLY: no text, letters, numbers, logos or watermarks. No red cross, no blood, no needles. Correct hands,
natural face. No frame or border.
```

## خروجی

- PNG یا WebP کیفیت بالا، sRGB، دقیقاً در همین اندازه‌ها (یا همان نسبت ۳:۱ و ۴:۵).
