# Quick probe of develop session + course state for Phase-04 v2.
import json, time, urllib.request
from websocket import create_connection

PORT = 9533
BASE = "https://develop.medyarco.com"


def http_json(path):
    with urllib.request.urlopen(f"http://127.0.0.1:{PORT}{path}", timeout=15) as r:
        return json.loads(r.read().decode())


def pick():
    for t in http_json("/json/list"):
        if t.get("type") == "page" and "develop.medyarco.com" in t.get("url", ""):
            return t
    raise SystemExit("no page")


class CDP:
    def __init__(self, ws):
        self.ws = create_connection(ws, timeout=120)
        self.n = 0

    def call(self, method, params=None, timeout=120):
        self.n += 1
        mid = self.n
        self.ws.send(json.dumps({"id": mid, "method": method, "params": params or {}}))
        end = time.time() + timeout
        while time.time() < end:
            data = json.loads(self.ws.recv())
            if data.get("id") == mid:
                if "error" in data:
                    raise RuntimeError(data["error"])
                return data.get("result") or {}
        raise TimeoutError(method)

    def ev(self, expr, await_promise=False):
        p = {"expression": expr, "returnByValue": True}
        if await_promise:
            p["awaitPromise"] = True
        return (self.call("Runtime.evaluate", p).get("result") or {}).get("value")

    def close(self):
        self.ws.close()


def goto(cdp, url, wait=1.2):
    cdp.call("Page.enable")
    cdp.call("Page.navigate", {"url": url})
    end = time.time() + 40
    while time.time() < end:
        if cdp.ev("document.readyState") in ("interactive", "complete"):
            break
        time.sleep(0.25)
    time.sleep(wait)


cdp = CDP(pick()["webSocketDebuggerUrl"])
cdp.call("Runtime.enable")
goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
print("PATIENT", json.dumps(cdp.ev("""({
  url:location.href,
  user:(document.querySelector('.mns-dash__user-name,.mns-mobile-profile__name')||{}).innerText||'',
  badge:(document.querySelector('.bp-badge')||{}).innerText||'',
  pay:!!document.querySelector('[data-mhc-course-pay]'),
  version:[...document.querySelectorAll('link[href*=club.css],script[src*=club.js]')].map(x=>x.href||x.src),
  stepsI:document.querySelectorAll('.bp-steps4 i').length,
  bottomIco:document.querySelectorAll('.mns-bottom-nav__icon').length,
  paybar:!!document.querySelector('[data-mhc-paybar]'),
  ownDenied:!!document.querySelector('[data-mhc-ownership=denied]'),
  text:(document.body.innerText||'').replace(/\\s+/g,' ').slice(0,500)
})"""), ensure_ascii=False)[:1200])
goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=general")
print("ADMIN", json.dumps(cdp.ev("""({
  url:location.href,
  wrap:(document.querySelector('.wrap')||{}).innerText?.replace(/\\s+/g,' ').slice(0,400),
  mode:(document.querySelector('[name=mhc_assignment_mode]')||{}).value||'',
  price:(document.querySelector('[name=mhc_price]')||{}).value||'',
  sms:(document.querySelector('[name=mhc_sms_mode]')||{}).value||'',
  testPay:!!(document.querySelector('input[name=mhc_payment_test_mode]')||{}).checked
})"""), ensure_ascii=False)[:900])
goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-doctors")
print("DOCTORS", cdp.ev("(document.querySelector('.wrap')||{}).innerText?.replace(/\\s+/g,' ').slice(0,900)"))
goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-courses")
print("COURSES", cdp.ev("(document.querySelector('.wrap')||{}).innerText?.replace(/\\s+/g,' ').slice(0,900)"))
cdp.close()
