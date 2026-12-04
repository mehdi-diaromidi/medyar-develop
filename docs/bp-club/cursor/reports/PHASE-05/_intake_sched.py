# -*- coding: utf-8 -*-
import base64, json, os, time, urllib.request
from websocket import create_connection

OUT = os.path.dirname(__file__)
PORT = 9533
BASE = "https://develop.medyarco.com"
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

def viewport(w, h):
    mobile = w <= 500
    if not mobile:
        try:
            call("Emulation.clearDeviceMetricsOverride")
        except Exception:
            pass
    call("Emulation.setDeviceMetricsOverride", {"width": w, "height": h, "deviceScaleFactor": 1, "mobile": mobile})

call("Runtime.enable")
viewport(1440, 900)

# Reset clock
goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=dashboard")
ev("""(() => { const f=document.querySelector('details.mns-clock form'); if(!f) return false; f.closest('details').open=true; const b=f.querySelector('button[value=reset]'); if(b) b.click(); return !!b; })()""")
time.sleep(2.5)

# Run seed as admin (same browser has admin cookies)
goto(f"{BASE}/mhc-p5-seed.php")
note("seed", ev("document.body.innerText"))
seed_txt = EVD.get("seed") or ""
import re
m = re.search(r"course=(\d+)", seed_txt)
cid = m.group(1) if m else ""
note("cid", cid)

goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid}")
st = ev("""({
  title:(document.querySelector('.arp-refs__title-text')||{}).innerText||'',
  intake:!!document.querySelector('[data-mhc-intake]'),
  secs:document.querySelectorAll('.bp-sec').length,
  track:(document.querySelector('.bp-track__step.is-now .bp-track__label')||{}).innerText||'',
  fatal:/critical error/i.test(document.body.innerText||''),
  text:(document.body.innerText||'').slice(0,350)
})""")
note("intake_page", st)
shot("p05-intake-1440")
viewport(375, 812)
time.sleep(0.4)
shot("p05-intake-375")
viewport(1440, 900)

# Submit intake
note(
    "intake_submit",
    ev(
        """(async () => {
  const form=document.querySelector('[data-mhc-intake]'); if(!form) return {ok:false};
  const set=(sel,v)=>{ const el=form.querySelector(sel); if(el){ el.value=v; el.dispatchEvent(new Event('input',{bubbles:true})); }};
  set('[data-mhc-height]','175'); set('[data-mhc-weight]','86');
  const yes=form.querySelector('input[name=hx_diagnosed][value="1"]'); if(yes) yes.checked=true;
  const since=form.querySelector('[name=hx_since]'); if(since) since.value='3-5';
  const onMed=form.querySelector('input[name=hx_on_meds][value="1"]'); if(onMed) onMed.checked=true;
  const hosp=form.querySelector('input[name=hx_hospitalized][value="0"]'); if(hosp) hosp.checked=true;
  const chip=(wrap,val)=>{ const b=[...wrap.querySelectorAll('.bp-chip')].find(x=>x.getAttribute('data-value')===val); if(b && !b.classList.contains('is-on')) b.click(); };
  const cond=form.querySelector('[data-mhc-chips="conditions"]'); if(cond){ chip(cond,'diabetes'); chip(cond,'lipid'); }
  const sym=form.querySelector('[data-mhc-chips="symptoms"]'); if(sym){ chip(sym,'headache'); }
  const names=form.querySelectorAll('[name="med_name[]"]');
  if(names[0]){ names[0].value='لوزارتان'; form.querySelectorAll('[name="med_dose[]"]')[0].value='50'; form.querySelectorAll('[name="med_freq[]"]')[0].value='روزی ۱ بار'; form.querySelectorAll('[name="med_when[]"]')[0].value='صبح'; }
  form.querySelector('[data-mhc-intake-submit]').click();
  await new Promise(r=>setTimeout(r,3500));
  return {url:location.href, schedule:!!document.querySelector('[data-mhc-schedule]'), err:(document.querySelector('[data-mhc-intake-err]:not([hidden])')||{}).innerText||'', badge:(document.querySelector('.bp-badge')||{}).innerText||''};
})()""",
        True,
    ),
)

goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid}")
st2 = ev("""({schedule:!!document.querySelector('[data-mhc-schedule]'), preview:(document.querySelector('[data-mhc-schedule-preview]')||{}).innerText?.slice(0,250)||'', badge:(document.querySelector('.bp-badge')||{}).innerText||'', track:(document.querySelector('.bp-track__step.is-now .bp-track__label')||{}).innerText||''})""")
note("schedule_page", st2)
shot("p06-schedule-1440")
viewport(375, 812)
time.sleep(0.4)
shot("p06-schedule-375")
viewport(1440, 900)

note(
    "schedule_submit",
    ev(
        """(async () => {
  const root=document.querySelector('[data-mhc-schedule]'); if(!root) return {ok:false};
  const days=[...root.querySelectorAll('[data-mhc-day-chips] .bp-chip')].filter(b=>!b.disabled);
  if(days.length>1) days[1].click(); else if(days[0]) days[0].click();
  const hours=[...root.querySelectorAll('[data-mhc-hour-chips] .bp-chip')];
  const eight=hours.find(h=>(h.getAttribute('data-hour')||'')==='08:00') || hours[Math.min(4,hours.length-1)];
  if(eight) eight.click();
  await new Promise(r=>setTimeout(r,1200));
  root.querySelector('[data-mhc-schedule-submit]').click();
  await new Promise(r=>setTimeout(r,3500));
  return {url:location.href, monitor:!!document.querySelector('[data-mhc-monitor]'), err:(document.querySelector('[data-mhc-schedule-err]:not([hidden])')||{}).innerText||'', badge:(document.querySelector('.bp-badge')||{}).innerText||'', wait:(document.querySelector('.bp-now__title')||{}).innerText||''};
})()""",
        True,
    ),
)
goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid}")
note("after_sched", ev("""({monitor:!!document.querySelector('[data-mhc-monitor]'), chart:!!document.querySelector('[data-mhc-chart-bp] svg'), wait:(document.querySelector('.bp-now__title')||{}).innerText||'', slots:(document.querySelector('[data-mhc-slots-table]')||{}).innerText?.slice(0,300)||''})"""))
shot("p07-fresh-waiting-1440")
viewport(375, 812)
time.sleep(0.3)
shot("p07-fresh-waiting-375")

open(os.path.join(OUT, "_intake_sched.json"), "w", encoding="utf-8").write(json.dumps(EVD, ensure_ascii=False, indent=2))
print("DONE", flush=True)
ws.close()
