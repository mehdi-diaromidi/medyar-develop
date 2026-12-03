# Phase 03 full acceptance on develop via Chrome CDP :9533 (+ guest :9534).
import base64
import json
import os
import shutil
import subprocess
import sys
import tempfile
import time
import urllib.request
from websocket import create_connection

try:
    sys.stdout.reconfigure(encoding="utf-8", line_buffering=True)
except Exception:
    pass

OUT = os.path.dirname(__file__)
PORT = int(os.environ.get("MHC_CDP_PORT", "9533"))
GUEST_PORT = int(os.environ.get("MHC_CDP_GUEST_PORT", "9534"))
BASE = "https://develop.medyarco.com"
CHROME = os.environ.get(
    "MHC_CHROME",
    r"C:\Program Files\Google\Chrome\Application\chrome.exe",
)


def http_json(port, path):
    with urllib.request.urlopen(f"http://127.0.0.1:{port}{path}", timeout=15) as r:
        return json.loads(r.read().decode())


def pick_page(port, prefer_host="develop.medyarco.com"):
    pages = [
        t
        for t in http_json(port, "/json/list")
        if t.get("type") == "page" and "devtools://" not in t.get("url", "")
    ]
    for p in pages:
        if prefer_host in p.get("url", ""):
            return p
    if not pages:
        raise SystemExit(f"no page on {port}")
    return pages[0]


class CDP:
    def __init__(self, ws_url):
        self.ws = create_connection(ws_url, timeout=120)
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
                    raise RuntimeError(f"{method}: {data['error']}")
                return data.get("result") or {}
        raise TimeoutError(method)

    def ev(self, expression, await_promise=False):
        params = {"expression": expression, "returnByValue": True}
        if await_promise:
            params["awaitPromise"] = True
        return (self.call("Runtime.evaluate", params).get("result") or {}).get("value")

    def close(self):
        try:
            self.ws.close()
        except Exception:
            pass


def viewport(cdp, w, h):
    if w <= 500:
        cdp.call(
            "Emulation.setDeviceMetricsOverride",
            {"width": w, "height": h, "deviceScaleFactor": 1, "mobile": True},
        )
    else:
        try:
            cdp.call("Emulation.clearDeviceMetricsOverride")
        except Exception:
            pass
        cdp.call(
            "Emulation.setDeviceMetricsOverride",
            {"width": w, "height": h, "deviceScaleFactor": 1, "mobile": False},
        )


def goto(cdp, url, wait=1.2):
    cdp.call("Page.enable")
    cdp.call("Network.enable")
    try:
        cdp.call("Page.navigate", {"url": url})
    except Exception as e:
        print("NAV_ERR", url, e, flush=True)
    end = time.time() + 40
    while time.time() < end:
        try:
            ready = cdp.ev("document.readyState")
        except Exception:
            ready = None
        if ready in ("interactive", "complete"):
            # Confirm URL roughly matches (allow redirects).
            cur = cdp.ev("location.href") or ""
            if url.split("?")[0].rstrip("/") in str(cur).split("?")[0] or "develop.medyarco.com" in str(cur):
                break
        time.sleep(0.35)
    time.sleep(wait)


def shot(cdp, name, url=None):
    data = base64.b64decode(
        cdp.call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"]
    )
    open(os.path.join(OUT, f"{name}.png"), "wb").write(data)
    if url:
        open(os.path.join(OUT, f"{name}.png.url.txt"), "w", encoding="utf-8").write(url + "\n")
    print("SHOT", name, len(data))


def cookies_named(cdp, name):
    res = cdp.call("Network.getAllCookies")
    return [c for c in (res.get("cookies") or []) if c.get("name") == name]


def submit_admin_action(cdp, action):
    return cdp.ev(
        f"""(() => {{
  const form = [...document.querySelectorAll('form')].find(f => {{
    const a = f.querySelector('input[name=action]');
    return a && a.value === '{action}';
  }});
  if (!form) return false;
  HTMLFormElement.prototype.submit.call(form);
  return true;
}})()"""
    )


def fetch_admin_action(cdp, action):
    return cdp.ev(
        f"""(async () => {{
  const form = [...document.querySelectorAll('form')].find(f => {{
    const a = f.querySelector('input[name=action]');
    return a && a.value === '{action}';
  }});
  if (!form) return {{ok:false, err:'no form'}};
  const fd = new FormData(form);
  const r = await fetch(form.action, {{method:'POST', body:fd, credentials:'same-origin', redirect:'follow'}});
  return {{ok:true, status:r.status, url:r.url}};
}})()""",
        True,
    )


def doctors_status(cdp):
    return cdp.ev(
        """(() => {
  const wrap = (document.querySelector('.wrap')||{}).innerText || '';
  const rows = [...document.querySelectorAll('table.widefat tbody tr, table.wp-list-table tbody tr')]
    .map(tr => tr.innerText.replace(/\\s+/g,' ').trim());
  const forms = [...document.querySelectorAll('form')].map(f => (f.querySelector('input[name=action]')||{}).value);
  return {rows, forms, codes: wrap.match(/DR-[A-Z0-9]+/g)||[], suspended:/تعلیق/.test(wrap)};
})()"""
    )


def ensure_approved(cdp, evd):
    viewport(cdp, 1440, 900)
    goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-doctors")
    shot(cdp, "admin-doctors-1440", f"{BASE}/wp-admin/admin.php?page=mhc-doctors")
    status = doctors_status(cdp)
    print("STATUS0", json.dumps(status, ensure_ascii=False)[:1200])
    evd["status0"] = status
    if status and "mhc_doctor_reinstate" in (status.get("forms") or []):
        print("Reinstating…")
        ok = submit_admin_action(cdp, "mhc_doctor_reinstate")
        print("REINSTATE_SUBMIT", ok)
        time.sleep(2.5)
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-doctors")
        status = doctors_status(cdp)
        if "mhc_doctor_reinstate" in (status.get("forms") or []):
            fr = fetch_admin_action(cdp, "mhc_doctor_reinstate")
            print("REINSTATE_FETCH", fr)
            time.sleep(1.5)
            goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-doctors")
            status = doctors_status(cdp)
    print("STATUS", json.dumps(status, ensure_ascii=False)[:1200])
    evd["status"] = status
    codes = (status or {}).get("codes") or ["DR-W998B"]
    return codes[0]


def guest_p02(code, evd):
    guest_dir = tempfile.mkdtemp(prefix="mhc-guest-")
    proc = None
    try:
        proc = subprocess.Popen(
            [
                CHROME,
                f"--user-data-dir={guest_dir}",
                f"--remote-debugging-port={GUEST_PORT}",
                "--no-first-run",
                "--no-default-browser-check",
                "--disable-extensions",
                f"{BASE}/bp/{code}/",
            ],
            stdout=subprocess.DEVNULL,
            stderr=subprocess.DEVNULL,
        )
        end = time.time() + 30
        while time.time() < end:
            try:
                http_json(GUEST_PORT, "/json/version")
                break
            except Exception:
                time.sleep(0.5)
        else:
            raise SystemExit("guest chrome CDP not up")
        time.sleep(2)
        page = pick_page(GUEST_PORT)
        g = CDP(page["webSocketDebuggerUrl"])
        try:
            g.call("Runtime.enable")
            g.call("Network.enable")
            g.call("Page.enable")
            viewport(g, 1440, 900)
            goto(g, f"{BASE}/bp/{code}/", wait=1.5)
            shot(g, "P-02-guest-1440", f"{BASE}/bp/{code}/")
            info = g.ev(
                """({
  text:(document.body.innerText||'').slice(0,450),
  ok:/تأییدشده|تاییدشده/.test(document.body.innerText||''),
  loggedIn:/wp-admin|پنل|خروج/.test(document.body.innerText||'')
})"""
            )
            refs = cookies_named(g, "mhc_ref")
            guest = {
                "page": info,
                "mhc_ref_count": len(refs),
                "mhc_ref_httponly": bool(refs and refs[0].get("httpOnly")),
                "mhc_ref_sample": (refs[0].get("value", "")[:40] + "…") if refs else "",
            }
            print("GUEST_P02", json.dumps(guest, ensure_ascii=False)[:1500])
            evd["p02_guest"] = guest
        finally:
            g.close()
    finally:
        if proc:
            try:
                proc.terminate()
                proc.wait(timeout=8)
            except Exception:
                try:
                    proc.kill()
                except Exception:
                    pass
        shutil.rmtree(guest_dir, ignore_errors=True)


def main():
    page = pick_page(PORT)
    cdp = CDP(page["webSocketDebuggerUrl"])
    evd = {}
    try:
        cdp.call("Runtime.enable")
        cdp.call("Network.enable")
        cdp.call("Page.enable")

        code = ensure_approved(cdp, evd)

        # D-03 / D-07 shots
        for name, url, w, h in [
            ("D-03-1440", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard", 1440, 900),
            ("D-03-375", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard", 375, 812),
            ("D-07-1440", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite", 1440, 900),
            ("D-07-375", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite", 375, 812),
        ]:
            viewport(cdp, w, h)
            goto(cdp, url)
            shot(cdp, name, url)
            info = cdp.ev(
                """({
  suspended:/تعلیق/.test(document.body.innerText||''),
  welcome:(document.querySelector('.bp-welcome h2')||{}).innerText||'',
  hasAccept:!!document.querySelector('[data-mhc-accept]'),
  acceptOn:!!document.querySelector('[data-mhc-accept].is-on'),
  mhcPublic:!!(window.mhcPublic&&window.mhcPublic.restUrl&&window.mhcPublic.restNonce),
  copy:(document.querySelector('[data-mhc-copy]') && document.querySelector('[data-mhc-copy]').getAttribute('data-mhc-copy'))||'',
  quota:(document.querySelector('[data-mhc-quota-text]')||{}).innerText||'',
  text:(document.body.innerText||'').slice(0,280)
})"""
            )
            print(name, json.dumps(info, ensure_ascii=False))
            evd[name] = info
            if info and info.get("copy") and "/bp/" in info["copy"]:
                code = info["copy"].rstrip("/").split("/bp/")[-1].split("?")[0].upper()

        if evd.get("D-03-1440", {}).get("suspended") and not evd.get("D-03-1440", {}).get("hasAccept"):
            raise SystemExit("doctor still suspended; abort")

        # Toggle: force OFF then ON via UI, persist after refresh, offline revert, storage sync key
        viewport(cdp, 1440, 900)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard")
        # Normalize to known state via REST then UI toggle
        norm = cdp.ev(
            """(async () => {
  const cfg = window.mhcPublic || {};
  const r = await fetch(cfg.restUrl.replace(/\\/$/,'') + '/doctor/me/available', {
    method:'POST', credentials:'same-origin',
    headers:{'Content-Type':'application/json','X-WP-Nonce':cfg.restNonce},
    body: JSON.stringify({on:false})
  });
  const body = await r.json();
  return {status:r.status, body};
})()""",
            True,
        )
        print("NORM_OFF", norm)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard")
        tog = cdp.ev(
            """(async () => {
  const btn = document.querySelector('[data-mhc-accept]');
  if (!btn) return {ok:false, err:'no btn'};
  const before = btn.classList.contains('is-on');
  btn.click();
  await new Promise(r => setTimeout(r, 1800));
  return {
    ok:true,
    before,
    after: btn.classList.contains('is-on'),
    busy: btn.classList.contains('is-busy'),
    sync: localStorage.getItem('mhcDoctorAvailable')
  };
})()""",
            True,
        )
        print("TOGGLE", tog)
        evd["toggle"] = tog
        shot(cdp, "D-03-after-toggle-1440")
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard")
        persist = cdp.ev(
            """({
  on: !!document.querySelector('[data-mhc-accept].is-on'),
  state: (document.querySelector('[data-mhc-accept-state]')||{}).innerText||''
})"""
        )
        print("PERSIST", persist)
        evd["toggle_persist"] = persist
        shot(cdp, "D-03-after-refresh-1440")

        # Offline / navigator.onLine false → revert + error hint
        offline = cdp.ev(
            """(async () => {
  const btn = document.querySelector('[data-mhc-accept]');
  if (!btn) return {ok:false};
  const before = btn.classList.contains('is-on');
  const desc = Object.getOwnPropertyDescriptor(Navigator.prototype, 'onLine')
    || Object.getOwnPropertyDescriptor(navigator, 'onLine');
  Object.defineProperty(navigator, 'onLine', {configurable:true, get:() => false});
  btn.click();
  await new Promise(r => setTimeout(r, 400));
  const after = btn.classList.contains('is-on');
  const hint = (document.querySelector('[data-mhc-accept-hint-text]')||{}).innerText||'';
  const err = !!(document.querySelector('[data-mhc-accept-hint-text].is-error'));
  if (desc) Object.defineProperty(Navigator.prototype, 'onLine', desc);
  else delete navigator.onLine;
  return {before, after, reverted: after===before, hint, err};
})()""",
            True,
        )
        print("OFFLINE", offline)
        evd["toggle_offline"] = offline
        shot(cdp, "D-03-offline-fail-1440")

        # Security: no auth
        sec = cdp.ev(
            """(async () => {
  const base = (window.mhcPublic||{}).restUrl || '';
  const r = await fetch(base.replace(/\\/$/,'') + '/doctor/me/available', {
    method:'POST', credentials:'omit',
    headers:{'Content-Type':'application/json'},
    body: JSON.stringify({on:false})
  });
  let body; try { body = await r.json(); } catch(e) { body = String(e); }
  return {status:r.status, body};
})()""",
            True,
        )
        print("SEC", sec)
        evd["sec"] = sec

        # SMS burst to limit + duplicate
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite")
        sms = cdp.ev(
            """(async () => {
  const cfg = window.mhcPublic || {};
  if (!cfg.restUrl) return {ok:false, err:'no rest'};
  const results = [];
  for (let i = 0; i < 12; i++) {
    const phone = '0912777' + String(1000 + i).slice(-4);
    const r = await fetch(cfg.restUrl.replace(/\\/$/,'') + '/doctor/me/invite-sms', {
      method:'POST', credentials:'same-origin',
      headers:{'Content-Type':'application/json','X-WP-Nonce':cfg.restNonce},
      body: JSON.stringify({phone})
    });
    const body = await r.json();
    results.push({
      i, phone, status:r.status, ok:!!body.ok,
      msg:(body.error&&body.error.message)||(body.data&&body.data.message)||body.message||'',
      sent:body.data&&body.data.sent, limit:body.data&&body.data.limit
    });
    const sent = (body.data&&body.data.sent) || 0;
    const limit = (body.data&&body.data.limit) || 10;
    if (!body.ok && sent >= limit) break;
  }
  const first = results.find(x => x.ok) || results[0];
  const phone = first ? first.phone : '09127771000';
  const r2 = await fetch(cfg.restUrl.replace(/\\/$/,'') + '/doctor/me/invite-sms', {
    method:'POST', credentials:'same-origin',
    headers:{'Content-Type':'application/json','X-WP-Nonce':cfg.restNonce},
    body: JSON.stringify({phone})
  });
  const body2 = await r2.json();
  const okCount = results.filter(x => x.ok).length;
  const last = results[results.length-1] || {};
  return {
    okCount, last, burst: results,
    dup: {status:r2.status, ok:!!body2.ok, msg:(body2.error&&body2.error.message)||(body2.data&&body2.data.message)||'', data:body2.data},
    eleventhRejected: !last.ok && ((last.sent||0) >= (last.limit||10) || /سقف|حد|۱۰|10/.test(last.msg||''))
  };
})()""",
            True,
        )
        print("SMS", json.dumps(sms, ensure_ascii=False)[:3000])
        evd["sms"] = sms
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite")
        shot(cdp, "D-07-at-limit-1440", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite")
        viewport(cdp, 375, 812)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite")
        shot(cdp, "D-07-at-limit-375", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite")
        evd["D-07-at-limit"] = cdp.ev(
            """({
  quota:(document.querySelector('[data-mhc-quota-text]')||{}).innerText||'',
  disabled:!!(document.querySelector('[data-mhc-invite-sms] button[disabled], [data-mhc-invite-submit][disabled]')),
  text:(document.body.innerText||'').slice(0,400)
})"""
        )

        # Logged-in P-02 + cookie via Network API
        for name, url, w, h in [
            ("P-02-1440", f"{BASE}/bp/{code}/", 1440, 900),
            ("P-02-375", f"{BASE}/bp/{code}/", 375, 812),
            ("P-02-bad-1440", f"{BASE}/bp/DR-ZZZZZ/", 1440, 900),
            ("P-02-bad-375", f"{BASE}/bp/DR-ZZZZZ/", 375, 812),
        ]:
            viewport(cdp, w, h)
            goto(cdp, url)
            shot(cdp, name, url)
            if name == "P-02-1440":
                p02 = cdp.ev(
                    "({text:(document.body.innerText||'').slice(0,450), ok:/تأییدشده|تاییدشده/.test(document.body.innerText||'')})"
                )
                refs = cookies_named(cdp, "mhc_ref")
                p02["mhc_ref_count"] = len(refs)
                p02["mhc_ref_httponly"] = bool(refs and refs[0].get("httpOnly"))
                print("P02", json.dumps(p02, ensure_ascii=False))
                evd["p02"] = p02
            if name == "P-02-bad-1440":
                bad = cdp.ev("({text:(document.body.innerText||'').slice(0,350), invalid:/معتبر نیست|فعال نیست/.test(document.body.innerText||'')})")
                print("P02_BAD", bad)
                evd["p02_bad"] = bad

        # Guest P-02 (separate Chrome)
        guest_p02(code, evd)

        # Suspend → polite fail → reinstate
        viewport(cdp, 1440, 900)
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-doctors")
        submit_admin_action(cdp, "mhc_doctor_suspend")
        time.sleep(2.5)
        goto(cdp, f"{BASE}/bp/{code}/")
        shot(cdp, "P-02-suspended-1440", f"{BASE}/bp/{code}/")
        sus = cdp.ev(
            "({text:(document.body.innerText||'').slice(0,400), polite:/معتبر نیست|فعال نیست|لندینگ/.test(document.body.innerText||'')})"
        )
        print("P02_SUSP", sus)
        evd["p02_suspended"] = sus
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-doctors")
        if not submit_admin_action(cdp, "mhc_doctor_reinstate"):
            fetch_admin_action(cdp, "mhc_doctor_reinstate")
        time.sleep(2)
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-doctors")
        evd["status_final"] = doctors_status(cdp)
        print("STATUS_FINAL", json.dumps(evd["status_final"], ensure_ascii=False)[:800])

        # SMS settings + log
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-settings")
        shot(cdp, "admin-sms-settings-1440")
        cdp.ev(
            "(() => { const t=[...document.querySelectorAll('a,.nav-tab')].find(x=>/پیامک|SMS/i.test(x.innerText||'')); if(t){t.click(); return true;} return false; })()"
        )
        time.sleep(1)
        shot(cdp, "admin-sms-log-1440")
        evd["sms_log"] = cdp.ev("(document.body.innerText||'').slice(0,3500)")
        print("SMS_LOG_SNIP", (evd["sms_log"] or "")[:800])

        # Regression + final dashboard
        for name, url in [
            ("home-1440", f"{BASE}/"),
            ("wp-admin-1440", f"{BASE}/wp-admin/"),
            ("P-01-1440", f"{BASE}/bp-club/"),
            ("doctor-profile-1440", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=profile"),
            ("D-03-final-1440", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard"),
        ]:
            viewport(cdp, 1440, 900)
            goto(cdp, url)
            shot(cdp, name, url)

        evd["invite_code"] = code
        open(os.path.join(OUT, "e2e-evidence.json"), "w", encoding="utf-8").write(
            json.dumps(evd, ensure_ascii=False, indent=2)
        )
        print("DONE code=", code)
    finally:
        cdp.close()


if __name__ == "__main__":
    main()
