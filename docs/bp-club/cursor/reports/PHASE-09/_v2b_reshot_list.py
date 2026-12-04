# -*- coding: utf-8 -*-
import base64, json, time, urllib.request
from websocket import create_connection

OUT = r"c:\Projects\medyar-develop\docs\bp-club\cursor\reports\PHASE-09"
BASE = "https://develop.medyarco.com"
pages = json.loads(urllib.request.urlopen("http://127.0.0.1:9533/json/list").read())
cands = [t for t in pages if t.get("type") == "page" and "develop.medyarco.com" in t.get("url", "")]
page = cands[-1]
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

def ev(e):
    return (call("Runtime.evaluate", {"expression": e, "returnByValue": True}).get("result") or {}).get("value")

def nav(url, wait=2.5):
    call("Page.navigate", {"url": url})
    for _ in range(30):
        time.sleep(0.3)
        if ev("document.readyState") == "complete":
            break
    time.sleep(wait)

def dismiss():
    # click clear on MNS notice; also hide tall notices for shot clarity
    ev("""(() => {
      const b=[...document.querySelectorAll('button,a,input')].find(x=>/پاک کردن/.test(x.textContent||x.value||''));
      if(b) b.click();
      document.querySelectorAll('.notice, .update-nag, .woocommerce-message').forEach(n=>{
        if(/MNS|ParseError|WP Rocket|گیت لند|Wordfence|RocketCDN|Doctor Plus|Contact Form|Elementor|حافظه/.test(n.innerText||'')) n.style.display='none';
      });
      return true;
    })()""")
    time.sleep(0.8)

def shot(name, w=1280, h=1000, full=False):
    call("Emulation.setDeviceMetricsOverride", {"width": w, "height": h, "deviceScaleFactor": 1, "mobile": w < 900})
    time.sleep(0.35)
    params = {"format": "png", "fromSurface": True}
    if full:
        params["captureBeyondViewport"] = True
    r = call("Page.captureScreenshot", params)
    open(OUT + "/" + name, "wb").write(base64.b64decode(r["data"]))
    print("SHOT", name, len(r["data"]))

call("Page.enable"); call("Runtime.enable")

# switch back if needed
nav(f"{BASE}/wp-admin/")
back = ev("""(document.querySelector('a[href*="switch_to_olduser"]')||{}).href||''""")
if back:
    nav(back, 3)

nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses&mhc_paid_from=1405/09/01&mhc_paid_to=1405/09/30", 3)
dismiss()
# scroll table into view
ev("""document.querySelector('.wp-list-table, .mhc-filters, h1')?.scrollIntoView({block:'start'})""")
time.sleep(0.4)
info = ev("""({rows:document.querySelectorAll('.wp-list-table tbody tr').length, pag:document.querySelector('.displaying-num')?.innerText, h1:document.querySelector('h1,.wp-heading-inline')?.innerText})""")
print("info", info)
shot("v2b-courses-jalali-1280.png", 1280, 1100)
shot("v2b-courses-jalali-1280-full.png", 1280, 900, full=True)

nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses", 2.5)
dismiss()
ev("""document.querySelector('.wp-list-table')?.scrollIntoView({block:'start'})""")
time.sleep(0.3)
shot("v2b-courses-list-1280.png", 1280, 1100)

nav(f"{BASE}/wp-admin/admin.php?page=mhc-clubs", 2.2)
dismiss()
ev("""document.querySelector('.mhc-kpi')?.scrollIntoView({block:'start'})""")
shot("v2b-dashboard-1280.png", 1280, 900)

nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses&course=12", 3)
dismiss()
shot("v2b-course-12-1280-full.png", 1280, 900, full=True)
shot("v2b-course-12-782-full.png", 782, 900, full=True)

nav(f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=sms", 2)
dismiss()
ev("""document.querySelector('.postbox, #mhc_sms_mode')?.scrollIntoView({block:'start'})""")
shot("v2b-settings-sms-1280.png", 1280, 1100)
shot("v2b-settings-sms-782.png", 782, 1100)

ws.close()
print("DONE")
