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
    end = time.time() + 60
    while time.time() < end:
        d = json.loads(ws.recv())
        if d.get("id") == mid:
            if "error" in d:
                raise RuntimeError(d["error"])
            return d.get("result") or {}
    raise TimeoutError(m)

def ev(expr, ap=False):
    p = {"expression": expr, "returnByValue": True}
    if ap:
        p["awaitPromise"] = True
    r = call("Runtime.evaluate", p)
    return (r.get("result") or {}).get("value"), r

call("Page.enable")
call("Runtime.enable")

# Ensure logged-in admin+patient context from existing cookies
call("Page.navigate", {"url": BASE + "/wp-admin/admin.php?page=mhc-courses"})
time.sleep(3)
v, raw = ev("""({
  url:location.href,
  title:document.title,
  login:!!document.querySelector('#loginform'),
  clock:!!document.querySelector('details.mns-clock'),
  summary:(document.querySelector('details.mns-clock summary')||{}).innerText||'',
  wrap:(document.querySelector('.wrap h1,.wrap')||{}).innerText?.slice(0,300)||'',
  body:(document.body.innerText||'').slice(0,250)
})""")
print("ADMIN", v)

# Shift clock via admin-post if form exists; else report
v2, _ = ev("""(async () => {
  let form=document.querySelector('details.mns-clock form');
  if(!form){
    // try front page where footer may render for admin cookie
    return {ok:false, reason:'no form on admin'};
  }
  form.closest('details').open=true;
  const fd=new FormData(form);
  fd.set('do','reset');
  await fetch(form.action,{method:'POST',body:fd,credentials:'same-origin',redirect:'follow'});
  return {ok:true};
})()""", True)
print("RESET", v2)

call("Page.navigate", {"url": BASE + "/bp-club/?mhc_panel=patient&mhc_page=course&course=11"})
time.sleep(3)
v3, raw3 = ev("""({
  url:location.href,
  ready:document.readyState,
  badge:(document.querySelector('.bp-badge')||{}).innerText||'',
  wait:(document.querySelector('.bp-now__title')||{}).innerText||'',
  record:!!document.querySelector('[data-mhc-record-card]'),
  chartHtml:(document.querySelector('[data-mhc-chart-bp]')||{}).innerHTML?.slice(0,120)||'',
  slots:(document.querySelector('[data-mhc-slots-table]')||{}).innerText?.slice(0,500)||'',
  clock:!!document.querySelector('details.mns-clock'),
  summary:(document.querySelector('details.mns-clock summary')||{}).innerText||'',
  fatal:/critical error/i.test(document.body.innerText||''),
  text:(document.body.innerText||'').slice(0,400)
})""")
print("COURSE", v3)
if raw3.get("result", {}).get("exceptionDetails"):
    print("EXC", raw3["result"]["exceptionDetails"])

# If clock on front (admin returning), advance to Saturday 8:05
v4, _ = ev("""(async () => {
  const form=document.querySelector('details.mns-clock form');
  if(!form) return {ok:false};
  form.closest('details').open=true;
  async function doClick(val){
    const fd=new FormData(form);
    fd.set('do', val);
    await fetch(form.action,{method:'POST',body:fd,credentials:'same-origin',redirect:'manual'});
  }
  await doClick('reset');
  // read next slot hint
  return {ok:true, summary:(document.querySelector('details.mns-clock summary')||{}).innerText||'', wait:(document.querySelector('.bp-now__title')||{}).innerText||''};
})()""", True)
print("FRONT_CLOCK", v4)
ws.close()
