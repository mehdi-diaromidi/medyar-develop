# -*- coding: utf-8 -*-
"""Finish Phase-05 acceptance on course 12 (slot 8 already recorded)."""
import base64, json, os, re, time, urllib.request
from websocket import create_connection

OUT = os.path.dirname(__file__)
PORT = 9533
BASE = "https://develop.medyarco.com"
CID = "12"
EVD = {}
pages = json.loads(urllib.request.urlopen(f"http://127.0.0.1:{PORT}/json/list").read())
page = [t for t in pages if t.get("type") == "page" and "develop" in t.get("url", "")][0]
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
    res = call("Runtime.evaluate", p)
    if res.get("exceptionDetails"):
        desc = ((res.get("result") or {}).get("description") or res["exceptionDetails"].get("text") or "")
        print("JSERR", desc[:200], flush=True)
        return None
    r = res.get("result") or {}
    if r.get("subtype") == "error":
        print("JSERR2", (r.get("description") or "")[:200], flush=True)
        return None
    return r.get("value")

def note(k, v):
    EVD[k] = v
    s = json.dumps(v, ensure_ascii=False) if not isinstance(v, str) else v
    print(k, s[:700], flush=True)

def wait_body(timeout=20):
    end = time.time() + timeout
    while time.time() < end:
        ok = ev("!!(document && document.body)")
        if ok:
            return True
        time.sleep(0.35)
    return False

def goto(url, wait=1.2):
    call("Page.enable")
    call("Page.navigate", {"url": url})
    time.sleep(wait)
    wait_body(25)
    time.sleep(0.4)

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
        time.sleep(0.25)
    ev(
        """(() => {
  const form=document.querySelector('details.mns-clock form');
  if(!form) return false; form.closest('details').open=true;
  const btn=form.querySelector('button[name="do"][value="%s"]');
  if(btn&&!btn.disabled) btn.click();
  return !!btn;
})()""" % val
    )
    time.sleep(2.2)
    goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", 1.0)

def tick():
    goto(f"{BASE}/wp-admin/admin.php?page=mhc-courses", 1.5)
    href = ev("""(() => {
  const a=[...document.querySelectorAll('a')].find(x=>/mhc_tick_now/.test(x.href||''));
  return a?a.href:'';
})()""") or ""
    if not href:
        return {"ok": False}
    goto(href, 1.8)
    st = {"ok": bool(ev("/mhc_ticked=1/.test(location.href)")), "url": ev("location.href")}
    goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", 1.1)
    return st

def state():
    wait_body(10)
    v = ev("""(() => {
  const body = document.body ? (document.body.innerText || '') : '';
  return {
    summary: (document.querySelector('details.mns-clock summary') || {}).innerText || '',
    wait: (document.querySelector('.bp-now__title') || {}).innerText || '',
    record: !!document.querySelector('[data-mhc-record-card]'),
    title: (document.querySelector('[data-mhc-record-card] .bp-card__title') || {}).innerText || '',
    badge: (document.querySelector('.mns-page-header__badge') || {}).innerText || '',
    review: body.indexOf('آماده بررسی پزشک') >= 0 || body.indexOf('پایش تمام شد') >= 0,
    missed: (body.match(/ثبت نشد/g) || []).length,
    chart: !!document.querySelector('[data-mhc-chart-bp] svg'),
    slots: ((document.querySelector('[data-mhc-slots-table]') || {}).innerText || '').slice(0, 500),
    clubJs: (document.querySelector('script[src*="club.js"]') || {}).src || '',
    url: location.href
  };
})()""")
    return v or {}

def seek_day_hour(day, hour):
    for i in range(45):
        p = parse_clock()
        print("SEEK", p, flush=True)
        if not p:
            click_do("hour")
            continue
        d, h, mi = p[2], p[3], p[4]
        if d < day:
            click_do("day" if h >= 18 else "hour")
            continue
        if d > day:
            if d > day + 1:
                click_do("reset")
                continue
            click_do("hour_back")
            continue
        if h < hour:
            click_do("hour")
            continue
        if h > hour:
            click_do("hour_back")
            continue
        if mi >= 30:
            click_do("hour_back")
            click_do("hour")
            return parse_clock()
        return p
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
  await new Promise(r=>setTimeout(r,1000));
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
  await new Promise(r=>setTimeout(r,5500));
  const body = document.body ? (document.body.innerText||'') : '';
  return {
    still:!!document.querySelector('[data-mhc-record-card]'),
    wait:(document.querySelector('.bp-now__title')||{}).innerText||'',
    err:(document.querySelector('[data-mhc-record-err]:not([hidden])')||{}).innerText||'',
    missed:(body.match(/ثبت نشد/g)||[]).length,
    chart:!!document.querySelector('[data-mhc-chart-bp] svg')
  };
})()""" % payload, True)

call("Runtime.enable")
call("Emulation.setDeviceMetricsOverride", {"width": 1440, "height": 900, "deviceScaleFactor": 1, "mobile": False})
goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", 2.0)
note("boot", state())
click_do("reset")
note("reset", state())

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
    st0 = state()
    if st0.get("review"):
        note("already_review", st0)
        break
    p = seek_day_hour(day, hour)
    note("clock_%d_%d" % (day, hour), p)
    note("tick_%d_%d" % (day, hour), tick())
    st = state()
    note("st_%d_%d" % (day, hour), st)

    if action == "record":
        if not st.get("record"):
            click_do("hour_back")
            click_do("hour")
            tick()
            st = state()
            note("nudge_%d_%d" % (day, hour), st)
        if st.get("record") and not did_validate:
            v = validate_bad()
            note("validate", v)
            shot("p07-validate-final-1440")
            did_validate = True
        if st.get("record"):
            r = ui_record({"r_sys": 140 + recorded, "r_dia": 90, "l_sys": 136 + recorded, "l_dia": 88, "pulse": 76 + recorded})
            note("rec_%d_%d" % (day, hour), r)
            recorded += 1
            if recorded == 2:
                shot("p07-rec-final-1440")
            if recorded >= 4 or (state().get("missed") or 0) > 0:
                shot("p07-chart-bridge-1440")
        else:
            note("SKIP_NO_CARD_%d_%d" % (day, hour), st)
    else:
        if st.get("record"):
            shot("p07-open-before-miss-%d-1440" % hour)
        click_do("hour")
        note("miss_tick_%d_%d" % (day, hour), tick())
        note("after_miss_%d_%d" % (day, hour), state())

for i in range(8):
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

goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=dashboard", 2.0)
note("dash", {"text": (ev("(document.body && document.body.innerText) || ''") or "")[:1000]})
shot("p12-final-1440")
call("Emulation.setDeviceMetricsOverride", {"width": 375, "height": 812, "deviceScaleFactor": 1, "mobile": True})
time.sleep(0.4)
shot("p12-final-375")
call("Emulation.setDeviceMetricsOverride", {"width": 1440, "height": 900, "deviceScaleFactor": 1, "mobile": False})

goto(f"{BASE}/wp-admin/admin.php?page=mhc-settings", 2.2)
ev("""(() => { const a=[...document.querySelectorAll('a')].find(x=>/پیامک|SMS|sms/i.test((x.textContent||'')+(x.href||''))); if(a) a.click(); })()""")
time.sleep(1.5)
wait_body(10)
sms = ev("""(() => {
  const rows=[...document.querySelectorAll('table.widefat tbody tr')].map(tr => [...tr.children].map(td => (td.innerText||'').trim()));
  const interesting = rows.filter(r => /slot_reminder|monitoring_closed|report_ready|یادآوری|پایش|پزشک/i.test(r.join(' ')));
  return {total: rows.length, interesting: interesting.slice(0, 22), sample: rows.slice(0, 10)};
})()""")
note("sms_log", sms)
shot("sms-log-final-1440")

goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", 1.2)
ev("""(() => { const f=document.querySelector('details.mns-clock form'); if(!f) return; f.closest('details').open=true; const b=f.querySelector('button[value=reset]'); if(b) b.click(); })()""")
time.sleep(2)

EVD["recorded_count"] = recorded
EVD["did_validate"] = did_validate
open(os.path.join(OUT, "_final_accept2.json"), "w", encoding="utf-8").write(json.dumps(EVD, ensure_ascii=False, indent=2))
print("DONE recorded", recorded, "validate", did_validate, flush=True)
ws.close()
