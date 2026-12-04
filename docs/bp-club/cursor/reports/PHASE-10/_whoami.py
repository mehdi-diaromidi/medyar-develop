# -*- coding: utf-8 -*-
import json, urllib.request
from websocket import create_connection

pages = json.loads(urllib.request.urlopen("http://127.0.0.1:9533/json/list").read())
cands = [t for t in pages if t.get("type") == "page"]
for t in cands[:10]:
    print("TAB", (t.get("url") or "")[:140])
page = next((t for t in cands if "develop" in (t.get("url") or "")), cands[0])
ws = create_connection(page["webSocketDebuggerUrl"], timeout=60)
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
    r = call("Runtime.evaluate", {"expression": e, "returnByValue": True, "awaitPromise": ap})
    return (r.get("result") or {}).get("value")

call("Runtime.enable")
call("Page.enable")
print("WHO", json.dumps(ev("""(() => ({
  url: location.href,
  title: document.title,
  adminBar: (document.querySelector('#wpadminbar .display-name, #wp-admin-bar-my-account .ab-item')||{}).innerText||'',
  switchBack: !!(document.querySelector('a[href*="switch_back"]')),
  clock: !!(document.querySelector('details.mns-clock'))
}))()"""), ensure_ascii=False))
ws.close()
