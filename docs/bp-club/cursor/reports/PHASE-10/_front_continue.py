# -*- coding: utf-8 -*-
"""Continue Phase-10 evidence with current front-end session (admin WAF-blocked)."""
from __future__ import annotations

import base64
import json
import os
import time
import urllib.request
from websocket import create_connection

OUT = r"c:\Projects\medyar-develop\docs\bp-club\cursor\reports\PHASE-10"
BASE = "https://develop.medyarco.com"
os.makedirs(OUT, exist_ok=True)
pages = json.loads(urllib.request.urlopen("http://127.0.0.1:9533/json/list").read())
page = next(t for t in pages if t.get("type") == "page" and "develop" in (t.get("url") or ""))
ws = create_connection(page["webSocketDebuggerUrl"], timeout=180)
n = 0
LOG = {"checks": {}, "shots": [], "sec": []}


def call(m, p=None):
    global n
    n += 1
    ws.send(json.dumps({"id": n, "method": m, "params": p or {}}))
    while True:
        d = json.loads(ws.recv())
        if d.get("id") == n:
            if "error" in d:
                raise RuntimeError(d["error"])
            return d.get("result") or {}


def ev(e, ap=False):
    r = call("Runtime.evaluate", {"expression": e, "returnByValue": True, "awaitPromise": ap})
    if r.get("exceptionDetails"):
        return {"_ex": str(r["exceptionDetails"])[:500]}
    return (r.get("result") or {}).get("value")


def nav(url, wait=2.0):
    call("Page.navigate", {"url": url})
    for _ in range(35):
        time.sleep(0.25)
        if ev("document.readyState") in ("interactive", "complete"):
            break
    time.sleep(wait)


def note(k, v):
    LOG["checks"][k] = v
    print(k, json.dumps(v, ensure_ascii=False)[:800] if not isinstance(v, str) else str(v)[:800], flush=True)


def shot(name, w=1440, h=1000, full=True):
    call("Emulation.setDeviceMetricsOverride", {"width": w, "height": h, "deviceScaleFactor": 1, "mobile": w <= 500})
    time.sleep(0.3)
    params = {"format": "png", "fromSurface": True}
    if full:
        params["captureBeyondViewport"] = True
    data = base64.b64decode(call("Page.captureScreenshot", params)["data"])
    open(os.path.join(OUT, name if name.endswith(".png") else name + ".png"), "wb").write(data)
    LOG["shots"].append(name if name.endswith(".png") else name + ".png")
    print("SHOT", name, flush=True)


call("Runtime.enable")
call("Page.enable")

nav(f"{BASE}/bp-club/", 2)
note("who", ev("({url:location.href, text:(document.body.innerText||'').slice(0,300), phone:(document.querySelector('.mns-account__phone, .mns-side__phone')||{}).innerText||''})"))
shot("front-P-01-current-1440")

# Enter as patient if button exists
href = ev("""(document.querySelector('a[href*="mhc_panel=patient"], a[href*="patient"]')||{}).href||''""")
note("patient_href", href)
if href:
    nav(href, 2)
shot("front-patient-home-1440")
shot("front-patient-home-375", 375, 812)

nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=courses", 2)
note("courses", ev("({url:location.href, text:(document.body.innerText||'').slice(0,450)})"))
shot("front-P-10-1440")

nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=dashboard", 2)
shot("front-P-12-1440")

# open current course if any
course = ev("""(document.querySelector('a[href*="course="]')||{}).href||''""")
note("course_link", course)
if course:
    nav(course, 2)
    note("course_state", ev("({url:location.href, badge:(document.querySelector('.bp-badge')||{}).innerText||'', title:(document.querySelector('.bp-now__title, .mns-page-header__title-text')||{}).innerText||'', text:(document.body.innerText||'').slice(0,400)})"))
    shot("front-course-1440")
    shot("front-course-375", 375, 812)

# doctor panel attempt
nav(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard", 2)
note("doctor_panel", ev("({url:location.href, text:(document.body.innerText||'').slice(0,350)})"))
shot("front-doctor-attempt-1440")

# REST guest + authed
guest = ev("""(async () => { const r=await fetch('/wp-json/mhc/v1/courses/44/slots',{credentials:'omit'}); return {status:r.status, t:(await r.text()).slice(0,120)}; })()""", True)
note("sec_guest", guest)
LOG["sec"].append(guest)
authed = ev("""(async () => {
  const nonce=(window.mhcClub&&mhcClub.restNonce)||'';
  const r=await fetch('/wp-json/mhc/v1/courses/44/slots',{credentials:'same-origin',headers:{'X-WP-Nonce':nonce}});
  const t=await r.text(); let j=null; try{j=JSON.parse(t)}catch(e){}
  return {status:r.status, body:j||t.slice(0,200), nonce:!!nonce};
})()""", True)
note("sec_authed_44", authed)
LOG["sec"].append(authed)

# a11y on current course/signup
nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=signup", 1.8)
note("a11y_p03", ev("({focusables:[...document.querySelectorAll('a,button,input,select,textarea,[tabindex]')].filter(el=>el.offsetParent!==null).length, labels:document.querySelectorAll('label').length, ariaLive:!!document.querySelector('[aria-live], [role=alert]')})"))
shot("front-P-03-1440")

# public pages still ok
nav(f"{BASE}/blood-pressure-club/", 2)
shot("front-L-01-1440")
nav(f"{BASE}/", 1.5)
shot("front-home-1440", 1440, 900, full=False)

# version via public asset querystring
ver = ev("""(() => {
  const s=[...document.querySelectorAll('script[src*="medyar-health-clubs"], link[href*="medyar-health-clubs"]')].map(el=>el.src||el.href);
  return s.slice(0,5);
})()""")
note("asset_urls", ver)

open(os.path.join(OUT, "_front_continue.json"), "w", encoding="utf-8").write(json.dumps(LOG, ensure_ascii=False, indent=2))
print("DONE_FRONT", len(LOG["shots"]), flush=True)
ws.close()
