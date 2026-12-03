import base64, json, os, time, urllib.request
from websocket import create_connection

OUT = os.path.dirname(__file__)
PORT = int(os.environ.get("MHC_CDP_PORT", "9533"))
BASE = "https://develop.medyarco.com"


def pick():
    pages = json.loads(urllib.request.urlopen(f"http://127.0.0.1:{PORT}/json/list", timeout=10).read())
    for p in pages:
        if p.get("type") == "page" and "develop.medyarco.com" in p.get("url", ""):
            return p
    raise SystemExit("no page")


class CDP:
    def __init__(self, url):
        self.ws = create_connection(url, timeout=90)
        self.n = 0

    def call(self, method, params=None):
        self.n += 1
        mid = self.n
        self.ws.send(json.dumps({"id": mid, "method": method, "params": params or {}}))
        while True:
            d = json.loads(self.ws.recv())
            if d.get("id") == mid:
                if "error" in d:
                    raise RuntimeError(d["error"])
                return d.get("result") or {}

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
    time.sleep(1.2)


def shot(cdp, name, url=None):
    data = base64.b64decode(cdp.call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"])
    open(os.path.join(OUT, f"{name}.png"), "wb").write(data)
    if url:
        open(os.path.join(OUT, f"{name}.png.url.txt"), "w", encoding="utf-8").write(url + "\n")
    print("SHOT", name, len(data))


def main():
    cdp = CDP(pick()["webSocketDebuggerUrl"])
    evd = {}
    try:
        cdp.call("Runtime.enable")
        viewport(cdp, 1440, 900)
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-doctors")
        forms = cdp.ev(
            """([...document.querySelectorAll('form')].map(f => {
  const a = f.querySelector('input[name=action]');
  const id = f.querySelector('input[name=doctor_id]');
  const btn = f.querySelector('input[type=submit],button');
  return {action: a && a.value, id: id && id.value, btn: btn && (btn.value||btn.innerText||'')};
}))"""
        )
        print("FORMS", json.dumps(forms, ensure_ascii=False))
        # Submit reinstate if present, else noop
        did = cdp.ev(
            """(() => {
  const form = [...document.querySelectorAll('form')].find(f => {
    const a = f.querySelector('input[name=action]');
    return a && a.value === 'mhc_doctor_reinstate';
  });
  if (!form) return {ok:false};
  // Bypass confirm listeners by cloning native submit
  HTMLFormElement.prototype.submit.call(form);
  return {ok:true};
})()"""
        )
        print("REINSTATE", did)
        time.sleep(3)
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-doctors")
        status = cdp.ev(
            """(() => {
  const wrap = (document.querySelector('.wrap')||{}).innerText || '';
  const rows = [...document.querySelectorAll('table.widefat tbody tr')].map(tr => tr.innerText.replace(/\\s+/g,' ').trim());
  const forms = [...document.querySelectorAll('form')].map(f => {
    const a = f.querySelector('input[name=action]');
    return a && a.value;
  });
  return {rows, forms, codes: wrap.match(/DR-[A-Z0-9]+/g)||[]};
})()"""
        )
        print("STATUS", json.dumps(status, ensure_ascii=False))
        evd["status"] = status
        code = ((status or {}).get("codes") or ["DR-W998B"])[0]

        # If still suspended, try admin-post with extracted nonce via fetch
        still = status and status.get("forms") and "mhc_doctor_reinstate" in status.get("forms")
        if still:
            print("Still suspended; trying fetch reinstate")
            fr = cdp.ev(
                """(async () => {
  const form = [...document.querySelectorAll('form')].find(f => {
    const a = f.querySelector('input[name=action]');
    return a && a.value === 'mhc_doctor_reinstate';
  });
  if (!form) return {ok:false, err:'no form'};
  const fd = new FormData(form);
  const r = await fetch(form.action, {method:'POST', body:fd, credentials:'same-origin', redirect:'follow'});
  return {ok:true, status:r.status, url:r.url};
})()""",
                True,
            )
            print("FETCH_REINSTATE", fr)
            time.sleep(1)
            goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-doctors")
            status = cdp.ev(
                """({rows:[...document.querySelectorAll('table.widefat tbody tr')].map(tr=>tr.innerText.replace(/\\s+/g,' ').trim()), forms:[...document.querySelectorAll('form')].map(f=>(f.querySelector('input[name=action]')||{}).value)})"""
            )
            print("STATUS2", json.dumps(status, ensure_ascii=False))

        # Dashboard
        for name, url, w, h in [
            ("D-03-1440", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard", 1440, 900),
            ("D-03-375", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard", 375, 812),
            ("D-07-1440", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite", 1440, 900),
            ("D-07-375", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite", 375, 812),
        ]:
            viewport(cdp, w, h)
            goto(cdp, url)
            shot(cdp, name, url)
            if name.endswith("1440"):
                info = cdp.ev(
                    """({
  suspended:/تعلیق/.test(document.body.innerText||''),
  welcome:(document.querySelector('.bp-welcome h2')||{}).innerText||'',
  hasAccept:!!document.querySelector('[data-mhc-accept]'),
  copy:(document.querySelector('[data-mhc-copy]') && document.querySelector('[data-mhc-copy]').getAttribute('data-mhc-copy'))||'',
  quota:(document.querySelector('[data-mhc-quota-text]')||{}).innerText||'',
  text:(document.body.innerText||'').slice(0,220)
})"""
                )
                print(name, json.dumps(info, ensure_ascii=False))
                evd[name] = info
                if info and info.get("copy") and "/bp/" in info["copy"]:
                    code = info["copy"].rstrip("/").split("/bp/")[-1].split("?")[0].upper()

        # If still suspended after reinstate attempts, abort remaining with note
        if evd.get("D-03-1440", {}).get("suspended") and not evd.get("D-03-1440", {}).get("hasAccept"):
            print("ABORT still suspended")
            open(os.path.join(OUT, "e2e-evidence.json"), "w", encoding="utf-8").write(json.dumps(evd, ensure_ascii=False, indent=2))
            return

        # Toggle + SMS + P-02
        viewport(cdp, 1440, 900)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard")
        tog = cdp.ev(
            """(async () => {
  const btn = document.querySelector('[data-mhc-accept]');
  const cfg = window.mhcPublic || {};
  if (!btn) return {ok:false, err:'no btn'};
  const before = btn.classList.contains('is-on');
  btn.click();
  await new Promise(r => setTimeout(r, 1600));
  return {ok:true, before, after:btn.classList.contains('is-on')};
})()""",
            True,
        )
        print("TOGGLE", tog)
        evd["toggle"] = tog
        shot(cdp, "D-03-after-toggle-1440")
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard")
        evd["toggle_persist"] = cdp.ev("!!document.querySelector('[data-mhc-accept].is-on')")
        print("PERSIST", evd["toggle_persist"])
        shot(cdp, "D-03-after-refresh-1440")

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

        goto(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite")
        sms = cdp.ev(
            """(async () => {
  const cfg = window.mhcPublic || {};
  const results = [];
  for (let i = 0; i < 12; i++) {
    const phone = '0912666' + String(1000 + i).slice(-4);
    const r = await fetch(cfg.restUrl.replace(/\\/$/,'') + '/doctor/me/invite-sms', {
      method:'POST', credentials:'same-origin',
      headers:{'Content-Type':'application/json','X-WP-Nonce':cfg.restNonce},
      body: JSON.stringify({phone})
    });
    const body = await r.json();
    results.push({i, phone, status:r.status, ok:!!body.ok, msg:(body.error&&body.error.message)||(body.data&&body.data.message)||'', sent:body.data&&body.data.sent, limit:body.data&&body.data.limit});
    if (!body.ok && ((body.data&&body.data.sent)||0) >= ((body.data&&body.data.limit)||10)) break;
  }
  const phone = results[0] ? results[0].phone : '09126661000';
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
        shot(cdp, "D-07-at-limit-1440")
        viewport(cdp, 375, 812)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite")
        shot(cdp, "D-07-at-limit-375")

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
                    "({text:(document.body.innerText||'').slice(0,400), cookie:document.cookie.indexOf('mhc_ref')>=0, ok:/تأییدشده|تاییدشده/.test(document.body.innerText||'')})"
                )
                print("P02", p02)
                evd["p02"] = p02

        # Suspend and verify polite fail, then reinstate
        viewport(cdp, 1440, 900)
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-doctors")
        cdp.ev(
            """(() => {
  const form = [...document.querySelectorAll('form')].find(f => (f.querySelector('input[name=action]')||{}).value==='mhc_doctor_suspend');
  if (form) HTMLFormElement.prototype.submit.call(form);
  return !!form;
})()"""
        )
        time.sleep(2.5)
        goto(cdp, f"{BASE}/bp/{code}/")
        shot(cdp, "P-02-suspended-1440", f"{BASE}/bp/{code}/")
        evd["p02_suspended"] = cdp.ev("(document.body.innerText||'').slice(0,350)")
        print("P02_SUSP", evd["p02_suspended"])
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-doctors")
        cdp.ev(
            """(() => {
  const form = [...document.querySelectorAll('form')].find(f => (f.querySelector('input[name=action]')||{}).value==='mhc_doctor_reinstate');
  if (form) HTMLFormElement.prototype.submit.call(form);
  return !!form;
})()"""
        )
        time.sleep(2)

        viewport(cdp, 1440, 900)
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-settings")
        shot(cdp, "admin-sms-settings-1440")
        cdp.ev(
            "(() => { const t=[...document.querySelectorAll('a,.nav-tab')].find(x=>/پیامک/.test(x.innerText||'')); if(t) t.click(); return !!t; })()"
        )
        time.sleep(0.7)
        shot(cdp, "admin-sms-log-1440")
        evd["sms_log"] = cdp.ev("(document.body.innerText||'').slice(0,2500)")
        evd["invite_code"] = code

        for name, url in [
            ("home-1440", f"{BASE}/"),
            ("wp-admin-1440", f"{BASE}/wp-admin/"),
            ("doctor-profile-1440", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=profile"),
            ("D-03-final-1440", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard"),
        ]:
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
