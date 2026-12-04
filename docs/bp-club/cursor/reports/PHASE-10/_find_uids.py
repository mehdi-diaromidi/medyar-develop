# -*- coding: utf-8 -*-
import json, urllib.request
from websocket import create_connection

BASE = "https://develop.medyarco.com"
pages = json.loads(urllib.request.urlopen("http://127.0.0.1:9533/json/list").read())
page = [t for t in pages if t.get("type") == "page" and "develop" in t.get("url", "")][-1]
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

def ev(e, ap=False):
    return (call("Runtime.evaluate", {"expression": e, "returnByValue": True, "awaitPromise": ap}).get("result") or {}).get("value")

def nav(url, wait=1.8):
    call("Page.navigate", {"url": url})
    import time
    for _ in range(30):
        time.sleep(0.25)
        if ev("document.readyState") in ("interactive", "complete"):
            break
    time.sleep(wait)

call("Runtime.enable")
# may conflict with e2e - only run if e2e done
print("url", ev("location.href"))
ws.close()
