"""Optional browser smoke test: requires playwright and chromium."""
import base64, os, subprocess, sys, tempfile, time, urllib.request, json
from pathlib import Path
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory() as d:
    os.environ['MASTERDESK_DATA']=d; sys.path.insert(0,str(ROOT))
    from fastapi.testclient import TestClient
    from app import app
    from urllib.parse import urlsplit
    client=TestClient(app,base_url='https://masterdesk.test')
    try:
        with sync_playwright() as p:
            b=p.chromium.launch(executable_path=os.environ.get('CHROMIUM','/usr/bin/chromium'),headless=True,args=['--no-sandbox']); page=b.new_page(viewport={'width':1440,'height':1000}); errors=[];page.set_default_timeout(6000);page.on('pageerror',lambda exc:errors.append(str(exc)))
            def transport(source, request):
                response=client.request(request['method'],request['path'],headers=request.get('headers',{}),content=request.get('body'))
                return {'status':response.status_code,'body':response.text}
            page.expose_binding('testTransport',transport)
            page.set_content((ROOT/'static/index.html').read_text().replace('/static/codekreativ.png','data:image/png;base64,'+base64.b64encode((ROOT/'static/codekreativ.png').read_bytes()).decode()).replace('<link rel="stylesheet" href="/static/style.css">','').replace('<script defer src="/static/app.js"></script>',''))
            page.add_style_tag(content=(ROOT/'static/style.css').read_text())
            page.evaluate("""()=>{window.fetch=async (url,opt={})=>{let r=await window.testTransport({path:url,method:opt.method||'GET',headers:opt.headers||{},body:opt.body||null});return {ok:r.status>=200&&r.status<300,status:r.status,json:async()=>JSON.parse(r.body)}};}""")
            page.add_script_tag(content=(ROOT/'static/app.js').read_text()); page.locator('#loginform input[name=email]').fill('demo@example.test');page.locator('#loginform input[name=password]').fill('Demo!passwort1234');page.locator('#loginform button').click();page.wait_for_selector('#app:not([hidden])');page.wait_for_selector('#content h1');
            for m in json.loads((ROOT/'modules.json').read_text()):
                page.locator(f'nav button[data-arg="{m["id"]}"]').evaluate('(el)=>el.click()');page.wait_for_function('(name)=>document.querySelector("#content h1")?.textContent===name',arg=("Willkommen bei MasterDesk pro." if m["id"]=="OPS-01" else m["name"]));
            page.locator('nav button[data-arg="BASE-01"]').evaluate('(el)=>el.click()');page.wait_for_selector('#content [data-action=new]'); page.locator('#content [data-action=new]').first.click();page.locator('#edit input[name=name]').fill('Test WEG');page.locator('#edit select[name=kind]').select_option('Eigentümergemeinschaft');page.locator('#edit select[name=_status]').select_option('Aktiv');page.locator('#edit button[type=submit],#edit button.primary').first.click();page.wait_for_function('document.querySelector("#modal h2")?.textContent==="Test WEG"');page.locator('#modal [data-action=close]').first.click();
            page.locator('nav button[data-arg="OPS-02"]').evaluate('(el)=>el.click()');page.wait_for_function('document.querySelector("#content h1")?.textContent==="Liegenschaften & Einheiten"');page.locator('#content [data-action=new]').first.click();page.locator('#edit input[name=name]').fill('Sonnenhof');page.locator('#edit select[name=client]').select_option(label='Test WEG (#1)');page.locator('#edit input[name=address]').fill('Musterstraße 1');page.locator('#edit select[name=regime]').select_option('WEG');page.locator('#edit select[name=_status]').select_option('Aktiv');page.locator('#edit button.primary').click();page.wait_for_function('document.querySelector("#modal h2")?.textContent==="Sonnenhof"');page.locator('#modal [data-action=close]').first.click();
            page.locator('nav button[data-arg="OPS-01"]').evaluate('(el)=>el.click()');page.wait_for_function('document.querySelector("#content h1")?.textContent==="Willkommen bei MasterDesk pro."');page.evaluate('document.querySelector("#toast").hidden=true');page.screenshot(path=str(ROOT.parent/'MasterDesk_pro_v0.2_Vorschau.png'),full_page=True);assert not errors,errors
            # Test new inbox and Kanban against the actual API and persistent records.
            headers={'X-CSRF-Token':client.get('/api/me').json()['csrf']}
            pid=next(r['id'] for r in client.get('/api/records').json() if r['kind']=='property')
            response=client.post('/api/records/message',headers=headers,json={'data':{'name':'Testnachricht','property':pid,'channel':'Telefon','direction':'Eingang','date':'2026-11-29','body':'Rückruf erbeten'},'status':'Erfasst'});assert response.status_code==200,response.text
            page.evaluate('refresh()');page.locator('nav button[data-arg="OPS-04"]').evaluate('(el)=>el.click()');page.wait_for_selector('.mailrow');page.locator('[data-action="mailcase"]').click();page.wait_for_function('!document.querySelector("[data-action=mailcase]")');assert client.get('/api/records/'+str(response.json()['id'])).json()['data']['case']
            page.locator('nav button[data-arg="OPS-05"]').evaluate('(el)=>el.click()');page.wait_for_selector('.casecard');page.locator('.casecard select').first.select_option('In Bearbeitung');page.locator('.casecard form button').first.click();page.wait_for_function('document.querySelectorAll(".lane")[1].querySelectorAll(".casecard").length===1');assert next(r for r in client.get('/api/records?kind=case').json() if r['name']=='Testnachricht')['status']=='In Bearbeitung'
            page.locator('nav button[data-arg="OPS-01"]').evaluate('(el)=>el.click()');page.wait_for_selector('.kpis');
            page.evaluate('boot()');page.wait_for_selector('#content h1');assert page.get_by_text('Sonnenhof',exact=True).count()>0
            print('82 Modulrouten, Einrichtung, Anmeldung, Anlage Rechtsträger/Liegenschaft, erneutes Laden, Nachricht zu Vorgang und Kanban-Statuswechsel über API-Testtransport: OK; JavaScript-Fehler:',len(errors));b.close()
    finally: client.close()
