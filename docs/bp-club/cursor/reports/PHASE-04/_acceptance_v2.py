# Phase 04 acceptance v2 — fix form.action / signup FormData / scroll past MNS notices.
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


def pick_page():
    pages = [
        t
        for t in http_json("/json/list")
        if t.get("type") == "page" and "devtools://" not in t.get("url", "")
    ]
    for p in pages:
        if "develop.medyarco.com" in p.get("url", ""):
            return p
    if not pages:
        raise SystemExit("no page")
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


def goto(cdp, url, wait=1.4):
    cdp.call("Page.enable")
    cdp.call("Network.enable")
    try:
        cdp.call("Page.navigate", {"url": url})
    except Exception as e:
        print("NAV_ERR", url, e, flush=True)
    end = time.time() + 45
    while time.time() < end:
        try:
            ready = cdp.ev("document.readyState")
        except Exception:
            ready = None
        if ready in ("interactive", "complete"):
            break
        time.sleep(0.3)
    time.sleep(wait)


def shot(cdp, name, url=None):
    # Scroll MHC wrap into view when buried under MNS notices.
    cdp.ev(
        """(() => {
  const w = document.querySelector('.wrap h1, .mns-rules__hero, [data-mhc-course-pay], .bp-sheet');
  if (w) w.scrollIntoView({block:'start'});
  window.scrollBy(0, -20);
  return true;
})()"""
    )
    time.sleep(0.35)
    data = base64.b64decode(
        cdp.call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"]
    )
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
  if (!btn) return {{ok:false, err:'no btn'}};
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


def nid_ok(nid: str) -> bool:
    if len(nid) != 10 or not nid.isdigit():
        return False
    s = sum(int(nid[i]) * (10 - i) for i in range(9)) % 11
    c = int(nid[9])
    return (s < 2 and c == s) or (s >= 2 and c == 11 - s)


def make_nid(seed=7):
    for n in range(seed * 1000000, seed * 1000000 + 900000):
        base = f"{n:09d}"
        s = sum(int(base[i]) * (10 - i) for i in range(9)) % 11
        check = s if s < 2 else 11 - s
        cand = base + str(check)
        if nid_ok(cand):
            return cand
    return "0499370899"


def main():
    cdp = CDP(pick_page()["webSocketDebuggerUrl"])
    evd = {"v": 2, "nid": make_nid(8)}
    print("NID", evd["nid"], "valid", nid_ok(evd["nid"]), flush=True)
    try:
        cdp.call("Runtime.enable")
        cdp.call("Page.enable")
        viewport(cdp, 1440, 900)

        # --- settings ---
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=general")
        save = cdp.ev(
            """(async () => {
  const form = [...document.querySelectorAll('form')].find(f => {
    const a = f.querySelector('input[name="action"]');
    return a && a.value === 'mhc_settings_save';
  });
  if (!form) return {ok:false, err:'no form', html:(document.querySelector('.wrap')||{}).innerText?.slice(0,400)};
  const pay = form.querySelector('input[name=mhc_payment_test_mode]');
  if (pay) pay.checked = true;
  const assign = form.querySelector('select[name=mhc_assignment_mode]');
  if (assign) assign.value = 'manual';
  const actionUrl = form.getAttribute('action') || '/wp-admin/admin-post.php';
  const fd = new FormData(form);
  const r = await fetch(actionUrl, {method:'POST', body:fd, credentials:'same-origin', redirect:'follow'});
  return {ok:true, status:r.status, url:r.url, payWas: !!pay};
})()""",
            True,
        )
        evd["settings_save"] = save
        print("SETTINGS", save, flush=True)
        time.sleep(1)
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=general")
        evd["settings_ui"] = cdp.ev(
            """({
  h1: (document.querySelector('.wrap h1')||{}).innerText||'',
  pay: !!(document.querySelector('input[name=mhc_payment_test_mode]')||{}).checked,
  assign: (document.querySelector('select[name=mhc_assignment_mode]')||{}).value||'',
  rulesLen: ((document.querySelector('textarea[name=mhc_rules_text]')||{}).value||'').length
})"""
        )
        print("SETTINGS_UI", evd["settings_ui"], flush=True)
        shot(cdp, "v2-admin-settings-1440")

        # --- admin courses / assign ---
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-courses")
        evd["courses_h1"] = cdp.ev("(document.querySelector('.wrap h1')||{}).innerText||''")
        print("COURSES_H1", evd["courses_h1"], flush=True)
        shot(cdp, "v2-admin-courses-1440")
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-assign")
        evd["assign_h1"] = cdp.ev("(document.querySelector('.wrap h1')||{}).innerText||''")
        shot(cdp, "v2-admin-assign-1440")

        # --- doctor code + cookie ---
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-doctors")
        codes = cdp.ev(
            "((document.querySelector('.wrap')||{}).innerText||'').match(/DR-[A-Z0-9]+/g)||[]"
        ) or []
        code = codes[0] if codes else "DR-W998B"
        evd["doctor_code"] = code
        goto(cdp, f"{BASE}/bp/{code}/")
        shot(cdp, "v2-P-02-1440", f"{BASE}/bp/{code}/")

        # --- signup via FormData fetch ---
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=signup")
        time.sleep(1)
        # ensure locations loaded
        cdp.ev(
            """(() => {
  const p = document.querySelector('select[name=province]');
  if (!p) return false;
  const opt = [...p.options].find(o => /TEH|تهران/i.test(o.textContent+o.value));
  if (opt) { p.value = opt.value; p.dispatchEvent(new Event('change',{bubbles:true})); }
  return true;
})()"""
        )
        time.sleep(1.5)
        reg = cdp.ev(
            f"""(async () => {{
  const form = document.querySelector('form[data-mhc-patient-form]');
  if (!form) return {{ok:false, err:'no form', url:location.href, text:(document.body.innerText||'').slice(0,300)}};
  const set = (name, val) => {{
    const el = form.querySelector(`[name="${{name}}"]`);
    if (!el) return false;
    if (el.type === 'radio') {{
      const r = form.querySelector(`input[name="${{name}}"][value="${{val}}"]`);
      if (r) {{ r.checked = true; return true; }}
      return false;
    }}
    if (el.type === 'checkbox') {{ el.checked = !!val; return true; }}
    el.value = val;
    el.dispatchEvent(new Event('input',{{bubbles:true}}));
    el.dispatchEvent(new Event('change',{{bubbles:true}}));
    return true;
  }};
  set('first_name','علی');
  set('last_name','آزمایشی');
  set('national_id','{evd["nid"]}');
  set('birth_date','1370/01/01');
  set('gender','male');
  // province/city
  const prov = form.querySelector('select[name=province]');
  if (prov) {{
    const opt = [...prov.options].find(o => /TEH|تهران/i.test(o.textContent+o.value));
    if (opt) {{
      prov.value = opt.value;
      prov.dispatchEvent(new Event('change',{{bubbles:true}}));
      await new Promise(r => setTimeout(r, 1200));
    }}
  }}
  const city = form.querySelector('select[name=city_id]');
  if (city) {{
    const copt = [...city.options].find(o => o.value);
    if (copt) {{ city.value = copt.value; city.dispatchEvent(new Event('change',{{bubbles:true}})); }}
  }}
  const ins = form.querySelector('select[name=insurance_base]');
  if (ins && ins.options.length > 1) {{
    ins.selectedIndex = 1;
    ins.dispatchEvent(new Event('change',{{bubbles:true}}));
  }}
  set('consent', true);
  const doctorCard = !!document.querySelector('.bp-doc');
  const snapshot = {{
    province: (form.querySelector('select[name=province]')||{{}}).value,
    city: (form.querySelector('select[name=city_id]')||{{}}).value,
    ins: (form.querySelector('select[name=insurance_base]')||{{}}).value,
    birth: (form.querySelector('input[name=birth_date]')||{{}}).value,
    nid: (form.querySelector('input[name=national_id]')||{{}}).value,
    consent: !!(form.querySelector('input[name=consent]')||{{}}).checked,
    doctorCard
  }};
  const actionUrl = form.getAttribute('action') || '/wp-admin/admin-post.php';
  const fd = new FormData(form);
  // ensure fields in FormData even if enhanced UI desynced
  fd.set('first_name','علی');
  fd.set('last_name','آزمایشی');
  fd.set('national_id','{evd["nid"]}');
  fd.set('birth_date','1370/01/01');
  fd.set('gender','male');
  if (snapshot.province) fd.set('province', snapshot.province);
  if (snapshot.city) fd.set('city_id', snapshot.city);
  if (snapshot.ins) fd.set('insurance_base', snapshot.ins);
  fd.set('consent','1');
  const r = await fetch(actionUrl, {{method:'POST', body:fd, credentials:'same-origin', redirect:'follow'}});
  return {{ok:true, status:r.status, url:r.url, snapshot}};
}})()""",
            True,
        )
        evd["register"] = reg
        print("REGISTER", json.dumps(reg, ensure_ascii=False)[:1500], flush=True)
        time.sleep(1)
        # Navigate to final URL from register if course, else signup for flash
        final_url = (reg or {}).get("url") or ""
        if "mhc_page=course" in final_url or "course=" in final_url:
            goto(cdp, final_url)
        else:
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=signup")
            evd["signup_flash"] = cdp.ev(
                """({
  note: (document.querySelector('.bp-note')||{}).innerText||'',
  url: location.href,
  text: (document.body.innerText||'').slice(0,500)
})"""
            )
            print("FLASH", evd["signup_flash"], flush=True)
            # try course page anyway
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")

        for name, w, h in [("v2-P-03-1440", 1440, 900), ("v2-P-03-375", 375, 812)]:
            # re-open signup only for P-03 shots if still on signup
            pass
        # P-03 shots from register page if still signup; else course
        viewport(cdp, 1440, 900)
        # Prefer course page
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
        st = cdp.ev(
            """({
  url: location.href,
  h1: (document.querySelector('.mns-page-header__title-text,.arp-refs__title-text')||{}).innerText||'',
  badge: (document.querySelector('.bp-badge')||{}).innerText||'',
  pay: !!document.querySelector('[data-mhc-course-pay]'),
  testPay: !!document.querySelector('[data-mhc-pay-test]'),
  wait: /انتخاب پزشک/.test(document.body.innerText||''),
  trackNow: (document.querySelector('.bp-track__step.is-now .bp-track__label')||{}).innerText||'',
  note: (document.querySelector('.bp-note')||{}).innerText||'',
  text: (document.body.innerText||'').slice(0,500)
})"""
        )
        evd["course_before"] = st
        print("COURSE", json.dumps(st, ensure_ascii=False)[:1500], flush=True)
        shot(cdp, "v2-P-04-1440")
        viewport(cdp, 375, 812)
        goto(cdp, cdp.ev("location.href"))
        shot(cdp, "v2-P-04-375")
        viewport(cdp, 1440, 900)

        cid = cdp.ev(
            """(() => {
  const root = document.querySelector('[data-mhc-course-pay]');
  if (root) return root.getAttribute('data-mhc-course-id');
  const m = location.href.match(/[?&]course=(\\d+)/);
  return m ? m[1] : '';
})()"""
        )
        evd["course_id"] = cid
        print("CID", cid, flush=True)

        # ownership
        if cid:
            other = str(max(1, int(cid) - 97))
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={other}")
            evd["ownership"] = cdp.ev(
                """({
  url:location.href,
  pay:!!document.querySelector('[data-mhc-course-pay]'),
  title:(document.querySelector('.mns-page-header__title-text')||{}).innerText||'',
  text:(document.body.innerText||'').slice(0,250)
})"""
            )
            print("OWN", evd["ownership"], flush=True)
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid}")

        # --- expiry BEFORE pay while still pending_payment ---
        if st.get("pay") and cid:
            goto(cdp, f"{BASE}/bp-club-rules/")
            for _ in range(7):
                clock_click(cdp, "day")
                time.sleep(0.7)
            evd["clock_plus7"] = clock_label(cdp)
            print("CLOCK7", evd["clock_plus7"], flush=True)
            shot(cdp, "v2-clock-plus7-1440")
            # Spawn enough cron pokes; also hit admin to run init hooks
            goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-courses")
            tick = cdp.ev(
                """(async () => {
  const a = [...document.querySelectorAll('a.button,a')].find(x => /mhc_tick|کران/.test(x.textContent||'') || /action=mhc_tick_now/.test(x.href||''));
  if (!a) return {ok:false, err:'no tick link'};
  const r = await fetch(a.href, {credentials:'same-origin', redirect:'follow'});
  return {ok:true, status:r.status, url:r.url};
})()""",
                True,
            )
            evd["tick_now"] = tick
            print("TICK", tick, flush=True)
            time.sleep(1.5)
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid}")
            evd["course_after_expire_attempt"] = cdp.ev(
                """({badge:(document.querySelector('.bp-badge')||{}).innerText||'', pay:!!document.querySelector('[data-mhc-course-pay]'), text:(document.body.innerText||'').slice(0,400)})"""
            )
            print("EXPIRE_COURSE", evd["course_after_expire_attempt"], flush=True)
            shot(cdp, "v2-course-expire-attempt-1440")
            goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-courses&status=expired")
            shot(cdp, "v2-admin-expired-1440")
            evd["expired_wrap"] = cdp.ev(
                """({h1:(document.querySelector('.wrap h1')||{}).innerText||'', text:(document.querySelector('.wrap')||{}).innerText?.slice(0,900)})"""
            )
            print("EXPIRED", json.dumps(evd["expired_wrap"], ensure_ascii=False)[:900], flush=True)

            # Reset clock, then open a fresh course for pay (returning patient)
            goto(cdp, f"{BASE}/bp-club-rules/")
            clock_click(cdp, "reset")
            time.sleep(1)
            # Re-shift a few days if needed for SMS day tests — leave real clock after reset.
            evd["clock_after_expire_reset"] = clock_label(cdp)

            # New course via signup handler (open_new_course)
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=signup")
            reopen = cdp.ev(
                f"""(async () => {{
  const form = document.querySelector('form[data-mhc-patient-form]');
  if (!form) {{
    // already patient redirected?
    return {{ok:false, err:'no form', url:location.href}};
  }}
  form.querySelector('input[name=consent]')?.setAttribute('checked','checked');
  if (form.querySelector('input[name=consent]')) form.querySelector('input[name=consent]').checked = true;
  const actionUrl = form.getAttribute('action') || '/wp-admin/admin-post.php';
  const fd = new FormData(form);
  fd.set('consent','1');
  fd.set('first_name', (form.querySelector('[name=first_name]')||{{}}).value || 'علی');
  fd.set('last_name', (form.querySelector('[name=last_name]')||{{}}).value || 'آزمایشی');
  fd.set('national_id', (form.querySelector('[name=national_id]')||{{}}).value || '{evd["nid"]}');
  fd.set('birth_date', (form.querySelector('[name=birth_date]')||{{}}).value || '1370/01/01');
  fd.set('gender', 'male');
  const r = await fetch(actionUrl, {{method:'POST', body:fd, credentials:'same-origin', redirect:'follow'}});
  return {{ok:true, status:r.status, url:r.url}};
}})()""",
                True,
            )
            evd["reopen"] = reopen
            print("REOPEN", reopen, flush=True)
            if reopen and "course" in str(reopen.get("url", "")):
                goto(cdp, reopen["url"])
            else:
                goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
            st = cdp.ev(
                """({pay:!!document.querySelector('[data-mhc-course-pay]'), testPay:!!document.querySelector('[data-mhc-pay-test]'), badge:(document.querySelector('.bp-badge')||{}).innerText||'', url:location.href})"""
            )
            cid = cdp.ev(
                """(() => {
  const root = document.querySelector('[data-mhc-course-pay]');
  if (root) return root.getAttribute('data-mhc-course-id');
  const m = location.href.match(/[?&]course=(\\d+)/);
  return m ? m[1] : '';
})()"""
            )
            evd["course_id_pay"] = cid
            print("PAY_COURSE", st, "CID", cid, flush=True)

        # test pay
        st = st or {}
        if st.get("testPay"):
            cdp.ev("document.querySelector('[data-mhc-pay-test]')?.click()")
            time.sleep(2.5)
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course" + (f"&course={cid}" if cid else ""))
        elif cid and (st.get("pay") or cdp.ev("!!document.querySelector('[data-mhc-course-pay]')")):
            payr = cdp.ev(
                f"""(async () => {{
  const root = document.querySelector('[data-mhc-course-pay]');
  if (!root) return {{ok:false, err:'no pay root'}};
  const base = (root.getAttribute('data-mhc-rest-url')||'').replace(/\\/$/,'');
  const nonce = root.getAttribute('data-mhc-rest-nonce')||'';
  const r = await fetch(base + '/courses/{cid}/pay-test', {{
    method:'POST', credentials:'same-origin',
    headers:{{'Content-Type':'application/json','X-WP-Nonce':nonce}},
    body:'{{}}'
  }});
  let body=null; try{{body=await r.json();}}catch(e){{body={{err:String(e)}}}};
  return {{status:r.status, body}};
}})()""",
                True,
            )
            evd["pay_test"] = payr
            print("PAY", payr, flush=True)
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid}&mhc_result=success")

        st2 = cdp.ev(
            """({
  url: location.href,
  badge: (document.querySelector('.bp-badge')||{}).innerText||'',
  pay: !!document.querySelector('[data-mhc-course-pay]'),
  wait: /انتخاب پزشک/.test(document.body.innerText||''),
  trackNow: (document.querySelector('.bp-track__step.is-now .bp-track__label')||{}).innerText||'',
  note: (document.querySelector('.bp-note,.bp-now__title')||{}).innerText||'',
  text: (document.body.innerText||'').slice(0,450)
})"""
        )
        evd["course_after"] = st2
        print("AFTER", json.dumps(st2, ensure_ascii=False)[:1200], flush=True)
        shot(cdp, "v2-P-04-after-1440")
        viewport(cdp, 375, 812)
        goto(cdp, cdp.ev("location.href"))
        shot(cdp, "v2-P-04b-375")
        viewport(cdp, 1440, 900)

        # manual assign if waiting
        if st2.get("wait") or "انتخاب پزشک" in (st2.get("badge") or ""):
            goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-assign")
            shot(cdp, "v2-admin-assign-queue-1440")
            assigned = cdp.ev(
                """(async () => {
  const form = [...document.querySelectorAll('form')].find(f => (f.querySelector('input[name=action]')||{}).value==='mhc_assign_doctor');
  if (!form) return {ok:false, err:'no form', text:(document.querySelector('.wrap')||{}).innerText?.slice(0,400)};
  const sel = form.querySelector('select[name=doctor_id]');
  if (sel) {
    const opt = [...sel.options].find(o => o.value);
    if (opt) sel.value = opt.value;
  }
  const actionUrl = form.getAttribute('action') || '/wp-admin/admin-post.php';
  const fd = new FormData(form);
  const r = await fetch(actionUrl, {method:'POST', body:fd, credentials:'same-origin', redirect:'follow'});
  return {ok:true, status:r.status, url:r.url, doctor: sel && sel.value};
})()""",
                True,
            )
            evd["assign"] = assigned
            print("ASSIGN", assigned, flush=True)
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course" + (f"&course={cid}" if cid else ""))
            shot(cdp, "v2-after-assign-1440")
            evd["after_assign"] = cdp.ev(
                """({badge:(document.querySelector('.bp-badge')||{}).innerText||'', text:(document.body.innerText||'').slice(0,350)})"""
            )

        # SMS log
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=sms")
        shot(cdp, "v2-admin-sms-1440")
        evd["sms"] = cdp.ev("(document.querySelector('.wrap')||{}).innerText?.slice(0,2000)")

        goto(cdp, f"{BASE}/bp-club-rules/")
        evd["clock_final"] = clock_label(cdp)
        print("CLOCK_FINAL", evd["clock_final"], flush=True)
        shot(cdp, "v2-clock-final-1440")

        # P-03b shots refresh
        for name, w, h in [("v2-P-03b-1440", 1440, 900), ("v2-P-03b-375", 375, 812)]:
            viewport(cdp, w, h)
            goto(cdp, f"{BASE}/bp-club-rules/")
            shot(cdp, name, f"{BASE}/bp-club-rules/")

        open(os.path.join(OUT, "e2e-evidence-v2.json"), "w", encoding="utf-8").write(
            json.dumps(evd, ensure_ascii=False, indent=2)
        )
        print("DONE_V2", flush=True)
    finally:
        cdp.close()


if __name__ == "__main__":
    main()
