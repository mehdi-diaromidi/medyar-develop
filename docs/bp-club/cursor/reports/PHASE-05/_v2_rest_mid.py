# -*- coding: utf-8 -*-
"""Phase-05 v2 supplement: REST reject JSON via rest_do_request + mid P-07 full shot + P-05 readonly confirm."""
import base64, json, os, re, time, urllib.request
from websocket import create_connection

OUT = os.path.dirname(__file__)
PORT = 9533
BASE = "https://develop.medyarco.com"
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
    params = {"expression": expr, "returnByValue": True}
    if ap:
        params["awaitPromise"] = True
    res = call("Runtime.evaluate", params)
    if res.get("exceptionDetails"):
        return None
    r = res.get("result") or {}
    if r.get("subtype") == "error":
        return None
    return r.get("value")

def note(k, v):
    EVD[k] = v
    print(k, json.dumps(v, ensure_ascii=False)[:900], flush=True)

def wait_body(t=15):
    end = time.time() + t
    while time.time() < end:
        if ev("!!(document&&document.body)"):
            return True
        time.sleep(0.2)
    return False

def goto(url, wait=0.8):
    call("Page.enable")
    call("Page.navigate", {"url": url})
    time.sleep(wait)
    wait_body(18)

def shot_full(name, width, height, mobile=False):
    call("Emulation.setDeviceMetricsOverride", {"width": width, "height": height, "deviceScaleFactor": 1, "mobile": mobile})
    time.sleep(0.35)
    data = base64.b64decode(call("Page.captureScreenshot", {"format": "png", "fromSurface": True, "captureBeyondViewport": True})["data"])
    open(os.path.join(OUT, f"{name}.png"), "wb").write(data)
    print("SHOT", name, len(data), flush=True)

def course(cid):
    return f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid}"

call("Runtime.enable")

# REST rejects (server-side rest_do_request — browser fetch hits edge WAF HTML)
goto(f"{BASE}/mhc-p5-v2-seed.php?rest_probe=1&t={int(time.time())}", 2.0)
raw = ev("document.body?document.body.innerText:''") or ""
try:
    rest = json.loads(raw)
except Exception as e:
    rest = {"parse_err": str(e), "raw": raw[:800]}
note("rest_probe", rest)
open(os.path.join(OUT, "_v2_rest_probe.json"), "w", encoding="utf-8").write(json.dumps(rest, ensure_ascii=False, indent=2))

# Mid P-07 with open card + mix
goto(f"{BASE}/mhc-p5-v2-seed.php?mid=1&t={int(time.time())}", 2.0)
mid = ev("document.body?document.body.innerText:''") or ""
note("mid_seed", mid)
goto(course("12"), 1.2)
# tick to ensure open
goto(f"{BASE}/wp-admin/admin.php?page=mhc-courses", 1.0)
href = ev("""(() => { const a=[...document.querySelectorAll('a')].find(x=>/mhc_tick_now/.test(x.href||'')); return a?a.href:''; })()""") or ""
if href:
    ev("""(async () => { await fetch(%s,{credentials:'same-origin',redirect:'follow'}); return true; })()""" % json.dumps(href), True)
goto(course("12"), 1.0)
st = ev("""(() => {
  const body=document.body?(document.body.innerText||''):'';
  let reads=null;
  try{reads=JSON.parse(document.querySelector('[data-mhc-monitor]')?.getAttribute('data-mhc-chart')||'{}').reads||null;}catch(e){}
  return {
    record:!!document.querySelector('[data-mhc-record-card]'),
    title:(document.querySelector('[data-mhc-record-card] .bp-card__title')||{}).innerText||'',
    missed: reads?reads.filter(r=>r&&r.status==='missed').length:0,
    recorded: reads?reads.filter(r=>r&&r.status==='recorded').length:0,
    chart:!!document.querySelector('[data-mhc-chart-bp] svg'),
    nowLabel:(document.querySelector('.bp-track__now-label')||{}).innerText||'',
    errOutside:!!document.querySelector('.mns-field-block > .mns-na__err'),
    fieldIco: document.querySelectorAll('.mhc-field-ico').length,
    openTxt: /الان باز است|ثبت نشده|ساعت/.test(body)
  };
})()""") or {}
note("mid_state", st)
shot_full("v2-P-07-full-1440", 1440, 900)
shot_full("v2-P-07-full-375", 375, 812, True)

# P-05 readonly confirm
goto(course("14"), 1.3)
p05 = ev("""(() => {
  const root=document.querySelector('[data-mhc-intake]');
  return {
    present:!!root,
    readonly: root?root.getAttribute('data-mhc-readonly'):'',
    sticky:(document.querySelector('.bp-sticky .bp-small')||{}).innerText||'',
    disabled: document.querySelectorAll('[data-mhc-intake] input:disabled,[data-mhc-intake] select:disabled,[data-mhc-intake] textarea:disabled').length
  };
})()""") or {}
note("p05_readonly", p05)
shot_full("v2-P-05-readonly-1440", 1440, 900)
shot_full("v2-P-05-readonly-375", 375, 812, True)

# reset clock
goto(course("12"), 1.0)
ev("""(() => { const f=document.querySelector('details.mns-clock form'); if(!f) return; f.closest('details').open=true; const b=f.querySelector('button[value=reset]'); if(b) b.click(); })()""")
time.sleep(1.5)

open(os.path.join(OUT, "_v2_rest_mid.json"), "w", encoding="utf-8").write(json.dumps(EVD, ensure_ascii=False, indent=2))
print("DONE", flush=True)
ws.close()
