# -*- coding: utf-8 -*-
import json, time, urllib.request
from websocket import create_connection

pages = json.loads(urllib.request.urlopen("http://127.0.0.1:9533/json/list").read())
print("TABS", [(t.get("title"), t.get("url","")[:100]) for t in pages if t.get("type")=="page"])
page = next(t for t in pages if t.get("type")=="page" and "develop" in t.get("url",""))
ws = create_connection(page["webSocketDebuggerUrl"], timeout=60)
n=0
def call(m,p=None):
 global n; n+=1; ws.send(json.dumps({"id":n,"method":m,"params":p or {}}));
 while True:
  d=json.loads(ws.recv());
  if d.get("id")==n: return d.get("result") or {}
def ev(e):
 return (call("Runtime.evaluate",{"expression":e,"returnByValue":True}).get("result") or {}).get("value")
call("Page.enable"); call("Runtime.enable")
call("Page.navigate",{"url":"https://develop.medyarco.com/wp-admin/"})
time.sleep(3.5)
print("url", ev("location.href"))
print("title", ev("document.title"))
print("body", (ev("document.body?.innerText||''") or "")[:600])
print("login_form", ev("!!document.querySelector('#loginform, form[name=loginform], input[name=log], #user_login')"))
print("wpadminbar", ev("!!document.querySelector('#wpadminbar')"))
print("who", ev("document.querySelector('#wp-admin-bar-my-account .display-name')?.innerText||''"))
ws.close()
