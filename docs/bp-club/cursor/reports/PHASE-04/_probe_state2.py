import json, time, urllib.request
from websocket import create_connection

PORT = 9533
BASE = "https://develop.medyarco.com"
pages = [
    t
    for t in json.loads(urllib.request.urlopen(f"http://127.0.0.1:{PORT}/json/list").read())
    if t.get("type") == "page"
]
print("PAGES", [(p["url"][:70], p["title"][:40]) for p in pages])
t = next(p for p in pages if "develop.medyarco.com" in p.get("url", ""))
ws = create_connection(t["webSocketDebuggerUrl"], timeout=120)
n = 0


def call(m, p=None, timeout=60):
    global n
    n += 1
    mid = n
    ws.send(json.dumps({"id": mid, "method": m, "params": p or {}}))
    end = time.time() + timeout
    while time.time() < end:
        d = json.loads(ws.recv())
        if d.get("id") == mid:
            if "error" in d:
                raise RuntimeError(d["error"])
            return d.get("result") or {}
    raise TimeoutError(m)


def ev(expr, ap=False):
    p = {"expression": expr, "returnByValue": True}
    if ap:
        p["awaitPromise"] = True
    r = call("Runtime.evaluate", p)
    return r


call("Runtime.enable")
call("Page.enable")
call("Page.navigate", {"url": BASE + "/bp-club/?mhc_panel=patient&mhc_page=course"})
time.sleep(3)
r = ev(
    '({url:location.href, ready:document.readyState, body:(document.body&&document.body.innerText||"").slice(0,700)})'
)
print("RAW", json.dumps(r, ensure_ascii=False)[:1800])
val = (r.get("result") or {}).get("value")
print("VAL", json.dumps(val, ensure_ascii=False)[:1200] if val is not None else None)
exc = (r.get("exceptionDetails") or {})
if exc:
    print("EXC", json.dumps(exc, ensure_ascii=False)[:800])
ws.close()
