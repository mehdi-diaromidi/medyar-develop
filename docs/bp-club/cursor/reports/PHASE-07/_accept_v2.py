# -*- coding: utf-8 -*-
"""Phase-07 v2 acceptance for CHANGES review."""
import base64, json, os, time, urllib.request
from websocket import create_connection

OUT = os.path.dirname(__file__)
PORT = 9533
BASE = "https://develop.medyarco.com"
CID = 12
log = {"shots": [], "checks": {}}

def connect():
    pages = json.loads(urllib.request.urlopen(f"http://127.0.0.1:{PORT}/json/list").read())
    page = [t for t in pages if t.get("type") == "page" and "develop" in t.get("url", "")][0]
    return create_connection(page["webSocketDebuggerUrl"], timeout=240)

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
            return {"_ex": str(res["exceptionDetails"])[:800]}
        return (res.get("result") or {}).get("value")

    def goto(self, url, wait=1.8):
        self.call("Page.navigate", {"url": url})
        time.sleep(wait)
        for _ in range(40):
            if self.ev("document.readyState") in ("interactive", "complete"):
                break
            time.sleep(0.2)

    def seed(self, qs=""):
        url = f"{BASE}/mhc-p7-seed.php?t={int(time.time())}"
        if qs:
            url += "&" + qs
        self.goto(url, 2.0)
        text = self.ev("document.body ? document.body.innerText : ''") or ""
        print("SEED", qs or "reset", text[:600], flush=True)
        return text

    def shot(self, name, w=1440, h=1000, mobile=False, full=True):
        self.call(
            "Emulation.setDeviceMetricsOverride",
            {"width": w, "height": h, "deviceScaleFactor": 1, "mobile": mobile},
        )
        time.sleep(0.35)
        params = {"format": "png", "fromSurface": True}
        if full:
            params["captureBeyondViewport"] = True
        data = base64.b64decode(self.call("Page.captureScreenshot", params)["data"])
        open(os.path.join(OUT, name + ".png"), "wb").write(data)
        log["shots"].append(name)
        print("SHOT", name, len(data), flush=True)

    def pdf(self, name):
        res = self.call(
            "Page.printToPDF",
            {
                "printBackground": True,
                "paperWidth": 8.27,
                "paperHeight": 11.69,
                "marginTop": 0.4,
                "marginBottom": 0.4,
                "marginLeft": 0.4,
                "marginRight": 0.4,
            },
        )
        data = base64.b64decode(res["data"])
        path = os.path.join(OUT, name + ".pdf")
        open(path, "wb").write(data)
        print("PDF", name, len(data), flush=True)
        return path

    def close(self):
        try:
            self.call("Emulation.clearDeviceMetricsOverride")
        except Exception:
            pass
        self.ws.close()

cdp = CDP()

# --- reset ---
log["reset"] = cdp.seed("action=reset")

# --- D-06 UI ---
cdp.goto(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=rx&course={CID}", 2.2)
log["checks"]["d06_ui"] = cdp.ev("""(() => {
  const sels=[...document.querySelectorAll('[data-mhc-rx-drug] select')];
  const labels=[...document.querySelectorAll('[data-mhc-rx-drug] .arp-select, [data-mhc-rx-drug] .mns-select')];
  const icons=document.querySelectorAll('[data-mhc-rx-drug] .arp-field-block__icon, [data-mhc-rx-drug] .mhc-field-ico').length;
  const trash=document.querySelector('[data-mhc-rx-del]');
  const trashBg=trash?getComputedStyle(trash).backgroundColor:'';
  const avgs=[...document.querySelectorAll('.bp-facts b bdi, .bp-facts b')].map(e=>e.innerText.trim());
  const valid=document.querySelector('[data-mhc-rx-valid]');
  const nativeHidden=sels.every(s=>getComputedStyle(s).opacity==='0' || getComputedStyle(s).visibility==='hidden' || s.classList.contains('arp-select-native') || getComputedStyle(s).position==='absolute');
  const doubleText=[...document.querySelectorAll('[data-mhc-rx-drug] .arp-field-block__control--select, [data-mhc-rx-drug] .mns-field-block')].map(el=>el.innerText.replace(/\\s+/g,' ').trim()).filter(t=>/خوراکی\\s*خوراکی|روزی ۱ بار\\s*روزی/.test(t));
  const bmi=/BMI/.test(document.body.innerText||'');
  return {
    title:(document.querySelector('.mns-page-header__title-text')||{}).innerText||'',
    drugs:document.querySelectorAll('[data-mhc-rx-drug]').length,
    selects:sels.length,
    customSelects:labels.length,
    icons,
    trashBg,
    avgs,
    hasJdate:!!(valid&&valid.getAttribute('data-mns-jdate')),
    validVal:valid&&valid.value,
    nativeHidden,
    doubleText,
    bmi,
    suggest:(document.querySelector('#mhc-rx-suggest')||{}).innerHTML||''
  };
})()""")
print("d06_ui", json.dumps(log["checks"]["d06_ui"], ensure_ascii=False)[:900], flush=True)
cdp.shot("v2-D-06-1440", 1440, 1200)
cdp.shot("v2-D-06-375", 375, 900, True)

# datalist after typing Los
cdp.ev("""(() => {
  const i=document.querySelector('[data-f="name_en"]');
  if(!i) return false;
  i.focus(); i.value='Los'; i.dispatchEvent(new Event('input',{bubbles:true}));
  return true;
})()""")
time.sleep(0.4)
cdp.shot("v2-D-06-datalist-1440", 1440, 700)

# Fill + submit via UI
fill = cdp.ev("""(() => {
  const set=(card,f,v)=>{ const el=card.querySelector('[data-f="'+f+'"]'); if(el){ el.value=v; el.dispatchEvent(new Event('input',{bubbles:true})); el.dispatchEvent(new Event('change',{bubbles:true})); }};
  let cards=[...document.querySelectorAll('[data-mhc-rx-drug]')];
  set(cards[0],'name_en','Losartan 50 mg');
  set(cards[0],'name_fa','لوزارتان ۵۰ میلی‌گرم');
  set(cards[0],'dose','50 mg');
  set(cards[0],'duration','۳ ماه · ۹۰ عدد');
  const add=document.querySelector('[data-mhc-rx-add]'); if(add) add.click();
  cards=[...document.querySelectorAll('[data-mhc-rx-drug]')];
  if(cards[1]){ set(cards[1],'name_en','Bisoprolol 5 mg'); set(cards[1],'name_fa','بیسوپرولول'); set(cards[1],'dose','5 mg'); set(cards[1],'duration','۳ ماه · ۹۰ عدد'); }
  const tr=document.querySelector('[data-mhc-rx-tracking]'); if(tr) tr.value='48273';
  const va=document.querySelector('[data-mhc-rx-valid]'); if(va && !va.value) va.value='1405/12/14';
  const msg=document.querySelector('[data-mhc-rx-msg]'); if(msg) msg.value='از فردا صبح لوزارتان را شروع کنید.';
  return {drugs:cards.length, valid:va&&va.value};
})()""")
log["checks"]["fill"] = fill
print("fill", fill, flush=True)
cdp.ev("document.querySelector('[data-mhc-rx-submit]')?.click()")
time.sleep(0.35)
cdp.ev("document.querySelector('[data-mhc-rx-confirm-yes]')?.click()")
time.sleep(3.0)
log["checks"]["after_rx"] = cdp.ev("({url:location.href, text:(document.body.innerText||'').slice(0,240)})")
print("after_rx", log["checks"]["after_rx"], flush=True)

# Immutable second POST
log["checks"]["write_rx_2"] = cdp.ev(
    """
(async () => {
  const root=document.querySelector('[data-mhc-rx-form]') || document.body;
  // navigate may have left form; get nonce from patient/doctor panel
  const pages=['doctor'];
  // try fetch with nonce from cookie session via wp api
  const n=document.querySelector('link[rel="https://api.w.org/"]');
  // get nonce from any mhc root
  let nonce='', base='';
  const probe=document.createElement('div');
  // load doctor course for nonce
  return {note:'see rest_immutable'};
})()
""",
    True,
)

# P-08
cdp.goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", 2.2)
# if still review (UI submit failed), create via seed
body = cdp.ev("document.body.innerText||''") or ""
if "مشاهده" not in body and "نسخه" not in body:
    cdp.seed("action=reset")
    cdp.seed("create=1")
    cdp.goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", 2.2)

log["checks"]["p08"] = cdp.ev("""(() => {
  const card=document.querySelector('.bp-now-card--rx');
  const now=card&&card.querySelector('.bp-now');
  const cs=card?getComputedStyle(card):null;
  const nowCs=now?getComputedStyle(now):null;
  const title=(document.querySelector('.bp-now__title')||{}).innerText||'';
  const rect=card?card.getBoundingClientRect():null;
  const body=document.querySelector('.bp-now__body');
  const bodyRect=body?body.getBoundingClientRect():null;
  return {
    display:cs&&cs.display,
    nowDisplay:nowCs&&nowCs.display,
    title,
    titleNarrow: bodyRect ? bodyRect.width < 180 : null,
    hasBtn:!![...document.querySelectorAll('a,button')].find(a=>/مشاهده/.test(a.innerText||'')),
    start:!!document.querySelector('[data-mhc-phase2-start]'),
    hasIllu:!!document.querySelector('.bp-illu')
  };
})()""")
print("p08", log["checks"]["p08"], flush=True)
cdp.shot("v2-P-08-1440", 1440, 1000)
cdp.shot("v2-P-08-375", 375, 900, True)

# P-09 + print PDF
cdp.goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=rx&course={CID}", 2.0)
log["checks"]["p09"] = cdp.ev("""({
  sheet:!!document.querySelector('.bp-rx'),
  number:(document.querySelector('.bp-rx__meta b')||{}).innerText||'',
  rows:document.querySelectorAll('.bp-rx tbody tr').length
})""")
cdp.shot("v2-P-09-1440", 1440, 1100)
cdp.shot("v2-P-09-375", 375, 900, True)

cdp.goto(f"{BASE}/?mhc_print=rx&course={CID}", 2.0)
log["checks"]["print"] = cdp.ev("""({
  sheet:!!document.querySelector('.bp-rx'),
  number:(document.querySelector('.bp-rx__meta b')||{}).innerText||'',
  digitsFa:/[۰-۹]/.test(document.body.innerText||'')
})""")
cdp.shot("v2-print-rx-1440", 1440, 1100)
try:
    cdp.pdf("v2-print-rx")
except Exception as e:
    log["checks"]["pdf_err"] = str(e)[:200]
    print("PDF_ERR", e, flush=True)

# REST immutable write-rx
cdp.goto(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=course&course={CID}", 2.0)
log["checks"]["rest_immutable"] = cdp.ev(
    f"""
(async () => {{
  const el=[...document.querySelectorAll('[data-mhc-rest-url]')].find(Boolean);
  let base='', nonce='';
  if(el){{ base=el.getAttribute('data-mhc-rest-url'); nonce=el.getAttribute('data-mhc-rest-nonce'); }}
  if(!base && window.wpApiSettings){{ base=wpApiSettings.root+'mhc/v1/'; nonce=wpApiSettings.nonce; }}
  if(!base) return {{ok:false, why:'no rest'}};
  const r=await fetch(base+'doctor/courses/{CID}/write-rx',{{
    method:'POST', credentials:'same-origin',
    headers:{{'Content-Type':'application/json','X-WP-Nonce':nonce, Accept:'application/json'}},
    body: JSON.stringify({{items:[{{name_en:'X',dose:'1',route:'oral',freq:'1d',time:'morning',duration:'1'}}], tracking_code:'1', valid_until:'1405/12/01'}})
  }});
  const text=await r.text();
  let json=null; try{{json=JSON.parse(text)}}catch(e){{}}
  return {{status:r.status, text:text.slice(0,400), json}};
}})()
""",
    True,
)
print("immutable", json.dumps(log["checks"]["rest_immutable"], ensure_ascii=False)[:500], flush=True)

# due_at before/after start hour
log["due_before"] = cdp.seed("action=clock&mode=before&hhmm=08:00")
# ensure prescribed
st = cdp.seed("dump=1")
if "prescribed" not in st and "monitoring" not in st:
    cdp.seed("create=1")
# wipe r2 if any then start
cdp.seed("action=reset")
cdp.seed("create=1")
cdp.seed("action=clock&mode=before&hhmm=08:00")
cdp.goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", 2.0)
start_before = cdp.ev(
    """
(async () => {
  const root=document.querySelector('[data-mhc-phase2]');
  if(!root) return {ok:false,why:'no root'};
  const base=root.getAttribute('data-mhc-rest-url');
  const nonce=root.getAttribute('data-mhc-rest-nonce');
  const cid=root.getAttribute('data-mhc-course-id');
  const r=await fetch(base+'courses/'+cid+'/start-phase2',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':nonce},body:'{}'});
  const text=await r.text(); let json=null; try{json=JSON.parse(text)}catch(e){}
  return {status:r.status, json, text:text.slice(0,300)};
})()
""",
    True,
)
log["checks"]["start_before"] = start_before
print("start_before", start_before, flush=True)
log["dump_before"] = cdp.seed("dump=1&round=2")

# reset and after
cdp.seed("action=reset")
cdp.seed("create=1")
cdp.seed("action=clock&mode=after&hhmm=08:00")
cdp.goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", 2.0)
start_after = cdp.ev(
    """
(async () => {
  const root=document.querySelector('[data-mhc-phase2]');
  if(!root) return {ok:false,why:'no root'};
  const base=root.getAttribute('data-mhc-rest-url');
  const nonce=root.getAttribute('data-mhc-rest-nonce');
  const cid=root.getAttribute('data-mhc-course-id');
  const r=await fetch(base+'courses/'+cid+'/start-phase2',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':nonce},body:'{}'});
  const text=await r.text(); let json=null; try{json=JSON.parse(text)}catch(e){}
  return {status:r.status, json, text:text.slice(0,300)};
})()
""",
    True,
)
log["checks"]["start_after"] = start_after
print("start_after", start_after, flush=True)
log["dump_after"] = cdp.seed("dump=1&round=2")

# open slot + placeholders P-07
cdp.seed("open=1")
cdp.goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", 2.2)
log["checks"]["p07"] = cdp.ev("""({
  placeholders:[...document.querySelectorAll('[data-mhc-f]')].map(i=>({f:i.getAttribute('data-mhc-f'),ph:i.getAttribute('placeholder')})),
  med:!![...document.querySelectorAll('.bp-chip,[data-mhc-state]')].find(c=>/دارو/.test(c.innerText||c.getAttribute('data-mhc-state')||'')),
  badge:(document.querySelector('.bp-badge')||{}).innerText||''
})""")
print("p07", log["checks"]["p07"], flush=True)
cdp.shot("v2-P-07-fields-1440", 1440, 900)
cdp.shot("v2-P-07-r2-1440", 1440, 1000)
cdp.shot("v2-P-07-r2-375", 375, 900, True)

# close r2 → review_after
log["close_r2"] = cdp.seed("action=close_r2")
cdp.goto(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=course&course={CID}", 2.2)
log["checks"]["d05_after"] = cdp.ev("""({
  statusText:(document.body.innerText||'').slice(0,400),
  switch:!!document.querySelector('[data-mhc-round], .bp-round-switch, [data-round]'),
  seen:!!document.querySelector('[data-mhc-seen],[data-mhc-mark-seen]')
})""")
cdp.shot("v2-D-05-review-after-1440", 1440, 1100)

# mark seen
seen = cdp.ev(
    f"""
(async () => {{
  const el=document.querySelector('[data-mhc-rest-url]');
  if(!el) return {{ok:false,why:'no rest'}};
  const base=el.getAttribute('data-mhc-rest-url');
  const nonce=el.getAttribute('data-mhc-rest-nonce');
  const cid=el.getAttribute('data-mhc-course-id') || '{CID}';
  const r=await fetch(base+'doctor/courses/'+cid+'/seen',{{method:'POST',credentials:'same-origin',headers:{{'Content-Type':'application/json','X-WP-Nonce':nonce}},body:'{{}}'}});
  const text=await r.text(); let json=null; try{{json=JSON.parse(text)}}catch(e){{}}
  return {{status:r.status, json, text:text.slice(0,300)}};
}})()
""",
    True,
)
log["checks"]["seen"] = seen
print("seen", seen, flush=True)

cdp.goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", 2.2)
log["checks"]["awaiting"] = cdp.ev("""({
  text:(document.body.innerText||'').includes('پیگیری مدیار') || (document.body.innerText||'').includes('نتیجهٔ دوره'),
  body:(document.body.innerText||'').slice(0,500)
})""")
cdp.shot("v2-awaiting-1440", 1440, 900)
cdp.shot("v2-awaiting-375", 375, 800, True)

# SMS logs
log["sms_decision"] = cdp.seed("action=sms&event=patient_decision_ready")
log["sms_phase2"] = cdp.seed("action=sms&event=doctor_report_phase2")
log["sms_remind"] = cdp.seed("action=force_remind")
log["sms_remind_text"] = cdp.seed("action=sms&event=patient_phase2_reminder")

# Repeat scenario
cdp.seed("action=restore_clock")
cdp.seed("action=set_repeat")
cdp.goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={CID}", 2.2)
log["checks"]["repeat_ui"] = cdp.ev("""({
  text:(document.body.innerText||'').includes('دو روز دیگر'),
  btn:!!document.querySelector('[data-mhc-phase2-start],[data-mhc-repeat-start]')
})""")
cdp.shot("v2-repeat-pending-1440", 1440, 900)
start_rep = cdp.ev(
    """
(async () => {
  const root=document.querySelector('[data-mhc-phase2]');
  if(!root) return {ok:false,why:'no root'};
  const base=root.getAttribute('data-mhc-rest-url');
  const nonce=root.getAttribute('data-mhc-rest-nonce');
  const cid=root.getAttribute('data-mhc-course-id');
  const r=await fetch(base+'courses/'+cid+'/start-repeat',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':nonce},body:'{}'});
  const text=await r.text(); let json=null; try{json=JSON.parse(text)}catch(e){}
  return {status:r.status, json, text:text.slice(0,300)};
})()
""",
    True,
)
log["checks"]["start_repeat"] = start_rep
print("start_repeat", start_rep, flush=True)
log["dump_r1"] = cdp.seed("dump=1&round=r1")
log["close_repeat"] = cdp.seed("action=close_repeat")
cdp.goto(f"{BASE}/bp-club/?mhc_panel=doctor&mhc_page=course&course={CID}", 2.2)
log["checks"]["d05_repeat"] = cdp.ev("""({
  body:(document.body.innerText||'').slice(0,500),
  hasTable:!!document.querySelector('table')
})""")
cdp.shot("v2-D-05-repeat-1440", 1440, 1100)

# ACL
log["acl"] = cdp.seed("action=acl&uid=83")

# restore clock + sms_mode
log["restore"] = cdp.seed("action=restore_clock")
cdp.goto(f"{BASE}/wp-admin/admin.php?page=mhc-settings", 2.0)
log["checks"]["sms_mode"] = cdp.ev("""({
  logOnly:/log_only|فقط.?لاگ/.test(document.body.innerText||''),
  title:document.title
})""")

cdp.close()
open(os.path.join(OUT, "_accept_v2.json"), "w", encoding="utf-8").write(
    json.dumps(log, ensure_ascii=False, indent=2)
)
print("DONE_V2", flush=True)
