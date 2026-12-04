# -*- coding: utf-8 -*-
"""Phase-10 v2: fix UIDs, finish scenarios A/B/C + security + missing shots."""
from __future__ import annotations

import base64
import json
import os
import time
import urllib.request
from websocket import create_connection

OUT = r"c:\Projects\medyar-develop\docs\bp-club\cursor\reports\PHASE-10"
BASE = "https://develop.medyarco.com"
os.makedirs(OUT, exist_ok=True)

pages = json.loads(urllib.request.urlopen("http://127.0.0.1:9533/json/list").read())
page = [t for t in pages if t.get("type") == "page" and "develop.medyarco.com" in t.get("url", "")][-1]
ws = create_connection(page["webSocketDebuggerUrl"], timeout=240)
n = 0
LOG = {"checks": {}, "scenarios": {}, "sms": [], "sec": [], "shots": []}


def call(m, p=None):
    global n
    n += 1
    ws.send(json.dumps({"id": n, "method": m, "params": p or {}}))
    while True:
        d = json.loads(ws.recv())
        if d.get("id") == n:
            if "error" in d:
                raise RuntimeError(d["error"])
            return d.get("result") or {}


def ev(e, await_promise=False):
    r = call(
        "Runtime.evaluate",
        {"expression": e, "returnByValue": True, "awaitPromise": await_promise},
    )
    if r.get("exceptionDetails"):
        return {"_ex": str(r["exceptionDetails"])[:700]}
    return (r.get("result") or {}).get("value")


def nav(url, wait=2.0):
    call("Page.navigate", {"url": url})
    for _ in range(45):
        time.sleep(0.25)
        if ev("document.readyState") in ("interactive", "complete"):
            break
    time.sleep(wait)


def note(k, v):
    LOG["checks"][k] = v
    print(k, json.dumps(v, ensure_ascii=False)[:1000] if not isinstance(v, str) else str(v)[:1000], flush=True)


def shot(name, w=1440, h=1000, full=True):
    call(
        "Emulation.setDeviceMetricsOverride",
        {"width": w, "height": h, "deviceScaleFactor": 1, "mobile": w <= 500},
    )
    time.sleep(0.35)
    params = {"format": "png", "fromSurface": True}
    if full:
        params["captureBeyondViewport"] = True
    data = base64.b64decode(call("Page.captureScreenshot", params)["data"])
    path = os.path.join(OUT, name if name.endswith(".png") else name + ".png")
    open(path, "wb").write(data)
    LOG["shots"].append(os.path.basename(path))
    print("SHOT", os.path.basename(path), len(data), flush=True)
    return path


def switch_back():
    # try several places
    for url in (
        f"{BASE}/wp-admin/",
        f"{BASE}/",
        f"{BASE}/my-account/",
        f"{BASE}/bp-club/",
    ):
        nav(url, 1.2)
        href = ev(
            """(document.querySelector('a[href*="switch_back"], #wp-admin-bar-switch_back a, a.user-switching-switch-back')||{}).href||''"""
        )
        if href:
            nav(href, 2.0)
            who = ev("(document.querySelector('#wpadminbar .display-name, #wp-admin-bar-my-account .ab-item')||{}).innerText||''")
            return {"ok": True, "who": who, "via": url}
    return {"ok": False}


def switch_to(uid: int):
    switch_back()
    nav(f"{BASE}/wp-admin/user-edit.php?user_id={uid}", 2.0)
    href = ev(
        """(() => {
      const a=document.querySelector('a[href*="action=switch_to_user"], a[href*="switch_to_user"], .user-switching-wrap a, #user_switching_switch_to a');
      if(a) return a.href;
      // row actions sometimes in admin bar after?
      const all=[...document.querySelectorAll('a')].find(x=>/switch_to_user|تعویض به این کاربر|Switch&nbsp;To|رفتن به حساب/.test((x.href||'')+(x.textContent||'')));
      return all?all.href:'';
    })()"""
    )
    note(f"switch_href_{uid}", href)
    if not href:
        # users list row action
        nav(f"{BASE}/wp-admin/users.php?s=ID%3A{uid}", 2)
        href = ev(
            f"""(() => {{
  const row=document.querySelector('tr#user-{uid}') || [...document.querySelectorAll('tr')].find(tr=>tr.id==='user-{uid}'|| (tr.querySelector('.check-column input')||{{}}).value==='{uid}');
  const a=row && [...row.querySelectorAll('a')].find(x=>/switch_to_user/.test(x.href||''));
  return a?a.href:'';
}})()"""
        )
        note(f"switch_href_list_{uid}", href)
    if not href:
        return {"ok": False, "uid": uid}
    nav(href, 2.2)
    return {
        "ok": True,
        "uid": uid,
        "who": ev("(document.querySelector('#wpadminbar .display-name, #wp-admin-bar-my-account .ab-item')||{}).innerText||''"),
        "url": ev("location.href"),
    }


def clock_do(val, times=1, url=None):
    if url:
        nav(url, 1.3)
    return ev(
        f"""(async () => {{
  const form=document.querySelector('details.mns-clock form');
  if(!form) return {{ok:false, reason:'no clock'}};
  form.closest('details').open=true;
  for (let i=0;i<{times};i++){{
    const fd=new FormData(form);
    fd.set('do','{val}');
    await fetch(form.action,{{method:'POST',body:fd,credentials:'same-origin',redirect:'manual'}});
  }}
  return {{ok:true, do:'{val}', times:{times}}};
}})()""",
        True,
    )


def tick_now():
    switch_back()
    nav(f"{BASE}/wp-admin/admin.php?page=mhc-settings", 2)
    return ev(
        """(async () => {
  const a=[...document.querySelectorAll('a')].find(x=>/mhc_tick_now/.test(x.href||''));
  if(!a) return {ok:false, text:(document.querySelector('.wrap')||{}).innerText?.slice(0,400)};
  const r=await fetch(a.href,{credentials:'same-origin',redirect:'follow'});
  return {ok:true,status:r.status,url:r.url};
})()""",
        True,
    )


def rest(method, path, body=None):
    payload = "null" if body is None else json.dumps(body)
    return ev(
        f"""(async () => {{
  const nonce=(window.mhcClub&&mhcClub.restNonce) || (window.wpApiSettings&&wpApiSettings.nonce) || '';
  const opts={{method:{json.dumps(method)}, credentials:'same-origin', headers:{{'X-WP-Nonce':nonce,'Content-Type':'application/json'}}}};
  if({json.dumps(method)}!=='GET' && {payload}!==null) opts.body=JSON.stringify({payload});
  try {{
    const r=await fetch('/wp-json/mhc/v1/' + {json.dumps(path.lstrip('/'))}, opts);
    const t=await r.text();
    let j=null; try{{j=JSON.parse(t)}}catch(e){{}}
    return {{status:r.status, body:j||t.slice(0,350), nonce:!!nonce}};
  }} catch(e) {{ return {{status:0, err:String(e)}}; }}
}})()""",
        True,
    )


call("Runtime.enable")
call("Page.enable")

note("back0", switch_back())
nav(f"{BASE}/wp-admin/", 1.5)
note("admin", ev("({user:(document.querySelector('#wpadminbar .display-name')||{}).innerText||'', url:location.href})"))
clock_do("reset")

# Doctor user id from detail
nav(f"{BASE}/wp-admin/admin.php?page=mhc-doctors&doctor=1", 2)
DOC_UID = int(
    ev(
        """(() => {
  const t=document.body.innerText||'';
  const m=t.match(/user[_ ]?id\\s*[:=]?\\s*(\\d+)/i) || t.match(/کاربر[^\\d]{0,12}(\\d+)/);
  const a=[...document.querySelectorAll('a[href*=\"user-edit\"], a[href*=\"user_id=\"]')].map(x=>x.href);
  for (const h of a){ const mm=h.match(/user_id=(\\d+)/); if(mm) return +mm[1]; }
  return m?+m[1]:0;
})()"""
    )
    or 0
)
note("doc_detail", {"uid": DOC_UID, "snip": ev("(document.querySelector('.wrap')||{}).innerText?.slice(0,500)")})

# Patient: search phone
nav(f"{BASE}/wp-admin/users.php?s=09336315689", 2)
uids = ev(
    """(() => {
  const rows=[...document.querySelectorAll('table.wp-list-table tbody tr')];
  return rows.map(tr=>{
    const id=(tr.id||'').replace('user-','');
    const name=(tr.querySelector('.username a, .column-username a')||{}).textContent||'';
    const email=(tr.querySelector('.column-email a, td.email a')||{}).textContent||'';
    const sw=[...tr.querySelectorAll('a')].find(a=>/switch_to_user/.test(a.href||''));
    return {id:+id||0, name:name.trim(), email, switch:sw?sw.href:''};
  });
})()"""
)
note("users_phone", uids)

PAT_UID = 79
DOC_UID = DOC_UID or 0
# Prefer named patient
if isinstance(uids, list):
    for u in uids:
        if "آزمایشی" in (u.get("name") or "") or "ali" in (u.get("name") or "").lower():
            PAT_UID = int(u.get("id") or PAT_UID)
        if "تست" in (u.get("name") or "") or "پزشک" in (u.get("name") or ""):
            if not DOC_UID:
                DOC_UID = int(u.get("id") or 0)

# Also try explicit ID pages
if not DOC_UID:
    for guess in range(1, 120):
        pass
    # from doctor panel while admin: open invite page won't help
    nav(f"{BASE}/wp-admin/admin.php?page=mhc-doctors&doctor=1", 1.5)
    DOC_UID = int(
        ev(
            """(+((document.body.innerHTML.match(/user-edit\\.php\\?user_id=(\\d+)/)||[])[1]||0))"""
        )
        or 0
    )

note("uids_final", {"patient": PAT_UID, "doctor": DOC_UID})

# Test switch patient
swp = switch_to(PAT_UID)
note("sw_patient", swp)
if not swp.get("ok"):
    # dump user-edit HTML snippet for switch
    switch_back()
    nav(f"{BASE}/wp-admin/user-edit.php?user_id={PAT_UID}", 2)
    note(
        "user_edit_snip",
        ev("({title:document.title, hasSwitch:/switch_to_user|تعویض|Switch/.test(document.body.innerHTML), links:[...document.querySelectorAll('a')].filter(a=>/switch|تعویض|رفتن/.test((a.href||'')+(a.textContent||''))).map(a=>({t:a.textContent.trim(),h:a.href})).slice(0,8)})"),
    )

# ---------- Security ----------
switch_back()
guest = ev(
    """(async () => {
  const r=await fetch('/wp-json/mhc/v1/courses/44/slots',{credentials:'omit'});
  return {status:r.status, t:(await r.text()).slice(0,180)};
})()""",
    True,
)
LOG["sec"].append({"guest": guest})
note("sec_guest", guest)

sw83 = switch_to(83)
note("sw83", sw83)
nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course=44", 2)
# load nonce from club page
cross = rest("GET", "courses/44/slots")
LOG["sec"].append({"other_patient_slots_44": cross})
note("sec_other", cross)
cross2 = rest("POST", "courses/44/intake", {"data": {}})
LOG["sec"].append({"other_patient_intake_44": cross2})
note("sec_other_intake", cross2)

# ---------- Scenario C ----------
LOG["scenarios"]["C"] = {}
swp = switch_to(PAT_UID)
note("c_sw", swp)
nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=courses", 2)
shot("C-v2-courses-1440")
# new course same doctor
created = rest("POST", "courses/new", {"same_doctor": True})
note("c_new", created)
cid_c = None
if isinstance(created, dict) and isinstance(created.get("body"), dict):
    b = created["body"]
    cid_c = b.get("id") or b.get("course_id") or (b.get("course") or {}).get("id")
if not cid_c:
    nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=courses", 2)
    cid_c = ev(
        """(() => {
  const a=[...document.querySelectorAll('a[href*=\"course=\"]')].find(x=>/پرداخت|منتظر/.test((x.closest('.bp-card,article,li,tr')||x).innerText||''))
    || [...document.querySelectorAll('a[href*=\"course=\"]')][0];
  const m=(a&&a.href||'').match(/course=(\\d+)/);
  return m?+m[1]:0;
})()"""
    )
LOG["scenarios"]["C"]["course_id"] = cid_c
note("c_cid", cid_c)
if cid_c:
    nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid_c}", 2)
    shot("C-v2-pending-1440")
    shot("C-v2-pending-375", 375, 812)
    note("c_reset", clock_do("reset"))
    note("c_plus7", clock_do("day", 7))
    note("c_tick", tick_now())
    swp = switch_to(PAT_UID)
    nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid_c}", 2)
    st = ev("({url:location.href, expired:/منقضی|expired/.test(document.body.innerText||''), text:(document.body.innerText||'').slice(0,450)})")
    note("c_result", st)
    shot("C-v2-expired-1440")
    shot("C-v2-expired-375", 375, 812)
    LOG["scenarios"]["C"]["result"] = st
    # new course same doctor after expire
    created2 = rest("POST", "courses/new", {"same_doctor": True})
    note("c_new_after", created2)
    LOG["scenarios"]["C"]["new_after"] = created2

# SMS log as admin
switch_back()
nav(f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=health", 2)
# try sms log tab names
for tab in ("sms", "health", "general"):
    nav(f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab={tab}", 1.5)
    snip = ev("(document.body.innerText||'').match(/patient_link_expired[\\s\\S]{0,220}|doctor_link_expired[\\s\\S]{0,220}|لاگ[\\s\\S]{0,400}/)")
    if snip:
        note(f"sms_{tab}", snip)
        LOG["sms"].append(snip)
        break
shot("settings-health-1440", 1280, 900)

# ---------- Scenario A: pay-test on a pending/intake course ----------
LOG["scenarios"]["A"] = {}
swp = switch_to(PAT_UID)
# ensure a pending course via new
created = rest("POST", "courses/new", {"same_doctor": True})
note("a_new", created)
cid_a = None
if isinstance(created, dict) and isinstance(created.get("body"), dict):
    b = created["body"]
    cid_a = b.get("id") or b.get("course_id") or (b.get("course") or {}).get("id")
if not cid_a:
    # use intake 44 if still open
    cid_a = 44
LOG["scenarios"]["A"]["course_id"] = cid_a
nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid_a}", 2)
shot("A-v2-before-pay-1440")
paid = rest("POST", f"courses/{cid_a}/pay-test", {})
note("a_pay_test", paid)
# also try wallet
if isinstance(paid, dict) and paid.get("status") not in (200, 201):
    paid_w = rest("POST", f"courses/{cid_a}/pay-wallet", {})
    note("a_pay_wallet", paid_w)
nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid_a}", 2)
shot("A-v2-after-pay-1440")
status_a = ev("({badge:(document.querySelector('.bp-badge')||{}).innerText||'', title:(document.querySelector('.bp-now__title, .mns-page-header__title-text')||{}).innerText||'', text:(document.body.innerText||'').slice(0,350)})")
note("a_status", status_a)

# Intake submit if on intake
intake = ev(
    """(async () => {
  if(!document.querySelector('[data-mhc-intake-submit]')) return {ok:false};
  document.querySelectorAll('input[type=number],input[data-mhc-f]').forEach(el=>{ if(!el.value) el.value = el.getAttribute('data-mhc-f')==='height'?'175': el.getAttribute('data-mhc-f')==='weight'?'80':'120'; });
  document.querySelectorAll('[data-mhc-chips] .bp-chip').forEach((c,i)=>{ if(i%4===0) c.click(); });
  const none=document.querySelector('[data-value=\"none\"]'); if(none) none.click();
  document.querySelector('[data-mhc-intake-submit]').click();
  await new Promise(r=>setTimeout(r,2800));
  return {ok:true, url:location.href, text:(document.body.innerText||'').slice(0,250)};
})()""",
    True,
)
note("a_intake", intake)
nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid_a}", 2)
shot("A-v2-intake-or-schedule-1440")
sched = ev(
    """(async () => {
  const sub=document.querySelector('[data-mhc-schedule-submit]');
  if(!sub) return {ok:false};
  const hour=document.querySelector('select[data-mhc-start-hour], select[name=start_hour], [data-mhc-f=start_hour]');
  if(hour && hour.options){ const o=[...hour.options].find(x=>/08/.test(x.value+x.textContent)); if(o) hour.value=o.value; }
  const day=[...document.querySelectorAll('.bp-chip,[data-mhc-day] button')].find(x=>/فردا|امروز/.test(x.textContent||''));
  if(day) day.click();
  sub.click(); await new Promise(r=>setTimeout(r,2500));
  return {ok:true, url:location.href};
})()""",
    True,
)
note("a_sched", sched)

# Monitor with clock: attempt several records
records = 0
for i in range(12):
    nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid_a}", 1.3)
    st = ev("({record:!!document.querySelector('[data-mhc-record-card]'), review:/پایش تمام|برای پزشک|آماده بررسی/.test(document.body.innerText||''), mon:/پایش|monitoring/.test(document.body.innerText||'')})")
    note(f"a_st_{i}", st)
    if st and st.get("review"):
        break
    if st and st.get("record"):
        rec = ev(
            """(async () => {
  const card=document.querySelector('[data-mhc-record-card]');
  const set=(k,v)=>{const el=card.querySelector('[data-mhc-f=\"'+k+'\"]'); if(el) el.value=v;};
  set('r_sys','142'); set('r_dia','91'); set('l_sys','139'); set('l_dia','88'); set('pulse','76');
  const st=card.querySelector('[data-mhc-chips=\"states\"] .bp-chip'); if(st) st.click();
  const sy=card.querySelector('[data-value=\"none\"]')||card.querySelector('[data-mhc-chips=\"symptoms\"] .bp-chip'); if(sy) sy.click();
  card.querySelector('[data-mhc-record-submit]').click();
  await new Promise(r=>setTimeout(r,2000));
  return {err:(document.querySelector('[data-mhc-record-err]:not([hidden])')||{}).innerText||''};
})()""",
            True,
        )
        note(f"a_rec_{i}", rec)
        records += 1
        if records >= 7:
            clock_do("hour", 2, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid_a}")
            tick_now()
            switch_to(PAT_UID)
            continue
    else:
        # advance toward first window
        if i == 0:
            clock_do("reset")
            clock_do("day", 1, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid_a}")
            clock_do("hour_back", 7)
        else:
            clock_do("hour", 4, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid_a}")
        tick_now()
        switch_to(PAT_UID)

LOG["scenarios"]["A"]["records"] = records
nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid_a}", 2)
shot("A-v2-monitor-1440")
shot("A-v2-monitor-375", 375, 812)

# Doctor decision / rx if DOC_UID
if DOC_UID:
    swd = switch_to(DOC_UID)
    note("a_sw_doc", swd)
    nav(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=course&course={cid_a}", 2)
    shot("A-v2-D05-1440")
    nav(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=rx&course={cid_a}", 2)
    shot("A-v2-D06-1440")
    rx = ev(
        """(async () => {
  if(!document.querySelector('[data-mhc-rx-submit]')) return {ok:false, text:(document.body.innerText||'').slice(0,220)};
  const name=document.querySelector('[data-mhc-rx-drug] input[type=text]');
  if(name&&!name.value) name.value='Losartan 50';
  const tr=document.querySelector('[data-mhc-rx-tracking]'); if(tr) tr.value='MDY-1405-100101';
  document.querySelectorAll('[data-mhc-rx-drug] select').forEach(s=>{ if(!s.value && s.options.length>1) s.selectedIndex=1; });
  document.querySelector('[data-mhc-rx-submit]').click();
  await new Promise(r=>setTimeout(r,700));
  const yes=document.querySelector('[data-mhc-rx-confirm-yes]');
  if(yes){ yes.click(); await new Promise(r=>setTimeout(r,2500)); }
  return {ok:true, url:location.href, text:(document.body.innerText||'').slice(0,220)};
})()""",
        True,
    )
    note("a_rx", rx)
    # phase2 patient
    switch_to(PAT_UID)
    nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid_a}", 2)
    shot("A-v2-P08-1440")
    ev(
        """(async () => {
  const b=document.querySelector('[data-mhc-start-phase2], [data-mhc-phase2]');
  if(b){ b.click(); await new Promise(r=>setTimeout(r,2000)); }
  return true;
})()""",
        True,
    )
    # skip full phase2 monitor — advance review_after if possible via doctor seen on existing review_after courses
    switch_to(DOC_UID)
    nav(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=course&course={cid_a}", 2)
    seen = ev(
        """(async () => {
  const b=[...document.querySelectorAll('button,[data-mhc-seen]')].find(x=>/دیدم/.test(x.textContent||'')||x.hasAttribute('data-mhc-seen'));
  if(!b) return {ok:false};
  b.click(); await new Promise(r=>setTimeout(r,2000));
  return {ok:true};
})()""",
        True,
    )
    note("a_seen", seen)

switch_back()
nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses&course={cid_a}", 2)
shot("A-v2-admin-1440", 1280, 900)
closed = ev(
    """(async () => {
  const form=[...document.querySelectorAll('form')].find(f=>/mhc_close_course/.test((f.querySelector('input[name=action]')||{}).value||''));
  if(!form) return {ok:false, text:(document.querySelector('.wrap')||{}).innerText?.slice(0,400)};
  const res=form.querySelector('select[name=result]');
  if(res){ const o=[...res.options].find(x=>/improved|بهبود/.test(x.value+x.textContent)); if(o) res.value=o.value; else if(res.options.length>1) res.selectedIndex=1; }
  const r=await fetch(form.action,{method:'POST',body:new FormData(form),credentials:'same-origin',redirect:'follow'});
  return {ok:true,status:r.status,url:r.url};
})()""",
    True,
)
note("a_close", closed)
switch_to(PAT_UID)
nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid_a}", 2)
shot("A-v2-closed-1440")
rate = ev(
    """(async () => {
  const stars=[...document.querySelectorAll('[data-mhc-star], [data-mhc-rate] button, .bp-stars button')];
  if(stars.length) stars[stars.length-1].click();
  const sub=document.querySelector('[data-mhc-rate-submit]');
  if(sub){ sub.click(); await new Promise(r=>setTimeout(r,2000)); }
  return {ok:!!sub||stars.length>0, text:(document.body.innerText||'').slice(0,250)};
})()""",
    True,
)
note("a_rate", rate)
if DOC_UID:
    switch_to(DOC_UID)
    nav(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=finance", 2)
    shot("A-v2-finance-1440")
    LOG["scenarios"]["A"]["finance_snip"] = ev("(document.body.innerText||'').slice(0,400)")

# ---------- Scenario B: in_person decision ----------
LOG["scenarios"]["B"] = {}
switch_back()
nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses", 2)
cid_b = ev(
    """(() => {
  const rows=[...document.querySelectorAll('table.widefat tbody tr')];
  for (const tr of rows){
    if(!/آماده بررسی|review/.test(tr.innerText||'')) continue;
    const a=tr.querySelector('a[href*=\"course=\"]');
    const m=(a&&a.href||'').match(/course=(\\d+)/);
    if(m) return +m[1];
  }
  return 0;
})()"""
)
note("b_cid", cid_b)
LOG["scenarios"]["B"]["course_id"] = cid_b
if cid_b and DOC_UID:
    switch_to(DOC_UID)
    nav(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=course&course={cid_b}", 2)
    # first try repeat on one, in_person preferred for scenario B end
    dec = ev(
        """(async () => {
  const chip=[...document.querySelectorAll('[data-mhc-decision-chips] label, [data-mhc-decision-chips] .bp-chip, label')].find(x=>/حضوری|in_person|مراجعه/.test(x.textContent||''));
  if(chip) chip.click();
  const msg=document.querySelector('[data-mhc-decision-msg]'); if(msg) msg.value='نیاز به مراجعه حضوری دارید.';
  const sub=document.querySelector('[data-mhc-decision-submit]');
  if(!sub) return {ok:false, text:(document.body.innerText||'').slice(0,300)};
  sub.click(); await new Promise(r=>setTimeout(r,2200));
  return {ok:true, url:location.href, text:(document.body.innerText||'').slice(0,300)};
})()""",
        True,
    )
    note("b_in_person", dec)
    shot("B-v2-in-person-1440")
    switch_back()
    nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses&course={cid_b}", 2)
    closed_b = ev(
        """(async () => {
  const form=[...document.querySelectorAll('form')].find(f=>/mhc_close_course/.test((f.querySelector('input[name=action]')||{}).value||''));
  if(!form) return {ok:false, text:(document.querySelector('.wrap')||{}).innerText?.slice(0,350)};
  const res=form.querySelector('select[name=result]');
  if(res){ const o=[...res.options].find(x=>/in_person|حضوری/.test(x.value+x.textContent)); if(o) res.value=o.value; else if(res.options.length>1) res.selectedIndex=1; }
  const r=await fetch(form.action,{method:'POST',body:new FormData(form),credentials:'same-origin',redirect:'follow'});
  return {ok:true,status:r.status,url:r.url};
})()""",
        True,
    )
    note("b_close", closed_b)
    shot("B-v2-admin-close-1440", 1280, 900)

# Demo create button smoke
switch_back()
nav(f"{BASE}/wp-admin/admin.php?page=mhc-demo", 1.8)
shot("demo-page-1440", 1280, 900)
# click create
created_demo = ev(
    """(async () => {
  const a=[...document.querySelectorAll('a.button-primary')].find(x=>/ساخت/.test(x.textContent||''));
  if(!a) return {ok:false};
  const r=await fetch(a.href,{credentials:'same-origin',redirect:'follow'});
  return {ok:true,status:r.status,url:r.url};
})()""",
    True,
)
note("demo_create", created_demo)
nav(f"{BASE}/wp-admin/admin.php?page=mhc-demo", 1.5)
shot("demo-after-create-1440", 1280, 900)
# delete to keep DB clean
deleted_demo = ev(
    """(async () => {
  const a=[...document.querySelectorAll('a.button')].find(x=>/حذف داده‌های نمایشی/.test(x.textContent||''));
  if(!a) return {ok:false};
  const r=await fetch(a.href,{credentials:'same-origin',redirect:'follow'});
  return {ok:true,status:r.status,url:r.url};
})()""",
    True,
)
note("demo_delete", deleted_demo)

# Keyboard a11y D-05/D-06 if doctor
if DOC_UID:
    switch_to(DOC_UID)
    nav(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=course&course={cid_a or cid_b or 44}", 1.5)
    note(
        "a11y_d05",
        ev("({focusables:[...document.querySelectorAll('a,button,input,select,textarea,[tabindex]')].filter(el=>el.offsetParent!==null).length, ariaLive:!!document.querySelector('[aria-live]'), decision:!!document.querySelector('[data-mhc-decision-card],[data-mhc-decision-submit]')})"),
    )
    nav(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=rx&course={cid_a or 44}", 1.5)
    note(
        "a11y_d06",
        ev("({focusables:[...document.querySelectorAll('a,button,input,select,textarea,[tabindex]')].filter(el=>el.offsetParent!==null).length, ariaLive:!!document.querySelector('[aria-live]')})"),
    )

switch_back()
clock_do("reset")
nav(f"{BASE}/wp-admin/", 1)
note("final_admin", ev("({user:(document.querySelector('#wpadminbar .display-name')||{}).innerText||''})"))

open(os.path.join(OUT, "_e2e_v2.json"), "w", encoding="utf-8").write(json.dumps(LOG, ensure_ascii=False, indent=2))
print("DONE_V2", len(LOG["shots"]), flush=True)
ws.close()
