# Phase 03 focused CDP: activate doctor, shoot D-03/D-07/P-02, SMS limit, security.
import base64
import json
import os
import time
import urllib.request
from websocket import create_connection

OUT = os.path.dirname(__file__)
PORT = int(os.environ.get("MHC_CDP_PORT", "9533"))
BASE = "https://develop.medyarco.com"


def http_json(path):
    with urllib.request.urlopen(f"http://127.0.0.1:{PORT}{path}", timeout=15) as r:
        return json.loads(r.read().decode())


def pick_page():
    pages = [t for t in http_json("/json/list") if t.get("type") == "page" and "devtools://" not in t.get("url", "")]
    # Prefer existing develop tab.
    for p in pages:
        if "develop.medyarco.com" in p.get("url", ""):
            return p
    if not pages:
        raise SystemExit("no page")
    return pages[0]


class CDP:
    def __init__(self, ws_url):
        self.ws = create_connection(ws_url, timeout=90)
        self.n = 0

    def call(self, method, params=None, timeout=90):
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

    def eval(self, expression, await_promise=False):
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


def goto(cdp, url):
    cdp.call("Page.enable")
    cdp.call("Page.navigate", {"url": url})
    end = time.time() + 40
    while time.time() < end:
        data = json.loads(cdp.ws.recv())
        if data.get("method") == "Page.loadEventFired":
            break
    time.sleep(1.0)


def shot(cdp, name):
    data = base64.b64decode(cdp.call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"])
    path = os.path.join(OUT, f"{name}.png")
    with open(path, "wb") as f:
        f.write(data)
    print(f"SHOT {name} {len(data)}")
    return path


def main():
    page = pick_page()
    cdp = CDP(page["webSocketDebuggerUrl"])
    evidence = {}
    try:
        cdp.call("Runtime.enable")
        viewport(cdp, 1440, 900)

        # Admin: open doctors list, find invite code, activate if suspended.
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-doctors")
        shot(cdp, "admin-doctors-1440")
        info = cdp.eval(
            """
(() => {
  const rows = [...document.querySelectorAll('table.wp-list-table tbody tr')];
  const out = [];
  for (const tr of rows) {
    const t = tr.innerText || '';
    const link = tr.querySelector('a[href*="doctor="]');
    const href = link ? link.href : '';
    const m = href.match(/doctor=(\\d+)/);
    const code = (t.match(/DR-[A-Z0-9]+/) || [''])[0];
    const status = /تعلیق/.test(t) ? 'suspended' : (/تأیید|تایید/.test(t) ? 'approved' : 'other');
    out.push({id: m ? m[1] : '', code, status, href, text: t.slice(0,120)});
  }
  return out;
})()
"""
        )
        print("DOCTORS", json.dumps(info, ensure_ascii=False))
        evidence["doctors"] = info
        doctor = None
        if isinstance(info, list):
            for row in info:
                if row.get("code"):
                    doctor = row
                    break
            if not doctor and info:
                doctor = info[0]
        if not doctor:
            raise SystemExit("no doctor row")

        # Open review/edit and activate if needed.
        doc_id = doctor.get("id") or "1"
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-doctors&doctor={doc_id}")
        # try alternate apps page
        html = cdp.eval("document.body && document.body.innerText.slice(0,500)")
        if not html or "پزشک" not in str(html):
            goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-doctor-apps&doctor={doc_id}")
        shot(cdp, "admin-doctor-review-1440")
        act = cdp.eval(
            """
(() => {
  const buttons = [...document.querySelectorAll('button, a.button, input[type=submit]')];
  const labels = buttons.map(b => (b.innerText || b.value || '').trim());
  const activate = buttons.find(b => /فعال/.test(b.innerText || b.value || ''));
  if (activate) { activate.click(); return {clicked:true, labels}; }
  return {clicked:false, labels};
})()
"""
        )
        print("ACTIVATE_CLICK", json.dumps(act, ensure_ascii=False))
        time.sleep(1.5)
        # If form submit needed
        if act and act.get("clicked"):
            time.sleep(2)
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-doctors")
        info2 = cdp.eval(
            """
(() => {
  const t = document.body.innerText;
  const code = (t.match(/DR-[A-Z0-9]+/) || [''])[0];
  return {code, hasSuspend: /تعلیق/.test(t), hasApproved: /تأییدشده|تاییدشده|تأیید شده/.test(t), snippet: t.slice(0,800)};
})()
"""
        )
        print("AFTER_ACTIVATE", json.dumps(info2, ensure_ascii=False)[:1000])
        code = (info2 or {}).get("code") or doctor.get("code") or ""
        evidence["invite_code"] = code

        # D-03 / D-07
        for name, url, w, h in [
            ("D-03-1440", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard", 1440, 900),
            ("D-03-375", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard", 375, 812),
            ("D-07-1440", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite", 1440, 900),
            ("D-07-375", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite", 375, 812),
        ]:
            viewport(cdp, w, h)
            goto(cdp, url)
            with open(os.path.join(OUT, f"{name}.png.url.txt"), "w", encoding="utf-8") as f:
                f.write(url + "\n")
            shot(cdp, name)
            if name == "D-03-1440":
                scrape = cdp.eval(
                    """
(() => ({
  title: document.title,
  hasAccept: !!document.querySelector('[data-mhc-accept]'),
  acceptOn: !!document.querySelector('[data-mhc-accept].is-on'),
  copy: (document.querySelector('[data-mhc-copy]')||{}).getAttribute?.('data-mhc-copy') || '',
  welcome: (document.querySelector('.bp-welcome h2')||{}).innerText || '',
  mhcPublic: !!(window.mhcPublic && window.mhcPublic.restUrl),
  bodyStart: (document.body.innerText||'').slice(0,300)
}))()
"""
                )
                print("D03", json.dumps(scrape, ensure_ascii=False))
                evidence["d03"] = scrape
                if scrape and scrape.get("copy") and "/bp/" in scrape["copy"]:
                    code = scrape["copy"].rstrip("/").split("/bp/")[-1].split("?")[0].upper()
                    evidence["invite_code"] = code

        # Toggle switch via UI click + REST persistence check
        viewport(cdp, 1440, 900)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard")
        toggle = cdp.eval(
            """
(async () => {
  const btn = document.querySelector('[data-mhc-accept]');
  const cfg = window.mhcPublic || {};
  if (!btn || !cfg.restUrl) return {ok:false, err:'missing'};
  const before = btn.classList.contains('is-on');
  btn.click();
  await new Promise(r => setTimeout(r, 1200));
  const mid = btn.classList.contains('is-on');
  // refresh state from server by toggling REST read via post same value
  const r = await fetch(cfg.restUrl.replace(/\\/$/,'') + '/doctor/me/available', {
    method:'POST', credentials:'same-origin',
    headers:{'Content-Type':'application/json','X-WP-Nonce':cfg.restNonce},
    body: JSON.stringify({on: mid})
  });
  const body = await r.json();
  return {ok:!!body.ok, before, mid, body};
})()
""",
            await_promise=True,
        )
        print("TOGGLE_UI", json.dumps(toggle, ensure_ascii=False))
        evidence["toggle"] = toggle
        shot(cdp, "D-03-after-toggle-1440")
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard")
        shot(cdp, "D-03-after-refresh-1440")
        persist = cdp.eval("!!document.querySelector('[data-mhc-accept].is-on')")
        evidence["toggle_persist"] = persist
        print("TOGGLE_PERSIST", persist)

        # Security
        sec = cdp.eval(
            """
(async () => {
  const base = (window.mhcPublic||{}).restUrl || '';
  const r = await fetch(base.replace(/\\/$/,'') + '/doctor/me/available', {
    method:'POST', credentials:'omit',
    headers:{'Content-Type':'application/json'},
    body: JSON.stringify({on:false})
  });
  let body;
  try { body = await r.json(); } catch(e) { body = String(e); }
  return {status:r.status, body};
})()
""",
            await_promise=True,
        )
        print("SEC", json.dumps(sec, ensure_ascii=False))
        evidence["sec_no_auth"] = sec

        # SMS invite + duplicate + fill to limit
        viewport(cdp, 1440, 900)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite")
        sms = cdp.eval(
            """
(async () => {
  const cfg = window.mhcPublic || {};
  if (!cfg.restUrl) return {ok:false, err:'no rest'};
  const results = [];
  for (let i = 0; i < 12; i++) {
    const phone = '0912444' + String(1000 + i).slice(-4);
    const r = await fetch(cfg.restUrl.replace(/\\/$/,'') + '/doctor/me/invite-sms', {
      method:'POST', credentials:'same-origin',
      headers:{'Content-Type':'application/json','X-WP-Nonce':cfg.restNonce},
      body: JSON.stringify({phone})
    });
    const body = await r.json();
    results.push({i, phone, status:r.status, ok:!!body.ok, msg:(body.error&&body.error.message)||(body.data&&body.data.message)||'', sent:body.data&&body.data.sent, limit:body.data&&body.data.limit});
    if (!body.ok && body.data && body.data.sent >= (body.data.limit||10)) break;
  }
  // duplicate of first
  const dupPhone = '09124441000';
  const r2 = await fetch(cfg.restUrl.replace(/\\/$/,'') + '/doctor/me/invite-sms', {
    method:'POST', credentials:'same-origin',
    headers:{'Content-Type':'application/json','X-WP-Nonce':cfg.restNonce},
    body: JSON.stringify({phone: dupPhone})
  });
  const body2 = await r2.json();
  return {burst: results, dup: {status:r2.status, ok:!!body2.ok, msg:(body2.error&&body2.error.message)||'', data:body2.data}};
})()
""",
            await_promise=True,
        )
        print("SMS", json.dumps(sms, ensure_ascii=False)[:2000])
        evidence["sms"] = sms
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite")
        shot(cdp, "D-07-at-limit-1440")
        viewport(cdp, 375, 812)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite")
        shot(cdp, "D-07-at-limit-375")

        code = evidence.get("invite_code") or ""
        if code:
            for name, url, w, h in [
                ("P-02-1440", f"{BASE}/bp/{code}/", 1440, 900),
                ("P-02-375", f"{BASE}/bp/{code}/", 375, 812),
                ("P-02-bad-1440", f"{BASE}/bp/DR-ZZZZZ/", 1440, 900),
                ("P-02-bad-375", f"{BASE}/bp/DR-ZZZZZ/", 375, 812),
            ]:
                viewport(cdp, w, h)
                goto(cdp, url)
                with open(os.path.join(OUT, f"{name}.png.url.txt"), "w", encoding="utf-8") as f:
                    f.write(url + "\n")
                shot(cdp, name)
                if name.startswith("P-02-1440"):
                    evidence["p02"] = cdp.eval(
                        "({title:document.title, text:(document.body.innerText||'').slice(0,400), cookie:document.cookie.includes('mhc_ref')})"
                    )
                    print("P02", json.dumps(evidence["p02"], ensure_ascii=False))

        # Suspend then check invite link polite fail (A-02-1)
        viewport(cdp, 1440, 900)
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-doctors&doctor={doc_id}")
        html = cdp.eval("document.body && document.body.innerText.slice(0,200)")
        if not html or "پزشک" not in str(html):
            goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-doctor-apps&doctor={doc_id}")
        sus = cdp.eval(
            """
(() => {
  const b = [...document.querySelectorAll('button, a.button, input[type=submit]')].find(x => /تعلیق/.test(x.innerText||x.value||''));
  if (b) { b.click(); return true; }
  return false;
})()
"""
        )
        print("SUSPEND_CLICK", sus)
        time.sleep(2)
        if code:
            viewport(cdp, 1440, 900)
            goto(cdp, f"{BASE}/bp/{code}/")
            shot(cdp, "P-02-suspended-1440")
            evidence["p02_suspended"] = cdp.eval("(document.body.innerText||'').slice(0,400)")
            print("P02_SUSP", evidence["p02_suspended"])
            # Reactivate for leaving site usable
            goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-doctors&doctor={doc_id}")
            cdp.eval(
                """
(() => {
  const b = [...document.querySelectorAll('button, a.button, input[type=submit]')].find(x => /فعال/.test(x.innerText||x.value||''));
  if (b) b.click();
  return !!b;
})()
"""
            )
            time.sleep(1.5)

        # SMS log
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-settings")
        shot(cdp, "admin-sms-settings-1440")
        # Try to open SMS tab if present
        cdp.eval(
            """
(() => {
  const t = [...document.querySelectorAll('a,button,.nav-tab')].find(x => /پیامک|SMS|sms/i.test(x.innerText||''));
  if (t) t.click();
  return !!(t);
})()
"""
        )
        time.sleep(0.8)
        shot(cdp, "admin-sms-log-1440")
        evidence["sms_log_snip"] = cdp.eval("(document.body.innerText||'').slice(0,1500)")

        # Regression
        for name, url in [
            ("home-1440", f"{BASE}/"),
            ("wp-admin-1440", f"{BASE}/wp-admin/"),
            ("P-01-1440", f"{BASE}/bp-club/"),
            ("doctor-profile-1440", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=profile"),
        ]:
            viewport(cdp, 1440, 900)
            goto(cdp, url)
            shot(cdp, name)

        with open(os.path.join(OUT, "e2e-evidence.json"), "w", encoding="utf-8") as f:
            json.dump(evidence, f, ensure_ascii=False, indent=2)
        print("DONE")
    finally:
        cdp.close()


if __name__ == "__main__":
    main()
