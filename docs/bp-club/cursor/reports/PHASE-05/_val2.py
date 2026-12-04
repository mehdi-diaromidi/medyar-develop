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

def goto(url, wait=1.8):
    call("Page.enable")
    call("Page.navigate", {"url": url})
    end = time.time() + 35
    while time.time() < end:
        if ev("document.readyState") in ("interactive", "complete"):
            break
        time.sleep(0.2)
    time.sleep(wait)

def click_do(val):
    end = time.time() + 8
    while time.time() < end and not ev("!!document.querySelector('details.mns-clock form')"):
        time.sleep(0.2)
    ok = ev(
        f"""(() => {{
  const form=document.querySelector('details.mns-clock form');
  if(!form) return false;
  form.closest('details').open=true;
  const btn=form.querySelector('button[name="do"][value="{val}"]');
  if(!btn||btn.disabled) return false; btn.click(); return true;
}})()"""
    )
    time.sleep(2.8)
    goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", wait=1.1)
    return ok

def fa_to_int(s):
    return s.translate(str.maketrans("۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩", "01234567890123456789"))

def parse_clock():
    s = fa_to_int(ev("(document.querySelector('details.mns-clock summary')||{}).innerText||''") or "")
    m = re.search(r"(\d{4})/(\d{2})/(\d{2}).*?(\d{1,2}):(\d{2})", s)
    return tuple(int(x) for x in m.groups()) if m else None

def shot(name):
    data = base64.b64decode(call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"])
    open(os.path.join(OUT, f"{name}.png"), "wb").write(data)
    print("SHOT", name, len(data), flush=True)

call("Runtime.enable")
call("Emulation.setDeviceMetricsOverride", {"width": 1440, "height": 900, "deviceScaleFactor": 1, "mobile": False})
goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}")

# Seek 1405/09/14 08:xx
for i in range(40):
    p = parse_clock()
    print("CLK", i, p, flush=True)
    if p and p[0] == 1405 and p[1] == 9 and p[2] == 14 and p[3] == 8:
        break
    if not p:
        click_do("hour")
        continue
    # compare (d,h)
    key = (p[2], p[3])
    tgt = (14, 8)
    if key < tgt:
        click_do("hour")
    else:
        click_do("hour_back")

st = ev("""({record:!!document.querySelector('[data-mhc-record-card]'), title:(document.querySelector('[data-mhc-record-card] .bp-card__title')||{}).innerText||'', summary:(document.querySelector('details.mns-clock summary')||{}).innerText||''})""")
print("OPEN", st, flush=True)
shot("p07-c12-open2-1440")

if st and st.get("record"):
    val = ev(
        """(async () => {
  const card=document.querySelector('[data-mhc-record-card]');
  const set=(k,v)=>{ const el=card.querySelector('[data-mhc-f="'+k+'"]'); if(el) el.value=v; };
  set('r_sys','80'); set('r_dia','90'); set('l_sys','50'); set('l_dia','80'); set('pulse','10');
  const st=card.querySelector('[data-mhc-chips="states"] .bp-chip'); if(st&&!st.classList.contains('is-on')) st.click();
  const sy=card.querySelector('[data-mhc-chips="symptoms"] .bp-chip[data-value="none"]'); if(sy&&!sy.classList.contains('is-on')) sy.click();
  card.querySelector('[data-mhc-record-submit]').click();
  await new Promise(r=>setTimeout(r,4000));
  return {
    err:(document.querySelector('[data-mhc-record-err]:not([hidden])')||{}).innerText||'',
    fields:[...document.querySelectorAll('[data-mhc-err]')].map(e=>({k:e.getAttribute('data-mhc-err'),t:e.innerText})).filter(x=>x.t),
    still:!!document.querySelector('[data-mhc-record-card]')
  };
})()""",
        True,
    )
    print("VALIDATE", val, flush=True)
    shot("p07-c12-validate2-1440")
    # redo with good values after out-of-window test: also outside window by jumping
    rec = ev(
        """(async () => {
  const card=document.querySelector('[data-mhc-record-card]');
  const set=(k,v)=>{ const el=card.querySelector('[data-mhc-f="'+k+'"]'); if(el) el.value=v; };
  set('r_sys','148'); set('r_dia','94'); set('l_sys','144'); set('l_dia','92'); set('pulse','78');
  const st=card.querySelector('[data-mhc-chips="states"] .bp-chip'); if(st&&!st.classList.contains('is-on')) st.click();
  const sy=card.querySelector('[data-mhc-chips="symptoms"] .bp-chip[data-value="none"]'); if(sy&&!sy.classList.contains('is-on')) sy.click();
  card.querySelector('[data-mhc-record-submit]').click();
  await new Promise(r=>setTimeout(r,4000));
  return {still:!!document.querySelector('[data-mhc-record-card]'), wait:(document.querySelector('.bp-now__title')||{}).innerText||'', err:(document.querySelector('[data-mhc-record-err]:not([hidden])')||{}).innerText||''};
})()""",
        True,
    )
    print("REC", rec, flush=True)
    shot("p07-c12-rec-1440")

# outside window: jump +1h then try record on next - skip
open(os.path.join(OUT, "_val2.json"), "w", encoding="utf-8").write(json.dumps({"open": st, "validate": val if st and st.get("record") else None}, ensure_ascii=False, indent=2))
print("DONE", flush=True)
click_do("reset")
ws.close()
