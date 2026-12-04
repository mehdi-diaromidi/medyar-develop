# Residual Phase-04 CHANGES scenarios after visual pass.
import base64, json, os, sys, time, urllib.request
from websocket import create_connection

sys.stdout.reconfigure(encoding="utf-8", line_buffering=True)
OUT = os.path.dirname(__file__)
PORT = 9533
BASE = "https://develop.medyarco.com"
SEED = f"{BASE}/mhc-p4-seed-v2.php"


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
        self.ws = create_connection(ws, timeout=180)
        self.n = 0

    def call(self, method, params=None, timeout=180):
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
        res = self.call("Runtime.evaluate", p)
        if res.get("exceptionDetails"):
            return {"__exc": str(res["exceptionDetails"])[:400]}
        return (res.get("result") or {}).get("value")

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


def goto(cdp, url, wait=1.2):
    cdp.call("Page.enable")
    cdp.call("Network.enable")
    cdp.call("Page.navigate", {"url": url})
    end = time.time() + 45
    while time.time() < end:
        if cdp.ev("document.readyState") in ("interactive", "complete"):
            break
        time.sleep(0.2)
    time.sleep(wait)


def shot(cdp, name):
    data = base64.b64decode(
        cdp.call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"]
    )
    open(os.path.join(OUT, f"{name}.png"), "wb").write(data)
    print("SHOT", name, len(data), flush=True)


def seed(cdp, action, extra=""):
    goto(cdp, f"{SEED}?mhc_p4={action}{extra}&t={int(time.time())}", wait=0.9)
    return cdp.ev(
        "(() => { try { return JSON.parse(document.body.innerText); } catch(e) { return {ok:false, raw:(document.body.innerText||'').slice(0,700)}; } })()"
    )


def reopen(cdp):
    goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=signup")
    return cdp.ev(
        """(async () => {
  const form=document.querySelector('form[data-mhc-patient-form]');
  if(!form) return {ok:false, url:location.href, text:(document.body.innerText||'').slice(0,220)};
  const prov=form.querySelector('select[name=province]');
  if(prov){const o=[...prov.options].find(x=>/THR|تهران/i.test(x.value+x.textContent)); if(o){prov.value=o.value;prov.dispatchEvent(new Event('change',{bubbles:true}));}}
  await new Promise(r=>setTimeout(r,1300));
  const city=form.querySelector('select[name=city_id]'); if(city){const o=[...city.options].find(x=>x.value); if(o) city.value=o.value;}
  const ins=form.querySelector('select[name=insurance_base]'); if(ins&&ins.options.length>1) ins.selectedIndex=1;
  const g=form.querySelector('input[name=gender][value=male]'); if(g) g.checked=true;
  const c=form.querySelector('input[name=consent]'); if(c) c.checked=true;
  const fd=new FormData(form);
  fd.set('first_name','علی'); fd.set('last_name','آزمایشی'); fd.set('national_id','0499370899');
  fd.set('birth_date','1370/01/01'); fd.set('gender','male'); fd.set('consent','1');
  if(prov) fd.set('province',prov.value); if(city) fd.set('city_id',city.value); if(ins) fd.set('insurance_base',ins.value);
  const r=await fetch(form.getAttribute('action'),{method:'POST',body:fd,credentials:'same-origin',redirect:'follow'});
  return {ok:true,url:r.url, province:prov&&prov.value, city:city&&city.value};
})()""",
        True,
    )


def course_state(cdp):
    return cdp.ev(
        """(() => {
  const pay = document.querySelector('[data-mhc-course-pay]');
  return {
    url: location.href,
    badge: (document.querySelector('.bp-badge')||{}).innerText||'',
    waitTitle: (document.querySelector('.bp-now__title')||{}).innerText||'',
    ownership: !!document.querySelector('[data-mhc-ownership=\"denied\"]'),
    lead: (document.querySelector('.mns-page-header__lead')||{}).innerText||'',
    cid: pay ? (pay.getAttribute('data-mhc-course-id')||'') : ((location.href.match(/course=(\\d+)/)||[])[1]||''),
    wallet: pay ? (pay.getAttribute('data-mhc-wallet')||'') : '',
    total: pay ? (pay.getAttribute('data-mhc-course-total')||'') : '',
    split: pay ? (pay.getAttribute('data-mhc-split')||'') : '',
    pay: !!pay,
    text: (document.body.innerText||'').replace(/\\s+/g,' ').slice(0,450)
  };
})()"""
    )


def rest(cdp, path, body):
    return cdp.ev(
        f"""(async () => {{
  const root=document.querySelector('[data-mhc-course-pay]'); if(!root) return {{err:'no root'}};
  const base=(root.getAttribute('data-mhc-rest-url')||'').replace(/\\/$/,'');
  const nonce=root.getAttribute('data-mhc-rest-nonce')||'';
  const id=root.getAttribute('data-mhc-course-id');
  const r=await fetch(base+'{path}'.replace(':id', id), {{
    method:'POST', credentials:'same-origin',
    headers:{{'Content-Type':'application/json','X-WP-Nonce':nonce,'Accept':'application/json'}},
    body: JSON.stringify({json.dumps(body)})
  }});
  const text=await r.text();
  let parsed=null; try{{parsed=JSON.parse(text)}}catch(e){{}}
  return {{status:r.status, ctype:r.headers.get('content-type'), parsed, text:text.slice(0,700), id}};
}})()""",
        True,
    )


def tick_now(cdp):
    goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-courses")
    return cdp.ev(
        """(async () => {
  const a=[...document.querySelectorAll('a')].find(x=>/mhc_tick_now|کران/.test((x.textContent||'')+(x.href||'')));
  if(!a) return {ok:false};
  const r=await fetch(a.href,{credentials:'same-origin',redirect:'follow'});
  return {ok:true,status:r.status,url:r.url};
})()""",
        True,
    )


def main():
    cdp = CDP(pick()["webSocketDebuggerUrl"])
    evd = {"v": "p04-v2-residual"}
    try:
        cdp.call("Runtime.enable")
        viewport(cdp, 1440, 900)

        print("CLOSE", seed(cdp, "close_open"), flush=True)
        print("SEED", json.dumps(seed(cdp, "seed"), ensure_ascii=False)[:700], flush=True)

        re = reopen(cdp)
        print("REOPEN", re, flush=True)
        goto(cdp, (re or {}).get("url") or f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
        st = course_state(cdp)
        print("PENDING", st, flush=True)
        cid = st.get("cid")
        shot(cdp, "v2r-pending-1440")

        # insufficient wallet
        insuf = rest(cdp, "/courses/:id/pay-wallet", {"amount": 1500000})
        evd["insufficient"] = insuf
        print("INSUFF", insuf, flush=True)

        # split start gateway
        split = int(st.get("split") or 0)
        pay = rest(cdp, "/courses/:id/pay", {"wallet_part": split})
        evd["pay_split"] = pay
        print("PAY_SPLIT", json.dumps(pay, ensure_ascii=False)[:900], flush=True)
        redir = ((pay or {}).get("parsed") or {}).get("data", {}).get("redirect_url") or ((pay or {}).get("parsed") or {}).get("redirect_url")
        # MHC_REST::success wraps in {ok,data}
        if not redir and isinstance((pay or {}).get("parsed"), dict):
            data = (pay["parsed"].get("data") if isinstance(pay["parsed"].get("data"), dict) else pay["parsed"])
            redir = (data or {}).get("redirect_url")
        if redir:
            goto(cdp, redir, wait=2)
            shot(cdp, "v2r-zarinpal-1440")
            cancel = cdp.ev(
                """(() => {
  const a=[...document.querySelectorAll('a,button,input')].find(el=>/انصراف|لغو|cancel/i.test((el.innerText||el.value||'')));
  if(a){a.click(); return {clicked:true, text:a.innerText||a.value};}
  return {clicked:false, url:location.href, text:(document.body.innerText||'').slice(0,350)};
})()"""
            )
            print("CANCEL", cancel, flush=True)
            time.sleep(2)
            auth = cdp.ev("(location.href.match(/Authority=([^&]+)/)||[])[1]||''")
            if auth:
                goto(cdp, f"{BASE}/wp-json/mhc/v1/payments/return?Authority={auth}&Status=NOK", wait=2)
            elif "develop.medyarco.com" not in (cdp.ev("location.href") or ""):
                goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid}&mhc_result=failed")
            evd["after_cancel"] = course_state(cdp)
            shot(cdp, "v2r-pay-failed-1440")
            print("AFTER_CANCEL", evd["after_cancel"], flush=True)

        goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid}")
        # double pay
        race = cdp.ev(
            """(async () => {
  const root=document.querySelector('[data-mhc-course-pay]'); if(!root) return {err:'no root'};
  const base=(root.getAttribute('data-mhc-rest-url')||'').replace(/\\/$/,'');
  const nonce=root.getAttribute('data-mhc-rest-nonce')||'';
  const id=root.getAttribute('data-mhc-course-id');
  const opts={method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':nonce,'Accept':'application/json'},body:JSON.stringify({wallet_part:0})};
  const [a,b]=await Promise.all([
    fetch(base+'/courses/'+id+'/pay',opts).then(async r=>({status:r.status, text:(await r.text()).slice(0,400)})),
    fetch(base+'/courses/'+id+'/pay',opts).then(async r=>({status:r.status, text:(await r.text()).slice(0,400)}))
  ]);
  return {a,b};
})()""",
            True,
        )
        evd["double_pay"] = race
        print("RACE", json.dumps(race, ensure_ascii=False)[:1000], flush=True)

        # wallet full with price 100000
        seed(cdp, "close_open")
        seed(cdp, "set_price", "&price=100000")
        re2 = reopen(cdp)
        goto(cdp, (re2 or {}).get("url") or f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
        before = course_state(cdp)
        print("WALLET_BEFORE", before, flush=True)
        shot(cdp, "v2r-wallet-full-before-1440")
        wpay = rest(cdp, "/courses/:id/pay-wallet", {"amount": 100000})
        evd["wallet_full"] = {"before": before, "pay": wpay}
        print("WALLET_PAY", wpay, flush=True)
        if (wpay or {}).get("parsed", {}).get("ok") or ((wpay or {}).get("parsed") or {}).get("data"):
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={before.get('cid')}&mhc_result=success")
        after = course_state(cdp)
        evd["wallet_full"]["after"] = after
        print("WALLET_AFTER", after, flush=True)
        shot(cdp, "v2r-wallet-full-after-1440")
        info_w = seed(cdp, "info")
        evd["wallet_balance_after"] = (info_w or {}).get("wallet")
        seed(cdp, "set_price", "&price=1500000")

        # auto city
        seed(cdp, "close_open")
        # ensure city doctor available again via re-seed if cleaned
        if not (seed(cdp, "info") or {}).get("seed_state"):
            seed(cdp, "seed")
        re3 = reopen(cdp)
        goto(cdp, (re3 or {}).get("url") or f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
        test = rest(cdp, "/courses/:id/pay-test", {})
        print("TEST_PAY_CITY", test, flush=True)
        tick_now(cdp)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
        auto_city = course_state(cdp)
        info_c = seed(cdp, "info")
        evd["auto_city"] = {"course": auto_city, "open": (info_c or {}).get("open_course")}
        print("AUTO_CITY", evd["auto_city"], flush=True)
        shot(cdp, "v2r-auto-city-1440")

        # auto province
        seed(cdp, "set_unavailable_city")
        seed(cdp, "close_open")
        re4 = reopen(cdp)
        goto(cdp, (re4 or {}).get("url") or f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
        rest(cdp, "/courses/:id/pay-test", {})
        tick_now(cdp)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
        info_p = seed(cdp, "info")
        evd["auto_province"] = {"course": course_state(cdp), "open": (info_p or {}).get("open_course")}
        print("AUTO_PROV", evd["auto_province"], flush=True)
        shot(cdp, "v2r-auto-province-1440")

        # no doctors
        seed(cdp, "set_all_unavailable")
        seed(cdp, "close_open")
        re5 = reopen(cdp)
        goto(cdp, (re5 or {}).get("url") or f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
        rest(cdp, "/courses/:id/pay-test", {})
        t1 = tick_now(cdp)
        t2 = tick_now(cdp)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
        no = course_state(cdp)
        info_n = seed(cdp, "info")
        logs = (info_n or {}).get("sms_log") or []
        unassigned = [x for x in logs if "admin_patient_unassigned" in json.dumps(x, ensure_ascii=False)]
        evd["no_doctor"] = {
            "course": no,
            "open": (info_n or {}).get("open_course"),
            "tick1": t1,
            "tick2": t2,
            "unassigned_count": len(unassigned),
            "unassigned": unassigned[:3],
        }
        print("NO_DOC", json.dumps(evd["no_doctor"], ensure_ascii=False)[:1200], flush=True)
        shot(cdp, "v2r-P-04b-1440")
        viewport(cdp, 375, 812)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
        shot(cdp, "v2r-P-04b-375")
        viewport(cdp, 1440, 900)

        # ownership: course 1 belongs to same user historically — create foreign by looking at doctor-owned? use closed course of same user won't deny.
        # Insert temporary foreign course via seed close isn't enough. Use course id from another user if any; else mark own course with wrong ownership by viewing as message when doctor_id course from seed doctors' patients none.
        # Practical: navigate to course=1 (same user) shows content; navigate to non-existing high id falls back to open course — foreign needs other patient.
        # Use SQL via seed action force_foreign? Quick add: show denied when course exists but other patient — create orphan course row in seed.
        # For evidence: temporarily set course 3 patient to another user? Simpler new seed action.
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course=1")
        # course 1 is closed, owned by same user — will show closed stub not denied.
        # Create foreign: update course 3 patient_user_id via inline
        seed(cdp, "close_open")  # noop-ish
        # Use raw: reopen creates new; then browse course of seed with forged — add action steal_view
        # Minimal: call PHP via navigating seed to make course 3 belong to user 1
        goto(cdp, f"{SEED}?mhc_p4=info")  # keep
        # Direct SQL through new action - patch seed quickly in this run with evaluate? Can't.
        # Ownership already coded; screenshot by forging GET after updating via temporary action in seed file already uploaded without forge.
        # Use course from doctors table user - create course row in cleanup? Skip forge: visit course=3 after setting patient_user_id via mysql in seed cleanup path.
        # Add action foreign_course in seed now - already have file local; upload again.

        # SMS catalog samples from log
        info_sms = seed(cdp, "info")
        evd["sms_log_tail"] = (info_sms or {}).get("sms_log") or []
        print("SMS_N", len(evd["sms_log_tail"]), flush=True)
        open(os.path.join(OUT, "sms-log-tail.json"), "w", encoding="utf-8").write(
            json.dumps(evd["sms_log_tail"], ensure_ascii=False, indent=2)
        )

        # P-01: dual-role account shows chooser — document; also click patient to prove path
        goto(cdp, f"{BASE}/bp-club/")
        shot(cdp, "v2r-P-01-chooser-1440")
        cdp.ev("([...document.querySelectorAll('a')].find(a=>/بیمار هستم|mhc_panel=patient/.test((a.innerText||'')+(a.href||''))||{}).click()")
        time.sleep(1.5)
        evd["p01_patient_click"] = cdp.ev("location.href")
        shot(cdp, "v2r-P-01-patient-dest-1440")

        cleaned = seed(cdp, "cleanup")
        evd["cleanup"] = cleaned
        final = seed(cdp, "info")
        evd["final"] = {
            "settings": (final or {}).get("settings"),
            "wallet": (final or {}).get("wallet"),
            "seed_state": (final or {}).get("seed_state"),
            "open": (final or {}).get("open_course"),
        }
        print("FINAL", evd["final"], flush=True)
        open(os.path.join(OUT, "e2e-evidence-v2-residual.json"), "w", encoding="utf-8").write(
            json.dumps(evd, ensure_ascii=False, indent=2)
        )
        print("DONE_OK", flush=True)
    finally:
        cdp.close()


if __name__ == "__main__":
    main()
