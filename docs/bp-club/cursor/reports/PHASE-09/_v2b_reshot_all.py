# -*- coding: utf-8 -*-
import base64, json, time, urllib.request
from websocket import create_connection

OUT = r"c:\Projects\medyar-develop\docs\bp-club\cursor\reports\PHASE-09"
BASE = "https://develop.medyarco.com"
pages = json.loads(urllib.request.urlopen("http://127.0.0.1:9533/json/list").read())
page = [t for t in pages if t.get("type") == "page" and "develop.medyarco.com" in t.get("url", "")][-1]
ws = create_connection(page["webSocketDebuggerUrl"], timeout=120)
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

def nav(url, wait=3.0):
    call("Page.navigate", {"url": url})
    for _ in range(40):
        time.sleep(0.35)
        if ev("document.readyState") == "complete":
            break
    time.sleep(wait)

def dismiss():
    ev("""(() => {
      const b=[...document.querySelectorAll('button,a,input')].find(x=>/پاک کردن/.test(x.textContent||x.value||''));
      if(b) b.click();
      document.querySelectorAll('.notice, .update-nag').forEach(n=>{
        if(/MNS|ParseError|WP Rocket|گیت لند|Wordfence|RocketCDN|Doctor Plus|حافظه|Rast|راستچین/.test(n.innerText||'')) n.style.display='none';
      });
      return true;
    })()""")
    time.sleep(0.6)

call("Page.enable"); call("Runtime.enable")
for attempt in range(3):
    nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses", 3.5)
    title = ev("document.title||''")
    rows = ev("document.querySelectorAll('.wp-list-table tbody tr').length")
    print("attempt", attempt, title, rows)
    if rows and rows > 0:
        dismiss()
        ev("document.querySelector('.wp-list-table')?.scrollIntoView({block:'start'})")
        time.sleep(0.3)
        call("Emulation.setDeviceMetricsOverride", {"width": 1280, "height": 1100, "deviceScaleFactor": 1, "mobile": False})
        time.sleep(0.3)
        r = call("Page.captureScreenshot", {"format": "png", "fromSurface": True})
        open(OUT + "/v2b-courses-list-1280.png", "wb").write(base64.b64decode(r["data"]))
        print("SHOT ok", len(r["data"]))
        break
    time.sleep(2)
ws.close()
