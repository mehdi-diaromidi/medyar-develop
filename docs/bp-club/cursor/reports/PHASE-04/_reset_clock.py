import json, time, urllib.request
from websocket import create_connection

PORT = 9533
pages = [
    t
    for t in json.loads(urllib.request.urlopen(f"http://127.0.0.1:{PORT}/json/list").read())
    if t.get("type") == "page" and "develop.medyarco.com" in t.get("url", "")
]
ws = pages[0]["webSocketDebuggerUrl"]
c = create_connection(ws, timeout=120)
n = 0


def call(m, p=None):
    global n
    n += 1
    mid = n
    c.send(json.dumps({"id": mid, "method": m, "params": p or {}}))
    end = time.time() + 60
    while time.time() < end:
        d = json.loads(c.recv())
        if d.get("id") == mid:
            if "error" in d:
                raise RuntimeError(d["error"])
            return d.get("result") or {}
    raise TimeoutError(m)


def ev(x):
    return (
        call("Runtime.evaluate", {"expression": x, "returnByValue": True}).get("result") or {}
    ).get("value")


call("Page.enable")
call("Page.navigate", {"url": "https://develop.medyarco.com/"})
time.sleep(2.5)
print("before", ev("({s:(document.querySelector('details.mns-clock summary')||{}).innerText||'', sh:!!document.querySelector('details.mns-clock.is-shifted')})"))
print(
    "click",
    ev(
        """(() => {
  const form=document.querySelector('details.mns-clock form');
  if(!form) return {ok:false, err:'no form'};
  form.closest('details').open=true;
  const b=form.querySelector('button[name=do][value=reset]');
  if(!b) return {ok:false, err:'no reset'};
  b.click();
  return {ok:true};
})()"""
    ),
)
time.sleep(1.5)
call("Page.navigate", {"url": "https://develop.medyarco.com/"})
time.sleep(2)
print("after", ev("({s:(document.querySelector('details.mns-clock summary')||{}).innerText||'', sh:!!document.querySelector('details.mns-clock.is-shifted')})"))
c.close()
