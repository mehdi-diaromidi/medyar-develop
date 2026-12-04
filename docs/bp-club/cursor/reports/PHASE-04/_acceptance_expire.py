# Focused expire evidence: close current → new pending → +7d clock → tick → expired.
import base64, json, os, sys, time, urllib.request
from websocket import create_connection

sys.stdout.reconfigure(encoding="utf-8", line_buffering=True)
OUT = os.path.dirname(__file__)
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


def goto(cdp, url, wait=1.5):
    cdp.call("Page.enable")
    cdp.call("Page.navigate", {"url": url})
    end = time.time() + 40
    while time.time() < end:
        if cdp.ev("document.readyState") in ("interactive", "complete"):
            break
        time.sleep(0.3)
    time.sleep(wait)


def shot(cdp, name):
    data = base64.b64decode(
        cdp.call("Page.captureScreenshot", {"format": "png", "fromSurface": True})["data"]
    )
    open(os.path.join(OUT, f"{name}.png"), "wb").write(data)
    print("SHOT", name, len(data), flush=True)


def clock_label(cdp):
    return cdp.ev(
        """({
  exists: !!document.querySelector('details.mns-clock'),
  summary: (document.querySelector('details.mns-clock summary')||{}).innerText||'',
  now: (document.querySelector('.mns-clock__now')||{}).innerText||'',
  shifted: !!document.querySelector('details.mns-clock.is-shifted'),
  buttons: [...document.querySelectorAll('details.mns-clock button[name=do]')].map(b=>b.value)
})"""
    )


def clock_click(cdp, do_value):
    return cdp.ev(
        f"""(() => {{
  const form=document.querySelector('details.mns-clock form');
  if(!form) return {{ok:false, err:'no form'}};
  const d=form.closest('details'); if(d) d.open=true;
  const btn=form.querySelector('button[name="do"][value="{do_value}"]');
  if(!btn) return {{ok:false, err:'no btn', buttons:[...form.querySelectorAll('button[name=do]')].map(b=>b.value)}};
  btn.click();
  return {{ok:true}};
}})()"""
    )


def main():
    cdp = CDP(pick()["webSocketDebuggerUrl"])
    evd = {}
    try:
        cdp.call("Runtime.enable")
        cdp.call(
            "Emulation.setDeviceMetricsOverride",
            {"width": 1440, "height": 900, "deviceScaleFactor": 1, "mobile": False},
        )

        # Close open course if any
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-courses")
        href = cdp.ev(
            "([...document.querySelectorAll('a')].find(a => /[?&]course=\\d+/.test(a.href||'') && /مشاهده|course=/.test(a.outerHTML))||{}).href||''"
        )
        # Prefer newest open: parse table for pending/awaiting/intake
        href = cdp.ev(
            """(() => {
  const rows=[...document.querySelectorAll('table.widefat tbody tr')];
  for (const tr of rows) {
    const t=tr.innerText||'';
    if (/بسته|منقضی|closed|expired/i.test(t)) continue;
    const a=tr.querySelector('a[href*="course="]');
    if (a) return a.href;
  }
  const any=[...document.querySelectorAll('a')].find(a=>/[?&]course=\\d+/.test(a.href||''));
  return any?any.href:'';
})()"""
        )
        print("DETAIL", href, flush=True)
        if href:
            goto(cdp, href)
            closed = cdp.ev(
                """(async () => {
  const form=[...document.querySelectorAll('form')].find(f=>(f.querySelector('input[name=action]')||{}).value==='mhc_dev_close_course');
  if(!form) return {ok:false, text:(document.querySelector('.wrap')||{}).innerText?.slice(0,400)};
  const r=await fetch(form.getAttribute('action'),{method:'POST',body:new FormData(form),credentials:'same-origin',redirect:'follow'});
  return {ok:true,status:r.status,url:r.url};
})()""",
                True,
            )
            print("CLOSE", closed, flush=True)

        # New pending
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=signup")
        re = cdp.ev(
            """(async () => {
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
  fd.set('birth_date','1370/01/01'); fd.set('gender','male'); fd.set('consent','1');
  if(prov) fd.set('province',prov.value); if(city) fd.set('city_id',city.value); if(ins) fd.set('insurance_base',ins.value);
  const r=await fetch(form.getAttribute('action'),{method:'POST',body:fd,credentials:'same-origin',redirect:'follow'});
  return {ok:true,url:r.url};
})()""",
            True,
        )
        print("REOPEN", re, flush=True)
        goto(cdp, (re or {}).get("url") or f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course")
        st = cdp.ev(
            """({badge:(document.querySelector('.bp-badge')||{}).innerText||'',pay:!!document.querySelector('[data-mhc-course-pay]'),cid:(document.querySelector('[data-mhc-course-pay]')||{}).getAttribute?.('data-mhc-course-id')||''})"""
        )
        print("PENDING", st, flush=True)
        shot(cdp, "v5-pending-1440")
        cid = (st or {}).get("cid")

        # Clock on home (always has widget for admin)
        goto(cdp, f"{BASE}/")
        print("CLOCK0", clock_label(cdp), flush=True)
        for i in range(7):
            r = clock_click(cdp, "day")
            print("DAY", i + 1, r, flush=True)
            time.sleep(1.0)
            goto(cdp, f"{BASE}/")  # reload after each submit
            print("CLOCK", i + 1, clock_label(cdp), flush=True)
        shot(cdp, "v5-clock-plus7-1440")
        evd["clock"] = clock_label(cdp)

        # tick
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-courses")
        tick = cdp.ev(
            """(async () => {
  const a=[...document.querySelectorAll('a')].find(x=>/mhc_tick_now|کران/.test((x.textContent||'')+(x.href||'')));
  if(!a) return {ok:false};
  const r=await fetch(a.href,{credentials:'same-origin',redirect:'follow'});
  return {ok:true,status:r.status,url:r.url};
})()""",
            True,
        )
        print("TICK", tick, flush=True)
        goto(cdp, f"{BASE}/bp-club/?mhc_panel=patient&mhc_page=course&course={cid}")
        after = cdp.ev(
            """({badge:(document.querySelector('.bp-badge')||{}).innerText||'',pay:!!document.querySelector('[data-mhc-course-pay]'),lead:(document.querySelector('.mns-page-header__lead')||{}).innerText||'',text:(document.body.innerText||'').slice(0,350)})"""
        )
        print("AFTER", after, flush=True)
        shot(cdp, "v5-course-after-tick-1440")
        goto(cdp, f"{BASE}/wp-admin/admin.php?page=mhc-courses&status=expired")
        # scroll to wrap table
        cdp.ev("document.querySelector('.wrap h1')?.scrollIntoView()")
        shot(cdp, "v5-admin-expired-1440")
        evd["expired_admin"] = cdp.ev(
            "(document.querySelector('.wrap')||{}).innerText?.replace(/\\s+/g,' ').slice(0,1000)"
        )
        print("ADMIN", (evd["expired_admin"] or "")[:600], flush=True)

        # reset clock
        goto(cdp, f"{BASE}/")
        clock_click(cdp, "reset")
        time.sleep(1)
        print("RESET", clock_label(cdp), flush=True)
        shot(cdp, "v5-clock-reset-1440")

        evd.update({"re": re, "pending": st, "tick": tick, "after": after})
        open(os.path.join(OUT, "e2e-evidence-expire.json"), "w", encoding="utf-8").write(
            json.dumps(evd, ensure_ascii=False, indent=2)
        )
        print("DONE_EXPIRE", flush=True)
    finally:
        cdp.close()


if __name__ == "__main__":
    main()
