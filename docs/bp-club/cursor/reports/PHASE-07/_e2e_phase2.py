# -*- coding: utf-8 -*-
"""Create rx + start phase2 + dump pattern + shots."""
import base64, json, os, time, urllib.request
from websocket import create_connection

OUT = os.path.dirname(__file__)
PORT = 9533
BASE = "https://develop.medyarco.com"
log = {}
pages = json.loads(urllib.request.urlopen(f"http://127.0.0.1:{PORT}/json/list").read())
page = [t for t in pages if t.get("type") == "page" and "develop" in t.get("url", "")][0]
ws = create_connection(page["webSocketDebuggerUrl"], timeout=180)
n = 0

def call(m, p=None):
    global n
    n += 1
    ws.send(json.dumps({"id": n, "method": m, "params": p or {}}))
    while True:
        d = json.loads(ws.recv())
        if d.get("id") == n:
            if "error" in d:
                raise RuntimeError(d["error"])
            return d.get("result") or {}

def ev(expr, await_promise=False):
    res = call(
        "Runtime.evaluate",
        {"expression": expr, "returnByValue": True, "awaitPromise": await_promise},
    )
    if res.get("exceptionDetails"):
        return {"_ex": str(res["exceptionDetails"])[:800]}
    return (res.get("result") or {}).get("value")

def goto(url, wait=1.8):
    call("Page.navigate", {"url": url})
    time.sleep(wait)

def shot(name, w, h, mobile=False):
    call(
        "Emulation.setDeviceMetricsOverride",
        {"width": w, "height": h, "deviceScaleFactor": 1, "mobile": mobile},
    )
    time.sleep(0.35)
    data = base64.b64decode(
        call(
            "Page.captureScreenshot",
            {"format": "png", "fromSurface": True, "captureBeyondViewport": True},
        )["data"]
    )
    open(os.path.join(OUT, name + ".png"), "wb").write(data)
    print("SHOT", name, len(data), flush=True)

call("Runtime.enable")
call("Page.enable")

goto(f"{BASE}/mhc-p7-seed.php?create=1&t={int(time.time())}", 2.0)
log["create"] = (ev("document.body.innerText") or "")[:500]
print("CREATE", log["create"], flush=True)

goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course=12", 2.0)
log["p08"] = ev(
    """({
  badge:(document.querySelector('.bp-badge')||{}).innerText||'',
  start:!!document.querySelector('[data-mhc-phase2-start]')
})"""
)
print("P08", log["p08"], flush=True)
shot("P-08-ready-1440", 1440, 900)

# REST start-phase2
res = ev(
    """
(async () => {
  const root=document.querySelector('[data-mhc-phase2]');
  if(!root) return {ok:false, why:'no root'};
  const base=root.getAttribute('data-mhc-rest-url');
  const nonce=root.getAttribute('data-mhc-rest-nonce');
  const cid=root.getAttribute('data-mhc-course-id');
  const r=await fetch(base+'courses/'+cid+'/start-phase2',{
    method:'POST', credentials:'same-origin',
    headers:{'Content-Type':'application/json','X-WP-Nonce':nonce, Accept:'application/json'},
    body:'{}'
  });
  const text=await r.text();
  let json=null; try{json=JSON.parse(text)}catch(e){}
  return {status:r.status, text:text.slice(0,500), json};
})()
""",
    True,
)
log["start"] = res
print("START", json.dumps(res, ensure_ascii=False)[:800], flush=True)

goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course=12", 2.2)
log["monitor"] = ev(
    """({
  badge:(document.querySelector('.bp-badge')||{}).innerText||'',
  med:[...document.querySelectorAll('.bp-chip')].map(c=>c.innerText.trim()).filter(t=>/دارو/.test(t)),
  monitor:!!document.querySelector('[data-mhc-monitor]'),
  chartReads:(()=>{ try{return (JSON.parse(document.querySelector('[data-mhc-monitor]').getAttribute('data-mhc-chart')||'{}').reads||[]).length}catch(e){return -1}})()
})"""
)
print("MONITOR", log["monitor"], flush=True)
shot("P-07-r2-1440", 1440, 1000)
shot("P-07-r2-375", 375, 900, True)

goto(f"{BASE}/mhc-p7-seed.php?dump=1&t={int(time.time())}", 1.8)
log["dump"] = ev("document.body.innerText") or ""
print("DUMP", log["dump"], flush=True)
open(os.path.join(OUT, "_r2_dump.txt"), "w", encoding="utf-8").write(log["dump"])

# cron close simulation: mark all r2 closed and tick
goto(f"{BASE}/mhc-p7-seed.php?dump=1&t={int(time.time())}", 1.0)

open(os.path.join(OUT, "_e2e_phase2.json"), "w", encoding="utf-8").write(
    json.dumps(log, ensure_ascii=False, indent=2)
)
ws.close()
print("DONE", flush=True)
