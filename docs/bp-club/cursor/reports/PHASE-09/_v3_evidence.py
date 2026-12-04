# -*- coding: utf-8 -*-
"""Phase 09 v3 evidence: UI fixes, security probe, A→B reassign."""
from __future__ import annotations

import base64
import json
import os
import time
import urllib.error
import urllib.request
from websocket import create_connection

OUT = r"c:\Projects\medyar-develop\docs\bp-club\cursor\reports\PHASE-09"
BASE = "https://develop.medyarco.com"
os.makedirs(OUT, exist_ok=True)

pages = json.loads(urllib.request.urlopen("http://127.0.0.1:9533/json/list").read())
page = [t for t in pages if t.get("type") == "page" and "develop.medyarco.com" in t.get("url", "")][-1]
ws = create_connection(page["webSocketDebuggerUrl"], timeout=180)
n = 0
results: dict = {}


def call(m, p=None):
    global n
    n += 1
    ws.send(json.dumps({"id": n, "method": m, "params": p or {}}))
    while True:
        d = json.loads(ws.recv())
        if d.get("id") == n:
            return d.get("result") or {}


def ev(e, await_promise=False):
    return (
        call(
            "Runtime.evaluate",
            {"expression": e, "returnByValue": True, "awaitPromise": await_promise},
        ).get("result")
        or {}
    ).get("value")


def nav(url, wait=2.2):
    call("Page.navigate", {"url": url})
    for _ in range(35):
        time.sleep(0.3)
        if ev("document.readyState") == "complete":
            break
    time.sleep(wait)


def dismiss():
    ev(
        """(() => {
      const b=[...document.querySelectorAll('button,a,input')].find(x=>/پاک کردن/.test(x.textContent||x.value||''));
      if(b) b.click();
      document.querySelectorAll('.notice,.update-nag').forEach(n=>{
        if(/MNS|ParseError|WP Rocket|گیت لند|Wordfence|RocketCDN|Doctor Plus|حافظه|راستچین/.test(n.innerText||'')) n.style.display='none';
      });
      return true;
    })()"""
    )
    time.sleep(0.5)


def shot(name, w=1280, h=900, full=False, sel=None):
    call(
        "Emulation.setDeviceMetricsOverride",
        {"width": w, "height": h, "deviceScaleFactor": 1, "mobile": w < 900},
    )
    if sel:
        ev(f"document.querySelector({json.dumps(sel)})?.scrollIntoView({{block:'start'}})")
        time.sleep(0.35)
    time.sleep(0.3)
    params = {"format": "png", "fromSurface": True}
    if full:
        params["captureBeyondViewport"] = True
    r = call("Page.captureScreenshot", params)
    open(os.path.join(OUT, name), "wb").write(base64.b64decode(r["data"]))
    print("SHOT", name)


def cookies_header() -> str:
    jar = call("Network.getAllCookies")
    return "; ".join(
        f"{c['name']}={c['value']}"
        for c in (jar.get("cookies") or [])
        if "medyarco.com" in (c.get("domain") or "")
    )


def http_get(url, cookie=""):
    req = urllib.request.Request(url, headers={"Cookie": cookie, "User-Agent": "MHC-P9-v3"})
    try:
        with urllib.request.urlopen(req, timeout=90) as resp:
            return resp.status, resp.read().decode("utf-8", "replace")
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode("utf-8", "replace")
    except Exception as ex:
        return 0, str(ex)


call("Page.enable")
call("Runtime.enable")
call("Network.enable")

nav(f"{BASE}/wp-admin/")
back = ev("""(document.querySelector('a[href*="switch_to_olduser"]')||{}).href||''""")
if back:
    nav(back, 3)
print("who", ev("document.querySelector('#wp-admin-bar-my-account .display-name')?.innerText||''"))

# ---------- Dashboard KPI hint ----------
nav(f"{BASE}/wp-admin/admin.php?page=mhc-clubs", 2.5)
dismiss()
results["kpi"] = ev(
    """([...document.querySelectorAll('.mhc-kpi a')].map(a=>({n:a.querySelector('.mhc-kpi__n')?.innerText,l:a.querySelector('.mhc-kpi__l')?.innerText,href:a.href})))"""
)
results["kpi_hint"] = ev("""document.querySelector('.mhc-hint')?.innerText?.replace(/\\s+/g,' ').trim()||''""")
print("hint", results["kpi_hint"])
shot("v3-dashboard-1280.png", 1280, 900, sel=".mhc-hint")

nav(f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=health", 2)
dismiss()
results["health"] = ev(
    """([...document.querySelectorAll('table.widefat tbody tr')].map(tr=>tr.innerText.replace(/\\s+/g,' ').trim()).filter(t=>/SUM|بازه|KPI/.test(t)))"""
)
print("health", results["health"])

# ---------- Course 12 slots/rx/timeline ----------
nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses&course=12&mhc_round=1", 3)
dismiss()
results["course12_r1"] = ev(
    """({
      rounds:[...document.querySelectorAll('.mhc-round-switch a')].map(a=>({t:a.innerText.trim(),on:a.classList.contains('button-primary'),h:a.href})),
      rows:[...document.querySelectorAll('.mhc-admin-card table.widefat tbody tr')].slice(0,10).map(tr=>tr.innerText.replace(/\\s+/g,' ').trim()),
      hasRecordedPill:!!document.querySelector('.mhc-pill--ok'),
      hasRawRecorded:/\\brecorded\\b/.test(document.body.innerText),
      bpSample:[...document.querySelectorAll('.mhc-admin-card table.widefat tbody tr td:last-child')].slice(0,5).map(td=>td.innerText.trim())
    })"""
)
print("r1", json.dumps(results["course12_r1"], ensure_ascii=False, indent=2))
shot("v3-course12-slots-r1-1280.png", 1280, 1100, sel=".mhc-admin-card")

# round 2 if link exists
r2 = next((x for x in (results["course12_r1"].get("rounds") or []) if "دارو" in x.get("t", "")), None)
if r2:
    nav(r2["h"], 3)
    dismiss()
    results["course12_r2"] = ev(
        """({
          title:(document.querySelector('.mhc-admin-card h2')&&[...document.querySelectorAll('.mhc-admin-card')].find(c=>/نوبت/.test(c.querySelector('h2')?.innerText||''))?.innerText||'').replace(/\\s+/g,' ').slice(0,200),
          rows:[...document.querySelectorAll('.mhc-admin-card table.widefat tbody tr')].slice(0,12).map(tr=>tr.innerText.replace(/\\s+/g,' ').trim()),
          n:document.querySelectorAll('.mhc-admin-card table.widefat tbody tr').length
        })"""
    )
    print("r2", json.dumps(results["course12_r2"], ensure_ascii=False, indent=2))
    shot("v3-course12-slots-r2-1280.png", 1280, 1100, sel=".mhc-round-switch")

nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses&course=12", 2.5)
dismiss()
results["rx"] = ev(
    """(() => {
      const card=[...document.querySelectorAll('.mhc-admin-card')].find(c=>c.querySelector('h2')?.innerText==='نسخه');
      return card?card.innerText.replace(/\\s+/g,' ').trim():'';
    })()"""
)
results["timeline"] = ev(
    """([...document.querySelectorAll('.mhc-admin-timeline li')].slice(0,15).map(li=>li.innerText.replace(/\\s+/g,' ').trim()))"""
)
print("rx", results["rx"])
print("tl", json.dumps(results["timeline"], ensure_ascii=False, indent=2))
shot("v3-course12-rx-1280.png", 1280, 900, sel=".mhc-admin-card")
# scroll timeline
ev("""([...document.querySelectorAll('.mhc-admin-card')].find(c=>/تایم‌لاین|timeline/i.test(c.querySelector('h2')?.innerText||''))||{}).scrollIntoView?.({block:'start'})""")
time.sleep(0.4)
shot("v3-course12-timeline-1280.png", 1280, 1100)

# ---------- List without number col ----------
nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses", 2.5)
dismiss()
results["list_heads"] = ev(
    """([...document.querySelectorAll('.wp-list-table thead th')].map(th=>th.innerText.trim()).filter(Boolean))"""
)
results["list_row"] = ev(
    """document.querySelector('.wp-list-table tbody tr')?.innerText.replace(/\\s+/g,' ').trim()||''"""
)
print("heads", results["list_heads"])
shot("v3-courses-list-1280.png", 1280, 1000, sel=".wp-list-table")

# ---------- Security probe ----------
cookie = cookies_header()
st, body = http_get(f"{BASE}/mhc-p9-sec.php", cookie)
results["sec_probe_status"] = st
results["sec_probe"] = body
print("SEC", body[:2500])
open(os.path.join(OUT, "_v3_sec_probe.txt"), "w", encoding="utf-8").write(body)

# Delete probe via FTP-like: navigate won't delete. Use a tiny deleter later.
# For now mark for cleanup script.

# ---------- Reassign A→B on intake/scheduling course ----------
# Find course with doctor in intake or scheduling
nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses&status=intake", 2.5)
links = ev("""([...document.querySelectorAll('.wp-list-table a[href*="course="]')].map(a=>a.href))""") or []
if not links:
    nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses&status=scheduling", 2.5)
    links = ev("""([...document.querySelectorAll('.wp-list-table a[href*="course="]')].map(a=>a.href))""") or []
print("intake_links", links[:5])

# If none, force a course: use awaiting that already has doctor after assign, or create intake by opening course 44 which may be intake after prior reassign
target = links[0] if links else None
if not target:
    # use course that is intake from list all search
    nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses&mhc_st=active", 2.5)
    rows = ev(
        """([...document.querySelectorAll('.wp-list-table tbody tr')].map(tr=>({t:tr.innerText.replace(/\\s+/g,' '),h:(tr.querySelector('a[href*="course="]')||{}).href||''})).filter(r=>/تکمیل پرونده|انتخاب زمان|intake|scheduling/.test(r.t)))"""
    )
    print("active_candidates", rows)
    if rows:
        target = rows[0]["h"]

# SMS log counts before
nav(f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=sms", 2)
before_log = ev(
    """([...document.querySelectorAll('table.widefat tbody tr')].map(tr=>({e:tr.querySelector('code')?.innerText||'',p:tr.cells?.[2]?.innerText||'',b:(tr.cells?.[3]?.innerText||'').slice(0,80)})))"""
) or []
results["sms_before_n"] = len(before_log)
# find phone of doctor A later

if target:
    nav(target, 2.8)
    dismiss()
    info = ev(
        """({
          status:(document.body.innerText.match(/وضعیت\\s+([^\\n]+)/)||[])[1]||'',
          form:!!document.querySelector('form [name=action][value=mhc_change_doctor]'),
          current:(document.querySelector('select[name=doctor_id]')||{}).value||'',
          opts:[...document.querySelectorAll('select[name=doctor_id] option')].filter(o=>o.value).map(o=>({v:o.value,t:o.textContent.trim()}))
        })"""
    )
    print("reassign_info", info)
    out = ev(
        """(async () => {
          const form=[...document.querySelectorAll('form')].find(f=>f.querySelector('[name=action][value=mhc_change_doctor]'));
          if(!form) return {ok:false, reason:'no_form'};
          const sel=form.querySelector('select[name=doctor_id]');
          if(!sel||sel.disabled) return {ok:false, reason:'disabled'};
          const before=sel.value;
          const beforeLabel=(sel.selectedOptions[0]||{}).textContent?.trim()||'';
          const other=[...sel.options].find(o=>o.value && o.value!==before);
          if(!other) return {ok:false, reason:'no_other', before};
          sel.value=other.value;
          const body=new URLSearchParams(new FormData(form)).toString();
          const r=await fetch(form.getAttribute('action')||'/wp-admin/admin-post.php',{method:'POST',credentials:'include',headers:{'Content-Type':'application/x-www-form-urlencoded'},body,redirect:'follow'});
          return {ok:true, status:r.status, url:r.url, before, beforeLabel, after:other.value, afterLabel:other.textContent.trim()};
        })()""",
        await_promise=True,
    )
    results["reassign_ab"] = out
    print("reassign_ab", out)
    cid = target.split("course=")[-1].split("&")[0]
    nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses&course={cid}", 2.8)
    dismiss()
    results["reassign_tl"] = ev(
        """([...document.querySelectorAll('.mhc-admin-timeline li')].map(li=>li.innerText.replace(/\\s+/g,' ').trim()).filter(t=>/پزشک|تغییر|تخصیص/.test(t)).slice(0,8))"""
    )
    shot("v3-reassign-ab-1280.png", 1280, 1000, full=True)

    nav(f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=sms", 2)
    after_log = ev(
        """([...document.querySelectorAll('table.widefat tbody tr')].map(tr=>({e:tr.querySelector('code')?.innerText||'',p:tr.cells?.[2]?.innerText||'',b:(tr.cells?.[3]?.innerText||'').replace(/\\s+/g,' ').slice(0,120)})))"""
    ) or []
    results["sms_after"] = after_log[:8]
    results["sms_new"] = after_log[: max(0, len(after_log) - len(before_log) + 4)]
    # Extract doctor A phone from beforeLabel if possible — compare log phones
    results["sms_events_tail"] = [
        x for x in after_log[:12] if x.get("e") in ("doctor_assigned", "patient_doctor_assigned")
    ]
    print("sms_tail", json.dumps(results["sms_events_tail"], ensure_ascii=False, indent=2))

open(os.path.join(OUT, "_v3_evidence.json"), "w", encoding="utf-8").write(
    json.dumps(results, ensure_ascii=False, indent=2)
)
print("WROTE _v3_evidence.json")
ws.close()
print("DONE")
