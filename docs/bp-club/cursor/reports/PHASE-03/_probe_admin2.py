import json, time, urllib.request, base64, os
from websocket import create_connection

PORT = 9533
OUT = os.path.dirname(__file__)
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
    time.sleep(1.5)


call("Runtime.enable")
goto("https://develop.medyarco.com/wp-admin/admin.php?page=mhc-doctors")
info = call(
    "Runtime.evaluate",
    {
        "expression": """(() => {
  const wrap = document.querySelector('.wrap');
  const notice = document.querySelector('.notice, .error, #error-page, .wp-die-message');
  const table = document.querySelector('table.widefat, table.wp-list-table');
  const body = document.body ? document.body.innerText : '';
  return {
    hasWrap: !!wrap,
    wrapText: wrap ? wrap.innerText.slice(0, 1500) : '',
    notice: notice ? notice.innerText.slice(0,400) : '',
    tableRows: table ? table.querySelectorAll('tbody tr').length : -1,
    hasDR: /DR-[A-Z0-9]+/.test(body),
    codes: (body.match(/DR-[A-Z0-9]+/g)||[]),
    hasActivate: /فعال‌سازی/.test(body),
    hasSuspend: /تعلیق/.test(body),
    critical: /critical error|There has been a critical/i.test(body)
  };
})()""",
        "returnByValue": True,
    },
)
print(json.dumps(info.get("result", {}).get("value"), ensure_ascii=False, indent=2))
png = call("Page.captureScreenshot", {"format": "png", "fromSurface": True})
open(os.path.join(OUT, "probe-mhc-doctors.png"), "wb").write(base64.b64decode(png["data"]))

# Try reinstate via form submit if present
clicked = call(
    "Runtime.evaluate",
    {
        "expression": """(() => {
  const form = [...document.querySelectorAll('form')].find(f => (f.action||'').includes('mhc_doctor_reinstate') || (f.innerHTML||'').includes('mhc_doctor_reinstate'));
  if (!form) {
    const btn = [...document.querySelectorAll('button,input[type=submit]')].find(b => /فعال/.test(b.innerText||b.value||''));
    if (btn) { btn.click(); return {type:'btn'}; }
    return {type:'none', forms:[...document.querySelectorAll('form')].map(f => (f.getAttribute('action')||'') + '|' + (f.innerHTML||'').slice(0,120))};
  }
  form.submit();
  return {type:'form'};
})()""",
        "returnByValue": True,
    },
)
print("CLICK", json.dumps(clicked.get("result", {}).get("value"), ensure_ascii=False)[:1500])
time.sleep(2)
goto("https://develop.medyarco.com/wp-admin/admin.php?page=mhc-doctors")
info2 = call(
    "Runtime.evaluate",
    {
        "expression": "({wrap:(document.querySelector('.wrap')||{}).innerText?.slice(0,1000)||'', codes:(document.body.innerText.match(/DR-[A-Z0-9]+/g)||[])})",
        "returnByValue": True,
    },
)
print("AFTER", json.dumps(info2.get("result", {}).get("value"), ensure_ascii=False)[:1200])
ws.close()
