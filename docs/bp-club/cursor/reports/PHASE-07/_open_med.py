# -*- coding: utf-8 -*-
import base64, json, os, time, urllib.request
from websocket import create_connection

OUT = os.path.dirname(__file__)
PORT = 9533
BASE = "https://develop.medyarco.com"
pages = json.loads(urllib.request.urlopen(f"http://127.0.0.1:{PORT}/json/list").read())
page = [t for t in pages if t.get("type") == "page" and "develop" in t.get("url", "")][0]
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

def ev(expr):
    res = call("Runtime.evaluate", {"expression": expr, "returnByValue": True})
    return (res.get("result") or {}).get("value")

call("Runtime.enable")
call("Page.enable")
call("Page.navigate", {"url": f"{BASE}/mhc-p7-seed.php?dump=1&open=1&t={int(time.time())}"})
time.sleep(1.5)
print("SEED", (ev("document.body.innerText") or "")[:500], flush=True)
call("Page.navigate", {"url": f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course=12"})
time.sleep(2.0)
ui = ev(
    """({
  badge:(document.querySelector('.bp-badge')||{}).innerText||'',
  med:[...document.querySelectorAll('.bp-chip')].map(c=>c.innerText.trim()).filter(t=>/دارو/.test(t)),
  open:!!document.querySelector('[data-mhc-record-card]')
})"""
)
print("UI", ui, flush=True)
call(
    "Emulation.setDeviceMetricsOverride",
    {"width": 1440, "height": 1100, "deviceScaleFactor": 1, "mobile": False},
)
time.sleep(0.35)
data = base64.b64decode(
    call(
        "Page.captureScreenshot",
        {"format": "png", "fromSurface": True, "captureBeyondViewport": True},
    )["data"]
)
open(os.path.join(OUT, "P-07-r2-open-1440.png"), "wb").write(data)
print("SHOT", len(data), flush=True)
ws.close()
