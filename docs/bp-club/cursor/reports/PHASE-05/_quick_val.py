# -*- coding: utf-8 -*-
import base64, json, os, re, time, urllib.request
from websocket import create_connection

OUT = os.path.dirname(__file__)
PORT = 9533
BASE = "https://develop.medyarco.com"
CID = "12"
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

def goto(url, wait=1.6):
    call("Page.enable")
    call("Page.navigate", {"url": url})
    time.sleep(wait)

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
  return true;
}})()"""
    )
    time.sleep(2.7)
    goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", 1.1)

def fa_to_int(s):
    return s.translate(str.maketrans("۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩", "01234567890123456789"))

def parse_clock():
    s = fa_to_int(ev("(document.querySelector('details.mns-clock summary')||{}).innerText||''") or "")
    m = re.search(r"(\d{4})/(\d{2})/(\d{2}).*?(\d{1,2}):(\d{2})", s)
    return tuple(int(x) for x in m.groups()) if m else None

def shot(name):
    data = base64.b64decode(call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"])
    open(os.path.join(OUT, f"{name}.png"), "wb").write(data)
    print("SHOT", name, flush=True)

call("Runtime.enable")
call("Emulation.setDeviceMetricsOverride", {"width": 1440, "height": 900, "deviceScaleFactor": 1, "mobile": False})
goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", 2)
# jump to day14 12:05 via day then hours
click_do("reset")
goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", 1.5)
click_do("day")  # hopefully to 14 if today is 13
for i in range(20):
    p = parse_clock()
    print("P", p, flush=True)
    if p and p[2] == 14 and p[3] == 12:
        break
    if not p:
        click_do("hour"); continue
    if p[2] < 14:
        click_do("day" if p[3] > 12 else "hour")
    elif p[2] > 14:
        click_do("hour_back")
    elif p[3] < 12:
        click_do("hour")
    elif p[3] > 12:
        click_do("hour_back")
    else:
        break

st = ev("""({record:!!document.querySelector('[data-mhc-record-card]'), title:(document.querySelector('[data-mhc-record-card] .bp-card__title')||{}).innerText||'', summary:(document.querySelector('details.mns-clock summary')||{}).innerText||''})""")
print("OPEN", st, flush=True)
if st and st.get("record"):
    val = ev("""(async () => {
  const card=document.querySelector('[data-mhc-record-card]');
  const set=(k,v)=>{ const el=card.querySelector('[data-mhc-f="'+k+'"]'); if(el) el.value=v; };
  set('r_sys','80'); set('r_dia','90'); set('l_sys','120'); set('l_dia','80'); set('pulse','70');
  const stc=card.querySelector('[data-mhc-chips="states"] .bp-chip'); if(stc&&!stc.classList.contains('is-on')) stc.click();
  const sy=card.querySelector('[data-mhc-chips="symptoms"] .bp-chip[data-value="none"]'); if(sy&&!sy.classList.contains('is-on')) sy.click();
  card.querySelector('[data-mhc-record-submit]').click();
  await new Promise(r=>setTimeout(r,800));
  return {err:(document.querySelector('[data-mhc-record-err]:not([hidden])')||{}).innerText||'', fields:[...document.querySelectorAll('[data-mhc-err]')].map(e=>({k:e.getAttribute('data-mhc-err'),t:e.innerText})).filter(x=>x.t)};
})()""", True)
    print("VAL", val, flush=True)
    shot("p07-validate-final-1440")
    rec = ev("""(async () => {
  const card=document.querySelector('[data-mhc-record-card]');
  const set=(k,v)=>{ const el=card.querySelector('[data-mhc-f="'+k+'"]'); if(el) el.value=v; };
  set('r_sys','142'); set('r_dia','90'); set('l_sys','139'); set('l_dia','88'); set('pulse','82');
  [...card.querySelectorAll('[data-mhc-err]')].forEach(e=>e.textContent='');
  const e=document.querySelector('[data-mhc-record-err]'); if(e){e.hidden=true;e.textContent='';}
  const stc=card.querySelector('[data-mhc-chips="states"] .bp-chip'); if(stc&&!stc.classList.contains('is-on')) stc.click();
  const sy=card.querySelector('[data-mhc-chips="symptoms"] .bp-chip[data-value="none"]'); if(sy&&!sy.classList.contains('is-on')) sy.click();
  card.querySelector('[data-mhc-record-submit]').click();
  await new Promise(r=>setTimeout(r,4500));
  return {still:!!document.querySelector('[data-mhc-record-card]'), wait:(document.querySelector('.bp-now__title')||{}).innerText||'', err:(document.querySelector('[data-mhc-record-err]:not([hidden])')||{}).innerText||''};
})()""", True)
    print("REC", rec, flush=True)
    shot("p07-rec-final-1440")

# dump sms log via temporary eval on admin - fetch option through a REST? skip
# Try loading club page and reading from localized? no
print("DONE", flush=True)
ws.close()
