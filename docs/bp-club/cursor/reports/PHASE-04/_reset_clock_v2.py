import json, time, urllib.request
from websocket import create_connection

pages = [t for t in json.loads(urllib.request.urlopen("http://127.0.0.1:9533/json/list").read()) if t.get("type") == "page"]
t = next(p for p in pages if "develop.medyarco.com" in p.get("url", ""))
ws = create_connection(t["webSocketDebuggerUrl"], timeout=60)
n = 0

def call(m, p=None):
    global n
    n += 1
    mid = n
    ws.send(json.dumps({"id": mid, "method": m, "params": p or {}}))
    end = time.time() + 60
    while time.time() < end:
        d = json.loads(ws.recv())
        if d.get("id") == mid:
            if "error" in d:
                raise RuntimeError(d["error"])
            return d.get("result") or {}
    raise TimeoutError(m)

def ev(expr):
    return (call("Runtime.evaluate", {"expression": expr, "returnByValue": True}).get("result") or {}).get("value")

call("Runtime.enable")
call("Page.enable")
call("Page.navigate", {"url": "https://develop.medyarco.com/bp-club-rules/"})
time.sleep(1.2)
print(ev("""(() => {
  const form=document.querySelector('details.mns-clock form'); if(!form) return {ok:false};
  const d=form.closest('details'); if(d) d.open=true;
  const btn=form.querySelector('button[name=do][value=reset]'); if(!btn) return {ok:false};
  btn.click(); return {ok:true};
})()"""))
time.sleep(1)
print(ev("({summary:(document.querySelector('details.mns-clock summary')||{}).innerText||'', shifted:!!document.querySelector('details.mns-clock.is-shifted')})"))
ws.close()
