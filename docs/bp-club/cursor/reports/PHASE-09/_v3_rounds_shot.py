# -*- coding: utf-8 -*-
import base64, json, time, urllib.request
from websocket import create_connection

OUT = r"c:\Projects\medyar-develop\docs\bp-club\cursor\reports\PHASE-09"
BASE = "https://develop.medyarco.com"
pages = json.loads(urllib.request.urlopen("http://127.0.0.1:9533/json/list").read())
page = [t for t in pages if t.get("type") == "page" and "develop" in t.get("url", "")][-1]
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
    ev("""(() => { const b=[...document.querySelectorAll('button,a,input')].find(x=>/پاک کردن/.test(x.textContent||x.value||'')); if(b)b.click();
      document.querySelectorAll('.notice,.update-nag').forEach(n=>{ if(/MNS|ParseError|WP Rocket|گیت|Wordfence|RocketCDN|Doctor Plus|حافظه|راستچین/.test(n.innerText||'')) n.style.display='none'; }); return true; })()""")
    time.sleep(0.5)

def shot(name, w=1280, h=1000):
    call("Emulation.setDeviceMetricsOverride", {"width": w, "height": h, "deviceScaleFactor": 1, "mobile": False})
    time.sleep(0.3)
    r = call("Page.captureScreenshot", {"format": "png", "fromSurface": True})
    open(OUT + "/" + name, "wb").write(base64.b64decode(r["data"]))
    print("SHOT", name)

call("Page.enable"); call("Runtime.enable")

nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses&course=40&mhc_round=1", 3)
dismiss()
ev("""document.querySelector('.mhc-round-switch, .mhc-admin-chart')?.scrollIntoView({block:'start'})""")
info = ev("""({
  switch:[...document.querySelectorAll('.mhc-round-switch a')].map(a=>({t:a.innerText,on:a.classList.contains('button-primary')})),
  rows:[...document.querySelectorAll('.mhc-admin-card')].find(c=>/نوبت/.test(c.querySelector('h2')?.innerText||''))?.querySelectorAll('tbody tr').length,
  sample:[...document.querySelectorAll('.mhc-admin-card')].find(c=>/نوبت/.test(c.querySelector('h2')?.innerText||''))?.querySelector('tbody tr')?.innerText.replace(/\\s+/g,' ')
})""")
print("r1", info)
shot("v3-course40-slots-r1-1280.png")

nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses&course=40&mhc_round=2", 3)
dismiss()
ev("""document.querySelector('.mhc-round-switch')?.scrollIntoView({block:'start'})""")
info2 = ev("""({
  switch:[...document.querySelectorAll('.mhc-round-switch a')].map(a=>({t:a.innerText,on:a.classList.contains('button-primary')})),
  rows:[...document.querySelectorAll('.mhc-admin-card')].find(c=>/نوبت/.test(c.querySelector('h2')?.innerText||''))?.querySelectorAll('tbody tr').length,
  label:[...document.querySelectorAll('.mhc-admin-card')].find(c=>/نوبت/.test(c.querySelector('h2')?.innerText||''))?.querySelector('p')?.innerText
})""")
print("r2", info2)
shot("v3-course40-slots-r2-1280.png")

# list heads
nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses", 3)
dismiss()
ev("""document.querySelector('.wp-list-table')?.scrollIntoView({block:'start'})""")
print("heads", ev("""([...document.querySelectorAll('.wp-list-table thead th')].map(th=>th.innerText.trim()).filter(Boolean))"""))
print("row", ev("""document.querySelector('.wp-list-table tbody tr')?.innerText.replace(/\\s+/g,' ').slice(0,180)"""))
shot("v3-courses-list-1280.png")

# reassign timeline names on 44
nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses&course=44", 2.8)
dismiss()
ev("""([...document.querySelectorAll('.mhc-admin-card')].find(c=>/تایم/.test(c.querySelector('h2')?.innerText||''))||{}).scrollIntoView?.({block:'start'})""")
print("tl", ev("""([...document.querySelectorAll('.mhc-admin-timeline li')].map(li=>li.innerText.replace(/\\s+/g,' ').trim()).filter(t=>/پزشک|تغییر|تخصیص/.test(t)).slice(0,6))"""))
shot("v3-reassign-ab-timeline-1280.png")

# course12 rx + slots crop again
nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses&course=12", 2.8)
dismiss()
ev("""([...document.querySelectorAll('.mhc-admin-card')].find(c=>/نوبت/.test(c.querySelector('h2')?.innerText||''))||{}).scrollIntoView?.({block:'start'})""")
shot("v3-course12-slots-r1-1280.png")
ev("""([...document.querySelectorAll('.mhc-admin-card')].find(c=>c.querySelector('h2')?.innerText==='نسخه')||{}).scrollIntoView?.({block:'start'})""")
time.sleep(0.3)
shot("v3-course12-rx-1280.png")
ev("""([...document.querySelectorAll('.mhc-admin-card')].find(c=>/تایم/.test(c.querySelector('h2')?.innerText||''))||{}).scrollIntoView?.({block:'start'})""")
time.sleep(0.3)
print("tl12", ev("""([...document.querySelectorAll('.mhc-admin-timeline li')].slice(0,8).map(li=>li.innerText.replace(/\\s+/g,' ').trim()))"""))
shot("v3-course12-timeline-1280.png")

open(OUT + "/_v3_rounds.json", "w", encoding="utf-8").write(json.dumps({"r1": info, "r2": info2}, ensure_ascii=False, indent=2))
ws.close()
print("DONE")
