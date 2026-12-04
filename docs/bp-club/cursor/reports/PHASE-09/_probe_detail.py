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


call("Page.navigate", {"url": "https://develop.medyarco.com/wp-admin/admin.php?page=mhc-courses&status=closed"})
time.sleep(2.4)
info = ev(
    """(() => {
  const row = document.querySelector('.wp-list-table tbody tr');
  const html = row ? row.innerHTML.slice(0,500) : '';
  const links = [...document.querySelectorAll('.wp-list-table a')].map(a => a.href).slice(0,10);
  return {html, links, rows: document.querySelectorAll('.wp-list-table tbody tr').length};
})()"""
)
print(json.dumps(info, ensure_ascii=False, indent=2))
href = None
for u in info.get("links") or []:
    if "course=" in u:
        href = u
        break
if not href:
    # try known id
    href = "https://develop.medyarco.com/wp-admin/admin.php?page=mhc-courses&course=1"
print("goto", href)
call("Page.navigate", {"url": href})
time.sleep(2.5)
det = ev(
    """(() => ({
      title: document.querySelector('.wrap h1')?.innerText || '',
      grid: !!document.querySelector('.mhc-admin-grid'),
      cards: document.querySelectorAll('.mhc-admin-card').length,
      text: (document.querySelector('.wrap')?.innerText||'').replace(/\\s+/g,' ').slice(0,900)
    }))()"""
)
print(json.dumps(det, ensure_ascii=False, indent=2))
ev("document.querySelector('.mhc-admin-grid,.wrap h1')?.scrollIntoView({block:'start'})")
time.sleep(0.3)
call("Emulation.setDeviceMetricsOverride", {"width": 1280, "height": 1100, "deviceScaleFactor": 1, "mobile": False})
data = base64.b64decode(call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"])
open(os.path.join(OUT, "final-course-detail-1280.png"), "wb").write(data)
print("SHOT", len(data))

call("Page.navigate", {"url": "https://develop.medyarco.com/wp-admin/admin.php?page=mhc-doctors&doctor=1"})
time.sleep(2.4)
dinfo = ev(
    """(() => ({
      title: document.querySelector('.wrap h1')?.innerText || '',
      text: (document.querySelector('.wrap')?.innerText||'').replace(/\\s+/g,' ').slice(0,900)
    }))()"""
)
print(json.dumps(dinfo, ensure_ascii=False, indent=2))
ev("document.querySelector('.wrap h1')?.scrollIntoView({block:'start'})")
time.sleep(0.25)
data = base64.b64decode(call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"])
open(os.path.join(OUT, "final-doctor-detail-1280.png"), "wb").write(data)
print("SHOT doctor", len(data))
ws.close()
