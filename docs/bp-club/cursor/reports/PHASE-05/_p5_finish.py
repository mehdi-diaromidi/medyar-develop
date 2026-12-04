# -*- coding: utf-8 -*-
"""Phase-05 finish — clock via fetch (fast); tick ONLY inside intended window."""
import base64, json, os, re, time, urllib.request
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
        print("JSERR", ((res.get("result") or {}).get("description") or "")[:160], flush=True)
        return None
    r = res.get("result") or {}
    if r.get("subtype") == "error":
        return None
    return r.get("value")

def note(k, v):
    EVD[k] = v
    print(k, json.dumps(v, ensure_ascii=False)[:700], flush=True)

def wait_body(t=18):
    end = time.time() + t
    while time.time() < end:
        if ev("!!(document&&document.body)"):
            return True
        time.sleep(0.25)
    return False

def goto(url, wait=0.8):
    call("Page.enable")
    call("Page.navigate", {"url": url})
    time.sleep(wait)
    wait_body(18)
    time.sleep(0.25)

def shot(name):
    data = base64.b64decode(call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"])
    open(os.path.join(OUT, f"{name}.png"), "wb").write(data)
    print("SHOT", name, flush=True)

def fa_to_int(s):
    return (s or "").translate(str.maketrans("۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩", "01234567890123456789"))

def parse_clock():
    s = fa_to_int(ev("(document.querySelector('details.mns-clock summary')||{}).innerText||''") or "")
    m = re.search(r"(\d{4})/(\d{2})/(\d{2}).*?(\d{1,2}):(\d{2})", s)
    return tuple(int(x) for x in m.groups()) if m else None

def clock_do(val, times=1):
    """POST test-clock without full redirects storm; then reload course once."""
    for i in range(times):
        ok = ev("""(async () => {
          const form = document.querySelector('details.mns-clock form');
          if (!form) return {ok:false, reason:'no-form'};
          const fd = new FormData(form);
          fd.set('do', '%s');
          const r = await fetch(form.action, {method:'POST', body:fd, credentials:'same-origin', redirect:'manual'});
          return {ok:true, status:r.status, type:r.type};
        })()""" % val, True)
        if not ok or not ok.get("ok"):
            # fallback click
            ev("""(() => {
              const form=document.querySelector('details.mns-clock form');
              if(!form) return false; form.closest('details').open=true;
              const b=form.querySelector('button[name="do"][value="%s"]');
              if(b) b.click();
              return !!b;
            })()""" % val)
            time.sleep(1.8)
        else:
            time.sleep(0.35)
    goto(COURSE, 0.9)
    return parse_clock()

def tick():
    goto(f"{BASE}/wp-admin/admin.php?page=mhc-courses", 1.2)
    href = ev("""(() => {
      const a=[...document.querySelectorAll('a')].find(x => /mhc_tick_now/.test(x.href||''));
      return a ? a.href : '';
    })()""") or ""
    if not href:
        return {"ok": False}
    st = ev("""(async () => {
      const href = %s;
      const r = await fetch(href, {credentials:'same-origin', redirect:'follow'});
      return {ok:true, status:r.status, url:r.url};
    })()""" % json.dumps(href), True)
    goto(COURSE, 1.0)
    return st or {"ok": False}

def state():
    wait_body(8)
    return ev("""(() => {
      const body = document.body ? (document.body.innerText||'') : '';
      let reads=null;
      try {
        const raw = document.querySelector('[data-mhc-monitor]')?.getAttribute('data-mhc-chart')||'';
        reads = JSON.parse(raw).reads || null;
      } catch(e) {}
      return {
        summary: (document.querySelector('details.mns-clock summary')||{}).innerText||'',
        wait: (document.querySelector('.bp-now__title')||{}).innerText||'',
        record: !!document.querySelector('[data-mhc-record-card]'),
        title: (document.querySelector('[data-mhc-record-card] .bp-card__title')||{}).innerText||'',
        review: body.indexOf('آماده بررسی پزشک')>=0 || body.indexOf('پایش تمام شد')>=0,
        missed: (body.match(/ثبت نشد/g)||[]).length,
        chart: !!document.querySelector('[data-mhc-chart-bp] svg'),
        count: (document.querySelector('[data-mhc-slots-count]')||{}).innerText||'',
        reads,
        clubJs: (document.querySelector('script[src*="club.js"]')||{}).src||''
      };
    })()""") or {}

def seek(day, hour):
    # engage
    p = parse_clock()
    if not p:
        clock_do("day", 1)
        p = parse_clock()
    for _ in range(40):
        p = parse_clock()
        print("SEEK", p, flush=True)
        if not p:
            clock_do("hour", 1)
            continue
        d, h, mi = p[2], p[3], p[4]
        if d < day:
            # prefer day jumps when far
            gap = day - d
            clock_do("day", min(gap, 2))
            continue
        if d > day:
            # go back hours (~24 per day overshoot)
            over_h = (d - day) * 24 + (h - hour)
            clock_do("hour_back", min(max(over_h, 1), 8))
            continue
        if h < hour:
            clock_do("hour", min(hour - h, 6))
            continue
        if h > hour:
            clock_do("hour_back", min(h - hour, 6))
            continue
        if mi >= 28:
            clock_do("hour_back", 1)
            clock_do("hour", 1)
        return parse_clock()
    return parse_clock()

def validate_bad():
    return ev("""(async () => {
      const card=document.querySelector('[data-mhc-record-card]');
      if(!card) return {err:'no-card'};
      const set=(k,v)=>{ const el=card.querySelector('[data-mhc-f="'+k+'"]'); if(el) el.value=String(v); };
      set('r_sys',80); set('r_dia',90); set('l_sys',50); set('l_dia',80); set('pulse',70);
      const stc=card.querySelector('[data-mhc-chips="states"] .bp-chip'); if(stc&&!stc.classList.contains('is-on')) stc.click();
      const sy=card.querySelector('[data-mhc-chips="symptoms"] .bp-chip[data-value="none"]'); if(sy&&!sy.classList.contains('is-on')) sy.click();
      card.querySelector('[data-mhc-record-submit]').click();
      await new Promise(r=>setTimeout(r,900));
      return {
        err:(document.querySelector('[data-mhc-record-err]:not([hidden])')||{}).innerText||'',
        fields:[...document.querySelectorAll('[data-mhc-err]')].map(e=>({k:e.getAttribute('data-mhc-err'),t:e.innerText})).filter(x=>x.t),
        clubJs:(document.querySelector('script[src*="club.js"]')||{}).src||''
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
      await new Promise(r=>setTimeout(r,5000));
      const body=document.body?(document.body.innerText||''):'';
      return {
        still:!!document.querySelector('[data-mhc-record-card]'),
        wait:(document.querySelector('.bp-now__title')||{}).innerText||'',
        err:(document.querySelector('[data-mhc-record-err]:not([hidden])')||{}).innerText||'',
        missed:(body.match(/ثبت نشد/g)||[]).length,
        count:(document.querySelector('[data-mhc-slots-count]')||{}).innerText||''
      };
    })()""" % payload, True)

call("Runtime.enable")
call("Emulation.setDeviceMetricsOverride", {"width": 1440, "height": 900, "deviceScaleFactor": 1, "mobile": False})
goto(COURSE, 1.5)
# ensure unshifted clean start for seek
ev("""(async () => {
  const form=document.querySelector('details.mns-clock form');
  if(!form) return false;
  const fd=new FormData(form); fd.set('do','reset');
  await fetch(form.action,{method:'POST',body:fd,credentials:'same-origin',redirect:'manual'});
  return true;
})()""", True)
goto(COURSE, 1.2)
note("boot", state())

plan = [
    (14, 12, "record"),
    (14, 16, "miss"),
    (14, 22, "record"),
    (15, 8, "record"),
    (15, 12, "record"),
    (15, 16, "miss"),
    (15, 22, "record"),
]
recorded = 1
did_validate = False

for day, hour, action in plan:
    if state().get("review"):
        note("early_review", state())
        break
    p = seek(day, hour)
    note("at_%d_%d" % (day, hour), {"clock": p})
    # ONLY tick after landing in window
    note("tick_%d_%d" % (day, hour), tick())
    st = state()
    note("st_%d_%d" % (day, hour), {k: st.get(k) for k in ("summary", "record", "title", "wait", "missed", "count", "review")})

    if action == "record":
        if not st.get("record"):
            clock_do("hour_back", 1); clock_do("hour", 1); tick()
            st = state(); note("nudge_%d_%d" % (day, hour), st)
        if st.get("record") and not did_validate:
            note("validate", validate_bad())
            shot("p07-validate-final-1440")
            did_validate = True
        if st.get("record"):
            note("rec_%d_%d" % (day, hour), ui_record({
                "r_sys": 140 + recorded, "r_dia": 90,
                "l_sys": 136 + recorded, "l_dia": 88,
                "pulse": 76 + recorded,
            }))
            recorded += 1
            if recorded == 2:
                shot("p07-rec-final-1440")
            if (state().get("missed") or 0) > 0:
                shot("p07-chart-bridge-1440")
        else:
            note("no_card_%d_%d" % (day, hour), st)
    else:
        if st.get("record"):
            shot("p07-open-before-miss-%d-1440" % hour)
        clock_do("hour", 1)  # past closes (~+1h)
        note("miss_tick_%d_%d" % (day, hour), tick())
        note("missed_%d_%d" % (day, hour), state())

for _ in range(6):
    if state().get("review"):
        break
    clock_do("hour", 1)
    tick()
note("final", state())
shot("p07-review-done-1440")
call("Emulation.setDeviceMetricsOverride", {"width": 375, "height": 812, "deviceScaleFactor": 1, "mobile": True})
time.sleep(0.4)
shot("p07-review-done-375")
call("Emulation.setDeviceMetricsOverride", {"width": 1440, "height": 900, "deviceScaleFactor": 1, "mobile": False})

goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=dashboard", 1.5)
note("dash", {"text": (ev("document.body?document.body.innerText.slice(0,900):''") or "")})
shot("p12-final-1440")
call("Emulation.setDeviceMetricsOverride", {"width": 375, "height": 812, "deviceScaleFactor": 1, "mobile": True})
time.sleep(0.35)
shot("p12-final-375")
call("Emulation.setDeviceMetricsOverride", {"width": 1440, "height": 900, "deviceScaleFactor": 1, "mobile": False})

goto(f"{BASE}/wp-admin/admin.php?page=mhc-settings", 1.8)
ev("""(() => { const a=[...document.querySelectorAll('a')].find(x=>/پیامک|SMS|sms/i.test((x.textContent||'')+(x.href||''))); if(a) a.click(); })()""")
time.sleep(1.2)
wait_body(8)
note("sms_log", ev("""(() => {
  const rows=[...document.querySelectorAll('table.widefat tbody tr')].map(tr => [...tr.children].map(td => (td.innerText||'').trim()));
  const interesting = rows.filter(r => /slot_reminder|monitoring_closed|report_ready|یادآوری|پایش|پزشک/i.test(r.join(' ')));
  return {total:rows.length, interesting:interesting.slice(0,25), sample:rows.slice(0,12)};
})()"""))
shot("sms-log-final-1440")

goto(COURSE, 1.0)
ev("""(async () => {
  const form=document.querySelector('details.mns-clock form');
  if(!form) return false;
  const fd=new FormData(form); fd.set('do','reset');
  await fetch(form.action,{method:'POST',body:fd,credentials:'same-origin',redirect:'manual'});
  return true;
})()""", True)

EVD["recorded_count"] = recorded
EVD["did_validate"] = did_validate
open(os.path.join(OUT, "_p5_finish.json"), "w", encoding="utf-8").write(json.dumps(EVD, ensure_ascii=False, indent=2))
print("DONE recorded", recorded, "validate", did_validate, flush=True)
ws.close()
