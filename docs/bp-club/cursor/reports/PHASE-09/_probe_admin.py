# -*- coding: utf-8 -*-
import base64
import json
import os
import time
import urllib.request
from websocket import create_connection

OUT = r"c:\Projects\medyar-develop\docs\bp-club\cursor\reports\PHASE-09"
BASE = "https://develop.medyarco.com"

pages = json.loads(urllib.request.urlopen("http://127.0.0.1:9533/json/list").read())
cands = [t for t in pages if t.get("type") == "page"]
page = next((t for t in cands if "develop" in t.get("url", "")), cands[0])
ws = create_connection(page["webSocketDebuggerUrl"], timeout=90)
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
    r = call("Runtime.evaluate", {"expression": e, "returnByValue": True})
    return (r.get("result") or {}).get("value")


def nav(url):
    call("Page.navigate", {"url": url})
    time.sleep(2.4)


def shot(name, w=1280, h=1000):
    call(
        "Emulation.setDeviceMetricsOverride",
        {"width": w, "height": h, "deviceScaleFactor": 1, "mobile": False},
    )
    time.sleep(0.35)
    # dismiss tall notices by scrolling to .wrap h1
    ev(
        """(() => {
      const h=document.querySelector('.wrap h1, .wp-heading-inline');
      if (h) h.scrollIntoView({block:'start'});
      window.scrollBy(0, -20);
      return !!h;
    })()"""
    )
    time.sleep(0.25)
    data = base64.b64decode(
        call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"]
    )
    open(os.path.join(OUT, name), "wb").write(data)
    print("SHOT", name, len(data))


targets = [
    ("probe-dashboard.png", f"{BASE}/wp-admin/admin.php?page=mhc-clubs", ["پیشخوان باشگاه", "دوره‌های فعال", "mhc-kpi"]),
    ("probe-courses.png", f"{BASE}/wp-admin/admin.php?page=mhc-courses", ["دوره‌ها", "خروجی CSV", "wp-list-table", "subsubsub"]),
    ("probe-settings.png", f"{BASE}/wp-admin/admin.php?page=mhc-settings", ["عمومی و قیمت", "زمان‌بندی", "سلامت"]),
    ("probe-doctors.png", f"{BASE}/wp-admin/admin.php?page=mhc-doctors", ["پزشکان", "در دسترس"]),
]

report = {}
for name, url, needles in targets:
    nav(url)
    text = ev("document.body ? document.body.innerText : ''") or ""
    html = ev("document.querySelector('.wrap') ? document.querySelector('.wrap').innerHTML.slice(0,2500) : ''") or ""
    found = {n: (n in text or n in html) for n in needles}
    fatal = ev("!!document.querySelector('#error-page, .wp-die-message')")
    php_fatal = "Critical" in text or "خطای بحرانی" in text
    report[name] = {"found": found, "fatal": fatal, "php_fatal": php_fatal, "h1": ev("document.querySelector('.wrap h1,.wp-heading-inline')?.innerText || ''")}
    print(name, report[name])
    shot(name)

open(os.path.join(OUT, "_probe.json"), "w", encoding="utf-8").write(json.dumps(report, ensure_ascii=False, indent=2))
ws.close()
print("DONE")
