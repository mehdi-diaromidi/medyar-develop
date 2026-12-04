# -*- coding: utf-8 -*-
"""Finish Phase-06 v2 evidence: reconnect-safe CDP shots + print PDF."""
import base64, json, os, time, urllib.request
from websocket import create_connection

OUT = os.path.dirname(__file__)
PORT = 9533
BASE = "https://develop.medyarco.com"
log = {"shots": [], "checks": {}}

def connect():
    pages = json.loads(urllib.request.urlopen(f"http://127.0.0.1:{PORT}/json/list").read())
    page = [t for t in pages if t.get("type") == "page" and "develop" in t.get("url", "")][0]
    ws = create_connection(page["webSocketDebuggerUrl"], timeout=180)
    return ws

class CDP:
    def __init__(self):
        self.ws = connect()
        self.n = 0
        self.call("Runtime.enable")
        self.call("Page.enable")

    def call(self, m, p=None):
        self.n += 1
        mid = self.n
        self.ws.send(json.dumps({"id": mid, "method": m, "params": p or {}}))
        while True:
            d = json.loads(self.ws.recv())
            if d.get("id") == mid:
                if "error" in d:
                    raise RuntimeError(d["error"])
                return d.get("result") or {}

    def ev(self, expr, ap=False):
        params = {"expression": expr, "returnByValue": True}
        if ap:
            params["awaitPromise"] = True
        res = self.call("Runtime.evaluate", params)
        if res.get("exceptionDetails"):
            return {"_ex": str(res["exceptionDetails"])[:500]}
        return (res.get("result") or {}).get("value")

    def goto(self, url, wait=1.6):
        try:
            self.call("Page.navigate", {"url": url})
        except Exception:
            self.ws.close()
            self.ws = connect()
            self.n = 0
            self.call("Runtime.enable")
            self.call("Page.enable")
            self.call("Page.navigate", {"url": url})
        time.sleep(wait)
        for _ in range(25):
            st = self.ev("document.readyState")
            if st in ("interactive", "complete"):
                break
            time.sleep(0.2)

    def shot(self, name, w=1440, h=900, mobile=False):
        self.call("Emulation.setDeviceMetricsOverride", {"width": w, "height": h, "deviceScaleFactor": 1, "mobile": mobile})
        time.sleep(0.4)
        data = base64.b64decode(self.call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"])
        open(os.path.join(OUT, name + ".png"), "wb").write(data)
        log["shots"].append(name)
        print("SHOT", name, len(data), flush=True)

    def close(self):
        try:
            self.call("Emulation.clearDeviceMetricsOverride")
        except Exception:
            pass
        self.ws.close()

cdp = CDP()

# Re-seed
cdp.goto(f"{BASE}/mhc-p6-v2-seed.php?t={int(time.time())}", 2.5)
seed = cdp.ev("document.body ? document.body.innerText : ''") or ""
print("SEED", seed[:2200], flush=True)
log["seed"] = seed
ra = ""
for line in seed.splitlines():
    if line.startswith("review_after_course="):
        ra = line.split("=", 1)[1].strip()

cdp.goto(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=patients")
log["checks"]["d04"] = cdp.ev("""({
  badges:[...document.querySelectorAll('.bp-table .bp-badge')].slice(0,4).map(b=>b.innerText.trim()),
  wrapScroll: getComputedStyle(document.querySelector('.bp-table-wrap')||document.body).overflowX
})""")
cdp.shot("D-04-1440", 1440, 900)
cdp.shot("D-04-375", 375, 812, True)

cdp.goto(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard")
log["checks"]["dash"] = cdp.ev("([...document.querySelectorAll('.bp-stats .bp-stat b')].map(b=>b.innerText.trim()))")
cdp.shot("D-01-1440")

cdp.goto(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=course&course=12")
log["checks"]["d05"] = cdp.ev("""({
  title:(document.querySelector('.mns-page-header__title-text')||{}).innerText||'',
  badge:(document.querySelector('.mns-page-header__badge')||{}).innerText||'',
  back:(document.querySelector('.bp-back')||{}).innerText||'',
  intakeTiles:document.querySelectorAll('.bp-intake-sum__tile').length,
  intakeForm:!!document.querySelector('[data-mhc-intake],form[data-mhc-intake]'),
  decideCards:document.querySelectorAll('.bp-decide__card').length,
  stats:[...document.querySelectorAll('.bp-stats--report .bp-stat b')].map(b=>b.innerText.trim()),
  avgHead:[...document.querySelectorAll('.bp-table thead th')].map(t=>t.innerText.trim()),
  chartBp:!!document.querySelector('[data-mhc-chart-bp] svg'),
  faKeys:/\\brest\\b|\\bnone\\b/.test((document.querySelector('.bp-slots')||{}).innerText||''),
  faLabels:/استراحت|بدون علامت/.test((document.querySelector('.bp-slots')||{}).innerText||''),
  bodySlice:(document.body.innerText||'').slice(0,200)
})""")
print("d05", log["checks"]["d05"], flush=True)
cdp.shot("D-05-1440", 1440, 1100)
cdp.shot("D-05-375", 375, 900, True)

# rx placeholder via direct URL (more reliable than click)
cdp.goto(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=course&course=12&mhc_next=rx")
log["checks"]["rx"] = cdp.ev("""({
  url:location.href,
  note:(document.querySelector('.bp-note')||{}).innerText||'',
  decide:!!document.querySelector('[data-mhc-decision-card]'),
  statusBadge:(document.querySelector('.mns-page-header__badge')||{}).innerText||'',
  err:(document.querySelector('.bp-muted')||{}).innerText||'',
  text:(document.body.innerText||'').slice(0,500)
})""")
print("rx", log["checks"]["rx"], flush=True)
cdp.shot("D-05-rx-placeholder-1440")

if ra:
    cdp.goto(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=course&course={ra}")
    log["checks"]["ra"] = cdp.ev("""({
      statusText:(document.body.innerText||'').includes('گزارش را دیدم'),
      chips:[...document.querySelectorAll('.bp-chips .bp-chip, .bp-chips a')].map(a=>a.innerText.trim()),
      seenBtn:!!document.querySelector('[data-mhc-seen-submit]'),
      decisionChips:!!document.querySelector('[data-mhc-decision-chips]'),
      htmlHasSeen: (document.documentElement.innerHTML||'').indexOf('data-mhc-seen-submit')>=0,
      slice:(document.body.innerText||'').slice(0,400)
    })""")
    print("ra", log["checks"]["ra"], flush=True)
    cdp.shot("D-05-review-after-1440")
    cdp.goto(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=course&course={ra}&round=1")
    cdp.shot("D-05-review-after-round1-1440")

# Print
cdp.goto(f"{BASE}/?mhc_print=report&course=12", 2.0)
time.sleep(0.8)
log["checks"]["print"] = cdp.ev("""({
  h1:(document.querySelector('h1')||{}).innerText||'',
  muted:(document.querySelector('.brand .muted')||{}).innerText||'',
  intake:!!document.querySelector('[data-mhc-intake-summary]'),
  svg:document.querySelectorAll('[data-mhc-chart-bp] svg, svg.bp-chart').length,
  latinRound:/round\\s*\\d/i.test(document.body.innerText||''),
  fa:/[۰-۹]/.test(document.body.innerText||''),
  states:/استراحت|بدون علامت/.test(document.body.innerText||'')
})""")
print("print", log["checks"]["print"], flush=True)
cdp.shot("print-report-1440", 1440, 1100)
pdf = cdp.call("Page.printToPDF", {
    "landscape": False,
    "displayHeaderFooter": False,
    "printBackground": True,
    "paperWidth": 8.27,
    "paperHeight": 11.69,
    "marginTop": 0.35,
    "marginBottom": 0.35,
    "marginLeft": 0.35,
    "marginRight": 0.35,
})
open(os.path.join(OUT, "print-report-a4.pdf"), "wb").write(base64.b64decode(pdf.get("data") or ""))
print("PDF_OK", flush=True)
# Prefer pdf2image; else copy web print shot as preview evidence.
try:
    from pdf2image import convert_from_path
    pages = convert_from_path(os.path.join(OUT, "print-report-a4.pdf"), first_page=1, last_page=1, dpi=130)
    pages[0].save(os.path.join(OUT, "print-preview-a4-1440.png"), "PNG")
    log["shots"].append("print-preview-a4-1440")
    print("SHOT print-preview-a4-1440 via pdf2image", flush=True)
except Exception as e:
    print("pdf2image_fail", e, flush=True)
    try:
        import fitz  # PyMuPDF
        doc = fitz.open(os.path.join(OUT, "print-report-a4.pdf"))
        page = doc.load_page(0)
        pix = page.get_pixmap(matrix=fitz.Matrix(1.5, 1.5))
        pix.save(os.path.join(OUT, "print-preview-a4-1440.png"))
        log["shots"].append("print-preview-a4-1440")
        print("SHOT print-preview-a4-1440 via pymupdf", flush=True)
    except Exception as e2:
        print("pymupdf_fail", e2, flush=True)
        import shutil
        shutil.copyfile(os.path.join(OUT, "print-report-1440.png"), os.path.join(OUT, "print-preview-a4-1440.png"))
        log["shots"].append("print-preview-a4-1440-web-fallback")

mon = ""
for line in seed.splitlines():
    if line.startswith("monitor_course="):
        mon = line.split("=", 1)[1].strip()
if mon:
    cdp.goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={mon}", 2.0)
    # open reading form if a CTA exists
    cdp.ev("""(() => {
      const b=[...document.querySelectorAll('button,a')].find(x=>/ثبت|نوبت|فشار/.test(x.innerText||''));
      if(b) b.click();
      return !!b;
    })()""")
    time.sleep(0.8)
    has = cdp.ev("!!document.querySelector('.mhc-field-ico')")
    print("monitor_ico", mon, has, flush=True)
    if has:
        cdp.shot("P-07-fields-1440")
        box = cdp.ev("""(() => {
          const ico=document.querySelector('.mhc-field-ico');
          const r=ico.parentElement.getBoundingClientRect();
          return {x:Math.max(0,r.x-10), y:Math.max(0,r.y-10), w:Math.min(480,r.width+20), h:Math.min(100,r.height+20)};
        })()""")
        if isinstance(box, dict):
            data = base64.b64decode(cdp.call("Page.captureScreenshot", {"format":"png","fromSurface":True,"clip":{"x":box["x"],"y":box["y"],"width":box["w"],"height":box["h"],"scale":1}})["data"])
            open(os.path.join(OUT, "v3-fields-legend-1440.png"), "wb").write(data)
            log["shots"].append("v3-fields-legend-1440")
            print("SHOT v3-fields-legend-1440", len(data), flush=True)
            log["checks"]["field_pad"] = cdp.ev("""(() => {
              const inp=document.querySelector('.mhc-field-ico + input, .arp-field-block__control:has(.mhc-field-ico) input');
              if(!inp) return null;
              const cs=getComputedStyle(inp);
              return {paddingRight:cs.paddingRight, paddingInlineEnd:cs.paddingInlineEnd, paddingLeft:cs.paddingLeft};
            })()""")
            print("field_pad", log["checks"]["field_pad"], flush=True)

cdp.close()
open(os.path.join(OUT, "_accept_v2.json"), "w", encoding="utf-8").write(json.dumps(log, ensure_ascii=False, indent=2))
print("DONE", flush=True)
