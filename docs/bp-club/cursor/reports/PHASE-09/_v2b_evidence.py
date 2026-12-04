# -*- coding: utf-8 -*-
"""Phase 09 v2b evidence — reliable CDP waits."""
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
cands = [t for t in pages if t.get("type") == "page" and "develop.medyarco.com" in t.get("url", "")]
page = cands[-1] if cands else next(t for t in pages if t.get("type") == "page")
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
    r = call(
        "Runtime.evaluate",
        {"expression": e, "returnByValue": True, "awaitPromise": await_promise},
    )
    return (r.get("result") or {}).get("value")


def reconnect():
    global ws, n, page
    try:
        ws.close()
    except Exception:
        pass
    pages = json.loads(urllib.request.urlopen("http://127.0.0.1:9533/json/list").read())
    cands = [t for t in pages if t.get("type") == "page" and "develop.medyarco.com" in t.get("url", "")]
    page = cands[-1] if cands else next(t for t in pages if t.get("type") == "page")
    ws = create_connection(page["webSocketDebuggerUrl"], timeout=180)
    n = 0
    call("Page.enable")
    call("Runtime.enable")
    call("Network.enable")


def nav(url, wait=2.0):
    call("Page.navigate", {"url": url})
    for _ in range(30):
        time.sleep(0.35)
        if ev("document.readyState") == "complete":
            break
    time.sleep(wait)
    # dismiss MNS clear if present (don't fail)
    ev(
        """(() => { const b=[...document.querySelectorAll('button,a,input')].find(x=>/پاک کردن/.test(x.textContent||x.value||'')); if(b){b.click(); return true;} return false; })()"""
    )
    time.sleep(0.4)


def shot(name, w=1280, h=900, full=False):
    for attempt in range(3):
        try:
            call(
                "Emulation.setDeviceMetricsOverride",
                {"width": w, "height": h, "deviceScaleFactor": 1, "mobile": w < 900},
            )
            time.sleep(0.4)
            params = {"format": "png", "fromSurface": True}
            if full:
                params["captureBeyondViewport"] = True
            r = call("Page.captureScreenshot", params)
            data = base64.b64decode(r["data"])
            open(os.path.join(OUT, name), "wb").write(data)
            print("SHOT", name, len(data), "full" if full else "vp")
            return
        except Exception as ex:
            print("SHOT_RETRY", name, ex)
            reconnect()
            time.sleep(0.8)


def cookies_header() -> str:
    jar = call("Network.getAllCookies")
    parts = []
    for c in jar.get("cookies") or []:
        dom = c.get("domain") or ""
        if "medyarco.com" in dom:
            parts.append(f"{c['name']}={c['value']}")
    return "; ".join(parts)


def http_post(url, body="", cookie=""):
    req = urllib.request.Request(
        url,
        data=body.encode("utf-8"),
        method="POST",
        headers={
            "Content-Type": "application/x-www-form-urlencoded",
            "Cookie": cookie,
            "User-Agent": "MHC-P9-v2b",
        },
    )

    class NoRedir(urllib.request.HTTPRedirectHandler):
        def redirect_request(self, req, fp, code, msg, headers, newurl):
            return None

    try:
        opener = urllib.request.build_opener(NoRedir)
        with opener.open(req, timeout=45) as resp:
            return {
                "status": resp.status,
                "loc": resp.headers.get("Location", ""),
                "text": resp.read(600).decode("utf-8", "replace"),
            }
    except urllib.error.HTTPError as e:
        return {
            "status": e.code,
            "loc": e.headers.get("Location", ""),
            "text": e.read(600).decode("utf-8", "replace"),
        }
    except Exception as ex:
        return {"status": 0, "loc": "", "text": str(ex)}


def http_get(url, cookie=""):
    req = urllib.request.Request(
        url, headers={"Cookie": cookie, "User-Agent": "MHC-P9-v2b"}, method="GET"
    )

    class NoRedir(urllib.request.HTTPRedirectHandler):
        def redirect_request(self, req, fp, code, msg, headers, newurl):
            return None

    try:
        opener = urllib.request.build_opener(NoRedir)
        with opener.open(req, timeout=60) as resp:
            return {"status": resp.status, "raw": resp.read(), "headers": dict(resp.headers)}
    except urllib.error.HTTPError as e:
        return {"status": e.code, "raw": e.read(), "headers": dict(e.headers)}
    except Exception as ex:
        return {"status": 0, "raw": b"", "headers": {}, "err": str(ex)}


call("Page.enable")
call("Runtime.enable")
call("Network.enable")

# switch back if needed
nav(f"{BASE}/wp-admin/")
who = ev(
    """document.querySelector('#wp-admin-bar-my-account .display-name')?.innerText || ''"""
)
print("who", who)
back = ev(
    """(document.querySelector('#wp-admin-bar-user-switch-back a, a[href*="switch_to_olduser"]')||{}).href||''"""
)
if back:
    nav(back, 3.0)
    print(
        "who2",
        ev("document.querySelector('#wp-admin-bar-my-account .display-name')?.innerText||''"),
    )

# ---------- Dashboard ----------
nav(f"{BASE}/wp-admin/admin.php?page=mhc-clubs", 2.5)
results["has_seed_btn"] = bool(ev("""!!document.querySelector('a[href*="mhc_p9_seed_kpi"]')"""))
results["kpi"] = ev(
    """([...document.querySelectorAll('.mhc-kpi a')].map(a=>({n:a.querySelector('.mhc-kpi__n')?.innerText,l:a.querySelector('.mhc-kpi__l')?.innerText,sub:a.querySelector('.mhc-kpi__sub')?.innerText||'',href:a.href})))"""
)
results["kpi_hint"] = ev("""document.querySelector('.mhc-hint')?.innerText?.replace(/\\s+/g,' ').trim()||''""")
print("KPI", json.dumps(results["kpi"], ensure_ascii=False, indent=2))
print("seed_btn", results["has_seed_btn"])
shot("v2b-dashboard-1280.png", 1280, 900)

# ---------- Health SQL ----------
nav(f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=health", 2.2)
results["health_sql"] = ev(
    """([...document.querySelectorAll('table.widefat tbody tr')].map(tr=>tr.innerText.replace(/\\s+/g,' ').trim()).filter(t=>/SUM|بازه|paid|ساعت|کران|KPI/.test(t)))"""
)
print("health", results["health_sql"])
shot("v2b-settings-health-1280.png", 1280, 1100)

# ---------- Courses list ----------
nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses", 2.5)
results["has_tick_btn"] = bool(
    ev("""!![...document.querySelectorAll('a,button')].find(el=>/mhc_tick|اجرای فوری کران/.test((el.textContent||'')+(el.href||'')))""")
)
results["list_all"] = ev(
    """({
      rows: [...document.querySelectorAll('.wp-list-table tbody tr')].map(tr=>tr.innerText.replace(/\\s+/g,' ').trim()).filter(Boolean).slice(0,8),
      rowCount: [...document.querySelectorAll('.wp-list-table tbody tr')].filter(tr=>tr.querySelector('td') && !tr.classList.contains('no-items')).length,
      links: [...document.querySelectorAll('.wp-list-table a[href*="course="]')].map(a=>a.href).slice(0,5),
      pagination: document.querySelector('.tablenav-pages .displaying-num')?.innerText||'',
      filters: [...document.querySelectorAll('.mhc-filters select, .mhc-filters input, .mhc-filters .button, .mhc-filters label')].map(el=>(el.tagName+':'+(el.innerText||el.value||el.placeholder||'').replace(/\\s+/g,' ').slice(0,48))).slice(0,14),
      csv: (document.querySelector('a.page-title-action[href*="mhc_courses_csv"], a[href*="mhc_courses_csv"]')||{}).href||'',
      reset: !![...document.querySelectorAll('a')].find(a=>/حذف همه فیلترها/.test(a.textContent||''))
    })"""
)
print("list_all", json.dumps(results["list_all"], ensure_ascii=False, indent=2))
print("tick_btn", results["has_tick_btn"])
shot("v2b-courses-list-1280.png", 1280, 1000)

# ---------- Jalali Azar filter ----------
nav(
    f"{BASE}/wp-admin/admin.php?page=mhc-courses&mhc_paid_from=1405/09/01&mhc_paid_to=1405/09/30",
    2.8,
)
results["list_azar"] = ev(
    """({
      rows: [...document.querySelectorAll('.wp-list-table tbody tr')].map(tr=>tr.innerText.replace(/\\s+/g,' ').trim()).filter(tr=>tr && !/موردی پیدا نشد|no items/i.test(tr)),
      rowCount: [...document.querySelectorAll('.wp-list-table tbody tr')].filter(tr=>tr.querySelector('td') && !tr.classList.contains('no-items')).length,
      pagination: document.querySelector('.tablenav-pages .displaying-num')?.innerText||'',
      paidFrom: document.querySelector('[name=mhc_paid_from]')?.value||'',
      paidTo: document.querySelector('[name=mhc_paid_to]')?.value||'',
      reset: !![...document.querySelectorAll('a')].find(a=>/حذف همه فیلترها/.test(a.textContent||'')),
      csv: (document.querySelector('a.page-title-action[href*="mhc_courses_csv"], a[href*="mhc_courses_csv"]')||{}).href||'',
      filterLayout: getComputedStyle(document.querySelector('.mhc-filters')||document.body).display
    })"""
)
print("list_azar", json.dumps(results["list_azar"], ensure_ascii=False, indent=2))
shot("v2b-courses-jalali-1280.png", 1280, 1000)

cookie = cookies_header()
csv_url = (results.get("list_azar") or {}).get("csv") or ""
if csv_url:
    csv = http_get(csv_url, cookie)
    raw = csv.get("raw") or b""
    try:
        text = raw.decode("utf-8-sig")
    except Exception:
        text = raw.decode("utf-8", "replace")
    lines = [ln for ln in text.splitlines() if ln.strip()]
    results["csv"] = {
        "status": csv.get("status"),
        "bom": list(raw[:3]),
        "lines_head": lines[:6],
        "rows": max(0, len(lines) - 1),
        "url": csv_url,
    }
    print("csv", json.dumps(results["csv"], ensure_ascii=False, indent=2))

# ---------- Course 12 fullpage ----------
nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses&course=12", 3.0)
results["course12"] = ev(
    """({
      hasChart: !!document.querySelector('.mhc-admin-chart,[data-mhc-chart]'),
      hasTimeline: !!document.querySelector('.mhc-admin-timeline'),
      hasRxCompact: /کد پیگیری|مشاهده|چاپ|خلاصه/.test(document.body.innerText),
      hasArray: /\\bArray\\b/.test(document.body.innerText),
      hasRawThr: /\\bTHR\\b/.test(document.body.innerText),
      doctorDisabled: !!(document.querySelector('select[name=doctor_id]')||{}).disabled || /پس از شروع پایش|قابل تغییر نیست/.test(document.body.innerText),
      cards: document.querySelectorAll('.mhc-admin-card').length,
      timeline: [...document.querySelectorAll('.mhc-admin-timeline li')].slice(0,10).map(li=>li.innerText.replace(/\\s+/g,' ').slice(0,140))
    })"""
)
print("course12", json.dumps(results["course12"], ensure_ascii=False, indent=2))
shot("v2b-course-12-1280-full.png", 1280, 900, full=True)
shot("v2b-course-12-782-full.png", 782, 900, full=True)

# ---------- Settings tabs ----------
for key in ("general", "schedule", "assign", "sms", "texts", "lists", "health"):
    nav(f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab={key}", 1.8)
    shot(f"v2b-settings-{key}-1280.png", 1280, 1000)
nav(f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=sms", 1.8)
results["sms_mode"] = ev("""(document.querySelector('#mhc_sms_mode')?.value)||''""")
shot("v2b-settings-sms-782.png", 782, 1000)

# ---------- ParseError ----------
nav(f"{BASE}/wp-admin/", 2.0)
results["mns_parse"] = ev(
    """(() => {
      const t = document.body.innerText;
      const lines = t.split(/\\n+/).map(s=>s.trim()).filter(s=>/ParseError|Failed opening|Class '/.test(s)).slice(0,12);
      return {lines, count: lines.length};
    })()"""
)
print("parse", json.dumps(results["mns_parse"], ensure_ascii=False, indent=2))

# ---------- Security admin no nonce ----------
cookie = cookies_header()
sec = {}
for action, body in [
    ("change_doctor", "action=mhc_change_doctor&course_id=12&doctor_id=1"),
    ("csv", ""),
    ("doctor_save", "action=mhc_doctor_admin_save&doctor_id=1"),
    ("retry", "action=mhc_retry_earning&course_id=12"),
    ("close", "action=mhc_close_course&course_id=12&result=improved"),
]:
    if action == "csv":
        r = http_get(f"{BASE}/wp-admin/admin-post.php?action=mhc_courses_csv", cookie)
        sec[action] = {
            "status": r["status"],
            "text": (r.get("raw") or b"")[:350].decode("utf-8", "replace"),
        }
    else:
        r = http_post(f"{BASE}/wp-admin/admin-post.php", body, cookie)
        sec[action] = {"status": r["status"], "text": (r.get("text") or "")[:350]}
results["security_admin_no_nonce"] = sec
print("sec_admin", {k: v["status"] for k, v in sec.items()})

# ---------- Patient uid=83 ----------
nav(f"{BASE}/wp-admin/user-edit.php?user_id=83", 2.2)
switch = ev("""(document.querySelector('a[href*="switch_to_user"]')||{}).href||''""")
print("switch", switch)
results["switch_link"] = switch
if switch:
    nav(switch, 3.5)
    results["patient_who"] = ev(
        """document.querySelector('#wp-admin-bar-my-account .display-name')?.innerText || document.title || location.href"""
    )
    cookie_p = cookies_header()
    sec_p = {}
    for action, body in [
        ("change_doctor", "action=mhc_change_doctor&course_id=12&doctor_id=1&_wpnonce=x"),
        ("csv", ""),
        ("doctor_save", "action=mhc_doctor_admin_save&doctor_id=1&_wpnonce=x"),
        ("retry", "action=mhc_retry_earning&course_id=12&_wpnonce=x"),
        ("close", "action=mhc_close_course&course_id=12&result=improved&_wpnonce=x"),
    ]:
        if action == "csv":
            r = http_get(
                f"{BASE}/wp-admin/admin-post.php?action=mhc_courses_csv&_wpnonce=x", cookie_p
            )
            body_txt = (r.get("raw") or b"")[:500].decode("utf-8", "replace")
            title = ""
            if "<title>" in body_txt:
                title = body_txt.split("<title>", 1)[1].split("</title>", 1)[0]
            sec_p[action] = {"status": r["status"], "title": title, "text": body_txt[:300]}
        else:
            r = http_post(f"{BASE}/wp-admin/admin-post.php", body, cookie_p)
            title = ""
            t = r.get("text") or ""
            if "<title>" in t:
                title = t.split("<title>", 1)[1].split("</title>", 1)[0]
            sec_p[action] = {"status": r["status"], "title": title, "text": t[:300]}
    results["security_patient"] = sec_p
    print("sec_patient", {k: (v["status"], v.get("title", "")[:60]) for k, v in sec_p.items()})
    back = ev(
        """(document.querySelector('#wp-admin-bar-user-switch-back a, a[href*="switch_to_olduser"]')||{}).href||''"""
    )
    if back:
        nav(back, 3.5)
        print(
            "back_who",
            ev("document.querySelector('#wp-admin-bar-my-account .display-name')?.innerText||''"),
        )

# ---------- Reassign ----------
nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses&status=awaiting_doctor", 2.5)
awaiting = ev("""([...document.querySelectorAll('.wp-list-table a[href*="course="]')].map(a=>a.href).slice(0,5))""")
print("awaiting", awaiting)
href = (awaiting or [None])[0]
if not href:
    nav(f"{BASE}/wp-admin/admin.php?page=mhc-assign", 2.2)
    awaiting = ev("""([...document.querySelectorAll('a[href*="course="]')].map(a=>a.href).slice(0,5))""")
    href = (awaiting or [None])[0]
print("reassign_target", href)
if href:
    nav(href, 2.8)
    out = ev(
        """(async () => {
          const form=[...document.querySelectorAll('form')].find(f=>f.querySelector('[name=action][value=mhc_change_doctor]'));
          if(!form) return {ok:false, reason:'no_form', snippet:(document.querySelector('.wrap')?.innerText||'').replace(/\\s+/g,' ').slice(0,400)};
          const sel=form.querySelector('select[name=doctor_id]');
          if(!sel) return {ok:false, reason:'no_select'};
          if(sel.disabled) return {ok:false, reason:'disabled'};
          const before=sel.value;
          const other=[...sel.options].find(o=>o.value && o.value!==before);
          if(!other) return {ok:false, reason:'no_other', before, opts:[...sel.options].map(o=>({v:o.value,t:o.textContent.trim()}))};
          sel.value=other.value;
          const body=new URLSearchParams(new FormData(form)).toString();
          const r=await fetch(form.getAttribute('action')||'/wp-admin/admin-post.php',{method:'POST',credentials:'include',headers:{'Content-Type':'application/x-www-form-urlencoded'},body,redirect:'follow'});
          return {ok:true, status:r.status, url:r.url, before, after:other.value, label:other.textContent.trim()};
        })()""",
        await_promise=True,
    )
    results["reassign"] = out
    print("reassign", out)
    cid = href.split("course=")[-1].split("&")[0]
    nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses&course={cid}", 2.8)
    results["reassign_timeline"] = ev(
        """([...document.querySelectorAll('.mhc-admin-timeline li')].map(li=>li.innerText.replace(/\\s+/g,' ').trim()).filter(t=>/پزشک|تخصیص|doctor|تغییر|awaiting|intake/.test(t)).slice(0,12))"""
    )
    # broader audit text
    results["reassign_audit"] = ev(
        """([...document.querySelectorAll('.mhc-admin-timeline li, .mhc-admin-card')].map(el=>el.innerText.replace(/\\s+/g,' ').trim()).filter(t=>/doctor|پزشک|course_doctor|تخصیص/.test(t)).slice(0,15))"""
    )
    shot("v2b-reassign-course-1280.png", 1280, 1000, full=True)

# SMS log — settings or club log via health/sms page body
nav(f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=sms", 2.0)
results["sms_log"] = ev(
    """(document.body.innerText.match(/(?:doctor_assigned|patient_doctor_assigned)[^\\n]{0,160}/g)||[]).slice(0,8)"""
)
# Try MHC log option via direct scan of recent admin notices / custom table
if not results["sms_log"]:
    # look for log table rows
    results["sms_log"] = ev(
        """([...document.querySelectorAll('table tr, pre, code, .notice')].map(el=>el.innerText.replace(/\\s+/g,' ').trim()).filter(t=>/doctor_assigned|patient_doctor_assigned|تخصیص پزشک/.test(t)).slice(0,10))"""
    )
print("sms_log", results["sms_log"])

# Also try reading via club SMS send log if exposed under settings health or a known page
nav(f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=health", 1.8)
results["sms_mode_label"] = ev(
    """([...document.querySelectorAll('table.widefat tbody tr')].map(tr=>tr.innerText.replace(/\\s+/g,' ')).find(t=>/پیامک|sms/i.test(t))||'')"""
)

open(os.path.join(OUT, "_v2b_evidence.json"), "w", encoding="utf-8").write(
    json.dumps(results, ensure_ascii=False, indent=2)
)
print("WROTE _v2b_evidence.json keys=", list(results.keys()))
ws.close()
print("DONE")
