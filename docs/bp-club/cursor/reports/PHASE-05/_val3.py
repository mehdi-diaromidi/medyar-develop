# -*- coding: utf-8 -*-
import base64, json, os, time, urllib.request
from websocket import create_connection

OUT = os.path.dirname(__file__)
PORT = 9533
BASE = "https://develop.medyarco.com"
CID = "12"
page = [t for t in json.loads(urllib.request.urlopen(f"http://127.0.0.1:{PORT}/json/list").read()) if t.get("type") == "page" and "develop" in t.get("url", "")][0]
ws = create_connection(page["webSocketDebuggerUrl"], timeout=90)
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

def goto(url, wait=2.0):
    call("Page.enable")
    call("Page.navigate", {"url": url})
    time.sleep(wait)

def shot(name):
    data = base64.b64decode(call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"])
    open(os.path.join(OUT, f"{name}.png"), "wb").write(data)
    print("SHOT", name, len(data), flush=True)

call("Runtime.enable")
call("Emulation.setDeviceMetricsOverride", {"width": 1440, "height": 900, "deviceScaleFactor": 1, "mobile": False})
# bust cache
goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}&_={int(time.time())}", 2.5)
st = ev("""({record:!!document.querySelector('[data-mhc-record-card]'), title:(document.querySelector('[data-mhc-record-card] .bp-card__title')||{}).innerText||'', summary:(document.querySelector('details.mns-clock summary')||{}).innerText||'', js: typeof window.MhcChart})""")
print("ST", st, flush=True)

if st and st.get("record"):
    val = ev(
        """(async () => {
  const card=document.querySelector('[data-mhc-record-card]');
  const set=(k,v)=>{ const el=card.querySelector('[data-mhc-f="'+k+'"]'); if(el) el.value=v; };
  set('r_sys','80'); set('r_dia','90'); set('l_sys','120'); set('l_dia','80'); set('pulse','70');
  const stc=card.querySelector('[data-mhc-chips="states"] .bp-chip'); if(stc&&!stc.classList.contains('is-on')) stc.click();
  const sy=card.querySelector('[data-mhc-chips="symptoms"] .bp-chip[data-value="none"]'); if(sy&&!sy.classList.contains('is-on')) sy.click();
  card.querySelector('[data-mhc-record-submit]').click();
  await new Promise(r=>setTimeout(r,1200));
  return {
    err:(document.querySelector('[data-mhc-record-err]:not([hidden])')||{}).innerText||'',
    fields:[...document.querySelectorAll('[data-mhc-err]')].map(e=>({k:e.getAttribute('data-mhc-err'),t:e.innerText})).filter(x=>x.t),
    still:!!document.querySelector('[data-mhc-record-card]')
  };
})()""",
        True,
    )
    print("VALIDATE", val, flush=True)
    shot("p07-validate-client-1440")
    rec = ev(
        """(async () => {
  const card=document.querySelector('[data-mhc-record-card]');
  const set=(k,v)=>{ const el=card.querySelector('[data-mhc-f="'+k+'"]'); if(el) el.value=v; };
  set('r_sys','148'); set('r_dia','94'); set('l_sys','144'); set('l_dia','92'); set('pulse','78');
  [...card.querySelectorAll('[data-mhc-err]')].forEach(e=>e.textContent='');
  const stc=card.querySelector('[data-mhc-chips="states"] .bp-chip'); if(stc&&!stc.classList.contains('is-on')) stc.click();
  const sy=card.querySelector('[data-mhc-chips="symptoms"] .bp-chip[data-value="none"]'); if(sy&&!sy.classList.contains('is-on')) sy.click();
  card.querySelector('[data-mhc-record-submit]').click();
  await new Promise(r=>setTimeout(r,4500));
  return {still:!!document.querySelector('[data-mhc-record-card]'), wait:(document.querySelector('.bp-now__title')||{}).innerText||'', err:(document.querySelector('[data-mhc-record-err]:not([hidden])')||{}).innerText||''};
})()""",
        True,
    )
    print("REC", rec, flush=True)
    shot("p07-rec-ok-1440")
else:
    print("NO_CARD", flush=True)
    shot("p07-no-card-1440")

open(os.path.join(OUT, "_val3.json"), "w", encoding="utf-8").write(json.dumps({"st": st}, ensure_ascii=False))
print("DONE", flush=True)
ws.close()
