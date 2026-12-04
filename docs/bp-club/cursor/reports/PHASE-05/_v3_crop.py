# -*- coding: utf-8 -*-
"""Pre-commit crop: record card icons + chart legend grey dot."""
import base64, json, os, time, urllib.request
from websocket import create_connection

OUT = os.path.dirname(__file__)
PORT = 9533
BASE = "https://develop.medyarco.com"
page = [t for t in json.loads(urllib.request.urlopen(f"http://127.0.0.1:{PORT}/json/list").read()) if t.get("type") == "page" and "develop" in t.get("url", "")][0]
ws = create_connection(page["webSocketDebuggerUrl"], timeout=90)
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
        return {"_err": True, "detail": str(res.get("exceptionDetails"))[:300]}
    r = res.get("result") or {}
    return r.get("value")

def goto(url, wait=1.0):
    call("Page.enable")
    call("Page.navigate", {"url": url})
    time.sleep(wait)
    end = time.time() + 18
    while time.time() < end:
        if ev("!!(document&&document.body)") is True:
            break
        time.sleep(0.2)

def tick():
    goto(f"{BASE}/wp-admin/admin.php?page=mhc-courses", 1.0)
    href = ev("""(() => { const a=[...document.querySelectorAll('a')].find(x=>/mhc_tick_now/.test(x.href||'')); return a?a.href:''; })()""") or ""
    if href:
        ev("""(async () => { await fetch(%s,{credentials:'same-origin',redirect:'follow'}); return true; })()""" % json.dumps(href), True)

call("Runtime.enable")
goto(f"{BASE}/mhc-p5-v2-seed.php?mid=1&t={int(time.time())}", 2.2)
print("seed", repr((ev("document.body&&document.body.innerText") or "")[:240]), flush=True)
tick()
goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course=12&v=311", 1.5)
st = ev("""(() => {
  const badge=(document.querySelector('.mns-page-header__badge')||{}).innerText||'';
  const icos=[...document.querySelectorAll('.mhc-field-ico')].map(el => {
    const cs=getComputedStyle(el);
    const path=el.querySelector('polyline,path');
    return {right:cs.right, left:cs.left, tag: path?path.tagName:''};
  });
  const miss=document.querySelector('.bp-legend .miss .miss-dot');
  return {
    url: location.href,
    badge,
    monitor:!!document.querySelector('[data-mhc-monitor]'),
    record:!!document.querySelector('[data-mhc-record-card]'),
    title:(document.querySelector('[data-mhc-record-card] .bp-card__title')||{}).innerText||'',
    fieldIco:icos.length,
    icos,
    missDot:!!miss,
    legend:(document.querySelector('.bp-legend')||{}).innerText||'',
    ver: document.querySelector('link[href*=\"club.css\"]')?.href || ''
  };
})()""")
print("state", json.dumps(st, ensure_ascii=False)[:1200], flush=True)
call("Emulation.setDeviceMetricsOverride", {"width": 1440, "height": 1100, "deviceScaleFactor": 1, "mobile": False})
time.sleep(0.35)
ev("document.querySelector('[data-mhc-record-card], .bp-legend')?.scrollIntoView({block:'start'})")
time.sleep(0.35)
clip = ev("""(() => {
  const card=document.querySelector('[data-mhc-record-card]');
  const leg=document.querySelector('.bp-legend');
  if(!card && !leg) return null;
  const r1=(card||leg).getBoundingClientRect();
  const r2=(leg||card).getBoundingClientRect();
  const top=Math.min(r1.top,r2.top)-10;
  const bottom=Math.max(r1.bottom,r2.bottom)+10;
  const left=Math.min(r1.left,r2.left)-10;
  const right=Math.max(r1.right,r2.right)+10;
  return {x:Math.max(0,left), y:Math.max(0,top), width:Math.max(100,Math.min(1380,right-left)), height:Math.max(100,Math.min(1400,bottom-top)), scale:1};
})()""")
params = {"format": "png", "fromSurface": True, "captureBeyondViewport": True}
if isinstance(clip, dict) and clip.get("width"):
    params = {"format": "png", "fromSurface": True, "clip": clip}
data = base64.b64decode(call("Page.captureScreenshot", params)["data"])
open(os.path.join(OUT, "v3-fields-legend-1440.png"), "wb").write(data)
print("SHOT", len(data), "clip", clip, flush=True)
ev("""(() => { const f=document.querySelector('details.mns-clock form'); if(!f) return; f.closest('details').open=true; const b=f.querySelector('button[value=reset]'); if(b) b.click(); })()""")
time.sleep(1.2)
ws.close()
print("DONE", flush=True)
