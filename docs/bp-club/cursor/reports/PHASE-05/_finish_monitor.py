# -*- coding: utf-8 -*-
"""From current clock (~10:07 day14 after first record): finish remaining slots → review."""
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
    return (call("Runtime.evaluate", p).get("result") or {}).get("value")

def note(k, v):
    EVD[k] = v
    print(k, json.dumps(v, ensure_ascii=False)[:900] if not isinstance(v, str) else v, flush=True)

def goto(url, wait=2.0):
    call("Page.enable")
    call("Page.navigate", {"url": url})
    end = time.time() + 35
    while time.time() < end:
        if ev("document.readyState") in ("interactive", "complete"):
            break
        time.sleep(0.2)
    end = time.time() + 10
    while time.time() < end:
        if ev("!!document.querySelector('details.mns-clock form')") or "wp-admin" in url:
            break
        time.sleep(0.25)
    time.sleep(wait)

def shot(name):
    data = base64.b64decode(call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"])
    open(os.path.join(OUT, f"{name}.png"), "wb").write(data)
    print("SHOT", name, len(data), flush=True)

def click_do(val, times=1):
    goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", wait=1.5)
    for _ in range(times):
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
        time.sleep(2.8)
        goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", wait=1.2)
    return {"ok": True, "do": val, "times": times, "summary": ev("(document.querySelector('details.mns-clock summary')||{}).innerText||'")}

def tick():
    goto(f"{BASE}/wp-admin/admin.php?page=mhc-courses", wait=1.8)
    return ev(
        """(async () => {
  const a=[...document.querySelectorAll('a')].find(x=>/mhc_tick_now|کران/.test((x.textContent||'')+(x.href||'')));
  if(!a) return {ok:false};
  await fetch(a.href,{credentials:'same-origin',redirect:'follow'});
  return {ok:true};
})()""",
        True,
    )

def state():
    goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", wait=1.8)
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
  bridges:(document.querySelector('[data-mhc-chart-bp]')||{}).innerHTML?.includes('stroke-opacity=".45"')||false
})"""
    )

def record(vals):
    payload = json.dumps(vals)
    return ev(
        f"""(async () => {{
  const card=document.querySelector('[data-mhc-record-card]'); if(!card) return {{ok:false,err:'no card'}};
  const vals={payload};
  Object.keys(vals).forEach(k=>{{ const el=card.querySelector('[data-mhc-f="'+k+'"]'); if(el) el.value=vals[k]; }});
  const st=card.querySelector('[data-mhc-chips="states"] .bp-chip'); if(st&&!st.classList.contains('is-on')) st.click();
  const sy=card.querySelector('[data-mhc-chips="symptoms"] .bp-chip[data-value="none"]'); if(sy&&!sy.classList.contains('is-on')) sy.click();
  // intercept response
  const slotId=card.getAttribute('data-mhc-slot-id');
  const root=document.querySelector('[data-mhc-monitor]');
  const base=(root.getAttribute('data-mhc-rest-url')||'').replace(/\\/$/,'');
  const nonce=root.getAttribute('data-mhc-rest-nonce')||'';
  const body={{
    r_sys:vals.r_sys,r_dia:vals.r_dia,l_sys:vals.l_sys,l_dia:vals.l_dia,pulse:vals.pulse,
    states:['rest'], symptoms:['none'], symptom_other:'', note:''
  }};
  const r=await fetch(base+'/slots/'+slotId+'/record',{{method:'POST',credentials:'same-origin',headers:{{'Content-Type':'application/json','X-WP-Nonce':nonce}},body:JSON.stringify(body)}});
  let j=null; try{{j=await r.json()}}catch(e){{j={{e:String(e)}}}};
  if(j && j.ok) {{ location.reload(); await new Promise(x=>setTimeout(x,1500)); }}
  return {{status:r.status, body:j}};
}})()""",
        True,
    )

def validate_bad():
    return ev(
        """(async () => {
  const card=document.querySelector('[data-mhc-record-card]'); if(!card) return {ok:false};
  const root=document.querySelector('[data-mhc-monitor]');
  const base=(root.getAttribute('data-mhc-rest-url')||'').replace(/\\/$/,'');
  const nonce=root.getAttribute('data-mhc-rest-nonce')||'';
  const slotId=card.getAttribute('data-mhc-slot-id');
  const r=await fetch(base+'/slots/'+slotId+'/record',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':nonce},body:JSON.stringify({r_sys:80,r_dia:90,l_sys:120,l_dia:80,pulse:70,states:['rest'],symptoms:['none']})});
  let j=null; try{j=await r.json()}catch(e){j={e:String(e)}};
  return {status:r.status, body:j};
})()""",
        True,
    )

call("Runtime.enable")
call("Emulation.setDeviceMetricsOverride", {"width": 1440, "height": 900, "deviceScaleFactor": 1, "mobile": False})

# Move to 12:05
note("to12", click_do("hour", 2))  # 10→12
note("tick12", tick())
st = state()
note("at12", st)
if st.get("record"):
    note("validate_bad", validate_bad())
    shot("p07-validate-rest-1440")
    note("rec12", record({"r_sys": "142", "r_dia": "90", "l_sys": "139", "l_dia": "88", "pulse": "82"}))

# Miss 16:00 — jump to 16:05, tick open, then +1h past window
note("to16", click_do("hour", 4))
note("tick16", tick())
st = state()
note("at16", st)
shot("p07-open16-before-miss-1440")
note("past16", click_do("hour", 1))
note("tick_miss16", tick())
st = state()
note("missed16", st)

# Record 22:00
note("to22", click_do("hour", 5))  # 17→22
note("tick22", tick())
st = state()
note("at22", st)
if st.get("record"):
    note("rec22", record({"r_sys": "151", "r_dia": "96", "l_sys": "147", "l_dia": "93", "pulse": "88"}))

# Day2 08:00 = +10h from 22
note("to_d2_8", click_do("hour", 10))
note("tick_d2_8", tick())
st = state()
note("at_d2_8", st)
if st.get("record"):
    note("rec_d2_8", record({"r_sys": "146", "r_dia": "93", "l_sys": "143", "l_dia": "90", "pulse": "76"}))

note("to_d2_12", click_do("hour", 4))
note("tick_d2_12", tick())
st = state()
note("at_d2_12", st)
if st.get("record"):
    note("rec_d2_12", record({"r_sys": "140", "r_dia": "89", "l_sys": "137", "l_dia": "86", "pulse": "80"}))

# Miss d2 16
note("to_d2_16", click_do("hour", 4))
note("tick_d2_16", tick())
note("past_d2_16", click_do("hour", 1))
note("tick_miss_d2_16", tick())

# Record d2 22
note("to_d2_22", click_do("hour", 5))
note("tick_d2_22", tick())
st = state()
note("at_d2_22", st)
if st.get("record"):
    note("rec_d2_22", record({"r_sys": "145", "r_dia": "91", "l_sys": "141", "l_dia": "88", "pulse": "84"}))
    shot("p07-chart-with-bridge-1440")

# Close last window → review
note("close", click_do("hour", 2))
note("tick_close", tick())
st = state()
note("final", st)
shot("p07-review-1440")
call("Emulation.setDeviceMetricsOverride", {"width": 375, "height": 812, "deviceScaleFactor": 1, "mobile": True})
time.sleep(0.4)
shot("p07-review-375")
call("Emulation.clearDeviceMetricsOverride")

open(os.path.join(OUT, "_finish_monitor.json"), "w", encoding="utf-8").write(json.dumps(EVD, ensure_ascii=False, indent=2))
print("DONE", flush=True)
# reset clock
goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}")
ev("""(() => { const f=document.querySelector('details.mns-clock form'); if(!f) return; f.closest('details').open=true; const b=f.querySelector('button[value=reset]'); if(b) b.click(); })()""")
time.sleep(2)
ws.close()
