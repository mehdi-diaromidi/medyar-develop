# -*- coding: utf-8 -*-
import json, time, urllib.request
from websocket import create_connection

BASE = "https://develop.medyarco.com"
pages = json.loads(urllib.request.urlopen("http://127.0.0.1:9533/json/list").read())
page = next(t for t in pages if t.get("type") == "page")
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

def go(url):
    call("Page.navigate", {"url": url})
    time.sleep(2.5)
    return ev("""(() => ({url:location.href, title:document.title, text:(document.body&&document.body.innerText||'').slice(0,220), user:(document.querySelector('#wpadminbar .display-name,#wp-admin-bar-my-account .ab-item')||{}).innerText||''}))()""")

call("Runtime.enable"); call("Page.enable")
for u in [BASE+"/", BASE+"/bp-club/", BASE+"/wp-admin/", BASE+"/wp-admin/admin.php?page=mhc-courses", BASE+"/blood-pressure-club/"]:
    print(u, json.dumps(go(u), ensure_ascii=False)[:300], flush=True)
ws.close()
