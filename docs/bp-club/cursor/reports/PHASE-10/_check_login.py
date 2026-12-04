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

call("Runtime.enable")
call("Page.enable")
call("Page.navigate", {"url": BASE + "/wp-login.php"})
time.sleep(3)
print(json.dumps(ev("""(() => ({
  url: location.href,
  title: document.title,
  login: !!document.querySelector('#loginform'),
  userField: !!document.querySelector('#user_login'),
  body: (document.body&&document.body.innerText||'').slice(0,400)
}))()"""), ensure_ascii=False))
ws.close()
