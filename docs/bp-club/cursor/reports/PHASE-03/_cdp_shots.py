# One-off CDP screenshots for Phase 03 (mhc-shots profile via port 9470).
import base64
import json
import os
import time
import urllib.request

from websocket import create_connection

OUT = os.path.join(os.path.dirname(__file__))
PORT = int(os.environ.get("MHC_CDP_PORT", "9533"))
BASE = "https://develop.medyarco.com"

SHOTS = [
    ("home-1440", f"{BASE}/", 1440, 900),
    ("wp-admin-1440", f"{BASE}/wp-admin/", 1440, 900),
    ("D-03-1440", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard", 1440, 900),
    ("D-03-375", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard", 375, 812),
    ("D-07-1440", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite", 1440, 900),
    ("D-07-375", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite", 375, 812),
]


def http_json(path):
    with urllib.request.urlopen(f"http://127.0.0.1:{PORT}{path}", timeout=10) as r:
        return json.loads(r.read().decode())


def pick_page():
    pages = [t for t in http_json("/json/list") if t.get("type") == "page"]
    if not pages:
        raise SystemExit("no page target")
    return pages[0]


class CDP:
    def __init__(self, ws_url):
        self.ws = create_connection(ws_url, timeout=60)
        self.msg_id = 0

    def call(self, method, params=None, timeout=60):
        self.msg_id += 1
        mid = self.msg_id
        self.ws.send(json.dumps({"id": mid, "method": method, "params": params or {}}))
        deadline = time.time() + timeout
        while time.time() < deadline:
            raw = self.ws.recv()
            data = json.loads(raw)
            if data.get("id") == mid:
                if "error" in data:
                    raise RuntimeError(f"{method}: {data['error']}")
                return data.get("result") or {}
        raise TimeoutError(method)

    def close(self):
        try:
            self.ws.close()
        except Exception:
            pass


def set_viewport(cdp, w, h):
    if w <= 500:
        cdp.call(
            "Emulation.setDeviceMetricsOverride",
            {
                "width": w,
                "height": h,
                "deviceScaleFactor": 1,
                "mobile": True,
            },
        )
    else:
        try:
            cdp.call("Emulation.clearDeviceMetricsOverride")
        except Exception:
            pass
        cdp.call(
            "Emulation.setDeviceMetricsOverride",
            {
                "width": w,
                "height": h,
                "deviceScaleFactor": 1,
                "mobile": False,
            },
        )


def navigate(cdp, url):
    cdp.call("Page.enable")
    cdp.call("Network.enable")
    cdp.call("Page.navigate", {"url": url})
    # wait for load
    deadline = time.time() + 45
    while time.time() < deadline:
        raw = cdp.ws.recv()
        data = json.loads(raw)
        if data.get("method") == "Page.loadEventFired":
            break
    time.sleep(1.2)


def screenshot(cdp, path):
    res = cdp.call("Page.captureScreenshot", {"format": "png", "fromSurface": True})
    data = base64.b64decode(res["data"])
    with open(path, "wb") as f:
        f.write(data)
    return len(data)


def main():
    page = pick_page()
    cdp = CDP(page["webSocketDebuggerUrl"])
    results = []
    try:
        # Discover invite code from dashboard first if possible.
        invite_code = None
        for name, url, w, h in SHOTS:
            set_viewport(cdp, w, h)
            navigate(cdp, url)
            # After D-03, try to scrape invite code from page.
            if name.startswith("D-03"):
                ev = cdp.call(
                    "Runtime.evaluate",
                    {
                        "expression": "(() => { const el = document.querySelector('[data-mhc-copy]'); return el ? (el.getAttribute('data-mhc-copy')||'') : ''; })()",
                        "returnByValue": True,
                    },
                )
                val = (ev.get("result") or {}).get("value") or ""
                if "/bp/" in val:
                    invite_code = val.rstrip("/").split("/bp/")[-1].split("?")[0].upper()
            path = os.path.join(OUT, f"{name}.png")
            size = screenshot(cdp, path)
            with open(path + ".url.txt", "w", encoding="utf-8") as f:
                f.write(url + "\n")
            results.append({"name": name, "url": url, "bytes": size, "w": w})
            print(f"OK {name} {size}b")

        # P-02 valid + invalid + guest-ish checks
        if invite_code:
            for name, path_url, w, h in [
                ("P-02-1440", f"{BASE}/bp/{invite_code}/", 1440, 900),
                ("P-02-375", f"{BASE}/bp/{invite_code}/", 375, 812),
                ("P-02-bad-1440", f"{BASE}/bp/DR-BADXX/", 1440, 900),
                ("P-02-bad-375", f"{BASE}/bp/DR-BADXX/", 375, 812),
            ]:
                set_viewport(cdp, w, h)
                navigate(cdp, path_url)
                path = os.path.join(OUT, f"{name}.png")
                size = screenshot(cdp, path)
                with open(path + ".url.txt", "w", encoding="utf-8") as f:
                    f.write(path_url + "\n")
                results.append({"name": name, "url": path_url, "bytes": size, "w": w, "code": invite_code})
                print(f"OK {name} {size}b code={invite_code}")
        else:
            print("WARN no invite_code discovered")

        # Functional: toggle available via REST from page context
        set_viewport(cdp, 1440, 900)
        navigate(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard")
        ev = cdp.call(
            "Runtime.evaluate",
            {
                "expression": """
(async () => {
  const cfg = window.mhcPublic || {};
  if (!cfg.restUrl || !cfg.restNonce) return {ok:false, err:'no mhcPublic'};
  const before = !!document.querySelector('[data-mhc-accept]')?.classList.contains('is-on');
  const r = await fetch(cfg.restUrl.replace(/\\/$/,'') + '/doctor/me/available', {
    method: 'POST', credentials: 'same-origin',
    headers: {'Content-Type':'application/json','X-WP-Nonce': cfg.restNonce},
    body: JSON.stringify({on: !before})
  });
  const body = await r.json();
  // revert
  await fetch(cfg.restUrl.replace(/\\/$/,'') + '/doctor/me/available', {
    method: 'POST', credentials: 'same-origin',
    headers: {'Content-Type':'application/json','X-WP-Nonce': cfg.restNonce},
    body: JSON.stringify({on: before})
  });
  return {ok: !!body.ok, before, toggledTo: !before, status: r.status, body};
})()
""",
                "awaitPromise": True,
                "returnByValue": True,
            },
        )
        toggle = (ev.get("result") or {}).get("value")
        print("TOGGLE", json.dumps(toggle, ensure_ascii=False))
        path = os.path.join(OUT, "D-03-after-toggle-1440.png")
        screenshot(cdp, path)

        # Security: unauthenticated REST (omit credentials / no nonce)
        ev2 = cdp.call(
            "Runtime.evaluate",
            {
                "expression": """
(async () => {
  const base = (window.mhcPublic && window.mhcPublic.restUrl) || '';
  const r = await fetch(base.replace(/\\/$/,'') + '/doctor/me/available', {
    method: 'POST', credentials: 'omit',
    headers: {'Content-Type':'application/json'},
    body: JSON.stringify({on: true})
  });
  let body = null;
  try { body = await r.json(); } catch(e) { body = await r.text(); }
  return {status: r.status, body};
})()
""",
                "awaitPromise": True,
                "returnByValue": True,
            },
        )
        print("SEC_NO_NONCE", json.dumps((ev2.get("result") or {}).get("value"), ensure_ascii=False))

        # SMS invite once + daily limit
        set_viewport(cdp, 1440, 900)
        navigate(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite")
        ev3 = cdp.call(
            "Runtime.evaluate",
            {
                "expression": """
(async () => {
  const cfg = window.mhcPublic || {};
  const phone = '09120001111';
  const r = await fetch(cfg.restUrl.replace(/\\/$/,'') + '/doctor/me/invite-sms', {
    method: 'POST', credentials: 'same-origin',
    headers: {'Content-Type':'application/json','X-WP-Nonce': cfg.restNonce},
    body: JSON.stringify({phone})
  });
  const body = await r.json();
  // duplicate same day
  const r2 = await fetch(cfg.restUrl.replace(/\\/$/,'') + '/doctor/me/invite-sms', {
    method: 'POST', credentials: 'same-origin',
    headers: {'Content-Type':'application/json','X-WP-Nonce': cfg.restNonce},
    body: JSON.stringify({phone})
  });
  const body2 = await r2.json();
  return {first:{status:r.status, body}, dup:{status:r2.status, body:body2}};
})()
""",
                "awaitPromise": True,
                "returnByValue": True,
            },
        )
        print("SMS", json.dumps((ev3.get("result") or {}).get("value"), ensure_ascii=False))
        path = os.path.join(OUT, "D-07-after-sms-1440.png")
        screenshot(cdp, path)

        # Hit daily limit with distinct numbers (fill to 10 if needed)
        ev4 = cdp.call(
            "Runtime.evaluate",
            {
                "expression": """
(async () => {
  const cfg = window.mhcPublic || {};
  const out = [];
  for (let i = 0; i < 12; i++) {
    const phone = '0912333' + String(1000 + i).slice(-4);
    const r = await fetch(cfg.restUrl.replace(/\\/$/,'') + '/doctor/me/invite-sms', {
      method: 'POST', credentials: 'same-origin',
      headers: {'Content-Type':'application/json','X-WP-Nonce': cfg.restNonce},
      body: JSON.stringify({phone})
    });
    const body = await r.json();
    out.push({i, phone, status:r.status, ok:!!body.ok, msg:(body.error&&body.error.message)||(body.data&&body.data.message)||'', sent: body.data && body.data.sent, limit: body.data && body.data.limit});
    if (body.data && body.data.sent >= (body.data.limit||10) && !body.ok) break;
  }
  return out;
})()
""",
                "awaitPromise": True,
                "returnByValue": True,
            },
        )
        print("SMS_BURST", json.dumps((ev4.get("result") or {}).get("value"), ensure_ascii=False))
        path = os.path.join(OUT, "D-07-at-limit-1440.png")
        navigate(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite")
        time.sleep(0.8)
        screenshot(cdp, path)

        # SMS log admin page
        set_viewport(cdp, 1440, 900)
        navigate(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-settings")
        path = os.path.join(OUT, "admin-sms-settings-1440.png")
        screenshot(cdp, path)

        # Regression shells
        for name, url in [
            ("P-01-1440", f"{BASE}/bp-club/"),
            ("doctor-profile-1440", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=profile"),
        ]:
            set_viewport(cdp, 1440, 900)
            navigate(cdp, url)
            path = os.path.join(OUT, f"{name}.png")
            screenshot(cdp, path)
            print(f"OK {name}")

        with open(os.path.join(OUT, "e2e-evidence.json"), "w", encoding="utf-8") as f:
            json.dump({"invite_code": invite_code, "shots": results, "toggle": toggle}, f, ensure_ascii=False, indent=2)

    finally:
        cdp.close()


if __name__ == "__main__":
    main()
