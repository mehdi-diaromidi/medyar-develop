# -*- coding: utf-8 -*-
"""Phase-06 v3 evidence: full-page shots, print digits, PDF pages, field crop."""
import base64, json, os, time, urllib.request
from websocket import create_connection
import fitz
from PIL import Image

OUT = os.path.dirname(__file__)
PORT = 9533
BASE = "https://develop.medyarco.com"
log = {"shots": [], "checks": {}}

def connect():
    pages = json.loads(urllib.request.urlopen(f"http://127.0.0.1:{PORT}/json/list").read())
    page = [t for t in pages if t.get("type") == "page" and "develop" in t.get("url", "")][0]
    return create_connection(page["webSocketDebuggerUrl"], timeout=180)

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

    def ev(self, expr):
        res = self.call("Runtime.evaluate", {"expression": expr, "returnByValue": True})
        if res.get("exceptionDetails"):
            return {"_ex": str(res["exceptionDetails"])[:400]}
        return (res.get("result") or {}).get("value")

    def goto(self, url, wait=1.6):
        self.call("Page.navigate", {"url": url})
        time.sleep(wait)
        for _ in range(25):
            if self.ev("document.readyState") in ("interactive", "complete"):
                break
            time.sleep(0.2)

    def shot(self, name, w, h, mobile=False, full=True):
        self.call("Emulation.setDeviceMetricsOverride", {"width": w, "height": h, "deviceScaleFactor": 1, "mobile": mobile})
        time.sleep(0.45)
        params = {"format": "png", "fromSurface": True}
        if full:
            params["captureBeyondViewport"] = True
        data = base64.b64decode(self.call("Page.captureScreenshot", params)["data"])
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

# Re-seed course 12 quickly via doctor course (already seeded). Soft refresh by visiting seed if present — skip; use course 12.
cdp.goto(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=course&course=12", 2.0)
log["checks"]["d05"] = cdp.ev("""({
  hw:(document.querySelector('.bp-intake-sum__tile:nth-child(2) b')||{}).innerText||'',
  icos:[...document.querySelectorAll('.bp-stats--report .bp-stat__ico svg')].length,
  decide:document.querySelectorAll('.bp-decide__card').length,
  avgCols:[...document.querySelectorAll('.bp-table thead th')].map(t=>t.innerText.trim())
})""")
print("d05", log["checks"]["d05"], flush=True)
cdp.shot("D-05-1440", 1440, 900, full=True)
cdp.shot("D-05-375", 375, 812, mobile=True, full=True)

cdp.goto(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=patients")
cdp.shot("D-04-1440", 1440, 900, full=True)
cdp.shot("D-04-375", 375, 812, mobile=True, full=True)

# Print + PDF pages (reset desktop viewport after 375 shots)
cdp.call("Emulation.setDeviceMetricsOverride", {"width": 1440, "height": 1100, "deviceScaleFactor": 1, "mobile": False})
cdp.goto(f"{BASE}/?mhc_print=report&course=12", 2.2)
time.sleep(1.0)
log["checks"]["print"] = cdp.ev("""({
  muted:(document.querySelector('.brand .muted')||{}).innerText||'',
  hw:(document.querySelector('.bp-intake-sum__tile:nth-child(2) b')||{}).innerText||'',
  bmi:(document.querySelector('.bp-intake-sum__tile:nth-child(3) b')||{}).innerText||'',
  tiles:getComputedStyle(document.querySelector('.bp-intake-sum__tiles')||document.body).gridTemplateColumns,
  latin:/\\b(35|175|86|28\\.1|140\\/90|150\\/95)\\b/.test(document.body.innerText||''),
  fa:/[۰-۹]/.test(document.body.innerText||''),
  svg:document.querySelectorAll('svg').length
})""")
print("print", log["checks"]["print"], flush=True)
cdp.shot("print-report-1440", 1440, 1100, full=True)
pdf_path = os.path.join(OUT, "print-report-a4.pdf")
try:
    # bump socket timeout for large PDF
    cdp.ws.settimeout(180)
    pdf = cdp.call("Page.printToPDF", {
        "landscape": False, "displayHeaderFooter": False, "printBackground": True,
        "paperWidth": 8.27, "paperHeight": 11.69,
        "marginTop": 0.35, "marginBottom": 0.35, "marginLeft": 0.35, "marginRight": 0.35,
    })
    open(pdf_path, "wb").write(base64.b64decode(pdf.get("data") or ""))
except Exception as e:
    print("PDF_FAIL", e, flush=True)
    # reconnect and retry once
    try:
        cdp.ws.close()
    except Exception:
        pass
    cdp.ws = connect()
    cdp.n = 0
    cdp.call("Runtime.enable")
    cdp.call("Page.enable")
    cdp.goto(f"{BASE}/?mhc_print=report&course=12", 2.0)
    time.sleep(1.0)
    cdp.ws.settimeout(180)
    pdf = cdp.call("Page.printToPDF", {
        "landscape": False, "displayHeaderFooter": False, "printBackground": True,
        "paperWidth": 8.27, "paperHeight": 11.69,
        "marginTop": 0.35, "marginBottom": 0.35, "marginLeft": 0.35, "marginRight": 0.35,
    })
    open(pdf_path, "wb").write(base64.b64decode(pdf.get("data") or ""))
doc = fitz.open(pdf_path)
print("pdf_pages", doc.page_count, flush=True)
for i in range(min(doc.page_count, 2)):
    pix = doc.load_page(i).get_pixmap(matrix=fitz.Matrix(1.5, 1.5))
    name = "print-preview-a4-1440" if i == 0 else "print-preview-a4-p2-1440"
    pix.save(os.path.join(OUT, name + ".png"))
    log["shots"].append(name)
    print("SHOT", name, pix.width, pix.height, flush=True)
if doc.page_count < 2:
    # force a second-page evidence from full print web shot bottom half
    print("WARN_single_page_pdf", flush=True)

# Field icons — open monitor course 42 if still open, else any open form
cdp.goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course=42", 2.0)
has = cdp.ev("!!document.querySelector('.mhc-field-ico')")
print("ico", has, flush=True)
if has:
    cdp.call("Emulation.setDeviceMetricsOverride", {"width": 1440, "height": 1100, "deviceScaleFactor": 1, "mobile": False})
    time.sleep(0.3)
    cdp.ev("document.querySelector('[data-mhc-record-card]')?.scrollIntoView({block:'start'})")
    time.sleep(0.3)
    cdp.shot("P-07-fields-1440", 1440, 1100, full=False)
    img = Image.open(os.path.join(OUT, "P-07-fields-1440.png"))
    # crop the three columns of BP+pulse inputs
    box = cdp.ev("""(() => {
      const card=document.querySelector('[data-mhc-record-card] .bp-arms') || document.querySelector('[data-mhc-record-card]');
      const r=card.getBoundingClientRect();
      return {x:Math.floor(Math.max(0,r.x-4)), y:Math.floor(Math.max(0,r.y-4)), w:Math.floor(Math.min(900,r.width+8)), h:Math.floor(Math.min(280,r.height+8))};
    })()""")
    print("field_box", box, flush=True)
    if isinstance(box, dict):
        img.crop((box["x"], box["y"], box["x"] + box["w"], box["y"] + box["h"])).save(os.path.join(OUT, "v3-fields-legend-1440.png"))
        log["shots"].append("v3-fields-legend-1440")
        print("crop_ok", os.path.getsize(os.path.join(OUT, "v3-fields-legend-1440.png")), flush=True)

cdp.close()
open(os.path.join(OUT, "_accept_v3.json"), "w", encoding="utf-8").write(json.dumps(log, ensure_ascii=False, indent=2))
print("DONE", flush=True)
