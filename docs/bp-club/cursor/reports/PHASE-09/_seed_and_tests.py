# -*- coding: utf-8 -*-
"""Phase-09 v2: KPI check via CDP-evaluated fetch to admin-ajax style pages + security POSTs."""
import json
import os
import re
import time
import urllib.parse
import urllib.request
from http.cookiejar import CookieJar
from websocket import create_connection

OUT = r"c:\Projects\medyar-develop\docs\bp-club\cursor\reports\PHASE-09"
BASE = "https://develop.medyarco.com"
os.makedirs(OUT, exist_ok=True)

# CDP for cookies + UI
pages = json.loads(urllib.request.urlopen("http://127.0.0.1:9533/json/list").read())
page = next(t for t in pages if t.get("type") == "page" and "develop" in t.get("url", ""))
ws = create_connection(page["webSocketDebuggerUrl"], timeout=90)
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


call("Network.enable")
call("Page.navigate", {"url": f"{BASE}/wp-admin/admin.php?page=mhc-clubs"})
time.sleep(2.5)

# Extract cookies from browser for curl-like requests
cookies = ev(
    """(() => document.cookie)()"""
) or ""
print("cookies_len", len(cookies))

# Read KPI numbers from DOM
kpi = ev(
    """(() => [...document.querySelectorAll('.mhc-kpi a')].map(a => ({
      n: a.querySelector('.mhc-kpi__n')?.innerText,
      l: a.querySelector('.mhc-kpi__l')?.innerText,
      sub: a.querySelector('.mhc-kpi__sub')?.innerText || '',
      href: a.getAttribute('href')
    })))()"""
)
print("KPI", json.dumps(kpi, ensure_ascii=False, indent=2))

# Direct DB-ish probe via temporary admin page content is hard; use REST none.
# Fetch paid sum via navigating to courses with paid filter from first KPI revenue link
rev = next((x for x in (kpi or []) if x and "درآمد" in (x.get("l") or "")), None)
print("rev_link", rev)

# Security: get a valid change_doctor form nonce then POST without it
call("Page.navigate", {"url": f"{BASE}/wp-admin/admin.php?page=mhc-courses&course=12"})
time.sleep(2.2)
nonce_info = ev(
    """(() => {
      const f = document.querySelector('form input[name=action][value=mhc_change_doctor]')?.form
        || document.querySelector('form input[value=mhc_retry_earning]')?.form;
      const all = [...document.querySelectorAll('form')].map(form => ({
        action: form.querySelector('[name=action]')?.value,
        nonce: form.querySelector('[name=_wpnonce]')?.value,
        course: form.querySelector('[name=course_id]')?.value
      })).filter(x => x.action);
      return all;
    })()"""
)
print("forms", nonce_info)

results = {"kpi": kpi, "forms": nonce_info, "security": {}}

# Use browser fetch for security tests (same origin, cookies)
sec = ev(
    """(async () => {
      const out = {};
      const post = async (body) => {
        const r = await fetch('/wp-admin/admin-post.php', {
          method: 'POST',
          credentials: 'include',
          headers: {'Content-Type': 'application/x-www-form-urlencoded'},
          body,
          redirect: 'manual'
        });
        return {status: r.status, type: r.type, loc: r.headers.get('location') || ''};
      };
      out.change_doctor_no_nonce = await post('action=mhc_change_doctor&course_id=12&doctor_id=8');
      out.csv_no_nonce = await post('action=mhc_courses_csv');
      out.doctor_save_no_nonce = await post('action=mhc_doctor_admin_save&doctor_id=1');
      out.retry_no_nonce = await post('action=mhc_retry_earning&course_id=12');
      out.close_no_nonce = await post('action=mhc_close_course&course_id=12&result=controlled');
      return out;
    })()""",
    await_promise=True,
)
print("sec_admin", json.dumps(sec, ensure_ascii=False, indent=2))
results["security"]["as_admin_no_nonce"] = sec

# CSV download with nonce from list page
call("Page.navigate", {"url": f"{BASE}/wp-admin/admin.php?page=mhc-courses&status=closed"})
time.sleep(2.2)
csv_url = ev("""(document.querySelector('a[href*=\"mhc_courses_csv\"]')||{}).href || ''""")
print("csv_url", csv_url)
if csv_url:
    csv_body = ev(
        f"""(async () => {{
          const r = await fetch({json.dumps(csv_url)}, {{credentials:'include'}});
          const buf = await r.arrayBuffer();
          const u8 = new Uint8Array(buf.slice(0, 3));
          const text = new TextDecoder('utf-8').decode(buf);
          const lines = text.split(/\\r?\\n/).filter(Boolean);
          return {{
            status: r.status,
            bom: [u8[0],u8[1],u8[2]],
            lines: lines.slice(0, 6),
            rowCount: Math.max(0, lines.length - 1),
            ctype: r.headers.get('content-type')
          }};
        }})()""",
        await_promise=True,
    )
    print("csv", json.dumps(csv_body, ensure_ascii=False, indent=2))
    results["csv"] = csv_body

open(os.path.join(OUT, "_v2_tests.json"), "w", encoding="utf-8").write(
    json.dumps(results, ensure_ascii=False, indent=2)
)
ws.close()
print("DONE")
