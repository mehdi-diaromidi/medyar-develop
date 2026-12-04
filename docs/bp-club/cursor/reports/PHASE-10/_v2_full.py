# -*- coding: utf-8 -*-
import json, os, time, base64, urllib.request
from websocket import create_connection
BASE='https://develop.medyarco.com'
OUT=r'c:\Projects\medyar-develop\docs\bp-club\cursor\reports\PHASE-10'
os.makedirs(OUT, exist_ok=True)
ver=json.loads(urllib.request.urlopen('http://127.0.0.1:9533/json/version').read())
ws=create_connection(ver['webSocketDebuggerUrl'], timeout=240)
mid=0

def send(method, params=None, sessionId=None):
 global mid
 mid+=1
 m={'id':mid,'method':method,'params':params or {}}
 if sessionId: m['sessionId']=sessionId
 ws.send(json.dumps(m))
 while True:
  d=json.loads(ws.recv())
  if d.get('id')==mid:
   if 'error' in d: raise RuntimeError(d['error'])
   return d.get('result') or {}

def attach(tid): return send('Target.attachToTarget',{'targetId':tid,'flatten':True})['sessionId']
def setup(sid): send('Runtime.enable',sessionId=sid); send('Page.enable',sessionId=sid); send('Network.enable',sessionId=sid)
def ev(sid,e,ap=False):
 r=send('Runtime.evaluate',{'expression':e,'returnByValue':True,'awaitPromise':ap},sid)
 if r.get('exceptionDetails'): return {'_ex':str(r['exceptionDetails'])[:300]}
 return (r.get('result') or {}).get('value')
def nav(sid,url,w=1.8):
 send('Page.navigate',{'url':url},sid)
 for _ in range(50):
  time.sleep(0.2)
  if ev(sid,'document.readyState') in ('interactive','complete'): break
 time.sleep(w)
def shot(sid,name,w=1440,h=1000,full=True):
 send('Emulation.setDeviceMetricsOverride',{'width':w,'height':h,'deviceScaleFactor':1,'mobile':w<=500},sid)
 p={'format':'png','fromSurface':True}
 if full:p['captureBeyondViewport']=True
 b=base64.b64decode(send('Page.captureScreenshot',p,sid)['data'])
 open(os.path.join(OUT,name+'.png'),'wb').write(b)
 print('SHOT',name,len(b),flush=True)

def log(*a): print(*a,flush=True)

# admin
infos=send('Target.getTargets')['targetInfos']
admin=next((t for t in infos if t.get('type')=='page' and '/wp-admin' in (t.get('url') or '')), None)
if not admin: admin={'targetId':send('Target.createTarget',{'url':BASE+'/wp-admin/'})['targetId']}
admin_sid=attach(admin['targetId']); setup(admin_sid)
nav(admin_sid,BASE+'/wp-admin/admin.php?page=mhc-courses',1.8)
who=ev(admin_sid,"({url:location.href,user:(document.querySelector('#wpadminbar .display-name')||{}).innerText||'',login:!!document.querySelector('#loginform')})")
log('ADMIN',json.dumps(who,ensure_ascii=False))
if who.get('login'): raise SystemExit('ADMIN_LOGIN_REQUIRED')
shot(admin_sid,'v2-admin-courses-1440',1280,900,False)

# ids
def first_uid(query):
 nav(admin_sid,BASE+'/wp-admin/users.php?s='+urllib.parse.quote(query),1.5)
 return ev(admin_sid,"""(() => {
   const tr=document.querySelector('tr[id^="user-"]');
   if(!tr) return 0;
   const m=(tr.id||'').match(/user-(\d+)/);
   return m?+m[1]:0;
 })()""") or 0
pat_uid=first_uid('علی آزمایشی') or 79
doc_uid=first_uid('مهدی تست') or first_uid('پزشک') or 0
log('UIDS',pat_uid,doc_uid)

# get cookies in admin session
cks=send('Network.getCookies',{'urls':[BASE]},admin_sid).get('cookies') or []
log('CK',len(cks))

def mk_ctx(uid):
 bcid=send('Target.createBrowserContext')['browserContextId']
 tid=send('Target.createTarget',{'url':'about:blank','browserContextId':bcid})['targetId']
 sid=attach(tid); setup(sid)
 send('Network.setCookies',{'cookies':[{
   'name':c['name'],'value':c['value'],'domain':c['domain'],'path':c.get('path','/'),'secure':c.get('secure',True),'httpOnly':c.get('httpOnly',False),'sameSite':c.get('sameSite','Lax'),'expires':c.get('expires',-1)
 } for c in cks]},sid)
 nav(sid,BASE+f'/wp-admin/user-edit.php?user_id={uid}',1.8)
 href=ev(sid,"(document.querySelector('a[href*=\"switch_to_user\"]')||{}).href||''")
 if not href:
  href=ev(sid,"([...(document.querySelectorAll('a'))].find(a=>/switch_to_user/.test(a.href||''))||{}).href||''")
 if href: nav(sid,href,2.2)
 w=ev(sid,"({url:location.href,user:(document.querySelector('#wpadminbar .display-name,#wp-admin-bar-my-account .ab-item')||{}).innerText||'',sw:!!document.querySelector('a[href*=\"switch_to_olduser\"],a[href*=\"switch_back\"]')})")
 return {'bcid':bcid,'sid':sid,'who':w}

pat=mk_ctx(int(pat_uid)); log('PAT',json.dumps(pat['who'],ensure_ascii=False))
doc=mk_ctx(int(doc_uid or pat_uid)); log('DOC',json.dumps(doc['who'],ensure_ascii=False))
other=mk_ctx(83); log('OTHER',json.dumps(other['who'],ensure_ascii=False))

def admin_clock(op,t=1):
 nav(admin_sid,BASE+'/wp-admin/admin.php?page=mhc-courses',1.0)
 return ev(admin_sid,f"""(async()=>{{const f=document.querySelector('details.mns-clock form'); if(!f) return {{ok:false}}; f.closest('details').open=true; for(let i=0;i<{t};i++){{const fd=new FormData(f); fd.set('do','{op}'); await fetch(f.action,{{method:'POST',body:fd,credentials:'same-origin',redirect:'manual'}});}} return {{ok:true}};}})()""",True)

def admin_tick():
 nav(admin_sid,BASE+'/wp-admin/admin.php?page=mhc-settings',1.2)
 return ev(admin_sid,"""(async()=>{const a=[...document.querySelectorAll('a')].find(x=>/mhc_tick_now/.test(x.href||'')); if(!a) return {ok:false}; const r=await fetch(a.href,{credentials:'same-origin',redirect:'follow'}); return {ok:true,status:r.status};})()""",True)

# A
nav(pat['sid'],BASE+'/bp-club/?mhc_panel=patient&mhc_page=courses',1.8)
a_new=ev(pat['sid'],"""(async()=>{const n=(window.mhcClub&&mhcClub.restNonce)||''; const r=await fetch('/wp-json/mhc/v1/courses/new',{method:'POST',credentials:'same-origin',headers:{'X-WP-Nonce':n,'Content-Type':'application/json'},body:JSON.stringify({same_doctor:true})}); const t=await r.text(); let j=null; try{j=JSON.parse(t)}catch(e){} return {status:r.status,body:j||t.slice(0,200),nonce:!!n};})()""",True)
log('A_NEW',json.dumps(a_new,ensure_ascii=False))
a_cid=(a_new.get('body') or {}).get('course_id') if isinstance(a_new.get('body'),dict) else 0
if not a_cid:
 a_cid=ev(pat['sid'],"(+((([...(document.querySelectorAll('a[href*=\"course=\"]'))][0]||{}).href.match(/course=(\d+)/)||[])[1]||0))")
log('A_CID',a_cid)
nav(pat['sid'],BASE+f'/bp-club/?mhc_panel=patient&mhc_page=course&course={a_cid}',1.8)
shot(pat['sid'],'A2-P04-1440'); shot(pat['sid'],'A2-P04-375',375,812)
a_pay=ev(pat['sid'],f"""(async()=>{{const n=(window.mhcClub&&mhcClub.restNonce)||''; let r=await fetch('/wp-json/mhc/v1/courses/{a_cid}/pay-test',{{method:'POST',credentials:'same-origin',headers:{{'X-WP-Nonce':n,'Content-Type':'application/json'}},body:'{{}}'}}); let t=await r.text(); let j=null; try{{j=JSON.parse(t)}}catch(e){{}} if(r.status>=400){{ r=await fetch('/wp-json/mhc/v1/courses/{a_cid}/pay-wallet',{{method:'POST',credentials:'same-origin',headers:{{'X-WP-Nonce':n,'Content-Type':'application/json'}},body:'{{}}'}}); t=await r.text(); j=null; try{{j=JSON.parse(t)}}catch(e){{}} }} return {{status:r.status,body:j||t.slice(0,200)}};}})()""",True)
log('A_PAY',json.dumps(a_pay,ensure_ascii=False))
nav(pat['sid'],BASE+f'/bp-club/?mhc_panel=patient&mhc_page=course&course={a_cid}',1.8)
shot(pat['sid'],'A2-afterpay-1440')
# intake+sched
ev(pat['sid'],"""(async()=>{const i=document.querySelector('[data-mhc-intake-submit]'); if(i){document.querySelectorAll('input[type=number],input[data-mhc-f]').forEach(el=>{if(!el.value)el.value='120'}); const h=document.querySelector('[data-mhc-f=height]'); if(h) h.value='175'; const w=document.querySelector('[data-mhc-f=weight]'); if(w) w.value='80'; const st=document.querySelector('[data-mhc-chips="states"] .bp-chip'); if(st) st.click(); const sy=document.querySelector('[data-value="none"]')||document.querySelector('[data-mhc-chips="symptoms"] .bp-chip'); if(sy) sy.click(); i.click(); await new Promise(r=>setTimeout(r,2000));} const s=document.querySelector('[data-mhc-schedule-submit]'); if(s){s.click(); await new Promise(r=>setTimeout(r,2000));} return true;})()""",True)
nav(pat['sid'],BASE+f'/bp-club/?mhc_panel=patient&mhc_page=course&course={a_cid}',1.8)
shot(pat['sid'],'A2-P06-1440')
# monitor
admin_clock('reset',1); admin_clock('day',1); admin_clock('hour_back',7); admin_tick()
rec=0
for i in range(12):
 nav(pat['sid'],BASE+f'/bp-club/?mhc_panel=patient&mhc_page=course&course={a_cid}',1.2)
 st=ev(pat['sid'],"({r:!!document.querySelector('[data-mhc-record-card]'),review:/پایش تمام|برای پزشک|آماده بررسی/.test(document.body.innerText||'')})")
 log('MON',i,st)
 if st.get('review'): break
 if st.get('r'):
  ev(pat['sid'],"""(async()=>{const c=document.querySelector('[data-mhc-record-card]'); const set=(k,v)=>{const el=c.querySelector('[data-mhc-f="'+k+'"]'); if(el)el.value=v}; set('r_sys','141');set('r_dia','91');set('l_sys','138');set('l_dia','88');set('pulse','77'); const st=c.querySelector('[data-mhc-chips="states"] .bp-chip'); if(st&&!st.classList.contains('is-on')) st.click(); const sy=c.querySelector('[data-value="none"]')||c.querySelector('[data-mhc-chips="symptoms"] .bp-chip'); if(sy&&!sy.classList.contains('is-on')) sy.click(); c.querySelector('[data-mhc-record-submit]').click(); await new Promise(r=>setTimeout(r,1600)); return true;})()""",True)
  rec+=1
  if rec==7: admin_clock('hour',2); admin_tick()
  else: admin_clock('hour',4); admin_tick()
 else:
  admin_clock('hour',2); admin_tick()
nav(pat['sid'],BASE+f'/bp-club/?mhc_panel=patient&mhc_page=course&course={a_cid}',1.8)
shot(pat['sid'],'A2-P07-1440'); shot(pat['sid'],'A2-P07-375',375,812)

# D05 D06
nav(doc['sid'],BASE+f'/bp-club/?mhc_panel=doctor&mhc_page=course&course={a_cid}',1.8)
shot(doc['sid'],'A2-D05-1440'); shot(doc['sid'],'A2-D05-375',375,812)
nav(doc['sid'],BASE+f'/bp-club/?mhc_panel=doctor&mhc_page=rx&course={a_cid}',1.8)
shot(doc['sid'],'A2-D06-1440'); shot(doc['sid'],'A2-D06-375',375,812)
rx=ev(doc['sid'],"""(async()=>{if(!document.querySelector('[data-mhc-rx-submit]')) return {ok:false}; const tr=document.querySelector('[data-mhc-rx-tracking]'); if(tr) tr.value='MDY-1405-100112'; const nm=document.querySelector('[data-mhc-rx-drug] input[type=text]'); if(nm&&!nm.value) nm.value='Losartan'; document.querySelectorAll('[data-mhc-rx-drug] select').forEach(s=>{if(!s.value&&s.options.length>1)s.selectedIndex=1;}); document.querySelector('[data-mhc-rx-submit]').click(); await new Promise(r=>setTimeout(r,700)); const y=document.querySelector('[data-mhc-rx-confirm-yes]'); if(y){y.click(); await new Promise(r=>setTimeout(r,2200));} return {ok:true};})()""",True)
log('RX',rx)
nav(pat['sid'],BASE+f'/bp-club/?mhc_panel=patient&mhc_page=course&course={a_cid}',1.8); shot(pat['sid'],'A2-P08-1440')
nav(pat['sid'],BASE+f'/bp-club/?mhc_panel=patient&mhc_page=rx&course={a_cid}',1.8); shot(pat['sid'],'A2-P09-1440')
# phase2 and seen
ev(pat['sid'],"""(async()=>{const b=document.querySelector('[data-mhc-start-phase2], [data-mhc-phase2]'); if(b){b.click(); await new Promise(r=>setTimeout(r,1800));} return true;})()""",True)
admin_clock('day',1); admin_clock('hour',8); admin_tick(); admin_clock('hour',8); admin_tick()
nav(doc['sid'],BASE+f'/bp-club/?mhc_panel=doctor&mhc_page=course&course={a_cid}',1.6)
seen=ev(doc['sid'],"""(async()=>{const b=[...document.querySelectorAll('button,[data-mhc-seen]')].find(x=>/دیدم/.test(x.textContent||'')||x.hasAttribute('data-mhc-seen')); if(!b) return {ok:false}; b.click(); await new Promise(r=>setTimeout(r,1600)); return {ok:true};})()""",True)
log('SEEN',seen)
# admin close
nav(admin_sid,BASE+f'/wp-admin/admin.php?page=mhc-courses&course={a_cid}',1.8)
close=ev(admin_sid,"""(async()=>{const f=[...document.querySelectorAll('form')].find(x=>/mhc_close_course/.test((x.querySelector('input[name=action]')||{}).value||'')); if(!f) return {ok:false}; const s=f.querySelector('select[name=result]'); if(s){const o=[...s.options].find(x=>/improved|بهبود/.test(x.value+x.textContent)); if(o) s.value=o.value;} const r=await fetch(f.action,{method:'POST',body:new FormData(f),credentials:'same-origin',redirect:'follow'}); return {ok:true,status:r.status};})()""",True)
log('CLOSE',close)
shot(admin_sid,'A2-admin-close-1440',1280,900,False)
nav(pat['sid'],BASE+f'/bp-club/?mhc_panel=patient&mhc_page=course&course={a_cid}',1.8); shot(pat['sid'],'A2-P11-1440')

# C pending expire
nav(pat['sid'],BASE+'/bp-club/?mhc_panel=patient&mhc_page=courses',1.5)
c_new=ev(pat['sid'],"""(async()=>{const n=(window.mhcClub&&mhcClub.restNonce)||''; const r=await fetch('/wp-json/mhc/v1/courses/new',{method:'POST',credentials:'same-origin',headers:{'X-WP-Nonce':n,'Content-Type':'application/json'},body:JSON.stringify({same_doctor:true})}); const t=await r.text(); let j=null; try{j=JSON.parse(t)}catch(e){} return {status:r.status,body:j||t.slice(0,180)};})()""",True)
log('C_NEW',c_new)
c_cid=(c_new.get('body') or {}).get('course_id') if isinstance(c_new.get('body'),dict) else 0
if c_cid:
 nav(pat['sid'],BASE+f'/bp-club/?mhc_panel=patient&mhc_page=course&course={c_cid}',1.8); shot(pat['sid'],'C2-pending-1440')
 admin_clock('reset',1); admin_clock('day',7); admin_tick()
 nav(pat['sid'],BASE+f'/bp-club/?mhc_panel=patient&mhc_page=course&course={c_cid}',1.8); shot(pat['sid'],'C2-expired-1440'); shot(pat['sid'],'C2-expired-375',375,812)

# security
if a_cid:
 nav(other['sid'],BASE+'/bp-club/?mhc_panel=patient&mhc_page=dashboard',1.3)
 s1=ev(other['sid'],f"""(async()=>{{const n=(window.mhcClub&&mhcClub.restNonce)||''; const r=await fetch('/wp-json/mhc/v1/courses/{a_cid}/rate',{{method:'POST',credentials:'same-origin',headers:{{'X-WP-Nonce':n,'Content-Type':'application/json'}},body:JSON.stringify({{stars:5,comment:'x'}})}}); return {{status:r.status,text:(await r.text()).slice(0,140)}};}})()""",True)
 s2=ev(other['sid'],f"""(async()=>{{const n=(window.mhcClub&&mhcClub.restNonce)||''; const r=await fetch('/wp-json/mhc/v1/courses/{a_cid}/pay-wallet',{{method:'POST',credentials:'same-origin',headers:{{'X-WP-Nonce':n,'Content-Type':'application/json'}},body:'{{}}'}}); return {{status:r.status,text:(await r.text()).slice(0,140)}};}})()""",True)
 log('SEC',s1,s2)

# qm
qm={}
for k,u,sid in [
 ('P04',BASE+f'/bp-club/?mhc_panel=patient&mhc_page=course&course={a_cid}',pat['sid']),
 ('P07',BASE+f'/bp-club/?mhc_panel=patient&mhc_page=course&course={a_cid}',pat['sid']),
 ('P10',BASE+'/bp-club/?mhc_panel=patient&mhc_page=courses',pat['sid']),
 ('D02',BASE+'/bp-club/?mhc_panel=doctor&mhc_page=signup',doc['sid']),
 ('D05',BASE+f'/bp-club/?mhc_panel=doctor&mhc_page=course&course={a_cid}',doc['sid']),
 ('ADM_DASH',BASE+'/wp-admin/admin.php?page=mhc-clubs',admin_sid),
 ('ADM_COURSE',BASE+f'/wp-admin/admin.php?page=mhc-courses&course={a_cid}',admin_sid),
]:
 nav(sid,u,1.3)
 qm[k]=ev(sid,"({qm:[...document.querySelectorAll('#wp-admin-bar-query-monitor a,#wp-admin-bar-query-monitor .ab-item')].map(x=>x.innerText.trim()).join(' | '),url:location.href})")
log('QM',json.dumps(qm,ensure_ascii=False))

# demo data create/delete proof
nav(admin_sid,BASE+'/wp-admin/admin.php?page=mhc-demo',1.5)
shot(admin_sid,'demo2-page-1440',1280,900,False)
cr=ev(admin_sid,"""(async()=>{const a=[...document.querySelectorAll('a.button-primary')].find(x=>/ساخت/.test(x.textContent||'')); if(!a) return {ok:false}; const r=await fetch(a.href,{credentials:'same-origin',redirect:'follow'}); return {ok:true,status:r.status};})()""",True)
nav(admin_sid,BASE+'/wp-admin/admin.php?page=mhc-demo',1.2)
shot(admin_sid,'demo2-after-create-1440',1280,900,False)
dl=ev(admin_sid,"""(async()=>{const a=[...document.querySelectorAll('a.button')].find(x=>/حذف داده‌های نمایشی/.test(x.textContent||'')); if(!a) return {ok:false}; const r=await fetch(a.href,{credentials:'same-origin',redirect:'follow'}); return {ok:true,status:r.status};})()""",True)
log('DEMO',cr,dl)

open(os.path.join(OUT,'_v2_full.json'),'w',encoding='utf-8').write(json.dumps({'a_cid':a_cid,'c_cid':c_cid if 'c_cid' in locals() else 0,'records':rec,'qm':qm,'uids':{'patient':pat_uid,'doctor':doc_uid},'demo':{'create':cr,'delete':dl}},ensure_ascii=False,indent=2))
print('DONE_V2_FULL',flush=True)
for c in (pat,doc,other):
 try: send('Target.disposeBrowserContext',{'browserContextId':c['bcid']})
 except: pass
ws.close()
