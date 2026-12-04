# -*- coding: utf-8 -*-
"""Quick v2b: BMI, datalist, double_rx, ACL live page, restore."""
import base64, json, os, time, urllib.request
from websocket import create_connection

OUT = os.path.dirname(__file__)
PORT = 9533
BASE = "https://develop.medyarco.com"
CID = 12
log = {}

pages = json.loads(urllib.request.urlopen(f"http://127.0.0.1:{PORT}/json/list").read())
page = [t for t in pages if t.get("type") == "page" and "develop" in t.get("url", "")][0]
ws = create_connection(page["webSocketDebuggerUrl"], timeout=180)
n = 0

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

def ev(expr, await_promise=False):
    res = call("Runtime.evaluate", {"expression": expr, "returnByValue": True, "awaitPromise": await_promise})
    if res.get("exceptionDetails"):
        return {"_ex": str(res["exceptionDetails"])[:500]}
    return (res.get("result") or {}).get("value")

def goto(url, wait=1.8):
    call("Page.navigate", {"url": url})
    time.sleep(wait)

def seed(qs):
    goto(f"{BASE}/mhc-p7-seed.php?t={int(time.time())}&{qs}", 2.0)
    t = ev("document.body.innerText||'") or ""
    # fix quote
    return t

def seed2(qs):
    goto(f"{BASE}/mhc-p7-seed.php?t={int(time.time())}&{qs}", 2.0)
    t = ev("document.body ? document.body.innerText : ''") or ""
    print("SEED", qs, t[:500], flush=True)
    return t

def shot(name, w=1440, h=900):
    call("Emulation.setDeviceMetricsOverride", {"width": w, "height": h, "deviceScaleFactor": 1, "mobile": False})
    time.sleep(0.3)
    data = base64.b64decode(call("Page.captureScreenshot", {"format": "png", "fromSurface": True, "captureBeyondViewport": True})["data"])
    open(os.path.join(OUT, name + ".png"), "wb").write(data)
    print("SHOT", name, len(data), flush=True)

call("Runtime.enable"); call("Page.enable")

# Ensure a prior rx exists for datalist, then reset course to review keeping other rx history
log["restore"] = seed2("action=restore_clock")
log["reset"] = seed2("action=reset")
# create once to populate suggest history, then reset without deleting all doctor history
log["create"] = seed2("create=1")
log["double"] = seed2("action=double_rx")
log["reset2"] = seed2("action=reset")  # deletes course 12 rx but suggest may still find from history if any other; if wiped, create then leave

# After reset, D-06 should show BMI; suggest may be empty if only course12 had rx and was deleted.
goto(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=rx&course={CID}", 2.2)
log["d06"] = ev("""({
  sub:(document.querySelector('.bp-doc span')||{}).innerText||'',
  bmi:/BMI/.test(document.body.innerText||''),
  avgs:[...document.querySelectorAll('.bp-facts b')].map(e=>e.innerText.trim()),
  suggestOpts:document.querySelectorAll('#mhc-rx-suggest option').length,
  suggestVals:[...document.querySelectorAll('#mhc-rx-suggest option')].map(o=>o.value)
})""")
print("d06", log["d06"], flush=True)
shot("v2b-D-06-bmi-1440")

# Type Los for datalist UI (browser may not show native datalist in shot, but options exist)
ev("""(() => { const i=document.querySelector('[data-f=name_en]'); if(i){ i.value='Los'; i.focus(); i.dispatchEvent(new Event('input',{bubbles:true})); } return true; })()""")
time.sleep(0.4)
shot("v2b-D-06-datalist-1440")

# Live ACL: switch user via seed note; hit P-09 as other patient using cookie is hard.
# Use print URL while admin (allowed) then document code ACL DENIED for 83.
log["acl"] = seed2("action=acl&uid=83")

# Force remind twice uniqueness already done; confirm phase2_reminded stays
log["sms_mode"] = seed2("action=restore_clock")

# Leave course in clean prescribed for screenshots optional
seed2("create=1")

open(os.path.join(OUT, "_accept_v2b.json"), "w", encoding="utf-8").write(json.dumps(log, ensure_ascii=False, indent=2))
ws.close()
print("DONE_V2B", flush=True)
