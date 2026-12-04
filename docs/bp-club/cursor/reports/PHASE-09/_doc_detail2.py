# -*- coding: utf-8 -*-
import base64
import json
import os
import time
import urllib.request
from websocket import create_connection

OUT = r"c:\Projects\medyar-develop\docs\bp-club\cursor\reports\PHASE-09"
pages = json.loads(urllib.request.urlopen("http://127.0.0.1:9533/json/list").read())
page = next(t for t in pages if t.get("type") == "page" and "develop" in t.get("url", ""))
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


call("Page.navigate", {"url": "https://develop.medyarco.com/wp-admin/admin.php?page=mhc-doctors&doctor=1"})
time.sleep(2.5)
# clear MNS notice if possible
ev("""(() => { const b=[...document.querySelectorAll('button,a,input')].find(x=>/پاک کردن/.test(x.textContent||x.value||'')); if(b){b.click(); return true;} return false; })()""")
time.sleep(1.0)
info = ev(
    """(() => {
      const w = document.querySelector('.wrap');
      const t = w ? w.innerText : '';
      return {
        hasAvailable: t.includes('در دسترس'),
        hasCourses: t.includes('آخرین') || t.includes('دوره'),
        hasSuspend: t.includes('تعلیق'),
        hasDocs: t.includes('مدارک'),
        kpi: document.querySelectorAll('.mhc-kpi a, .mhc-kpi > a, .mhc-admin-card').length,
        forms: document.querySelectorAll('.wrap form').length,
        snippet: t.replace(/\\s+/g,' ').slice(-900)
      };
    })()"""
)
print(json.dumps(info, ensure_ascii=False, indent=2))
ev("""(() => {
  const el = [...document.querySelectorAll('.wrap *')].find(e => /در دسترس|آخرین دوره|مدارک/.test(e.textContent||''));
  if (el) el.scrollIntoView({block:'center'});
  return !!el;
})()""")
time.sleep(0.4)
call("Emulation.setDeviceMetricsOverride", {"width": 1280, "height": 1100, "deviceScaleFactor": 1, "mobile": False})
data = base64.b64decode(call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"])
open(os.path.join(OUT, "final-doctor-detail-1280.png"), "wb").write(data)
print("SHOT", len(data))

# course detail scroll past notices
call("Page.navigate", {"url": "https://develop.medyarco.com/wp-admin/admin.php?page=mhc-courses&course=1"})
time.sleep(2.4)
ev("""(() => { const b=[...document.querySelectorAll('button,a,input')].find(x=>/پاک کردن/.test(x.textContent||x.value||'')); if(b){b.click(); return true;} return false; })()""")
time.sleep(1.0)
ev("document.querySelector('.mhc-admin-grid')?.scrollIntoView({block:'start'})")
time.sleep(0.35)
cinfo = ev(
    """(() => {
      const t = document.querySelector('.wrap')?.innerText || '';
      return {
        grid: !!document.querySelector('.mhc-admin-grid'),
        cards: document.querySelectorAll('.mhc-admin-card').length,
        hasDoctorAction: t.includes('پزشک') && (t.includes('تغییر') || t.includes('تخصیص') || t.includes('پایش')),
        snippet: t.replace(/\\s+/g,' ').slice(-900)
      };
    })()"""
)
print(json.dumps(cinfo, ensure_ascii=False, indent=2))
data = base64.b64decode(call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"])
open(os.path.join(OUT, "final-course-detail-1280.png"), "wb").write(data)
print("SHOT course", len(data))
ws.close()
