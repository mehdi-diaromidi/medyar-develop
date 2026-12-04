# -*- coding: utf-8 -*-
import json
import re
import time
import urllib.request
from websocket import create_connection

BASE = "https://develop.medyarco.com"
OUT = r"c:\Projects\medyar-develop\docs\bp-club\cursor\reports\PHASE-09"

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
    return (
        call(
            "Runtime.evaluate",
            {"expression": e, "returnByValue": True, "awaitPromise": await_promise},
        ).get("result")
        or {}
    ).get("value")


def nav(url, wait=2.4):
    call("Page.navigate", {"url": url})
    time.sleep(wait)


nav(f"{BASE}/wp-admin/")
who = ev("""document.querySelector('#wp-admin-bar-my-account .display-name, #wpadminbar .display-name')?.innerText || document.body.innerText.slice(0,120)""")
print("who", who)
back = ev("""(document.querySelector('#wp-admin-bar-user-switch-back a, a[href*=\"switch_back\"], a[href*=\"switch_to_olduser\"]')||{}).href||''""")
print("back", back)
if back:
    nav(back, 3.5)
    who = ev("""document.querySelector('#wp-admin-bar-my-account .display-name')?.innerText||''""")
    print("who2", who)

# seed again then open assign queue / active
nav(f"{BASE}/wp-admin/admin.php?page=mhc-clubs")
seed = ev("""(document.querySelector('a[href*=\"mhc_p9_seed_kpi\"]')||{}).href||''""")
if seed:
    nav(seed, 3)

nav(f"{BASE}/wp-admin/admin.php?page=mhc-assign")
assign = ev("""([...document.querySelectorAll('a[href*=\"course=\"]')].map(a=>a.href).slice(0,5))""")
print("assign_links", assign)
href = (assign or [None])[0]
if not href:
    nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses&mhc_st=active")
    html = ev("""document.querySelector('.wrap')?.innerHTML?.slice(0,2500)||''""")
    print("wrap_snip", html[:500])
    m = re.search(r"course=(\\d+)", html or "")
    if m:
        href = f"{BASE}/wp-admin/admin.php?page=mhc-courses&course={m.group(1)}"
print("goto", href)
if not href:
    raise SystemExit("no course")

nav(href)
out = ev(
    """(async () => {
      const form=[...document.querySelectorAll('form')].find(f=>f.querySelector('[name=action][value=mhc_change_doctor]'));
      if(!form) return {ok:false, reason:'no_form', snippet:(document.querySelector('.wrap')?.innerText||'').replace(/\\s+/g,' ').slice(0,500)};
      const sel=form.querySelector('select[name=doctor_id]');
      const before=sel.value;
      const other=[...sel.options].find(o=>o.value && o.value!==before) || [...sel.options].find(o=>o.value);
      if(!other) return {ok:false, reason:'no_other'};
      sel.value=other.value;
      const body=new URLSearchParams(new FormData(form)).toString();
      const r=await fetch(form.getAttribute('action')||'/wp-admin/admin-post.php',{method:'POST',credentials:'include',headers:{'Content-Type':'application/x-www-form-urlencoded'},body,redirect:'follow'});
      return {ok:true, status:r.status, url:r.url, before, after:other.value};
    })()""",
    await_promise=True,
)
print("reassign", out)
cid = href.split("course=")[-1].split("&")[0]
nav(f"{BASE}/wp-admin/admin.php?page=mhc-courses&course={cid}")
timeline = ev("""([...document.querySelectorAll('.mhc-admin-timeline li, .mhc-admin-card li')].slice(0,8).map(li=>li.innerText.replace(/\\s+/g,' ')))""")
print("timeline", timeline)
nav(f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=sms")
sms = ev("""([...document.querySelectorAll('table.widefat tbody tr')].slice(0,12).map(tr=>tr.innerText.replace(/\\s+/g,' ').slice(0,260)))""")
print("sms", json.dumps(sms, ensure_ascii=False, indent=2))
open(OUT + "/_v2_reassign.json", "w", encoding="utf-8").write(
    json.dumps({"reassign": out, "timeline": timeline, "sms": sms, "course": href}, ensure_ascii=False, indent=2)
)
ws.close()
print("DONE")
