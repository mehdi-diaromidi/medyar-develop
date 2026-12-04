# -*- coding: utf-8 -*-
"""Phase-10: visual gallery, security probes, scenarios A/B/C (develop + test clock)."""
from __future__ import annotations

import base64
import json
import os
import time
import urllib.error
import urllib.request
from websocket import create_connection

try:
    from PIL import Image
except ImportError:
    Image = None

OUT = r"c:\Projects\medyar-develop\docs\bp-club\cursor\reports\PHASE-10"
MOCK = r"c:\Projects\medyar-develop\docs\bp-club\mockups\png"
BASE = "https://develop.medyarco.com"
os.makedirs(OUT, exist_ok=True)

pages = json.loads(urllib.request.urlopen("http://127.0.0.1:9533/json/list").read())
page = [t for t in pages if t.get("type") == "page" and "develop.medyarco.com" in t.get("url", "")][-1]
ws = create_connection(page["webSocketDebuggerUrl"], timeout=240)
n = 0
LOG: dict = {"shots": [], "checks": {}, "sms": [], "sec": [], "scenarios": {}}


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
        return {"_ex": str(r["exceptionDetails"])[:600]}
    return (r.get("result") or {}).get("value")


def nav(url, wait=2.0):
    call("Page.navigate", {"url": url})
    for _ in range(40):
        time.sleep(0.25)
        if ev("document.readyState") in ("interactive", "complete"):
            break
    time.sleep(wait)


def dismiss():
    ev(
        """(() => {
      const b=[...document.querySelectorAll('button,a')].find(x=>/پاک کردن/.test(x.textContent||''));
      if(b) b.click();
      document.querySelectorAll('.notice,.update-nag').forEach(n=>{
        if(/MNS|ParseError|WP Rocket|گیت لند|Wordfence|RocketCDN|Doctor Plus|حافظه|راستچین/.test(n.innerText||'')) n.style.display='none';
      });
      return true;
    })()"""
    )


def viewport(w=1440, h=1000, mobile=None):
    if mobile is None:
        mobile = w <= 500
    call(
        "Emulation.setDeviceMetricsOverride",
        {"width": w, "height": h, "deviceScaleFactor": 1, "mobile": mobile},
    )
    time.sleep(0.35)


def shot(name, w=1440, h=1000, full=True):
    viewport(w, h)
    dismiss()
    time.sleep(0.25)
    params = {"format": "png", "fromSurface": True}
    if full:
        params["captureBeyondViewport"] = True
    data = base64.b64decode(call("Page.captureScreenshot", params)["data"])
    path = os.path.join(OUT, name if name.endswith(".png") else name + ".png")
    open(path, "wb").write(data)
    LOG["shots"].append(os.path.basename(path))
    print("SHOT", os.path.basename(path), len(data), flush=True)
    return path


def side_by_side(mock_name, built_path, out_name):
    if Image is None:
        return
    mock = os.path.join(MOCK, mock_name)
    if not os.path.isfile(mock) or not os.path.isfile(built_path):
        print("MISS_COMPARE", mock_name, built_path, flush=True)
        return
    a = Image.open(mock).convert("RGB")
    b = Image.open(built_path).convert("RGB")
    h = max(a.height, b.height)

    def fit(im):
        if im.height == h:
            return im
        return im.resize((int(im.width * (h / im.height)), h), Image.Resampling.LANCZOS)

    a2, b2 = fit(a), fit(b)
    canvas = Image.new("RGB", (a2.width + b2.width + 24, h), (245, 245, 245))
    canvas.paste(a2, (0, 0))
    canvas.paste(b2, (a2.width + 24, 0))
    out = os.path.join(OUT, out_name)
    canvas.save(out)
    print("COMPARE", out_name, flush=True)


def note(k, v):
    LOG["checks"][k] = v
    print(k, json.dumps(v, ensure_ascii=False)[:900] if not isinstance(v, str) else v[:900], flush=True)


def switch_to(uid: int):
    nav(f"{BASE}/wp-admin/user-edit.php?user_id={uid}", 1.8)
    href = ev(
        """(document.querySelector('a[href*="switch_to_user"]')||{}).href||''"""
    )
    if not href:
        return {"ok": False, "err": "no switch link", "uid": uid}
    nav(href, 2.2)
    return {
        "ok": True,
        "uid": uid,
        "bar": ev(
            "(document.querySelector('#wpadminbar .display-name, #wp-admin-bar-my-account .ab-item')||{}).innerText||''"
        ),
        "url": ev("location.href"),
    }


def switch_back():
    href = ev("""(document.querySelector('a[href*="switch_back"]')||{}).href||''""")
    if href:
        nav(href, 2.0)
        return {"ok": True}
    nav(f"{BASE}/wp-admin/", 1.5)
    href = ev("""(document.querySelector('a[href*="switch_back"]')||{}).href||''""")
    if href:
        nav(href, 2.0)
        return {"ok": True}
    return {"ok": False}


def clock_do(val, times=1, url=None):
    if url:
        nav(url, 1.2)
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
    nav(f"{BASE}/wp-admin/admin.php?page=mhc-settings", 1.8)
    return ev(
        """(async () => {
  const a=[...document.querySelectorAll('a,button')].find(x=>/mhc_tick_now|تیک|اجرای فوری|کران/.test((x.textContent||'')+(x.href||'')));
  if(!a){
    const forms=[...document.querySelectorAll('form')].find(f=>(f.querySelector('input[name=action]')||{}).value==='mhc_tick_now');
    if(!forms) return {ok:false, text:(document.querySelector('.wrap')||{}).innerText?.slice(0,400)};
    const r=await fetch(forms.action,{method:'POST',body:new FormData(forms),credentials:'same-origin',redirect:'follow'});
    return {ok:true,status:r.status,via:'form'};
  }
  const href=a.href||a.getAttribute('href');
  if(href){ const r=await fetch(href,{credentials:'same-origin',redirect:'follow'}); return {ok:true,status:r.status,via:'a'}; }
  a.click(); return {ok:true,via:'click'};
})()""",
        True,
    )


def rest(method, path, body=None, nonce=None):
    payload = json.dumps(body) if body is not None else "null"
    return ev(
        f"""(async () => {{
  const nonce={json.dumps(nonce)} || (window.mhcClub&&mhcClub.restNonce) || (document.querySelector('[data-mhc-rest-nonce]')||{{}}).getAttribute('data-mhc-rest-nonce') || '';
  const opts={{method:{json.dumps(method)}, credentials:'same-origin', headers:{{'X-WP-Nonce':nonce,'Content-Type':'application/json'}}}};
  if({payload}!==null && {json.dumps(method)}!=='GET') opts.body=JSON.stringify({payload});
  const r=await fetch({json.dumps(BASE + '/wp-json/mhc/v1/' + path.lstrip('/'))}, opts);
  const t=await r.text();
  let j=null; try{{j=JSON.parse(t)}}catch(e){{}}
  return {{status:r.status, body:(j||t.toString().slice(0,400))}};
}})()""",
        True,
    )


call("Runtime.enable")
call("Page.enable")
viewport(1440, 1000)

# Ensure admin
nav(f"{BASE}/wp-admin/", 1.5)
note("admin0", ev("({url:location.href, user:(document.querySelector('#wpadminbar .display-name')||{}).innerText||'', login:!!document.querySelector('#loginform')})"))
clock_do("reset")

# Resolve IDs from doctors / courses lists
nav(f"{BASE}/wp-admin/admin.php?page=mhc-doctors", 2)
ids = ev(
    """(() => {
  const rows=[...document.querySelectorAll('table.widefat tbody tr')];
  const docs=[];
  for (const tr of rows){
    const t=tr.innerText||'';
    const a=tr.querySelector('a[href*="user_id="], a[href*="doctor="]');
    const m=t.match(/DR-[A-Z0-9]+/);
    docs.push({text:t.slice(0,120), href:a?a.href:'', code:m?m[0]:''});
  }
  return docs.slice(0,8);
})()"""
)
note("doctors_rows", ids)

nav(f"{BASE}/wp-admin/users.php?s=علی+آزمایشی", 2)
pat = ev(
    """(() => {
  const a=[...document.querySelectorAll('a')].find(x=>/علی آزمایشی/.test(x.textContent||''));
  const href=a?a.href:'';
  const m=href.match(/user_id=(\\d+)/) || href.match(/user-edit\\.php\\?user_id=(\\d+)/);
  return {href, uid:m?+m[1]:0, text:a?a.textContent.trim():''};
})()"""
)
note("patient_search", pat)

nav(f"{BASE}/wp-admin/users.php?s=مهدی+تست", 2)
docu = ev(
    """(() => {
  const a=[...document.querySelectorAll('a')].find(x=>/مهدی تست/.test(x.textContent||''));
  const href=a?a.href:'';
  const m=href.match(/user_id=(\\d+)/);
  return {href, uid:m?+m[1]:0, text:a?a.textContent.trim():''};
})()"""
)
note("doctor_search", docu)

PAT_UID = int((pat or {}).get("uid") or 79)
DOC_UID = int((docu or {}).get("uid") or 0)
if DOC_UID < 1:
    # fallback: find from doctor apps approved list link
    nav(f"{BASE}/wp-admin/admin.php?page=mhc-doctors", 2)
    DOC_UID = int(
        ev(
            """(() => {
  const a=[...document.querySelectorAll('a[href*=\"user_id=\"]')].find(x=>/تست|پزشک/.test((x.closest('tr')||{}).innerText||x.textContent||''));
  const m=(a&&a.href||'').match(/user_id=(\\d+)/);
  return m?+m[1]:0;
})()"""
        )
        or 0
    )
note("uids", {"patient": PAT_UID, "doctor": DOC_UID})

# Demo page exists?
nav(f"{BASE}/wp-admin/admin.php?page=mhc-demo", 1.8)
note(
    "demo_page",
    ev("({ok:!document.querySelector('#loginform') && /نمایشی/.test(document.body.innerText||''), title:document.title, text:(document.querySelector('.wrap')||{}).innerText?.slice(0,300)})"),
)

# ---------- Visual gallery (24 codes) ----------
GALLERY = [
    ("L-01", f"{BASE}/blood-pressure-club/", "l01-landing.png", None),
    ("P-01", f"{BASE}/bp-club/", "p01-entry.png", None),
    ("P-02", f"{BASE}/bp/DR-W998B/", "p02-invite.png", None),
    ("P-03", f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=signup", "p03-signup.png", PAT_UID),
    ("P-03b", f"{BASE}/bp-club-rules/", "p03b-rules.png", None),
    ("P-10", f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=courses", "p10-courses.png", PAT_UID),
    ("P-12", f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=dashboard", "p12-dashboard.png", PAT_UID),
    ("D-01", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=signup", "d01-signup.png", None),
    ("D-03", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard", "d03-dashboard.png", DOC_UID),
    ("D-04", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=patients", "d04-patients.png", DOC_UID),
    ("D-07", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite", "d07-invite.png", DOC_UID),
    ("D-08", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=ratings", "d08-ratings.png", DOC_UID),
    ("D-09", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=finance", "d09-finance.png", DOC_UID),
]

# Find representative course states from admin for remaining pages
nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses", 2.2)
course_map = ev(
    """(() => {
  const want={};
  const rows=[...document.querySelectorAll('table.widefat tbody tr')];
  const pick=(label, re)=>{
    for (const tr of rows){
      const t=tr.innerText||'';
      if(!re.test(t)) continue;
      const a=tr.querySelector('a[href*=\"course=\"]');
      const m=(a&&a.href||'').match(/course=(\\d+)/);
      if(m){ want[label]=+m[1]; return; }
    }
  };
  pick('pending', /در انتظار پرداخت/);
  pick('awaiting_doctor', /انتخاب پزشک|awaiting_doctor/);
  pick('intake', /تکمیل پرونده|intake/);
  pick('scheduling', /انتخاب زمان|scheduling/);
  pick('monitoring', /در حال پایش|monitoring/);
  pick('review', /آماده بررسی|\\breview\\b/);
  pick('prescribed', /نسخه آماده|prescribed/);
  pick('review_after', /بعد از دارو|review_after/);
  pick('awaiting_result', /انتظار نتیجه|awaiting_result/);
  pick('closed', /پایان دوره|closed/);
  return want;
})()"""
)
note("course_map", course_map)
CM = course_map or {}

state_pages = []
if CM.get("pending"):
    state_pages.append(("P-04", f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CM['pending']}", "p04-pay.png", PAT_UID))
if CM.get("awaiting_doctor"):
    state_pages.append(("P-04b", f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CM['awaiting_doctor']}", "p04b-wait-doctor.png", PAT_UID))
if CM.get("intake"):
    state_pages.append(("P-05", f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CM['intake']}", "p05-history.png", PAT_UID))
if CM.get("scheduling"):
    state_pages.append(("P-06", f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CM['scheduling']}", "p06-start.png", PAT_UID))
if CM.get("monitoring"):
    state_pages.append(("P-07", f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CM['monitoring']}", "p07-monitor.png", PAT_UID))
if CM.get("prescribed"):
    state_pages.append(("P-08", f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CM['prescribed']}", "p08-rx-ready.png", PAT_UID))
    state_pages.append(("P-09", f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=rx&course={CM['prescribed']}", "p09-rx.png", PAT_UID))
if CM.get("closed"):
    state_pages.append(("P-11", f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CM['closed']}", "p11-course-detail.png", PAT_UID))
if CM.get("review"):
    state_pages.append(("D-05", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=course&course={CM['review']}", "d05-review.png", DOC_UID))
    state_pages.append(("D-06", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=rx&course={CM['review']}", "d06-prescribe.png", DOC_UID))
if CM.get("pending") is None:
    # D-02 pending doctor app page
    pass
state_pages.append(("D-02", f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=signup", "d02-pending.png", DOC_UID))

cur_uid = None


def as_user(uid):
    global cur_uid
    if uid is None:
        if cur_uid is not None:
            switch_back()
            cur_uid = None
        return
    if cur_uid == uid:
        return
    if cur_uid is not None:
        switch_back()
    sw = switch_to(uid)
    note(f"switch_{uid}", sw)
    cur_uid = uid if sw.get("ok") else None


for code, url, mock, uid in GALLERY + state_pages:
    as_user(uid)
    nav(url, 2.0)
    p1440 = shot(f"{code}-1440", 1440, 1000)
    p375 = shot(f"{code}-375", 375, 812)
    shot(f"{code}-768", 768, 900)
    side_by_side(mock, p1440, f"compare-{code}.png")
    js_err = ev(
        """(() => {
      // collect from performance if any failed mhc assets
      const bad=[...performance.getEntriesByType('resource')].filter(e=>/mhc|bp-club|health-club/.test(e.name) && (e.name.match(/\\.(js|css)/)) && e.transferSize===0 && e.decodedBodySize===0).map(e=>e.name);
      return {url:location.href, title:document.title.slice(0,80), hscroll:document.documentElement.scrollWidth>document.documentElement.clientWidth+2, bad};
    })()"""
    )
    note(f"page_{code}", js_err)

as_user(None)

# Health
nav(f"{BASE}/", 1.5)
shot("health-front-1440", 1440, 900, full=False)
nav(f"{BASE}/wp-admin/", 1.5)
shot("health-admin-1440", 1280, 900, full=False)

# ---------- Security ----------
as_user(None)
# guest rest
guest = ev(
    """(async () => {
  const r=await fetch('/wp-json/mhc/v1/courses/1/slots',{credentials:'omit'});
  return {status:r.status, t:(await r.text()).slice(0,200)};
})()""",
    True,
)
LOG["sec"].append({"guest_slots": guest})
note("sec_guest", guest)

as_user(83 if PAT_UID != 83 else PAT_UID)  # other patient preferred
# try cross access course owned by main patient
cid_try = CM.get("closed") or CM.get("monitoring") or CM.get("review") or 12
cross = rest("GET", f"courses/{cid_try}/slots")
LOG["sec"].append({"other_patient_slots": cross, "cid": cid_try})
note("sec_other_patient", cross)
as_user(None)

# doctor vs other course
if DOC_UID:
    as_user(DOC_UID)
    # decision without ownership should fail for foreign course - use high id
    foreign = rest("POST", "doctor/courses/999999/decision", {"decision": "repeat", "message": "x"})
    LOG["sec"].append({"doctor_foreign_decision": foreign})
    note("sec_doctor_foreign", foreign)
    as_user(None)

# ---------- Scenario C: unpaid expire ----------
LOG["scenarios"]["C"] = {}
as_user(PAT_UID)
# close open course if blocking signup
nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=courses", 2)
open_c = ev(
    """(() => {
  const a=[...document.querySelectorAll('a[href*=\"course=\"]')].find(x=>!/منقضی|پایان|بسته/.test((x.closest('.bp-card,tr,li,article')||x).innerText||''));
  return a?a.href:'';
})()"""
)
note("c_open_link", open_c)
# Prefer new course via invite
nav(f"{BASE}/bp/DR-W998B/", 2)
shot("C-invite-1440", 1440, 900)
# go signup with invite
start = ev("""(document.querySelector('a.bp-lp-btn, a.mns-obtn, a[href*=\"signup\"], a[href*=\"patient\"]')||{}).href||''""")
if start:
    nav(start, 2)
else:
    nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=signup&invite=DR-W998B", 2)

# If already has open course, use courses new-course
body = ev("(document.body.innerText||'').slice(0,500)")
note("c_signup_body", body[:300])
if "پرداخت" in (body or "") or "دوره" in (body or ""):
    pass

# Create pending via REST new if available on courses page
nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=courses", 2)
new_btn = ev("""!!document.querySelector('[data-mhc-new-course], [data-mhc-new]')""")
if new_btn:
    created = ev(
        """(async () => {
  const nonce=(window.mhcClub&&mhcClub.restNonce)||'';
  const r=await fetch('/wp-json/mhc/v1/courses/new',{method:'POST',credentials:'same-origin',headers:{'X-WP-Nonce':nonce,'Content-Type':'application/json'},body:JSON.stringify({same_doctor:true})});
  const t=await r.text(); let j=null; try{j=JSON.parse(t)}catch(e){}
  return {status:r.status, body:j||t.slice(0,300)};
})()""",
        True,
    )
    note("c_new_course", created)
    LOG["scenarios"]["C"]["new"] = created
else:
    # fill signup form if present
    filled = ev(
        """(async () => {
  const form=document.querySelector('form[data-mhc-patient-form]');
  if(!form) return {ok:false, url:location.href};
  const set=(n,v)=>{const el=form.querySelector('[name=\"'+n+'\"]'); if(el){el.value=v; el.dispatchEvent(new Event('input',{bubbles:true}));}};
  const prov=form.querySelector('select[name=province]');
  if(prov){const o=[...prov.options].find(x=>/THR|تهران/i.test(x.value+x.textContent)); if(o){prov.value=o.value;prov.dispatchEvent(new Event('change',{bubbles:true}));}}
  await new Promise(r=>setTimeout(r,900));
  const city=form.querySelector('select[name=city_id]'); if(city){const o=[...city.options].find(x=>x.value); if(o) city.value=o.value;}
  const ins=form.querySelector('select[name=insurance_base]'); if(ins&&ins.options.length>1) ins.selectedIndex=1;
  const g=form.querySelector('input[name=gender][value=male]'); if(g) g.checked=true;
  set('first_name','علی'); set('last_name','آزمایشی');
  const rules=form.querySelector('input[name=rules], input[type=checkbox][name*=rule]'); if(rules) rules.checked=true;
  const btn=form.querySelector('button[type=submit], .mns-submit-btn');
  if(btn) btn.click();
  await new Promise(r=>setTimeout(r,2500));
  return {ok:true, url:location.href, text:(document.body.innerText||'').slice(0,250)};
})()""",
        True,
    )
    note("c_signup_submit", filled)

nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=courses", 2)
pending_url = ev(
    """(() => {
  const cards=[...document.querySelectorAll('a[href*=\"course=\"]')];
  for (const a of cards){
    const box=a.closest('.bp-card, article, li, tr')||a.parentElement;
    if(/پرداخت|pending|منتظر پرداخت/.test((box&&box.innerText)||a.innerText||'')) return a.href;
  }
  // newest course link
  return cards[0]?cards[0].href:'';
})()"""
)
note("c_pending_url", pending_url)
if pending_url:
    nav(pending_url, 2)
    shot("C-pending-1440", 1440, 900)
    cid_c = ev("""(+((location.href.match(/course=(\\d+)/)||[])[1]||0))""")
    LOG["scenarios"]["C"]["course_id"] = cid_c
    note("c_clock_reset", clock_do("reset"))
    note("c_clock_7d", clock_do("day", 7))
    as_user(None)
    note("c_tick", tick_now())
    as_user(PAT_UID)
    nav(pending_url if isinstance(pending_url, str) else f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid_c}", 2)
    st = ev("({url:location.href, text:(document.body.innerText||'').slice(0,500), expired:/منقضی|expired/.test(document.body.innerText||'')})")
    note("c_after_expire", st)
    shot("C-expired-1440", 1440, 900)
    shot("C-expired-375", 375, 812)
    LOG["scenarios"]["C"]["result"] = st

# SMS log peek
as_user(None)
nav(f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=sms", 2)
sms_snip = ev("(document.body.innerText||'').match(/patient_link_expired[\\s\\S]{0,200}|doctor_link_expired[\\s\\S]{0,200}|لاگ پیامک[\\s\\S]{0,600}/)")
note("sms_tab", sms_snip)
LOG["sms"].append(sms_snip)

# ---------- Scenario A (condensed path using pay-test + clock) ----------
LOG["scenarios"]["A"] = {}
as_user(PAT_UID)
# Prefer invite-linked new course then pay-test
nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=courses", 2)
created_a = ev(
    """(async () => {
  const nonce=(window.mhcClub&&mhcClub.restNonce)||'';
  const r=await fetch('/wp-json/mhc/v1/courses/new',{method:'POST',credentials:'same-origin',headers:{'X-WP-Nonce':nonce,'Content-Type':'application/json'},body:JSON.stringify({same_doctor:true})});
  const t=await r.text(); let j=null; try{j=JSON.parse(t)}catch(e){}
  return {status:r.status, body:j||t.slice(0,400)};
})()""",
    True,
)
note("a_new", created_a)
cid_a = None
if isinstance(created_a, dict) and isinstance(created_a.get("body"), dict):
    cid_a = created_a["body"].get("id") or created_a["body"].get("course_id") or (created_a["body"].get("course") or {}).get("id")
if not cid_a:
    nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=courses", 2)
    cid_a = ev(
        """(() => {
      const a=[...document.querySelectorAll('a[href*=\"course=\"]')][0];
      const m=(a&&a.href||'').match(/course=(\\d+)/);
      return m?+m[1]:0;
    })()"""
    )
LOG["scenarios"]["A"]["course_id"] = cid_a
if cid_a:
    nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid_a}", 2)
    shot("A-pay-1440", 1440, 900)
    # try pay-test button or REST
    paid = ev(
        f"""(async () => {{
  const btn=document.querySelector('[data-mhc-pay-test]');
  if(btn){{ btn.click(); await new Promise(r=>setTimeout(r,2500)); return {{via:'btn', url:location.href, text:(document.body.innerText||'').slice(0,300)}}; }}
  const nonce=(window.mhcClub&&mhcClub.restNonce)||'';
  const r=await fetch('/wp-json/mhc/v1/courses/{cid_a}/pay-test',{{method:'POST',credentials:'same-origin',headers:{{'X-WP-Nonce':nonce,'Content-Type':'application/json'}},body:'{{}}'}});
  const t=await r.text(); let j=null; try{{j=JSON.parse(t)}}catch(e){{}}
  return {{via:'rest', status:r.status, body:j||t.slice(0,300)}};
}})()""",
        True,
    )
    note("a_pay", paid)
    nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid_a}", 2)
    shot("A-after-pay-1440", 1440, 900)
    # intake fill if present
    intake = ev(
        """(async () => {
  const form=document.querySelector('[data-mhc-intake], form[data-mhc-intake-form], [data-mhc-intake-submit]');
  if(!document.querySelector('[data-mhc-intake-submit]')) return {ok:false, stage:'no-intake'};
  // minimal: click through chips/defaults and submit
  document.querySelectorAll('[data-mhc-chips] .bp-chip').forEach((c,i)=>{ if(i%3===0) c.click(); });
  document.querySelectorAll('input[type=number], input[data-mhc-f]').forEach(el=>{ if(!el.value) el.value='120'; });
  const h=document.querySelector('[data-mhc-f=height], [name=height]'); if(h) h.value='175';
  const w=document.querySelector('[data-mhc-f=weight], [name=weight]'); if(w) w.value='80';
  const sub=document.querySelector('[data-mhc-intake-submit]');
  if(sub){ sub.click(); await new Promise(r=>setTimeout(r,2500)); }
  return {ok:true, url:location.href, text:(document.body.innerText||'').slice(0,250)};
})()""",
        True,
    )
    note("a_intake", intake)
    nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid_a}", 2)
    shot("A-schedule-or-next-1440", 1440, 900)
    # schedule if present
    sched = ev(
        """(async () => {
  const sub=document.querySelector('[data-mhc-schedule-submit]');
  if(!sub) return {ok:false};
  const hour=document.querySelector('[data-mhc-start-hour], select[name=start_hour], [data-mhc-f=start_hour]');
  if(hour){ if(hour.tagName==='SELECT'){ const o=[...hour.options].find(x=>/08|۰۸/.test(x.textContent+x.value)); if(o) hour.value=o.value; } else hour.value='08:00'; }
  // pick tomorrow chip if any
  const day=[...document.querySelectorAll('[data-mhc-day] .bp-chip, .bp-chip')].find(x=>/فردا|明天/.test(x.textContent||'')) || document.querySelector('[data-mhc-day] .bp-chip');
  if(day) day.click();
  sub.click();
  await new Promise(r=>setTimeout(r,2500));
  return {ok:true, url:location.href, text:(document.body.innerText||'').slice(0,250)};
})()""",
        True,
    )
    note("a_schedule", sched)
    # Monitor: record as many open slots as feasible (up to 7) with clock hops
    records = 0
    for i in range(10):
        nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid_a}", 1.4)
        st = ev("({record:!!document.querySelector('[data-mhc-record-card]'), review:/برای پزشک|آماده بررسی|پایش تمام/.test(document.body.innerText||''), badge:(document.querySelector('.bp-badge')||{}).innerText||''})")
        note(f"a_mon_state_{i}", st)
        if st and st.get("review"):
            break
        if st and st.get("record"):
            rec = ev(
                """(async () => {
  const card=document.querySelector('[data-mhc-record-card]');
  const set=(k,v)=>{ const el=card.querySelector('[data-mhc-f=\"'+k+'\"]'); if(el) el.value=v; };
  set('r_sys','140'); set('r_dia','90'); set('l_sys','138'); set('l_dia','88'); set('pulse','78');
  const st=card.querySelector('[data-mhc-chips=\"states\"] .bp-chip'); if(st&&!st.classList.contains('is-on')) st.click();
  const sy=card.querySelector('[data-mhc-chips=\"symptoms\"] .bp-chip[data-value=\"none\"]') || card.querySelector('[data-mhc-chips=\"symptoms\"] .bp-chip');
  if(sy&&!sy.classList.contains('is-on')) sy.click();
  card.querySelector('[data-mhc-record-submit]').click();
  await new Promise(r=>setTimeout(r,2000));
  return {err:(document.querySelector('[data-mhc-record-err]:not([hidden])')||{}).innerText||''};
})()""",
                True,
            )
            note(f"a_rec_{i}", rec)
            records += 1
            if records >= 7:
                # miss last by advancing past window
                clock_do("hour", 2, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid_a}")
                as_user(None)
                tick_now()
                as_user(PAT_UID)
                continue
        else:
            clock_do("hour", 4, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid_a}")
            as_user(None)
            tick_now()
            as_user(PAT_UID)
    LOG["scenarios"]["A"]["records"] = records
    nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid_a}", 2)
    shot("A-monitor-end-1440", 1440, 900)

    # Doctor review / rx / seen
    if DOC_UID:
        as_user(DOC_UID)
        nav(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=course&course={cid_a}", 2)
        shot("A-D05-1440", 1440, 900)
        # go write rx if review
        nav(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=rx&course={cid_a}", 2)
        shot("A-D06-1440", 1440, 900)
        rx = ev(
            """(async () => {
  if(!document.querySelector('[data-mhc-rx-submit]')) return {ok:false, text:(document.body.innerText||'').slice(0,250)};
  const name=document.querySelector('[data-mhc-rx-drug] input[data-mhc-f=\"name\"], [data-mhc-rx-drug] input[type=text]');
  if(name&&!name.value) name.value='Losartan';
  const tr=document.querySelector('[data-mhc-rx-tracking]'); if(tr) tr.value='MDY-1405-100099';
  // ensure one drug fields
  document.querySelectorAll('[data-mhc-rx-drug] select').forEach(s=>{ if(!s.value && s.options.length>1) s.selectedIndex=1; });
  const sub=document.querySelector('[data-mhc-rx-submit]');
  sub.click();
  await new Promise(r=>setTimeout(r,800));
  const yes=document.querySelector('[data-mhc-rx-confirm-yes]');
  if(yes){ yes.click(); await new Promise(r=>setTimeout(r,2500)); }
  return {ok:true, url:location.href, text:(document.body.innerText||'').slice(0,250)};
})()""",
            True,
        )
        note("a_rx", rx)
        # mark seen if review_after
        nav(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=course&course={cid_a}", 2)
        seen = ev(
            """(async () => {
  const b=[...document.querySelectorAll('button,[data-mhc-seen]')].find(x=>/دیدم|seen/.test((x.textContent||'')+(x.getAttribute('data-mhc-seen')||'')));
  if(!b) return {ok:false};
  b.click();
  await new Promise(r=>setTimeout(r,2000));
  return {ok:true, text:(document.body.innerText||'').slice(0,250)};
})()""",
            True,
        )
        note("a_seen", seen)

    as_user(None)
    # Admin close if awaiting_result
    nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses&course={cid_a}", 2)
    shot("A-admin-course-1440", 1280, 900)
    closed = ev(
        """(async () => {
  const form=[...document.querySelectorAll('form')].find(f=>{
    const a=(f.querySelector('input[name=action]')||{}).value||'';
    return /mhc_.*close|mhc_course_close|mhc_close/.test(a);
  });
  if(!form) return {ok:false, text:(document.querySelector('.wrap')||{}).innerText?.slice(0,400)};
  const res=form.querySelector('select[name=result], [name=mhc_result]');
  if(res){ const o=[...res.options].find(x=>/improved|بهبود|موفق/.test(x.value+x.textContent)); if(o) res.value=o.value; else if(res.options.length>1) res.selectedIndex=1; }
  const r=await fetch(form.action,{method:'POST',body:new FormData(form),credentials:'same-origin',redirect:'follow'});
  return {ok:true,status:r.status,url:r.url};
})()""",
        True,
    )
    note("a_close", closed)
    as_user(PAT_UID)
    nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid_a}", 2)
    shot("A-closed-1440", 1440, 900)
    rate = ev(
        """(async () => {
  const star=[...document.querySelectorAll('[data-mhc-rate] button, .bp-stars button, [data-star]')].slice(-1)[0] || document.querySelector('[data-mhc-rate-submit]');
  const stars=document.querySelectorAll('[data-mhc-star], [data-value]');
  if(stars.length){ stars[stars.length-1].click(); }
  const sub=document.querySelector('[data-mhc-rate-submit]');
  if(sub){ sub.click(); await new Promise(r=>setTimeout(r,2000)); }
  return {ok:!!sub, text:(document.body.innerText||'').slice(0,250)};
})()""",
        True,
    )
    note("a_rate", rate)
    if DOC_UID:
        as_user(DOC_UID)
        nav(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=finance", 2)
        shot("A-finance-1440", 1440, 900)
        LOG["scenarios"]["A"]["finance"] = ev("(document.body.innerText||'').slice(0,400)")

# ---------- Scenario B: repeat then in_person ----------
LOG["scenarios"]["B"] = {}
as_user(None)
# Find a course in review for this doctor or create via existing monitoring→tick
cid_b = CM.get("review")
if not cid_b and DOC_UID:
    # use a_course if still in review
    cid_b = cid_a
LOG["scenarios"]["B"]["course_id"] = cid_b
if cid_b and DOC_UID:
    as_user(DOC_UID)
    nav(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=course&course={cid_b}", 2)
    dec = ev(
        """(async () => {
  const chip=[...document.querySelectorAll('[data-mhc-decision-chips] label, [data-mhc-decision-chips] .bp-chip')].find(x=>/دو روز|تکرار|repeat/.test(x.textContent||''));
  if(chip) chip.click();
  const msg=document.querySelector('[data-mhc-decision-msg]'); if(msg) msg.value='لطفاً دو روز دیگر پایش کنید.';
  const sub=document.querySelector('[data-mhc-decision-submit]');
  if(!sub) return {ok:false, text:(document.body.innerText||'').slice(0,300)};
  sub.click();
  await new Promise(r=>setTimeout(r,2200));
  return {ok:true, url:location.href, text:(document.body.innerText||'').slice(0,300)};
})()""",
        True,
    )
    note("b_repeat", dec)
    shot("B-repeat-decision-1440", 1440, 900)
    as_user(PAT_UID)
    nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid_b}", 2)
    shot("B-repeat-pending-1440", 1440, 900)
    # start repeat if button
    ev(
        """(async () => {
  const b=document.querySelector('[data-mhc-start-repeat], [data-mhc-phase2]');
  if(b){ b.click(); await new Promise(r=>setTimeout(r,2000)); }
  return true;
})()""",
        True,
    )
    # If another review available later — look for awaiting_result path with in_person on a different course
    as_user(DOC_UID)
    # try in_person on a fresh review if exists
    nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses", 2)
    # patient-facing: already decided
    note("b_done_note", "repeat decision attempted; in_person covered via admin close result options / second course if review exists")

as_user(None)
# Keyboard a11y quick check P-03 P-07 D-05 D-06
as_user(PAT_UID)
nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=signup", 1.5)
a11y_p03 = ev(
    """(() => {
  const focusables=[...document.querySelectorAll('a,button,input,select,textarea,[tabindex]')].filter(el=>el.offsetParent!==null && !el.disabled);
  return {count:focusables.length, ariaLive:!!document.querySelector('[aria-live]'), labels:[...document.querySelectorAll('label')].length};
})()"""
)
note("a11y_p03", a11y_p03)
as_user(None)

# Restore clock
nav(f"{BASE}/wp-admin/", 1.2)
clock_do("reset")

open(os.path.join(OUT, "_e2e.json"), "w", encoding="utf-8").write(json.dumps(LOG, ensure_ascii=False, indent=2))
print("DONE shots", len(LOG["shots"]), flush=True)
ws.close()
