# Probe patient register failure reason.
import json, sys, time, urllib.request
from websocket import create_connection

sys.stdout.reconfigure(encoding="utf-8", line_buffering=True)
PORT = 9533
BASE = "https://develop.medyarco.com"


def http_json(path):
    with urllib.request.urlopen(f"http://127.0.0.1:{PORT}{path}", timeout=15) as r:
        return json.loads(r.read().decode())


def pick():
    for t in http_json("/json/list"):
        if t.get("type") == "page" and "develop.medyarco.com" in t.get("url", ""):
            return t
    raise SystemExit("no page")


class CDP:
    def __init__(self, ws):
        self.ws = create_connection(ws, timeout=120)
        self.n = 0

    def call(self, method, params=None, timeout=120):
        self.n += 1
        mid = self.n
        self.ws.send(json.dumps({"id": mid, "method": method, "params": params or {}}))
        end = time.time() + timeout
        while time.time() < end:
            data = json.loads(self.ws.recv())
            if data.get("id") == mid:
                if "error" in data:
                    raise RuntimeError(data["error"])
                return data.get("result") or {}
        raise TimeoutError(method)

    def ev(self, expr, await_promise=False):
        p = {"expression": expr, "returnByValue": True}
        if await_promise:
            p["awaitPromise"] = True
        return (self.call("Runtime.evaluate", p).get("result") or {}).get("value")

    def close(self):
        self.ws.close()


def goto(cdp, url):
    cdp.call("Page.enable")
    cdp.call("Page.navigate", {"url": url})
    time.sleep(2.2)


cdp = CDP(pick()["webSocketDebuggerUrl"])
cdp.call("Runtime.enable")
goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-courses")
print("COURSES", cdp.ev("(document.querySelector('.wrap')||{}).innerText?.slice(0,1200)"), flush=True)

goto(cdp, f"{BASE}/bp/DR-W998B/")
goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=signup")
time.sleep(1)
res = cdp.ev(
    """(async () => {
  const form = document.querySelector('form[data-mhc-patient-form]');
  if (!form) return {err:'no form'};
  const prov = form.querySelector('select[name=province]');
  const opt = [...prov.options].find(o => /THR|تهران/i.test(o.value+o.textContent));
  if (opt) { prov.value = opt.value; prov.dispatchEvent(new Event('change',{bubbles:true})); }
  await new Promise(r => setTimeout(r, 1500));
  const city = form.querySelector('select[name=city_id]');
  const copt = [...city.options].find(o => o.value);
  if (copt) city.value = copt.value;
  const ins = form.querySelector('select[name=insurance_base]');
  if (ins && ins.options.length>1) ins.selectedIndex = 1;
  const fd = new FormData(form);
  fd.set('first_name','علی');
  fd.set('last_name','آزمایشی');
  fd.set('national_id','0499370899');
  fd.set('birth_date','1370/01/01');
  fd.set('gender','male');
  fd.set('province', prov.value);
  fd.set('city_id', city.value);
  fd.set('insurance_base', ins.value);
  fd.set('consent','1');
  const entries = {};
  for (const [k,v] of fd.entries()) entries[k]=String(v).slice(0,80);
  const actionUrl = form.getAttribute('action');
  const r = await fetch(actionUrl, {method:'POST', body:fd, credentials:'same-origin', redirect:'manual'});
  const loc = r.headers.get('Location') || r.headers.get('location') || '';
  let text = '';
  try { text = await r.text(); } catch(e) {}
  return {status:r.status, type:r.type, loc, entries, text:text.slice(0,500)};
})()""",
    True,
)
print("REG", json.dumps(res, ensure_ascii=False, indent=2)[:3000], flush=True)
time.sleep(1)
goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=signup")
print("AFTER", cdp.ev("""({note:(document.querySelector('.bp-note')||{}).innerText||'', isPat: document.body.innerText.includes('دورهٔ پایش')||document.body.innerText.includes('پرداخت هزینه'), text:(document.body.innerText||'').slice(0,400)})"""), flush=True)
goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-courses")
print("COURSES2", cdp.ev("(document.querySelector('.wrap')||{}).innerText?.slice(0,1500)"), flush=True)
cdp.close()
