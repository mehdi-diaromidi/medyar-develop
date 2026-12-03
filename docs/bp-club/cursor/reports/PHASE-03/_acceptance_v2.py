# Phase 03 REVIEW fixes evidence: SMS copy, non-JSON 429 UI, test-clock reset.
import base64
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
        return (self.call("Runtime.evaluate", p, timeout=timeout).get("result") or {}).get("value")

    def close(self):
        try:
            self.ws.close()
        except Exception:
            pass


def goto(cdp, url, wait=1.4):
    cdp.call("Page.enable")
    cdp.call("Page.navigate", {"url": url})
    end = time.time() + 40
    while time.time() < end:
        ready = cdp.ev("document.readyState")
        if ready in ("interactive", "complete"):
            break
        time.sleep(0.3)
    time.sleep(wait)


def shot(cdp, name, url=None):
    data = base64.b64decode(cdp.call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"])
    open(os.path.join(OUT, f"{name}.png"), "wb").write(data)
    if url:
        open(os.path.join(OUT, f"{name}.png.url.txt"), "w", encoding="utf-8").write(url + "\n")
    print("SHOT", name, len(data), flush=True)


def clock_click(cdp, do_value):
    return cdp.ev(
        f"""(() => {{
  const form = document.querySelector('details.mns-clock form');
  if (!form) return {{ok:false, err:'no form'}};
  const details = form.closest('details');
  if (details) details.open = true;
  const btn = form.querySelector('button[name="do"][value="{do_value}"]');
  if (!btn) return {{ok:false, err:'no btn {do_value}'}};
  btn.click();
  return {{ok:true}};
}})()"""
    )


def clock_label(cdp):
    return cdp.ev(
        """({
  summary: (document.querySelector('details.mns-clock summary')||{}).innerText||'',
  now: (document.querySelector('.mns-clock__now')||{}).innerText||'',
  shifted: !!(document.querySelector('details.mns-clock.is-shifted'))
})"""
    )


def main():
    cdp = CDP(pick()["webSocketDebuggerUrl"])
    evd = {}
    try:
        cdp.call("Runtime.enable")
        cdp.call("Page.enable")
        cdp.call(
            "Emulation.setDeviceMetricsOverride",
            {"width": 1440, "height": 900, "deviceScaleFactor": 1, "mobile": False},
        )

        # Trigger migrate by loading any MHC admin page, then read SMS settings + mode.
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=sms")
        sms_cfg = cdp.ev(
            """(() => {
  const mode = (document.querySelector('#mhc_sms_mode')||{}).value || '';
  const notice = ([...document.querySelectorAll('.notice')].map(n=>n.innerText).join(' | ')).slice(0,400);
  const ta = document.querySelector('#mhc_sms_patient_invited_text');
  const text = ta ? ta.value : '';
  const vars = [...document.querySelectorAll('[data-mhc-token]')].map(b=>b.getAttribute('data-mhc-token'));
  const inviteVars = vars.filter(v => v==='{doctor}' || v==='{url}' || v==='{name}');
  return {mode, notice, text, inviteVars, hasDoctor: text.includes('{doctor}'), hasName: text.includes('{name}')};
})()"""
        )
        print("SMS_CFG", json.dumps(sms_cfg, ensure_ascii=False), flush=True)
        evd["sms_cfg"] = sms_cfg
        shot(cdp, "admin-sms-patient-invited-1440")

        # D-07 at limit → force-enable button → send → expect Persian 429 message (no HTML)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite")
        before_limit = cdp.ev(
            """({
  quota:(document.querySelector('[data-mhc-quota-text]')||{}).innerText||'',
  disabled:!!(document.querySelector('[data-mhc-invite-send]')||{}).disabled
})"""
        )
        print("BEFORE_LIMIT", before_limit, flush=True)
        evd["before_limit"] = before_limit
        err429 = cdp.ev(
            """(async () => {
  const btn = document.querySelector('[data-mhc-invite-send]');
  const phone = document.querySelector('[data-mhc-invite-phone]');
  const err = document.querySelector('[data-mhc-invite-err]');
  if (!btn || !phone) return {ok:false, err:'missing ui'};
  btn.disabled = false;
  if (phone) { phone.disabled = false; phone.value = '09125551234'; }
  btn.click();
  await new Promise(r => setTimeout(r, 2200));
  return {
    ok:true,
    errText: (err && !err.hidden) ? (err.innerText||'') : '',
    errVisible: !!(err && !err.hidden),
    bodyHasHtml: /<!DOCTYPE|<html/i.test(document.body.innerText||''),
    quota:(document.querySelector('[data-mhc-quota-text]')||{}).innerText||'',
    btnDisabled: !!btn.disabled
  };
})()""",
            True,
        )
        print("ERR429", json.dumps(err429, ensure_ascii=False), flush=True)
        evd["err429"] = err429
        shot(cdp, "D-07-429-message-1440", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite")

        # Clock before
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite")
        clock_before = clock_label(cdp)
        print("CLOCK_BEFORE", clock_before, flush=True)
        evd["clock_before"] = clock_before
        # +1 day
        clicked = clock_click(cdp, "day")
        print("CLOCK_DAY", clicked, flush=True)
        time.sleep(2.5)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite")
        clock_plus = clock_label(cdp)
        after_day = cdp.ev(
            """({
  quota:(document.querySelector('[data-mhc-quota-text]')||{}).innerText||'',
  disabled:!!(document.querySelector('[data-mhc-invite-send]')||{}).disabled,
  hint:(document.querySelector('[data-mhc-invite-hint]')||{}).innerText||'',
  text:(document.body.innerText||'').slice(0,350)
})"""
        )
        print("AFTER_DAY", json.dumps({"clock": clock_plus, "ui": after_day}, ensure_ascii=False), flush=True)
        evd["clock_plus_one_day"] = clock_plus
        evd["after_day_ui"] = after_day
        shot(cdp, "D-07-after-clock-day-1440", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite")

        # Send one invite with new copy
        sent = cdp.ev(
            """(async () => {
  const cfg = window.mhcPublic || {};
  const phone = '0912333' + String(Date.now()).slice(-4);
  const r = await fetch(cfg.restUrl.replace(/\\/$/,'') + '/doctor/me/invite-sms', {
    method:'POST', credentials:'same-origin',
    headers:{'Content-Type':'application/json','X-WP-Nonce':cfg.restNonce, Accept:'application/json'},
    body: JSON.stringify({phone})
  });
  const ct = r.headers.get('content-type')||'';
  let body=null, raw='';
  if (ct.includes('application/json')) body = await r.json();
  else raw = (await r.text()).slice(0,200);
  return {phone, status:r.status, ct, body, raw};
})()""",
            True,
        )
        print("NEW_SMS", json.dumps(sent, ensure_ascii=False)[:1500], flush=True)
        evd["new_sms"] = sent
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite")
        shot(cdp, "D-07-after-new-sms-1440")

        # SMS log with new text
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=sms")
        cdp.ev(
            """(() => {
  const h=[...document.querySelectorAll('h1,h2,h3,th')].find(x=>/لاگ پیامک/.test(x.innerText||''));
  (h||document.body).scrollIntoView({block:'start'});
  return !!h;
})()"""
        )
        time.sleep(0.4)
        log = cdp.ev(
            """(() => {
  const t = document.body.innerText || '';
  const idx = t.indexOf('patient_invited');
  return {
    modeSelect: (document.querySelector('#mhc_sms_mode')||{}).value||'',
    noticeHasLogOnly: /فقط لاگ/.test(t),
    hasNewCopy: /دکتر .+ شما را به باشگاه فشار خون مدیار دعوت کرده است\\. ثبت‌نام:/.test(t)
      || t.includes('ثبت‌نام: https://develop.medyarco.com/bp/'),
    hasOldCopy: t.includes('پزشک شما را به باشگاه'),
    snip: idx>=0 ? t.slice(Math.max(0,idx-40), idx+500) : t.slice(-900)
  };
})()"""
        )
        print("SMS_LOG", json.dumps(log, ensure_ascii=False)[:2000], flush=True)
        evd["sms_log_v2"] = log
        shot(cdp, "admin-sms-log-v2-1440")

        # Reset clock
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite")
        clock_click(cdp, "reset")
        time.sleep(2.5)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite")
        clock_after = clock_label(cdp)
        after_reset = cdp.ev(
            """({
  quota:(document.querySelector('[data-mhc-quota-text]')||{}).innerText||'',
  disabled:!!(document.querySelector('[data-mhc-invite-send]')||{}).disabled
})"""
        )
        print("CLOCK_RESET", clock_after, after_reset, flush=True)
        evd["clock_after_reset"] = clock_after
        evd["after_reset_ui"] = after_reset
        shot(cdp, "D-07-after-clock-reset-1440")

        open(os.path.join(OUT, "e2e-v2-evidence.json"), "w", encoding="utf-8").write(
            json.dumps(evd, ensure_ascii=False, indent=2)
        )
        print("DONE_V2", flush=True)
    finally:
        cdp.close()


if __name__ == "__main__":
    main()
