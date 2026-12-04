# -*- coding: utf-8 -*-
"""Phase-05 CHANGES evidence: full-page shots, REST rejects, SMS count, P-06 today, chest, P-05/P-12."""
import base64, json, os, re, time, urllib.request
from websocket import create_connection

OUT = os.path.dirname(__file__)
PORT = 9533
BASE = "https://develop.medyarco.com"
EVD = {"rest": {}, "sms": {}}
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
    print(k, json.dumps(v, ensure_ascii=False)[:650], flush=True)

def wait_body(t=15):
    end = time.time() + t
    while time.time() < end:
        if ev("!!(document&&document.body)"):
            return True
        time.sleep(0.2)
    return False

def goto(url, wait=0.8):
    call("Page.enable")
    call("Page.navigate", {"url": url})
    time.sleep(wait)
    wait_body(18)

def shot_full(name, width, height, mobile=False):
    call("Emulation.setDeviceMetricsOverride", {"width": width, "height": height, "deviceScaleFactor": 1, "mobile": mobile})
    time.sleep(0.35)
    # beyond viewport
    data = base64.b64decode(call("Page.captureScreenshot", {"format": "png", "fromSurface": True, "captureBeyondViewport": True})["data"])
    open(os.path.join(OUT, f"{name}.png"), "wb").write(data)
    print("SHOT", name, len(data), flush=True)

def course(cid):
    return f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid}"

def clock_do(val, times=1, cid="12"):
    for _ in range(times):
        end = time.time() + 6
        while time.time() < end and not ev("!!document.querySelector('details.mns-clock form')"):
            time.sleep(0.2)
        ev("""(() => {
          const form=document.querySelector('details.mns-clock form');
          if(!form) return false; form.closest('details').open=true;
          const b=form.querySelector('button[name="do"][value="%s"]');
          if(b&&!b.disabled) b.click(); return !!b;
        })()""" % val)
        time.sleep(2.0)
        goto(course(cid), 0.75)

def tick():
    goto(f"{BASE}/wp-admin/admin.php?page=mhc-courses", 1.0)
    href = ev("""(() => { const a=[...document.querySelectorAll('a')].find(x=>/mhc_tick_now/.test(x.href||'')); return a?a.href:''; })()""") or ""
    if not href:
        return {"ok": False}
    st = ev("""(async () => { const r=await fetch(%s,{credentials:'same-origin',redirect:'follow'}); return {ok:true,status:r.status}; })()""" % json.dumps(href), True)
    return st or {"ok": False}

def state():
    return ev("""(() => {
      const body=document.body?(document.body.innerText||''):'';
      let reads=null;
      try{reads=JSON.parse(document.querySelector('[data-mhc-monitor]')?.getAttribute('data-mhc-chart')||'{}').reads||null;}catch(e){}
      return {
        summary:(document.querySelector('details.mns-clock summary')||{}).innerText||'',
        record:!!document.querySelector('[data-mhc-record-card]'),
        title:(document.querySelector('[data-mhc-record-card] .bp-card__title')||{}).innerText||'',
        slotId:(document.querySelector('[data-mhc-record-card]')||{}).getAttribute?.('data-mhc-slot-id')||'',
        review:((document.querySelector('.mns-page-header__badge')||{}).innerText||'').indexOf('آماده بررسی پزشک')>=0
          || ((document.querySelector('.bp-now__title')||{}).innerText||'').indexOf('پایش تمام شد')>=0,
        missed: reads?reads.filter(r=>r&&r.status==='missed').length:0,
        recorded: reads?reads.filter(r=>r&&r.status==='recorded').length:0,
        chart:!!document.querySelector('[data-mhc-chart-bp] svg'),
        count:(document.querySelector('[data-mhc-slots-count]')||{}).innerText||'',
        nowLabel:(document.querySelector('.bp-track__now-label')||{}).innerText||'',
        errOutside:!!document.querySelector('.mns-field-block > .mns-na__err'),
        fieldIco: document.querySelectorAll('.mhc-field-ico').length
      };
    })()""") or {}

def rest_record(vals):
    payload = json.dumps(vals)
    return ev("""(async () => {
      const vals=%s;
      const root=document.querySelector('[data-mhc-monitor]');
      const card=document.querySelector('[data-mhc-record-card]');
      if(!root||!card) return {err:'no-card'};
      const slotId=card.getAttribute('data-mhc-slot-id');
      const base=root.getAttribute('data-mhc-rest-url');
      const nonce=root.getAttribute('data-mhc-rest-nonce');
      const body=Object.assign({states:['rest'],symptoms:['none'],symptom_other:'',note:''}, vals);
      const r=await fetch(base+'slots/'+slotId+'/record',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':nonce},body:JSON.stringify(body)});
      const text=await r.text(); let j=null; try{j=JSON.parse(text);}catch(e){j={raw:text.slice(0,400)};}
      return {status:r.status, ok:!!(j&&j.ok), body:j, slotId};
    })()""" % payload, True)

def rest_record_slot(slot_id, vals, base=None, nonce=None):
    return ev("""(async () => {
      const root=document.querySelector('[data-mhc-monitor]');
      const base=%s || (root&&root.getAttribute('data-mhc-rest-url'));
      const nonce=%s || (root&&root.getAttribute('data-mhc-rest-nonce'));
      const body=Object.assign({states:['rest'],symptoms:['none'],symptom_other:'',note:''}, %s);
      const r=await fetch(base+'slots/'+%s+'/record',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':nonce},body:JSON.stringify(body)});
      const text=await r.text(); let j=null; try{j=JSON.parse(text);}catch(e){j={raw:text.slice(0,400)};}
      return {status:r.status, body:j};
    })()""" % (json.dumps(base), json.dumps(nonce), json.dumps(vals), json.dumps(str(slot_id))), True)

call("Runtime.enable")

# --- seed ---
goto(f"{BASE}/mhc-p5-v2-seed.php?t={int(time.time())}", 2.2)
seed = ev("document.body?document.body.innerText:''") or ""
note("seed", seed)
m = re.search(r"scheduling course (\d+)", seed)
sched_cid = m.group(1) if m else ""
m2 = re.search(r"url_monitor=/bp-club/\?mhc_panel=patient&mhc_page=course&course=(\d+)", seed)
cid = m2.group(1) if m2 else "12"
m3 = re.search(r"(?:intake course|created intake course) (\d+)", seed)
intake_cid = m3.group(1) if m3 else ""
if "clock_jumped_to=" not in seed:
    raise SystemExit("seed failed")
note("ids", {"cid": cid, "sched": sched_cid, "intake": intake_cid})

# --- open first window, validate UI, REST rejects, chest note ---
goto(course(cid), 1.2)
tick()
goto(course(cid), 1.0)
st = state()
note("boot", st)
if not st.get("record"):
    raise SystemExit("no open card")

# client validate (err outside control)
ev("""(() => {
  const card=document.querySelector('[data-mhc-record-card]');
  const set=(k,v)=>{ const el=card.querySelector('[data-mhc-f="'+k+'"]'); if(el) el.value=String(v); };
  set('r_sys',80); set('r_dia',90); set('l_sys',50); set('l_dia',80); set('pulse',70);
  const stc=card.querySelector('[data-mhc-chips="states"] .bp-chip'); if(stc&&!stc.classList.contains('is-on')) stc.click();
  const sy=card.querySelector('[data-mhc-chips="symptoms"] .bp-chip[data-value="none"]'); if(sy&&!sy.classList.contains('is-on')) sy.click();
  card.querySelector('[data-mhc-record-submit]').click();
})()""")
time.sleep(0.6)
note("validate_dom", state())
shot_full("v2-validate-err-1440", 1440, 900)

# chest note + exclusive none
ev("""(() => {
  const card=document.querySelector('[data-mhc-record-card]');
  const none=card.querySelector('[data-mhc-chips="symptoms"] .bp-chip[data-value="none"]');
  if(none&&!none.classList.contains('is-on')) none.click();
  const chest=card.querySelector('[data-mhc-chips="symptoms"] .bp-chip[data-value="chest"]');
  if(chest) chest.click();
})()""")
time.sleep(0.4)
note("chest", ev("""(() => {
  const card=document.querySelector('[data-mhc-record-card]');
  const note=card.querySelector('[data-mhc-chest-note]');
  const none=card.querySelector('[data-mhc-chips="symptoms"] .bp-chip[data-value="none"]');
  const chest=card.querySelector('[data-mhc-chips="symptoms"] .bp-chip[data-value="chest"]');
  return {noteHidden: !note || note.hidden, noteText:(note&&note.innerText)||'', noneOn:!!(none&&none.classList.contains('is-on')), chestOn:!!(chest&&chest.classList.contains('is-on'))};
})()"""))
shot_full("v2-chest-115-1440", 1440, 900)

# REST field rejects on open slot
slot0 = st.get("slotId")
EVD["rest"]["fields_range"] = rest_record({"r_sys": 10, "r_dia": 80, "l_sys": 120, "l_dia": 80, "pulse": 70})
EVD["rest"]["fields_order"] = rest_record({"r_sys": 80, "r_dia": 90, "l_sys": 120, "l_dia": 80, "pulse": 70})
note("rest_fields", EVD["rest"])

# good record
r0 = rest_record({"r_sys": 140, "r_dia": 88, "l_sys": 136, "l_dia": 86, "pulse": 74})
note("rec0", r0)
goto(course(cid), 1.0)

# double record same slot
EVD["rest"]["duplicate"] = rest_record_slot(slot0, {"r_sys": 140, "r_dia": 88, "l_sys": 136, "l_dia": 86, "pulse": 74})
note("rest_dup", EVD["rest"]["duplicate"])

# out of window: jump past closes then try old slot via REST
clock_do("hour", 1, cid)
tick()
goto(course(cid), 0.9)
EVD["rest"]["out_of_window"] = rest_record_slot(slot0, {"r_sys": 140, "r_dia": 88, "l_sys": 136, "l_dia": 86, "pulse": 74})
note("rest_window", EVD["rest"]["out_of_window"])

# continue 6+2 pattern quickly for chart shot
# currently ~09:xx after +1h from 08; seek 12
actions = [("R", 3), ("M", 4), ("R", 5), ("R", 10), ("R", 4), ("M", 4), ("R", 5)]
recorded = 1
for i, (act, adv) in enumerate(actions):
    clock_do("hour", adv, cid)
    tick()
    goto(course(cid), 0.85)
    st = state()
    note("st_%d" % i, {k: st.get(k) for k in ("summary", "record", "title", "missed", "recorded", "review")})
    if act == "R":
        if st.get("record"):
            rr = rest_record({"r_sys": 140 + recorded, "r_dia": 88, "l_sys": 136 + recorded, "l_dia": 86, "pulse": 74 + recorded})
            note("rec_%d" % i, {"ok": rr.get("ok") if rr else None, "status": rr.get("status") if rr else None})
            if rr and rr.get("ok"):
                recorded += 1
                goto(course(cid), 0.9)
    else:
        if st.get("record"):
            clock_do("hour", 1, cid)
            tick()
            goto(course(cid), 0.85)
            note("missed_%d" % i, state())

# Mid/full P-07 with mix — before final close if still monitoring
st = state()
note("before_full_p07", st)
if st.get("record") or st.get("recorded", 0) >= 4:
    shot_full("v2-P-07-full-1440", 1440, 900)
    shot_full("v2-P-07-full-375", 375, 812, True)

# close to review
for _ in range(5):
    st = state()
    if st.get("review"):
        break
    clock_do("hour", 1, cid)
    tick()
    goto(course(cid), 0.8)
note("final", state())
shot_full("v2-P-07-review-chart-1440", 1440, 900)
shot_full("v2-P-07-review-chart-375", 375, 812, True)

# double tick SMS check
t1 = tick()
t2 = tick()
note("double_tick", {"t1": t1, "t2": t2})

# SMS log count for course 12 reminders (full option via seed?count=1; UI shot of admin log)
goto(f"{BASE}/mhc-p5-v2-seed.php?count=1&t={int(time.time())}", 1.5)
sms_txt = ev("document.body?document.body.innerText:''") or ""
note("sms_count_raw", sms_txt)
sms = {}
for line in sms_txt.splitlines():
    if "=" in line and not line.startswith("samples="):
        k,v = line.split("=",1)
        sms[k]=v
note("sms", sms)
goto(f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=sms", 2.0)
wait_body(10)
shot_full("v2-sms-log-1440", 1440, 900)

# P-06 today disabled: jump clock to late evening then open scheduling course
if sched_cid:
    goto(course(sched_cid), 1.2)
    # advance many hours so all start hours today are past
    for _ in range(14):
        clock_do("hour", 1, sched_cid)
    goto(course(sched_cid), 1.2)
    note("p06", ev("""(() => {
      const today=[...document.querySelectorAll('[data-mhc-day-chips] .bp-chip')].map(b=>({t:b.innerText,disabled:b.disabled||b.classList.contains('is-disabled')}));
      const preview=((document.querySelector('[data-mhc-schedule-preview]')||{}).innerText||'').slice(0,400);
      return {today, preview, schedule:!!document.querySelector('[data-mhc-schedule]')};
    })()"""))
    shot_full("v2-P-06-today-disabled-1440", 1440, 900)
    shot_full("v2-P-06-today-disabled-375", 375, 812, True)

goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=dashboard", 1.3)
shot_full("v2-P-12-full-1440", 1440, 900)
shot_full("v2-P-12-full-375", 375, 812, True)

if intake_cid:
    goto(course(intake_cid), 1.3)
    note("p05_readonly", ev("""(() => ({
      intake:!!document.querySelector('[data-mhc-intake]'),
      readonly:(document.querySelector('[data-mhc-intake]')||{}).getAttribute?.('data-mhc-readonly')||'',
      disabledInputs:[...document.querySelectorAll('[data-mhc-intake] input:disabled, [data-mhc-intake] select:disabled, [data-mhc-intake] textarea:disabled')].length
    })()"""))
    shot_full("v2-P-05-readonly-1440", 1440, 900)
    shot_full("v2-P-05-readonly-375", 375, 812, True)
else:
    note("p05_readonly", {"err": "no intake course"})

# reset clock
goto(course(cid), 1.0)
ev("""(() => { const f=document.querySelector('details.mns-clock form'); if(!f) return; f.closest('details').open=true; const b=f.querySelector('button[value=reset]'); if(b) b.click(); })()""")
time.sleep(2)

open(os.path.join(OUT, "_v2_evidence.json"), "w", encoding="utf-8").write(json.dumps(EVD, ensure_ascii=False, indent=2))
print("DONE", "recorded_est", recorded, "reminders", (sms or {}).get("reminders12"), flush=True)
ws.close()
