# -*- coding: utf-8 -*-
import json
import time
import urllib.request
from websocket import create_connection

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


call("Page.navigate", {"url": "https://develop.medyarco.com/wp-admin/admin.php?page=mhc-courses"})
time.sleep(2.5)
info = ev(
    """(() => {
  const w = document.querySelector('.wrap');
  const hint = w && w.querySelector('.mhc-hint');
  let after = '';
  if (hint) {
    let n = hint.nextSibling;
    while (n && after.length < 2500) {
      after += n.outerHTML || n.textContent || '';
      n = n.nextSibling;
    }
  }
  const tables = [...document.querySelectorAll('.wrap table')].map(t => ({
    cls: t.className,
    rows: t.querySelectorAll('tbody tr').length,
    heads: [...t.querySelectorAll('thead th')].map(th => th.innerText.trim())
  }));
  return {
    afterHint: after.replace(/\\s+/g,' ').slice(0,2500),
    tables,
    buttons: [...document.querySelectorAll('.wrap .button, .wrap a.button')].map(b => b.innerText.trim()).slice(0,20)
  };
})()"""
)
print(json.dumps(info, ensure_ascii=False, indent=2))
ws.close()
