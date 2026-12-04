# -*- coding: utf-8 -*-
import json, time, urllib.request
from websocket import create_connection
PORT=9533
BASE='https://develop.medyarco.com'
page=[t for t in json.loads(urllib.request.urlopen(f'http://127.0.0.1:{PORT}/json/list').read()) if t.get('type')=='page' and 'develop' in t.get('url','')][0]
ws=create_connection(page['webSocketDebuggerUrl'], timeout=60)
n=0
def call(m,p=None):
    global n; n+=1; mid=n
    ws.send(json.dumps({'id':mid,'method':m,'params':p or {}}))
    while True:
        d=json.loads(ws.recv())
        if d.get('id')==mid:
            if 'error' in d: raise RuntimeError(d['error'])
            return d.get('result') or {}
def ev(expr):
    res=call('Runtime.evaluate',{'expression':expr,'returnByValue':True})
    if res.get('exceptionDetails'):
        return {'_ex': str(res['exceptionDetails'])[:400]}
    return (res.get('result') or {}).get('value')
def goto(url):
    call('Page.enable'); call('Page.navigate',{'url':url}); time.sleep(1.4)
call('Runtime.enable')
goto(BASE+'/bp-club/?mhc_panel=doctor&mhc_page=patients')
print('p04', json.dumps(ev("""({
  title: (document.querySelector('.mns-page-header__title-text')||{}).innerText||'',
  chips: [...document.querySelectorAll('[data-mhc-patient-filters] .bp-chip')].map(a=>a.innerText),
  rows: document.querySelectorAll('.bp-table tbody tr').length,
  body: (document.body.innerText||'').slice(0,200)
})"""), ensure_ascii=False)[:800])
goto(BASE+'/bp-club/?mhc_panel=doctor&mhc_page=course&course=12')
print('p05', json.dumps(ev("""({
  title: (document.querySelector('.mns-page-header__title-text')||{}).innerText||'',
  morning: (document.querySelector('.bp-stat b')||{}).innerText||'',
  stats: [...document.querySelectorAll('.bp-stat b')].map(b=>b.innerText),
  decide: !!document.querySelector('[data-mhc-decision-card]'),
  chart: !!document.querySelector('[data-mhc-chart-bp] svg'),
  status: (document.querySelector('.mns-page-header__badge')||{}).innerText||''
})"""), ensure_ascii=False)[:800])
# forbidden: open print as? already doctor. Patient URL while logged as doctor is fine.
# Simulate other doctor: REST without ownership by using course that isn't ours — skip if only one doctor.
goto(BASE+'/?mhc_print=report&course=12')
print('print', json.dumps(ev("""({
  h1:(document.querySelector('h1')||{}).innerText||'',
  tiles: document.querySelectorAll('.tile').length,
  rows: document.querySelectorAll('table tbody tr').length
})"""), ensure_ascii=False))
ws.close()
