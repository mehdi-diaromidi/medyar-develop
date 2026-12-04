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
            if "error" in d:
                raise RuntimeError(d["error"])
            return d.get("result") or {}

def ev(expr, ap=False):
    p = {"expression": expr, "returnByValue": True}
    if ap:
        p["awaitPromise"] = True
    return (call("Runtime.evaluate", p).get("result") or {}).get("value")

def goto(url):
    call("Page.enable")
    call("Page.navigate", {"url": url})
    time.sleep(2.2)

goto(BASE + "/bp-club/?mhc_panel=patient&mhc_page=course&course=11")
print("BEFORE", ev("""({
  summary:(document.querySelector('details.mns-clock summary')||{}).innerText||'',
  shifted:!!document.querySelector('details.mns-clock.is-shifted'),
  wait:(document.querySelector('.bp-now__title')||{}).innerText||''
})"""))

# Click +1 day with full navigation
print(
    "CLICK_DAY",
    ev(
        """(() => {
  const form=document.querySelector('details.mns-clock form');
  if(!form) return {ok:false};
  form.closest('details').open=true;
  const btn=form.querySelector('button[name="do"][value="day"]');
  if(!btn) return {ok:false, reason:'no day btn'};
  btn.click();
  return {ok:true};
})()"""
    ),
)
time.sleep(3.5)
print("AFTER_DAY", ev("""({
  url:location.href,
  summary:(document.querySelector('details.mns-clock summary')||{}).innerText||'',
  shifted:!!document.querySelector('details.mns-clock.is-shifted'),
  now:(document.querySelector('.mns-clock__now b')||{}).innerText||'',
  wait:(document.querySelector('.bp-now__title')||{}).innerText||'',
  record:!!document.querySelector('[data-mhc-record-card]')
})"""))

# Keep clicking hour_back until summary shows 08: or record card appears (max 12)
for i in range(12):
    has = ev("!!document.querySelector('[data-mhc-record-card]')")
    summary = ev("(document.querySelector('details.mns-clock summary')||{}).innerText||''")
    print("LOOP", i, summary, "record", has)
    if has or (summary and "08:" in summary.replace("۸", "8")):
        break
    ev(
        """(() => {
      const form=document.querySelector('details.mns-clock form');
      if(!form) return false;
      form.closest('details').open=true;
      const btn=form.querySelector('button[name="do"][value="hour_back"]');
      if(btn) btn.click();
      return !!btn;
    })()"""
    )
    time.sleep(2.8)

goto(BASE + "/wp-admin/admin.php?page=mhc-courses")
print(
    "TICK",
    ev(
        """(async () => {
  const a=[...document.querySelectorAll('a')].find(x=>/mhc_tick_now|کران/.test((x.textContent||'')+(x.href||'')));
  if(!a) return {ok:false};
  await fetch(a.href,{credentials:'same-origin',redirect:'follow'});
  return {ok:true};
})()""",
        True,
    ),
)
goto(BASE + "/bp-club/?mhc_panel=patient&mhc_page=course&course=11")
print(
    "FINAL",
    ev(
        """({
  summary:(document.querySelector('details.mns-clock summary')||{}).innerText||'',
  shifted:!!document.querySelector('details.mns-clock.is-shifted'),
  wait:(document.querySelector('.bp-now__title')||{}).innerText||'',
  record:!!document.querySelector('[data-mhc-record-card]'),
  title:(document.querySelector('[data-mhc-record-card] .bp-card__title')||{}).innerText||'',
  slots:(document.querySelector('[data-mhc-slots-table]')||{}).innerText?.slice(0,350)||''
})"""
    ),
)
ws.close()
