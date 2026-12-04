# -*- coding: utf-8 -*-
import base64, json, time, urllib.request
from websocket import create_connection

OUT = r"c:\Projects\medyar-develop\docs\bp-club\cursor\reports\PHASE-09"
BASE = "https://develop.medyarco.com"
pages = json.loads(urllib.request.urlopen("http://127.0.0.1:9533/json/list").read())
page = [t for t in pages if t.get("type") == "page" and "develop" in t.get("url", "")][-1]
ws = create_connection(page["webSocketDebuggerUrl"], timeout=90)
n = 0

def call(m, p=None):
    global n
    n += 1
    ws.send(json.dumps({"id": n, "method": m, "params": p or {}}))
    while True:
        d = json.loads(ws.recv())
        if d.get("id") == n:
            return d.get("result") or {}

def ev(e):
    return (call("Runtime.evaluate", {"expression": e, "returnByValue": True}).get("result") or {}).get("value")

call("Page.enable"); call("Runtime.enable")
call("Page.navigate", {"url": f"{BASE}/wp-admin/admin.php?page=mhc-courses&course=12"})
for _ in range(30):
    time.sleep(0.3)
    if ev("document.readyState") == "complete":
        break
time.sleep(2.2)
ev("""(() => { document.querySelectorAll('.notice,.update-nag').forEach(n=>{ if(/MNS|ParseError|WP Rocket|گیت|Wordfence|Rocket|Doctor|حافظه|راستچین/.test(n.innerText||'')) n.style.display='none'; });
  [...document.querySelectorAll('.mhc-admin-card')].find(c=>c.querySelector('h2')?.innerText==='نسخه')?.scrollIntoView({block:'start'}); return true; })()""")
time.sleep(0.4)
info = ev("""({text:[...document.querySelectorAll('.mhc-admin-card')].find(c=>c.querySelector('h2')?.innerText==='نسخه')?.innerText.replace(/\\s+/g,' '), codes:[...document.querySelectorAll('.mhc-code')].map(el=>({t:el.textContent, ff:getComputedStyle(el).fontFamily}))})""")
print(json.dumps(info, ensure_ascii=False, indent=2))
# clip to rx card via full viewport around it
call("Emulation.setDeviceMetricsOverride", {"width": 900, "height": 700, "deviceScaleFactor": 1, "mobile": False})
time.sleep(0.3)
r = call("Page.captureScreenshot", {"format": "png", "fromSurface": True})
open(OUT + "/v4-rx-number.png", "wb").write(base64.b64decode(r["data"]))
print("SHOT v4-rx-number.png")
# also timeline label check on 44
call("Page.navigate", {"url": f"{BASE}/wp-admin/admin.php?page=mhc-courses&course=44"})
time.sleep(3)
print("tl", ev("""([...document.querySelectorAll('.mhc-admin-timeline li strong')].map(s=>s.innerText).filter(t=>/patient_|دوره توسط|رویداد سیستم/.test(t)).slice(0,8))"""))
ws.close()
