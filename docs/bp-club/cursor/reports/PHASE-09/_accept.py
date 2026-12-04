# -*- coding: utf-8 -*-
"""Phase-09 CDP evidence: admin 1280/782 + L-01 1440/375 + JSON-LD check."""
import base64
import json
import os
import time
import urllib.request
from websocket import create_connection

try:
    from PIL import Image
except ImportError:
    Image = None

OUT = r"c:\Projects\medyar-develop\docs\bp-club\cursor\reports\PHASE-09"
MOCK = r"c:\Projects\medyar-develop\docs\bp-club\mockups\png"
BASE = "https://develop.medyarco.com"
os.makedirs(OUT, exist_ok=True)

ws = None
n = 0


def connect():
    global ws, n
    pages = json.loads(urllib.request.urlopen("http://127.0.0.1:9533/json/list").read())
    cands = [t for t in pages if t.get("type") == "page"]
    page = next((t for t in cands if "develop" in t.get("url", "")), cands[0])
    ws = create_connection(page["webSocketDebuggerUrl"], timeout=120)
    n = 0
    call("Page.enable")
    call("Runtime.enable")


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


def nav(url, wait=2.2):
    call("Page.navigate", {"url": url})
    time.sleep(wait)


def shot(name, w=1280, h=900, mobile=False, full=False):
    call(
        "Emulation.setDeviceMetricsOverride",
        {"width": w, "height": h, "deviceScaleFactor": 1, "mobile": mobile},
    )
    time.sleep(0.4)
    params = {"format": "png", "fromSurface": True}
    if full:
        params["captureBeyondViewport"] = True
    try:
        r = call("Page.captureScreenshot", params)
        if "data" not in r and full:
            r = call("Page.captureScreenshot", {"format": "png", "fromSurface": True})
    except Exception as ex:
        print("SHOT_ERR", name, ex)
        connect()
        call(
            "Emulation.setDeviceMetricsOverride",
            {"width": w, "height": h, "deviceScaleFactor": 1, "mobile": mobile},
        )
        time.sleep(0.5)
        r = call("Page.captureScreenshot", {"format": "png", "fromSurface": True})
    data = base64.b64decode(r["data"])
    path = os.path.join(OUT, name)
    open(path, "wb").write(data)
    print("SHOT", name, len(data))
    return path


def side_by_side(mock_name, built_path, out_name):
    if Image is None:
        print("NO_PIL", out_name)
        return
    mock = os.path.join(MOCK, mock_name)
    if not os.path.isfile(mock) or not os.path.isfile(built_path):
        print("MISS", mock_name, built_path)
        return
    a = Image.open(mock).convert("RGB")
    b = Image.open(built_path).convert("RGB")
    h = max(a.height, b.height)

    def fit(im):
        nh = h
        nw = max(1, int(im.width * (nh / im.height)))
        return im.resize((nw, nh))

    a, b = fit(a), fit(b)
    canvas = Image.new("RGB", (a.width + b.width + 16, h), (240, 240, 240))
    canvas.paste(a, (0, 0))
    canvas.paste(b, (a.width + 16, 0))
    out = os.path.join(OUT, out_name)
    canvas.save(out)
    print("COMPARE", out_name)


results = {"ok": True, "checks": []}


def note(k, v):
    results["checks"].append({k: v})
    print("CHECK", k, v)


connect()

# --- Landing ---
nav(f"{BASE}/blood-pressure-club/")
title = ev("document.title")
note("landing_title", title)
ld = ev(
    """(() => {
  const nodes=[...document.querySelectorAll('script[type=\"application/ld+json\"]')];
  return nodes.map(n => { try { return JSON.parse(n.textContent); } catch(e){ return {err:String(e)}; } });
})()"""
)
types = [x.get("@type") for x in (ld or []) if isinstance(x, dict)]
note("jsonld_types", types)
cta = ev(
    """(() => {
  const as=[...document.querySelectorAll('a.bp-lp-btn')].map(a => ({t:a.textContent.trim().slice(0,40), href:a.getAttribute('href')}));
  return as;
})()"""
)
note("landing_ctas", cta)
shot("L-01-1440.png", 1440, 1100, full=False)
shot("L-01-375.png", 375, 812, mobile=True, full=False)
if os.path.isfile(os.path.join(MOCK, "l01-landing.png")):
    side_by_side("l01-landing.png", os.path.join(OUT, "L-01-1440.png"), "compare-L-01-1440.png")

admin_pages = [
    ("admin-dashboard-1280.png", f"{BASE}/wp-admin/admin.php?page=mhc-clubs", 1280, 900),
    ("admin-dashboard-782.png", f"{BASE}/wp-admin/admin.php?page=mhc-clubs", 782, 900),
    ("admin-courses-1280.png", f"{BASE}/wp-admin/admin.php?page=mhc-courses", 1280, 900),
    ("admin-courses-782.png", f"{BASE}/wp-admin/admin.php?page=mhc-courses", 782, 900),
    ("admin-courses-active-1280.png", f"{BASE}/wp-admin/admin.php?page=mhc-courses&mhc_st=active", 1280, 900),
    ("admin-settings-1280.png", f"{BASE}/wp-admin/admin.php?page=mhc-settings", 1280, 900),
    ("admin-settings-schedule-1280.png", f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=schedule", 1280, 900),
    ("admin-settings-health-1280.png", f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=health", 1280, 900),
    ("admin-doctors-1280.png", f"{BASE}/wp-admin/admin.php?page=mhc-doctors", 1280, 900),
    ("admin-doctors-782.png", f"{BASE}/wp-admin/admin.php?page=mhc-doctors", 782, 900),
]

for name, url, w, h in admin_pages:
    nav(url)
    body = ev("document.body && document.body.innerText ? document.body.innerText.slice(0,220) : ''")
    crit = ev("!!document.querySelector('.wp-die-message, #error-page')")
    logged_out = ev("!!document.querySelector('#loginform')")
    note(name, {"critical": crit, "login": logged_out, "snippet": body})
    if crit or logged_out:
        results["ok"] = False
    shot(name, w, h)

nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses")
csv = ev("!!document.querySelector('a[href*=\"mhc_courses_csv\"]')")
views = ev("!!document.querySelector('.subsubsub')")
note("csv_button", csv)
note("list_views", views)

open(os.path.join(OUT, "_accept.json"), "w", encoding="utf-8").write(
    json.dumps(results, ensure_ascii=False, indent=2)
)
print("DONE", results["ok"])
try:
    ws.close()
except Exception:
    pass
