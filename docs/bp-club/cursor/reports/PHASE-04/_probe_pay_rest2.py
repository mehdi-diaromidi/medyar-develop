import json, time, urllib.request
from websocket import create_connection

PORT = 9533
BASE = "https://develop.medyarco.com"
pages = [t for t in json.loads(urllib.request.urlopen(f"http://127.0.0.1:{PORT}/json/list").read()) if t.get("type") == "page"]
t = next(p for p in pages if "develop.medyarco.com" in p.get("url", ""))
ws = create_connection(t["webSocketDebuggerUrl"], timeout=120)
n = 0

def call(m, p=None, timeout=90):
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

call("Runtime.enable"); call("Page.enable")

def seed(action, extra=""):
    call("Page.navigate", {"url": f"{BASE}/mhc-p4-seed.php?mhc_p4={action}{extra}"})
    time.sleep(1.0)
    return ev("(()=>{try{return JSON.parse(document.body.innerText)}catch(e){return {raw:(document.body.innerText||'').slice(0,600)}}})()")

print("CLOSE1", seed("close_open"))
print("CLOSE2", seed("close_open"))
print("INFO", json.dumps(seed("info"), ensure_ascii=False)[:600])

call("Page.navigate", {"url": BASE + "/bp-club/?mhc_panel=patient&mhc_page=signup"})
time.sleep(1.5)
re = ev("""(async () => {
  const form=document.querySelector('form[data-mhc-patient-form]');
  if(!form) return {ok:false,url:location.href,text:document.body.innerText.slice(0,250)};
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
call("Page.navigate", {"url": (re or {}).get("url") or (BASE + "/bp-club/?mhc_panel=patient&mhc_page=course")})
time.sleep(1.5)
print("STATE", ev("({badge:(document.querySelector('.bp-badge')||{}).innerText||'', pay:!!document.querySelector('[data-mhc-course-pay]'), url:location.href})"))
probe = ev("""(async () => {
  const root=document.querySelector('[data-mhc-course-pay]');
  if(!root) return {err:'no root', text:document.body.innerText.slice(0,300)};
  const base=(root.getAttribute('data-mhc-rest-url')||'').replace(/\\/$/,'');
  const nonce=root.getAttribute('data-mhc-rest-nonce')||'';
  const id=root.getAttribute('data-mhc-course-id');
  async function hit(path, body){
    const r=await fetch(base+path,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':nonce,'Accept':'application/json'},body:JSON.stringify(body||{})});
    const text=await r.text();
    return {status:r.status, ctype:r.headers.get('content-type'), text:text.slice(0,1000)};
  }
  return {
    id, base, nonce: nonce.slice(0,8),
    pay0: await hit('/courses/'+id+'/pay', {wallet_part:0}),
    wall: await hit('/courses/'+id+'/pay-wallet', {amount:1500000}),
    gw: await hit('/courses/'+id+'/pay', {wallet_part:1112000}),
  };
})()""", True)
print(json.dumps(probe, ensure_ascii=False, indent=2)[:5000])
ws.close()
