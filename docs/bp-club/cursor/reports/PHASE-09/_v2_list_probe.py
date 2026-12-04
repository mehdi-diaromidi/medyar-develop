# -*- coding: utf-8 -*-
import json
import time
import urllib.request
from websocket import create_connection

BASE = "https://develop.medyarco.com"
pages = json.loads(urllib.request.urlopen("http://127.0.0.1:9533/json/list").read())
page = next(t for t in pages if t.get("type") == "page" and "develop" in t.get("url", ""))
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


def ev(e, await_promise=False):
    return (
        call(
            "Runtime.evaluate",
            {"expression": e, "returnByValue": True, "awaitPromise": await_promise},
        ).get("result")
        or {}
    ).get("value")


def nav(url, wait=2.5):
    call("Page.navigate", {"url": url})
    time.sleep(wait)


nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses")
print("who", ev("document.querySelector('#wp-admin-bar-my-account .display-name')?.innerText"))
print("url", ev("location.href"))
info = ev(
    """([...document.querySelectorAll('.subsubsub a, .wp-list-table tbody tr td')].slice(0,60).map(el=>el.innerText.replace(/\\s+/g,' ').trim().slice(0,180)))"""
)
print(json.dumps(info, ensure_ascii=False, indent=2))
links = ev(
    """([...document.querySelectorAll('a')].filter(a=>/course=/.test(a.href)).map(a=>({t:a.innerText.trim().slice(0,40),h:a.href})).slice(0,20))"""
)
print("links", json.dumps(links, ensure_ascii=False, indent=2))
# seed
nav(f"{BASE}/wp-admin/admin.php?page=mhc-clubs")
seed = ev("""(document.querySelector('a[href*="mhc_p9_seed_kpi"]')||{}).href||''""")
print("seed", seed)
if seed:
    nav(seed, 3.5)
    print("after_seed", ev("location.href"))
    print("notice", ev("""(document.querySelector('.notice, .updated, .error')||{}).innerText||''"""))
nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses&mhc_st=active")
info2 = ev(
    """({views:[...document.querySelectorAll('.subsubsub a')].map(a=>a.innerText.replace(/\\s+/g,' ')), rows:[...document.querySelectorAll('.wp-list-table tbody tr')].map(tr=>tr.innerText.replace(/\\s+/g,' ').slice(0,220)).slice(0,10), links:[...document.querySelectorAll('a')].filter(a=>/course=/.test(a.href)).map(a=>a.href).slice(0,10)})"""
)
print("active", json.dumps(info2, ensure_ascii=False, indent=2))
nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses")
info3 = ev(
    """({views:[...document.querySelectorAll('.subsubsub a')].map(a=>a.innerText.replace(/\\s+/g,' ')), rows:[...document.querySelectorAll('.wp-list-table tbody tr')].map(tr=>tr.innerText.replace(/\\s+/g,' ').slice(0,220)).slice(0,12), links:[...document.querySelectorAll('a')].filter(a=>/course=/.test(a.href)).map(a=>a.href).slice(0,12)})"""
)
print("all", json.dumps(info3, ensure_ascii=False, indent=2))
ws.close()
