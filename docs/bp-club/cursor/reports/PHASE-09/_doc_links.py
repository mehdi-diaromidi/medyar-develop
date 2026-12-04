# -*- coding: utf-8 -*-
import base64
import json
import os
import time
import urllib.request
from websocket import create_connection

OUT = r"c:\Projects\medyar-develop\docs\bp-club\cursor\reports\PHASE-09"
pages = json.loads(urllib.request.urlopen("http://127.0.0.1:9533/json/list").read())
page = next(t for t in pages if t.get("type") == "page" and "develop" in t.get("url", ""))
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
    return (call("Runtime.evaluate", {"expression": e, "returnByValue": True}).get("result") or {}).get("value")


call("Page.navigate", {"url": "https://develop.medyarco.com/wp-admin/admin.php?page=mhc-doctors"})
time.sleep(2.4)
links = ev(
    """([...document.querySelectorAll('.wrap table a')].map(a => ({t:a.innerText.trim(), href:a.href})).filter(x => x.href.includes('doctor=')))"""
)
print(json.dumps(links, ensure_ascii=False, indent=2))
if links:
    call("Page.navigate", {"url": links[0]["href"]})
    time.sleep(2.4)
    info = ev(
        """(() => ({
          h1: document.querySelector('.wrap h1')?.innerText || '',
          hasForm: !!document.querySelector('form[action*=\"admin-post\"]'),
          text: (document.querySelector('.wrap')?.innerText||'').replace(/\\s+/g,' ').slice(0,1200)
        }))()"""
    )
    print(json.dumps(info, ensure_ascii=False, indent=2))
    ev("document.querySelector('.wrap h1')?.scrollIntoView({block:'start'})")
    time.sleep(0.3)
    call("Emulation.setDeviceMetricsOverride", {"width": 1280, "height": 1100, "deviceScaleFactor": 1, "mobile": False})
    data = base64.b64decode(call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"])
    open(os.path.join(OUT, "final-doctor-detail-1280.png"), "wb").write(data)
    print("SHOT", len(data))
ws.close()
