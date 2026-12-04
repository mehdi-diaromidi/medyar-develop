# -*- coding: utf-8 -*-
import base64
import json
import os
import time
import urllib.request
from websocket import create_connection

OUT = r"c:\Projects\medyar-develop\docs\bp-club\cursor\reports\PHASE-09"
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


def ev(e):
    r = call("Runtime.evaluate", {"expression": e, "returnByValue": True})
    return (r.get("result") or {}).get("value")


def nav(url):
    call("Page.navigate", {"url": url})
    time.sleep(2.3)


def shot(name, scroll_sel=None):
    call(
        "Emulation.setDeviceMetricsOverride",
        {"width": 1280, "height": 1000, "deviceScaleFactor": 1, "mobile": False},
    )
    if scroll_sel:
        ev(f"document.querySelector({json.dumps(scroll_sel)})?.scrollIntoView({{block:'start'}})")
        time.sleep(0.35)
    data = base64.b64decode(
        call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"]
    )
    open(os.path.join(OUT, name), "wb").write(data)
    print("SHOT", name, len(data))


results = {}

nav("https://develop.medyarco.com/wp-admin/admin.php?page=mhc-courses")
results["courses"] = ev(
    """(() => ({
      views: !!document.querySelector('ul.subsubsub'),
      viewText: (document.querySelector('ul.subsubsub')||{}).innerText || '',
      rows: document.querySelectorAll('.wp-list-table tbody tr').length,
      csv: !!document.querySelector('a[href*=\"mhc_courses_csv\"]')
    }))()"""
)
print("courses", results["courses"])
shot("final-courses-1280.png", "ul.subsubsub, .wp-list-table")

nav("https://develop.medyarco.com/wp-admin/admin.php?page=mhc-clubs")
results["dash"] = ev(
    """(() => ({
      kpi: document.querySelectorAll('.mhc-kpi a').length,
      title: document.querySelector('.wrap h1')?.innerText || ''
    }))()"""
)
print("dash", results["dash"])
shot("final-dashboard-1280.png", ".mhc-kpi")

nav("https://develop.medyarco.com/wp-admin/admin.php?page=mhc-settings&tab=health")
results["health"] = ev(
    """(() => ({
      tabs: [...document.querySelectorAll('.nav-tab')].map(t=>t.innerText.trim()),
      body: (document.querySelector('.wrap')?.innerText||'').includes('کران')
    }))()"""
)
print("health", results["health"])
shot("final-settings-health-1280.png", ".nav-tab-wrapper")

nav("https://develop.medyarco.com/wp-admin/admin.php?page=mhc-doctors")
results["doctors"] = ev(
    """(() => ({
      title: document.querySelector('.wrap h1')?.innerText || '',
      availableCol: (document.querySelector('.wrap')?.innerText||'').includes('در دسترس'),
      rows: document.querySelectorAll('.wrap table tbody tr').length
    }))()"""
)
print("doctors", results["doctors"])
shot("final-doctors-1280.png", ".wrap h1")

# course detail if any link
nav("https://develop.medyarco.com/wp-admin/admin.php?page=mhc-courses")
cid = ev(
    """(() => {
      const a=[...document.querySelectorAll('.wp-list-table a')].find(x=>/course=/.test(x.href||''));
      return a ? a.href : '';
    })()"""
)
print("detail_url", cid)
if cid:
    nav(cid)
    results["detail"] = ev(
        """(() => ({
          title: document.querySelector('.wrap h1')?.innerText || '',
          grid: !!document.querySelector('.mhc-admin-grid'),
          cards: document.querySelectorAll('.mhc-admin-card').length
        }))()"""
    )
    print("detail", results["detail"])
    shot("final-course-detail-1280.png", ".mhc-admin-grid, .wrap h1")

open(os.path.join(OUT, "_probe_final.json"), "w", encoding="utf-8").write(
    json.dumps(results, ensure_ascii=False, indent=2)
)
ws.close()
print("DONE")
