# -*- coding: utf-8 -*-
import json, time, base64, os, urllib.request
from websocket import create_connection
BASE='https://develop.medyarco.com'
OUT=r'c:\Projects\medyar-develop\docs\bp-club\cursor\reports\PHASE-10'
os.makedirs(OUT, exist_ok=True)
pages=json.loads(urllib.request.urlopen('http://127.0.0.1:9533/json/list').read())
page=[t for t in pages if t.get('type')=='page' and 'develop.medyarco.com' in t.get('url','')][-1]
ws=create_connection(page['webSocketDebuggerUrl'], timeout=180)
n=0
LOG={}

def call(m,p=None):
 global n
 n+=1
 ws.send(json.dumps({'id':n,'method':m,'params':p or {}}))
 while True:
  d=json.loads(ws.recv())
  if d.get('id')==n:
   if 'error' in d: raise RuntimeError(d['error'])
   return d.get('result') or {}

def ev(e,ap=False):
 r=call('Runtime.evaluate',{'expression':e,'returnByValue':True,'awaitPromise':ap})
 if r.get('exceptionDetails'): return {'_ex':str(r['exceptionDetails'])[:300]}
 return (r.get('result') or {}).get('value')
def nav(url,w=1.8):
 call('Page.navigate',{'url':url})
 for _ in range(40):
  time.sleep(0.25)
  if ev('document.readyState') in ('interactive','complete'): break
 time.sleep(w)
def shot(name,w=1440,h=1000,full=True):
 call('Emulation.setDeviceMetricsOverride',{'width':w,'height':h,'deviceScaleFactor':1,'mobile':w<=500})
 p={'format':'png','fromSurface':True}
 if full: p['captureBeyondViewport']=True
 b=base64.b64decode(call('Page.captureScreenshot',p)['data'])
 open(os.path.join(OUT,name+'.png'),'wb').write(b)
 print('SHOT',name,len(b),flush=True)
def note(k,v):
 LOG[k]=v
 print(k,json.dumps(v,ensure_ascii=False)[:700],flush=True)

def switch_back():
 href=ev("(document.querySelector('a[href*=\"switch_to_olduser\"],a[href*=\"switch_back\"]')||{}).href||''")
 if href:
  nav(href,2)
  return True
 nav(BASE+'/wp-admin/',1.2)
 href=ev("(document.querySelector('a[href*=\"switch_to_olduser\"],a[href*=\"switch_back\"]')||{}).href||''")
 if href:
  nav(href,2)
  return True
 return False

def switch_to(uid):
 switch_back()
 nav(BASE+f'/wp-admin/user-edit.php?user_id={uid}',1.6)
 href=ev("(document.querySelector('a[href*=\"switch_to_user\"]')||{}).href||''")
 note(f'sw_{uid}',href)
 if not href: return False
 nav(href,2.4)
 return True

def admin_tick():
 switch_back(); nav(BASE+'/wp-admin/admin.php?page=mhc-settings',1.2)
 return ev("""(async()=>{const a=[...document.querySelectorAll('a')].find(x=>/mhc_tick_now/.test(x.href||'')); if(!a) return {ok:false}; const r=await fetch(a.href,{credentials:'same-origin',redirect:'follow'}); return {ok:true,status:r.status};})()""",True)

def admin_clock(op,t=1):
 switch_back(); nav(BASE+'/wp-admin/admin.php?page=mhc-courses',1.0)
 return ev(f"""(async()=>{{const f=document.querySelector('details.mns-clock form'); if(!f) return {{ok:false}}; f.closest('details').open=true; for(let i=0;i<{t};i++){{const fd=new FormData(f); fd.set('do','{op}'); await fetch(f.action,{{method:'POST',body:fd,credentials:'same-origin',redirect:'manual'}});}} return {{ok:true}};}})()""",True)

call('Runtime.enable'); call('Page.enable'); call('Network.enable')
nav(BASE+'/wp-admin/admin.php?page=mhc-courses',1.8)
note('admin',ev("({user:(document.querySelector('#wpadminbar .display-name')||{}).innerText||'',url:location.href,login:!!document.querySelector('#loginform')})"))
shot('v2b-admin-courses-1440',1280,900,False)

# ids
nav(BASE+'/wp-admin/users.php?s=علی+آزمایشی',1.6)
pat_uid=ev("(+((document.querySelector('tr[id^=\"user-\"]')||{}).id||'').replace('user-',''))") or 79
nav(BASE+'/wp-admin/users.php?s=مهدی+تست',1.6)
doc_uid=ev("(+((document.querySelector('tr[id^=\"user-\"]')||{}).id||'').replace('user-',''))") or 1547
note('uids',{'patient':pat_uid,'doctor':doc_uid})

# scenario A
assert switch_to(int(pat_uid))
nav(BASE+'/bp-club/?mhc_panel=patient&mhc_page=courses',1.6)
a_new=ev("""(async()=>{const n=(window.mhcClub&&mhcClub.restNonce)||''; const r=await fetch('/wp-json/mhc/v1/courses/new',{method:'POST',credentials:'same-origin',headers:{'X-WP-Nonce':n,'Content-Type':'application/json'},body:JSON.stringify({same_doctor:true})}); const t=await r.text(); let j=null; try{j=JSON.parse(t)}catch(e){} return {status:r.status,body:j||t.slice(0,180),nonce:!!n};})()""",True)
note('A_NEW',a_new)
a_cid=(a_new.get('body',{}) or {}).get('course_id') if isinstance(a_new.get('body'),dict) else 44
nav(BASE+f'/bp-club/?mhc_panel=patient&mhc_page=course&course={a_cid}',1.6)
shot('P-04-1440-v2'); shot('P-04-375-v2',375,812)
a_pay=ev(f"""(async()=>{{const n=(window.mhcClub&&mhcClub.restNonce)||''; let r=await fetch('/wp-json/mhc/v1/courses/{a_cid}/pay-test',{{method:'POST',credentials:'same-origin',headers:{{'X-WP-Nonce':n,'Content-Type':'application/json'}},body:'{{}}'}}); if(r.status>=400) r=await fetch('/wp-json/mhc/v1/courses/{a_cid}/pay-wallet',{{method:'POST',credentials:'same-origin',headers:{{'X-WP-Nonce':n,'Content-Type':'application/json'}},body:'{{}}'}}); return {{status:r.status,text:(await r.text()).slice(0,180)}};}})()""",True)
note('A_PAY',a_pay)
# intake/schedule/monitor from existing course if pay failed
for _ in range(1):
 nav(BASE+f'/bp-club/?mhc_panel=patient&mhc_page=course&course={a_cid}',1.4)
 ev("""(async()=>{const i=document.querySelector('[data-mhc-intake-submit]'); if(i){document.querySelectorAll('input[type=number],input[data-mhc-f]').forEach(el=>{if(!el.value)el.value='120'}); const h=document.querySelector('[data-mhc-f=height]'); if(h) h.value='175'; const w=document.querySelector('[data-mhc-f=weight]'); if(w) w.value='80'; i.click(); await new Promise(r=>setTimeout(r,1800));} const s=document.querySelector('[data-mhc-schedule-submit]'); if(s){s.click(); await new Promise(r=>setTimeout(r,1800));} return true;})()""",True)
nav(BASE+f'/bp-club/?mhc_panel=patient&mhc_page=course&course={a_cid}',1.5)
shot('P-06-1440-v2')
admin_clock('reset',1); admin_clock('day',1); admin_clock('hour_back',7); admin_tick()
for i in range(10):
 nav(BASE+f'/bp-club/?mhc_panel=patient&mhc_page=course&course={a_cid}',1.2)
 st=ev("({r:!!document.querySelector('[data-mhc-record-card]'),rev:/پایش تمام|برای پزشک|آماده بررسی/.test(document.body.innerText||'')})")
 note(f'MON{i}',st)
 if st.get('rev'): break
 if st.get('r'):
  ev("""(async()=>{const c=document.querySelector('[data-mhc-record-card]'); const set=(k,v)=>{const e=c.querySelector('[data-mhc-f="'+k+'"]'); if(e)e.value=v}; set('r_sys','142');set('r_dia','92');set('l_sys','138');set('l_dia','88');set('pulse','78'); const st=c.querySelector('[data-mhc-chips="states"] .bp-chip'); if(st) st.click(); const sy=c.querySelector('[data-value="none"]')||c.querySelector('[data-mhc-chips="symptoms"] .bp-chip'); if(sy) sy.click(); c.querySelector('[data-mhc-record-submit]').click(); await new Promise(r=>setTimeout(r,1500)); return true;})()""",True)
  admin_clock('hour',4); admin_tick()
 else:
  admin_clock('hour',2); admin_tick()
nav(BASE+f'/bp-club/?mhc_panel=patient&mhc_page=course&course={a_cid}',1.4)
shot('P-07-1440-v2'); shot('P-07-375-v2',375,812)

# doctor
switch_to(int(doc_uid))
nav(BASE+f'/bp-club/?mhc_panel=doctor&mhc_page=course&course={a_cid}',1.6)
shot('D-05-1440-v2'); shot('D-05-375-v2',375,812)
nav(BASE+f'/bp-club/?mhc_panel=doctor&mhc_page=rx&course={a_cid}',1.6)
shot('D-06-1440-v2'); shot('D-06-375-v2',375,812)
rx=ev("""(async()=>{if(!document.querySelector('[data-mhc-rx-submit]')) return {ok:false}; const tr=document.querySelector('[data-mhc-rx-tracking]'); if(tr) tr.value='MDY-1405-100113'; const nm=document.querySelector('[data-mhc-rx-drug] input[type=text]'); if(nm&&!nm.value) nm.value='Amlodipine'; document.querySelectorAll('[data-mhc-rx-drug] select').forEach(s=>{if(!s.value&&s.options.length>1)s.selectedIndex=1;}); document.querySelector('[data-mhc-rx-submit]').click(); await new Promise(r=>setTimeout(r,600)); const y=document.querySelector('[data-mhc-rx-confirm-yes]'); if(y){y.click(); await new Promise(r=>setTimeout(r,1800));} return {ok:true};})()""",True)
note('RX',rx)

# patient rx/closed
switch_to(int(pat_uid))
nav(BASE+f'/bp-club/?mhc_panel=patient&mhc_page=course&course={a_cid}',1.5); shot('P-08-1440-v2')
nav(BASE+f'/bp-club/?mhc_panel=patient&mhc_page=rx&course={a_cid}',1.5); shot('P-09-1440-v2')
# close admin
switch_back(); nav(BASE+f'/wp-admin/admin.php?page=mhc-courses&course={a_cid}',1.6)
close=ev("""(async()=>{const f=[...document.querySelectorAll('form')].find(x=>/mhc_close_course/.test((x.querySelector('input[name=action]')||{}).value||'')); if(!f) return {ok:false}; const s=f.querySelector('select[name=result]'); if(s){const o=[...s.options].find(x=>/improved|بهبود/.test(x.value+x.textContent)); if(o) s.value=o.value;} const r=await fetch(f.action,{method:'POST',body:new FormData(f),credentials:'same-origin',redirect:'follow'}); return {ok:true,status:r.status};})()""",True)
note('CLOSE',close)
shot('admin-course-close-v2',1280,900,False)
switch_to(int(pat_uid)); nav(BASE+f'/bp-club/?mhc_panel=patient&mhc_page=course&course={a_cid}',1.5); shot('P-11-1440-v2')

# scenario C
nav(BASE+'/bp-club/?mhc_panel=patient&mhc_page=courses',1.4)
c_new=ev("""(async()=>{const n=(window.mhcClub&&mhcClub.restNonce)||''; const r=await fetch('/wp-json/mhc/v1/courses/new',{method:'POST',credentials:'same-origin',headers:{'X-WP-Nonce':n,'Content-Type':'application/json'},body:JSON.stringify({same_doctor:true})}); const t=await r.text(); let j=null; try{j=JSON.parse(t)}catch(e){} return {status:r.status,body:j||t.slice(0,180)};})()""",True)
note('C_NEW',c_new)
c_cid=(c_new.get('body',{}) or {}).get('course_id') if isinstance(c_new.get('body'),dict) else 43
nav(BASE+f'/bp-club/?mhc_panel=patient&mhc_page=course&course={c_cid}',1.5); shot('C-pending-1440-v2')
switch_back(); admin_clock('reset',1); admin_clock('day',7); admin_tick()
switch_to(int(pat_uid)); nav(BASE+f'/bp-club/?mhc_panel=patient&mhc_page=course&course={c_cid}',1.5); shot('C-expired-1440-v2'); shot('C-expired-375-v2',375,812)

# security guest + other user via switch 83
switch_back(); nav(BASE+'/bp-club/',1.2)
sg=ev("""(async()=>{const r=await fetch('/wp-json/mhc/v1/courses/44/slots',{credentials:'omit'}); return {status:r.status,text:(await r.text()).slice(0,120)};})()""",True)
note('SEC_GUEST',sg)
switch_to(83); nav(BASE+'/bp-club/?mhc_panel=patient&mhc_page=dashboard',1.3)
so1=ev(f"""(async()=>{{const n=(window.mhcClub&&mhcClub.restNonce)||''; const r=await fetch('/wp-json/mhc/v1/courses/{a_cid}/pay-wallet',{{method:'POST',credentials:'same-origin',headers:{{'X-WP-Nonce':n,'Content-Type':'application/json'}},body:'{{}}'}}); return {{status:r.status,text:(await r.text()).slice(0,140)}};}})()""",True)
so2=ev(f"""(async()=>{{const n=(window.mhcClub&&mhcClub.restNonce)||''; const r=await fetch('/wp-json/mhc/v1/courses/{a_cid}/rate',{{method:'POST',credentials:'same-origin',headers:{{'X-WP-Nonce':n,'Content-Type':'application/json'}},body:JSON.stringify({{stars:5,comment:'x'}})}}); return {{status:r.status,text:(await r.text()).slice(0,140)}};}})()""",True)
note('SEC_OTHER',{'pay_wallet':so1,'rate':so2})

# query monitor text capture
qm={}
for k,url in [
 ('P04',BASE+f'/bp-club/?mhc_panel=patient&mhc_page=course&course={a_cid}'),
 ('P07',BASE+f'/bp-club/?mhc_panel=patient&mhc_page=course&course={a_cid}'),
 ('P10',BASE+'/bp-club/?mhc_panel=patient&mhc_page=courses'),
 ('D02',BASE+'/bp-club/?mhc_panel=doctor&mhc_page=signup'),
 ('D05',BASE+f'/bp-club/?mhc_panel=doctor&mhc_page=course&course={a_cid}'),
]:
 if k.startswith('D'): switch_to(int(doc_uid))
 else: switch_to(int(pat_uid))
 nav(url,1.2)
 qm[k]=ev("([...(document.querySelectorAll('#wp-admin-bar-query-monitor a,#wp-admin-bar-query-monitor .ab-item'))].map(x=>x.innerText.trim()).join(' | '))||''")
switch_back();
for k,url in [('ADM_DASH',BASE+'/wp-admin/admin.php?page=mhc-clubs'),('ADM_COURSE',BASE+f'/wp-admin/admin.php?page=mhc-courses&course={a_cid}')]:
 nav(url,1.2); qm[k]=ev("([...(document.querySelectorAll('#wp-admin-bar-query-monitor a,#wp-admin-bar-query-monitor .ab-item'))].map(x=>x.innerText.trim()).join(' | '))||''")
note('QM',qm)

# demo create/delete
nav(BASE+'/wp-admin/admin.php?page=mhc-demo',1.4); shot('demo-page-v2',1280,900,False)
cr=ev("""(async()=>{const a=[...document.querySelectorAll('a.button-primary')].find(x=>/ساخت/.test(x.textContent||'')); if(!a) return {ok:false}; const r=await fetch(a.href,{credentials:'same-origin',redirect:'follow'}); return {ok:true,status:r.status};})()""",True)
nav(BASE+'/wp-admin/admin.php?page=mhc-demo',1.2); shot('demo-after-create-v2',1280,900,False)
dl=ev("""(async()=>{const a=[...document.querySelectorAll('a.button')].find(x=>/حذف داده‌های نمایشی/.test(x.textContent||'')); if(!a) return {ok:false}; const r=await fetch(a.href,{credentials:'same-origin',redirect:'follow'}); return {ok:true,status:r.status};})()""",True)
note('DEMO',{'create':cr,'delete':dl})

# sms log text
nav(BASE+'/wp-admin/admin.php?page=mhc-settings&tab=sms',1.4)
sms=ev("(document.body.innerText||'').slice(0,1500)")
open(os.path.join(OUT,'_sms_log_v2.txt'),'w',encoding='utf-8').write(sms or '')

open(os.path.join(OUT,'_v2b_log.json'),'w',encoding='utf-8').write(json.dumps(LOG,ensure_ascii=False,indent=2))
print('DONE_V2B',flush=True)
ws.close()
