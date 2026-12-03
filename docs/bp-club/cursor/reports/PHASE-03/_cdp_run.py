import base64, json, os, time, urllib.request
from websocket import create_connection

OUT = os.path.dirname(__file__)
PORT = int(os.environ.get("MHC_CDP_PORT", "9533"))
BASE = "https://develop.medyarco.com"


def pages():
    return json.loads(urllib.request.urlopen(f"http://127.0.0.1:{PORT}/json/list", timeout=10).read())


def pick():
    for p in pages():
        if p.get("type") == "page" and "develop.medyarco.com" in p.get("url", ""):
            return p
    raise SystemExit("no page")


class CDP:
    def __init__(self, url):
        self.ws = create_connection(url, timeout=90)
        self.n = 0

    def call(self, method, params=None, timeout=90):
        self.n += 1
        mid = self.n
        self.ws.send(json.dumps({"id": mid, "method": method, "params": params or {}}))
        end = time.time() + timeout
        while time.time() < end:
            d = json.loads(self.ws.recv())
            if d.get("id") == mid:
                if "error" in d:
                    raise RuntimeError(d["error"])
                return d.get("result") or {}
        raise TimeoutError(method)

    def ev(self, expr, await_promise=False):
        p = {"expression": expr, "returnByValue": True}
        if await_promise:
            p["awaitPromise"] = True
        return (self.call("Runtime.evaluate", p).get("result") or {}).get("value")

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


def goto(cdp, url):
    cdp.call("Page.enable")
    cdp.call("Page.navigate", {"url": url})
    end = time.time() + 45
    while time.time() < end:
        d = json.loads(cdp.ws.recv())
        if d.get("method") == "Page.loadEventFired":
            break
    time.sleep(1.1)


def shot(cdp, name, url=None):
    data = base64.b64decode(cdp.call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"])
    path = os.path.join(OUT, f"{name}.png")
    open(path, "wb").write(data)
    if url:
        open(path + ".url.txt", "w", encoding="utf-8").write(url + "\n")
    print("SHOT", name, len(data))


def main():
    cdp = CDP(pick()["webSocketDebuggerUrl"])
    evd = {}
    try:
        cdp.call("Runtime.enable")
        viewport(cdp, 1440, 900)

        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-doctors")
        docs = cdp.ev(
            """(() => {
  const wrap = document.querySelector('.wrap');
  const text = wrap ? wrap.innerText : '';
  const codes = text.match(/DR-[A-Z0-9]+/g) || [];
  const rows = [...document.querySelectorAll('table.widefat tbody tr')].map(tr => tr.innerText.slice(0,200));
  return {codes, rows, hasActivate:/فعال‌سازی/.test(text), hasSuspend:/^.*تعلیق.*$/m.test(text)};
})()"""
        )
        print("DOCS", json.dumps(docs, ensure_ascii=False))
        evd["docs"] = docs
        code = (docs or {}).get("codes", [None])[0]

        # If suspended, reinstate via form
        if docs and docs.get("hasActivate"):
            cdp.ev(
                """(() => {
  const form = [...document.querySelectorAll('form')].find(f => {
    const a = f.querySelector('input[name=action]');
    return a && a.value === 'mhc_doctor_reinstate';
  });
  if (form) { form.submit(); return true; }
  return false;
})()"""
            )
            time.sleep(2.5)
            goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-doctors")
            docs = cdp.ev(
                "({codes:(document.querySelector('.wrap')||{}).innerText.match(/DR-[A-Z0-9]+/g)||[], text:(document.querySelector('.wrap')||{}).innerText.slice(0,500)})"
            )
            print("REINSTATED", json.dumps(docs, ensure_ascii=False))
            code = (docs or {}).get("codes", [code])[0]
        shot(cdp, "admin-doctors-1440")

        # D-03 / D-07
        for name, url, w, h in [
            ("D-03-1440", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard", 1440, 900),
            ("D-03-375", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard", 375, 812),
            ("D-07-1440", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite", 1440, 900),
            ("D-07-375", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite", 375, 812),
        ]:
            viewport(cdp, w, h)
            goto(cdp, url)
            shot(cdp, name, url)
            if name == "D-03-1440":
                d03 = cdp.ev(
                    """({
  welcome:(document.querySelector('.bp-welcome h2')||{}).innerText||'',
  hasAccept:!!document.querySelector('[data-mhc-accept]'),
  on:!!document.querySelector('[data-mhc-accept].is-on'),
  copy:(document.querySelector('[data-mhc-copy]')||{}).getAttribute && document.querySelector('[data-mhc-copy]').getAttribute('data-mhc-copy') || '',
  mhc:!!(window.mhcPublic&&window.mhcPublic.restUrl),
  text:(document.body.innerText||'').slice(0,250)
})"""
                )
                print("D03", json.dumps(d03, ensure_ascii=False))
                evd["d03"] = d03
                if d03 and d03.get("copy") and "/bp/" in d03["copy"]:
                    code = d03["copy"].rstrip("/").split("/bp/")[-1].split("?")[0].upper()
            if name == "D-07-1440":
                d07 = cdp.ev(
                    """({
  quota:(document.querySelector('[data-mhc-quota-text]')||{}).innerText||'',
  sendDisabled:!!(document.querySelector('[data-mhc-invite-send]')||{}).disabled,
  mhc:!!(window.mhcPublic&&window.mhcPublic.restUrl),
  text:(document.body.innerText||'').slice(0,250)
})"""
                )
                print("D07", json.dumps(d07, ensure_ascii=False))
                evd["d07"] = d07

        evd["invite_code"] = code
        print("CODE", code)

        # Toggle
        viewport(cdp, 1440, 900)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard")
        tog = cdp.ev(
            """(async () => {
  const btn = document.querySelector('[data-mhc-accept]');
  const cfg = window.mhcPublic || {};
  if (!btn || !cfg.restUrl) return {ok:false, err:'missing', hasBtn:!!btn, hasCfg:!!cfg.restUrl};
  const before = btn.classList.contains('is-on');
  btn.click();
  await new Promise(r => setTimeout(r, 1500));
  const mid = btn.classList.contains('is-on');
  return {ok:true, before, mid, busy:btn.classList.contains('is-busy')};
})()""",
            True,
        )
        print("TOGGLE", json.dumps(tog, ensure_ascii=False))
        evd["toggle"] = tog
        shot(cdp, "D-03-after-toggle-1440")
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard")
        persist = cdp.ev("!!document.querySelector('[data-mhc-accept].is-on')")
        evd["toggle_persist"] = persist
        print("PERSIST", persist)
        shot(cdp, "D-03-after-refresh-1440")

        # Security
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
        print("SEC", json.dumps(sec, ensure_ascii=False))
        evd["sec"] = sec

        # SMS burst to limit
        viewport(cdp, 1440, 900)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite")
        sms = cdp.ev(
            """(async () => {
  const cfg = window.mhcPublic || {};
  if (!cfg.restUrl) return {ok:false, err:'no rest'};
  const results = [];
  for (let i = 0; i < 12; i++) {
    const phone = '0912555' + String(1000 + i).slice(-4);
    const r = await fetch(cfg.restUrl.replace(/\\/$/,'') + '/doctor/me/invite-sms', {
      method:'POST', credentials:'same-origin',
      headers:{'Content-Type':'application/json','X-WP-Nonce':cfg.restNonce},
      body: JSON.stringify({phone})
    });
    const body = await r.json();
    results.push({i, phone, status:r.status, ok:!!body.ok, msg:(body.error&&body.error.message)||(body.data&&body.data.message)||'', sent:body.data&&body.data.sent, limit:body.data&&body.data.limit});
    if (!body.ok && ((body.data&&body.data.sent)||0) >= ((body.data&&body.data.limit)||10)) break;
  }
  const phone = '09125551000';
  const r2 = await fetch(cfg.restUrl.replace(/\\/$/,'') + '/doctor/me/invite-sms', {
    method:'POST', credentials:'same-origin',
    headers:{'Content-Type':'application/json','X-WP-Nonce':cfg.restNonce},
    body: JSON.stringify({phone})
  });
  const body2 = await r2.json();
  return {burst:results, dup:{status:r2.status, ok:!!body2.ok, msg:(body2.error&&body2.error.message)||'', data:body2.data}};
})()""",
            True,
        )
        print("SMS", json.dumps(sms, ensure_ascii=False)[:2500])
        evd["sms"] = sms
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite")
        shot(cdp, "D-07-at-limit-1440", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite")
        viewport(cdp, 375, 812)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite")
        shot(cdp, "D-07-at-limit-375")

        if code:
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
                        "({text:(document.body.innerText||'').slice(0,450), cookie:document.cookie.indexOf('mhc_ref')>=0, approved:/تأییدشده|تاییدشده/.test(document.body.innerText||'')})"
                    )
                    print("P02", json.dumps(p02, ensure_ascii=False))
                    evd["p02"] = p02

            # Suspend + polite fail
            viewport(cdp, 1440, 900)
            goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-doctors")
            cdp.ev(
                """(() => {
  const form = [...document.querySelectorAll('form')].find(f => {
    const a = f.querySelector('input[name=action]');
    return a && a.value === 'mhc_doctor_suspend';
  });
  if (form) { form.submit(); return true; }
  return false;
})()"""
            )
            time.sleep(2.5)
            goto(cdp, f"{BASE}/bp/{code}/")
            shot(cdp, "P-02-suspended-1440", f"{BASE}/bp/{code}/")
            sus = cdp.ev("(document.body.innerText||'').slice(0,400)")
            print("P02_SUSP", sus)
            evd["p02_suspended"] = sus
            # reinstate
            goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-doctors")
            cdp.ev(
                """(() => {
  const form = [...document.querySelectorAll('form')].find(f => {
    const a = f.querySelector('input[name=action]');
    return a && a.value === 'mhc_doctor_reinstate';
  });
  if (form) { form.submit(); return true; }
  return false;
})()"""
            )
            time.sleep(2)

        # SMS log/settings
        viewport(cdp, 1440, 900)
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-settings")
        shot(cdp, "admin-sms-settings-1440")
        cdp.ev(
            """(() => {
  const t=[...document.querySelectorAll('a,.nav-tab,button')].find(x=>/پیامک|SMS/i.test(x.innerText||''));
  if(t) t.click();
  return !!t;
})()"""
        )
        time.sleep(0.8)
        shot(cdp, "admin-sms-log-1440")
        evd["sms_log"] = cdp.ev("(document.body.innerText||'').slice(0,2000)")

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

        open(os.path.join(OUT, "e2e-evidence.json"), "w", encoding="utf-8").write(
            json.dumps(evd, ensure_ascii=False, indent=2)
        )
        print("DONE")
    finally:
        cdp.close()


if __name__ == "__main__":
    main()
