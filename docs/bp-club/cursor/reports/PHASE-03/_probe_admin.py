import json, time, urllib.request
from websocket import create_connection

PORT = 9533
pages = json.loads(urllib.request.urlopen(f"http://127.0.0.1:{PORT}/json/list", timeout=10).read())
page = next(p for p in pages if p.get("type") == "page" and "develop.medyarco.com" in p.get("url", ""))
ws = create_connection(page["webSocketDebuggerUrl"], timeout=60)
n = 0


def call(method, params=None):
    global n
    n += 1
    mid = n
    ws.send(json.dumps({"id": mid, "method": method, "params": params or {}}))
    while True:
        d = json.loads(ws.recv())
        if d.get("id") == mid:
            if "error" in d:
                raise RuntimeError(d["error"])
            return d.get("result") or {}


def goto(url):
    call("Page.enable")
    call("Page.navigate", {"url": url})
    end = time.time() + 40
    while time.time() < end:
        d = json.loads(ws.recv())
        if d.get("method") == "Page.loadEventFired":
            break
    time.sleep(1.2)


call("Runtime.enable")
for url in [
    "https://develop.medyarco.com/wp-admin/",
    "https://develop.medyarco.com/wp-admin/admin.php?page=mhc-doctors",
    "https://develop.medyarco.com/wp-admin/admin.php?page=mhc-doctor-apps",
    "https://develop.medyarco.com/wp-admin/admin.php?page=mhc-settings",
]:
    goto(url)
    info = call(
        "Runtime.evaluate",
        {
            "expression": "({url:location.href,title:document.title,text:(document.body&&document.body.innerText||'').slice(0,800)})",
            "returnByValue": True,
        },
    )
    print("====", url)
    print(json.dumps(info.get("result", {}).get("value"), ensure_ascii=False)[:900])

ws.close()
