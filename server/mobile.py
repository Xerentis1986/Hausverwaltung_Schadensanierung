"""Same-origin mobile portal gateway. Explicit per-account publication, no generic ERP data exposure."""
import base64, hashlib, hmac, json, secrets, time, re, os, uuid, mimetypes
from pathlib import Path
from datetime import date
from fastapi import Request, Depends
from fastapi.responses import FileResponse, JSONResponse, Response
from decimal import Decimal, InvalidOperation

def register_mobile(app, db, auth, admin, get, allkind, save, audit, password_hash, fail, ROOT):
    folder=ROOT/'static/mobile'; catalog=json.loads((folder/'catalog.json').read_text()); views={v['id']:(k,v) for k,r in catalog.items() for v in r['views']}
    with db() as c:
        c.executescript('''CREATE TABLE IF NOT EXISTS mobile_users(id INTEGER PRIMARY KEY,email TEXT UNIQUE NOT NULL,password TEXT NOT NULL,name TEXT NOT NULL,role TEXT NOT NULL,context TEXT NOT NULL,active INTEGER DEFAULT 1,contact INTEGER REFERENCES records(id),unit INTEGER REFERENCES records(id));
        CREATE TABLE IF NOT EXISTS mobile_sessions(token TEXT PRIMARY KEY,uid INTEGER REFERENCES mobile_users(id),csrf TEXT NOT NULL,expires INTEGER NOT NULL);
        CREATE TABLE IF NOT EXISTS mobile_items(id TEXT PRIMARY KEY,uid INTEGER REFERENCES mobile_users(id),view TEXT NOT NULL,title TEXT NOT NULL,fields TEXT NOT NULL,status TEXT NOT NULL,origin TEXT NOT NULL,parent TEXT REFERENCES mobile_items(id),created TEXT NOT NULL,updated TEXT NOT NULL,erp_id INTEGER REFERENCES records(id));
        CREATE TABLE IF NOT EXISTS mobile_files(id TEXT PRIMARY KEY,item TEXT REFERENCES mobile_items(id),name TEXT NOT NULL,mime TEXT NOT NULL,bytes BLOB NOT NULL);
        CREATE TABLE IF NOT EXISTS mobile_replies(id INTEGER PRIMARY KEY,item TEXT REFERENCES mobile_items(id),author TEXT NOT NULL,body TEXT NOT NULL,created TEXT NOT NULL);
        CREATE INDEX IF NOT EXISTS mobile_item_uid ON mobile_items(uid,view);''')
    def stamp():return time.strftime('%Y-%m-%dT%H:%M:%SZ',time.gmtime())
    def digest(s):return hashlib.sha256(s.encode()).hexdigest()
    def txt(x,n=4000):
        if not isinstance(x,str) or len(x)>n:fail('Ungültige Textlänge')
        return x.strip()
    def user(c,uid):
        r=c.execute('SELECT id,email,name,role,context,active,contact,unit FROM mobile_users WHERE id=?',(uid,)).fetchone()
        if not r:fail('Portalbenutzer nicht gefunden',404)
        return dict(r)
    def valid_assignment(c,u):
        if not u['active']:return False
        if u['role'] not in ('tenant','owner'):return True
        if not u['contact'] or not u['unit']:return False
        today=date.today().isoformat();kind='lease' if u['role']=='tenant' else 'ownership'
        ct=get(c,u['contact'],'contact');un=get(c,u['unit'],'unit');pr=get(c,un['data']['property'],'property')
        return ct['status']=='Aktiv' and un['status']!='Archiviert' and pr['status']=='Aktiv' and any(r['status']=='Aktiv' and r['data'].get('contact')==u['contact'] and r['data'].get('unit')==u['unit'] and r['data'].get('start','9999')<=today and (not r['data'].get('end') or r['data']['end']>=today) for r in allkind(c,kind))
    def mobile_auth(req:Request):
        with db() as c:
            s=c.execute('SELECT * FROM mobile_sessions WHERE token=? AND expires>?',(digest(req.cookies.get('md_mobile','')),int(time.time()))).fetchone()
            if not s:fail('Bitte anmelden',401)
            u=user(c,s['uid']);u['csrf']=s['csrf']
            if not valid_assignment(c,u):fail('Portalzugang nicht aktiv',403)
            if req.method!='GET' and not hmac.compare_digest(u['csrf'],req.headers.get('X-CSRF-Token','')):fail('Ungültiger CSRF-Token',403)
            return u
    def aauth(u=Depends(auth)):admin(u);return u
    def item(c,i,uid=None):
        r=c.execute('SELECT * FROM mobile_items WHERE id=?',(i,)).fetchone()
        if not r or uid is not None and r['uid']!=uid:fail('Akte nicht gefunden',404)
        o=dict(r);o['fields']=json.loads(o['fields']);o['files']=[dict(x) for x in c.execute('SELECT id,name,mime,length(bytes) AS size FROM mobile_files WHERE item=?',(i,))];o['replies']=[dict(x) for x in c.execute('SELECT author,body,created FROM mobile_replies WHERE item=? ORDER BY id',(i,))];return o
    def putfiles(c,i,files):
        if not isinstance(files,list) or len(files)>8:fail('Maximal 8 Dateien')
        total=0
        for f in files:
            name=txt(f.get('name'),180);mime=f.get('mime'); b=f.get('base64','')
            if mime not in ('image/jpeg','image/png','image/webp','application/pdf','text/plain'):fail('Dateityp nicht erlaubt')
            try:raw=base64.b64decode(b,validate=True)
            except Exception:fail('Ungültige Datei')
            total+=len(raw)
            if not raw or len(raw)>5*1024*1024 or total>9*1024*1024:fail('Max. 5 MB pro Datei / 9 MB gesamt')
            if mime=='image/png' and not raw.startswith(b'\x89PNG\r\n\x1a\n') or mime=='image/jpeg' and not raw.startswith(b'\xff\xd8') or mime=='application/pdf' and not raw.startswith(b'%PDF-') or mime=='image/webp' and not(raw[:4]==b'RIFF' and raw[8:12]==b'WEBP'):fail('Datei stimmt nicht mit Typ überein')
            c.execute('INSERT INTO mobile_files VALUES(?,?,?,?,?)',(uuid.uuid4().hex,i,name,mime,raw))
    def add(c,uid,view,title,fields,origin,parent,files,request_id=None):
        i=request_id or uuid.uuid4().hex
        if not re.fullmatch('[a-f0-9]{32}',i):fail('Ungültige Vorgangskennung')
        old=c.execute('SELECT uid,origin FROM mobile_items WHERE id=?',(i,)).fetchone()
        if old:
            if old['uid']==uid and old['origin']==origin:return item(c,i,uid)
            fail('Kennung belegt',409)
        if parent:item(c,parent,uid)
        c.execute('INSERT INTO mobile_items VALUES(?,?,?,?,?,?,?,?,?,?,NULL)',(i,uid,view,title,json.dumps(fields,ensure_ascii=False),'Eingereicht' if origin=='portal' else 'Freigegeben',origin,parent,stamp(),stamp()));putfiles(c,i,files);return item(c,i,uid)
    @app.get('/mobile')
    def home():return FileResponse(folder/'index.html')
    @app.get('/mobile-admin')
    def dashboard():return FileResponse(folder/'admin.html')
    @app.get('/mobile-sw.js')
    def sw():return FileResponse(folder/'sw.js',media_type='application/javascript',headers={'Service-Worker-Allowed':'/mobile'})
    @app.get('/api/mobile/discovery')
    def discover():return {'product':'MasterDesk pro','portal_api':1,'roles':list(catalog),'login':'/mobile'}
    attempts={}
    @app.post('/api/mobile/login')
    def login(body:dict,req:Request):
        k=req.client.host if req.client else 'local';t=time.monotonic(); a=[x for x in attempts.get(k,[]) if t-x<300]
        if len(a)>=10:fail('Zu viele Anmeldeversuche',429)
        attempts[k]=a+[t];email=txt(body.get('email',''),254).lower();pw=txt(body.get('password',''),256)
        with db() as c:
            r=c.execute('SELECT * FROM mobile_users WHERE email=? AND active=1',(email,)).fetchone()
            if not r or not hmac.compare_digest(r['password'],password_hash(pw,r['password'].split('$')[0])):fail('Anmeldung fehlgeschlagen',401)
            if not valid_assignment(c,dict(r)):fail('Keine aktive Zuordnung',403)
            token=secrets.token_urlsafe(32);csrf=secrets.token_urlsafe(24);c.execute('DELETE FROM mobile_sessions WHERE expires<?',(int(time.time()),));c.execute('INSERT INTO mobile_sessions VALUES(?,?,?,?)',(digest(token),r['id'],csrf,int(time.time())+28800));attempts.pop(k,None)
        res=JSONResponse({'ok':True});res.set_cookie('md_mobile',token,httponly=True,samesite='strict',secure=os.getenv('MASTERDESK_HTTPS')=='1',max_age=28800);return res
    @app.post('/api/mobile/logout')
    def logout(req:Request,u=Depends(mobile_auth)):
        with db() as c:c.execute('DELETE FROM mobile_sessions WHERE token=?',(digest(req.cookies['md_mobile']),))
        res=JSONResponse({'ok':True});res.delete_cookie('md_mobile');return res
    @app.get('/api/mobile/me')
    def me(u=Depends(mobile_auth)):
        with db() as c:return {'user':u,'views':[dict((k,v) for k,v in x.items() if k!='rows') for x in catalog[u['role']]['views']],'items':[item(c,r['id'],u['id']) for r in c.execute('SELECT id FROM mobile_items WHERE uid=? ORDER BY updated DESC',(u['id'],))],'server_time':stamp()}
    @app.post('/api/mobile/items')
    def send(body:dict,u=Depends(mobile_auth)):
        vid=body.get('view'); entry=views.get(vid)
        if not entry or entry[0]!=u['role'] or not entry[1]['fields']:fail('Funktion nicht freigegeben',403)
        v=entry[1];fields=body.get('fields',{}); allowed={f[0]:f for f in v['fields']};clean={}
        if not isinstance(fields,dict) or set(fields)-set(allowed):fail('Unbekannte Felder')
        for key,f in allowed.items():
            val=txt(fields.get(key,''));typ=f[2]
            if typ=='select' and val not in f[3].split('|'):fail('Ungültige Auswahl: '+f[1])
            if typ=='number':
                try:
                    n=Decimal(val);assert n.is_finite() and 0<=n<=Decimal('1000000000')
                    if v['kind']=='survey':assert n in [1,2,3,4,5]
                except Exception:fail('Ungültiger Zahlenwert: '+f[1])
            if key in ('subject','description') and not val:fail('Bitte '+f[1]+' ausfüllen')
            clean[key]=val
        files=body.get('files',[]);parent=body.get('parent');kind=v['kind']
        if kind in ('photo','invoice','proxy','complete','check','acceptance') and not files:fail('Nachweis erforderlich')
        if kind in ('order','accept','vote','survey','check','bid','reply','acceptance','invoice','report','complete','change','appointment') and not parent:fail('Bitte freigegebene Akte auswählen')
        with db() as c:
            c.execute('BEGIN IMMEDIATE')
            if parent:
                pr=item(c,parent,u['id'])
                if pr['origin']!='verwaltung' and kind in ('order','accept','vote','survey','bid','check','reply'):fail('Freigabe erforderlich')
                if kind in ('vote','survey') and c.execute('SELECT 1 FROM mobile_items WHERE uid=? AND view=? AND parent=? AND origin="portal" AND id!=?',(u['id'],vid,parent,body.get('id',''))).fetchone():fail('Bereits erfasst',409)
            if kind=='check' and any(clean.get(k)!='Ja' for k in ('check1','check2')):fail('Kontrolle nicht vollständig; Mangel separat melden')
            if kind in ('bid','change','invoice'):
                net=Decimal(clean['quantity'])*Decimal(clean['unitprice']) if kind=='bid' else Decimal(clean['net']);clean['Netto (EUR)']=str(net.quantize(Decimal('.01')));clean['Brutto (EUR)']=str((net*(1+Decimal(clean['vat'])/100)).quantize(Decimal('.01')))
            return add(c,u['id'],vid,clean.get('subject') or clean.get('number') or v['name'],clean,'portal',parent,files,body.get('id'))
    @app.get('/api/mobile/file/{fid}')
    def file(fid:str,u=Depends(mobile_auth)):
        with db() as c:
            r=c.execute('SELECT f.* FROM mobile_files f JOIN mobile_items i ON i.id=f.item WHERE f.id=? AND i.uid=?',(fid,u['id'])).fetchone()
            if not r:fail('Datei nicht gefunden',404)
            from urllib.parse import quote
            return Response(r['bytes'],media_type=r['mime'],headers={'Content-Disposition':"attachment; filename*=UTF-8''"+quote(r['name'],safe='')})
    @app.get('/api/mobile-admin/data')
    def data(u=Depends(aauth)):
        with db() as c:return {'users':[user(c,r['id']) for r in c.execute('SELECT id FROM mobile_users')],'items':[item(c,r['id']) for r in c.execute('SELECT id FROM mobile_items ORDER BY updated DESC')],'contacts':[{'id':r['id'],'name':r['name']} for r in allkind(c,'contact')],'units':[{'id':r['id'],'name':r['name']} for r in allkind(c,'unit')],'roles':{k:{'name':v['name'],'views':[{'id':x['id'],'name':x['name'],'cols':x['cols']} for x in v['views']]} for k,v in catalog.items()}}
    @app.post('/api/mobile-admin/users')
    def create(body:dict,u=Depends(aauth)):
        email=txt(body.get('email',''),254).lower();pw=txt(body.get('password',''),256);role=body.get('role');name=txt(body.get('name',''),160);context=txt(body.get('context',''),240)
        if not re.fullmatch(r'[^\s@]+@[^\s@]+\.[^\s@]+',email) or len(pw)<12 or role not in catalog or not name:fail('E-Mail, Name, Rolle und Passwort (mind. 12 Zeichen) erforderlich')
        with db() as c:
            c.execute('BEGIN IMMEDIATE'); contact=body.get('contact') or None;unit=body.get('unit') or None
            if not valid_assignment(c,{'role':role,'contact':contact,'unit':unit,'active':1}):fail('Aktive Miet-/Eigentumszuordnung erforderlich')
            if c.execute('SELECT 1 FROM mobile_users WHERE email=?',(email,)).fetchone():fail('E-Mail bereits vergeben',409)
            uid=c.execute('INSERT INTO mobile_users(email,password,name,role,context,contact,unit) VALUES(?,?,?,?,?,?,?)',(email,password_hash(pw),name,role,context,contact,unit)).lastrowid;audit(c,u,'mobile.user.create',detail={'uid':uid,'role':role});return {'id':uid}
    @app.post('/api/mobile-admin/users/{uid}/disable')
    def disable(uid:int,u=Depends(aauth)):
        with db() as c:user(c,uid);c.execute('UPDATE mobile_users SET active=0 WHERE id=?',(uid,));c.execute('DELETE FROM mobile_sessions WHERE uid=?',(uid,));audit(c,u,'mobile.user.disable',detail={'uid':uid});return {'ok':True}
    @app.post('/api/mobile-admin/publish')
    def publish(body:dict,u=Depends(aauth)):
        with db() as c:
            uid=int(body['uid']);target=user(c,uid);view=body.get('view');entry=views.get(view)
            if not entry or entry[0]!=target['role'] or not target['active']:fail('Ziel nicht zulässig')
            fields=body.get('fields',{});fields={txt(k,100):txt(v) for k,v in fields.items()};o=add(c,uid,view,txt(body.get('title',''),180),fields,'verwaltung',None,body.get('files',[]));audit(c,u,'mobile.publish',detail={'uid':uid,'item':o['id']});return o
    @app.post('/api/mobile-admin/items/{i}/reply')
    def reply(i:str,body:dict,u=Depends(aauth)):
        status=body.get('status');message=txt(body.get('message',''))
        if status not in ('In Prüfung','Rückfrage','Freigegeben','Abgelehnt','Erledigt','Korrektur erforderlich'):fail('Ungültiger Status')
        with db() as c:
            item(c,i);c.execute('UPDATE mobile_items SET status=?,updated=? WHERE id=?',(status,stamp(),i))
            if message:c.execute('INSERT INTO mobile_replies(item,author,body,created) VALUES(?,?,?,?)',(i,'Hausverwaltung',message,stamp()))
            putfiles(c,i,body.get('files',[]));audit(c,u,'mobile.reply',detail={'item':i,'status':status});return item(c,i)
    @app.get('/api/mobile-admin/file/{fid}')
    def afile(fid:str,u=Depends(aauth)):
        with db() as c:
            r=c.execute('SELECT * FROM mobile_files WHERE id=?',(fid,)).fetchone()
            if not r:fail('Datei nicht gefunden',404)
            from urllib.parse import quote
            return Response(r['bytes'],media_type=r['mime'],headers={'Content-Disposition':"attachment; filename*=UTF-8''"+quote(r['name'],safe='')})
    @app.post('/api/mobile-admin/items/{i}/damage')
    def convert(i:str,u=Depends(aauth)):
        with db() as c:
            c.execute('BEGIN IMMEDIATE');r=item(c,i);target=user(c,r['uid'])
            if r['erp_id']:return {'id':r['erp_id']}
            if views[r['view']][1]['kind']!='damage' or r['origin']!='portal' or not target['unit'] or not valid_assignment(c,target):fail('Nur zugeordnete Schadensmeldung übernehmbar')
            un=get(c,target['unit'],'unit');p=un['data']['property'];d=save(c,u,'damage',{'name':r['title'],'property':p,'unit':target['unit'],'date':date.today().isoformat(),'priority':'Normal','notes':r['fields'].get('description','')},'Offen');
            for f in c.execute('SELECT name,bytes FROM mobile_files WHERE item=?',(i,)):
                c.execute('INSERT INTO attachments(record_id,name,bytes,sha256,created) VALUES(?,?,?,?,?)',(d['id'],f['name'],f['bytes'],hashlib.sha256(f['bytes']).hexdigest(),stamp()))
            c.execute('UPDATE mobile_items SET erp_id=?,status=?,updated=? WHERE id=?',(d['id'],'In Prüfung',stamp(),i));audit(c,u,'mobile.damage.import',d['id'],{'mobile_item':i});return {'id':d['id']}
