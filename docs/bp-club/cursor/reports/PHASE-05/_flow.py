# Phase 05 full flow: reopen → pay-test → assign → intake → schedule → monitor/validate → clock sim.
import base64, json, os, sys, time, urllib.request
from websocket import create_connection

sys.stdout.reconfigure(encoding="utf-8", line_buffering=True)
OUT = os.path.dirname(__file__)
PORT = 9533
BASE = "https://develop.medyarco.com"
EVD = {}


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


def goto(cdp, url, wait=1.6):
    cdp.call("Page.enable")
    cdp.call("Network.enable")
    cdp.call("Page.navigate", {"url": url})
    end = time.time() + 45
    while time.time() < end:
        if cdp.ev("document.readyState") in ("interactive", "complete"):
            break
        time.sleep(0.25)
    time.sleep(wait)


def shot(cdp, name):
    time.sleep(0.25)
    data = base64.b64decode(
        cdp.call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"]
    )
    open(os.path.join(OUT, f"{name}.png"), "wb").write(data)
    print("SHOT", name, len(data), flush=True)


def note(k, v):
    EVD[k] = v
    print(k, json.dumps(v, ensure_ascii=False)[:900] if not isinstance(v, str) else v, flush=True)


def course_state(cdp):
    return cdp.ev(
        """({
  url:location.href,
  title:(document.querySelector('.arp-refs__title-text,.mns-page-header__title-text')||{}).innerText||'',
  badge:(document.querySelector('.bp-badge')||{}).innerText||'',
  trackNow:(document.querySelector('.bp-track__step.is-now .bp-track__label')||{}).innerText||'',
  intake:!!document.querySelector('[data-mhc-intake]'),
  schedule:!!document.querySelector('[data-mhc-schedule]'),
  monitor:!!document.querySelector('[data-mhc-monitor]'),
  record:!!document.querySelector('[data-mhc-record-card]'),
  pay:!!document.querySelector('[data-mhc-course-pay]'),
  testPay:!!document.querySelector('[data-mhc-pay-test]'),
  waitTitle:(document.querySelector('.bp-now__title')||{}).innerText||'',
  cid:(document.querySelector('[data-mhc-course-id],[data-mhc-course-pay],[data-mhc-intake],[data-mhc-schedule],[data-mhc-monitor]')||{}).getAttribute?.('data-mhc-course-id')
    || (location.href.match(/course=(\\d+)/)||[])[1] || '',
  fatal:/critical error/i.test(document.body.innerText||''),
  text:(document.body.innerText||'').slice(0,450)
})"""
    )


def reopen(cdp):
    goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=signup")
    return cdp.ev(
        """(async () => {
  const form=document.querySelector('form[data-mhc-patient-form]');
  if(!form){
    return {ok:false, redirected:true, url:location.href, text:(document.body.innerText||'').slice(0,300)};
  }
  const prov=form.querySelector('select[name=province]');
  if (prov){ const o=[...prov.options].find(x=>/THR|تهران/i.test(x.value+x.textContent)); if(o){prov.value=o.value; prov.dispatchEvent(new Event('change',{bubbles:true}));} }
  await new Promise(r=>setTimeout(r,1100));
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


def ensure_test_pay(cdp):
    goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=general")
    return cdp.ev(
        """(async () => {
  const form=[...document.querySelectorAll('form')].find(f=>(f.querySelector('input[name=action]')||{}).value==='mhc_settings_save');
  if(!form) return {ok:false};
  const pay=form.querySelector('input[name=mhc_payment_test_mode]'); if(pay) pay.checked=true;
  await fetch(form.getAttribute('action'),{method:'POST',body:new FormData(form),credentials:'same-origin',redirect:'follow'});
  return {ok:true};
})()""",
        True,
    )


def do_test_pay(cdp):
    if cdp.ev("!!document.querySelector('[data-mhc-pay-test]')"):
        cdp.ev("document.querySelector('[data-mhc-pay-test]').click()")
        time.sleep(2.8)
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


def assign_doctor(cdp, cid):
    goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-assign")
    return cdp.ev(
        f"""(async () => {{
  const wrap=document.querySelector('.wrap')||document.body;
  // Prefer form tied to course {cid}
  let form=[...document.querySelectorAll('form')].find(f=>{{
    const html=f.innerHTML||'';
    return html.includes('{cid}') || (f.querySelector('[name=course_id]')||{{}}).value==='{cid}';
  }});
  if(!form) form=[...document.querySelectorAll('form')].find(f=>(f.querySelector('select[name=doctor_id],select[name=\"doctor\"]')||f.querySelector('button,input[type=submit]')));
  if(!form) return {{ok:false, err:'no form', text:(wrap.innerText||'').slice(0,600)}};
  const sel=form.querySelector('select[name=doctor_id],select[name=doctor],select');
  if(sel){{
    const opt=[...sel.options].find(o=>o.value && o.value!=='0' && o.value!=='');
    if(opt) sel.value=opt.value;
  }}
  const cidEl=form.querySelector('[name=course_id]'); if(cidEl) cidEl.value='{cid}';
  const r=await fetch(form.getAttribute('action')||location.href,{{method:'POST',body:new FormData(form),credentials:'same-origin',redirect:'follow'}});
  return {{ok:true,status:r.status,url:r.url,doctor:sel?sel.value:null}};
}})()""",
        True,
    )


def submit_intake(cdp):
    return cdp.ev(
        """(async () => {
  const form=document.querySelector('[data-mhc-intake]'); if(!form) return {ok:false,err:'no intake'};
  const set=(sel,v)=>{ const el=form.querySelector(sel); if(el){ el.value=v; el.dispatchEvent(new Event('input',{bubbles:true})); }};
  set('[data-mhc-height]','175'); set('[data-mhc-weight]','86');
  const yes=form.querySelector('input[name=hx_diagnosed][value="1"]'); if(yes) yes.checked=true;
  const since=form.querySelector('[name=hx_since]'); if(since) since.value='3-5';
  const onMed=form.querySelector('input[name=hx_on_meds][value="1"]'); if(onMed) onMed.checked=true;
  const hosp=form.querySelector('input[name=hx_hospitalized][value="0"]'); if(hosp) hosp.checked=true;
  const chip=(wrap,val)=>{ const b=[...wrap.querySelectorAll('.bp-chip')].find(x=>x.getAttribute('data-value')===val); if(b) b.click(); };
  const cond=form.querySelector('[data-mhc-chips="conditions"]'); if(cond){ chip(cond,'diabetes'); chip(cond,'lipid'); }
  const sym=form.querySelector('[data-mhc-chips="symptoms"]'); if(sym){ chip(sym,'headache'); }
  const names=form.querySelectorAll('[name="med_name[]"]');
  if(names[0]){ names[0].value='لوزارتان'; form.querySelectorAll('[name="med_dose[]"]')[0].value='50'; form.querySelectorAll('[name="med_freq[]"]')[0].value='روزی ۱ بار'; form.querySelectorAll('[name="med_when[]"]')[0].value='صبح'; }
  const btn=form.querySelector('[data-mhc-intake-submit]');
  if(btn){ btn.click(); await new Promise(r=>setTimeout(r,2500)); return {ok:true,via:'btn',url:location.href,badge:(document.querySelector('.bp-badge')||{}).innerText||'',schedule:!!document.querySelector('[data-mhc-schedule]')}; }
  return {ok:false,err:'no submit'};
})()""",
        True,
    )


def submit_schedule(cdp):
    return cdp.ev(
        """(async () => {
  const root=document.querySelector('[data-mhc-schedule]'); if(!root) return {ok:false,err:'no schedule'};
  // Prefer tomorrow if available
  const days=[...root.querySelectorAll('[data-mhc-day-chips] .bp-chip')].filter(b=>!b.disabled);
  if(days.length>1) days[1].click(); else if(days[0]) days[0].click();
  const hours=[...root.querySelectorAll('[data-mhc-hour-chips] .bp-chip')];
  const eight=hours.find(h=>(h.getAttribute('data-hour')||'')==='08:00') || hours[0];
  if(eight) eight.click();
  await new Promise(r=>setTimeout(r,900));
  const btn=root.querySelector('[data-mhc-schedule-submit]');
  if(!btn) return {ok:false,err:'no btn'};
  btn.click();
  await new Promise(r=>setTimeout(r,2800));
  return {ok:true,url:location.href,monitor:!!document.querySelector('[data-mhc-monitor]'),badge:(document.querySelector('.bp-badge')||{}).innerText||'',preview:(document.querySelector('[data-mhc-schedule-preview]')||{}).innerText?.slice(0,200)};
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


def record_open(cdp, vals=None):
    vals = vals or {"r_sys": "148", "r_dia": "94", "l_sys": "144", "l_dia": "92", "pulse": "78"}
    payload = json.dumps(vals)
    return cdp.ev(
        f"""(async () => {{
  const card=document.querySelector('[data-mhc-record-card]'); if(!card) return {{ok:false,err:'no card', next:(document.querySelector('.bp-now__title')||{{}}).innerText||''}};
  const vals={payload};
  Object.keys(vals).forEach(k=>{{ const el=card.querySelector('[data-mhc-f="'+k+'"]'); if(el) el.value=vals[k]; }});
  const st=card.querySelector('[data-mhc-chips="states"] .bp-chip'); if(st && !st.classList.contains('is-on')) st.click();
  const sy=card.querySelector('[data-mhc-chips="symptoms"] .bp-chip[data-value="none"]'); if(sy && !sy.classList.contains('is-on')) sy.click();
  const btn=card.querySelector('[data-mhc-record-submit]');
  btn.click();
  await new Promise(r=>setTimeout(r,2500));
  return {{ok:true,url:location.href,err:(document.querySelector('[data-mhc-record-err]:not([hidden])')||{{}}).innerText||'', fieldErr:[...document.querySelectorAll('.mns-na__err')].map(e=>e.innerText).filter(Boolean), recorded:!(document.querySelector('[data-mhc-record-card]')) || /ثبت شد/.test(document.body.innerText||'')}};
}})()""",
        True,
    )


def validate_fields(cdp):
    return cdp.ev(
        """(async () => {
  const card=document.querySelector('[data-mhc-record-card]'); if(!card) return {ok:false,err:'no open slot'};
  const set=(k,v)=>{ const el=card.querySelector('[data-mhc-f="'+k+'"]'); if(el) el.value=v; };
  // sys <= dia
  set('r_sys','80'); set('r_dia','90'); set('l_sys','120'); set('l_dia','80'); set('pulse','70');
  const st=card.querySelector('[data-mhc-chips="states"] .bp-chip'); if(st && !st.classList.contains('is-on')) st.click();
  const sy=card.querySelector('[data-mhc-chips="symptoms"] .bp-chip[data-value="none"]'); if(sy && !sy.classList.contains('is-on')) sy.click();
  card.querySelector('[data-mhc-record-submit]').click();
  await new Promise(r=>setTimeout(r,1800));
  return {
    ok:true,
    err:(document.querySelector('[data-mhc-record-err]:not([hidden])')||{}).innerText||'',
    fields:[...document.querySelectorAll('[data-mhc-err]')].map(e=>({k:e.getAttribute('data-mhc-err'),t:e.innerText})).filter(x=>x.t)
  };
})()""",
        True,
    )


def main():
    cdp = CDP(pick()["webSocketDebuggerUrl"])
    try:
        cdp.call("Runtime.enable")
        viewport(cdp, 1440, 900)

        note("settings_pay", ensure_test_pay(cdp))
        # clear ref cookie for no-doctor path then assign
        cdp.call("Network.enable")
        try:
            cdp.call("Network.deleteCookies", {"name": "mhc_ref", "url": BASE + "/"})
        except Exception:
            pass

        re = reopen(cdp)
        note("reopen", re)
        goto(cdp, (re or {}).get("url") or f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
        st = course_state(cdp)
        note("after_reopen", st)
        shot(cdp, "p05-pending-1440")

        if st.get("pay") or st.get("testPay"):
            note("pay", do_test_pay(cdp))
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course" + (f"&course={st.get('cid')}" if st.get("cid") else ""))
            st = course_state(cdp)
            note("after_pay", st)
            shot(cdp, "p05-after-pay-1440")

        cid = st.get("cid") or ""
        if "انتخاب پزشک" in (st.get("waitTitle") or "") or "awaiting" in (st.get("badge") or "") or "انتخاب پزشک" in (st.get("badge") or "") or "در حال انتخاب" in (st.get("text") or ""):
            note("assign", assign_doctor(cdp, cid))
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid}")
            st = course_state(cdp)
            note("after_assign", st)

        if st.get("intake"):
            shot(cdp, "p05-intake-1440")
            viewport(cdp, 375, 812)
            time.sleep(0.3)
            shot(cdp, "p05-intake-375")
            viewport(cdp, 1440, 900)
            note("intake", submit_intake(cdp))
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid}")
            st = course_state(cdp)
            note("after_intake", st)

        if st.get("schedule"):
            shot(cdp, "p06-schedule-1440")
            viewport(cdp, 375, 812)
            time.sleep(0.3)
            shot(cdp, "p06-schedule-375")
            viewport(cdp, 1440, 900)
            note("schedule", submit_schedule(cdp))
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid}")
            st = course_state(cdp)
            note("after_schedule", st)
            shot(cdp, "p07-monitor-waiting-1440")

        if st.get("monitor"):
            # Jump clock into first window: start tomorrow 08:00 → +1 day then to 08:05
            goto(cdp, f"{BASE}/bp-club-rules/")
            # reset clock first if shifted
            clock_click(cdp, "reset")
            time.sleep(0.4)
            # advance to tomorrow morning roughly: +1 day then hours
            clock_click(cdp, "day")
            time.sleep(0.5)
            for _ in range(8):
                clock_click(cdp, "hour")
                time.sleep(0.25)
            for _ in range(1):
                clock_click(cdp, "min5")
                time.sleep(0.2)
            note("clock", cdp.ev("({summary:(document.querySelector('details.mns-clock summary')||{}).innerText||'',shifted:!!document.querySelector('details.mns-clock.is-shifted')})"))
            note("tick1", tick_now(cdp))
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid}")
            st = course_state(cdp)
            note("monitor_open", st)
            shot(cdp, "p07-monitor-open-1440")
            viewport(cdp, 375, 812)
            time.sleep(0.3)
            shot(cdp, "p07-monitor-open-375")
            viewport(cdp, 1440, 900)

            if st.get("record"):
                note("validate", validate_fields(cdp))
                shot(cdp, "p07-validate-1440")
                note("record1", record_open(cdp))
                goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid}")
                st = course_state(cdp)
                note("after_record1", st)
                shot(cdp, "p07-after-record-1440")

            # Advance through remaining windows roughly (+4h each), record 5 more, miss 2
            recorded = 1 if EVD.get("record1", {}).get("ok") else 0
            miss_targets = {3, 7}  # 0-based indices to miss (4th and 8th)
            for i in range(1, 8):
                goto(cdp, f"{BASE}/bp-club-rules/")
                for _ in range(4):
                    clock_click(cdp, "hour")
                    time.sleep(0.2)
                for _ in range(1):
                    clock_click(cdp, "min5")
                    time.sleep(0.15)
                note(f"tick_{i}", tick_now(cdp))
                goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid}")
                st = course_state(cdp)
                if i in miss_targets:
                    # let window pass: +30 min
                    goto(cdp, f"{BASE}/bp-club-rules/")
                    for _ in range(6):
                        clock_click(cdp, "min5")
                        time.sleep(0.12)
                    note(f"miss_tick_{i}", tick_now(cdp))
                    continue
                if st.get("record"):
                    note(f"record_{i}", record_open(cdp, {"r_sys": str(140 + i), "r_dia": "90", "l_sys": str(138 + i), "l_dia": "88", "pulse": str(70 + i)}))
                    recorded += 1
                else:
                    note(f"no_card_{i}", st)

            # Close last window → review
            goto(cdp, f"{BASE}/bp-club-rules/")
            for _ in range(8):
                clock_click(cdp, "hour")
                time.sleep(0.15)
            note("tick_close", tick_now(cdp))
            goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid}")
            st = course_state(cdp)
            note("final", st)
            shot(cdp, "p05-review-1440")
            viewport(cdp, 375, 812)
            time.sleep(0.3)
            shot(cdp, "p05-review-375")

            # SMS log peek via admin settings if available
            goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=sms")
            note("sms_tab", cdp.ev("({text:(document.querySelector('.wrap')||{}).innerText?.slice(0,800)})"))

        open(os.path.join(OUT, "_flow_evidence.json"), "w", encoding="utf-8").write(
            json.dumps(EVD, ensure_ascii=False, indent=2)
        )
        print("DONE", flush=True)
    finally:
        try:
            goto(cdp, f"{BASE}/bp-club-rules/")
            clock_click(cdp, "reset")
        except Exception:
            pass
        cdp.close()


if __name__ == "__main__":
    main()
