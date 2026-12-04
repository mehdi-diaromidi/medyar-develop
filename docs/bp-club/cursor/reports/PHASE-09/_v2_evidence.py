# -*- coding: utf-8 -*-
import base64
import json
import os
import time
import urllib.request
from websocket import create_connection

OUT = r"c:\Projects\medyar-develop\docs\bp-club\cursor\reports\PHASE-09"
BASE = "https://develop.medyarco.com"
os.makedirs(OUT, exist_ok=True)

pages = json.loads(urllib.request.urlopen("http://127.0.0.1:9533/json/list").read())
page = next(t for t in pages if t.get("type") == "page" and "develop" in t.get("url", ""))
ws = create_connection(page["webSocketDebuggerUrl"], timeout=120)
n = 0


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


def nav(url, wait=2.3):
    call("Page.navigate", {"url": url})
    time.sleep(wait)


def reconnect():
    global ws, n, page
    try:
        ws.close()
    except Exception:
        pass
    pages = json.loads(urllib.request.urlopen("http://127.0.0.1:9533/json/list").read())
    page = next(t for t in pages if t.get("type") == "page" and "develop" in t.get("url", ""))
    ws = create_connection(page["webSocketDebuggerUrl"], timeout=120)
    n = 0
    call("Page.enable")
    call("Runtime.enable")


def shot(name, w=1280, h=1000, sel=None):
    for attempt in range(2):
        try:
            call(
                "Emulation.setDeviceMetricsOverride",
                {"width": w, "height": h, "deviceScaleFactor": 1, "mobile": w < 800},
            )
            if sel:
                ev(f"document.querySelector({json.dumps(sel)})?.scrollIntoView({{block:'start'}})")
                time.sleep(0.25)
            r = call("Page.captureScreenshot", {"format": "png", "fromSurface": True})
            data = base64.b64decode(r["data"])
            open(os.path.join(OUT, name), "wb").write(data)
            print("SHOT", name, len(data))
            return
        except Exception as ex:
            print("SHOT_RETRY", name, ex)
            reconnect()
            time.sleep(0.5)


results = {}

# Clear MNS notice helper
def clear_notice():
    ev("""(() => { const b=[...document.querySelectorAll('button,a,input')].find(x=>/پاک کردن/.test(x.textContent||x.value||'')); if(b){b.click(); return true;} return false; })()""")
    time.sleep(0.8)


# 1) Seed KPI
nav(f"{BASE}/wp-admin/admin.php?page=mhc-clubs")
clear_notice()
seed = ev("""(document.querySelector('a[href*=\"mhc_p9_seed_kpi\"]')||{}).href||''""")
print("seed", seed)
if seed:
    nav(seed, wait=3.0)
results["after_seed_kpi"] = ev(
    """(() => [...document.querySelectorAll('.mhc-kpi a')].map(a => ({
      n: a.querySelector('.mhc-kpi__n')?.innerText,
      l: a.querySelector('.mhc-kpi__l')?.innerText,
      sub: a.querySelector('.mhc-kpi__sub')?.innerText||'',
      href: a.href
    })))()"""
)
print("KPI", json.dumps(results["after_seed_kpi"], ensure_ascii=False, indent=2))
hint = ev("""document.querySelector('.mhc-hint')?.innerText||''""")
results["kpi_hint"] = hint
print("hint", hint)
shot("v2-dashboard-1280.png", 1280, 1000, ".mhc-kpi")
shot("v2-dashboard-782.png", 782, 1000, ".mhc-kpi")

# 2) Course 12 detail
nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses&course=12")
clear_notice()
results["course12"] = ev(
    """(() => {
      const t = document.querySelector('.wrap')?.innerText || '';
      return {
        hasChart: !!document.querySelector('[data-mhc-chart-bp], .mhc-admin-chart'),
        hasTimeline: t.includes('تایم‌لاین'),
        hasRxCompact: t.includes('مشاهده / چاپ') || t.includes('کد پیگیری'),
        hasArray: /\\bArray\\b/.test(t),
        hasRawThr: t.includes('THR /'),
        doctorDisabled: !!document.querySelector('button[disabled]'),
        cards: document.querySelectorAll('.mhc-admin-card').length
      };
    })()"""
)
print("c12", results["course12"])
shot("v2-course-12-1280.png", 1280, 1100, ".mhc-admin-grid")
shot("v2-course-12-782.png", 782, 1100, ".mhc-admin-grid")

# 3) Courses list + CSV
nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses&status=closed")
clear_notice()
csv_url = ev("""(document.querySelector('a[href*=\"mhc_courses_csv\"]')||{}).href||''""")
results["csv_url"] = csv_url
print("csv_url", csv_url)
if csv_url:
    results["csv"] = ev(
        f"""(async () => {{
          const r = await fetch({json.dumps(csv_url)}, {{credentials:'include'}});
          const buf = await r.arrayBuffer();
          const u8 = new Uint8Array(buf.slice(0,3));
          const text = new TextDecoder('utf-8').decode(buf);
          const lines = text.split(/\\r?\\n/).filter(Boolean);
          return {{ status:r.status, bom:[u8[0],u8[1],u8[2]], lines:lines.slice(0,6), rows:Math.max(0,lines.length-1) }};
        }})()""",
        await_promise=True,
    )
    print("csv", json.dumps(results["csv"], ensure_ascii=False, indent=2))
shot("v2-courses-jalali-1280.png", 1280, 1000, "ul.subsubsub")

# 4) Settings all tabs
tabs = ["general", "schedule", "assign", "sms", "texts", "lists", "health"]
for tab in tabs:
    nav(f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab={tab}")
    clear_notice()
    shot(f"v2-settings-{tab}-1280.png", 1280, 1000, ".nav-tab-wrapper")
shot("v2-settings-sms-782.png", 782, 1000, ".nav-tab-wrapper")

# 5) Security no-nonce (admin session)
results["security_admin"] = ev(
    """(async () => {
      const post = async (body) => {
        const r = await fetch('/wp-admin/admin-post.php', {
          method:'POST', credentials:'include',
          headers:{'Content-Type':'application/x-www-form-urlencoded'},
          body, redirect:'manual'
        });
        return {status:r.status, loc:r.headers.get('location')||''};
      };
      return {
        change_doctor: await post('action=mhc_change_doctor&course_id=12&doctor_id=8'),
        csv: await post('action=mhc_courses_csv'),
        doctor_save: await post('action=mhc_doctor_admin_save&doctor_id=1'),
        retry: await post('action=mhc_retry_earning&course_id=12'),
        close: await post('action=mhc_close_course&course_id=12&result=controlled')
      };
    })()""",
    await_promise=True,
)
print("sec", results["security_admin"])

# 6) Doctor reassign on awaiting_doctor course from seed
nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses&mhc_st=active")
clear_notice()
active_link = ev(
    """(() => {
      const a=[...document.querySelectorAll('.wp-list-table a')].find(x=>/course=/.test(x.href||''));
      return a?a.href:'';
    })()"""
)
print("active_course", active_link)
if active_link:
    nav(active_link)
    clear_notice()
    # pick other doctor and submit
    reassigned = ev(
        """(() => {
          const form=[...document.querySelectorAll('form')].find(f=>f.querySelector('[name=action][value=mhc_change_doctor]'));
          if(!form) return {ok:false, reason:'no_form'};
          const sel=form.querySelector('select[name=doctor_id]');
          const opts=[...sel.options].filter(o=>o.value && o.value!==sel.value);
          if(!opts.length) return {ok:false, reason:'no_other'};
          sel.value=opts[0].value;
          const fd=new FormData(form);
          return {ok:true, doctor:sel.value, action:form.action, body:[...fd.entries()]};
        })()"""
    )
    print("reassign_prep", reassigned)
    if reassigned and reassigned.get("ok"):
        results["reassign"] = ev(
            """(async () => {
              const form=[...document.querySelectorAll('form')].find(f=>f.querySelector('[name=action][value=mhc_change_doctor]'));
              const sel=form.querySelector('select[name=doctor_id]');
              const opts=[...sel.options].filter(o=>o.value);
              // choose a different doctor than current selected
              const cur=sel.value;
              const other=opts.find(o=>o.value!==cur) || opts[0];
              sel.value=other.value;
              const fd=new FormData(form);
              const body=new URLSearchParams(fd).toString();
              const r=await fetch(form.action||'/wp-admin/admin-post.php',{method:'POST',credentials:'include',headers:{'Content-Type':'application/x-www-form-urlencoded'},body,redirect:'follow'});
              return {status:r.status, url:r.url, doctor:other.value};
            })()""",
            await_promise=True,
        )
        print("reassign", results["reassign"])
        time.sleep(1.5)
        nav(active_link if "course=" in active_link else results["reassign"].get("url", active_link))
        results["reassign_ui"] = ev("""document.querySelector('.wrap')?.innerText?.includes('پزشک') && document.querySelector('.notice')?.innerText || document.querySelector('.mhc-admin-timeline')?.innerText?.slice(0,300) || ''""")
        # SMS log
        nav(f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=sms")
        results["sms_log_tail"] = ev(
            """(() => {
              const rows=[...document.querySelectorAll('table.widefat tbody tr')].slice(0,8).map(tr=>tr.innerText.replace(/\\s+/g,' ').slice(0,220));
              return rows;
            })()"""
        )
        print("sms", results["sms_log_tail"])

# 7) Guest (no cookie) security via browser clear? Use fetch with credentials omit
results["security_guest"] = ev(
    """(async () => {
      const post = async (body) => {
        const r = await fetch('/wp-admin/admin-post.php', {
          method:'POST', credentials:'omit',
          headers:{'Content-Type':'application/x-www-form-urlencoded'},
          body, redirect:'manual'
        });
        return {status:r.status, loc:r.headers.get('location')||''};
      };
      return {
        change_doctor: await post('action=mhc_change_doctor&course_id=12&doctor_id=8'),
        csv: await post('action=mhc_courses_csv'),
        doctor_save: await post('action=mhc_doctor_admin_save&doctor_id=1')
      };
    })()""",
    await_promise=True,
)
print("guest", results["security_guest"])

# Try user-switching to patient 83 if link exists
nav(f"{BASE}/wp-admin/user-edit.php?user_id=83")
switch = ev("""(document.querySelector('a[href*=\"user_switching\"], a[href*=\"switch_to_user\"]')||{}).href||''""")
results["switch_link"] = switch
print("switch", switch)
if switch:
    nav(switch, wait=3)
    results["security_patient"] = ev(
        """(async () => {
          const post = async (body) => {
            const r = await fetch('/wp-admin/admin-post.php', {
              method:'POST', credentials:'include',
              headers:{'Content-Type':'application/x-www-form-urlencoded'},
              body, redirect:'manual'
            });
            return {status:r.status, loc:r.headers.get('location')||'', text:(await r.text()).slice(0,180)};
          };
          return {
            change_doctor: await post('action=mhc_change_doctor&course_id=12&doctor_id=8&_wpnonce=fake'),
            csv: await post('action=mhc_courses_csv&_wpnonce=fake'),
            doctor_save: await post('action=mhc_doctor_admin_save&doctor_id=1&_wpnonce=fake')
          };
        })()""",
        await_promise=True,
    )
    print("patient", results["security_patient"])
    # switch back
    back = ev("""(document.querySelector('a[href*=\"switch_back\"], #wp-admin-bar-user-switch-back a')||{}).href||''""")
    if back:
        nav(back, wait=2.5)

open(os.path.join(OUT, "_v2_evidence.json"), "w", encoding="utf-8").write(
    json.dumps(results, ensure_ascii=False, indent=2)
)
ws.close()
print("DONE")
