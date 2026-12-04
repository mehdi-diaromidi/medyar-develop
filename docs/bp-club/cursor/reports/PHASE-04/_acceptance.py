# Phase 04 acceptance on develop via Chrome CDP :9533 (375 via Emulation).
import base64
import json
import os
import sys
import time
import urllib.request
from websocket import create_connection

try:
    sys.stdout.reconfigure(encoding="utf-8", line_buffering=True)
except Exception:
    pass

OUT = os.path.dirname(__file__)
PORT = int(os.environ.get("MHC_CDP_PORT", "9533"))
BASE = "https://develop.medyarco.com"


def http_json(path):
    with urllib.request.urlopen(f"http://127.0.0.1:{PORT}{path}", timeout=15) as r:
        return json.loads(r.read().decode())


def pick_page(prefer_host="develop.medyarco.com"):
    pages = [
        t
        for t in http_json("/json/list")
        if t.get("type") == "page" and "devtools://" not in t.get("url", "")
    ]
    for p in pages:
        if prefer_host in p.get("url", ""):
            return p
    if not pages:
        raise SystemExit(f"no page on {PORT}")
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


def goto(cdp, url, wait=1.3):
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
            cur = cdp.ev("location.href") or ""
            if "develop.medyarco.com" in str(cur):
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
    print("SHOT", name, len(data), flush=True)


def body_snip(cdp, n=500):
    return cdp.ev(f"(document.body && document.body.innerText || '').slice(0,{n})")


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


def save_settings_pay_test(cdp):
    return cdp.ev(
        """(async () => {
  const form = [...document.querySelectorAll('form')].find(f => {
    const a = f.querySelector('input[name=action]');
    return a && a.value === 'mhc_settings_save';
  });
  if (!form) return {ok:false, err:'no settings form'};
  const pay = form.querySelector('input[name=mhc_payment_test_mode]');
  if (pay) pay.checked = true;
  const assign = form.querySelector('select[name=mhc_assignment_mode]');
  if (assign) assign.value = 'manual';
  const rules = form.querySelector('textarea[name=mhc_rules_text]');
  if (rules && !(rules.value||'').trim()) {
    rules.value = '۱. ماهیت خدمت\\n۱ـ۱. این سامانه برای پایش فشار خون در خانه است.\\n۲. پرداخت و لغو\\n۲ـ۱. هزینهٔ دوره قبل از شروع پایش پرداخت می‌شود.';
  }
  const fd = new FormData(form);
  const r = await fetch(form.action, {method:'POST', body:fd, credentials:'same-origin', redirect:'follow'});
  return {ok:true, status:r.status, url:r.url};
})()""",
        True,
    )


def fill_signup(cdp):
    return cdp.ev(
        """(() => {
  const set = (name, val) => {
    const el = document.querySelector(`[name="${name}"]`);
    if (!el) return false;
    el.value = val;
    el.dispatchEvent(new Event('input', {bubbles:true}));
    el.dispatchEvent(new Event('change', {bubbles:true}));
    return true;
  };
  const hits = {
    first: set('first_name', 'علی'),
    last: set('last_name', 'آزمایشی'),
    nid: set('national_id', '0013542419'),
    birth: set('birth_date_raw', '1370/01/01') || set('birth_date', '1370/01/01'),
    gender: (() => {
      const r = document.querySelector('input[name=gender][value=male]');
      if (r) { r.checked = true; return true; }
      return set('gender', 'male');
    })(),
    province: (() => {
      const s = document.querySelector('select[name=province]');
      if (!s) return false;
      const opt = [...s.options].find(o => /تهران|TEHRAN/i.test(o.textContent||'') || /TEH/i.test(o.value||''));
      if (opt) { s.value = opt.value; s.dispatchEvent(new Event('change', {bubbles:true})); return true; }
      if (s.options.length > 1) { s.selectedIndex = 1; s.dispatchEvent(new Event('change', {bubbles:true})); return true; }
      return false;
    })(),
    consent: (() => {
      const c = document.querySelector('input[name=consent], input[name=mhc_consent], input[type=checkbox][required]');
      if (c) { c.checked = true; return true; }
      const any = [...document.querySelectorAll('input[type=checkbox]')].find(x => /قوانین|رضایت/.test((x.closest('label')||x.parentElement||{}).innerText||''));
      if (any) { any.checked = true; return true; }
      return false;
    })()
  };
  // city after province change — wait a tick outside
  return hits;
})()"""
    )


def pick_city(cdp):
    return cdp.ev(
        """(() => {
  const s = document.querySelector('select[name=city_id], select[name=city]');
  if (!s) return {ok:false, err:'no city'};
  const opt = [...s.options].find(o => o.value && o.value !== '');
  if (!opt) return {ok:false, err:'empty cities', n:s.options.length};
  s.value = opt.value;
  s.dispatchEvent(new Event('change', {bubbles:true}));
  return {ok:true, value:s.value, label:opt.textContent};
})()"""
    )


def pick_insurance(cdp):
    return cdp.ev(
        """(() => {
  const s = document.querySelector('select[name=insurance_base]');
  if (!s) return {ok:false};
  if (s.options.length > 1) {
    s.selectedIndex = 1;
    s.dispatchEvent(new Event('change', {bubbles:true}));
    return {ok:true, value:s.value};
  }
  return {ok:false};
})()"""
    )


def submit_signup(cdp):
    return cdp.ev(
        """(() => {
  const form = document.querySelector('form[method=post], form.mns-na, form');
  const btn = document.querySelector('button[type=submit], .mns-submit-btn');
  if (btn) { btn.click(); return {ok:true, via:'button'}; }
  if (form) { HTMLFormElement.prototype.submit.call(form); return {ok:true, via:'form'}; }
  return {ok:false};
})()"""
    )


def course_state(cdp):
    return cdp.ev(
        """({
  url: location.href,
  title: (document.querySelector('.mns-page-header__title-text,.arp-refs__title-text')||{}).innerText||'',
  badge: (document.querySelector('.bp-badge')||{}).innerText||'',
  pay: !!document.querySelector('[data-mhc-course-pay]'),
  testPay: !!document.querySelector('[data-mhc-pay-test]'),
  wait: /انتخاب پزشک|awaiting/i.test(document.body.innerText||''),
  trackNow: (document.querySelector('.bp-track__step.is-now .bp-track__label')||{}).innerText||'',
  text: (document.body.innerText||'').slice(0,450)
})"""
    )


def click_test_pay(cdp):
    return cdp.ev(
        """(() => {
  const b = document.querySelector('[data-mhc-pay-test]');
  if (!b) return {ok:false, err:'no test btn'};
  b.click();
  return {ok:true};
})()"""
    )


def rest_pay_test(cdp, course_id):
    return cdp.ev(
        f"""(async () => {{
  const root = document.querySelector('[data-mhc-course-pay]');
  const base = (root && root.getAttribute('data-mhc-rest-url')) || (window.wpApiSettings && (wpApiSettings.root + 'mhc/v1/')) || '/wp-json/mhc/v1/';
  const nonce = (root && root.getAttribute('data-mhc-rest-nonce')) || (window.wpApiSettings && wpApiSettings.nonce) || '';
  const r = await fetch(base.replace(/\\/$/,'') + '/courses/{course_id}/pay-test', {{
    method:'POST', credentials:'same-origin',
    headers: {{'Content-Type':'application/json','X-WP-Nonce': nonce, Accept:'application/json'}},
    body: '{{}}'
  }});
  let body = null;
  try {{ body = await r.json(); }} catch(e) {{ body = {{raw: await r.text()}}; }}
  return {{status:r.status, body}};
}})()""",
        True,
    )


def main():
    page = pick_page()
    print("PAGE", page.get("url"), flush=True)
    cdp = CDP(page["webSocketDebuggerUrl"])
    evd = {"started": time.strftime("%Y-%m-%d %H:%M:%S")}
    try:
        cdp.call("Runtime.enable")
        cdp.call("Page.enable")
        viewport(cdp, 1440, 900)

        # --- settings: enable payment_test_mode ---
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=general")
        shot(cdp, "admin-settings-1440")
        evd["settings_save"] = save_settings_pay_test(cdp)
        print("SETTINGS", evd["settings_save"], flush=True)
        time.sleep(1.2)
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=general")
        evd["settings_ui"] = cdp.ev(
            """({
  pay: !!(document.querySelector('input[name=mhc_payment_test_mode]')||{}).checked,
  assign: (document.querySelector('select[name=mhc_assignment_mode]')||{}).value||'',
  rulesLen: ((document.querySelector('textarea[name=mhc_rules_text]')||{}).value||'').length,
  text: (document.body.innerText||'').slice(0,300)
})"""
        )
        print("SETTINGS_UI", evd["settings_ui"], flush=True)

        # --- admin courses + assign ---
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-courses")
        shot(cdp, "admin-courses-1440")
        evd["admin_courses"] = body_snip(cdp, 400)
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-assign")
        shot(cdp, "admin-assign-1440")
        evd["admin_assign"] = body_snip(cdp, 400)

        # --- P-03b rules ---
        for name, w, h in [("P-03b-1440", 1440, 900), ("P-03b-375", 375, 812)]:
            viewport(cdp, w, h)
            goto(cdp, f"{BASE}/bp-club-rules/")
            shot(cdp, name, f"{BASE}/bp-club-rules/")
        viewport(cdp, 1440, 900)
        evd["rules"] = cdp.ev(
            """({
  hero: !!document.querySelector('.mns-rules__hero'),
  secs: document.querySelectorAll('.mns-rules__sec').length,
  title: (document.querySelector('.mns-rules__title')||{}).innerText||'',
  text: (document.body.innerText||'').slice(0,350)
})"""
        )
        print("RULES", evd["rules"], flush=True)

        # --- doctor code for link flow ---
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-doctors")
        codes = cdp.ev(
            "((document.querySelector('.wrap')||{}).innerText||'').match(/DR-[A-Z0-9]+/g)||[]"
        ) or []
        code = codes[0] if codes else None
        evd["doctor_code"] = code
        print("DOCTOR_CODE", code, flush=True)

        # --- who am I / patient signup ---
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=signup")
        shot(cdp, "P-03-before-1440")
        who = cdp.ev(
            """({
  url: location.href,
  login: /ورود|عضویت|login/i.test(document.body.innerText||''),
  form: !!document.querySelector('form'),
  already: /دورهٔ فعلی|پرداخت|عضویت در باشگاه/.test(document.body.innerText||''),
  text: (document.body.innerText||'').slice(0,400)
})"""
        )
        evd["signup_who"] = who
        print("SIGNUP_WHO", json.dumps(who, ensure_ascii=False)[:800], flush=True)

        # Visit invite landing to set cookie if we have a code
        if code:
            goto(cdp, f"{BASE}/bp/{code}/")
            shot(cdp, "P-02-link-1440", f"{BASE}/bp/{code}/")
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=signup")

        filled = fill_signup(cdp)
        print("FILL", filled, flush=True)
        time.sleep(0.8)
        city = pick_city(cdp)
        print("CITY", city, flush=True)
        ins = pick_insurance(cdp)
        print("INS", ins, flush=True)
        # doctor card?
        evd["doctor_card"] = cdp.ev(
            "!!(document.querySelector('.bp-doc') || /پزشک شما/.test(document.body.innerText||''))"
        )
        shot(cdp, "P-03-1440")
        viewport(cdp, 375, 812)
        shot(cdp, "P-03-375")
        viewport(cdp, 1440, 900)

        # Only submit if signup form still present (not already patient redirected)
        if who.get("form") or cdp.ev("!!document.querySelector('form button[type=submit], form .mns-submit-btn')"):
            sub = submit_signup(cdp)
            print("SUBMIT", sub, flush=True)
            time.sleep(3)
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
        else:
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")

        for name, w, h in [("P-04-1440", 1440, 900), ("P-04-375", 375, 812)]:
            viewport(cdp, w, h)
            goto(cdp, cdp.ev("location.href") or f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
            shot(cdp, name)
        viewport(cdp, 1440, 900)
        st = course_state(cdp)
        evd["course_before_pay"] = st
        print("COURSE", json.dumps(st, ensure_ascii=False)[:1200], flush=True)

        # extract course id
        cid = cdp.ev(
            """(() => {
  const root = document.querySelector('[data-mhc-course-pay]');
  if (root) return root.getAttribute('data-mhc-course-id');
  const m = location.href.match(/[?&]course=(\\d+)/);
  return m ? m[1] : '';
})()"""
        )
        evd["course_id"] = cid
        print("COURSE_ID", cid, flush=True)

        # ownership negative: other course id
        if cid:
            other = str(max(1, int(cid) - 1))
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={other}")
            evd["ownership"] = course_state(cdp)
            print("OWNERSHIP", json.dumps(evd["ownership"], ensure_ascii=False)[:600], flush=True)
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid}")

        # test pay (admin-only button)
        if st.get("testPay"):
            click_test_pay(cdp)
            time.sleep(2.5)
        elif cid:
            evd["pay_test_rest"] = rest_pay_test(cdp, cid)
            print("PAY_TEST_REST", evd["pay_test_rest"], flush=True)
            time.sleep(1)
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid}")

        for name, w, h in [("P-04-after-pay-1440", 1440, 900), ("P-04b-or-intake-1440", 1440, 900)]:
            viewport(cdp, w, h)
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course" + (f"&course={cid}" if cid else ""))
            shot(cdp, name)
        viewport(cdp, 375, 812)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course" + (f"&course={cid}" if cid else ""))
        shot(cdp, "P-04b-or-intake-375")
        viewport(cdp, 1440, 900)
        st2 = course_state(cdp)
        evd["course_after_pay"] = st2
        print("AFTER_PAY", json.dumps(st2, ensure_ascii=False)[:1200], flush=True)

        # If awaiting doctor — manual assign
        if st2.get("wait") or "انتخاب پزشک" in (st2.get("badge") or "") or "انتخاب پزشک" in (st2.get("text") or ""):
            goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-assign")
            shot(cdp, "admin-assign-queue-1440")
            assigned = cdp.ev(
                """(async () => {
  const form = document.querySelector('form input[name=action][value=mhc_assign_doctor]')?.form
    || [...document.querySelectorAll('form')].find(f => (f.querySelector('input[name=action]')||{}).value==='mhc_assign_doctor');
  if (!form) return {ok:false, err:'no assign form'};
  const sel = form.querySelector('select[name=doctor_id]');
  if (sel && sel.options.length > 1) {
    const opt = [...sel.options].find(o => o.value);
    if (opt) sel.value = opt.value;
  }
  const fd = new FormData(form);
  const r = await fetch(form.action, {method:'POST', body:fd, credentials:'same-origin', redirect:'follow'});
  return {ok:true, status:r.status, url:r.url, doctor: sel && sel.value};
})()""",
                True,
            )
            evd["manual_assign"] = assigned
            print("ASSIGN", assigned, flush=True)
            time.sleep(1.2)
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course" + (f"&course={cid}" if cid else ""))
            shot(cdp, "P-04b-after-assign-1440")
            evd["after_assign"] = course_state(cdp)
            print("AFTER_ASSIGN", json.dumps(evd["after_assign"], ensure_ascii=False)[:800], flush=True)

        # --- expire scenario on a pending_payment course if we can create one ---
        # Advance clock +7 days then poke cron.
        goto(cdp, f"{BASE}/wp-admin/")
        for i in range(7):
            clock_click(cdp, "day")
            time.sleep(0.7)
        evd["clock_plus7"] = clock_label(cdp)
        print("CLOCK+7", evd["clock_plus7"], flush=True)
        shot(cdp, "clock-plus7-1440")

        # Trigger WP cron + MHC tick by loading site and admin
        goto(cdp, f"{BASE}/wp-cron.php")
        time.sleep(2)
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-courses&status=expired")
        shot(cdp, "admin-courses-expired-1440")
        evd["expired_list"] = body_snip(cdp, 600)

        # SMS log tab
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=sms")
        shot(cdp, "admin-sms-1440")
        evd["sms_tab"] = body_snip(cdp, 1500)

        # Reset clock
        goto(cdp, f"{BASE}/wp-admin/")
        clock_click(cdp, "reset")
        time.sleep(1)
        evd["clock_reset"] = clock_label(cdp)
        print("CLOCK_RESET", evd["clock_reset"], flush=True)
        shot(cdp, "clock-reset-1440")

        # Regression shells
        for name, url in [
            ("home-1440", f"{BASE}/"),
            ("wp-admin-1440", f"{BASE}/wp-admin/"),
            ("patient-shell-1440", f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=dashboard"),
            ("doctor-shell-1440", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard"),
        ]:
            viewport(cdp, 1440, 900)
            goto(cdp, url)
            shot(cdp, name, url)

        open(os.path.join(OUT, "e2e-evidence.json"), "w", encoding="utf-8").write(
            json.dumps(evd, ensure_ascii=False, indent=2)
        )
        print("DONE", flush=True)
    finally:
        cdp.close()


if __name__ == "__main__":
    main()
