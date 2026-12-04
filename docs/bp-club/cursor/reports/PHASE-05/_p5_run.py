# -*- coding: utf-8 -*-
"""Reslot+clock-jump course 12; run 6 record / 2 miss with +4h steps."""
import base64, json, os, time, urllib.request
from websocket import create_connection

OUT = os.path.dirname(__file__)
PORT = 9533
BASE = "https://develop.medyarco.com"
CID = "12"
COURSE = f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}"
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
    params = {"expression": expr, "returnByValue": True}
    if ap:
        params["awaitPromise"] = True
    res = call("Runtime.evaluate", params)
    if res.get("exceptionDetails"):
        return None
    r = res.get("result") or {}
    if r.get("subtype") == "error":
        return None
    return r.get("value")

def note(k, v):
    EVD[k] = v
    print(k, json.dumps(v, ensure_ascii=False)[:750], flush=True)

def wait_body(t=18):
    end = time.time() + t
    while time.time() < end:
        if ev("!!(document&&document.body)"):
            return True
        time.sleep(0.2)
    return False

def goto(url, wait=0.7):
    call("Page.enable")
    call("Page.navigate", {"url": url})
    time.sleep(wait)
    wait_body(18)

def shot(name):
    data = base64.b64decode(call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"])
    open(os.path.join(OUT, f"{name}.png"), "wb").write(data)
    print("SHOT", name, flush=True)

def clock_do(val, times=1):
    for _ in range(times):
        ev("""(async () => {
          const form=document.querySelector('details.mns-clock form');
          if(!form) return false;
          const fd=new FormData(form); fd.set('do','%s');
          await fetch(form.action,{method:'POST',body:fd,credentials:'same-origin',redirect:'manual'});
          return true;
        })()""" % val, True)
        time.sleep(0.2)
    goto(COURSE, 0.75)

def tick():
    goto(f"{BASE}/wp-admin/admin.php?page=mhc-courses", 1.0)
    href = ev("""(() => {
      const a=[...document.querySelectorAll('a')].find(x=>/mhc_tick_now/.test(x.href||''));
      return a?a.href:'';
    })()""") or ""
    if not href:
        goto(COURSE, 0.8)
        return {"ok": False}
    st = ev("""(async () => { const r=await fetch(%s,{credentials:'same-origin',redirect:'follow'}); return {ok:true,status:r.status,url:r.url}; })()""" % json.dumps(href), True)
    goto(COURSE, 0.85)
    return st or {"ok": False}

def state():
    wait_body(8)
    return ev("""(() => {
      const body=document.body?(document.body.innerText||''):'';
      let reads=null;
      try { reads=JSON.parse(document.querySelector('[data-mhc-monitor]')?.getAttribute('data-mhc-chart')||'{}').reads||null; } catch(e){}
      return {
        summary:(document.querySelector('details.mns-clock summary')||{}).innerText||'',
        wait:(document.querySelector('.bp-now__title')||{}).innerText||'',
        record:!!document.querySelector('[data-mhc-record-card]'),
        title:(document.querySelector('[data-mhc-record-card] .bp-card__title')||{}).innerText||'',
        review: body.indexOf('آماده بررسی پزشک')>=0 || body.indexOf('پایش تمام شد')>=0,
        missed:(body.match(/ثبت نشد/g)||[]).length,
        chart:!!document.querySelector('[data-mhc-chart-bp] svg'),
        count:(document.querySelector('[data-mhc-slots-count]')||{}).innerText||'',
        reads
      };
    })()""") or {}

def validate_bad():
    return ev("""(async () => {
      const card=document.querySelector('[data-mhc-record-card]');
      if(!card) return {err:'no-card'};
      const set=(k,v)=>{ const el=card.querySelector('[data-mhc-f="'+k+'"]'); if(el) el.value=String(v); };
      set('r_sys',80); set('r_dia',90); set('l_sys',50); set('l_dia',80); set('pulse',70);
      const stc=card.querySelector('[data-mhc-chips="states"] .bp-chip'); if(stc&&!stc.classList.contains('is-on')) stc.click();
      const sy=card.querySelector('[data-mhc-chips="symptoms"] .bp-chip[data-value="none"]'); if(sy&&!sy.classList.contains('is-on')) sy.click();
      card.querySelector('[data-mhc-record-submit]').click();
      await new Promise(r=>setTimeout(r,700));
      return {
        err:(document.querySelector('[data-mhc-record-err]:not([hidden])')||{}).innerText||'',
        fields:[...document.querySelectorAll('[data-mhc-err]')].map(e=>({k:e.getAttribute('data-mhc-err'),t:e.innerText})).filter(x=>x.t)
      };
    })()""", True)

def ui_record(vals):
    payload = json.dumps(vals)
    return ev("""(async () => {
      const vals=%s;
      const card=document.querySelector('[data-mhc-record-card]');
      if(!card) return {err:'no-card'};
      const set=(k,v)=>{ const el=card.querySelector('[data-mhc-f="'+k+'"]'); if(el) el.value=String(v); };
      set('r_sys',vals.r_sys); set('r_dia',vals.r_dia); set('l_sys',vals.l_sys); set('l_dia',vals.l_dia); set('pulse',vals.pulse);
      [...document.querySelectorAll('[data-mhc-err]')].forEach(e=>e.textContent='');
      const e=document.querySelector('[data-mhc-record-err]'); if(e){e.hidden=true;e.textContent='';}
      const stc=card.querySelector('[data-mhc-chips="states"] .bp-chip'); if(stc&&!stc.classList.contains('is-on')) stc.click();
      const sy=card.querySelector('[data-mhc-chips="symptoms"] .bp-chip[data-value="none"]'); if(sy&&!sy.classList.contains('is-on')) sy.click();
      card.querySelector('[data-mhc-record-submit]').click();
      await new Promise(r=>setTimeout(r,4500));
      return {
        still:!!document.querySelector('[data-mhc-record-card]'),
        wait:(document.querySelector('.bp-now__title')||{}).innerText||'',
        err:(document.querySelector('[data-mhc-record-err]:not([hidden])')||{}).innerText||'',
        missed:((document.body.innerText||'').match(/ثبت نشد/g)||[]).length,
        count:(document.querySelector('[data-mhc-slots-count]')||{}).innerText||''
      };
    })()""" % payload, True)

call("Runtime.enable")
call("Emulation.setDeviceMetricsOverride", {"width": 1440, "height": 900, "deviceScaleFactor": 1, "mobile": False})

goto(f"{BASE}/mhc-p5-reslot2.php?t={int(time.time())}", 2.2)
reslot_txt = ev("document.body?document.body.innerText:''") or ""
note("reslot", reslot_txt)
if "clock_jumped_to=" not in reslot_txt:
    print("FATAL no clock jump", flush=True)
    open(os.path.join(OUT, "_p5_run.json"), "w", encoding="utf-8").write(json.dumps(EVD, ensure_ascii=False, indent=2))
    ws.close()
    raise SystemExit(2)

goto(COURSE, 1.2)
note("tick0", tick())
st = state()
note("boot", st)
if not st.get("record"):
    print("FATAL no open card after jump", flush=True)
    open(os.path.join(OUT, "_p5_run.json"), "w", encoding="utf-8").write(json.dumps(EVD, ensure_ascii=False, indent=2))
    ws.close()
    raise SystemExit(3)
shot("p07-fresh-open-1440")

# Plan relative to first open window: record, +4h record, +4h miss(+1h past), +6h record, +10h record, +4h record, +4h miss, +6h record
# Offsets between slots: 8→12 =4h, 12→16=4h, 16→22=6h, 22→08=10h, 08→12=4h, 12→16=4h, 16→22=6h
# advance_h = hours to move from the clock position AFTER the previous action.
# After a miss we already added +1h past the window, so next advance is 5 (to 22) not 6.
steps = [
    ("record", 0),
    ("record", 4),
    ("miss", 4),
    ("record", 5),
    ("record", 10),
    ("record", 4),
    ("miss", 4),
    ("record", 5),
]

recorded = 0
did_validate = False

for i, (action, advance_h) in enumerate(steps):
    if i > 0 and advance_h:
        clock_do("hour", advance_h)
        note("adv_%d" % i, tick())
    else:
        note("tick_%d" % i, tick())
    st = state()
    note("st_%d" % i, {k: st.get(k) for k in ("summary", "record", "title", "wait", "missed", "count", "review")})
    if st.get("review"):
        break
    if action == "record":
        if not st.get("record"):
            # try land inside window
            clock_do("hour_back", 1)
            clock_do("hour", 1)
            tick()
            st = state()
            note("nudge_%d" % i, st)
        if st.get("record") and not did_validate:
            note("validate", validate_bad())
            shot("p07-validate-final-1440")
            did_validate = True
        if st.get("record"):
            note("rec_%d" % i, ui_record({
                "r_sys": 138 + recorded, "r_dia": 88,
                "l_sys": 134 + recorded, "l_dia": 86,
                "pulse": 74 + recorded,
            }))
            recorded += 1
            if recorded == 1:
                shot("p07-rec-final-1440")
            if (state().get("missed") or 0) > 0:
                shot("p07-chart-bridge-1440")
        else:
            note("no_card_%d" % i, st)
    else:
        if st.get("record"):
            shot("p07-open-before-miss-%d-1440" % i)
        clock_do("hour", 1)
        note("miss_%d" % i, tick())
        note("missed_st_%d" % i, state())

for _ in range(4):
    if state().get("review"):
        break
    clock_do("hour", 1)
    tick()
note("final", state())
shot("p07-review-done-1440")
call("Emulation.setDeviceMetricsOverride", {"width": 375, "height": 812, "deviceScaleFactor": 1, "mobile": True})
time.sleep(0.35)
shot("p07-review-done-375")
call("Emulation.setDeviceMetricsOverride", {"width": 1440, "height": 900, "deviceScaleFactor": 1, "mobile": False})

goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=dashboard", 1.3)
note("dash", {"text": (ev("document.body?document.body.innerText.slice(0,900):''") or "")})
shot("p12-final-1440")
call("Emulation.setDeviceMetricsOverride", {"width": 375, "height": 812, "deviceScaleFactor": 1, "mobile": True})
time.sleep(0.3)
shot("p12-final-375")
call("Emulation.setDeviceMetricsOverride", {"width": 1440, "height": 900, "deviceScaleFactor": 1, "mobile": False})

goto(f"{BASE}/wp-admin/admin.php?page=mhc-settings", 1.5)
ev("""(() => { const a=[...document.querySelectorAll('a')].find(x=>/پیامک|SMS|sms/i.test((x.textContent||'')+(x.href||''))); if(a) a.click(); })()""")
time.sleep(1.0)
wait_body(8)
note("sms_log", ev("""(() => {
  const rows=[...document.querySelectorAll('table.widefat tbody tr')].map(tr => [...tr.children].map(td => (td.innerText||'').trim()));
  const interesting = rows.filter(r => /slot_reminder|monitoring_closed|report_ready|یادآوری|پایش|پزشک/i.test(r.join(' ')));
  return {total:rows.length, interesting:interesting.slice(0,30), sample:rows.slice(0,15)};
})()"""))
shot("sms-log-final-1440")

clock_do("reset", 1)
EVD["recorded_count"] = recorded
EVD["did_validate"] = did_validate
open(os.path.join(OUT, "_p5_run.json"), "w", encoding="utf-8").write(json.dumps(EVD, ensure_ascii=False, indent=2))
print("DONE recorded", recorded, "validate", did_validate, flush=True)
ws.close()
