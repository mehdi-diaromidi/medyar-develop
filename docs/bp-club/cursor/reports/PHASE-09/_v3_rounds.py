# -*- coding: utf-8 -*-
import json, time, urllib.request
from websocket import create_connection

BASE="https://develop.medyarco.com"
pages=json.loads(urllib.request.urlopen("http://127.0.0.1:9533/json/list").read())
page=[t for t in pages if t.get("type")=="page" and "develop" in t.get("url","")][-1]
ws=create_connection(page["webSocketDebuggerUrl"], timeout=60)
n=0
def call(m,p=None):
 global n;n+=1;ws.send(json.dumps({"id":n,"method":m,"params":p or {}}));
 while True:
  d=json.loads(ws.recv());
  if d.get("id")==n: return d.get("result") or {}
def ev(e):
 return (call("Runtime.evaluate",{"expression":e,"returnByValue":True}).get("result") or {}).get("value")
def nav(u,w=2.5):
 call("Page.navigate",{"url":u});
 for _ in range(25):
  time.sleep(0.3)
  if ev("document.readyState")=="complete": break
 time.sleep(w)
call("Page.enable");call("Runtime.enable")
# inspect via admin course HTML for round links and slot count
nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses&course=12")
print("switch", ev("""document.querySelector('.mhc-round-switch')?.outerHTML||'NONE'"""))
print("cards", ev("""([...document.querySelectorAll('.mhc-admin-card h2')].map(h=>h.innerText))"""))
# count slot rows in first monitoring table
print("slot_rows", ev("""([...document.querySelectorAll('.mhc-admin-card')].find(c=>/نوبت/.test(c.querySelector('h2')?.innerText||''))?.querySelectorAll('table.widefat tbody tr').length)"""))
# try round=2 URL
nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses&course=12&mhc_round=2")
print("r2_rows", ev("""([...document.querySelectorAll('.mhc-admin-card')].find(c=>/نوبت/.test(c.querySelector('h2')?.innerText||''))?.querySelectorAll('table.widefat tbody tr').length)"""))
print("r2_label", ev("""([...document.querySelectorAll('.mhc-admin-card')].find(c=>/نوبت/.test(c.querySelector('h2')?.innerText||''))?.querySelector('p')?.innerText||''"""))
print("switch2", ev("""document.querySelector('.mhc-round-switch')?.innerText||'NONE'"""))
# doctor phones via doctors pages
nav(f"{BASE}/wp-admin/admin.php?page=mhc-doctors&doctor=1")
print("doc1", ev("""document.querySelector('.wrap')?.innerText.replace(/\\s+/g,' ').slice(0,400)"""))
nav(f"{BASE}/wp-admin/admin.php?page=mhc-doctors&doctor=8")
print("doc8", ev("""document.querySelector('.wrap')?.innerText.replace(/\\s+/g,' ').slice(0,400)"""))
ws.close()
