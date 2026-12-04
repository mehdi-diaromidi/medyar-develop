# -*- coding: utf-8 -*-
import json, time, urllib.error, urllib.request
from websocket import create_connection

BASE = "https://develop.medyarco.com"
OUT = r"c:\Projects\medyar-develop\docs\bp-club\cursor\reports\PHASE-09"
pages = json.loads(urllib.request.urlopen("http://127.0.0.1:9533/json/list").read())
cands = [t for t in pages if t.get("type") == "page" and "develop.medyarco.com" in t.get("url", "")]
page = cands[-1]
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

def ev(e):
    return (call("Runtime.evaluate", {"expression": e, "returnByValue": True}).get("result") or {}).get("value")

def nav(url, wait=2.5):
    call("Page.navigate", {"url": url})
    for _ in range(25):
        time.sleep(0.3)
        if ev("document.readyState") == "complete":
            break
    time.sleep(wait)

def cookies():
    jar = call("Network.getAllCookies")
    return "; ".join(f"{c['name']}={c['value']}" for c in (jar.get("cookies") or []) if "medyarco.com" in (c.get("domain") or ""))

def http_post(url, body, cookie):
    req = urllib.request.Request(url, data=body.encode(), method="POST", headers={"Content-Type": "application/x-www-form-urlencoded", "Cookie": cookie, "User-Agent": "MHC"})
    class NoRedir(urllib.request.HTTPRedirectHandler):
        def redirect_request(self, *a, **k):
            return None
    try:
        with urllib.request.build_opener(NoRedir).open(req, timeout=45) as r:
            t = r.read(800).decode("utf-8", "replace")
            return r.status, t
    except urllib.error.HTTPError as e:
        t = e.read(800).decode("utf-8", "replace")
        return e.code, t

def http_get(url, cookie):
    req = urllib.request.Request(url, headers={"Cookie": cookie, "User-Agent": "MHC"}, method="GET")
    class NoRedir(urllib.request.HTTPRedirectHandler):
        def redirect_request(self, *a, **k):
            return None
    try:
        with urllib.request.build_opener(NoRedir).open(req, timeout=45) as r:
            t = r.read(800).decode("utf-8", "replace")
            return r.status, t
    except urllib.error.HTTPError as e:
        t = e.read(800).decode("utf-8", "replace")
        return e.code, t

call("Page.enable"); call("Runtime.enable"); call("Network.enable")
nav(f"{BASE}/wp-admin/")
back = ev("""(document.querySelector('a[href*="switch_to_olduser"]')||{}).href||''""")
if back:
    nav(back, 3)
print("who", ev("document.querySelector('#wp-admin-bar-my-account .display-name')?.innerText||''"))

# switch patient
nav(f"{BASE}/wp-admin/user-edit.php?user_id=83", 2)
sw = ev("""(document.querySelector('a[href*="switch_to_user"]')||{}).href||''""")
print("sw", sw)
nav(sw, 3.5)
print("patient", ev("document.title||location.href"))
ck = cookies()
out = {}
for name, body in [
    ("change_doctor", "action=mhc_change_doctor&course_id=12&doctor_id=1&_wpnonce=x"),
    ("retry", "action=mhc_retry_earning&course_id=12&_wpnonce=x"),
    ("close", "action=mhc_close_course&course_id=12&result=improved&_wpnonce=x"),
    ("doctor_save", "action=mhc_doctor_admin_save&doctor_id=1&_wpnonce=x"),
]:
    st, text = http_post(f"{BASE}/wp-admin/admin-post.php", body, ck)
    title = text.split("<title>",1)[1].split("</title>",1)[0] if "<title>" in text else ""
    # prefer body message
    msg = ""
    for needle in ("اجازه ندارید", "ممنوع", "Are you sure", "نشست منقضی", "Forbidden", "Upstream"):
        if needle in text:
            msg = needle
            break
    out[name] = {"status": st, "title": title[:80], "msg": msg, "snip": text.replace("\n"," ")[:180]}
st, text = http_get(f"{BASE}/wp-admin/admin-post.php?action=mhc_courses_csv&_wpnonce=x", ck)
title = text.split("<title>",1)[1].split("</title>",1)[0] if "<title>" in text else ""
out["csv"] = {"status": st, "title": title[:80], "snip": text.replace("\n"," ")[:180], "msg": "اجازه ندارید" if "اجازه ندارید" in text else ("Upstream" if "Upstream" in text else "")}
print(json.dumps(out, ensure_ascii=False, indent=2))
open(OUT + "/_v2b_sec.json", "w", encoding="utf-8").write(json.dumps(out, ensure_ascii=False, indent=2))
back = ev("""(document.querySelector('a[href*="switch_to_olduser"]')||{}).href||''""")
if back:
    nav(back, 3)
    print("back", ev("document.querySelector('#wp-admin-bar-my-account .display-name')?.innerText||''"))
ws.close()
