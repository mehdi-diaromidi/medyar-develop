import base64, json, os, time, urllib.request
from websocket import create_connection

OUT = os.path.dirname(__file__)
PORT = 9533
BASE = "https://develop.medyarco.com"
SEED = f"{BASE}/mhc-p4-seed-v2.php"

pages = [t for t in json.loads(urllib.request.urlopen(f"http://127.0.0.1:{PORT}/json/list").read()) if t.get("type") == "page"]
t = next(p for p in pages if "develop.medyarco.com" in p.get("url", ""))
ws = create_connection(t["webSocketDebuggerUrl"], timeout=120)
n = 0

def call(m, p=None, timeout=120):
    global n
    n += 1
    mid = n
    ws.send(json.dumps({"id": mid, "method": m, "params": p or {}}))
    end = time.time() + timeout
    while time.time() < end:
        d = json.loads(ws.recv())
        if d.get("id") == mid:
            if "error" in d:
                raise RuntimeError(d["error"])
            return d.get("result") or {}
    raise TimeoutError(m)

def ev(expr, ap=False):
    p = {"expression": expr, "returnByValue": True}
    if ap:
        p["awaitPromise"] = True
    return (call("Runtime.evaluate", p).get("result") or {}).get("value")

def goto(url, wait=1.1):
    call("Page.enable")
    call("Page.navigate", {"url": url})
    end = time.time() + 40
    while time.time() < end:
        if ev("document.readyState") in ("interactive", "complete"):
            break
        time.sleep(0.2)
    time.sleep(wait)

def shot(name):
    data = base64.b64decode(call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"])
    open(os.path.join(OUT, f"{name}.png"), "wb").write(data)
    print("SHOT", name, len(data))

def seed(action, extra=""):
    goto(f"{SEED}?mhc_p4={action}{extra}&t={int(time.time())}")
    return ev("(()=>{try{return JSON.parse(document.body.innerText)}catch(e){return {raw:document.body.innerText.slice(0,500)}}})()")

call("Runtime.enable")
call("Emulation.setDeviceMetricsOverride", {"width": 1440, "height": 900, "deviceScaleFactor": 1, "mobile": False})

# ownership
foreign = seed("make_foreign_course")
print("FOREIGN", foreign)
cid = (foreign or {}).get("course_id")
goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid}")
own = ev("({url:location.href, denied:!!document.querySelector('[data-mhc-ownership=denied]'), text:(document.body.innerText||'').replace(/\\s+/g,' ').slice(0,350)})")
print("OWN", own)
shot("v2r-ownership-1440")

# ensure pending course for split button + double pay
print("CLOSE", seed("close_open"))
goto(f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=signup")
re = ev("""(async () => {
  const form=document.querySelector('form[data-mhc-patient-form]');
  if(!form) return {ok:false,url:location.href};
  const prov=form.querySelector('select[name=province]');
  if(prov){const o=[...prov.options].find(x=>/THR|تهران/i.test(x.value+x.textContent)); if(o){prov.value=o.value;prov.dispatchEvent(new Event('change',{bubbles:true}));}}
  await new Promise(r=>setTimeout(r,1200));
  const city=form.querySelector('select[name=city_id]'); if(city){const o=[...city.options].find(x=>x.value); if(o) city.value=o.value;}
  const ins=form.querySelector('select[name=insurance_base]'); if(ins&&ins.options.length>1) ins.selectedIndex=1;
  const g=form.querySelector('input[name=gender][value=male]'); if(g) g.checked=true;
  const c=form.querySelector('input[name=consent]'); if(c) c.checked=true;
  const fd=new FormData(form);
  fd.set('first_name','علی'); fd.set('last_name','آزمایشی'); fd.set('national_id','0499370899');
  fd.set('birth_date','1370/01/01'); fd.set('gender','male'); fd.set('consent','1');
  if(prov) fd.set('province',prov.value); if(city) fd.set('city_id',city.value); if(ins) fd.set('insurance_base',ins.value);
  const r=await fetch(form.getAttribute('action'),{method:'POST',body:fd,credentials:'same-origin',redirect:'follow'});
  return {ok:true,url:r.url};
})()""", True)
print("REOPEN", re)
goto((re or {}).get("url") or f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
split_ui = ev("""(() => {
  const sw=[...document.querySelectorAll('[data-mhc-wallet-switch]')];
  sw.forEach(s=>{s.checked=true; s.dispatchEvent(new Event('change',{bubbles:true}));});
  const btn=(document.querySelector('[data-mhc-pay-btn] span, [data-mhc-pay-btn]')||{}).innerText||'';
  const note=(document.querySelector('[data-mhc-split-note]')||{}).innerText||'';
  const total=(document.querySelector('[data-mhc-course-pay]')||{}).getAttribute('data-mhc-course-total');
  const wallet=(document.querySelector('[data-mhc-course-pay]')||{}).getAttribute('data-mhc-wallet');
  const split=(document.querySelector('[data-mhc-course-pay]')||{}).getAttribute('data-mhc-split');
  return {btn, note, total, wallet, split};
})()""")
print("SPLIT_BTN", split_ui)
shot("v2r-wallet-split-btn-1440")

race = ev("""(async () => {
  const root=document.querySelector('[data-mhc-course-pay]'); if(!root) return {err:'no root'};
  const base=(root.getAttribute('data-mhc-rest-url')||'').replace(/\\/$/,'');
  const nonce=root.getAttribute('data-mhc-rest-nonce')||'';
  const id=root.getAttribute('data-mhc-course-id');
  const opts={method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':nonce,'Accept':'application/json'},body:JSON.stringify({wallet_part:0})};
  const [a,b]=await Promise.all([
    fetch(base+'/courses/'+id+'/pay',opts).then(async r=>({status:r.status, body:await r.json().catch(()=>null)})),
    fetch(base+'/courses/'+id+'/pay',opts).then(async r=>({status:r.status, body:await r.json().catch(()=>null)}))
  ]);
  const ida=((a.body||{}).data||{}).payment_id; const idb=((b.body||{}).data||{}).payment_id;
  return {a:a.status, b:b.status, payment_id_a:ida, payment_id_b:idb, same: ida===idb, auth_a:((a.body||{}).data||{}).authority, auth_b:((b.body||{}).data||{}).authority};
})()""", True)
print("RACE2", race)
open(os.path.join(OUT, "e2e-evidence-v2-finalbits.json"), "w", encoding="utf-8").write(
    json.dumps({"ownership": own, "foreign": foreign, "split_ui": split_ui, "race": race}, ensure_ascii=False, indent=2)
)

# restore foreign course ownership to user 79 if we changed course 1
# leave closed; cleanup seed state already clean
print("RESTORE_FOREIGN", seed("restore_foreign_course"))
print("CLOSE", seed("close_open"))
print("INFO", json.dumps(seed("info"), ensure_ascii=False)[:400])
ws.close()
print("DONE")
