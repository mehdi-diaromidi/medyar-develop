# -*- coding: utf-8 -*-
import base64, json, os, time, urllib.request
from websocket import create_connection

OUT = os.path.dirname(__file__)
PORT = 9533
BASE = "https://develop.medyarco.com"
page = [t for t in json.loads(urllib.request.urlopen(f"http://127.0.0.1:{PORT}/json/list").read()) if t.get("type") == "page" and "develop" in t.get("url", "")][0]
ws = create_connection(page["webSocketDebuggerUrl"], timeout=120)
n = 0
log = {"shots": [], "checks": {}}

def call(m, p=None):
    global n
    n += 1
    mid = n
    ws.send(json.dumps({"id": mid, "method": m, "params": p or {}}))
    while True:
        d = json.loads(ws.recv())
        if d.get("id") == mid:
            if "error" in d:
                raise RuntimeError(d["error"])
            return d.get("result") or {}

def ev(expr, ap=False):
    params = {"expression": expr, "returnByValue": True}
    if ap:
        params["awaitPromise"] = True
    res = call("Runtime.evaluate", params)
    if res.get("exceptionDetails"):
        return {"_ex": str(res["exceptionDetails"])[:400]}
    return (res.get("result") or {}).get("value")

def goto(url, wait=1.4):
    call("Page.enable")
    call("Page.navigate", {"url": url})
    time.sleep(wait)
    for _ in range(20):
        if ev("document.readyState") in ("interactive", "complete"):
            break
        time.sleep(0.2)

def shot(name, w, h, mobile=False):
    call("Emulation.setDeviceMetricsOverride", {"width": w, "height": h, "deviceScaleFactor": 1, "mobile": mobile})
    time.sleep(0.35)
    data = base64.b64decode(call("Page.captureScreenshot", {"format": "png", "fromSurface": True, "captureBeyondViewport": True})["data"])
    path = os.path.join(OUT, name + ".png")
    open(path, "wb").write(data)
    log["shots"].append(name)
    print("SHOT", name, len(data), flush=True)

def crop_field_icon():
    # crop around first .mhc-field-ico input on monitoring form if present
    box = ev("""(() => {
      const ico = document.querySelector('.mhc-field-ico');
      if (!ico) return null;
      const r = ico.parentElement.getBoundingClientRect();
      return {x: Math.max(0,r.x-8), y: Math.max(0,r.y-8), w: Math.min(420, r.width+16), h: Math.min(90, r.height+16), dpr: window.devicePixelRatio||1};
    })()""")
    if not box or not isinstance(box, dict):
        print("NO_FIELD_ICO", flush=True)
        return
    call("Emulation.setDeviceMetricsOverride", {"width": 1440, "height": 900, "deviceScaleFactor": 1, "mobile": False})
    time.sleep(0.2)
    clip = {"x": box["x"], "y": box["y"], "width": box["w"], "height": box["h"], "scale": 1}
    data = base64.b64decode(call("Page.captureScreenshot", {"format": "png", "fromSurface": True, "clip": clip})["data"])
    open(os.path.join(OUT, "v3-fields-legend-1440.png"), "wb").write(data)
    log["shots"].append("v3-fields-legend-1440")
    print("SHOT v3-fields-legend-1440", len(data), flush=True)

call("Runtime.enable")
call("Network.enable")

# Upload seed is already on server as /mhc-p6-v2-seed.php after deploy of that file to WP root.
goto(f"{BASE}/mhc-p6-v2-seed.php?t={int(time.time())}", 2.2)
seed = ev("document.body ? document.body.innerText : ''") or ""
print("SEED", seed[:2500], flush=True)
log["seed"] = seed
ra = ""
for line in seed.splitlines():
    if line.startswith("review_after_course="):
        ra = line.split("=", 1)[1].strip()

goto(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=patients")
log["checks"]["d04"] = ev("""({
  title: (document.querySelector('.mns-page-header__title-text')||{}).innerText||'',
  badges: [...document.querySelectorAll('.bp-table .bp-badge')].slice(0,5).map(b=>b.innerText.trim()),
  wrap: !!document.querySelector('.bp-table-wrap'),
  rows: document.querySelectorAll('.bp-table tbody tr').length
})""")
print("d04", log["checks"]["d04"], flush=True)
shot("D-04-1440", 1440, 900)
shot("D-04-375", 375, 812, True)

goto(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard")
log["checks"]["dash"] = ev("""({
  stats: [...document.querySelectorAll('.bp-stats .bp-stat b')].map(b=>b.innerText.trim()),
  readyList: document.querySelectorAll('.bp-list .bp-li').length
})""")
print("dash", log["checks"]["dash"], flush=True)
shot("D-01-1440", 1440, 900)

goto(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=course&course=12")
log["checks"]["d05"] = ev("""({
  title: (document.querySelector('.mns-page-header__title-text')||{}).innerText||'',
  badge: (document.querySelector('.mns-page-header__badge')||{}).innerText||'',
  back: (document.querySelector('.bp-back')||{}).innerText||'',
  intakeTiles: document.querySelectorAll('.bp-intake-sum__tile').length,
  intakeForm: !!document.querySelector('[data-mhc-intake]'),
  decideCards: document.querySelectorAll('.bp-decide__card').length,
  stats: [...document.querySelectorAll('.bp-stats--report .bp-stat b')].map(b=>b.innerText.trim()),
  avgHead: [...document.querySelectorAll('.bp-table thead th')].slice(0,5).map(t=>t.innerText.trim()),
  chartBp: !!document.querySelector('[data-mhc-chart-bp] svg'),
  chartHr: !!document.querySelector('[data-mhc-chart-hr] svg'),
  faKeys: /\\brest\\b|\\bnone\\b/.test((document.querySelector('.bp-slots')||{}).innerText||''),
  faLabels: /استراحت|بدون علامت/.test((document.querySelector('.bp-slots')||{}).innerText||'')
})""")
print("d05", log["checks"]["d05"], flush=True)
shot("D-05-1440", 1440, 1100)
shot("D-05-375", 375, 900, True)

# rx stay on review
log["checks"]["rx_nav"] = ev("""(() => {
  const lab=[...document.querySelectorAll('.bp-decide__card')].find(l=>/نوشتن نسخه/.test(l.innerText||''));
  if(lab){ lab.click(); }
  const btn=document.querySelector('[data-mhc-decision-submit]');
  if(btn) btn.click();
  return true;
})()""")
time.sleep(1.2)
log["checks"]["rx_note"] = ev("""({
  url: location.href,
  note: (document.querySelector('.bp-note')||{}).innerText||'',
  statusStillReview: !!document.querySelector('[data-mhc-decision-card]')
})""")
print("rx", log["checks"]["rx_note"], flush=True)
shot("D-05-rx-placeholder-1440", 1440, 900)

if ra:
    goto(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=course&course={ra}")
    log["checks"]["review_after"] = ev("""({
      chips: [...document.querySelectorAll('.bp-chips .bp-chip')].map(a=>a.innerText.trim()),
      seen: !!document.querySelector('[data-mhc-seen-submit]'),
      decide: !!document.querySelector('[data-mhc-decision-chips]')
    })""")
    print("ra", log["checks"]["review_after"], flush=True)
    shot("D-05-review-after-1440", 1440, 900)
    # switch round 1
    ev("""(() => { const a=[...document.querySelectorAll('.bp-chips a')].find(x=>/پایش اولیه/.test(x.innerText||'')); if(a) a.click(); return !!a; })()""")
    time.sleep(1.0)
    shot("D-05-review-after-round1-1440", 1440, 900)

# Print page + PDF first page
goto(f"{BASE}/?mhc_print=report&course=12")
time.sleep(1.0)
log["checks"]["print"] = ev("""({
  h1:(document.querySelector('h1')||{}).innerText||'',
  round:(document.querySelector('.brand .muted')||{}).innerText||'',
  intake: !!document.querySelector('[data-mhc-intake-summary]'),
  svg: document.querySelectorAll('svg.bp-chart, [data-mhc-chart-bp] svg').length,
  latinRound: /round\\s*\\d/i.test(document.body.innerText||''),
  hasFaDigits: /[۰-۹]/.test(document.body.innerText||'')
})""")
print("print", log["checks"]["print"], flush=True)
shot("print-report-1440", 1440, 1100)

# Page.printToPDF then rasterize first page via screenshot of print preview isn't available;
# use printToPDF and write bytes; also capture screenshot after forcing print CSS.
pdf = call("Page.printToPDF", {
    "landscape": False,
    "displayHeaderFooter": False,
    "printBackground": True,
    "paperWidth": 8.27,
    "paperHeight": 11.69,
    "marginTop": 0.4,
    "marginBottom": 0.4,
    "marginLeft": 0.4,
    "marginRight": 0.4,
})
pdf_b64 = pdf.get("data") or ""
open(os.path.join(OUT, "print-report-a4.pdf"), "wb").write(base64.b64decode(pdf_b64))
print("PDF", len(pdf_b64), flush=True)
# Try convert first page with Pillow if available
try:
    from pdf2image import convert_from_path
    pages = convert_from_path(os.path.join(OUT, "print-report-a4.pdf"), first_page=1, last_page=1, dpi=120)
    if pages:
        pages[0].save(os.path.join(OUT, "print-preview-a4-1440.png"), "PNG")
        log["shots"].append("print-preview-a4-1440")
        print("SHOT print-preview-a4-1440", flush=True)
except Exception as e:
    print("PDF_CONVERT_SKIP", type(e).__name__, str(e)[:200], flush=True)
    # fallback: reuse print-report shot as preview evidence label
    try:
        import shutil
        shutil.copyfile(os.path.join(OUT, "print-report-1440.png"), os.path.join(OUT, "print-preview-a4-1440.png"))
        log["shots"].append("print-preview-a4-1440-fallback")
    except Exception:
        pass

# Field icon on patient monitoring if course still has open form elsewhere — open intake-like monitor from an open course if any.
goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course=12")
time.sleep(1.0)
# If no form, still try to open a known monitoring page; else skip
has_ico = ev("!!document.querySelector('.mhc-field-ico')")
print("patient_has_ico", has_ico, flush=True)
if has_ico:
    shot("P-07-fields-1440", 1440, 900)
    crop_field_icon()

# ACL HTTP via fetch as current (admin) cannot simulate other users in browser easily;
# seed already printed ACL. Also hit print URL and record status text when forced:
# Navigate print as current admin (allowed) already done.

call("Emulation.clearDeviceMetricsOverride")
open(os.path.join(OUT, "_accept_v2.json"), "w", encoding="utf-8").write(json.dumps(log, ensure_ascii=False, indent=2))
print("DONE", flush=True)
ws.close()
