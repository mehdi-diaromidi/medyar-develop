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


call("Page.navigate", {"url": "https://develop.medyarco.com/wp-admin/admin.php?page=mhc-courses"})
time.sleep(2.6)
info = ev(
    """(() => {
  const w = document.querySelector('.wrap');
  if (!w) return {err:'no wrap'};
  const csv = [...w.querySelectorAll('a')].find(a => (a.href||'').includes('mhc_courses_csv'));
  return {
    text: w.innerText.slice(0, 2200),
    hasTable: !!w.querySelector('table.wp-list-table, table.widefat'),
    hasViews: !!w.querySelector('ul.subsubsub'),
    hasCSV: !!csv,
    csvHref: csv ? csv.href : '',
    classNames: [...w.querySelectorAll('[class]')].slice(0,40).map(el => el.className).filter(c => String(c).includes('mhc') || String(c).includes('subsub') || String(c).includes('list-table'))
  };
})()"""
)
print(json.dumps(info, ensure_ascii=False, indent=2))
ev("document.querySelector('.wrap h1, .wp-heading-inline')?.scrollIntoView({block:'start'})")
time.sleep(0.3)
call("Emulation.setDeviceMetricsOverride", {"width": 1280, "height": 1100, "deviceScaleFactor": 1, "mobile": False})
# scroll notice away: click clear if present
ev("""(() => { const b=[...document.querySelectorAll('button,a')].find(x=>/پاک کردن/.test(x.textContent||'')); if(b){b.click(); return true;} return false; })()""")
time.sleep(0.8)
ev("document.querySelector('.wrap h1, .wp-heading-inline')?.scrollIntoView({block:'start'})")
time.sleep(0.3)
data = base64.b64decode(call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"])
open(os.path.join(OUT, "probe-courses-cleared.png"), "wb").write(data)
print("SHOT", len(data))
open(os.path.join(OUT, "_probe_wrap.json"), "w", encoding="utf-8").write(json.dumps(info, ensure_ascii=False, indent=2))
ws.close()
