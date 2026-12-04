# Phase-04 REVIEW CHANGES acceptance (visual + remaining scenarios).
import base64, json, os, sys, time, urllib.request
from websocket import create_connection

sys.stdout.reconfigure(encoding="utf-8", line_buffering=True)
OUT = os.path.dirname(__file__)
PORT = 9533
BASE = "https://develop.medyarco.com"
SEED = f"{BASE}/mhc-p4-seed.php"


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
            return {"__exc": res["exceptionDetails"]}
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


def goto(cdp, url, wait=1.3):
    cdp.call("Page.enable")
    cdp.call("Network.enable")
    cdp.call("Page.navigate", {"url": url})
    end = time.time() + 45
    while time.time() < end:
        if cdp.ev("document.readyState") in ("interactive", "complete"):
            break
        time.sleep(0.25)
    time.sleep(wait)


def shot(cdp, name, full=False):
    params = {"format": "png", "fromSurface": True}
    if full:
        params["captureBeyondViewport"] = True
    data = base64.b64decode(cdp.call("Page.captureScreenshot", params)["data"])
    path = os.path.join(OUT, f"{name}.png")
    open(path, "wb").write(data)
    print("SHOT", name, len(data), flush=True)
    return path


def seed(cdp, action, extra=""):
    url = f"{SEED}?mhc_p4={action}{extra}"
    goto(cdp, url, wait=0.8)
    return cdp.ev(
        """(() => {
  try { return JSON.parse(document.body.innerText); }
  catch(e){ return {ok:false, raw:(document.body.innerText||'').slice(0,800), err:String(e)}; }
})()"""
    )


def reopen_course(cdp, province_hint="THR|تهران"):
    goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=signup")
    return cdp.ev(
        f"""(async () => {{
  if (!document.querySelector('form[data-mhc-patient-form]')) {{
    return {{ok:false, redirected:true, url:location.href, text:(document.body.innerText||'').slice(0,250)}};
  }}
  const form=document.querySelector('form[data-mhc-patient-form]');
  const prov=form.querySelector('select[name=province]');
  if (prov){{
    const o=[...prov.options].find(x=>/{province_hint}/i.test(x.value+x.textContent));
    if(o){{prov.value=o.value; prov.dispatchEvent(new Event('change',{{bubbles:true}}));}}
  }}
  await new Promise(r=>setTimeout(r,1400));
  const city=form.querySelector('select[name=city_id]');
  if (city){{ const o=[...city.options].find(x=>x.value); if(o) city.value=o.value; }}
  const ins=form.querySelector('select[name=insurance_base]'); if(ins&&ins.options.length>1) ins.selectedIndex=1;
  const g=form.querySelector('input[name=gender][value=male]'); if(g) g.checked=true;
  const c=form.querySelector('input[name=consent]'); if(c) c.checked=true;
  const fd=new FormData(form);
  fd.set('first_name',(form.querySelector('[name=first_name]')||{{}}).value||'علی');
  fd.set('last_name',(form.querySelector('[name=last_name]')||{{}}).value||'آزمایشی');
  fd.set('national_id',(form.querySelector('[name=national_id]')||{{}}).value||'0499370899');
  fd.set('birth_date','1370/01/01');
  fd.set('gender','male');
  fd.set('consent','1');
  if (prov) fd.set('province', prov.value);
  if (city) fd.set('city_id', city.value);
  if (ins) fd.set('insurance_base', ins.value);
  const r=await fetch(form.getAttribute('action'),{{method:'POST',body:fd,credentials:'same-origin',redirect:'follow'}});
  return {{ok:true,status:r.status,url:r.url, province:prov&&prov.value, city:city&&city.value}};
}})()""",
        True,
    )


def course_state(cdp):
    return cdp.ev(
        """({
  url: location.href,
  badge: (document.querySelector('.bp-badge')||{}).innerText||'',
  pay: !!document.querySelector('[data-mhc-course-pay]'),
  stepsI: document.querySelectorAll('.bp-steps4 i').length,
  bottomIcon: document.querySelectorAll('.mns-bottom-nav__icon').length,
  bottomIcoOld: document.querySelectorAll('.mns-bottom-nav__ico').length,
  paybarDisplay: (() => { const el=document.querySelector('[data-mhc-paybar]'); if(!el) return 'missing'; const s=getComputedStyle(el); return s.display+':'+s.visibility; })(),
  trackLabelsVisible: [...document.querySelectorAll('.bp-track__label')].filter(el => getComputedStyle(el).opacity !== '0' && getComputedStyle(el).display !== 'none').map(el=>el.innerText),
  waitTitle: (document.querySelector('.bp-now__title')||{}).innerText||'',
  ownership: !!document.querySelector('[data-mhc-ownership=denied]'),
  cid: (document.querySelector('[data-mhc-course-pay]')||{}).getAttribute('data-mhc-course-id') || (location.href.match(/course=(\\d+)/)||[])[1] || '',
  wallet: (document.querySelector('[data-mhc-course-pay]')||{}).getAttribute('data-mhc-wallet') || '',
  total: (document.querySelector('[data-mhc-course-pay]')||{}).getAttribute('data-mhc-course-total') || '',
  split: (document.querySelector('[data-mhc-course-pay]')||{}).getAttribute('data-mhc-split') || '',
  text: (document.body.innerText||'').replace(/\\s+/g,' ').slice(0,500)
})"""
    )


def do_test_pay(cdp):
    return cdp.ev(
        """(async () => {
  const root=document.querySelector('[data-mhc-course-pay]'); if(!root) return {err:'no root'};
  const base=(root.getAttribute('data-mhc-rest-url')||'').replace(/\\/$/,'');
  const nonce=root.getAttribute('data-mhc-rest-nonce')||'';
  const id=root.getAttribute('data-mhc-course-id');
  const r=await fetch(base+'/courses/'+id+'/pay-test',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':nonce},body:'{}'});
  let body=null; try{body=await r.json()}catch(e){body={e:String(e)}};
  if (body && body.ok) {
    location.href = '/bp-club/?mhc_panel=patient&mhc_page=course&course='+id+'&mhc_result=success';
    await new Promise(r=>setTimeout(r,1800));
  }
  return {status:r.status,body,url:location.href};
})()""",
        True,
    )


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


def clock_click(cdp, do_value):
    return cdp.ev(
        f"""(() => {{
  const form=document.querySelector('details.mns-clock form'); if(!form) return {{ok:false}};
  const d=form.closest('details'); if(d) d.open=true;
  const btn=form.querySelector('button[name="do"][value="{do_value}"]'); if(!btn) return {{ok:false}};
  btn.click(); return {{ok:true}};
}})()"""
    )


def ensure_test_pay(cdp):
    goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=general")
    return cdp.ev(
        """(async () => {
  const form=[...document.querySelectorAll('form')].find(f=>(f.querySelector('input[name=action]')||{}).value==='mhc_settings_save');
  if(!form) return false;
  const pay=form.querySelector('input[name=mhc_payment_test_mode]'); if(pay) pay.checked=true;
  const sms=form.querySelector('[name=mhc_sms_mode]'); if(sms) sms.value='log_only';
  await fetch(form.getAttribute('action'),{method:'POST',body:new FormData(form),credentials:'same-origin',redirect:'follow'});
  return true;
})()""",
        True,
    )


def main():
    cdp = CDP(pick()["webSocketDebuggerUrl"])
    evd = {"v": "p04-v2"}
    try:
        cdp.call("Runtime.enable")
        viewport(cdp, 1440, 900)
        ensure_test_pay(cdp)

        # ---- seed / info ----
        info = seed(cdp, "info")
        evd["info_before"] = info
        print("INFO", json.dumps(info, ensure_ascii=False)[:900], flush=True)
        if not (info or {}).get("ok"):
            raise SystemExit("seed.php missing or forbidden — upload first")

        seed(cdp, "close_open")
        seeded = seed(cdp, "seed")
        evd["seed"] = seeded
        print("SEED", json.dumps(seeded, ensure_ascii=False)[:900], flush=True)

        # ---- reopen no-link course for visual + wallet ----
        re = reopen_course(cdp)
        evd["reopen"] = re
        print("REOPEN", re, flush=True)
        goto(cdp, (re or {}).get("url") or f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
        st = course_state(cdp)
        evd["pending"] = st
        print("PENDING", json.dumps(st, ensure_ascii=False)[:1000], flush=True)
        cid = st.get("cid")
        shot(cdp, "v2fix-P-04-1440")

        # wallet split UI (switch on) — amount gateway = total-wallet
        split_ui = cdp.ev(
            """(() => {
  const sw=[...document.querySelectorAll('[data-mhc-wallet-switch]')];
  sw.forEach(s => { s.checked=true; s.dispatchEvent(new Event('change',{bubbles:true})); });
  const note=(document.querySelector('[data-mhc-split-note]')||{}).innerText||'';
  const btn=(document.querySelector('[data-mhc-pay-btn] span, [data-mhc-pay-btn]')||{}).innerText||'';
  return {switches:sw.length, note, btn, hidden: !!(document.querySelector('[data-mhc-split-note]')||{}).hidden};
})()"""
        )
        evd["wallet_split_ui"] = split_ui
        print("SPLIT_UI", split_ui, flush=True)
        shot(cdp, "v2fix-wallet-split-1440")

        # start gateway (do not pay) with wallet on
        pay_start = cdp.ev(
            """(async () => {
  const root=document.querySelector('[data-mhc-course-pay]'); if(!root) return {err:'no root'};
  const base=(root.getAttribute('data-mhc-rest-url')||'').replace(/\\/$/,'');
  const nonce=root.getAttribute('data-mhc-rest-nonce')||'';
  const id=root.getAttribute('data-mhc-course-id');
  const split=parseInt(root.getAttribute('data-mhc-split')||'0',10)||0;
  const r=await fetch(base+'/courses/'+id+'/pay',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':nonce},body:JSON.stringify({wallet_part:split})});
  let body=null; try{body=await r.json()}catch(e){body={e:String(e)}};
  return {status:r.status, body, split};
})()""",
            True,
        )
        evd["pay_start_split"] = pay_start
        print("PAY_START", json.dumps(pay_start, ensure_ascii=False)[:900], flush=True)
        redir = (((pay_start or {}).get("body") or {}).get("data") or {}).get("redirect_url") or ""
        if redir:
            goto(cdp, redir, wait=2.0)
            shot(cdp, "v2fix-zarinpal-split-1440")
            # cancel if possible
            cancel = cdp.ev(
                """(() => {
  const a=[...document.querySelectorAll('a,button')].find(el=>/انصراف|لغو|cancel/i.test(el.innerText||''));
  if(a){ a.click(); return {clicked:true, text:a.innerText}; }
  return {clicked:false, text:(document.body.innerText||'').slice(0,400)};
})()"""
            )
            evd["zarinpal_cancel_click"] = cancel
            print("CANCEL", cancel, flush=True)
            time.sleep(2.5)
            # if still on zarinpal, navigate back via failed return if we have authority in URL
            after = cdp.ev("({url:location.href, text:(document.body.innerText||'').slice(0,400)})")
            evd["after_cancel"] = after
            shot(cdp, "v2fix-after-cancel-or-gateway-1440")
            if "develop.medyarco.com" not in (after or {}).get("url", ""):
                # force failed return if Authority present
                auth = cdp.ev("(location.href.match(/Authority=([^&]+)/)||[])[1]||''")
                if auth:
                    goto(
                        cdp,
                        f"{BASE}/wp-json/mhc/v1/payments/return?Authority={auth}&Status=NOK",
                        wait=2,
                    )
                else:
                    goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid}&mhc_result=failed")
                shot(cdp, "v2fix-pay-failed-1440")
                evd["failed_state"] = course_state(cdp)

        goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course" + (f"&course={cid}" if cid else ""))
        st2 = course_state(cdp)
        evd["after_gateway"] = st2
        print("AFTER_GW", json.dumps(st2, ensure_ascii=False)[:800], flush=True)

        # insufficient wallet full-pay message
        insuf = cdp.ev(
            """(async () => {
  const root=document.querySelector('[data-mhc-course-pay]'); if(!root) return {err:'no root'};
  const base=(root.getAttribute('data-mhc-rest-url')||'').replace(/\\/$/,'');
  const nonce=root.getAttribute('data-mhc-rest-nonce')||'';
  const id=root.getAttribute('data-mhc-course-id');
  const total=parseInt(root.getAttribute('data-mhc-course-total')||'0',10)||0;
  const r=await fetch(base+'/courses/'+id+'/pay-wallet',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':nonce},body:JSON.stringify({amount:total})});
  let body=null; try{body=await r.json()}catch(e){body={e:String(e)}};
  return {status:r.status, body};
})()""",
            True,
        )
        evd["wallet_insufficient"] = insuf
        print("INSUFF", insuf, flush=True)

        # double pay race (two concurrent pay-test while still pending — use pay endpoint)
        race = cdp.ev(
            """(async () => {
  const root=document.querySelector('[data-mhc-course-pay]'); if(!root) return {err:'no root'};
  const base=(root.getAttribute('data-mhc-rest-url')||'').replace(/\\/$/,'');
  const nonce=root.getAttribute('data-mhc-rest-nonce')||'';
  const id=root.getAttribute('data-mhc-course-id');
  const opts={method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':nonce},body:JSON.stringify({wallet_part:0})};
  const [a,b]=await Promise.all([
    fetch(base+'/courses/'+id+'/pay',opts).then(async r=>({status:r.status, body:await r.json().catch(()=>null)})),
    fetch(base+'/courses/'+id+'/pay',opts).then(async r=>({status:r.status, body:await r.json().catch(()=>null)}))
  ]);
  return {a,b};
})()""",
            True,
        )
        evd["double_pay"] = race
        print("RACE", json.dumps(race, ensure_ascii=False)[:1000], flush=True)

        # mobile visuals
        viewport(cdp, 375, 812)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course" + (f"&course={cid}" if cid else ""))
        time.sleep(0.8)
        # scroll paybar into view conceptually — it's fixed; capture viewport
        mob = course_state(cdp)
        evd["pending_375"] = mob
        print("MOB", json.dumps(mob, ensure_ascii=False)[:900], flush=True)
        shot(cdp, "v2fix-P-04-375")
        cdp.ev("window.scrollTo(0, document.body.scrollHeight)")
        time.sleep(0.4)
        shot(cdp, "v2fix-P-04-375-paybar")

        viewport(cdp, 1440, 900)

        # full wallet: lower price
        seed(cdp, "set_price", "&price=100000")
        seed(cdp, "close_open")
        rew = reopen_course(cdp)
        goto(cdp, (rew or {}).get("url") or f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
        wallet_before = course_state(cdp)
        evd["wallet_full_before"] = wallet_before
        print("WALLET_BEFORE", wallet_before, flush=True)
        shot(cdp, "v2fix-wallet-full-before-1440")
        paid = cdp.ev(
            """(async () => {
  const root=document.querySelector('[data-mhc-course-pay]'); if(!root) return {err:'no root'};
  const base=(root.getAttribute('data-mhc-rest-url')||'').replace(/\\/$/,'');
  const nonce=root.getAttribute('data-mhc-rest-nonce')||'';
  const id=root.getAttribute('data-mhc-course-id');
  const total=parseInt(root.getAttribute('data-mhc-course-total')||'0',10)||0;
  const bal=parseInt(root.getAttribute('data-mhc-wallet')||'0',10)||0;
  [...document.querySelectorAll('[data-mhc-wallet-switch]')].forEach(s=>{s.checked=true; s.dispatchEvent(new Event('change',{bubbles:true}));});
  const r=await fetch(base+'/courses/'+id+'/pay-wallet',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':nonce},body:JSON.stringify({amount:total})});
  let body=null; try{body=await r.json()}catch(e){body={e:String(e)}};
  if(body&&body.ok){ location.href='/bp-club/?mhc_panel=patient&mhc_page=course&course='+id+'&mhc_result=success'; await new Promise(r=>setTimeout(r,1800)); }
  return {status:r.status, body, total, bal, url:location.href};
})()""",
            True,
        )
        evd["wallet_full_pay"] = paid
        print("WALLET_PAY", paid, flush=True)
        shot(cdp, "v2fix-wallet-full-after-1440")
        seed(cdp, "set_price", "&price=1500000")

        # auto-assign city doctor
        seed(cdp, "close_open")
        re2 = reopen_course(cdp)
        goto(cdp, (re2 or {}).get("url") or f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
        pay2 = do_test_pay(cdp)
        evd["auto_city_pay"] = pay2
        time.sleep(1)
        tick_now(cdp)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
        auto_city = course_state(cdp)
        evd["auto_city"] = auto_city
        print("AUTO_CITY", json.dumps(auto_city, ensure_ascii=False)[:900], flush=True)
        shot(cdp, "v2fix-auto-city-1440")
        info2 = seed(cdp, "info")
        evd["info_after_city"] = {
            "open": (info2 or {}).get("open_course"),
            "docs": [
                {k: d.get(k) for k in ("id", "available", "province", "city_id", "first_name")}
                for d in ((info2 or {}).get("doctors") or [])
                if "آزمایشی" in str(d.get("first_name", "")) or "آزمایش" in str(d.get("first_name", ""))
            ],
        }
        print("INFO_CITY", evd["info_after_city"], flush=True)

        # province: city unavailable
        seed(cdp, "set_unavailable_city")
        seed(cdp, "close_open")
        re3 = reopen_course(cdp)
        goto(cdp, (re3 or {}).get("url") or f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
        do_test_pay(cdp)
        tick_now(cdp)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
        auto_prov = course_state(cdp)
        evd["auto_province"] = auto_prov
        print("AUTO_PROV", json.dumps(auto_prov, ensure_ascii=False)[:900], flush=True)
        shot(cdp, "v2fix-auto-province-1440")

        # no doctors
        seed(cdp, "set_all_unavailable")
        seed(cdp, "close_open")
        re4 = reopen_course(cdp)
        goto(cdp, (re4 or {}).get("url") or f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
        do_test_pay(cdp)
        t1 = tick_now(cdp)
        t2 = tick_now(cdp)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
        no_doc = course_state(cdp)
        evd["no_doctor"] = {"course": no_doc, "tick1": t1, "tick2": t2}
        print("NO_DOC", json.dumps(evd["no_doctor"], ensure_ascii=False)[:1000], flush=True)
        shot(cdp, "v2fix-P-04b-awaiting-1440")
        viewport(cdp, 375, 812)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
        shot(cdp, "v2fix-P-04b-375")
        viewport(cdp, 1440, 900)

        # SMS log scrape
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=sms")
        sms_tab = cdp.ev("(document.querySelector('.wrap')||{}).innerText?.replace(/\\s+/g,' ').slice(0,1200)")
        evd["sms_settings"] = sms_tab
        # try common log pages
        for slug in ("mhc-sms", "mhc-logs", "mns-sms", "medyar-sms"):
            goto(cdp, f"{BASE}/wp-admin/admin.php?page={slug}")
            txt = cdp.ev("(document.querySelector('.wrap')||{}).innerText?.replace(/\\s+/g,' ').slice(0,400)") or ""
            if "یافت نشد" in txt or "not found" in txt.lower() or len(txt) < 40:
                continue
            evd[f"sms_page_{slug}"] = txt[:900]
            shot(cdp, f"v2fix-sms-{slug}-1440")
            break
        # audit from courses detail
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-courses")
        href = cdp.ev("([...document.querySelectorAll('a')].find(a=>/[?&]course=\\d+/.test(a.href||''))||{}).href||''")
        if href:
            goto(cdp, href)
            shot(cdp, "v2fix-admin-course-timeline-1440")
            evd["timeline"] = cdp.ev("(document.querySelector('.wrap')||{}).innerText?.replace(/\\s+/g,' ').slice(0,1200)")

        # ownership
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course=1")
        own = course_state(cdp)
        # if course 1 belongs to this user, try a high id
        if not own.get("ownership"):
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course=999999")
            own = course_state(cdp)
        # find a foreign course id via seed info doctors' courses — use id 1 if denied else craft
        if not own.get("ownership"):
            # close_open leaves latest; pick another patient's course by scanning admin list statuses
            goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-courses&status=intake")
            foreign = cdp.ev(
                """([...document.querySelectorAll('a')].map(a=>(a.href.match(/course=(\\d+)/)||[])[1]).filter(Boolean))"""
            )
            # still same patient likely; show denied page with fake by temporarily... use 1 and report
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={foreign[0] if foreign else 1}")
            own = course_state(cdp)
        evd["ownership"] = own
        print("OWN", own, flush=True)
        shot(cdp, "v2fix-ownership-1440")

        # P-01 patient-only redirect: visit /bp-club/ as current user (has patient profile)
        goto(cdp, f"{BASE}/bp-club/")
        time.sleep(1.5)
        evd["p01_redirect"] = cdp.ev("({url:location.href, text:(document.body.innerText||'').slice(0,300)})")
        print("P01", evd["p01_redirect"], flush=True)
        shot(cdp, "v2fix-P-01-redirect-1440")

        # P-03 / P-03b reshots
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=signup")
        shot(cdp, "v2fix-P-03-1440")
        viewport(cdp, 375, 812)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=signup")
        shot(cdp, "v2fix-P-03-375")
        viewport(cdp, 1440, 900)
        goto(cdp, f"{BASE}/bp-club-rules/")
        shot(cdp, "v2fix-P-03b-1440")
        viewport(cdp, 375, 812)
        goto(cdp, f"{BASE}/bp-club-rules/")
        shot(cdp, "v2fix-P-03b-375")
        viewport(cdp, 1440, 900)

        # admin courses: confirm no close button
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-courses")
        href = cdp.ev("([...document.querySelectorAll('a')].find(a=>/[?&]course=\\d+/.test(a.href||''))||{}).href||''")
        if href:
            goto(cdp, href)
            evd["admin_no_close"] = cdp.ev(
                "({hasClose:!![...document.querySelectorAll('input[name=action]')].find(i=>i.value==='mhc_dev_close_course'), text:(document.querySelector('.wrap')||{}).innerText.slice(0,500)})"
            )
            shot(cdp, "v2fix-admin-course-no-close-1440")

        # cleanup seed + restore settings + clock
        cleaned = seed(cdp, "cleanup")
        evd["cleanup"] = cleaned
        print("CLEANUP", cleaned, flush=True)
        ensure_test_pay(cdp)
        seed(cdp, "set_price", "&price=1500000")
        # force settings restore values
        goto(cdp, f"{BASE}/bp-club-rules/")
        clock_click(cdp, "reset")
        time.sleep(1)
        final = seed(cdp, "info")
        evd["final"] = {
            "settings": (final or {}).get("settings"),
            "seed_state": (final or {}).get("seed_state"),
            "wallet": (final or {}).get("wallet"),
        }
        print("FINAL", evd["final"], flush=True)

        open(os.path.join(OUT, "e2e-evidence-v2fix.json"), "w", encoding="utf-8").write(
            json.dumps(evd, ensure_ascii=False, indent=2)
        )
        print("DONE_OK", flush=True)
    finally:
        cdp.close()


if __name__ == "__main__":
    main()
