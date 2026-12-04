# -*- coding: utf-8 -*-
"""Phase-07 acceptance: D-06 / P-08 / P-09 / round2 / SMS log."""
import base64, json, os, time, urllib.request
from websocket import create_connection

OUT = os.path.dirname(__file__)
PORT = 9533
BASE = "https://develop.medyarco.com"
log = {"shots": [], "checks": {}}

def connect():
    pages = json.loads(urllib.request.urlopen(f"http://127.0.0.1:{PORT}/json/list").read())
    page = [t for t in pages if t.get("type") == "page" and "develop" in t.get("url", "")][0]
    return create_connection(page["webSocketDebuggerUrl"], timeout=180)

class CDP:
    def __init__(self):
        self.ws = connect()
        self.n = 0
        self.call("Runtime.enable")
        self.call("Page.enable")

    def call(self, m, p=None):
        self.n += 1
        mid = self.n
        self.ws.send(json.dumps({"id": mid, "method": m, "params": p or {}}))
        while True:
            d = json.loads(self.ws.recv())
            if d.get("id") == mid:
                if "error" in d:
                    raise RuntimeError(d["error"])
                return d.get("result") or {}

    def ev(self, expr, await_promise=False):
        res = self.call(
            "Runtime.evaluate",
            {"expression": expr, "returnByValue": True, "awaitPromise": await_promise},
        )
        if res.get("exceptionDetails"):
            return {"_ex": str(res["exceptionDetails"])[:500]}
        return (res.get("result") or {}).get("value")

    def goto(self, url, wait=1.8):
        self.call("Page.navigate", {"url": url})
        time.sleep(wait)
        for _ in range(30):
            if self.ev("document.readyState") in ("interactive", "complete"):
                break
            time.sleep(0.2)

    def shot(self, name, w, h, mobile=False, full=True):
        self.call(
            "Emulation.setDeviceMetricsOverride",
            {"width": w, "height": h, "deviceScaleFactor": 1, "mobile": mobile},
        )
        time.sleep(0.4)
        params = {"format": "png", "fromSurface": True}
        if full:
            params["captureBeyondViewport"] = True
        data = base64.b64decode(self.call("Page.captureScreenshot", params)["data"])
        open(os.path.join(OUT, name + ".png"), "wb").write(data)
        log["shots"].append(name)
        print("SHOT", name, len(data), flush=True)

    def close(self):
        try:
            self.call("Emulation.clearDeviceMetricsOverride")
        except Exception:
            pass
        self.ws.close()

cdp = CDP()
CID = 12

cdp.goto(f"{BASE}/mhc-p7-seed.php?t={int(time.time())}", 2.2)
seed = cdp.ev("document.body ? document.body.innerText : ''") or ""
print("SEED", seed[:800], flush=True)
log["seed"] = seed

# Doctor → D-06
cdp.goto(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=rx&course={CID}", 2.0)
log["checks"]["d06"] = cdp.ev("""({
  title:(document.querySelector('.mns-page-header__title-text')||{}).innerText||'',
  form:!!document.querySelector('[data-mhc-rx-form]'),
  drugs:document.querySelectorAll('[data-mhc-rx-drug]').length,
  add:!!document.querySelector('[data-mhc-rx-add]'),
  submit:!!document.querySelector('[data-mhc-rx-submit]')
})""")
print("d06", log["checks"]["d06"], flush=True)
cdp.shot("D-06-1440", 1440, 1100, full=True)
cdp.shot("D-06-375", 375, 900, mobile=True, full=True)

# Fill + second drug + submit
fill = cdp.ev("""(() => {
  const root=document.querySelector('[data-mhc-rx-form]');
  if(!root) return {ok:false,why:'no form'};
  const set=(card,f,v)=>{ const el=card.querySelector('[data-f="'+f+'"]'); if(el){ el.value=v; el.dispatchEvent(new Event('input',{bubbles:true})); el.dispatchEvent(new Event('change',{bubbles:true})); }};
  let cards=[...document.querySelectorAll('[data-mhc-rx-drug]')];
  set(cards[0],'name_en','Losartan 50 mg');
  set(cards[0],'name_fa','لوزارتان ۵۰ میلی‌گرم');
  set(cards[0],'dose','50 mg');
  set(cards[0],'duration','۳ ماه · ۹۰ عدد');
  set(cards[0],'note','کنترل فشار خون');
  const add=document.querySelector('[data-mhc-rx-add]');
  if(add) add.click();
  cards=[...document.querySelectorAll('[data-mhc-rx-drug]')];
  if(cards[1]){
    set(cards[1],'name_en','Bisoprolol 5 mg');
    set(cards[1],'name_fa','بیسوپرولول ۵ میلی‌گرم');
    set(cards[1],'dose','5 mg');
    set(cards[1],'duration','۳ ماه · ۹۰ عدد');
    set(cards[1],'note','کنترل ضربان');
  }
  const tr=document.querySelector('[data-mhc-rx-tracking]'); if(tr) tr.value='48273';
  const va=document.querySelector('[data-mhc-rx-valid]'); if(va) va.value='1405/12/14';
  const msg=document.querySelector('[data-mhc-rx-msg]'); if(msg) msg.value='از فردا صبح لوزارتان را شروع کنید.';
  return {ok:true, drugs:cards.length, tracking:tr&&tr.value, valid:va&&va.value};
})()""")
print("fill", fill, flush=True)
log["checks"]["fill"] = fill

# Preview
cdp.ev("""(() => { const b=document.querySelector('[data-mhc-rx-preview]'); if(b) b.click(); return !!b; })()""")
time.sleep(0.5)
cdp.shot("D-06-preview-1440", 1440, 900, full=True)
cdp.ev("""(() => { const d=document.querySelector('[data-mhc-rx-dialog]'); if(d&&d.open) d.close(); return true; })()""")

# Confirm submit
cdp.ev("""(() => { const b=document.querySelector('[data-mhc-rx-submit]'); if(b) b.click(); return !!b; })()""")
time.sleep(0.3)
cdp.ev("""(() => { const b=document.querySelector('[data-mhc-rx-confirm-yes]'); if(b) b.click(); return !!b; })()""")
time.sleep(2.5)
log["checks"]["after_rx"] = cdp.ev("""({ url:location.href, body:(document.body.innerText||'').slice(0,200) })""")
print("after_rx", log["checks"]["after_rx"], flush=True)

# Patient P-08
cdp.goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", 2.2)
log["checks"]["p08"] = cdp.ev("""({
  badge:(document.querySelector('.bp-badge')||{}).innerText||'',
  title:(document.querySelector('.bp-now__title')||{}).innerText||'',
  viewRx:!![...document.querySelectorAll('a')].find(a=>/مشاهدهٔ نسخه|مشاهده نسخه/.test(a.innerText||'')),
  start:!!document.querySelector('[data-mhc-phase2-start]'),
  msg:/پیام پزشک/.test(document.body.innerText||'')
})""")
print("p08", log["checks"]["p08"], flush=True)
cdp.shot("P-08-1440", 1440, 1000, full=True)
cdp.shot("P-08-375", 375, 900, mobile=True, full=True)

# P-09
cdp.goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=rx&course={CID}", 2.0)
log["checks"]["p09"] = cdp.ev("""({
  title:(document.querySelector('.mns-page-header__title-text')||{}).innerText||'',
  sheet:!!document.querySelector('.bp-rx'),
  number:(document.querySelector('.bp-rx__meta b')||{}).innerText||'',
  rows:document.querySelectorAll('.bp-rx tbody tr').length,
  code:(document.querySelector('.bp-rx__code')||{}).innerText||'',
  pdf:!![...document.querySelectorAll('a')].find(a=>/PDF|دانلود/.test(a.innerText||''))
})""")
print("p09", log["checks"]["p09"], flush=True)
cdp.shot("P-09-1440", 1440, 1100, full=True)
cdp.shot("P-09-375", 375, 900, mobile=True, full=True)

# Print rx
cdp.call("Emulation.setDeviceMetricsOverride", {"width": 1440, "height": 1100, "deviceScaleFactor": 1, "mobile": False})
cdp.goto(f"{BASE}/?mhc_print=rx&course={CID}", 2.0)
log["checks"]["print_rx"] = cdp.ev("""({
  sheet:!!document.querySelector('.bp-rx'),
  number:(document.querySelector('.bp-rx__meta b')||{}).innerText||'',
  rows:document.querySelectorAll('.bp-rx tbody tr').length
})""")
print("print_rx", log["checks"]["print_rx"], flush=True)
cdp.shot("print-rx-1440", 1440, 1100, full=True)

# Start phase2 from patient course
cdp.goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", 2.0)
cdp.ev("""(() => { const b=document.querySelector('[data-mhc-phase2-start]'); if(b) b.click(); return !!b; })()""")
time.sleep(0.25)
cdp.ev("""(() => { const b=document.querySelector('[data-mhc-phase2-yes]'); if(b) b.click(); return !!b; })()""")
time.sleep(2.5)
log["checks"]["phase2"] = cdp.ev("""({
  url:location.href,
  badge:(document.querySelector('.bp-badge')||{}).innerText||'',
  medTaken:!![...document.querySelectorAll('.bp-chip')].find(c=>/داروی فشار/.test(c.innerText||'')),
  monitor:!!document.querySelector('[data-mhc-monitor]')
})""")
print("phase2", log["checks"]["phase2"], flush=True)
cdp.shot("P-07-phase2-1440", 1440, 1000, full=True)

# Slot pattern via REST eval (admin cookie may allow; else use seed probe page)
# Quick DB probe through seed-like endpoint: use WP REST if patient session active
slots = cdp.ev("""(() => {
  const root=document.querySelector('[data-mhc-monitor]');
  if(!root) return {ok:false};
  return {
    ok:true,
    chart: JSON.parse(root.getAttribute('data-mhc-chart')||'{}'),
  };
})()""")
log["checks"]["slots_chart"] = slots
print("slots", json.dumps(slots, ensure_ascii=False)[:800] if isinstance(slots, dict) else slots, flush=True)

# Immutability: try D-06 again
cdp.goto(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=rx&course={CID}", 1.8)
log["checks"]["immutable"] = cdp.ev("""({
  form:!!document.querySelector('[data-mhc-rx-form]'),
  msg:(document.body.innerText||'').includes('قابل ویرایش نیست') || (document.body.innerText||'').includes('قبلاً ثبت')
})""")
print("immutable", log["checks"]["immutable"], flush=True)

# SMS log peek via admin if possible
cdp.goto(f"{BASE}/wp-admin/admin.php?page=mhc-settings&tab=sms", 2.0)
log["checks"]["sms_page"] = cdp.ev("""({
  title:document.title||'',
  decision:/decision_ready|نسخه|تصمیم/.test(document.body.innerText||''),
  logOnly:/log_only|فقط.?لاگ/.test(document.body.innerText||'')
})""")
print("sms", log["checks"]["sms_page"], flush=True)

cdp.close()
open(os.path.join(OUT, "_accept.json"), "w", encoding="utf-8").write(json.dumps(log, ensure_ascii=False, indent=2))
print("DONE", flush=True)
