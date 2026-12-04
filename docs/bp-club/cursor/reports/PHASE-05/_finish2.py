# -*- coding: utf-8 -*-
"""Resume monitoring with UI button records; land precisely on each window."""
import base64, json, os, re, time, urllib.request
from websocket import create_connection

OUT = os.path.dirname(__file__)
PORT = 9533
BASE = "https://develop.medyarco.com"
CID = "11"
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
    print(k, json.dumps(v, ensure_ascii=False)[:850] if not isinstance(v, str) else v, flush=True)

def goto(url, wait=2.0):
    call("Page.enable")
    call("Page.navigate", {"url": url})
    end = time.time() + 40
    while time.time() < end:
        if ev("document.readyState") in ("interactive", "complete"):
            break
        time.sleep(0.2)
    end = time.time() + 8
    while time.time() < end:
        if ev("!!document.querySelector('details.mns-clock form')") or "wp-admin" in url:
            break
        time.sleep(0.25)
    time.sleep(wait)

def shot(name):
    data = base64.b64decode(call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"])
    open(os.path.join(OUT, f"{name}.png"), "wb").write(data)
    print("SHOT", name, len(data), flush=True)

def fa_to_int(s):
    trans = str.maketrans("۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩", "01234567890123456789")
    return s.translate(trans)

def parse_clock():
    s = fa_to_int(ev("(document.querySelector('details.mns-clock summary')||{}).innerText||''") or "")
    m = re.search(r"(\d{4})/(\d{2})/(\d{2}).*?(\d{1,2}):(\d{2})", s)
    return tuple(int(x) for x in m.groups()) if m else None

def click_do(val):
    ok = ev(
        f"""(() => {{
  const form=document.querySelector('details.mns-clock form');
  if(!form) return false;
  form.closest('details').open=true;
  const btn=form.querySelector('button[name="do"][value="{val}"]');
  if(!btn||btn.disabled) return false;
  btn.click();
  return true;
}})()"""
    )
    time.sleep(3.0)
    return ok

def course():
    goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", wait=1.8)
    return ev(
        """({
  summary:(document.querySelector('details.mns-clock summary')||{}).innerText||'',
  wait:(document.querySelector('.bp-now__title')||{}).innerText||'',
  record:!!document.querySelector('[data-mhc-record-card]'),
  title:(document.querySelector('[data-mhc-record-card] .bp-card__title')||{}).innerText||'',
  badge:(document.querySelector('.bp-badge')||{}).innerText||'',
  review:/پایش تمام شد|آماده بررسی/.test(document.body.innerText||''),
  missed:(document.body.innerText.match(/ثبت نشد/g)||[]).length,
  chart:!!document.querySelector('[data-mhc-chart-bp] svg'),
  bridge: (document.querySelector('[data-mhc-chart-bp]')||{}).innerHTML?.includes('stroke-opacity=".45"')||false
})"""
    )

def tick():
    goto(f"{BASE}/wp-admin/admin.php?page=mhc-courses", wait=2.0)
    return ev(
        """(async () => {
  const a=[...document.querySelectorAll('a')].find(x=>/mhc_tick_now|کران/.test((x.textContent||'')+(x.href||'')));
  if(!a) return {ok:false, login:!!document.querySelector('#loginform')};
  await fetch(a.href,{credentials:'same-origin',redirect:'follow'});
  return {ok:true};
})()""",
        True,
    )

def seek(target_h, target_d=None):
    """Advance/back hours until clock hour == target_h on optional day."""
    goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", wait=1.5)
    for _ in range(30):
        p = parse_clock()
        if not p:
            click_do("hour")
            goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", wait=1.2)
            continue
        y, m, d, hh, mm = p
        if target_d is not None and d < target_d:
            click_do("day")
            goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", wait=1.2)
            continue
        if target_d is not None and d > target_d and hh > target_h:
            click_do("hour_back")
            goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", wait=1.2)
            continue
        if hh < target_h:
            click_do("hour")
            goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", wait=1.2)
            continue
        if hh > target_h:
            click_do("hour_back")
            goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", wait=1.2)
            continue
        return p
    return parse_clock()

def ui_record(vals):
    return ev(
        f"""(async () => {{
  const card=document.querySelector('[data-mhc-record-card]'); if(!card) return {{ok:false,err:'no card'}};
  const vals={json.dumps(vals)};
  Object.keys(vals).forEach(k=>{{ const el=card.querySelector('[data-mhc-f="'+k+'"]'); if(el){{ el.value=vals[k]; el.dispatchEvent(new Event('input',{{bubbles:true}})); }} }});
  const st=card.querySelector('[data-mhc-chips="states"] .bp-chip'); if(st&&!st.classList.contains('is-on')) st.click();
  const sy=card.querySelector('[data-mhc-chips="symptoms"] .bp-chip[data-value="none"]'); if(sy&&!sy.classList.contains('is-on')) sy.click();
  card.querySelector('[data-mhc-record-submit]').click();
  await new Promise(r=>setTimeout(r,3500));
  return {{
    ok:true,
    err:(document.querySelector('[data-mhc-record-err]:not([hidden])')||{{}}).innerText||'',
    still:!!document.querySelector('[data-mhc-record-card]'),
    wait:(document.querySelector('.bp-now__title')||{{}}).innerText||''
  }};
}})()""",
        True,
    )

call("Runtime.enable")
call("Emulation.setDeviceMetricsOverride", {"width": 1440, "height": 900, "deviceScaleFactor": 1, "mobile": False})

st0 = course()
note("start", st0)

# Target open windows that are still waiting. From evidence many may already be missed.
# Seek next open card by walking hours + tick.
recorded = 0
for step in range(16):
    st = course()
    note(f"step_{step}", st)
    if st.get("review"):
        break
    if st.get("record"):
        # validation once
        if step == 0 or "validate" not in EVD:
            # set bad values via UI then click
            bad = ev(
                """(async () => {
  const card=document.querySelector('[data-mhc-record-card]');
  const set=(k,v)=>{ const el=card.querySelector('[data-mhc-f="'+k+'"]'); if(el) el.value=v; };
  set('r_sys','80'); set('r_dia','90'); set('l_sys','120'); set('l_dia','80'); set('pulse','70');
  const st=card.querySelector('[data-mhc-chips="states"] .bp-chip'); if(st&&!st.classList.contains('is-on')) st.click();
  const sy=card.querySelector('[data-mhc-chips="symptoms"] .bp-chip[data-value="none"]'); if(sy&&!sy.classList.contains('is-on')) sy.click();
  card.querySelector('[data-mhc-record-submit]').click();
  await new Promise(r=>setTimeout(r,3000));
  return {err:(document.querySelector('[data-mhc-record-err]:not([hidden])')||{}).innerText||'', fields:[...document.querySelectorAll('[data-mhc-err]')].map(e=>({k:e.getAttribute('data-mhc-err'),t:e.innerText})).filter(x=>x.t)};
})()""",
                True,
            )
            note("validate", bad)
            shot("p07-validate-ui-1440")
            time.sleep(1.5)
        note(f"rec_{step}", ui_record({"r_sys": str(140 + step), "r_dia": "90", "l_sys": str(138 + step), "l_dia": "88", "pulse": str(75 + step)}))
        recorded += 1
        time.sleep(2)
        continue
    # advance 1h and tick to find next window
    goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", wait=1.2)
    click_do("hour")
    note(f"tick_{step}", tick())
    time.sleep(0.8)

st = course()
note("after_loop", st)
shot("p07-mid-1440")

# If still monitoring, jump past remaining by +hours until review
for i in range(20):
    st = course()
    if st.get("review"):
        break
    goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", wait=1.0)
    click_do("hour")
    tick()
note("final", course())
shot("p07-final2-1440")
if EVD.get("final", {}).get("bridge") or EVD.get("final", {}).get("missed", 0) > 0:
    shot("p07-chart-bridge-1440")

call("Emulation.setDeviceMetricsOverride", {"width": 375, "height": 812, "deviceScaleFactor": 1, "mobile": True})
time.sleep(0.5)
shot("p07-final2-375")

open(os.path.join(OUT, "_finish2.json"), "w", encoding="utf-8").write(json.dumps(EVD, ensure_ascii=False, indent=2))
print("DONE recorded_attempts", recorded, flush=True)
ws.close()
