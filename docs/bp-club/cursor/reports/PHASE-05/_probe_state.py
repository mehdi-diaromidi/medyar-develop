# -*- coding: utf-8 -*-
import json, time, urllib.request
from websocket import create_connection

PORT = 9533
page = [t for t in json.loads(urllib.request.urlopen(f"http://127.0.0.1:{PORT}/json/list").read()) if t.get("type") == "page" and "develop" in t.get("url", "")][0]
ws = create_connection(page["webSocketDebuggerUrl"], timeout=60)
n = 0

def call(m, p=None):
    global n
    n += 1
    mid = n
    ws.send(json.dumps({"id": mid, "method": m, "params": p or {}}))
    while True:
        d = json.loads(ws.recv())
        if d.get("id") == mid:
            return d

def ev(expr):
    d = call("Runtime.evaluate", {"expression": expr, "returnByValue": True})
    print(json.dumps(d, ensure_ascii=False)[:1500])
    return d

call("Runtime.enable")
call("Page.enable")
call("Page.navigate", {"url": "https://develop.medyarco.com/bp-club/?mhc_panel=patient&mhc_page=course&course=12"})
time.sleep(2.5)
ev("1+1")
ev("({a:!!document.querySelector('[data-mhc-monitor]'), b:(document.querySelector('details.mns-clock summary')||{}).innerText||'', c:document.body.innerText.slice(0,80)})")
ev("""({review: document.body.innerText.indexOf('\\u0622\\u0645\\u0627\\u062f\\u0647 \\u0628\\u0631\\u0631\\u0633\\u06cc \\u067e\\u0632\\u0634\\u06a9')>=0, missed:(document.body.innerText.match(/\\u062b\\u0628\\u062a \\u0646\\u0634\\u062f/g)||[]).length})""")
ws.close()
print("OK")
