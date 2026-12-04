# -*- coding: utf-8 -*-
import json, time, urllib.request
from websocket import create_connection

PORT = 9533
BASE = "https://develop.medyarco.com"
page = [t for t in json.loads(urllib.request.urlopen(f"http://127.0.0.1:{PORT}/json/list").read()) if t.get("type") == "page" and "develop" in t.get("url", "")][0]
ws = create_connection(page["webSocketDebuggerUrl"], timeout=90)
n = 0

def call(m, p=None):
    global n
    n += 1
    mid = n
    ws.send(json.dumps({"id": mid, "method": m, "params": p or {}}))
    while True:
        d = json.loads(ws.recv())
        if d.get("id") == mid:
            return d.get("result") or {}

def ev(expr, ap=False):
    p = {"expression": expr, "returnByValue": True}
    if ap:
        p["awaitPromise"] = True
    res = call("Runtime.evaluate", p)
    if res.get("exceptionDetails"):
        return None
    return (res.get("result") or {}).get("value")

call("Runtime.enable")
call("Page.enable")
call("Page.navigate", {"url": BASE + "/bp-club/?mhc_panel=patient&mhc_page=course&course=12"})
time.sleep(2.5)
end = time.time() + 15
while time.time() < end and not ev("!!(document&&document.body)"):
    time.sleep(0.3)

info = ev("""(() => {
  const body = document.body ? document.body.innerText : '';
  const table = (document.querySelector('[data-mhc-slots-table]')||{}).innerText || '';
  const chart = document.querySelector('[data-mhc-monitor]')?.getAttribute('data-mhc-chart') || '';
  let parsed = null;
  try { parsed = JSON.parse(chart); } catch(e) {}
  return {
    summary: (document.querySelector('details.mns-clock summary')||{}).innerText||'',
    badge: (document.querySelector('.mns-page-header__badge')||{}).innerText||'',
    wait: (document.querySelector('.bp-now__title')||{}).innerText||'',
    review: body.indexOf('آماده بررسی پزشک')>=0,
    missedBadge: (body.match(/ثبت نشد/g)||[]).length,
    countBadge: (document.querySelector('[data-mhc-slots-count]')||{}).innerText||'',
    table,
    reads: parsed && parsed.reads ? parsed.reads : null,
    clubJs: (document.querySelector('script[src*="club.js"]')||{}).src||''
  };
})()""")
print(json.dumps(info, ensure_ascii=False, indent=2))
open(r"c:\Projects\medyar-develop\docs\bp-club\cursor\reports\PHASE-05\_probe_slots.json","w",encoding="utf-8").write(json.dumps(info,ensure_ascii=False,indent=2))
ws.close()
