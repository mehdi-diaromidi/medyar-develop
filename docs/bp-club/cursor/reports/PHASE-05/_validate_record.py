# -*- coding: utf-8 -*-
"""Open course 12 first window, prove validation, record once, shot chart."""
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
    print(k, json.dumps(v, ensure_ascii=False)[:900] if not isinstance(v, str) else v, flush=True)

def goto(url, wait=2.0):
    call("Page.enable")
    call("Page.navigate", {"url": url})
    end = time.time() + 40
    while time.time() < end:
        if ev("document.readyState") in ("interactive", "complete"):
            break
        time.sleep(0.2)
    time.sleep(wait)

def shot(name):
    data = base64.b64decode(call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"])
    open(os.path.join(OUT, f"{name}.png"), "wb").write(data)
    print("SHOT", name, len(data), flush=True)

def click_do(val):
    goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", wait=1.4)
    end = time.time() + 8
    while time.time() < end and not ev("!!document.querySelector('details.mns-clock form')"):
        time.sleep(0.25)
    ok = ev(
        f"""(() => {{
  const form=document.querySelector('details.mns-clock form');
  if(!form) return false;
  form.closest('details').open=true;
  const btn=form.querySelector('button[name="do"][value="{val}"]');
  if(!btn||btn.disabled) return false; btn.click(); return true;
}})()"""
    )
    time.sleep(3.0)
    return ok

def fa_to_int(s):
    return s.translate(str.maketrans("۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩", "01234567890123456789"))

def parse_clock():
    s = fa_to_int(ev("(document.querySelector('details.mns-clock summary')||{}).innerText||''") or "")
    m = re.search(r"(\d{4})/(\d{2})/(\d{2}).*?(\d{1,2}):(\d{2})", s)
    return tuple(int(x) for x in m.groups()) if m else None

call("Runtime.enable")
call("Emulation.setDeviceMetricsOverride", {"width": 1440, "height": 900, "deviceScaleFactor": 1, "mobile": False})

goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}")
click_do("reset")
goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}")
# +1 day to 09/14 then to 08:05
for _ in range(2):
    click_do("day")
    goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", wait=1.2)
for _ in range(20):
    p = parse_clock()
    note("clock", {"p": p, "s": ev("(document.querySelector('details.mns-clock summary')||{}).innerText||''")})
    if p and p[0] == 1405 and p[1] == 9 and p[2] >= 14 and p[3] == 8:
        break
    if not p:
        click_do("hour")
        continue
    if (p[2] < 14) or (p[2] == 14 and p[3] < 8):
        click_do("hour")
    elif p[3] > 8:
        click_do("hour_back")
    else:
        break
    goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", wait=1.1)

st = ev("""({record:!!document.querySelector('[data-mhc-record-card]'), title:(document.querySelector('[data-mhc-record-card] .bp-card__title')||{}).innerText||'', summary:(document.querySelector('details.mns-clock summary')||{}).innerText||''})""")
note("open", st)
shot("p07-c12-open-1440")

if st and st.get("record"):
    note(
        "validate",
        ev(
            """(async () => {
  const card=document.querySelector('[data-mhc-record-card]');
  const set=(k,v)=>{ const el=card.querySelector('[data-mhc-f="'+k+'"]'); if(el) el.value=v; };
  set('r_sys','80'); set('r_dia','90'); set('l_sys','120'); set('l_dia','80'); set('pulse','70');
  const st=card.querySelector('[data-mhc-chips="states"] .bp-chip'); if(st&&!st.classList.contains('is-on')) st.click();
  const sy=card.querySelector('[data-mhc-chips="symptoms"] .bp-chip[data-value="none"]'); if(sy&&!sy.classList.contains('is-on')) sy.click();
  // also out of range
  card.querySelector('[data-mhc-record-submit]').click();
  await new Promise(r=>setTimeout(r,3500));
  return {
    err:(document.querySelector('[data-mhc-record-err]:not([hidden])')||{}).innerText||'',
    fields:[...document.querySelectorAll('[data-mhc-err]')].map(e=>({k:e.getAttribute('data-mhc-err'),t:e.innerText})).filter(x=>x.t),
    still:!!document.querySelector('[data-mhc-record-card]')
  };
})()""",
            True,
        ),
    )
    shot("p07-c12-validate-1440")
    # chest note
    note(
        "chest",
        ev(
            """(() => {
  const b=document.querySelector('[data-mhc-chips="symptoms"] .bp-chip[data-value="chest"]');
  if(b) b.click();
  return {noteHidden: document.querySelector('[data-mhc-chest-note]').hidden, text: document.querySelector('[data-mhc-chest-note]').innerText};
})()"""
        ),
    )
    shot("p07-c12-chest-note-1440")
    note(
        "record",
        ev(
            """(async () => {
  const card=document.querySelector('[data-mhc-record-card]');
  const set=(k,v)=>{ const el=card.querySelector('[data-mhc-f="'+k+'"]'); if(el) el.value=v; };
  set('r_sys','148'); set('r_dia','94'); set('l_sys','144'); set('l_dia','92'); set('pulse','78');
  // clear chest, set none
  const chips=[...document.querySelectorAll('[data-mhc-chips="symptoms"] .bp-chip')];
  chips.forEach(c=>c.classList.remove('is-on'));
  const none=document.querySelector('[data-mhc-chips="symptoms"] .bp-chip[data-value="none"]'); if(none) none.click();
  const st=card.querySelector('[data-mhc-chips="states"] .bp-chip'); if(st&&!st.classList.contains('is-on')) st.click();
  card.querySelector('[data-mhc-record-submit]').click();
  await new Promise(r=>setTimeout(r,4000));
  return {still:!!document.querySelector('[data-mhc-record-card]'), wait:(document.querySelector('.bp-now__title')||{}).innerText||'', err:(document.querySelector('[data-mhc-record-err]:not([hidden])')||{}).innerText||''};
})()""",
            True,
        ),
    )
    shot("p07-c12-after-rec-1440")

# SMS log peek via option in page? try admin sms settings text
goto(f"{BASE}/wp-admin/admin.php?page=mhc-settings")
note("settings", ev("({url:location.href, text:(document.querySelector('.wrap')||{}).innerText?.slice(0,400)||''})"))

open(os.path.join(OUT, "_validate_record.json"), "w", encoding="utf-8").write(json.dumps(EVD, ensure_ascii=False, indent=2))
print("DONE", flush=True)
# reset clock
goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}")
ev("""(() => { const f=document.querySelector('details.mns-clock form'); if(!f) return; f.closest('details').open=true; const b=f.querySelector('button[value=reset]'); if(b) b.click(); })()""")
time.sleep(2)
ws.close()
