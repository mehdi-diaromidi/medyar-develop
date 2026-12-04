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

def shot(name, w, h, mobile=False):
    call(
        "Emulation.setDeviceMetricsOverride",
        {"width": w, "height": h, "deviceScaleFactor": 1, "mobile": mobile},
    )
    time.sleep(0.4)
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
call("Page.navigate", {"url": f"{BASE}/mhc-p7-seed.php?dump=1&t={int(time.time())}"})
time.sleep(1.8)
dump = ev("document.body.innerText") or ""
print("DUMP", dump, flush=True)
open(os.path.join(OUT, "_r2_dump.txt"), "w", encoding="utf-8").write(dump)

call("Page.navigate", {"url": f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course=12"})
time.sleep(2.0)
ui = ev(
    """({
  badge:(document.querySelector('.bp-badge')||{}).innerText||'',
  med:[...document.querySelectorAll('.bp-chip')].map(c=>c.innerText.trim()).filter(t=>/دارو/.test(t)),
  chips:document.querySelectorAll('.bp-chip').length,
  monitor:!!document.querySelector('[data-mhc-monitor]')
})"""
)
print("UI", ui, flush=True)
shot("P-07-r2-1440", 1440, 1000)
shot("P-07-r2-375", 375, 900, True)

# Immutable doctor rx page
call("Page.navigate", {"url": f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=rx&course=12"})
time.sleep(1.6)
imm = ev(
    """({
  form:!!document.querySelector('[data-mhc-rx-form]'),
  text:(document.body.innerText||'').includes('قابل ویرایش نیست') || (document.body.innerText||'').includes('وضعیت نوشتن نسخه نیست')
})"""
)
print("IMM", imm, flush=True)
shot("D-06-immutable-1440", 1440, 700)
ws.close()
