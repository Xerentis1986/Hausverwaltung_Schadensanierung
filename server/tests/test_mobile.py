import os,tempfile,sys,unittest,base64,uuid
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]));tmp=tempfile.TemporaryDirectory();os.environ['MASTERDESK_DATA']=tmp.name
from fastapi.testclient import TestClient
from app import app
class MobileTest(unittest.TestCase):
 def test_portals(self):
  a=TestClient(app);t=TestClient(app);o=TestClient(app);v=TestClient(app);h=TestClient(app);n=TestClient(app)
  self.assertEqual(a.get('/api/mobile/discovery').json()['portal_api'],1)
  self.assertEqual(t.get('/api/mobile/me').status_code,401)
  self.assertEqual(t.get('/api/mobile-admin/data').status_code,401)
  # Can run independently against a clean DB, or after old tests.
  a.post('/api/setup',json={'email':'admin@example.test','password':'Admin!secure12345'})
  self.assertEqual(a.post('/api/login',json={'email':'admin@example.test','password':'Admin!secure12345'}).status_code,200)
  a.headers['X-CSRF-Token']=a.get('/api/me').json()['csrf']
  def make(k,d):
   r=a.post('/api/records/'+k,json={'data':d,'status':'Aktiv'});self.assertEqual(r.status_code,200,r.text);return r.json()['id']
  cl=make('client',{'name':'Mobil Test','kind':'Eigentümergemeinschaft'});p=make('property',{'name':'Mobil Haus','client':cl,'address':'Testgasse','regime':'WEG'});un=make('unit',{'name':'Top M','property':p,'kind':'Wohnung','area':'65'});co=make('contact',{'name':'Mobil Bewohner','kind':'Person'});oc=make('contact',{'name':'Mobil Eigentümer','kind':'Person'});make('lease',{'name':'Mobil Mietvertrag','unit':un,'contact':co,'start':'2025-01-01','rent':'500','regime':'Fachlich geprüft'});make('ownership',{'name':'Mobil Eigentum','unit':un,'contact':oc,'start':'2025-01-01','numerator':1,'denominator':1})
  accounts={}
  for role,c,contact,unit in [('tenant',t,co,un),('owner',o,oc,un),('contractor',v,None,None),('caretaker',h,None,None),('notice',n,None,None)]:
   email=role+'@mobile.test';r=a.post('/api/mobile-admin/users',json={'email':email,'name':role,'password':'MobileSecure!1234','role':role,'context':'Mobil Haus','contact':contact,'unit':unit});self.assertEqual(r.status_code,200,r.text);accounts[role]=r.json()['id'];self.assertEqual(c.post('/api/mobile/login',json={'email':email,'password':'MobileSecure!1234'}).status_code,200);m=c.get('/api/mobile/me').json();self.assertEqual(m['user']['role'],role);self.assertTrue(all(x['id'].startswith(role+'-') for x in m['views']));c.headers['X-CSRF-Token']=m['user']['csrf'];self.assertEqual(c.get('/api/mobile-admin/data').status_code,401)
  self.assertEqual(sum(len(c.get('/api/mobile/me').json()['views']) for c in [t,o,v,h,n]),64)
  r=a.post('/api/mobile-admin/publish',json={'uid':accounts['contractor'],'view':'contractor-0','title':'Auftrag 123','fields':{'Leistung':'Reparatur'},'files':[{'name':'test.txt','mime':'text/plain','base64':base64.b64encode(b'Auftrag').decode()}]});self.assertEqual(r.status_code,200,r.text);x=r.json();self.assertEqual(v.get('/api/mobile/file/'+x['files'][0]['id']).content,b'Auftrag');self.assertEqual(t.get('/api/mobile/file/'+x['files'][0]['id']).status_code,404);self.assertEqual(t.get('/api/mobile/me').json()['items'],[])
  payload={'id':uuid.uuid4().hex,'view':'contractor-0','fields':{'decision':'Annehmen','description':'Termin folgt'},'parent':x['id'],'files':[]};self.assertEqual(t.post('/api/mobile/items',json=payload).status_code,403);r=v.post('/api/mobile/items',json=payload);self.assertEqual(r.status_code,200,r.text);i=r.json()['id'];self.assertEqual(v.post('/api/mobile/items',json=payload).json()['id'],i);self.assertEqual(a.post('/api/mobile-admin/items/'+i+'/reply',json={'status':'Freigegeben','message':'Danke','files':[]}).status_code,200);self.assertEqual(next(x for x in v.get('/api/mobile/me').json()['items'] if x['id']==i)['replies'][0]['body'],'Danke')
  damage={'view':'tenant-1','fields':{'subject':'Wasserschaden','location':'Bad','category':'Wasser','priority':'Normal','description':'Wasser am Boden','access':'Anrufen'},'files':[{'name':'nachweis.txt','mime':'text/plain','base64':base64.b64encode(b'Bildbeschreibung').decode()}]};r=t.post('/api/mobile/items',json=damage);self.assertEqual(r.status_code,200,r.text);di=r.json()['id'];self.assertEqual(o.get('/api/mobile/me').json()['items'],[]);r=a.post('/api/mobile-admin/items/'+di+'/damage',json={});self.assertEqual(r.status_code,200,r.text);self.assertEqual(a.get('/api/records/'+str(r.json()['id'])).json()['kind'],'damage')
  self.assertEqual(a.post('/api/mobile-admin/users/'+str(accounts['tenant'])+'/disable',json={}).status_code,200);self.assertEqual(t.get('/api/mobile/me').status_code,401)
if __name__=='__main__':unittest.main()
