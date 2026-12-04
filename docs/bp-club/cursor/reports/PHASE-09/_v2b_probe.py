# -*- coding: utf-8 -*-
import base64, json, time, urllib.request
from websocket import create_connection

OUT = r"c:\Projects\medyar-develop\docs\bp-club\cursor\reports\PHASE-09"
pages = json.loads(urllib.request.urlopen("http://127.0.0.1:9533/json/list").read())
for t in pages:
    if t.get("type") == "page":
        print("TAB", t.get("id"), t.get("title"), t.get("url"))

# Prefer the page that is already on develop wp-admin
cands = [t for t in pages if t.get("type") == "page" and "develop.medyarco.com" in t.get("url", "")]
page = cands[-1] if cands else next(t for t in pages if t.get("type") == "page")
print("USING", page.get("url"))
ws = create_connection(page["webSocketDebuggerUrl"], timeout=120)
n = 0

def call(m, p=None):
    global n
    n += 1
    ws.send(json.dumps({"id": n, "method": m, "params": p or {}}))
    while True:
        d = json.loads(ws.recv())
        if d.get("id") == n:
            return d.get("result") or {}

def ev(e, ap=False):
    return (call("Runtime.evaluate", {"expression": e, "returnByValue": True, "awaitPromise": ap}).get("result") or {}).get("value")

call("Page.enable")
call("Runtime.enable")

def nav(url, wait=4.0):
    call("Page.navigate", {"url": url})
    # wait for load
    for _ in range(20):
        time.sleep(0.4)
        ready = ev("document.readyState")
        if ready == "complete":
            break
    time.sleep(wait)

nav("https://develop.medyarco.com/wp-admin/admin.php?page=mhc-clubs", 3)
print("url", ev("location.href"))
print("title", ev("document.title"))
print("ready", ev("document.readyState"))
print("len", ev("document.body ? document.body.innerText.length : -1"))
print("h1", ev("document.querySelector('h1')?.innerText||''"))
print("kpi", ev("document.querySelectorAll('.mhc-kpi a').length"))
print("menu_mhc", ev("[...document.querySelectorAll('#adminmenu a')].filter(a=>/باشگاه|mhc|فشار/.test(a.textContent+a.href)).map(a=>({t:a.textContent.trim().slice(0,40),h:a.href})).slice(0,10)"))
print("body_snip", (ev("(document.body&&document.body.innerText||'').replace(/\\s+/g,' ').slice(0,500)") or "")[:500])

# clear MNS notice
cleared = ev("""(() => { const b=[...document.querySelectorAll('button,a,input')].find(x=>/پاک کردن/.test(x.textContent||x.value||'')); if(b){b.click(); return true;} return false; })()""")
print("cleared", cleared)
time.sleep(1.5)
print("h1b", ev("document.querySelector('h1')?.innerText||''"))
print("kpi2", ev("[...document.querySelectorAll('.mhc-kpi a')].map(a=>a.innerText.replace(/\\s+/g,' '))"))

call("Emulation.setDeviceMetricsOverride", {"width": 1280, "height": 900, "deviceScaleFactor": 1, "mobile": False})
time.sleep(0.3)
r = call("Page.captureScreenshot", {"format": "png", "fromSurface": True})
open(OUT + "/_probe_dash.png", "wb").write(base64.b64decode(r["data"]))
print("shot", len(r.get("data","")))

nav("https://develop.medyarco.com/wp-admin/admin.php?page=mhc-courses", 3)
print("courses_url", ev("location.href"))
print("courses_h1", ev("document.querySelector('h1,.wp-heading-inline')?.innerText||''"))
print("rows", ev("document.querySelectorAll('.wp-list-table tbody tr').length"))
print("row0", ev("document.querySelector('.wp-list-table tbody tr')?.innerText?.replace(/\\s+/g,' ')?.slice(0,200)||'NONE'"))
print("views", ev("[...document.querySelectorAll('.subsubsub a')].map(a=>a.innerText.replace(/\\s+/g,' ')).slice(0,6)"))
print("csv", ev("(document.querySelector('a.page-title-action, a[href*=\"mhc_courses_csv\"]')||{}).href||''"))
print("tick", ev("!![...document.querySelectorAll('a')].find(a=>/mhc_tick|اجرای فوری کران/.test(a.textContent+a.href))"))
print("seed", ev("!!document.querySelector('a[href*=\"mhc_p9_seed_kpi\"]')"))

r = call("Page.captureScreenshot", {"format": "png", "fromSurface": True})
open(OUT + "/_probe_courses.png", "wb").write(base64.b64decode(r["data"]))
print("shot2", len(r.get("data","")))
ws.close()
