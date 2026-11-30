import os, tempfile, sys, unittest, base64
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1])); temp=tempfile.TemporaryDirectory(); os.environ['MASTERDESK_DATA']=temp.name
from fastapi.testclient import TestClient
from app import app, db
class TestMasterDesk(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.a=TestClient(app); cls.b=TestClient(app); cls.r=TestClient(app)
        assert cls.a.get('/api/records').status_code==401
        assert cls.a.post('/api/setup',json={'email':'admin@example.test','password':'Admin!secure12345'}).status_code==200
        cls.signin(cls.a,'admin@example.test','Admin!secure12345')
        assert cls.a.post('/api/users',json={'email':'operator@example.test','password':'Operator!secure123','role':'operator'}).status_code==200
        assert cls.a.post('/api/users',json={'email':'reader@example.test','password':'Reader!secure123','role':'reader'}).status_code==200
        cls.signin(cls.b,'operator@example.test','Operator!secure123'); cls.signin(cls.r,'reader@example.test','Reader!secure123')
        cls.client=cls.make('client',{'name':'WEG A','kind':'Eigentümergemeinschaft'},'Aktiv'); cls.client2=cls.make('client',{'name':'WEG B','kind':'Eigentümergemeinschaft'},'Aktiv')
        cls.prop=cls.make('property',{'name':'Sonnenhof','client':cls.client,'address':'Teststraße 1','regime':'WEG'},'Aktiv'); cls.prop2=cls.make('property',{'name':'Parkresidenz','client':cls.client2,'address':'Teststraße 2','regime':'WEG'},'Aktiv')
        cls.unit=cls.make('unit',{'name':'Top 1','property':cls.prop,'kind':'Wohnung','area':'68.2'},'Aktiv'); cls.person=cls.make('contact',{'name':'Testperson','kind':'Person'},'Aktiv'); cls.vendor=cls.make('contact',{'name':'Test GmbH','kind':'Unternehmen'},'Aktiv')
        cls.lease=cls.make('lease',{'name':'Mietvertrag 1','unit':cls.unit,'contact':cls.person,'start':'2025-01-01','rent':'500','operating':'100.25','heating':'30.50','regime':'Fachlich geprüft'},'Aktiv')
    @staticmethod
    def signin(c,email,pw):
        assert c.post('/api/login',json={'email':email,'password':pw}).status_code==200
        c.headers['X-CSRF-Token']=c.get('/api/me').json()['csrf']
    @classmethod
    def make(cls,kind,data,status=None,client=None):
        c=client or cls.a; r=c.post('/api/records/'+kind,json={'data':data,'status':status}); assert r.status_code==200,r.text; return r.json()['id']
    def test_01_catalog_roles(self):
        self.assertEqual(len(self.a.get('/api/catalog').json()['modules']),82)
        self.assertEqual(self.r.post('/api/records/contact',json={'data':{'name':'X','kind':'Person'}}).status_code,403)
        self.assertEqual(self.b.get('/api/integrations').status_code,403)
        c=TestClient(app); self.assertEqual(c.post('/api/setup',json={'email':'x@y.z','password':'testpassword1234'}).status_code,409)
    def test_02_reference_validation(self):
        r=self.a.post('/api/records/case',json={'data':{'name':'Mismatch','property':self.prop2,'unit':self.unit,'priority':'Normal'}}); self.assertEqual(r.status_code,400,r.text)
        r=self.a.post('/api/records/unit',json={'data':{'name':'Invalid','property':999999,'kind':'Wohnung','area':10}}); self.assertEqual(r.status_code,404)
    def test_03_persistence_and_audit(self):
        id=self.make('case',{'name':'Wasserschaden','property':self.prop,'unit':self.unit,'priority':'Dringend','due':'2020-01-01'},'Offen'); d=self.a.get(f'/api/records/{id}').json(); self.assertTrue(any(x['id']==self.prop for x in d['related']))
        p={'version':d['version'],'status':'In Bearbeitung','data':d['data']}; self.assertEqual(self.a.put(f'/api/records/{id}',json=p).status_code,200); self.assertEqual(self.a.put(f'/api/records/{id}',json=p).status_code,409)
        self.assertTrue(any(x['record_id']==id for x in self.a.get('/api/audit').json())); self.assertTrue(any(x['id']==id for x in self.a.get('/api/insights').json()['overdue']))
    def test_04_charges_bank(self):
        body={'period':'2026-11','due':'2026-11-05'}; self.assertEqual(self.a.post('/api/charges/generate',json=body).json()['created'],1); self.assertEqual(self.a.post('/api/charges/generate',json=body).json()['created'],0)
        ch=self.a.get('/api/records?kind=charge').json()[0]; self.assertEqual(ch['data']['amount'],63075)
        d=ch['data'].copy(); d['amount']='630.75'; self.assertEqual(self.a.put(f"/api/records/{ch['id']}",json={'version':ch['version'],'status':'Intern bestätigt','data':d}).status_code,200)
        bank=self.make('bankaccount',{'name':'Bank A','client':self.client,'opening':'0','date':'2026-10-31'},'Aktiv'); bank2=self.make('bankaccount',{'name':'Bank B','client':self.client2},'Aktiv'); imp={'bankaccount':bank,'csv':'datum;betrag;referenz;text\n2026-11-05;200,00;T001;Miete\n'}
        self.assertEqual(self.a.post('/api/bank/import',json=imp).json()['created'],1); self.assertEqual(self.a.post('/api/bank/import',json=imp).json()['duplicates'],1)
        wrong=self.a.post('/api/records/banktxn',json={'data':{'name':'Falsch','bankaccount':bank2,'date':'2026-11-05','amount':'5','reference':'x','charge':ch['id']},'status':'Zuordnung geprüft'}); self.assertEqual(wrong.status_code,400)
        tx=self.a.get('/api/records?kind=banktxn').json()[0]; data={**tx['data'],'amount':'200.00','charge':ch['id']}; r=self.a.put(f"/api/records/{tx['id']}",json={'version':tx['version'],'status':'Zuordnung geprüft','data':data}); self.assertEqual(r.status_code,200,r.text)
        self.assertEqual(self.a.get('/api/insights').json()['arrears'][0]['amount'],43075)
    def test_05_invoice_four_eyes_book(self):
        doc=self.make('document',{'name':'Rechnungsbeleg','property':self.prop,'kind':'Rechnung'},'Aktiv'); att=self.b.post(f'/api/records/{doc}/attachment',json={'name':'beleg.txt','base64':base64.b64encode(b'testbeleg').decode()}); self.assertEqual(att.status_code,200); self.assertEqual(self.a.get('/api/attachment/'+str(att.json()['id'])).content,b'testbeleg')
        data={'name':'RE-1','property':self.prop,'vendor':self.vendor,'document':doc,'date':'2026-11-01','due':'2026-11-30','amount':'120.50'}; inv=self.make('invoice',data,'Zur Freigabe',self.b)
        self.assertEqual(self.b.post(f'/api/approve/{inv}',json={}).status_code,403); self.assertEqual(self.a.post('/api/records/invoice',json={'data':data,'status':'Zur Freigabe'}).status_code,409)
        self.assertEqual(self.a.post(f'/api/approve/{inv}',json={}).status_code,200)
        debit=self.make('account',{'name':'Reparatur','client':self.client,'kind':'Aufwand'},'Aktiv'); credit=self.make('account',{'name':'Verbindlichkeiten','client':self.client,'kind':'Passiv'},'Aktiv'); wrong=self.make('account',{'name':'Fremdkonto','client':self.client2,'kind':'Passiv'},'Aktiv')
        self.assertEqual(self.a.post(f'/api/book/{inv}',json={'debit':debit,'credit':wrong}).status_code,400); self.assertEqual(self.a.post(f'/api/book/{inv}',json={'debit':debit,'credit':credit}).status_code,200); self.assertEqual(self.a.post(f'/api/book/{inv}',json={'debit':debit,'credit':credit}).status_code,400)
        j=self.a.get('/api/journal').json(); self.assertEqual(sum(x['debit'] for x in j),sum(x['credit'] for x in j)); self.assertEqual(sum(x['debit'] for x in j),12050)
    def test_06_maintenance_proof(self):
        a=self.make('asset',{'name':'Lift 1','property':self.prop,'kind':'Lift'},'Aktiv'); r=self.a.post('/api/records/maintenance',json={'data':{'name':'Prüfung','asset':a,'due':'2026-10-01'},'status':'Erledigt'}); self.assertEqual(r.status_code,400)
    def test_07_integrations(self):
        self.assertEqual(self.a.put('/api/integrations/bank',json={'provider':'Testbank','secret_env':'MASTERDESK_BANK_TOKEN'}).status_code,200); b=next(x for x in self.a.get('/api/integrations').json() if x['id']=='bank'); self.assertEqual(b['state'],'BLOCKED_EXTERNAL'); self.assertEqual(b['config']['provider'],'Testbank')
        self.assertEqual(self.a.put('/api/integrations/bank',json={'secret_env':'secret-token'}).status_code,400)
    def test_08_damage_workflow(self):
        d=self.make('damage',{'name':'Rohrbruch','property':self.prop,'unit':self.unit,'date':'2026-11-20','priority':'Dringend'},'Offen'); r=self.a.post(f'/api/damage/{d}/case',json={}); self.assertEqual(r.status_code,200,r.text); cid=r.json()['case']; self.assertEqual(self.a.post(f'/api/damage/{d}/case',json={}).json()['case'],cid); self.assertEqual(self.a.get(f'/api/records/{d}').json()['data']['case'],cid)
    def test_09_area_distribution(self):
        unit2=self.make('unit',{'name':'Top 2','property':self.prop,'kind':'Wohnung','area':'68.2'},'Aktiv'); cost=self.make('cost',{'name':'Reinigung','property':self.prop,'period':'2026','amount':'100.01','category':'Reinigung'},'Aktiv'); r=self.a.post('/api/calculation/costs',json={'property':self.prop,'costs':[cost],'units':[self.unit,unit2]}); self.assertEqual(r.status_code,200,r.text); self.assertEqual(sum(x['amount'] for x in r.json()['allocation']),10001); self.assertEqual(sorted(x['amount'] for x in r.json()['allocation']),[5000,5001])
    def test_10_csv_preview(self):
        body={'csv':'name;kind;email\nCSV Kontakt;Person;test@example.test\n','preview':True}; self.assertEqual(self.a.post('/api/csv/import/contact',json=body).json()['count'],1); self.assertFalse(any(x['name']=='CSV Kontakt' for x in self.a.get('/api/records?kind=contact').json())); body['preview']=False; self.assertEqual(self.a.post('/api/csv/import/contact',json=body).json()['count'],1); self.assertTrue(any(x['name']=='CSV Kontakt' for x in self.a.get('/api/records?kind=contact').json()))
    def test_11_message_workflow_and_task(self):
        m=self.make('message',{'name':'Neuer Schaden','property':self.prop,'contact':self.person,'channel':'Telefon','direction':'Eingang','date':'2026-11-29','body':'Wasser tropft'},'Erfasst')
        self.assertEqual(self.r.post(f'/api/message/{m}/case',json={}).status_code,403)
        cid=self.a.post(f'/api/message/{m}/case',json={}).json()['case']
        self.assertEqual(self.a.post(f'/api/message/{m}/case',json={}).json()['case'],cid)
        self.assertEqual(self.a.get(f'/api/records/{cid}').json()['data']['notes'],'Wasser tropft')
        t=self.make('task',{'name':'Rückruf','property':self.prop,'case':cid,'priority':'Hoch'},'Offen')
        r=self.a.get(f'/api/records/{t}').json(); self.assertEqual(self.a.put(f'/api/records/{t}',json={'data':r['data'],'status':'Erledigt','version':r['version']}).status_code,200)
        self.assertEqual(self.a.get(f'/api/records/{t}').json()['status'],'Erledigt')
        self.assertEqual(self.a.post('/api/records/task',json={'data':{'name':'Mismatch','property':self.prop2,'case':cid,'priority':'Normal'}}).status_code,400)
    def test_12_management_reports(self):
        from datetime import date
        year=str(date.today().year)
        self.make('fee',{'name':'Honorar','property':self.prop,'period':year+'-01','amount':'200'},'Aktiv')
        emp=self.make('employee',{'name':'Test MA','rate':'40'},'Aktiv')
        self.make('time',{'name':'Buchhaltung','property':self.prop,'employee':emp,'date':year+'-01-01','hours':'2.5'},'Aktiv')
        self.make('reserve',{'name':'Rücklage','property':self.prop,'date':year+'-01-01','balance':'5000','monthly':'200'},'Aktiv')
        self.make('project',{'name':'Dach','property':self.prop,'budget':'6000'},'Geplant')
        self.make('contract',{'name':'Reinigung','property':self.prop,'contact':self.vendor,'kind':'Reinigung','due':year+'-01-01'},'Aktiv')
        report=self.a.get('/api/management');self.assertEqual(report.status_code,200,report.text); d=report.json()
        x=next(x for x in d['profit'] if x['id']==self.prop);self.assertEqual(x['fees'],20000);self.assertEqual(x['labor'],10000);self.assertEqual(x['margin'],10000)
        self.assertEqual(next(x for x in d['forecast'] if x['id']==self.prop)['scenario'],140000)
        self.assertTrue(any(x['name']=='Reinigung' for x in d['renew']))
        self.assertTrue(any(x['id']==self.prop for x in d['health']))
        self.assertEqual(TestClient(app).get('/api/management').status_code,401)
    def test_13_missing_cost_rate(self):
        from datetime import date
        emp=self.make('employee',{'name':'Ohne Kostensatz'},'Aktiv')
        self.make('time',{'name':'Zeit','property':self.prop,'employee':emp,'date':date.today().isoformat(),'hours':'1'},'Aktiv')
        x=next(x for x in self.a.get('/api/management').json()['profit'] if x['id']==self.prop)
        self.assertIsNone(x['margin']);self.assertEqual(x['missing'],1)
    def test_14_portal_isolation(self):
        b={'email':'tenant@example.test','password':'TenantSecure!1234','role':'tenant','contact':self.person}
        self.assertEqual(self.b.post('/api/portal-admin/users',json=b).status_code,403)
        r=self.a.post('/api/portal-admin/users',json=b);self.assertEqual(r.status_code,200,r.text);pid=r.json()['id']
        p=TestClient(app);self.assertEqual(p.post('/api/portal/login',json=b).status_code,200)
        me=p.get('/api/portal/me').json();self.assertEqual([u['id'] for u in me['units']],[self.unit]);self.assertEqual(p.get('/api/records').status_code,401)
        self.assertEqual(p.post('/api/portal/damages',json={'unit':self.unit,'name':'Leck','notes':'Tropft'}).status_code,403)
        p.headers['X-CSRF-Token']=me['csrf'];other=self.make('unit',{'name':'Andere Top','property':self.prop2,'kind':'Wohnung','area':'50'},'Aktiv')
        self.assertEqual(p.post('/api/portal/damages',json={'unit':other,'name':'Leck','notes':'Tropft'}).status_code,403)
        r=p.post('/api/portal/damages',json={'unit':self.unit,'name':'Leck','notes':'Tropft'});self.assertEqual(r.status_code,200,r.text)
        self.assertEqual(self.a.get('/api/records/'+str(r.json()['id'])).json()['data']['property'],self.prop)
        self.assertEqual(len(p.get('/api/portal/me').json()['damages']),1)
        owner=self.make('contact',{'name':'Eigentümer','kind':'Person'},'Aktiv');self.make('ownership',{'name':'Anteil','unit':self.unit,'contact':owner,'numerator':'1','denominator':'1','start':'2020-01-01'},'Aktiv')
        ob={'email':'owner@example.test','password':'OwnerSecure!1234','role':'owner','contact':owner};self.assertEqual(self.a.post('/api/portal-admin/users',json=ob).status_code,200);o=TestClient(app);self.assertEqual(o.post('/api/portal/login',json=ob).status_code,200);self.assertEqual(o.get('/api/portal/me').json()['damages'],[]);self.assertNotIn('lease',o.get('/api/portal/me').json()['units'][0])
        self.assertEqual(self.a.post(f'/api/portal-admin/users/{pid}/disable',json={}).status_code,200);self.assertEqual(p.get('/api/portal/me').status_code,401)
if __name__=='__main__': unittest.main(verbosity=2)
