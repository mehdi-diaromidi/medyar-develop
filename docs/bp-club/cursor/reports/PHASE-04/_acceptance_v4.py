# Phase 04 v4: close open course → pending → expire → reopen no-link → test pay → assign.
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


def goto(cdp, url, wait=1.4):
    cdp.call("Page.enable")
    cdp.call("Network.enable")
    cdp.call("Page.navigate", {"url": url})
    end = time.time() + 40
    while time.time() < end:
        if cdp.ev("document.readyState") in ("interactive", "complete"):
            break
        time.sleep(0.3)
    time.sleep(wait)


def shot(cdp, name):
    cdp.ev(
        "(() => { const w=document.querySelector('.wrap h1,[data-mhc-course-pay],.bp-now-card,.bp-track'); if(w) w.scrollIntoView({block:'start'}); })()"
    )
    time.sleep(0.25)
    data = base64.b64decode(
        cdp.call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"]
    )
    open(os.path.join(OUT, f"{name}.png"), "wb").write(data)
    print("SHOT", name, len(data), flush=True)


def clock_click(cdp, do_value):
    return cdp.ev(
        f"""(() => {{
  const form=document.querySelector('details.mns-clock form'); if(!form) return {{ok:false}};
  const d=form.closest('details'); if(d) d.open=true;
  const btn=form.querySelector('button[name="do"][value="{do_value}"]'); if(!btn) return {{ok:false}};
  btn.click(); return {{ok:true}};
}})()"""
    )


def state(cdp):
    return cdp.ev(
        """({
  url:location.href,
  badge:(document.querySelector('.bp-badge')||{}).innerText||'',
  pay:!!document.querySelector('[data-mhc-course-pay]'),
  testPay:!!document.querySelector('[data-mhc-pay-test]'),
  waitTitle:(document.querySelector('.bp-now__title')||{}).innerText||'',
  trackNow:(document.querySelector('.bp-track__step.is-now .bp-track__label')||{}).innerText||'',
  lead:(document.querySelector('.mns-page-header__lead')||{}).innerText||'',
  cid:(document.querySelector('[data-mhc-course-pay]')||{}).getAttribute?.('data-mhc-course-id')||(location.href.match(/course=(\\d+)/)||[])[1]||'',
  text:(document.body.innerText||'').slice(0,400)
})"""
    )


def reopen_course(cdp):
    goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=signup")
    return cdp.ev(
        """(async () => {
  if (!document.querySelector('form[data-mhc-patient-form]')) {
    return {ok:false, redirected:true, url:location.href, text:(document.body.innerText||'').slice(0,250)};
  }
  const form=document.querySelector('form[data-mhc-patient-form]');
  const prov=form.querySelector('select[name=province]');
  if (prov){ const o=[...prov.options].find(x=>/THR|تهران/i.test(x.value+x.textContent)); if(o){prov.value=o.value; prov.dispatchEvent(new Event('change',{bubbles:true}));} }
  await new Promise(r=>setTimeout(r,1200));
  const city=form.querySelector('select[name=city_id]');
  if (city){ const o=[...city.options].find(x=>x.value); if(o) city.value=o.value; }
  const ins=form.querySelector('select[name=insurance_base]'); if(ins&&ins.options.length>1) ins.selectedIndex=1;
  const g=form.querySelector('input[name=gender][value=male]'); if(g) g.checked=true;
  const c=form.querySelector('input[name=consent]'); if(c) c.checked=true;
  const fd=new FormData(form);
  fd.set('first_name',(form.querySelector('[name=first_name]')||{}).value||'علی');
  fd.set('last_name',(form.querySelector('[name=last_name]')||{}).value||'آزمایشی');
  fd.set('national_id',(form.querySelector('[name=national_id]')||{}).value||'0499370899');
  fd.set('birth_date','1370/01/01');
  fd.set('gender','male');
  fd.set('consent','1');
  if (prov) fd.set('province', prov.value);
  if (city) fd.set('city_id', city.value);
  if (ins) fd.set('insurance_base', ins.value);
  const r=await fetch(form.getAttribute('action'),{method:'POST',body:fd,credentials:'same-origin',redirect:'follow'});
  return {ok:true,status:r.status,url:r.url};
})()""",
        True,
    )


def clear_ref_cookie(cdp):
    cdp.call("Network.enable")
    try:
        cdp.call("Network.deleteCookies", {"name": "mhc_ref", "url": BASE + "/"})
    except Exception as e:
        print("DEL_COOKIE_ERR", e, flush=True)


def tick_now(cdp):
    goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-courses")
    return cdp.ev(
        """(async () => {
  const a=[...document.querySelectorAll('a')].find(x=>/mhc_tick_now|کران/.test((x.textContent||'')+(x.href||'')));
  if(!a) return {ok:false, wrap:(document.querySelector('.wrap')||{}).innerText?.slice(0,400)};
  const r=await fetch(a.href,{credentials:'same-origin',redirect:'follow'});
  return {ok:true,status:r.status,url:r.url};
})()""",
        True,
    )


def ensure_test_pay(cdp):
    goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=general")
    return cdp.ev(
        """(async () => {
  const form=[...document.querySelectorAll('form')].find(f=>(f.querySelector('input[name=action]')||{}).value==='mhc_settings_save');
  if(!form) return false;
  const pay=form.querySelector('input[name=mhc_payment_test_mode]'); if(pay) pay.checked=true;
  await fetch(form.getAttribute('action'),{method:'POST',body:new FormData(form),credentials:'same-origin',redirect:'follow'});
  return true;
})()""",
        True,
    )


def dev_close_open_course(cdp):
    goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-courses")
    href = cdp.ev(
        "([...document.querySelectorAll('a')].find(a => /[?&]course=\\d+/.test(a.href||''))||{}).href||''"
    )
    if not href:
        return {"ok": False, "err": "no detail link", "wrap": cdp.ev("(document.querySelector('.wrap')||{}).innerText?.slice(0,500)")}
    goto(cdp, href)
    return cdp.ev(
        """(async () => {
  const form=[...document.querySelectorAll('form')].find(f=>(f.querySelector('input[name=action]')||{}).value==='mhc_dev_close_course');
  if(!form) return {ok:false, err:'no close form', url:location.href, text:(document.querySelector('.wrap')||{}).innerText?.slice(0,500)};
  const r=await fetch(form.getAttribute('action'),{method:'POST',body:new FormData(form),credentials:'same-origin',redirect:'follow'});
  return {ok:true,status:r.status,url:r.url};
})()""",
        True,
    )


def do_test_pay(cdp):
    if cdp.ev("!!document.querySelector('[data-mhc-pay-test]')"):
        cdp.ev("document.querySelector('[data-mhc-pay-test]').click()")
        time.sleep(2.5)
        return {"via": "button"}
    return cdp.ev(
        """(async () => {
  const root=document.querySelector('[data-mhc-course-pay]'); if(!root) return {err:'no root'};
  const base=(root.getAttribute('data-mhc-rest-url')||'').replace(/\\/$/,'');
  const nonce=root.getAttribute('data-mhc-rest-nonce')||'';
  const id=root.getAttribute('data-mhc-course-id');
  const r=await fetch(base+'/courses/'+id+'/pay-test',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':nonce},body:'{}'});
  let body=null; try{body=await r.json()}catch(e){body={e:String(e)}};
  return {via:'rest',status:r.status,body};
})()""",
        True,
    )


def main():
    cdp = CDP(pick()["webSocketDebuggerUrl"])
    evd = {"v": 4}
    try:
        cdp.call("Runtime.enable")
        viewport(cdp, 1440, 900)

        goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
        evd["start"] = state(cdp)
        print("START", json.dumps(evd["start"], ensure_ascii=False)[:800], flush=True)

        evd["dev_close"] = dev_close_open_course(cdp)
        print("DEV_CLOSE", evd["dev_close"], flush=True)

        clear_ref_cookie(cdp)
        ensure_test_pay(cdp)

        # --- pending for expire ---
        re = reopen_course(cdp)
        evd["reopen_expire"] = re
        print("REOPEN_EXPIRE", re, flush=True)
        goto(cdp, (re or {}).get("url") or f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
        st = state(cdp)
        print("PENDING", json.dumps(st, ensure_ascii=False)[:900], flush=True)
        shot(cdp, "v4-P-04-pending-1440")
        viewport(cdp, 375, 812)
        goto(cdp, cdp.ev("location.href"))
        shot(cdp, "v4-P-04-pending-375")
        viewport(cdp, 1440, 900)
        cid = st.get("cid")

        # expire
        goto(cdp, f"{BASE}/bp-club-rules/")
        for _ in range(7):
            clock_click(cdp, "day")
            time.sleep(0.55)
        evd["clock7"] = cdp.ev(
            "({summary:(document.querySelector('details.mns-clock summary')||{}).innerText||'',shifted:!!document.querySelector('details.mns-clock.is-shifted')})"
        )
        print("CLOCK7", evd["clock7"], flush=True)
        shot(cdp, "v4-clock-plus7-1440")
        evd["tick"] = tick_now(cdp)
        print("TICK", evd["tick"], flush=True)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course" + (f"&course={cid}" if cid else ""))
        evd["expired_course"] = state(cdp)
        print("EXPIRED_COURSE", json.dumps(evd["expired_course"], ensure_ascii=False)[:800], flush=True)
        shot(cdp, "v4-course-expired-1440")
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-courses&status=expired")
        shot(cdp, "v4-admin-expired-1440")
        evd["expired_admin"] = cdp.ev(
            "(document.querySelector('.wrap')||{}).innerText?.replace(/\\s+/g,' ').slice(0,900)"
        )
        print("EXPIRED_ADMIN", (evd["expired_admin"] or "")[:500], flush=True)

        goto(cdp, f"{BASE}/bp-club-rules/")
        clock_click(cdp, "reset")
        time.sleep(1)

        # --- no-link pay → awaiting → assign ---
        clear_ref_cookie(cdp)
        re2 = reopen_course(cdp)
        evd["reopen_nolink"] = re2
        print("REOPEN_NOLINK", re2, flush=True)
        goto(cdp, (re2 or {}).get("url") or f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
        st2 = state(cdp)
        print("PENDING_NOLINK", json.dumps(st2, ensure_ascii=False)[:900], flush=True)
        shot(cdp, "v4-P-04-nolink-1440")
        # doctor should be unspecified in lead
        evd["pay_nolink"] = do_test_pay(cdp)
        print("PAY_NOLINK", evd["pay_nolink"], flush=True)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
        st3 = state(cdp)
        evd["after_pay_nolink"] = st3
        print("AFTER_PAY_NOLINK", json.dumps(st3, ensure_ascii=False)[:900], flush=True)
        shot(cdp, "v4-P-04b-1440")
        viewport(cdp, 375, 812)
        goto(cdp, cdp.ev("location.href"))
        shot(cdp, "v4-P-04b-375")
        viewport(cdp, 1440, 900)

        if st3.get("waitTitle") or "انتخاب پزشک" in (st3.get("badge") or "") or "هنوز مشخص نشده" in (st3.get("lead") or ""):
            goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-assign")
            shot(cdp, "v4-admin-assign-1440")
            assigned = cdp.ev(
                """(async () => {
  const form=[...document.querySelectorAll('form')].find(f=>(f.querySelector('input[name=action]')||{}).value==='mhc_assign_doctor');
  if(!form) return {ok:false,text:(document.querySelector('.wrap')||{}).innerText?.slice(0,500)};
  const sel=form.querySelector('select[name=doctor_id]');
  if(sel){const o=[...sel.options].find(x=>x.value); if(o) sel.value=o.value;}
  const r=await fetch(form.getAttribute('action'),{method:'POST',body:new FormData(form),credentials:'same-origin',redirect:'follow'});
  return {ok:true,status:r.status,url:r.url,doctor:sel&&sel.value};
})()""",
                True,
            )
            evd["assign"] = assigned
            print("ASSIGN", assigned, flush=True)
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
            evd["after_assign"] = state(cdp)
            shot(cdp, "v4-after-assign-1440")
            print("AFTER_ASSIGN", evd["after_assign"], flush=True)

        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=sms")
        shot(cdp, "v4-sms-final-1440")
        evd["sms"] = cdp.ev("(document.querySelector('.wrap')||{}).innerText?.slice(0,4500)")
        print("SMS", (evd["sms"] or "")[:800], flush=True)

        for name, w, h in [("v4-P-03b-1440", 1440, 900), ("v4-P-03b-375", 375, 812)]:
            viewport(cdp, w, h)
            goto(cdp, f"{BASE}/bp-club-rules/")
            shot(cdp, name)

        open(os.path.join(OUT, "e2e-evidence-v4.json"), "w", encoding="utf-8").write(
            json.dumps(evd, ensure_ascii=False, indent=2)
        )
        print("DONE_V4", flush=True)
    finally:
        cdp.close()


if __name__ == "__main__":
    main()
