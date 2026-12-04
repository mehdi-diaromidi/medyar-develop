# -*- coding: utf-8 -*-
import base64, json, os, re, time, urllib.request
from websocket import create_connection

OUT = os.path.dirname(__file__)
PORT = 9533
BASE = "https://develop.medyarco.com"
CID = "11"
EVD = {}

page = [t for t in json.loads(urllib.request.urlopen(f"http://127.0.0.1:{PORT}/json/list").read()) if t.get("type") == "page" and "develop" in t.get("url", "")][0]
ws = create_connection(page["webSocketDebuggerUrl"], timeout=180)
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
    r = call("Runtime.evaluate", p)
    if r.get("exceptionDetails"):
        return {"_exc": str(r.get("exceptionDetails"))}
    return (r.get("result") or {}).get("value")

def note(k, v):
    EVD[k] = v
    print(k, json.dumps(v, ensure_ascii=False)[:900] if not isinstance(v, str) else v, flush=True)

def goto(url, wait=2.2):
    call("Page.enable")
    call("Page.navigate", {"url": url})
    end = time.time() + 40
    while time.time() < end:
        st = ev("document.readyState")
        if st in ("interactive", "complete"):
            break
        time.sleep(0.25)
    time.sleep(wait)

def shot(name):
    data = base64.b64decode(call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"])
    open(os.path.join(OUT, f"{name}.png"), "wb").write(data)
    print("SHOT", name, len(data), flush=True)

def click_do(val):
    goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", wait=1.5)
    end = time.time() + 10
    while time.time() < end and not ev("!!document.querySelector('details.mns-clock form')"):
        time.sleep(0.3)
    ok = ev(
        f"""(() => {{
  const form=document.querySelector('details.mns-clock form');
  if(!form) return false;
  form.closest('details').open=true;
  const btn=form.querySelector('button[name="do"][value="{val}"]');
  if(!btn||btn.disabled) return false;
  btn.click();
  return true;
}})()"""
    )
    time.sleep(3.2)
    return ok

def tick():
    goto(f"{BASE}/wp-admin/admin.php?page=mhc-courses", wait=2.5)
    info = ev("""({
      url:location.href,
      login:!!document.querySelector('#loginform'),
      title:document.title,
      hasLink:[...document.querySelectorAll('a')].some(x=>/mhc_tick_now/.test(x.href||'')),
      text:(document.querySelector('.wrap')||{}).innerText?.slice(0,250)||''
    })""")
    note("tick_page", info)
    return ev(
        """(async () => {
  const a=[...document.querySelectorAll('a')].find(x=>/mhc_tick_now/.test(x.href||''));
  if(!a) return {ok:false};
  const r=await fetch(a.href,{credentials:'same-origin',redirect:'follow'});
  return {ok:true,status:r.status,url:r.url};
})()""",
        True,
    )

def state():
    goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", wait=2.0)
    end = time.time() + 10
    while time.time() < end and not ev("!!document.querySelector('.bp-track,.bp-badge,[data-mhc-monitor]')"):
        time.sleep(0.3)
    return ev(
        """({
  summary:(document.querySelector('details.mns-clock summary')||{}).innerText||'',
  wait:(document.querySelector('.bp-now__title')||{}).innerText||'',
  record:!!document.querySelector('[data-mhc-record-card]'),
  title:(document.querySelector('[data-mhc-record-card] .bp-card__title')||{}).innerText||'',
  badge:(document.querySelector('.bp-badge')||{}).innerText||'',
  review:/پایش تمام شد|آماده بررسی/.test(document.body.innerText||''),
  missed:(document.body.innerText.match(/ثبت نشد/g)||[]).length,
  chart:!!document.querySelector('[data-mhc-chart-bp] svg'),
  bridge:(document.querySelector('[data-mhc-chart-bp]')||{}).innerHTML?.includes('stroke-opacity=".45"')||false,
  text:(document.body.innerText||'').slice(0,280)
})"""
    )

def ui_record(vals):
    return ev(
        f"""(async () => {{
  const card=document.querySelector('[data-mhc-record-card]'); if(!card) return {{ok:false,err:'no card'}};
  const vals={json.dumps(vals)};
  Object.keys(vals).forEach(k=>{{ const el=card.querySelector('[data-mhc-f="'+k+'"]'); if(el) el.value=vals[k]; }});
  const st=card.querySelector('[data-mhc-chips="states"] .bp-chip'); if(st&&!st.classList.contains('is-on')) st.click();
  const sy=card.querySelector('[data-mhc-chips="symptoms"] .bp-chip[data-value="none"]'); if(sy&&!sy.classList.contains('is-on')) sy.click();
  card.querySelector('[data-mhc-record-submit]').click();
  await new Promise(r=>setTimeout(r,4000));
  return {{
    err:(document.querySelector('[data-mhc-record-err]:not([hidden])')||{{}}).innerText||'',
    still:!!document.querySelector('[data-mhc-record-card]'),
    wait:(document.querySelector('.bp-now__title')||{{}}).innerText||''
  }};
}})()""",
        True,
    )

call("Runtime.enable")
call("Emulation.setDeviceMetricsOverride", {"width": 1440, "height": 900, "deviceScaleFactor": 1, "mobile": False})

st = state()
note("start", st)

# Move to 16:05
for _ in range(3):
    click_do("hour")
note("tick16", tick())
st = state()
note("at16", st)
shot("p07-at16-1440")
if isinstance(st, dict) and st.get("record"):
    note("rec16", ui_record({"r_sys": "149", "r_dia": "95", "l_sys": "145", "l_dia": "92", "pulse": "84"}))
    time.sleep(2)
    st = state()
    note("after16", st)
    shot("p07-after16-1440")

# To 22:05
for _ in range(6):
    click_do("hour")
note("tick22", tick())
st = state()
note("at22", st)
if isinstance(st, dict) and st.get("record"):
    note("rec22", ui_record({"r_sys": "145", "r_dia": "91", "l_sys": "141", "l_dia": "88", "pulse": "80"}))
    time.sleep(2)
    shot("p07-chart-1440")

# Close past last window
for _ in range(2):
    click_do("hour")
note("tick_close", tick())
st = state()
note("final", st)
shot("p07-review-final-1440")
call("Emulation.setDeviceMetricsOverride", {"width": 375, "height": 812, "deviceScaleFactor": 1, "mobile": True})
time.sleep(0.4)
shot("p07-review-final-375")

# Dashboard
call("Emulation.clearDeviceMetricsOverride")
call("Emulation.setDeviceMetricsOverride", {"width": 1440, "height": 900, "deviceScaleFactor": 1, "mobile": False})
goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=dashboard")
shot("p12-after-1440")
note("dash", ev("({text:(document.body.innerText||'').slice(0,500)})"))

open(os.path.join(OUT, "_wrap.json"), "w", encoding="utf-8").write(json.dumps(EVD, ensure_ascii=False, indent=2))
print("DONE", flush=True)
ws.close()
