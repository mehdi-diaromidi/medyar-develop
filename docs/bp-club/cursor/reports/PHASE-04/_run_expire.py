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
call("Page.navigate", {"url": "https://develop.medyarco.com/mhc-p4-expire-orphans.php"})
time.sleep(1.5)
print(ev("document.body.innerText")[:2500])
ws.close()
