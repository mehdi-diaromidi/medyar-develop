# -*- coding: utf-8 -*-
"""Recover admin session in CDP and finish remaining Phase-10 evidence."""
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
for t in pages:
    if t.get("type") == "page":
        print("TAB", (t.get("url") or "")[:130], flush=True)
page = next((t for t in pages if t.get("type") == "page" and "develop" in (t.get("url") or "")), None)
if not page:
    page = next(t for t in pages if t.get("type") == "page")
ws = create_connection(page["webSocketDebuggerUrl"], timeout=180)
n = 0
LOG = {"checks": {}, "shots": [], "scenarios": {}, "sec": []}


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


def ev(e, ap=False):
    r = call("Runtime.evaluate", {"expression": e, "returnByValue": True, "awaitPromise": ap})
    if r.get("exceptionDetails"):
        return {"_ex": str(r["exceptionDetails"])[:500]}
    return (r.get("result") or {}).get("value")


def nav(url, wait=2.0):
    call("Page.navigate", {"url": url})
    for _ in range(40):
        time.sleep(0.25)
        if ev("document.readyState") in ("interactive", "complete"):
            break
    time.sleep(wait)


def note(k, v):
    LOG["checks"][k] = v
    print(k, json.dumps(v, ensure_ascii=False)[:900] if not isinstance(v, str) else str(v)[:900], flush=True)


def shot(name, w=1440, h=1000, full=True):
    call("Emulation.setDeviceMetricsOverride", {"width": w, "height": h, "deviceScaleFactor": 1, "mobile": w <= 500})
    time.sleep(0.3)
    params = {"format": "png", "fromSurface": True}
    if full:
        params["captureBeyondViewport"] = True
    data = base64.b64decode(call("Page.captureScreenshot", params)["data"])
    path = os.path.join(OUT, name if name.endswith(".png") else name + ".png")
    open(path, "wb").write(data)
    LOG["shots"].append(os.path.basename(path))
    print("SHOT", os.path.basename(path), flush=True)


call("Runtime.enable")
call("Page.enable")

nav(f"{BASE}/wp-admin/", 2)
who = ev(
    """(() => ({
  url: location.href,
  login: !!document.querySelector('#loginform'),
  user: (document.querySelector('#wpadminbar .display-name, #wp-admin-bar-my-account .ab-item')||{}).innerText||'',
  switchBack: (document.querySelector('a[href*="switch_back"]')||{}).href||''
}))()"""
)
note("who", who)

if who and who.get("switchBack"):
    nav(who["switchBack"], 2)
    who = ev(
        """(() => ({
  url: location.href,
  login: !!document.querySelector('#loginform'),
  user: (document.querySelector('#wpadminbar .display-name')||{}).innerText||''
}))()"""
    )
    note("after_switch_back", who)

# If still not admin, stop with clear status — credentials are not in repo.
if who and (who.get("login") or "M.Mehdi" not in (who.get("user") or "") and "مدیر" not in (who.get("user") or "")):
    # try cookies / already logged?
    nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses", 2)
    who2 = ev(
        """(() => ({
  url: location.href,
  login: !!document.querySelector('#loginform'),
  user: (document.querySelector('#wpadminbar .display-name')||{}).innerText||'',
  wrap: (document.querySelector('.wrap h1')||{}).innerText||''
}))()"""
    )
    note("courses_as", who2)
else:
    nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses", 2)
    who2 = ev(
        """(() => ({
  url: location.href,
  login: !!document.querySelector('#loginform'),
  user: (document.querySelector('#wpadminbar .display-name')||{}).innerText||'',
  wrap: (document.querySelector('.wrap h1')||{}).innerText||''
}))()"""
    )
    note("courses_as", who2)

admin_ok = bool(who2 and not who2.get("login") and ("دوره" in (who2.get("wrap") or "") or "M.Mehdi" in (who2.get("user") or "")))
note("admin_ok", admin_ok)

if admin_ok:
    # resolve doctor user id
    nav(f"{BASE}/wp-admin/admin.php?page=mhc-doctors&doctor=1", 2)
    doc_uid = ev(
        """(+((document.body.innerHTML.match(/user-edit\\.php\\?user_id=(\\d+)/)||[])[1]||0))"""
    )
    note("doc_uid", doc_uid)

    nav(f"{BASE}/wp-admin/users.php", 2)
    # search via URL with latin digits phone
    nav(f"{BASE}/wp-admin/users.php?s=09336315689", 2)
    users = ev(
        """(() => [...document.querySelectorAll('table.wp-list-table tbody tr')].map(tr => {
      const id=+(tr.id||'').replace('user-','')||0;
      const name=(tr.querySelector('.username a,.column-username a')||{}).textContent||'';
      const sw=[...tr.querySelectorAll('a')].find(a=>/switch_to_user/.test(a.href||''));
      return {id, name:name.trim(), switch: !!(sw&&sw.href), href: sw?sw.href:''};
    }))()"""
    )
    note("users", users)

    # Demo page + create/delete already tested? re-shot
    nav(f"{BASE}/wp-admin/admin.php?page=mhc-demo", 1.8)
    shot("demo-page-v3-1440", 1280, 900)

    # Security guest from logged-out fetch credentials omit already done
    # Cross patient while switched
    pat = 79
    doc = int(doc_uid or 0)
    if isinstance(users, list) and users:
        for u in users:
            if u.get("id"):
                pat = u["id"]
                break

    def switch_to(uid):
        nav(f"{BASE}/wp-admin/users.php?s=ID%3A{uid}", 1.5)
        href = ev(
            f"""(() => {{
  const tr=document.querySelector('tr#user-{uid}');
  const a=tr && [...tr.querySelectorAll('a')].find(x=>/switch_to_user/.test(x.href||''));
  if(a) return a.href;
  // fallback all
  const any=[...document.querySelectorAll('a')].find(x=>/switch_to_user=.*?{uid}|user_id={uid}.*switch_to_user|switch_to_user.*user_id={uid}/.test(x.href||''));
  return any?any.href:'';
}})()"""
        )
        if not href:
            nav(f"{BASE}/wp-admin/user-edit.php?user_id={uid}", 1.8)
            href = ev("""(document.querySelector('a[href*="switch_to_user"]')||{}).href||''""")
        note(f"href_{uid}", href)
        if not href:
            return False
        nav(href, 2)
        return True

    def switch_back():
        href = ev("""(document.querySelector('a[href*="switch_back"]')||{}).href||''""")
        if href:
            nav(href, 2)
            return True
        nav(f"{BASE}/wp-admin/", 1)
        href = ev("""(document.querySelector('a[href*="switch_back"]')||{}).href||''""")
        if href:
            nav(href, 2)
            return True
        return False

    # Scenario C with patient switch
    if switch_to(pat):
        nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=courses", 2)
        shot("C-v3-courses-1440")
        created = ev(
            """(async () => {
  const nonce=(window.mhcClub&&mhcClub.restNonce)||'';
  const r=await fetch('/wp-json/mhc/v1/courses/new',{method:'POST',credentials:'same-origin',headers:{'X-WP-Nonce':nonce,'Content-Type':'application/json'},body:JSON.stringify({same_doctor:true})});
  const t=await r.text(); let j=null; try{j=JSON.parse(t)}catch(e){}
  return {status:r.status, body:j||t.slice(0,300), nonce:!!nonce};
})()""",
            True,
        )
        note("c_new", created)
        cid = None
        if isinstance(created, dict) and isinstance(created.get("body"), dict):
            cid = created["body"].get("course_id") or created["body"].get("id")
        if not cid:
            cid = ev("""(+((([...document.querySelectorAll('a[href*="course="]')].map(a=>a.href.match(/course=(\\d+)/)).filter(Boolean).map(m=>+m[1]))[0])||0))""")
        note("c_cid", cid)
        if cid:
            nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid}", 2)
            shot("C-v3-pending-1440")
            # clock +7d
            ev(
                """(async () => {
  const form=document.querySelector('details.mns-clock form');
  if(!form) return {ok:false};
  form.closest('details').open=true;
  for (let i=0;i<7;i++){
    const fd=new FormData(form); fd.set('do','day');
    await fetch(form.action,{method:'POST',body:fd,credentials:'same-origin',redirect:'manual'});
  }
  return {ok:true};
})()""",
                True,
            )
            switch_back()
            nav(f"{BASE}/wp-admin/admin.php?page=mhc-settings", 2)
            tick = ev(
                """(async () => {
  const a=[...document.querySelectorAll('a')].find(x=>/mhc_tick_now/.test(x.href||''));
  if(!a) return {ok:false};
  const r=await fetch(a.href,{credentials:'same-origin',redirect:'follow'});
  return {ok:true,status:r.status};
})()""",
                True,
            )
            note("c_tick", tick)
            switch_to(pat)
            nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid}", 2)
            st = ev("({expired:/منقضی|expired/.test(document.body.innerText||''), text:(document.body.innerText||'').slice(0,400)})")
            note("c_result", st)
            shot("C-v3-expired-1440")
            shot("C-v3-expired-375", 375, 812)
            LOG["scenarios"]["C"] = {"course_id": cid, "result": st}

            # pay-test path on a new course for A evidence
            created2 = ev(
                """(async () => {
  const nonce=(window.mhcClub&&mhcClub.restNonce)||'';
  const r=await fetch('/wp-json/mhc/v1/courses/new',{method:'POST',credentials:'same-origin',headers:{'X-WP-Nonce':nonce,'Content-Type':'application/json'},body:JSON.stringify({same_doctor:true})});
  const t=await r.text(); let j=null; try{j=JSON.parse(t)}catch(e){}
  return {status:r.status, body:j||t.slice(0,300)};
})()""",
                True,
            )
            note("a_new", created2)
            cid_a = None
            if isinstance(created2, dict) and isinstance(created2.get("body"), dict):
                cid_a = created2["body"].get("course_id")
            if cid_a:
                paid = ev(
                    f"""(async () => {{
  const nonce=(window.mhcClub&&mhcClub.restNonce)||'';
  const r=await fetch('/wp-json/mhc/v1/courses/{cid_a}/pay-test',{{method:'POST',credentials:'same-origin',headers:{{'X-WP-Nonce':nonce,'Content-Type':'application/json'}},body:'{{}}'}});
  const t=await r.text(); let j=null; try{{j=JSON.parse(t)}}catch(e){{}}
  return {{status:r.status, body:j||t.slice(0,300)}};
}})()""",
                    True,
                )
                note("a_pay", paid)
                nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid_a}", 2)
                shot("A-v3-after-pay-1440")
                LOG["scenarios"]["A"] = {"course_id": cid_a, "pay": paid}

        # security other patient
        switch_back()
        if switch_to(83):
            nav(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=dashboard", 2)
            cross = ev(
                """(async () => {
  const nonce=(window.mhcClub&&mhcClub.restNonce)||'';
  const r=await fetch('/wp-json/mhc/v1/courses/44/slots',{credentials:'same-origin',headers:{'X-WP-Nonce':nonce}});
  const t=await r.text(); let j=null; try{j=JSON.parse(t)}catch(e){}
  return {status:r.status, body:j||t.slice(0,250)};
})()""",
                True,
            )
            note("sec_cross", cross)
            LOG["sec"].append(cross)
            shot("sec-other-patient-1440")
        switch_back()

        # doctor panels if doc uid
        if doc:
            if switch_to(int(doc)):
                nav(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=dashboard", 2)
                shot("D-03-v3-1440")
                shot("D-03-v3-375", 375, 812)
                nav(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=invite", 2)
                shot("D-07-v3-1440")
                nav(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=finance", 2)
                shot("D-09-v3-1440")
                # B: find review course
                nav(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=patients", 2)
                shot("D-04-v3-1440")
                switch_back()

    # SMS log
    nav(f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=sms", 2)
    sms = ev("(document.body.innerText||'').match(/patient_link_expired[\\s\\S]{0,240}|patient_paid[\\s\\S]{0,200}|لاگ پیامک[\\s\\S]{0,500}/)")
    note("sms", sms)
    shot("sms-log-1440", 1280, 900)

    # version check
    nav(f"{BASE}/wp-admin/plugins.php", 2)
    ver = ev("((document.body.innerText||'').match(/باشگاه‌های سلامت[\\s\\S]{0,80}1\\.0\\.0|medyar-health-clubs[\\s\\S]{0,40}1\\.0\\.0/)||[])[0]||''")
    note("plugin_ver", ver)

open(os.path.join(OUT, "_fix_session.json"), "w", encoding="utf-8").write(json.dumps(LOG, ensure_ascii=False, indent=2))
print("DONE_FIX", len(LOG["shots"]), "admin_ok", admin_ok, flush=True)
ws.close()
