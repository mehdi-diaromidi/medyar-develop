# -*- coding: utf-8 -*-
import json, time, urllib.request
from websocket import create_connection

PORT = 9533
BASE = "https://develop.medyarco.com"
pages = json.loads(urllib.request.urlopen(f"http://127.0.0.1:{PORT}/json/list").read())
page = [t for t in pages if t.get("type") == "page" and "develop" in t.get("url", "")][0]
ws = create_connection(page["webSocketDebuggerUrl"], timeout=120)
n = 0

def call(m, p=None):
    global n
    n += 1
    ws.send(json.dumps({"id": n, "method": m, "params": p or {}}))
    while True:
        d = json.loads(ws.recv())
        if d.get("id") == n:
            if "error" in d:
                raise RuntimeError(d["error"])
            return d.get("result") or {}

def ev(expr, await_promise=False):
    res = call(
        "Runtime.evaluate",
        {"expression": expr, "returnByValue": True, "awaitPromise": await_promise},
    )
    if res.get("exceptionDetails"):
        return {"_ex": str(res["exceptionDetails"])[:1200]}
    return (res.get("result") or {}).get("value")

call("Runtime.enable")
call("Page.enable")

# PHP create path
call("Page.navigate", {"url": f"{BASE}/mhc-p7-seed.php?create=1&t={int(time.time())}"})
time.sleep(2.0)
print("CREATE", (ev("document.body.innerText") or "")[:600])

# Reset then REST /rx
call("Page.navigate", {"url": f"{BASE}/mhc-p7-seed.php?t={int(time.time())}"})
time.sleep(1.5)
print("SEED", (ev("document.body.innerText") or "")[:300])
call("Page.navigate", {"url": f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=rx&course=12"})
time.sleep(2.0)

res = ev(
    """
(async () => {
  const root=document.querySelector('[data-mhc-rx-form]');
  if(!root) return {ok:false, why:'noform', text:(document.body.innerText||'').slice(0,200)};
  const base=root.getAttribute('data-mhc-rest-url');
  const nonce=root.getAttribute('data-mhc-rest-nonce');
  const cid=root.getAttribute('data-mhc-course-id');
  const body={
    items:[{name_en:'Losartan 50 mg', name_fa:'Losartan FA', dose:'50 mg', route:'oral', freq:'1d', time:'morning', duration:'3 months', note:'bp'}],
    tracking_code:'48273',
    valid_until:'1405/12/14',
    message:'test msg'
  };
  const r=await fetch(base+'doctor/courses/'+cid+'/write-rx',{
    method:'POST', credentials:'same-origin',
    headers:{'Content-Type':'application/json','X-WP-Nonce':nonce, Accept:'application/json'},
    body:JSON.stringify(body)
  });
  const text=await r.text();
  let json=null; try{json=JSON.parse(text)}catch(e){}
  return {status:r.status, text:text.slice(0,800), json};
})()
""",
    True,
)
print("RXREST", json.dumps(res, ensure_ascii=False)[:2000])
ws.close()
