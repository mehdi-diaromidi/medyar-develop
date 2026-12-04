# -*- coding: utf-8 -*-
"""Drive course 11 monitoring with test clock: open windows, validate, record 6, miss 2, close→review."""
import base64, json, os, sys, time, urllib.request
from websocket import create_connection

sys.stdout.reconfigure(encoding="utf-8", line_buffering=True)
OUT = os.path.dirname(__file__)
PORT = 9533
BASE = "https://develop.medyarco.com"
CID = "11"
EVD = {}


def http_json(path):
    with urllib.request.urlopen(f"http://127.0.0.1:{PORT}{path}", timeout=15) as r:
        return json.loads(r.read().decode())


page = [t for t in http_json("/json/list") if t.get("type") == "page" and "develop" in t.get("url", "")][0]
ws = create_connection(page["webSocketDebuggerUrl"], timeout=180)
n = 0


def call(m, p=None, timeout=120):
    global n
    n += 1
    mid = n
    ws.send(json.dumps({"id": mid, "method": m, "params": p or {}}))
    end = time.time() + timeout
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
    return (call("Runtime.evaluate", p).get("result") or {}).get("value")


def note(k, v):
    EVD[k] = v
    print(k, json.dumps(v, ensure_ascii=False)[:1000] if not isinstance(v, str) else v, flush=True)


def goto(url, wait=1.8):
    call("Page.enable")
    call("Page.navigate", {"url": url})
    end = time.time() + 40
    while time.time() < end:
        if ev("document.readyState") in ("interactive", "complete"):
            break
        time.sleep(0.2)
    time.sleep(wait)


def shot(name):
    time.sleep(0.2)
    data = base64.b64decode(call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"])
    open(os.path.join(OUT, f"{name}.png"), "wb").write(data)
    print("SHOT", name, len(data), flush=True)


def viewport(w, h):
    mobile = w <= 500
    if not mobile:
        try:
            call("Emulation.clearDeviceMetricsOverride")
        except Exception:
            pass
    call(
        "Emulation.setDeviceMetricsOverride",
        {"width": w, "height": h, "deviceScaleFactor": 1, "mobile": mobile},
    )


def clock_do(val, times=1):
    goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", wait=1.2)
    return ev(
        f"""(async () => {{
  const form=document.querySelector('details.mns-clock form');
  if(!form) return {{ok:false, reason:'no clock'}};
  form.closest('details').open=true;
  for (let i=0;i<{times};i++){{
    const fd=new FormData(form);
    fd.set('do','{val}');
    await fetch(form.action,{{method:'POST',body:fd,credentials:'same-origin',redirect:'manual'}});
  }}
  return {{ok:true, do:'{val}', times:{times}, summary:(document.querySelector('details.mns-clock summary')||{{}}).innerText||''}};
}})()""",
        True,
    )


def tick():
    goto(f"{BASE}/wp-admin/admin.php?page=mhc-courses", wait=2.0)
    return ev(
        """(async () => {
  const a=[...document.querySelectorAll('a')].find(x=>/mhc_tick_now|کران/.test((x.textContent||'')+(x.href||'')));
  if(!a) return {ok:false, text:(document.querySelector('.wrap')||{}).innerText?.slice(0,300)};
  const r=await fetch(a.href,{credentials:'same-origin',redirect:'follow'});
  return {ok:true,status:r.status,url:r.url};
})()""",
        True,
    )


def course():
    goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}")
    return ev(
        """({
  badge:(document.querySelector('.bp-badge')||{}).innerText||'',
  wait:(document.querySelector('.bp-now__title')||{}).innerText||'',
  record:!!document.querySelector('[data-mhc-record-card]'),
  review:/برای پزشک|آماده بررسی/.test(document.body.innerText||''),
  chart:!!document.querySelector('[data-mhc-chart-bp] svg'),
  missed:(document.body.innerText.match(/ثبت نشد/g)||[]).length,
  recordedRows:[...document.querySelectorAll('.bp-slot:not(.bp-slot--head):not(.is-later):not(.is-now):not(.is-missed)')].length,
  slotsText:(document.querySelector('[data-mhc-slots-table]')||{}).innerText?.slice(0,400)||'',
  summary:(document.querySelector('details.mns-clock summary')||{}).innerText||'',
  err:(document.querySelector('[data-mhc-record-err]:not([hidden])')||{}).innerText||''
})"""
    )


def validate():
    return ev(
        """(async () => {
  const card=document.querySelector('[data-mhc-record-card]'); if(!card) return {ok:false};
  const set=(k,v)=>{ const el=card.querySelector('[data-mhc-f="'+k+'"]'); if(el) el.value=v; };
  set('r_sys','80'); set('r_dia','90'); set('l_sys','120'); set('l_dia','80'); set('pulse','70');
  const st=card.querySelector('[data-mhc-chips="states"] .bp-chip'); if(st&&!st.classList.contains('is-on')) st.click();
  const sy=card.querySelector('[data-mhc-chips="symptoms"] .bp-chip[data-value="none"]'); if(sy&&!sy.classList.contains('is-on')) sy.click();
  card.querySelector('[data-mhc-record-submit]').click();
  await new Promise(r=>setTimeout(r,1800));
  return {
    ok:true,
    err:(document.querySelector('[data-mhc-record-err]:not([hidden])')||{}).innerText||'',
    fields:[...document.querySelectorAll('[data-mhc-err]')].map(e=>({k:e.getAttribute('data-mhc-err'),t:e.innerText})).filter(x=>x.t)
  };
})()""",
        True,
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
  card.querySelector('[data-mhc-record-submit]').click();
  await new Promise(r=>setTimeout(r,2200));
  return {{ok:true, err:(document.querySelector('[data-mhc-record-err]:not([hidden])')||{{}}).innerText||'', still:!!document.querySelector('[data-mhc-record-card]')}};
}})()""",
        True,
    )


call("Runtime.enable")
viewport(1440, 900)

note("reset", clock_do("reset"))
st0 = course()
note("start", st0)
shot("p07-waiting-1440")

# Jump to day1 08:05: +1 day then hour_back until morning window.
# From ~15:xx after +1 day → need ~7 hour_back to ~08:xx
note("plus_day", clock_do("day", 1))
note("hour_back", clock_do("hour_back", 7))
note("tick_open", tick())
st = course()
note("open1", st)
shot("p07-open1-1440")
viewport(375, 812)
shot("p07-open1-375")
viewport(1440, 900)

if st.get("record"):
    note("validate", validate())
    shot("p07-validate-1440")
    note("rec0", record({"r_sys": "148", "r_dia": "94", "l_sys": "144", "l_dia": "92", "pulse": "78"}))

# Remaining slots at +4h: 12,16,22, then day2 8,12,16,22
# Plan: record at 12, miss 16, record 22, record d2-8, record d2-12, miss d2-16, record d2-22
plan = [
    ("hour", 4, "rec", {"r_sys": "142", "r_dia": "90", "l_sys": "139", "l_dia": "88", "pulse": "82"}),
    ("hour", 4, "miss", None),
    ("hour", 4, "rec", {"r_sys": "151", "r_dia": "96", "l_sys": "147", "l_dia": "93", "pulse": "88"}),
    ("hour", 10, "rec", {"r_sys": "146", "r_dia": "93", "l_sys": "143", "l_dia": "90", "pulse": "76"}),  # 22→08 = +10h
    ("hour", 4, "rec", {"r_sys": "140", "r_dia": "89", "l_sys": "137", "l_dia": "86", "pulse": "80"}),
    ("hour", 4, "miss", None),
    ("hour", 4, "rec", {"r_sys": "145", "r_dia": "91", "l_sys": "141", "l_dia": "88", "pulse": "84"}),
]

for i, (action, times, mode, vals) in enumerate(plan, 1):
    note(f"adv_{i}", clock_do(action, times))
    # enter window a bit: already at due if we landed on exact hour; tick to open/remind
    note(f"tick_{i}", tick())
    st = course()
    note(f"state_{i}", st)
    if mode == "miss":
        # pass the 30-min window with +1 hour (overshoot closes_at)
        note(f"miss_adv_{i}", clock_do("hour", 1))
        note(f"miss_tick_{i}", tick())
        continue
    if st.get("record"):
        note(f"rec_{i}", record(vals))
    else:
        # try +0 by ticking again after slight adjust
        note(f"no_card_{i}", st)

# Ensure last closes_at passed
note("close_adv", clock_do("hour", 2))
note("close_tick", tick())
st = course()
note("final", st)
shot("p07-final-1440")
viewport(375, 812)
shot("p07-final-375")
viewport(1440, 900)

# SMS log: look at option via a small REST? peek admin health/sms if possible
goto(f"{BASE}/wp-admin/admin.php?page=mhc-settings")
note("admin_settings", ev("({url:location.href, text:(document.querySelector('.wrap')||{}).innerText?.slice(0,500)||'', login:!!document.querySelector('#loginform')})"))

open(os.path.join(OUT, "_flow_monitor.json"), "w", encoding="utf-8").write(json.dumps(EVD, ensure_ascii=False, indent=2))
print("DONE", flush=True)
try:
    clock_do("reset")
except Exception:
    pass
ws.close()
