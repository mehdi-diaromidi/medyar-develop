# -*- coding: utf-8 -*-
import json, time, urllib.request
from websocket import create_connection

PORT = 9533
BASE = "https://develop.medyarco.com"


def http_json(path):
    with urllib.request.urlopen(f"http://127.0.0.1:{PORT}{path}", timeout=15) as r:
        return json.loads(r.read().decode())


page = [t for t in http_json("/json/list") if t.get("type") == "page" and "develop" in t.get("url", "")][0]
ws = create_connection(page["webSocketDebuggerUrl"], timeout=60)
n = 0


def call(m, p=None):
    global n
    n += 1
    mid = n
    ws.send(json.dumps({"id": mid, "method": m, "params": p or {}}))
    while True:
        d = json.loads(ws.recv())
        if d.get("id") == mid:
            if "error" in d:
                raise RuntimeError(d["error"])
            return d.get("result") or {}


def ev(expr, await_promise=False):
    p = {"expression": expr, "returnByValue": True}
    if await_promise:
        p["awaitPromise"] = True
    return (call("Runtime.evaluate", p).get("result") or {}).get("value")


call("Page.enable")
call("Page.navigate", {"url": BASE + "/wp-admin/"})
time.sleep(2.5)
print("ADMIN", ev("""({
  url: location.href,
  clock: !!document.querySelector('details.mns-clock'),
  summary: (document.querySelector('details.mns-clock summary')||{}).innerText||'',
  user: (document.querySelector('#wpadminbar .display-name, #wp-admin-bar-my-account .display-name')||{}).innerText||''
})"""))

# POST clock +1 day via form
print(
    "DAY",
    ev(
        """(async () => {
  const form=document.querySelector('details.mns-clock form');
  if(!form) return {ok:false};
  const d=form.closest('details'); if(d) d.open=true;
  const fd=new FormData(form);
  fd.set('do','day');
  const r=await fetch(form.action,{method:'POST',body:fd,credentials:'same-origin',redirect:'follow'});
  return {ok:true,status:r.status,url:r.url};
})()""",
        True,
    ),
)
time.sleep(1.2)
call("Page.navigate", {"url": BASE + "/wp-admin/"})
time.sleep(2)
print("AFTER", ev("""({
  summary:(document.querySelector('details.mns-clock summary')||{}).innerText||'',
  shifted:!!document.querySelector('details.mns-clock.is-shifted'),
  now:(document.querySelector('.mns-clock__now')||{}).innerText||''
})"""))

call("Page.navigate", {"url": BASE + "/bp-club/?mhc_panel=patient&mhc_page=course&course=11"})
time.sleep(2)
print(
    "COURSE",
    ev(
        """({
  badge:(document.querySelector('.bp-badge')||{}).innerText||'',
  wait:(document.querySelector('.bp-now__title')||{}).innerText||'',
  record:!!document.querySelector('[data-mhc-record-card]'),
  chartSvg:!!document.querySelector('[data-mhc-chart-bp] svg'),
  text:(document.body.innerText||'').slice(0,350)
})"""
    ),
)
ws.close()
