# Phase 04 acceptance v3 — pay/expire/assign on existing patient session.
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
    raise SystemExit("no page")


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


def shot(cdp, name, url=None):
    cdp.ev(
        """(() => {
  const w = document.querySelector('.wrap h1, [data-mhc-course-pay], .bp-track, .bp-now-card, .mns-rules__hero');
  if (w) w.scrollIntoView({block:'start'});
})()"""
    )
    time.sleep(0.3)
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
  if (!form) return {{ok:false}};
  const d = form.closest('details'); if (d) d.open = true;
  const btn = form.querySelector('button[name="do"][value="{do_value}"]');
  if (!btn) return {{ok:false}};
  btn.click(); return {{ok:true}};
}})()"""
    )


def course_state(cdp):
    return cdp.ev(
        """({
  url: location.href,
  badge: (document.querySelector('.bp-badge')||{}).innerText||'',
  pay: !!document.querySelector('[data-mhc-course-pay]'),
  testPay: !!document.querySelector('[data-mhc-pay-test]'),
  waitTitle: (document.querySelector('.bp-now__title')||{}).innerText||'',
  trackNow: (document.querySelector('.bp-track__step.is-now .bp-track__label')||{}).innerText||'',
  cid: (document.querySelector('[data-mhc-course-pay]')||{}).getAttribute?.('data-mhc-course-id') || (location.href.match(/course=(\\d+)/)||[])[1] || '',
  text: (document.body.innerText||'').slice(0,450)
})"""
    )


def main():
    cdp = CDP(pick()["webSocketDebuggerUrl"])
    evd = {"v": 3}
    try:
        cdp.call("Runtime.enable")
        viewport(cdp, 1440, 900)

        goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
        st = course_state(cdp)
        evd["before"] = st
        print("BEFORE", json.dumps(st, ensure_ascii=False)[:1200], flush=True)
        shot(cdp, "v3-P-04-1440")
        viewport(cdp, 375, 812)
        goto(cdp, cdp.ev("location.href"))
        shot(cdp, "v3-P-04-375")
        viewport(cdp, 1440, 900)

        cid = st.get("cid") or ""
        # ownership
        if cid:
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={max(1,int(cid)-50)}")
            evd["ownership"] = course_state(cdp)
            print("OWN", evd["ownership"], flush=True)
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid}")

        # Expire path: +7 days then tick, on THIS pending course
        if st.get("pay"):
            goto(cdp, f"{BASE}/bp-club-rules/")
            for _ in range(7):
                clock_click(cdp, "day")
                time.sleep(0.6)
            evd["clock7"] = cdp.ev(
                """({summary:(document.querySelector('details.mns-clock summary')||{}).innerText||'', shifted:!!document.querySelector('details.mns-clock.is-shifted')})"""
            )
            print("CLOCK7", evd["clock7"], flush=True)
            shot(cdp, "v3-clock-plus7-1440")
            goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-courses")
            tick = cdp.ev(
                """(async () => {
  const a = [...document.querySelectorAll('a')].find(x => /mhc_tick_now|کران/.test((x.textContent||'')+(x.href||'')));
  if (!a) return {ok:false, text:(document.querySelector('.wrap')||{}).innerText?.slice(0,400)};
  const r = await fetch(a.href, {credentials:'same-origin', redirect:'follow'});
  return {ok:true, status:r.status, url:r.url};
})()""",
                True,
            )
            evd["tick"] = tick
            print("TICK", tick, flush=True)
            time.sleep(1)
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid}")
            evd["after_expire"] = course_state(cdp)
            print("AFTER_EXPIRE", json.dumps(evd["after_expire"], ensure_ascii=False)[:800], flush=True)
            shot(cdp, "v3-course-expired-1440")
            goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-courses&status=expired")
            shot(cdp, "v3-admin-expired-1440")
            evd["expired_admin"] = cdp.ev(
                "(document.querySelector('.wrap')||{}).innerText?.replace(/\\s+/g,' ').slice(0,900)"
            )
            print("EXPIRED_ADMIN", (evd["expired_admin"] or "")[:500], flush=True)

            # reset clock
            goto(cdp, f"{BASE}/bp-club-rules/")
            clock_click(cdp, "reset")
            time.sleep(1)

            # open new course (no link needed)
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=signup")
            reopen = cdp.ev(
                """(async () => {
  const form = document.querySelector('form[data-mhc-patient-form]');
  if (!form) return {ok:false, url:location.href, text:(document.body.innerText||'').slice(0,250)};
  const set = (n,v)=>{ const el=form.querySelector(`[name="${n}"]`); if(!el) return; if(el.type==='checkbox'){el.checked=!!v;return;} el.value=v; };
  set('first_name','علی'); set('last_name','آزمایشی'); set('national_id','0499370899');
  set('birth_date','1370/01/01'); 
  const g=form.querySelector('input[name=gender][value=male]'); if(g) g.checked=true;
  const prov=form.querySelector('select[name=province]');
  if (prov){ const o=[...prov.options].find(x=>/THR|تهران/i.test(x.value+x.textContent)); if(o){prov.value=o.value; prov.dispatchEvent(new Event('change',{bubbles:true}));} }
  await new Promise(r=>setTimeout(r,1200));
  const city=form.querySelector('select[name=city_id]');
  if (city){ const o=[...city.options].find(x=>x.value); if(o) city.value=o.value; }
  const ins=form.querySelector('select[name=insurance_base]'); if(ins&&ins.options.length>1) ins.selectedIndex=1;
  const c=form.querySelector('input[name=consent]'); if(c) c.checked=true;
  const fd=new FormData(form);
  fd.set('consent','1'); fd.set('birth_date','1370/01/01'); fd.set('gender','male');
  if (prov) fd.set('province', prov.value); if (city) fd.set('city_id', city.value); if (ins) fd.set('insurance_base', ins.value);
  const r=await fetch(form.getAttribute('action'),{method:'POST',body:fd,credentials:'same-origin',redirect:'follow'});
  return {ok:true,status:r.status,url:r.url};
})()""",
                True,
            )
            evd["reopen"] = reopen
            print("REOPEN", reopen, flush=True)
            goto(cdp, (reopen or {}).get("url") or f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
            st = course_state(cdp)
            cid = st.get("cid") or ""
            evd["pay_course"] = st
            print("PAY_COURSE", json.dumps(st, ensure_ascii=False)[:800], flush=True)
            shot(cdp, "v3-P-04-reopen-1440")

        # Ensure payment_test still on + test pay
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course" + (f"&course={cid}" if cid else ""))
        st = course_state(cdp)
        if not st.get("testPay"):
            # enable settings again
            goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=general")
            cdp.ev(
                """(async () => {
  const form=[...document.querySelectorAll('form')].find(f=>(f.querySelector('input[name=action]')||{}).value==='mhc_settings_save');
  if(!form) return false;
  const pay=form.querySelector('input[name=mhc_payment_test_mode]'); if(pay) pay.checked=true;
  const fd=new FormData(form);
  await fetch(form.getAttribute('action'),{method:'POST',body:fd,credentials:'same-origin',redirect:'follow'});
  return true;
})()""",
                True,
            )
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course" + (f"&course={cid}" if cid else ""))
            st = course_state(cdp)
        print("PRE_PAY", st, flush=True)
        cid = st.get("cid") or cid

        if st.get("testPay"):
            cdp.ev("document.querySelector('[data-mhc-pay-test]')?.click()")
            time.sleep(2.5)
        elif st.get("pay") and cid:
            pay = cdp.ev(
                f"""(async () => {{
  const root=document.querySelector('[data-mhc-course-pay]');
  const base=(root.getAttribute('data-mhc-rest-url')||'').replace(/\\/$/,'');
  const nonce=root.getAttribute('data-mhc-rest-nonce')||'';
  const r=await fetch(base+'/courses/{cid}/pay-test',{{method:'POST',credentials:'same-origin',headers:{{'Content-Type':'application/json','X-WP-Nonce':nonce}},body:'{{}}'}});
  let body=null; try{{body=await r.json()}}catch(e){{body={{e:String(e)}}}};
  return {{status:r.status, body}};
}})()""",
                True,
            )
            evd["pay"] = pay
            print("PAY", pay, flush=True)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course" + (f"&course={cid}" if cid else ""))
        st2 = course_state(cdp)
        evd["after_pay"] = st2
        print("AFTER_PAY", json.dumps(st2, ensure_ascii=False)[:1000], flush=True)
        shot(cdp, "v3-P-04-after-pay-1440")
        viewport(cdp, 375, 812)
        goto(cdp, cdp.ev("location.href"))
        shot(cdp, "v3-P-04b-375")
        viewport(cdp, 1440, 900)

        # If intake (had doctor via link) — good. If awaiting — assign.
        if st2.get("waitTitle") or "انتخاب پزشک" in (st2.get("badge") or ""):
            goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-assign")
            shot(cdp, "v3-admin-assign-1440")
            assigned = cdp.ev(
                """(async () => {
  const form=[...document.querySelectorAll('form')].find(f=>(f.querySelector('input[name=action]')||{}).value==='mhc_assign_doctor');
  if(!form) return {ok:false, text:(document.querySelector('.wrap')||{}).innerText?.slice(0,500)};
  const sel=form.querySelector('select[name=doctor_id]');
  if(sel){ const o=[...sel.options].find(x=>x.value); if(o) sel.value=o.value; }
  const r=await fetch(form.getAttribute('action'),{method:'POST',body:new FormData(form),credentials:'same-origin',redirect:'follow'});
  return {ok:true,status:r.status,url:r.url,doctor:sel&&sel.value};
})()""",
                True,
            )
            evd["assign"] = assigned
            print("ASSIGN", assigned, flush=True)
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course" + (f"&course={cid}" if cid else ""))
            evd["after_assign"] = course_state(cdp)
            shot(cdp, "v3-after-assign-1440")
            print("AFTER_ASSIGN", evd["after_assign"], flush=True)

        # Admin courses detail
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-courses")
        shot(cdp, "v3-admin-courses-1440")
        if cid:
            goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-courses&course={cid}")
            shot(cdp, "v3-admin-course-detail-1440")
            evd["admin_detail"] = cdp.ev(
                "(document.querySelector('.wrap')||{}).innerText?.replace(/\\s+/g,' ').slice(0,700)"
            )

        # SMS
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=sms")
        shot(cdp, "v3-admin-sms-1440")
        evd["sms"] = cdp.ev("(document.querySelector('.wrap')||{}).innerText?.slice(0,2500)")
        print("SMS_SNIP", (evd["sms"] or "")[:600], flush=True)

        # P-03b
        for name, w, h in [("v3-P-03b-1440", 1440, 900), ("v3-P-03b-375", 375, 812)]:
            viewport(cdp, w, h)
            goto(cdp, f"{BASE}/bp-club-rules/")
            shot(cdp, name)

        # regressions
        viewport(cdp, 1440, 900)
        for name, url in [
            ("v3-home-1440", f"{BASE}/"),
            ("v3-doctor-dash-1440", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard"),
        ]:
            goto(cdp, url)
            shot(cdp, name, url)

        open(os.path.join(OUT, "e2e-evidence-v3.json"), "w", encoding="utf-8").write(
            json.dumps(evd, ensure_ascii=False, indent=2)
        )
        print("DONE_V3", flush=True)
    finally:
        cdp.close()


if __name__ == "__main__":
    main()
