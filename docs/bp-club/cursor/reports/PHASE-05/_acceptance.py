# Phase 05 acceptance on develop via Chrome CDP :9533 (375 via Emulation).
import base64, json, os, sys, time, urllib.request
from websocket import create_connection

sys.stdout.reconfigure(encoding="utf-8", line_buffering=True)
OUT = os.path.dirname(__file__)
PORT = 9533
BASE = "https://develop.medyarco.com"


def http_json(path):
    with urllib.request.urlopen(f"http://127.0.0.1:{PORT}{path}", timeout=15) as r:
        return json.loads(r.read().decode())


def pick():
    for t in http_json("/json/list"):
        if t.get("type") == "page" and "develop.medyarco.com" in t.get("url", ""):
            return t
    raise SystemExit("no develop page on CDP :9533")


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


def viewport(cdp, w, h):
    mobile = w <= 500
    if not mobile:
        try:
            cdp.call("Emulation.clearDeviceMetricsOverride")
        except Exception:
            pass
    cdp.call(
        "Emulation.setDeviceMetricsOverride",
        {"width": w, "height": h, "deviceScaleFactor": 1, "mobile": mobile},
    )


def goto(cdp, url, wait=1.5):
    cdp.call("Page.enable")
    cdp.call("Network.enable")
    cdp.call("Page.navigate", {"url": url})
    end = time.time() + 40
    while time.time() < end:
        if cdp.ev("document.readyState") in ("interactive", "complete"):
            break
        time.sleep(0.3)
    time.sleep(wait)


def shot(cdp, name):
    time.sleep(0.3)
    data = base64.b64decode(
        cdp.call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"]
    )
    open(os.path.join(OUT, f"{name}.png"), "wb").write(data)
    print("SHOT", name, len(data), flush=True)


def state(cdp):
    return cdp.ev(
        """({
  url: location.href,
  title: (document.querySelector('.mns-page-header__title-text,.arp-refs__title-text')||{}).innerText||'',
  badge: (document.querySelector('.bp-badge')||{}).innerText||'',
  trackNow: (document.querySelector('.bp-track__step.is-now .bp-track__label')||{}).innerText||'',
  intake: !!document.querySelector('[data-mhc-intake]'),
  schedule: !!document.querySelector('[data-mhc-schedule]'),
  monitor: !!document.querySelector('[data-mhc-monitor]'),
  record: !!document.querySelector('[data-mhc-record-card]'),
  chart: !!document.querySelector('[data-mhc-chart-bp] svg, [data-mhc-chart-bp] .bp-chart'),
  err: ((document.querySelector('[data-mhc-intake-err]:not([hidden]),[data-mhc-schedule-err]:not([hidden]),[data-mhc-record-err]:not([hidden]),.mns-na__err:not(:empty)')||{}).innerText)||'',
  text: (document.body.innerText||'').slice(0,500),
  fatal: !!(document.body && /critical error|There has been a critical error/i.test(document.body.innerText||''))
})"""
    )


def main():
    page = pick()
    cdp = CDP(page["webSocketDebuggerUrl"])
    log = []

    def note(k, v):
        log.append({"k": k, "v": v})
        print("NOTE", k, v, flush=True)

    try:
        viewport(cdp, 1440, 900)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
        st = state(cdp)
        note("course_landing", st)
        if st.get("fatal"):
            raise SystemExit("critical error on course page")
        shot(cdp, "p05-course-1440")

        viewport(cdp, 375, 812)
        time.sleep(0.4)
        shot(cdp, "p05-course-375")
        st375 = state(cdp)
        note("course_375", st375)

        viewport(cdp, 1440, 900)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=dashboard")
        dash = state(cdp)
        note("dashboard", dash)
        shot(cdp, "p12-dashboard-1440")
        viewport(cdp, 375, 812)
        time.sleep(0.3)
        shot(cdp, "p12-dashboard-375")

        open(os.path.join(OUT, "_acceptance_log.json"), "w", encoding="utf-8").write(
            json.dumps(log, ensure_ascii=False, indent=2)
        )
        print("DONE", flush=True)
    finally:
        cdp.close()


if __name__ == "__main__":
    main()
