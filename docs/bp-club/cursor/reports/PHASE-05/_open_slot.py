# -*- coding: utf-8 -*-
import base64, json, os, re, time, urllib.request
from websocket import create_connection

OUT = os.path.dirname(__file__)
PORT = 9533
BASE = "https://develop.medyarco.com"
CID = "11"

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

def goto(url, wait=2.5):
    call("Page.enable")
    call("Page.navigate", {"url": url})
    end = time.time() + 40
    while time.time() < end:
        if ev("document.readyState") in ("interactive", "complete"):
            break
        time.sleep(0.2)
    # wait for clock widget (admin/demo)
    end = time.time() + 12
    while time.time() < end:
        if ev("!!document.querySelector('details.mns-clock form')"):
            break
        time.sleep(0.3)
    time.sleep(wait)

def summary():
    return ev("(document.querySelector('details.mns-clock summary')||{}).innerText||''") or ""

def parse_clock(s):
    # ۱۴۰۵/۰۹/۱۳ ساعت ۰۳:۰۳
    s = s.replace("۸", "8").replace("۰", "0").replace("۱", "1").replace("۲", "2").replace("۳", "3").replace("۴", "4").replace("۵", "5").replace("۶", "6").replace("۷", "7").replace("۹", "9")
    m = re.search(r"(\d{4})/(\d{2})/(\d{2}).*?(\d{1,2}):(\d{2})", s)
    if not m:
        return None
    return tuple(int(x) for x in m.groups())

def click_do(val):
    ok = ev(
        f"""(() => {{
  const form=document.querySelector('details.mns-clock form');
  if(!form) return false;
  form.closest('details').open=true;
  const btn=form.querySelector('button[name="do"][value="{val}"]');
  if(!btn || btn.disabled) return false;
  btn.click();
  return true;
}})()"""
    )
    time.sleep(3.0)
    return ok

def shot(name):
    data = base64.b64decode(call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"])
    open(os.path.join(OUT, f"{name}.png"), "wb").write(data)
    print("SHOT", name, len(data), flush=True)

def tick():
    goto(f"{BASE}/wp-admin/admin.php?page=mhc-courses", wait=2)
    ev(
        """(async () => {
  const a=[...document.querySelectorAll('a')].find(x=>/mhc_tick_now|کران/.test((x.textContent||'')+(x.href||'')));
  if(a) await fetch(a.href,{credentials:'same-origin',redirect:'follow'});
  return true;
})()""",
        True,
    )

def course_state():
    goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", wait=2)
    return ev(
        """({
  summary:(document.querySelector('details.mns-clock summary')||{}).innerText||'',
  wait:(document.querySelector('.bp-now__title')||{}).innerText||'',
  record:!!document.querySelector('[data-mhc-record-card]'),
  title:(document.querySelector('[data-mhc-record-card] .bp-card__title')||{}).innerText||'',
  badge:(document.querySelector('.bp-badge')||{}).innerText||'',
  review:/پایش تمام شد|آماده بررسی/.test(document.body.innerText||''),
  missed:(document.body.innerText.match(/ثبت نشد/g)||[]).length,
  chart:!!document.querySelector('[data-mhc-chart-bp] svg')
})"""
    )

call("Runtime.enable")
goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}")
print("START", summary(), flush=True)
click_do("reset")
goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}")
print("RESET", summary(), flush=True)

# Advance days until date >= 1405/09/14
for i in range(5):
    p = parse_clock(summary())
    print("DAY_LOOP", i, summary(), p, flush=True)
    if p and (p[0], p[1], p[2]) >= (1405, 9, 14):
        break
    click_do("day")
    goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}")

# Adjust hour to 8
for i in range(20):
    p = parse_clock(summary())
    print("HOUR_LOOP", i, summary(), p, flush=True)
    if not p:
        click_do("hour")
        goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}")
        continue
    y, m, d, hh, mm = p
    if (y, m, d) > (1405, 9, 14):
        # too far — go back hours into previous day window somehow; prefer hour_back into 14th 8
        click_do("hour_back")
        goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}")
        continue
    if (y, m, d) < (1405, 9, 14):
        click_do("day")
        goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}")
        continue
    # on 09/14
    if hh < 8:
        click_do("hour")
        goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}")
        continue
    if hh > 8:
        click_do("hour_back")
        goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}")
        continue
    # hh == 8
    break

tick()
st = course_state()
print("OPEN", json.dumps(st, ensure_ascii=False), flush=True)
shot("p07-slot-open-1440")

# If open, validate + record one
if st and st.get("record"):
    val = ev(
        """(async () => {
  const card=document.querySelector('[data-mhc-record-card]');
  const set=(k,v)=>{ const el=card.querySelector('[data-mhc-f="'+k+'"]'); if(el) el.value=v; };
  set('r_sys','80'); set('r_dia','90'); set('l_sys','120'); set('l_dia','80'); set('pulse','70');
  const stc=card.querySelector('[data-mhc-chips="states"] .bp-chip'); if(stc&&!stc.classList.contains('is-on')) stc.click();
  const sy=card.querySelector('[data-mhc-chips="symptoms"] .bp-chip[data-value="none"]'); if(sy&&!sy.classList.contains('is-on')) sy.click();
  card.querySelector('[data-mhc-record-submit]').click();
  await new Promise(r=>setTimeout(r,1800));
  return {err:(document.querySelector('[data-mhc-record-err]:not([hidden])')||{}).innerText||'', fields:[...document.querySelectorAll('[data-mhc-err]')].map(e=>e.innerText).filter(Boolean)};
})()""",
        True,
    )
    print("VALIDATE", val, flush=True)
    shot("p07-validate-1440")
    rec = ev(
        """(async () => {
  const card=document.querySelector('[data-mhc-record-card]'); if(!card) return {ok:false};
  const set=(k,v)=>{ const el=card.querySelector('[data-mhc-f="'+k+'"]'); if(el) el.value=v; };
  set('r_sys','148'); set('r_dia','94'); set('l_sys','144'); set('l_dia','92'); set('pulse','78');
  const stc=card.querySelector('[data-mhc-chips="states"] .bp-chip'); if(stc&&!stc.classList.contains('is-on')) stc.click();
  const sy=card.querySelector('[data-mhc-chips="symptoms"] .bp-chip[data-value="none"]'); if(sy&&!sy.classList.contains('is-on')) sy.click();
  card.querySelector('[data-mhc-record-submit]').click();
  await new Promise(r=>setTimeout(r,2500));
  return {ok:true, still:!!document.querySelector('[data-mhc-record-card]'), url:location.href};
})()""",
        True,
    )
    print("RECORD", rec, flush=True)
    st2 = course_state()
    print("AFTER_REC", json.dumps(st2, ensure_ascii=False), flush=True)
    shot("p07-after-record-1440")

# Jump +4h for next slot
click_do("hour")
click_do("hour")
click_do("hour")
click_do("hour")
tick()
st3 = course_state()
print("SLOT2", json.dumps(st3, ensure_ascii=False), flush=True)
shot("p07-slot2-1440")

open(os.path.join(OUT, "_open_slot.json"), "w", encoding="utf-8").write(
    json.dumps({"open": st, "validate": val if st and st.get("record") else None}, ensure_ascii=False, indent=2)
)
print("DONE", flush=True)
ws.close()
