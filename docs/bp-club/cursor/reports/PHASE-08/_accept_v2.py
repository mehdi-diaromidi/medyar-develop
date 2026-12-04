# -*- coding: utf-8 -*-
"""Phase-08 v2 UI evidence: mockup side-by-side + 375 full page."""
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

OUT = r"c:\Projects\medyar-develop\docs\bp-club\cursor\reports\PHASE-08"
MOCK = r"c:\Projects\medyar-develop\docs\bp-club\mockups\png"
BASE = "https://develop.medyarco.com"
os.makedirs(OUT, exist_ok=True)

pages = json.loads(urllib.request.urlopen("http://127.0.0.1:9533/json/list").read())
cands = [t for t in pages if t.get("type") == "page"]
page = next((t for t in cands if "develop" in t.get("url", "")), cands[0])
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


def nav(url, wait=2.2):
    call("Page.navigate", {"url": url})
    time.sleep(wait)


def shot(name, w=1440, h=1000, mobile=False):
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
    # scale both to same height
    def fit(im):
        if im.height == h:
            return im
        w = int(im.width * (h / im.height))
        return im.resize((w, h), Image.Resampling.LANCZOS)

    a2, b2 = fit(a), fit(b)
    canvas = Image.new("RGB", (a2.width + b2.width + 24, h), (245, 245, 245))
    canvas.paste(a2, (0, 0))
    canvas.paste(b2, (a2.width + 24, 0))
    out = os.path.join(OUT, out_name)
    canvas.save(out)
    print("COMPARE", out_name, canvas.size)


call("Runtime.enable")
call("Page.enable")
log = {"url0": page.get("url"), "checks": {}}

# health
nav(BASE + "/", 1.4)
log["home"] = ev("document.title")
nav(BASE + "/wp-admin/", 1.5)
log["admin"] = ev("!!document.querySelector('#wpadminbar')")

# find a closed course id for patient
nav(BASE + "/bp-club/?mhc_panel=patient&mhc_page=courses", 2.4)
info = ev(
    """(() => {
  const links = [...document.querySelectorAll('a[href*="course="]')];
  const href = links[0] ? links[0].href : '';
  const m = href.match(/course=(\\d+)/);
  const text = (document.body.innerText||'').slice(0,500);
  const expired = (text.match(/منقضی/g)||[]).length;
  return {href, cid: m?m[1]:'', text, expired, listN: document.querySelectorAll('.bp-li').length};
})()"""
)
log["p10"] = info
cid = (info or {}).get("cid") or "12"

p10_1440 = shot("v2-P-10-1440.png", 1440, 1100)
p10_375 = shot("v2-P-10-375.png", 375, 900, True)
side_by_side("p10-courses.png", p10_1440, "v2-compare-P-10-1440.png")

nav(BASE + f"/bp-club/?mhc_panel=patient&mhc_page=course&course={cid}", 2.5)
log["p11"] = ev(
    """(() => {
  const t = document.body.innerText||'';
  return {
    hasBreadcrumb: !!document.querySelector('.mns-breadcrumb'),
    hasFacts: !!document.querySelector('.bp-facts'),
    hasStars: !!document.querySelector('[data-mhc-rate], .bp-stars'),
    hasTrack: !!document.querySelector('.bp-track'),
    title: (document.querySelector('.mns-page-header__title-text,.arp-refs__title-text')||{}).textContent||'',
    slice: t.slice(0,400)
  };
})()"""
)
p11_1440 = shot("v2-P-11-1440.png", 1440, 1400)
p11_375 = shot("v2-P-11-375.png", 375, 1100, True)
side_by_side("p11-course-detail.png", p11_1440, "v2-compare-P-11-1440.png")

nav(BASE + "/bp-club/?mhc_panel=doctor&mhc_page=ratings", 2.3)
log["d08"] = ev(
    """(() => {
  return {
    hasNrt: !!document.querySelector('.mns-nrt'),
    hasHero: !!document.querySelector('.mns-nrt__hero,.mns-nrt__empty'),
    cats: document.querySelectorAll('.mns-nrt__cat').length,
    slice: (document.body.innerText||'').slice(0,350)
  };
})()"""
)
d08_1440 = shot("v2-D-08-1440.png", 1440, 1100)
d08_375 = shot("v2-D-08-375.png", 375, 900, True)
side_by_side("d08-ratings.png", d08_1440, "v2-compare-D-08-1440.png")

nav(BASE + "/bp-club/?mhc_panel=doctor&mhc_page=finance", 2.3)
log["d09"] = ev(
    """(() => {
  return {
    hasArpFilters: !!document.querySelector('.arp-refs-filters'),
    hasReset: !!document.querySelector('.arp-refs-filters__reset'),
    hasTable: !!document.querySelector('.arp-table'),
    hasStatusPill: !!document.querySelector('.arp-status'),
    slice: (document.body.innerText||'').slice(0,400)
  };
})()"""
)
d09_1440 = shot("v2-D-09-1440.png", 1440, 1100)
d09_375 = shot("v2-D-09-375.png", 375, 900, True)
side_by_side("d09-finance.png", d09_1440, "v2-compare-D-09-1440.png")

# wallet history (doctor) — label check
wallet = ev(
    """(() => {
  const a = document.querySelector('a.mns-submit-btn[href*="wallet"], a[href*="wallet"]');
  return a ? a.href : '';
})()"""
)
if wallet:
    nav(wallet, 2.5)
    log["wallet"] = ev("(document.body.innerText||'').slice(0,800)")
    shot("v2-wallet-history-1440.png", 1440, 1100)

# print rx if available
nav(BASE + f"/bp-club/?mhc_panel=patient&mhc_page=rx&course={cid}&mhc_print=1", 2.2)
log["rx"] = ev(
    """(() => {
  const bdi = document.querySelector('.bp-rx__meta bdi, .bp-rx__meta b[dir], .bp-rx__meta b');
  const table = document.querySelector('.bp-rx table');
  return {
    num: bdi ? bdi.textContent : '',
    tableW: table ? table.getBoundingClientRect().width : 0,
    metaW: (document.querySelector('.bp-rx__meta')||{getBoundingClientRect:()=>({width:0})}).getBoundingClientRect().width,
    slice: (document.body.innerText||'').slice(0,250)
  };
})()"""
)
shot("v2-rx-print-1440.png", 1440, 1200)

open(os.path.join(OUT, "_accept_v2.json"), "w", encoding="utf-8").write(
    json.dumps(log, ensure_ascii=False, indent=2)
)
print("DONE", json.dumps(log, ensure_ascii=False)[:1200])
ws.close()
