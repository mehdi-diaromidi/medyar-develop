# -*- coding: utf-8 -*-
"""Phase 05 leftover acceptance: validate+record, 6+2 if needed, SMS log, shots."""
import base64, json, os, re, time, urllib.request
from websocket import create_connection

OUT = os.path.dirname(__file__)
PORT = 9533
BASE = "https://develop.medyarco.com"
CID = "12"
EVD = {}
page = [t for t in json.loads(urllib.request.urlopen(f"http://127.0.0.1:{PORT}/json/list").read()) if t.get("type") == "page" and "develop" in t.get("url", "")][0]
ws = create_connection(page["webSocketDebuggerUrl"], timeout=120)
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
    print(k, json.dumps(v, ensure_ascii=False)[:500], flush=True)

def goto(url, wait=1.8):
    call("Page.enable")
    call("Page.navigate", {"url": url})
    time.sleep(wait)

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

def click_do(val):
    end = time.time() + 8
    while time.time() < end and not ev("!!document.querySelector('details.mns-clock form')"):
        time.sleep(0.2)
    ev(
        f"""(() => {{
  const form=document.querySelector('details.mns-clock form');
  if(!form) return false; form.closest('details').open=true;
  const btn=form.querySelector('button[name="do"][value="{val}"]');
  if(btn&&!btn.disabled) btn.click();
  return !!btn;
}})()"""
    )
    time.sleep(2.4)
    goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", 1.2)

def tick():
    goto(f"{BASE}/wp-admin/admin.php?page=mhc-courses", 2.0)
    href = ev("""(() => {
  const a=[...document.querySelectorAll('a')].find(x=>/mhc_tick_now/.test(x.href||''));
  return a?a.href:'';
})()""")
    if not href:
        return {"ok": False, "reason": "no_tick_link"}
    goto(href, 2.2)
    st = ev("""({url:location.href,ok:/mhc_ticked=1/.test(location.href),text:(document.body.innerText||'').slice(0,120)})""")
    goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", 1.5)
    return st

def state():
    return ev("""({
  summary:(document.querySelector('details.mns-clock summary')||{}).innerText||'',
  wait:(document.querySelector('.bp-now__title')||{}).innerText||'',
  record:!!document.querySelector('[data-mhc-record-card]'),
  title:(document.querySelector('[data-mhc-record-card] .bp-card__title')||{}).innerText||'',
  badge:(document.querySelector('.bp-badge--navy')||{}).innerText||'',
  review:/آماده بررسی پزشک|پایش تمام شد/.test(document.body.innerText||''),
  missed:(document.body.innerText.match(/ثبت نشد/g)||[]).length,
  chart:!!document.querySelector('[data-mhc-chart-bp] svg'),
  bridge:!!document.querySelector('[data-mhc-chart-bp] .is-bridge, [data-mhc-chart-bp] circle.is-missed, [data-mhc-chart-bp] [data-missed]'),
  slotTxt:(document.querySelector('[data-mhc-slots-table]')||{}).innerText||'',
  jsVer:(window.mhcClub&&window.mhcClub.ver)|| (document.querySelector('script[src*=\"club.js\"]')||{}).src||'',
  verHint:(document.querySelector('script[src*=\"club.js\"]')||{}).src||''
})""")

def seek_window(day, hour, minute_cap=20):
    """Land on target Jalali day/hour with minute preferably under minute_cap (inside 30m window)."""
    for _ in range(40):
        p = parse_clock()
        if not p:
            click_do("hour")
            continue
        y, m, d, h, mi = p
        print("SEEK", p, flush=True)
        if d < day:
            click_do("day" if h >= 12 else "hour")
            continue
        if d > day:
            click_do("hour_back")
            continue
        if h < hour:
            click_do("hour")
            continue
        if h > hour:
            click_do("hour_back")
            continue
        # same hour — if too late in window, go back an hour then forward once to refresh ~:05
        if mi >= minute_cap:
            click_do("hour_back")
            click_do("hour")
            continue
        return p
    return parse_clock()

def validate_bad():
    return ev("""(async () => {
  const card=document.querySelector('[data-mhc-record-card]');
  if(!card) return {err:'no-card'};
  const set=(k,v)=>{ const el=card.querySelector('[data-mhc-f="'+k+'"]'); if(el){ el.value=v; el.dispatchEvent(new Event('input',{bubbles:true})); }};
  set('r_sys','80'); set('r_dia','90'); set('l_sys','50'); set('l_dia','80'); set('pulse','70');
  const stc=card.querySelector('[data-mhc-chips="states"] .bp-chip'); if(stc&&!stc.classList.contains('is-on')) stc.click();
  const sy=card.querySelector('[data-mhc-chips="symptoms"] .bp-chip[data-value="none"]'); if(sy&&!sy.classList.contains('is-on')) sy.click();
  card.querySelector('[data-mhc-record-submit]').click();
  await new Promise(r=>setTimeout(r,900));
  return {
    err:(document.querySelector('[data-mhc-record-err]:not([hidden])')||{}).innerText||'',
    fields:[...document.querySelectorAll('[data-mhc-err]')].map(e=>({k:e.getAttribute('data-mhc-err'),t:e.innerText})).filter(x=>x.t),
    still:!!document.querySelector('[data-mhc-record-card]'),
    vals:{r:card.querySelector('[data-mhc-f="r_sys"]').value, rd:card.querySelector('[data-mhc-f="r_dia"]').value, l:card.querySelector('[data-mhc-f="l_sys"]').value}
  };
})()""", True)

def ui_record(vals):
    payload = json.dumps(vals, ensure_ascii=False)
    return ev(f"""(async () => {{
  const vals={payload};
  const card=document.querySelector('[data-mhc-record-card]');
  if(!card) return {{err:'no-card'}};
  const set=(k,v)=>{{ const el=card.querySelector('[data-mhc-f="'+k+'"]'); if(el) el.value=v; }};
  set('r_sys',vals.r_sys); set('r_dia',vals.r_dia); set('l_sys',vals.l_sys); set('l_dia',vals.l_dia); set('pulse',vals.pulse);
  [...card.querySelectorAll('[data-mhc-err]')].forEach(e=>e.textContent='');
  const e=document.querySelector('[data-mhc-record-err]'); if(e){{e.hidden=true;e.textContent='';}}
  const stc=card.querySelector('[data-mhc-chips="states"] .bp-chip'); if(stc&&!stc.classList.contains('is-on')) stc.click();
  const sy=card.querySelector('[data-mhc-chips="symptoms"] .bp-chip[data-value="none"]'); if(sy&&!sy.classList.contains('is-on')) sy.click();
  card.querySelector('[data-mhc-record-submit]').click();
  await new Promise(r=>setTimeout(r,5000));
  return {{
    still:!!document.querySelector('[data-mhc-record-card]'),
    wait:(document.querySelector('.bp-now__title')||{{}}).innerText||'',
    err:(document.querySelector('[data-mhc-record-err]:not([hidden])')||{{}}).innerText||'',
    missed:(document.body.innerText.match(/ثبت نشد/g)||[]).length,
    chart:!!document.querySelector('[data-mhc-chart-bp] svg')
  }};
}})()""", True)

call("Runtime.enable")
call("Emulation.setDeviceMetricsOverride", {"width": 1440, "height": 900, "deviceScaleFactor": 1, "mobile": False})

goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", 2.2)
note("boot", state())

# Reset clock then seek day14 08:xx early
click_do("reset")
goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", 1.5)
note("after_reset", state())

p = seek_window(14, 8, 18)
note("at_8", {"clock": p, **(state() or {})})
note("tick8", tick())
st = state()
note("open8", st)
shot("p07-final-open8-1440")

did_validate = False
recorded = 0
plan = [
    # (day, hour, action) action: record|miss
    (14, 8, "record"),
    (14, 12, "record"),
    (14, 16, "miss"),
    (14, 22, "record"),
    (15, 8, "record"),
    (15, 12, "record"),
    (15, 16, "miss"),
    (15, 22, "record"),
]

for day, hour, action in plan:
    st = state()
    if st.get("review"):
        note(f"early_review_{day}_{hour}", st)
        break
    p = seek_window(day, hour, 18)
    note(f"seek_{day}_{hour}", {"clock": p})
    t = tick()
    note(f"tick_{day}_{hour}", t)
    st = state()
    note(f"st_{day}_{hour}", st)
    if action == "record":
        if not st.get("record"):
            # try minute recovery
            click_do("hour_back")
            click_do("hour")
            tick()
            st = state()
            note(f"retry_open_{day}_{hour}", st)
        if st.get("record") and not did_validate:
            v = validate_bad()
            note("validate", v)
            shot("p07-validate-final-1440")
            did_validate = True
        if st.get("record"):
            r = ui_record({
                "r_sys": str(140 + recorded),
                "r_dia": "90",
                "l_sys": str(136 + recorded),
                "l_dia": "88",
                "pulse": str(76 + recorded),
            })
            note(f"rec_{day}_{hour}", r)
            recorded += 1
            if recorded == 1:
                shot("p07-rec-final-1440")
            if recorded >= 5:
                shot("p07-chart-bridge-1440")
        else:
            note(f"no_card_{day}_{hour}", st)
    else:
        # miss: open then jump past closes (+1h) and tick
        if st.get("record") or True:
            shot(f"p07-before-miss-{day}-{hour}-1440")
            click_do("hour")
            note(f"miss_tick_{day}_{hour}", tick())
            note(f"missed_{day}_{hour}", state())

# close last window
for i in range(6):
    st = state()
    if st.get("review"):
        break
    click_do("hour")
    tick()
note("final", state())
shot("p07-review-done-1440")
call("Emulation.setDeviceMetricsOverride", {"width": 375, "height": 812, "deviceScaleFactor": 1, "mobile": True})
time.sleep(0.5)
shot("p07-review-done-375")
call("Emulation.setDeviceMetricsOverride", {"width": 1440, "height": 900, "deviceScaleFactor": 1, "mobile": False})

# dashboard P-12
goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=dashboard", 2.0)
note("dash", {"text": (ev("document.body.innerText") or "")[:900]})
shot("p12-final-1440")
call("Emulation.setDeviceMetricsOverride", {"width": 375, "height": 812, "deviceScaleFactor": 1, "mobile": True})
time.sleep(0.4)
shot("p12-final-375")
call("Emulation.setDeviceMetricsOverride", {"width": 1440, "height": 900, "deviceScaleFactor": 1, "mobile": False})

# SMS log
goto(f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=sms", 2.5)
# try tabs
ev("""(() => {
  const a=[...document.querySelectorAll('a,button')].find(x=>/پیامک|sms/i.test(x.textContent||''));
  if(a) a.click();
})()""")
time.sleep(1.2)
sms = ev("""(() => {
  const rows=[...document.querySelectorAll('table.widefat tbody tr')].slice(0,25).map(tr=>[...tr.children].map(td=>td.innerText.trim()));
  return {n:rows.length, rows, text:(document.body.innerText||'').includes('لاگ پیامک')};
})()""")
note("sms_log", sms)
shot("sms-log-final-1440")

# reset clock
goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", 1.5)
ev("""(() => { const f=document.querySelector('details.mns-clock form'); if(!f) return; f.closest('details').open=true; const b=f.querySelector('button[value=reset]'); if(b) b.click(); })()""")
time.sleep(2.2)

EVD["recorded_count"] = recorded
EVD["did_validate"] = did_validate
open(os.path.join(OUT, "_final_accept.json"), "w", encoding="utf-8").write(json.dumps(EVD, ensure_ascii=False, indent=2))
print("DONE recorded", recorded, "validate", did_validate, flush=True)
ws.close()
