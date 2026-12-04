# -*- coding: utf-8 -*-
import base64, json, os, time, urllib.request
from websocket import create_connection

OUT = os.path.dirname(__file__)
PORT = 9533
BASE = "https://develop.medyarco.com"
page = [t for t in json.loads(urllib.request.urlopen(f"http://127.0.0.1:{PORT}/json/list").read()) if t.get("type") == "page" and "develop" in t.get("url", "")][0]
ws = create_connection(page["webSocketDebuggerUrl"], timeout=120)
n = 0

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
        return {"_ex": str(res["exceptionDetails"])[:300]}
    return (res.get("result") or {}).get("value")

def goto(url, wait=1.2):
    call("Page.enable")
    call("Page.navigate", {"url": url})
    time.sleep(wait)

def shot(name, w, h, mobile=False):
    call("Emulation.setDeviceMetricsOverride", {"width": w, "height": h, "deviceScaleFactor": 1, "mobile": mobile})
    time.sleep(0.3)
    data = base64.b64decode(call("Page.captureScreenshot", {"format": "png", "fromSurface": True, "captureBeyondViewport": True})["data"])
    open(os.path.join(OUT, name + ".png"), "wb").write(data)
    print("SHOT", name, len(data), flush=True)

call("Runtime.enable")
goto(f"{BASE}/mhc-p6-seed.php?t={int(time.time())}", 2.0)
seed = ev("document.body ? document.body.innerText : ''") or ""
print("SEED", seed, flush=True)

goto(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=patients")
print("p04", ev("""({
  title: (document.querySelector('.mns-page-header__title-text')||{}).innerText||'',
  chips: [...document.querySelectorAll('[data-mhc-patient-filters] .bp-chip')].map(a=>a.innerText),
  rows: document.querySelectorAll('.bp-table tbody tr').length,
  review: [...document.querySelectorAll('a.bp-btn')].filter(a=>/بررسی/.test(a.innerText)).length
})"""), flush=True)
shot("D-04-1440", 1440, 900)
shot("D-04-375", 375, 812, True)

goto(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=course&course=12")
print("p05", ev("""({
  title: (document.querySelector('.mns-page-header__title-text')||{}).innerText||'',
  stats: [...document.querySelectorAll('.bp-stat b')].map(b=>b.innerText),
  decide: !!document.querySelector('[data-mhc-decision-card]'),
  chart: !!document.querySelector('[data-mhc-chart-bp] svg')
})"""), flush=True)
shot("D-05-1440", 1440, 900)
shot("D-05-375", 375, 812, True)

goto(f"{BASE}/?mhc_print=report&course=12")
print("print", ev("""({
  h1:(document.querySelector('h1')||{}).innerText||'',
  tiles:document.querySelectorAll('.tile').length,
  rows:document.querySelectorAll('table tbody tr').length
})"""), flush=True)
shot("print-report-1440", 1440, 900)

goto(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=course&course=12")
forbid = ev("""(async () => {
  const root=document.querySelector('[data-mhc-doctor-review]');
  if(!root) return {err:'no-root'};
  const base=root.getAttribute('data-mhc-rest-url');
  const nonce=root.getAttribute('data-mhc-rest-nonce');
  const r=await fetch(base+'doctor/courses/99999/decision',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':nonce},body:JSON.stringify({decision:'repeat'})});
  const t=await r.text(); let j=null; try{j=JSON.parse(t);}catch(e){j={raw:t.slice(0,200)};}
  return {status:r.status, body:j};
})()""", True)
print("forbid", forbid, flush=True)

goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course=12")
print("patient_view", ev("""({
  panel: (document.querySelector('[data-mhc-panel]')||{}).getAttribute('data-mhc-panel')||'',
  decision: !!document.querySelector('[data-mhc-decision-card]')
})"""), flush=True)

open(os.path.join(OUT, "_accept2.json"), "w", encoding="utf-8").write(json.dumps({"seed": seed, "forbid": forbid}, ensure_ascii=False, indent=2))
ws.close()
print("DONE", flush=True)
