# -*- coding: utf-8 -*-
"""Tight 6+2 after reslot2 — record via REST fetch (bypass UI/WAF flakiness)."""
import base64, json, os, time, urllib.request
from websocket import create_connection

OUT = os.path.dirname(__file__)
PORT = 9533
BASE = "https://develop.medyarco.com"
CID = "12"
COURSE = f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}"
EVD = {}

def connect():
    pages = json.loads(urllib.request.urlopen(f"http://127.0.0.1:{PORT}/json/list").read())
    page = [t for t in pages if t.get("type") == "page" and "develop" in t.get("url", "")][0]
    return create_connection(page["webSocketDebuggerUrl"], timeout=180)

ws = connect()
n = 0

def call(m, p=None):
    global n, ws
    n += 1
    mid = n
    try:
        ws.send(json.dumps({"id": mid, "method": m, "params": p or {}}))
        while True:
            d = json.loads(ws.recv())
            if d.get("id") == mid:
                if "error" in d:
                    raise RuntimeError(d["error"])
                return d.get("result") or {}
    except Exception as e:
        print("RECONNECT", e, flush=True)
        try:
            ws.close()
        except Exception:
            pass
        ws = connect()
        call("Runtime.enable")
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
    print(k, json.dumps(v, ensure_ascii=False)[:700], flush=True)

def wait_body(t=15):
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
    wait_body(15)

def shot(name):
    try:
        data = base64.b64decode(call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"])
        open(os.path.join(OUT, f"{name}.png"), "wb").write(data)
        print("SHOT", name, flush=True)
    except Exception as e:
        print("SHOT_FAIL", name, e, flush=True)

def clock_do(val, times=1):
    """Real button submit — FormData+fetch often fails to persist MNS offset."""
    for _ in range(times):
        end = time.time() + 6
        while time.time() < end and not ev("!!document.querySelector('details.mns-clock form')"):
            time.sleep(0.2)
        ev("""(() => {
          const form=document.querySelector('details.mns-clock form');
          if(!form) return false;
          form.closest('details').open = true;
          const btn=form.querySelector('button[name="do"][value="%s"]');
          if(btn && !btn.disabled) btn.click();
          return !!btn;
        })()""" % val)
        time.sleep(2.0)
        goto(COURSE, 0.8)

def tick():
    goto(f"{BASE}/wp-admin/admin.php?page=mhc-courses", 1.0)
    href = ev("""(() => {
      const a=[...document.querySelectorAll('a')].find(x=>/mhc_tick_now/.test(x.href||''));
      return a?a.href:'';
    })()""") or ""
    if not href:
        goto(COURSE, 0.7)
        return {"ok": False}
    st = ev("""(async () => { const r=await fetch(%s,{credentials:'same-origin',redirect:'follow'}); return {ok:true,status:r.status}; })()""" % json.dumps(href), True)
    goto(COURSE, 0.8)
    return st or {"ok": False}

def state():
    wait_body(8)
    return ev("""(() => {
      const body = document.body ? (document.body.innerText||'') : '';
      const badge = (document.querySelector('.mns-page-header__badge')||{}).innerText||'';
      const wait = (document.querySelector('.bp-now__title')||{}).innerText||'';
      let reads=null;
      try { reads=JSON.parse(document.querySelector('[data-mhc-monitor]')?.getAttribute('data-mhc-chart')||'{}').reads||null; } catch(e){}
      const missedN = reads ? reads.filter(r=>r && r.status==='missed').length : 0;
      const recordedN = reads ? reads.filter(r=>r && r.status==='recorded').length : 0;
      return {
        summary:(document.querySelector('details.mns-clock summary')||{}).innerText||'',
        wait, badge,
        record:!!document.querySelector('[data-mhc-record-card]'),
        title:(document.querySelector('[data-mhc-record-card] .bp-card__title')||{}).innerText||'',
        slotId:(document.querySelector('[data-mhc-record-card]')||{}).getAttribute?.('data-mhc-slot-id')||'',
        review: badge.indexOf('آماده بررسی پزشک')>=0 || wait.indexOf('پایش تمام شد')>=0,
        missed: missedN,
        recorded: recordedN,
        chart:!!document.querySelector('[data-mhc-chart-bp] svg'),
        count:(document.querySelector('[data-mhc-slots-count]')||{}).innerText||''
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
      await new Promise(r=>setTimeout(r,600));
      return {
        err:(document.querySelector('[data-mhc-record-err]:not([hidden])')||{}).innerText||'',
        fields:[...document.querySelectorAll('[data-mhc-err]')].map(e=>({k:e.getAttribute('data-mhc-err'),t:e.innerText})).filter(x=>x.t)
      };
    })()""", True)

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
      let status=0, text='', j=null;
      try {
        const r=await fetch(base+'slots/'+slotId+'/record',{
          method:'POST', credentials:'same-origin',
          headers:{'Content-Type':'application/json','X-WP-Nonce':nonce},
          body:JSON.stringify(body)
        });
        status=r.status; text=await r.text();
        try { j=JSON.parse(text); } catch(e) { j={raw:text.slice(0,300)}; }
      } catch(e) { return {err:String(e)}; }
      return {status, ok:!!(j&&j.ok), body:j, slotId};
    })()""" % payload, True)

call("Runtime.enable")
call("Emulation.setDeviceMetricsOverride", {"width": 1440, "height": 900, "deviceScaleFactor": 1, "mobile": False})

goto(f"{BASE}/mhc-p5-reslot2.php?t={int(time.time())}", 2.0)
reslot = ev("document.body?document.body.innerText:''") or ""
note("reslot", reslot)
if "clock_jumped_to=" not in reslot:
    raise SystemExit("no jump")

goto(COURSE, 1.1)
tick()
st = state()
note("boot", st)
if not st.get("record"):
    raise SystemExit("no card at jump")

note("validate", validate_bad())
shot("p07-validate-final-1440")

actions = ["R", "R", "M", "R", "R", "R", "M", "R"]
advances = [0, 4, 4, 5, 10, 4, 4, 5]
recorded = 0

for i, (act, adv) in enumerate(zip(actions, advances)):
    if adv:
        clock_do("hour", adv)
        tick()
    st = state()
    note("st_%d" % i, st)
    if st.get("review") and i > 0:
        break
    if act == "R":
        if not st.get("record"):
            clock_do("hour_back", 1); clock_do("hour", 1); tick()
            st = state(); note("nudge_%d" % i, st)
        if not st.get("record"):
            note("skip_%d" % i, st)
            continue
        r = rest_record({"r_sys": 138 + recorded, "r_dia": 88, "l_sys": 134 + recorded, "l_dia": 86, "pulse": 74 + recorded})
        note("rec_%d" % i, r)
        if r and r.get("ok"):
            recorded += 1
            goto(COURSE, 1.0)  # refresh UI
            if recorded == 1:
                shot("p07-rec-final-1440")
            st2 = state()
            if st2.get("missed", 0) > 0:
                shot("p07-chart-bridge-1440")
        else:
            note("rec_fail_%d" % i, r)
    else:
        if st.get("record"):
            shot("p07-open-before-miss-%d-1440" % i)
        clock_do("hour", 1)
        note("miss_%d" % i, tick())
        note("missed_%d" % i, state())

for _ in range(4):
    st = state()
    if st.get("review"):
        break
    clock_do("hour", 1)
    tick()
note("final", state())
shot("p07-review-done-1440")
call("Emulation.setDeviceMetricsOverride", {"width": 375, "height": 812, "deviceScaleFactor": 1, "mobile": True})
time.sleep(0.3)
shot("p07-review-done-375")
call("Emulation.setDeviceMetricsOverride", {"width": 1440, "height": 900, "deviceScaleFactor": 1, "mobile": False})

goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=dashboard", 1.3)
note("dash", {"text": (ev("document.body?document.body.innerText.slice(0,800):''") or "")})
shot("p12-final-1440")
call("Emulation.setDeviceMetricsOverride", {"width": 375, "height": 812, "deviceScaleFactor": 1, "mobile": True})
time.sleep(0.3)
shot("p12-final-375")

goto(f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=sms", 2.0)
wait_body(10)
note("sms_log", ev("""(() => {
  const rows=[...document.querySelectorAll('table.widefat tbody tr')].map(tr => [...tr.children].map(td => (td.innerText||'').trim()));
  const interesting = rows.filter(r => /slot_reminder|monitoring_closed|report_ready|یادآوری|پایش|پزشک گرامی|زمان ثبت/i.test(r.join(' ')));
  return {total:rows.length, interesting:interesting.slice(0,30), sample:rows.slice(0,12), hasLog:/لاگ پیامک/.test(document.body.innerText||'')};
})()"""))
shot("sms-log-final-1440")

clock_do("reset", 1)
EVD["recorded_count"] = recorded
open(os.path.join(OUT, "_p5_quick6.json"), "w", encoding="utf-8").write(json.dumps(EVD, ensure_ascii=False, indent=2))
print("DONE recorded", recorded, flush=True)
ws.close()
