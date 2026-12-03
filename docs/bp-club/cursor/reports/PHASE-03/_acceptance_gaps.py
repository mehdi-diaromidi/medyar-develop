# Fill Phase 03 evidence gaps: SMS 11th reject, suspended landing text, SMS log texts.
import json
import os
import time
import urllib.request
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
        self.ws = create_connection(url, timeout=120)
        self.n = 0

    def call(self, method, params=None, timeout=120):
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

    def ev(self, expr, await_promise=False, timeout=120):
        p = {"expression": expr, "returnByValue": True}
        if await_promise:
            p["awaitPromise"] = True
        # Increase await timeout via Runtime
        return (self.call("Runtime.evaluate", p, timeout=timeout).get("result") or {}).get("value")

    def close(self):
        try:
            self.ws.close()
        except Exception:
            pass


def goto(cdp, url):
    cdp.call("Page.enable")
    cdp.call("Page.navigate", {"url": url})
    end = time.time() + 40
    while time.time() < end:
        ready = cdp.ev("document.readyState")
        if ready in ("interactive", "complete"):
            break
        time.sleep(0.3)
    time.sleep(1.0)


def main():
    path = os.path.join(OUT, "e2e-evidence.json")
    evd = json.load(open(path, encoding="utf-8"))
    code = evd.get("invite_code") or "DR-W998B"
    cdp = CDP(pick()["webSocketDebuggerUrl"])
    try:
        cdp.call("Runtime.enable")

        # SMS: one more invite while already at limit + optional invalid phone
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite")
        sms = cdp.ev(
            """(async () => {
  const cfg = window.mhcPublic || {};
  const quota = (document.querySelector('[data-mhc-quota-text]')||{}).innerText || '';
  const phone = '0912888' + String(Date.now()).slice(-4);
  const r = await fetch(cfg.restUrl.replace(/\\/$/,'') + '/doctor/me/invite-sms', {
    method:'POST', credentials:'same-origin',
    headers:{'Content-Type':'application/json','X-WP-Nonce':cfg.restNonce},
    body: JSON.stringify({phone})
  });
  const body = await r.json();
  // duplicate of a known used prefix if possible
  const r2 = await fetch(cfg.restUrl.replace(/\\/$/,'') + '/doctor/me/invite-sms', {
    method:'POST', credentials:'same-origin',
    headers:{'Content-Type':'application/json','X-WP-Nonce':cfg.restNonce},
    body: JSON.stringify({phone:'09127771000'})
  });
  const body2 = await r2.json();
  return {
    quotaBefore: quota,
    eleventh: {
      phone, status:r.status, ok:!!body.ok,
      msg:(body.error&&body.error.message)||(body.data&&body.data.message)||body.message||'',
      data:body.data||null
    },
    dupOrLimit: {
      status:r2.status, ok:!!body2.ok,
      msg:(body2.error&&body2.error.message)||(body2.data&&body2.data.message)||body2.message||'',
      data:body2.data||null
    }
  };
})()""",
            True,
            timeout=90,
        )
        print("SMS_GAP", json.dumps(sms, ensure_ascii=False))
        evd["sms"] = sms

        # Suspend + scrape polite fail reliably
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-doctors")
        did = cdp.ev(
            """(() => {
  const form = [...document.querySelectorAll('form')].find(f => (f.querySelector('input[name=action]')||{}).value==='mhc_doctor_suspend');
  if (!form) return false;
  HTMLFormElement.prototype.submit.call(form);
  return true;
})()"""
        )
        print("SUSPEND", did)
        time.sleep(2.5)
        goto(cdp, f"{BASE}/bp/{code}/")
        sus = cdp.ev(
            """({
  title: document.title,
  text: (document.body.innerText||'').slice(0,500),
  polite: /معتبر نیست|فعال نیست|لندینگ/.test(document.body.innerText||'')
})"""
        )
        print("P02_SUSP", json.dumps(sus, ensure_ascii=False))
        evd["p02_suspended"] = sus
        # reinstate
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-doctors")
        cdp.ev(
            """(() => {
  const form = [...document.querySelectorAll('form')].find(f => (f.querySelector('input[name=action]')||{}).value==='mhc_doctor_reinstate');
  if (!form) return false;
  HTMLFormElement.prototype.submit.call(form);
  return true;
})()"""
        )
        time.sleep(2)

        # SMS log page — try both settings tabs and dedicated query if any
        for url in [
            f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=sms",
            f"{BASE}/wp-admin/admin.php?page=mhc-settings",
        ]:
            goto(cdp, url)
            cdp.ev(
                "(() => { const t=[...document.querySelectorAll('a,.nav-tab')].find(x=>/پیامک|لاگ|SMS/i.test(x.innerText||'')); if(t) t.click(); return true; })()"
            )
            time.sleep(0.8)
            text = cdp.ev("(document.body && document.body.innerText || '').slice(0,4000)")
            if text and ("patient_invited" in text or "دعوت" in text or "پیامک" in text):
                evd["sms_log"] = text
                print("SMS_LOG_OK", text[:600])
                break
        else:
            evd["sms_log"] = cdp.ev("(document.body && document.body.innerText || '').slice(0,4000)")
            print("SMS_LOG_FALLBACK", (evd["sms_log"] or "")[:600])

        # Toggle sync proof: set storage and confirm paint path exists
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard")
        sync = cdp.ev(
            """(async () => {
  const btn = document.querySelector('[data-mhc-accept]');
  const before = btn && btn.classList.contains('is-on');
  // Simulate other-tab sync to opposite value
  const next = before ? '0' : '1';
  localStorage.setItem('mhcDoctorAvailable', JSON.stringify({on: next, at: Date.now()}));
  window.dispatchEvent(new StorageEvent('storage', {key:'mhcDoctorAvailable', newValue: JSON.stringify({on: next, at: Date.now()})}));
  await new Promise(r => setTimeout(r, 300));
  const after = btn && btn.classList.contains('is-on');
  return {before, after, expectedOn: next==='1', synced: after === (next==='1')};
})()""",
            True,
        )
        print("TAB_SYNC", sync)
        evd["toggle_tab_sync"] = sync

        open(path, "w", encoding="utf-8").write(json.dumps(evd, ensure_ascii=False, indent=2))
        print("DONE_GAPS")
    finally:
        cdp.close()


if __name__ == "__main__":
    main()
