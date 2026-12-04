# -*- coding: utf-8 -*-
"""Phase-08 acceptance: probe + CDP shots."""
import base64
import json
import os
import time
import urllib.request
from websocket import create_connection

OUT = r"c:\Projects\medyar-develop\docs\bp-club\cursor\reports\PHASE-08"
BASE = "https://develop.medyarco.com"
PROBE = BASE + "/mhc-p8-accept.php"
os.makedirs(OUT, exist_ok=True)

pages = json.loads(urllib.request.urlopen("http://127.0.0.1:9533/json/list").read())
page = [t for t in pages if t.get("type") == "page" and "develop" in t.get("url", "")][0]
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


def ev(e, await_promise=False):
    r = call(
        "Runtime.evaluate",
        {"expression": e, "returnByValue": True, "awaitPromise": await_promise},
    )
    return (r.get("result") or {}).get("value")


def nav(url, wait=2.0):
    call("Page.navigate", {"url": url})
    time.sleep(wait)


def shot(name, w=1440, h=1000, mobile=False):
    call(
        "Emulation.setDeviceMetricsOverride",
        {
            "width": w,
            "height": h,
            "deviceScaleFactor": 1,
            "mobile": mobile,
        },
    )
    time.sleep(0.35)
    data = base64.b64decode(
        call(
            "Page.captureScreenshot",
            {"format": "png", "fromSurface": True, "captureBeyondViewport": True},
        )["data"]
    )
    path = os.path.join(OUT, name)
    open(path, "wb").write(data)
    print("SHOT", name, len(data))
    return path


def probe(action):
    nav(PROBE + "?action=" + action + "&t=" + str(int(time.time())), 2.2)
    txt = ev("document.body.innerText") or ""
    print("===", action, "===")
    print(txt)
    return txt


call("Runtime.enable")
call("Page.enable")
results = {}

results["rate_if_needed"] = probe("rate_if_needed")
results["double_close"] = probe("double_close")
results["double_rate"] = probe("double_rate")
results["acl_rate"] = probe("acl_rate")
results["list_open"] = probe("list_open")
results["cleanup_pending"] = probe("cleanup_pending")
results["set_nurse"] = probe("set_nurse")
results["new_same"] = probe("new_same")
results["cleanup_after_same"] = probe("cleanup_pending")
results["new_medyar"] = probe("new_medyar")
results["cleanup_final"] = probe("cleanup_pending")
results["summary"] = probe("summary")

# UI shots after rating + paid earning
nav(BASE + "/bp-club/?mhc_panel=doctor&mhc_page=ratings", 2.0)
shot("D-08-rated-1440.png", 1440, 1000)
shot("D-08-rated-375.png", 375, 812, True)

nav(BASE + "/bp-club/?mhc_panel=doctor&mhc_page=finance&mhc_st=paid", 2.0)
shot("D-09-paid-filter-1440.png", 1440, 1000)
shot("D-09-paid-filter-375.png", 375, 812, True)

nav(BASE + "/bp-club/?mhc_panel=patient&mhc_page=courses", 2.0)
shot("P-10-after-1440.png", 1440, 1000)
shot("P-10-after-375.png", 375, 812, True)

nav(BASE + "/bp-club/?mhc_panel=patient&mhc_page=course&course=12", 2.2)
shot("P-11-final-1440.png", 1440, 1100)
shot("P-11-final-375.png", 375, 900, True)

# admin doctors rating column
nav(BASE + "/wp-admin/admin.php?page=mhc-doctors", 2.2)
shot("admin-doctors-rating-1440.png", 1440, 1000)

# admin course nurse + result
nav(BASE + "/wp-admin/admin.php?page=mhc-courses&course=12", 2.2)
shot("admin-course-closed-1440.png", 1440, 1100)

# health
nav(BASE + "/", 1.5)
home_ok = ev("document.title")
nav(BASE + "/wp-admin/", 1.5)
admin_ok = ev("document.title")
results["health"] = {"home": home_ok, "admin": admin_ok}

# console / network quick check on D-08
errs = ev(
    """
(() => {
  const logs = (window.__mhcConsole || []);
  return JSON.stringify({href: location.href, ready: document.readyState});
})()
"""
)
results["page_check"] = errs

out_json = os.path.join(OUT, "_accept.json")
# merge previous
prev = {}
if os.path.exists(out_json):
    try:
        prev = json.load(open(out_json, encoding="utf-8"))
    except Exception:
        prev = {}
prev.update(results)
prev["version"] = "0.1.21"
prev["ts"] = int(time.time())
json.dump(prev, open(out_json, "w", encoding="utf-8"), ensure_ascii=False, indent=2)
print("WROTE", out_json)
ws.close()
