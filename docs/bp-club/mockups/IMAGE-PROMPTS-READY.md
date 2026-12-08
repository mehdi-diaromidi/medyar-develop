# ۱۵ پرامپت آمادهٔ تصویرهای باشگاه فشار خون

هر پرامپت کامل است: سبک، شخصیت‌ها، ممنوع‌ها و خروجی WebP. هر کدام را جدا در ابزار تصویر بچسبانید و **تصویر مرجع `wp-content/plugins/medyar-nursing-services/assets/img/landing/hero-nurse-home.webp` را ضمیمه کنید.**

## دستور برای ایجنت (یک بار، اول کار)

```
Generate the 15 images below, one per prompt, attaching the reference image to every request.
OUTPUT FORMAT IS MANDATORY: export every image as WebP (lossy, quality ~85, sRGB, no alpha),
at the EXACT pixel size given, saved with the EXACT file name given (lowercase, .webp extension).
Do not deliver PNG or JPG. If the generator only produces PNG, convert to WebP yourself
(e.g. `cwebp -q 85 in.png -o name.webp` or Pillow `img.save(path, "WEBP", quality=85, method=6)`),
resizing/cropping to the exact size with the subject centred.
Size limits: panel images (6–15) under 60 KB each; landing images (1–5) under 150 KB each —
lower quality step by step (85 → 80 → 75) until under the limit.
Save all files to: wp-content/plugins/medyar-health-clubs/assets/img/
When done, list each file with its pixel size and KB.
```

---

## ۱) lp-hero.webp (۱۲۰۰ × ۱۰۲۰)
```
Flat vector illustration in exactly the style of the attached reference: clean smooth shapes, soft two-tone cel shading, very thin light-blue contour lines only on white clothing, no textures, no 3D. Friendly simple faces, small dark eyes, gentle smile, natural adult proportions. Palette only: background pale ice blue #F2F9FE, soft background blobs #E1F0FD, leaves #A9D6FF with veins #3E9BF0, accent blue #5AB6FF, brand blue #0272B1, navy #0B2744, white, skin #FFC9A8.
Scene: a man about 55 with short grey hair, thin round glasses and light-blue casual home clothes sits on a simple sofa, measuring blood pressure on his left upper arm with a white digital upper-arm monitor (navy-blue cuff, blank screen). On a side table, a smartphone shows a simple line chart with no numbers. Behind him, one large soft heart shape with a heartbeat line. A few leaves at the edges, generous empty space.
Composition: face and cuff must sit inside the middle 55% of the height (the image is cropped to a 2:1 strip on mobile).
No text, letters, numbers, logos or watermarks anywhere; screens stay blank shapes. No red cross, no blood, no needles. No extra fingers. No photorealism, no gradient mesh, no drop shadows, no frame. Do not crop heads. Edges flat #F2F9FE.
Output: WebP, quality 85, sRGB, exactly 1200×1020 px, file name lp-hero.webp, under 150 KB.
```

## ۲) case-new-diagnosis.webp (۱۲۰۰ × ۹۰۰)
```
Flat vector illustration in exactly the style of the attached reference: clean smooth shapes, soft two-tone cel shading, very thin light-blue contour lines only on white clothing, no textures, no 3D. Friendly simple faces, small dark eyes, natural adult proportions. Palette only: #F2F9FE background, #E1F0FD blobs, leaves #A9D6FF / veins #3E9BF0, accent #5AB6FF, brand blue #0272B1, navy #0B2744, white, skin #FFC9A8.
Scene: the same patient (man about 55, short grey hair, thin round glasses, light-blue home clothes) looks with mild, friendly surprise at a white digital upper-arm blood pressure monitor with a navy cuff and a blank screen. Behind him, one large soft question-mark SHAPE (a shape only, not a letter). A couple of leaves, lots of calm empty space.
No text, letters, numbers, logos or watermarks; screens blank. No red cross, no blood, no needles, nothing distressing. No extra fingers. No photorealism, no gradient mesh, no drop shadows, no frame. Do not crop heads. Edges flat #F2F9FE.
Output: WebP, quality 85, sRGB, exactly 1200×900 px, file name case-new-diagnosis.webp, under 150 KB.
```

## ۳) case-drug-not-working.webp (۱۲۰۰ × ۹۰۰)
```
Flat vector illustration in exactly the style of the attached reference: clean smooth shapes, soft two-tone cel shading, very thin light-blue contour lines only on white clothing, no textures, no 3D. Friendly simple faces, natural adult proportions. Palette only: #F2F9FE background, #E1F0FD blobs, leaves #A9D6FF / veins #3E9BF0, accent #5AB6FF, brand blue #0272B1, navy #0B2744, white, skin #FFC9A8.
Scene: the same patient (man about 55, short grey hair, thin round glasses, light-blue home clothes) sits at a small round table holding an unlabeled pill box and looking at it thoughtfully. A glass of water on the table. Behind him, one large soft capsule shape. A few leaves, generous empty space.
No text, letters, numbers, labels, logos or watermarks. No red cross, no blood, no needles. No extra fingers. No photorealism, no gradient mesh, no drop shadows, no frame. Do not crop heads. Edges flat #F2F9FE.
Output: WebP, quality 85, sRGB, exactly 1200×900 px, file name case-drug-not-working.webp, under 150 KB.
```

## ۴) case-other-conditions.webp (۱۲۰۰ × ۹۰۰)
```
Flat vector illustration in exactly the style of the attached reference: clean smooth shapes, soft two-tone cel shading, no textures, no 3D. Palette only: #F2F9FE background, #E1F0FD blobs, leaves #A9D6FF / veins #3E9BF0, accent #5AB6FF, brand blue #0272B1, navy #0B2744, white.
Scene (objects only, no people): on a clean table, three objects side by side — a white digital upper-arm blood pressure monitor with navy cuff and blank screen, a blood glucose meter with a blank screen, and a weekly pill organizer. Behind them, a soft light-blue kidney shape and a soft water-drop shape. A few leaves, calm empty space.
No text, letters, numbers, labels, logos or watermarks; screens blank. No red cross, no blood, no needles or lancets. No photorealism, no gradient mesh, no drop shadows, no frame. Edges flat #F2F9FE.
Output: WebP, quality 85, sRGB, exactly 1200×900 px, file name case-other-conditions.webp, under 150 KB.
```

## ۵) lp-doctor.webp (۱۰۰۰ × ۱۰۵۰)
```
Flat vector illustration in exactly the style of the attached reference: clean smooth shapes, soft two-tone cel shading, very thin light-blue contour lines only on white clothing, no textures, no 3D. Friendly simple face, small dark eyes, gentle smile, natural adult proportions. Palette only: #F2F9FE background, #E1F0FD blobs, leaves #A9D6FF / veins #3E9BF0, accent #5AB6FF, brand blue #0272B1, navy #0B2744, white, skin #FFC9A8.
Scene: half-body of a standing male doctor about 45 — short navy hair with a little grey at the temples, short neat beard, white coat over a brand-blue #0272B1 shirt, stethoscope around the neck — holding a tablet whose screen shows a simple line chart with no numbers, smiling calmly at the viewer. Behind him, leaves and one soft round blob.
No text, letters, numbers, logos or watermarks; screen blank apart from the line. No red cross, no blood, no needles. No extra fingers. No photorealism, no gradient mesh, no drop shadows, no frame. Do not crop the head. Edges flat #F2F9FE.
Output: WebP, quality 85, sRGB, exactly 1000×1050 px, file name lp-doctor.webp, under 150 KB.
```

## ۶) role-patient.webp (۲۴۰ × ۲۴۰)
```
Flat vector illustration in exactly the style of the attached reference, SMALL SPOT ILLUSTRATION: minimal, one figure only, one leaf, large calm empty background, readable at 160 px. Clean smooth shapes, soft two-tone cel shading, no textures, no 3D. Palette only: #F2F9FE background, #E1F0FD blob, leaf #A9D6FF / vein #3E9BF0, accent #5AB6FF, brand blue #0272B1, navy #0B2744, white, skin #FFC9A8.
Subject: half-body of the patient — man about 55, short grey hair, thin round glasses, light-blue home clothes — with a navy blood pressure cuff on his upper arm, friendly smile. One leaf beside him.
No text, numbers, logos or watermarks. No red cross. No extra fingers. No photorealism, no drop shadows, no frame. Do not crop the head. Edges flat #F2F9FE.
Output: WebP, quality 85, sRGB, exactly 240×240 px, file name role-patient.webp, under 60 KB.
```

## ۷) role-doctor.webp (۲۴۰ × ۲۴۰)
```
Flat vector illustration in exactly the style of the attached reference, SMALL SPOT ILLUSTRATION: minimal, one figure only, one leaf, large calm empty background, readable at 160 px. Clean smooth shapes, soft two-tone cel shading, very thin light-blue contour lines only on the white coat, no textures, no 3D. Palette only: #F2F9FE background, #E1F0FD blob, leaf #A9D6FF / vein #3E9BF0, accent #5AB6FF, brand blue #0272B1, navy #0B2744, white, skin #FFC9A8.
Subject: half-body of the doctor — man about 45, short navy hair with grey temples, short neat beard, white coat over a brand-blue shirt, stethoscope around the neck — friendly smile. One leaf beside him.
No text, numbers, logos or watermarks. No red cross. No extra fingers. No photorealism, no drop shadows, no frame. Do not crop the head. Edges flat #F2F9FE.
Output: WebP, quality 85, sRGB, exactly 240×240 px, file name role-doctor.webp, under 60 KB.
```

## ۸) invite-hero.webp (۹۶۰ × ۶۰۰)
```
Flat vector illustration in exactly the style of the attached reference, SMALL SPOT ILLUSTRATION: minimal, two figures only, very few leaves, large calm empty background, no room or furniture. Clean smooth shapes, soft two-tone cel shading, very thin light-blue contour lines only on the white coat, no textures, no 3D. Palette only: #F2F9FE background, #E1F0FD blobs, leaves #A9D6FF / veins #3E9BF0, accent #5AB6FF, brand blue #0272B1, navy #0B2744, white, skin #FFC9A8.
Scene: the doctor (man about 45, short navy hair with grey temples, short beard, white coat over brand-blue shirt, stethoscope) holds a smartphone out towards the patient (man about 55, short grey hair, thin round glasses, light-blue home clothes). From the phone screen floats a simple "link" symbol: two interlocked chain rings. Both smile.
No text, letters, numbers, logos or watermarks; phone screen blank. No red cross. No extra fingers. No photorealism, no drop shadows, no frame. Do not crop heads. Edges flat #F2F9FE.
Output: WebP, quality 85, sRGB, exactly 960×600 px, file name invite-hero.webp, under 60 KB.
```

## ۹) waiting-doctor.webp (۴۰۰ × ۳۰۰)
```
Flat vector illustration in exactly the style of the attached reference, SMALL SPOT ILLUSTRATION: minimal, one figure only, very few leaves, large calm empty background, readable at 160 px height. Clean smooth shapes, soft two-tone cel shading, no textures, no 3D. Palette only: #F2F9FE background, #E1F0FD blobs, leaves #A9D6FF / veins #3E9BF0, accent #5AB6FF, brand blue #0272B1, navy #0B2744, white, skin #FFC9A8.
Scene: the patient (man about 55, short grey hair, thin round glasses, light-blue home clothes) sits calmly on a simple chair holding a cup of tea. Above him float a soft round clock shape and a small doctor card with an empty avatar circle.
No text, letters, numbers or clock digits, logos or watermarks. No red cross. No extra fingers. No photorealism, no drop shadows, no frame. Do not crop the head. Edges flat #F2F9FE.
Output: WebP, quality 85, sRGB, exactly 400×300 px, file name waiting-doctor.webp, under 60 KB.
```

## ۱۰) prescription-ready.webp (۴۰۰ × ۳۰۰)
```
Flat vector illustration in exactly the style of the attached reference, SMALL SPOT ILLUSTRATION: minimal, objects only, very few leaves, large calm empty background, readable at 160 px height. Clean smooth shapes, soft two-tone cel shading, no textures, no 3D. Palette only: #F2F9FE background, #E1F0FD blob, leaves #A9D6FF / veins #3E9BF0, accent #5AB6FF, brand blue #0272B1, navy #0B2744, white, plus one soft muted green (a light tint of #16A34A) for the tick only.
Subject (no people): a blank prescription sheet with a large soft green check mark, and a pill box beside it.
No text, letters, numbers, lines of writing, labels, logos or watermarks. No red cross. No photorealism, no drop shadows, no frame. Edges flat #F2F9FE.
Output: WebP, quality 85, sRGB, exactly 400×300 px, file name prescription-ready.webp, under 60 KB.
```

## ۱۱) patient-home.webp (۴۴۰ × ۳۰۰)
```
Flat vector illustration in exactly the style of the attached reference, SMALL SPOT ILLUSTRATION: minimal, one figure only, very few leaves, large calm empty background, readable at 160 px height. Clean smooth shapes, soft two-tone cel shading, no textures, no 3D. Palette only: #F2F9FE background, #E1F0FD blobs, leaves #A9D6FF / veins #3E9BF0, accent #5AB6FF, brand blue #0272B1, navy #0B2744, white, skin #FFC9A8.
Scene: a small, simplified version of the landing hero — the patient (man about 55, short grey hair, thin round glasses, light-blue home clothes) on a simple sofa measuring his blood pressure with a white upper-arm monitor (navy cuff, blank screen). A soft round wall clock behind him.
No text, letters, numbers or clock digits, logos or watermarks; screens blank. No red cross. No extra fingers. No photorealism, no drop shadows, no frame. Do not crop the head. Edges flat #F2F9FE.
Output: WebP, quality 85, sRGB, exactly 440×300 px, file name patient-home.webp, under 60 KB.
```

## ۱۲) doctor-join.webp (۶۰۰ × ۴۰۰)
```
Flat vector illustration in exactly the style of the attached reference, SMALL SPOT ILLUSTRATION: minimal, one figure only, very few leaves, large calm empty background, readable at 160 px height. Clean smooth shapes, soft two-tone cel shading, very thin light-blue contour lines only on the white coat, no textures, no 3D. Palette only: #F2F9FE background, #E1F0FD blobs, leaves #A9D6FF / veins #3E9BF0, accent #5AB6FF, brand blue #0272B1, navy #0B2744, white, skin #FFC9A8.
Scene: the doctor (man about 45, short navy hair with grey temples, short beard, white coat over brand-blue shirt, stethoscope) holds a blank document folder and smiles. Behind him, a soft shield shape with a check mark.
No text, letters, numbers, logos or watermarks; documents blank. No red cross. No extra fingers. No photorealism, no drop shadows, no frame. Do not crop the head. Edges flat #F2F9FE.
Output: WebP, quality 85, sRGB, exactly 600×400 px, file name doctor-join.webp, under 60 KB.
```

## ۱۳) doctor-review.webp (۴۸۰ × ۳۲۰)
```
Flat vector illustration in exactly the style of the attached reference, SMALL SPOT ILLUSTRATION: minimal, objects only, very few leaves, large calm empty background, readable at 160 px height. Clean smooth shapes, soft two-tone cel shading, no textures, no 3D. Palette only: #F2F9FE background, #E1F0FD blob, leaves #A9D6FF / veins #3E9BF0, accent #5AB6FF, brand blue #0272B1, navy #0B2744, white.
Subject (no people): a soft magnifying glass resting over two blank credential cards (each with an empty avatar circle and blank lines as shapes), and a small round clock beside them.
No text, letters, numbers or clock digits, logos or watermarks. No red cross. No photorealism, no drop shadows, no frame. Edges flat #F2F9FE.
Output: WebP, quality 85, sRGB, exactly 480×320 px, file name doctor-review.webp, under 60 KB.
```

## ۱۴) doctor-desk.webp (۴۴۰ × ۳۰۰)
```
Flat vector illustration in exactly the style of the attached reference, SMALL SPOT ILLUSTRATION: minimal, one figure only, very few leaves, large calm empty background, readable at 160 px height. Clean smooth shapes, soft two-tone cel shading, very thin light-blue contour lines only on the white coat, no textures, no 3D. Palette only: #F2F9FE background, #E1F0FD blobs, leaves #A9D6FF / veins #3E9BF0, accent #5AB6FF, brand blue #0272B1, navy #0B2744, white, skin #FFC9A8.
Scene: the doctor (man about 45, short navy hair with grey temples, short beard, white coat over brand-blue shirt, stethoscope) sits at a simple desk looking at a laptop whose screen shows a simple line chart with no numbers. A cup and one leaf on the desk.
No text, letters, numbers, logos or watermarks; screen blank apart from the line. No red cross. No extra fingers. No photorealism, no drop shadows, no frame. Do not crop the head. Edges flat #F2F9FE.
Output: WebP, quality 85, sRGB, exactly 440×300 px, file name doctor-desk.webp, under 60 KB.
```

## ۱۵) share-link.webp (۳۶۰ × ۳۰۰)
```
Flat vector illustration in exactly the style of the attached reference, SMALL SPOT ILLUSTRATION: minimal, objects only, very few leaves, large calm empty background, readable at 160 px height. Clean smooth shapes, soft two-tone cel shading, no textures, no 3D. Palette only: #F2F9FE background, #E1F0FD blob, leaves #A9D6FF / veins #3E9BF0, accent #5AB6FF, brand blue #0272B1, navy #0B2744, white.
Subject (no people): a smartphone with a blank screen; from it rises a chat bubble containing a simple link symbol of two interlocked chain rings.
No text, letters, numbers, logos or watermarks. No red cross. No photorealism, no drop shadows, no frame. Edges flat #F2F9FE.
Output: WebP, quality 85, sRGB, exactly 360×300 px, file name share-link.webp, under 60 KB.
```

---

## بعد از ساخت
فایل‌ها را در `wp-content/plugins/medyar-health-clubs/assets/img/` بگذارید. کد خودش آن‌ها را نشان می‌دهد و تا وقتی فایلی نباشد، جایش خالی می‌ماند. اسم‌ها باید دقیقاً همین‌ها باشند (حروف کوچک، `.webp`).

---

# نسخهٔ ۲: دو تصویر جدید کارت‌های «برای چه کسانی مناسب است؟»

تصویر کارت اول (`case-new-diagnosis.webp`، آبی) **همان قبلی می‌ماند**. دو کارت دیگر هر کدام رنگ و حال‌وهوای خودشان را دارند، هماهنگ با رنگ برچسب کارت در صفحه:
- **کارت دوم** («داروی فعلی خوب اثر نمی‌کند»): هلویی / گرم.
- **کارت سوم** («دیابت، بیماری کلیه یا قلبی دارید»): سبز نعنایی.

سبک عمداً با بقیهٔ صفحه فرق دارد:
- ترکیب‌بندی نزدیک‌تر (کادر بسته‌تر)؛
- شکل‌های هندسی ساده به‌جای برگ‌های آبی؛
- بدون شخصیت‌های مرد ثابتِ بقیهٔ تصویرها.

اسم فایل‌ها همان قبلی است؛ فقط جایگزین کنید.

## دستور برای ایجنت
```
Generate the 2 images below, one per prompt. These are a NEW style, different from the attached blue reference set: do NOT copy its blue palette, leaves or characters.
OUTPUT FORMAT IS MANDATORY: WebP (lossy, quality ~85, sRGB, no alpha), EXACT pixel size, EXACT file name, under 150 KB each.
If the generator only gives PNG, convert it yourself (cwebp -q 85, or Pillow save "WEBP" quality=85 method=6) and resize/crop to the exact size with the subject centred.
Important: the card crops the image to a wide strip on screen, so keep the subject inside the central 60% of the height, with calm empty space above and below.
Save to: wp-content/plugins/medyar-health-clubs/assets/img/  — then list each file with pixel size and KB.
```

## ۲) case-drug-not-working.webp (۱۲۰۰ × ۹۰۰): هلویی، گرم
```
Warm flat vector illustration, modern editorial style: simple geometric shapes, soft two-tone cel shading, gentle rounded forms, no outlines except very thin warm-brown lines on small details, no textures, no 3D, no gradients.
Palette ONLY: background soft peach #FFF6EE; large soft background shapes #FFE3C7; accent apricot #F2A65A; deep terracotta #B45F14; warm brown #5A3A22; white #FFFFFF; skin tones #F5C6A5 and a slightly darker shade. No blue at all.
Scene, close framing from the waist up: a woman about 50, Middle-Eastern features, wearing a loose cream-coloured headscarf and a simple apricot top, sits at a kitchen table. She holds an unlabeled medicine box in one hand and looks at it thoughtfully, slightly unsure, with a calm expression (not sad, not in pain). On the table: a glass of water, a small pill blister with plain round pills, and a white upper-arm blood pressure monitor with a blank screen. Behind her, one large soft circle and a soft arch shape in #FFE3C7, plus a small simple wall clock without numbers.
Mood: thoughtful, hopeful, homely. Generous empty space.
No text, letters, numbers, labels, logos or watermarks anywhere; screens and boxes stay blank. No red cross, no blood, no needles, nothing distressing. No extra or deformed fingers. No photorealism, no gradient mesh, no drop shadows, no frame or border. Do not crop the head. Edges flat #FFF6EE.
Output: WebP, quality 85, sRGB, exactly 1200×900 px, file name case-drug-not-working.webp, under 150 KB.
```

## ۳) case-other-conditions.webp (۱۲۰۰ × ۹۰۰): سبز نعنایی
```
Fresh flat vector illustration, modern editorial style: simple geometric shapes, soft two-tone cel shading, gentle rounded forms, no outlines except very thin dark-green lines on small details, no textures, no 3D, no gradients.
Palette ONLY: background pale mint #F1FAF6; large soft background shapes #DFF4EA; accent green #3DBE8B; deep green #137A58; dark teal-grey #23423A; white #FFFFFF; skin tones #E8B48F and a slightly darker shade. No blue at all.
Scene, close framing: an older man about 65 with short white hair and a short white beard, wearing a soft green cardigan over a white shirt, sits comfortably in an armchair and calmly checks his blood pressure with a white upper-arm monitor (blank screen) — looking relaxed and in control. On a small side table next to him: a blood glucose meter with a blank screen and a weekly pill organizer. Behind him, three soft rounded shapes in #DFF4EA that subtly suggest a heart, a kidney and a water drop — simple silhouettes, not anatomical.
Mood: calm, organised, cared-for. Generous empty space.
No text, letters, numbers, labels, logos or watermarks anywhere; screens stay blank. No red cross, no blood, no needles or lancets, nothing distressing. No extra or deformed fingers. No photorealism, no gradient mesh, no drop shadows, no frame or border. Do not crop the head. Edges flat #F1FAF6.
Output: WebP, quality 85, sRGB, exactly 1200×900 px, file name case-other-conditions.webp, under 150 KB.
```
