from __future__ import annotations
import os, json, sqlite3, secrets, hashlib, hmac, time, csv, io, re, base64
from pathlib import Path
from datetime import date, datetime, timezone, timedelta
from decimal import Decimal, InvalidOperation, ROUND_HALF_UP
from fractions import Fraction
from contextlib import contextmanager
from fastapi import FastAPI, Request, HTTPException, Depends
from fastapi.responses import FileResponse, JSONResponse, Response
from fastapi.staticfiles import StaticFiles
from schema import SCHEMA
ROOT=Path(__file__).resolve().parent
DATA=Path(os.environ.get('MASTERDESK_DATA',ROOT/'data')); DATA.mkdir(parents=True,exist_ok=True)
DB=DATA/'masterdesk.sqlite3'
MODULES=json.loads((ROOT/'modules.json').read_text())
app=FastAPI(title='MasterDesk pro – Hausverwaltung',docs_url=None,redoc_url=None,openapi_url=None)
app.mount('/static',StaticFiles(directory=ROOT/'static'),name='static')
@contextmanager
def db():
    c=sqlite3.connect(DB,timeout=10); c.row_factory=sqlite3.Row; c.execute('PRAGMA foreign_keys=ON'); c.execute('PRAGMA busy_timeout=10000')
    try:
        yield c; c.commit()
    except: c.rollback(); raise
    finally: c.close()
def now(): return datetime.now(timezone.utc).isoformat(timespec='seconds')
def fail(msg,code=400): raise HTTPException(code,msg)
def password_hash(p,salt=None):
    salt=salt or secrets.token_hex(16); return salt+'$'+hashlib.pbkdf2_hmac('sha256',p.encode(),bytes.fromhex(salt),600000).hex()
def init():
    with db() as c:
        c.executescript('''PRAGMA journal_mode=WAL;
        CREATE TABLE IF NOT EXISTS users(id INTEGER PRIMARY KEY,email TEXT UNIQUE NOT NULL,password TEXT NOT NULL,role TEXT NOT NULL);
        CREATE TABLE IF NOT EXISTS sessions(token TEXT PRIMARY KEY,user_id INTEGER REFERENCES users(id),csrf TEXT NOT NULL,expires INTEGER NOT NULL);
        CREATE TABLE IF NOT EXISTS records(id INTEGER PRIMARY KEY,kind TEXT NOT NULL,name TEXT NOT NULL,status TEXT NOT NULL,data TEXT NOT NULL,version INTEGER NOT NULL DEFAULT 1,created TEXT NOT NULL,updated TEXT NOT NULL,creator INTEGER NOT NULL REFERENCES users(id));
        CREATE INDEX IF NOT EXISTS kind_index ON records(kind,status);
        CREATE TABLE IF NOT EXISTS links(source INTEGER REFERENCES records(id),field TEXT,target INTEGER REFERENCES records(id),PRIMARY KEY(source,field));
        CREATE INDEX IF NOT EXISTS link_target ON links(target);
        CREATE TABLE IF NOT EXISTS audit(id INTEGER PRIMARY KEY,at TEXT,user_id INTEGER,action TEXT,record_id INTEGER,detail TEXT);
        CREATE TABLE IF NOT EXISTS attachments(id INTEGER PRIMARY KEY,record_id INTEGER REFERENCES records(id),name TEXT,bytes BLOB,sha256 TEXT,created TEXT);
        CREATE TABLE IF NOT EXISTS integrations(name TEXT PRIMARY KEY,settings TEXT,updated TEXT);
        CREATE TABLE IF NOT EXISTS journals(id INTEGER PRIMARY KEY,client INTEGER REFERENCES records(id),source INTEGER REFERENCES records(id) UNIQUE,day TEXT,description TEXT,created TEXT,creator INTEGER);
        CREATE TABLE IF NOT EXISTS journal_lines(journal INTEGER REFERENCES journals(id),account INTEGER REFERENCES records(id),debit INTEGER NOT NULL,credit INTEGER NOT NULL,CHECK(debit>=0 AND credit>=0 AND (debit=0 OR credit=0)));
        ''')
init()
@app.middleware('http')
async def security(request,call_next):
    if request.headers.get('content-length','').isdigit() and int(request.headers['content-length'])>15*1024*1024: return JSONResponse({'detail':'Anfrage zu groß'},413)
    res=await call_next(request)
    res.headers.update({'X-Content-Type-Options':'nosniff','X-Frame-Options':'DENY','Referrer-Policy':'no-referrer','Cache-Control':'no-store','Content-Security-Policy':"default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; object-src 'none'; base-uri 'none'; frame-ancestors 'none'"})
    return res
def audit(c,u,action,rid=None,detail=None): c.execute('INSERT INTO audit(at,user_id,action,record_id,detail) VALUES(?,?,?,?,?)',(now(),u['id'],action,rid,json.dumps(detail or {},ensure_ascii=False)))
def auth(req:Request):
    token=req.cookies.get('md_session',''); hashed=hashlib.sha256(token.encode()).hexdigest()
    with db() as c: row=c.execute('SELECT u.id,u.email,u.role,s.csrf FROM sessions s JOIN users u ON u.id=s.user_id WHERE token=? AND expires>?',(hashed,int(time.time()))).fetchone()
    if not row: fail('Bitte anmelden',401)
    u=dict(row)
    if req.method not in ('GET','HEAD','OPTIONS') and not hmac.compare_digest(req.headers.get('X-CSRF-Token',''),u['csrf']): fail('Ungültiger CSRF-Token',403)
    return u
def write(u):
    if u['role'] not in ('admin','operator'): fail('Nur Lesezugriff',403)
def admin(u):
    if u['role']!='admin': fail('Administrator erforderlich',403)
@app.get('/')
def home(): return FileResponse(ROOT/'static/index.html')
@app.get('/api/setup')
def setup_status():
    with db() as c: return {'initialized':bool(c.execute('SELECT 1 FROM users LIMIT 1').fetchone())}
@app.post('/api/setup')
def setup(body:dict):
    email=str(body.get('email','')).strip().lower(); pw=str(body.get('password',''))
    if '@' not in email or len(pw)<12 or len(pw)>256: fail('E-Mail und mindestens 12 Zeichen Passwort erforderlich')
    with db() as c:
        c.execute('BEGIN IMMEDIATE')
        if c.execute('SELECT 1 FROM users LIMIT 1').fetchone(): fail('Bereits eingerichtet',409)
        c.execute('INSERT INTO users(email,password,role) VALUES(?,?,?)',(email,password_hash(pw),'admin'))
    return {'ok':True}
ATTEMPTS={}
@app.post('/api/login')
def login(body:dict,req:Request):
    key=req.client.host if req.client else 'local'; stamp=time.monotonic(); recent=[x for x in ATTEMPTS.get(key,[]) if stamp-x<300]
    if len(recent)>=12: fail('Zu viele Anmeldeversuche, später erneut versuchen',429)
    ATTEMPTS[key]=recent+[stamp]; email=str(body.get('email','')).lower().strip(); pw=str(body.get('password',''))
    if len(pw)>256: fail('Anmeldung fehlgeschlagen',401)
    with db() as c:
        row=c.execute('SELECT * FROM users WHERE email=?',(email,)).fetchone()
        if not row or not hmac.compare_digest(row['password'],password_hash(pw,row['password'].split('$')[0])): fail('Anmeldung fehlgeschlagen',401)
        token=secrets.token_urlsafe(32); csrf=secrets.token_urlsafe(24); c.execute('DELETE FROM sessions WHERE expires<?',(int(time.time()),)); c.execute('INSERT INTO sessions VALUES(?,?,?,?)',(hashlib.sha256(token.encode()).hexdigest(),row['id'],csrf,int(time.time())+28800)); ATTEMPTS.pop(key,None)
    res=JSONResponse({'ok':True}); res.set_cookie('md_session',token,httponly=True,samesite='strict',secure=os.environ.get('MASTERDESK_HTTPS')=='1',max_age=28800); return res
@app.post('/api/logout')
def logout(req:Request,u=Depends(auth)):
    with db() as c: c.execute('DELETE FROM sessions WHERE token=?',(hashlib.sha256(req.cookies['md_session'].encode()).hexdigest(),))
    res=JSONResponse({'ok':True}); res.delete_cookie('md_session'); return res
@app.get('/api/me')
def me(u=Depends(auth)): return u
@app.get('/api/catalog')
def catalog(u=Depends(auth)): return {'modules':MODULES,'schema':SCHEMA}
@app.get('/api/users')
def users(u=Depends(auth)):
    admin(u)
    with db() as c: return [dict(x) for x in c.execute('SELECT id,email,role FROM users')]
@app.post('/api/users')
def newuser(body:dict,u=Depends(auth)):
    admin(u); email=str(body.get('email','')).strip().lower(); pw=str(body.get('password','')); role=body.get('role')
    if '@' not in email or not 12<=len(pw)<=256 or role not in ('admin','operator','reader'): fail('Ungültige Benutzerdaten')
    try:
        with db() as c: c.execute('INSERT INTO users(email,password,role) VALUES(?,?,?)',(email,password_hash(pw),role)); audit(c,u,'user.create',detail={'email':email,'role':role})
    except sqlite3.IntegrityError: fail('E-Mail bereits vorhanden',409)
    return {'ok':True}
def unpack(r):
    return dict(id=r['id'],kind=r['kind'],name=r['name'],status=r['status'],data=json.loads(r['data']),version=r['version'],created=r['created'],updated=r['updated'],creator=r['creator'])
def get(c,rid,kind=None):
    r=c.execute('SELECT * FROM records WHERE id=?',(rid,)).fetchone()
    if not r or (kind and r['kind']!=kind): fail('Datensatz nicht gefunden',404)
    return unpack(r)
def allkind(c,kind): return [unpack(r) for r in c.execute("SELECT * FROM records WHERE kind=? AND status!='Archiviert' ORDER BY id",(kind,))]
def cents(v):
    try:
        d=Decimal(str(v).replace(',','.'))
        if not d.is_finite() or abs(d)>Decimal('99999999999') or d!=d.quantize(Decimal('.01')): raise ValueError()
        return int(d*100)
    except (InvalidOperation,ValueError,OverflowError): fail('Geldbetrag mit maximal zwei Dezimalstellen erforderlich')
def prop(c,r,seen=None):
    seen=seen or set()
    if r['id'] in seen: return None
    seen.add(r['id']); d=r['data']
    if r['kind']=='property': return r['id']
    if d.get('property'): return d['property']
    for key in ('unit','lease','asset','damage','case','project','meeting','tender','meter','policy','order','invoice'):
        if d.get(key):
            p=prop(c,get(c,d[key]),seen)
            if p: return p
    return None
def client_of(c,r):
    if r['kind']=='client': return r['id']
    if r['data'].get('client'): return r['data']['client']
    p=prop(c,r)
    return get(c,p,'property')['data']['client'] if p else None
def validate(c,kind,data,status,old=None):
    if kind not in SCHEMA: fail('Unbekannter Datentyp',404)
    spec=SCHEMA[kind]; out={}
    if status not in spec['states']: fail('Ungültiger Status')
    for field in spec['fields']:
        k=field['key']; v=data.get(k); t=field['type']
        if v is None or v=='':
            if field['required']: fail(field['label']+' fehlt')
            continue
        if t=='ref':
            try: v=int(v)
            except (ValueError,TypeError): fail('Ungültige Verknüpfung')
            target=get(c,v,field['options'])
            if target['status']=='Archiviert': fail('Archivierte Verknüpfung: '+field['label'])
        elif t=='money':
            v=cents(v)
            if kind not in ('banktxn','bankaccount','budget') and v<0: fail(field['label']+' darf nicht negativ sein')
        elif t=='number':
            try:
                d=Decimal(str(v).replace(',','.'))
                if not d.is_finite() or d<0 or d>Decimal('1000000000000'): raise ValueError()
                if k in ('numerator','denominator') and d!=d.to_integral_value(): raise ValueError()
                v=str(d)
            except (InvalidOperation,ValueError): fail('Ungültige Zahl: '+field['label'])
        elif t=='date':
            try: v=date.fromisoformat(str(v)).isoformat()
            except ValueError: fail('Ungültiges Datum: '+field['label'])
        elif t=='select':
            if v not in field['options']: fail('Ungültige Auswahl: '+field['label'])
        else:
            v=str(v).strip()
            if len(v)>20000: fail('Text zu lang')
            if field['required'] and not v: fail(field['label']+' fehlt')
        out[k]=v
    if out.get('start') and out.get('end') and out['start']>out['end']: fail('Ende liegt vor Beginn')
    if kind=='ownership' and not (0<int(out['numerator'])<=int(out['denominator'])): fail('Ungültiger Anteil')
    if kind=='unit' and Decimal(out['area'])<=0: fail('Fläche muss positiv sein')
    if kind=='property' and old and old['data']['client']!=out['client']: fail('Rechtsträgerwechsel erfordert kontrollierte Migration')
    if old:
        for field in spec['fields']:
            if field['type']=='ref' and field['key'] in ('property','unit','client','lease','bankaccount') and old['data'].get(field['key'])!=out.get(field['key']) and c.execute('SELECT 1 FROM links WHERE target=?',(old['id'],)).fetchone(): fail('Verknüpfter Stammdatensatz: Änderung des Bezugs erfordert kontrollierte Migration')
    if kind=='invoice':
        if out.get('net',0)>out['amount']: fail('Netto größer als Brutto')
        if status in ('Freigegeben','Gebucht') and (not old or old['status']!=status): fail('Freigabe/Buchung nur über gesonderte Aktion')
        if old and old['status'] in ('Freigegeben','Gebucht'): fail('Freigegebene Rechnungen sind gesperrt')
        for r in allkind(c,'invoice'):
            if (not old or r['id']!=old['id']) and r['name'].casefold()==out['name'].casefold() and r['data']['vendor']==out['vendor'] and client_of(c,r)==get(c,out['property'],'property')['data']['client']: fail('Mögliche Doppelrechnung',409)
    if kind=='charge':
        if status=='Intern bestätigt' and get(c,out['lease'],'lease')['data']['regime']!='Fachlich geprüft': fail('Rechtsstatus ungeklärt')
        if not re.fullmatch(r'\d{4}-(0[1-9]|1[0-2])',out['period']): fail('Periode: JJJJ-MM')
        if old and old['status']=='Intern bestätigt': fail('Bestätigte Forderung gesperrt')
        for r in allkind(c,'charge'):
            if (not old or r['id']!=old['id']) and r['data']['lease']==out['lease'] and r['data']['period']==out['period']: fail('Vorschreibung für Periode bereits vorhanden',409)
    if kind=='banktxn':
        if out.get('charge') and out.get('invoice'): fail('Nur eine Zuordnung zulässig')
        acct=get(c,out['bankaccount'],'bankaccount')
        for field in ('charge','invoice'):
            if out.get(field) and client_of(c,get(c,out[field]))!=acct['data']['client']: fail('Falscher Rechtsträger bei Zahlungszuordnung')
        if out.get('charge') and out['amount']<=0 or out.get('invoice') and out['amount']>=0: fail('Zahlungsrichtung unplausibel')
        if status=='Zuordnung geprüft' and not (out.get('charge') or out.get('invoice')): fail('Zuordnung erforderlich')
        if status=='Zuordnung geprüft' and out.get('charge') and get(c,out['charge'],'charge')['status']!='Intern bestätigt': fail('Forderung noch nicht bestätigt')
        if status=='Zuordnung geprüft' and out.get('invoice') and get(c,out['invoice'],'invoice')['status'] not in ('Freigegeben','Gebucht'): fail('Rechnung noch nicht freigegeben')
        if old and old['status']=='Zuordnung geprüft': fail('Geprüfte Bankbewegung gesperrt')
        for r in allkind(c,'banktxn'):
            if (not old or r['id']!=old['id']) and r['data']['bankaccount']==out['bankaccount'] and r['data']['reference']==out['reference']: fail('Bankreferenz bereits importiert',409)
    if kind=='maintenance' and status=='Erledigt' and not(out.get('completed') and out.get('evidence')): fail('Erledigungsdatum und Nachweis erforderlich')
    if kind in ('compliance','deadline','order','inspection') and status=='Erledigt' and not out.get('evidence'): fail('Nachweis erforderlich')
    if kind=='claim' and status=='Abgerechnet' and out.get('received',0)<out['claimed']: fail('Offener Erstattungsbetrag')
    if kind=='project' and Decimal(out.get('progress','0'))>100: fail('Fortschritt maximal 100 %')
    ps=set()
    if out.get('property'): ps.add(out['property'])
    for field in spec['fields']:
        if field['type']=='ref' and out.get(field['key']) and field['options'] not in ('contact','client','employee','account'):
            p=prop(c,get(c,out[field['key']]))
            if p: ps.add(p)
    if len(ps)>1: fail('Verknüpfungen gehören zu unterschiedlichen Liegenschaften')
    return out
def save(c,u,kind,data,status,old=None):
    out=validate(c,kind,data,status,old); dt=now()
    if old:
        rid=old['id']; c.execute('UPDATE records SET name=?,status=?,data=?,version=version+1,updated=? WHERE id=?',(out['name'],status,json.dumps(out,ensure_ascii=False),dt,rid)); c.execute('DELETE FROM links WHERE source=?',(rid,))
    else:
        rid=c.execute('INSERT INTO records(kind,name,status,data,created,updated,creator) VALUES(?,?,?,?,?,?,?)',(kind,out['name'],status,json.dumps(out,ensure_ascii=False),dt,dt,u['id'])).lastrowid
    for f in SCHEMA[kind]['fields']:
        if f['type']=='ref' and out.get(f['key']): c.execute('INSERT INTO links VALUES(?,?,?)',(rid,f['key'],out[f['key']]))
    audit(c,u,'update' if old else 'create',rid,{'kind':kind,'before':old['data'] if old else None,'after':out,'status':status}); return get(c,rid)
@app.get('/api/records')
def records(kind:str='',q:str='',u=Depends(auth)):
    with db() as c:
        rows=c.execute('SELECT * FROM records WHERE (?="" OR kind=?) AND (?="" OR name LIKE ? OR data LIKE ?) ORDER BY updated DESC,id DESC LIMIT 5000',(kind,kind,q,'%'+q+'%','%'+q+'%')).fetchall(); return [unpack(r) for r in rows]
@app.get('/api/records/{rid}')
def detail(rid:int,u=Depends(auth)):
    with db() as c:
        r=get(c,rid); r['related']=[dict(x) for x in c.execute('SELECT DISTINCT r.id,r.kind,r.name,r.status FROM links l JOIN records r ON (l.source=r.id AND l.target=?) OR (l.target=r.id AND l.source=?)',(rid,rid))]; r['attachments']=[dict(x) for x in c.execute('SELECT id,name,sha256,created FROM attachments WHERE record_id=?',(rid,))]; return r
@app.post('/api/records/{kind}')
def create(kind:str,body:dict,u=Depends(auth)):
    write(u)
    with db() as c: c.execute('BEGIN IMMEDIATE'); return save(c,u,kind,body.get('data',{}),body.get('status') or SCHEMA.get(kind,{'states':['']})['states'][0])
@app.put('/api/records/{rid}')
def update(rid:int,body:dict,u=Depends(auth)):
    write(u)
    with db() as c:
        c.execute('BEGIN IMMEDIATE'); old=get(c,rid)
        if body.get('version')!=old['version']: fail('Datensatz inzwischen geändert. Neu laden.',409)
        if body.get('status')=='Archiviert' and c.execute('SELECT 1 FROM links l JOIN records r ON r.id=l.source WHERE l.target=? AND r.status!="Archiviert"',(rid,)).fetchone(): fail('Aktive Verknüpfungen verhindern Archivierung',409)
        return save(c,u,old['kind'],body.get('data',{}),body.get('status',old['status']),old)
@app.post('/api/records/{rid}/attachment')
def attachment(rid:int,body:dict,u=Depends(auth)):
    write(u)
    try: content=base64.b64decode(body.get('base64',''),validate=True)
    except Exception: fail('Ungültige Datei')
    name=Path(str(body.get('name',''))).name
    if not name or not content or len(content)>10*1024*1024: fail('Dateigröße max. 10 MB')
    with db() as c:
        get(c,rid); aid=c.execute('INSERT INTO attachments(record_id,name,bytes,sha256,created) VALUES(?,?,?,?,?)',(rid,name,content,hashlib.sha256(content).hexdigest(),now())).lastrowid; audit(c,u,'attachment.add',rid,{'attachment':aid}); return {'id':aid}
@app.get('/api/attachment/{aid}')
def download(aid:int,u=Depends(auth)):
    from urllib.parse import quote
    with db() as c: r=c.execute('SELECT name,bytes FROM attachments WHERE id=?',(aid,)).fetchone()
    if not r: fail('Datei nicht gefunden',404)
    return Response(r['bytes'],media_type='application/octet-stream',headers={'Content-Disposition':"attachment; filename*=UTF-8''"+quote(r['name'],safe='')})
@app.post('/api/approve/{rid}')
def approve(rid:int,u=Depends(auth)):
    admin(u)
    with db() as c:
        c.execute('BEGIN IMMEDIATE'); r=get(c,rid,'invoice')
        if r['status']!='Zur Freigabe': fail('Rechnung nicht zur Freigabe')
        last=c.execute("SELECT user_id FROM audit WHERE record_id=? AND action IN ('create','update') ORDER BY id DESC LIMIT 1",(rid,)).fetchone()
        if r['creator']==u['id'] or (last and last['user_id']==u['id']): fail('Vier-Augen-Prinzip: anderer Benutzer als Ersteller und letzter Bearbeiter erforderlich',403)
        if not r['data'].get('document'): fail('Belegverknüpfung fehlt')
        if not c.execute('SELECT 1 FROM attachments WHERE record_id=?',(r['data']['document'],)).fetchone(): fail('Originalbeleg fehlt')
        c.execute("UPDATE records SET status='Freigegeben',version=version+1,updated=? WHERE id=?",(now(),rid)); audit(c,u,'invoice.approve',rid,{'version':r['version']}); return get(c,rid)
@app.post('/api/book/{rid}')
def book(rid:int,body:dict,u=Depends(auth)):
    admin(u)
    with db() as c:
        c.execute('BEGIN IMMEDIATE'); r=get(c,rid,'invoice')
        if r['status']!='Freigegeben': fail('Nur freigegebene Rechnung buchbar')
        client=client_of(c,r); debit=get(c,body.get('debit'),'account'); credit=get(c,body.get('credit'),'account')
        if debit['id']==credit['id'] or client_of(c,debit)!=client or client_of(c,credit)!=client: fail('Konten müssen verschieden sein und zum Rechtsträger gehören')
        if debit['status']=='Archiviert' or credit['status']=='Archiviert': fail('Konto archiviert')
        if r['data'].get('net',r['data']['amount'])!=r['data']['amount']: fail('Steueraufteilung nicht implementiert; Buchung gesperrt')
        amount=r['data']['amount']; jid=c.execute('INSERT INTO journals(client,source,day,description,created,creator) VALUES(?,?,?,?,?,?)',(client,rid,r['data']['date'],r['name'],now(),u['id'])).lastrowid
        c.executemany('INSERT INTO journal_lines VALUES(?,?,?,?)',[(jid,debit['id'],amount,0),(jid,credit['id'],0,amount)]); c.execute("UPDATE records SET status='Gebucht',version=version+1,updated=? WHERE id=?",(now(),rid)); audit(c,u,'invoice.book',rid,{'journal':jid}); return {'journal':jid}
@app.get('/api/journal')
def journal(u=Depends(auth)):
    with db() as c: return [dict(x) for x in c.execute('SELECT j.id,j.client,j.source,j.day,j.description,l.account,a.name AS account_name,l.debit,l.credit FROM journals j JOIN journal_lines l ON l.journal=j.id JOIN records a ON a.id=l.account ORDER BY j.id DESC,l.debit DESC')]
@app.post('/api/charges/generate')
def generate(body:dict,u=Depends(auth)):
    write(u); period=str(body.get('period','')); due=str(body.get('due',''))
    if not re.fullmatch(r'\d{4}-(0[1-9]|1[0-2])',period): fail('Periode ungültig')
    try: d=date.fromisoformat(due); start=date.fromisoformat(period+'-01'); end=(start.replace(day=28)+timedelta(days=4)).replace(day=1)-timedelta(days=1)
    except ValueError: fail('Datum ungültig')
    made=[]; skipped=[]
    with db() as c:
        c.execute('BEGIN IMMEDIATE'); existing={(r['data']['lease'],r['data']['period']) for r in allkind(c,'charge')}
        for r in allkind(c,'lease'):
            x=r['data']
            if r['status']!='Aktiv' or x['regime']!='Fachlich geprüft' or x['start']>start.isoformat() or x.get('end','9999-12-31')<end.isoformat() or (r['id'],period) in existing: skipped.append(r['name']); continue
            total=sum(x.get(k,0) for k in ('rent','operating','heating')); made.append(save(c,u,'charge',{'name':r['name']+' '+period,'lease':r['id'],'period':period,'due':due,'amount':str(Decimal(total)/100)},'Entwurf'))
    return {'created':len(made),'skipped':skipped}
@app.post('/api/bank/import')
def bank_import(body:dict,u=Depends(auth)):
    write(u); txt=str(body.get('csv','')); parsed=csv.DictReader(io.StringIO(txt.lstrip('\ufeff')),delimiter=';')
    if not {'datum','betrag','referenz','text'}.issubset(set(parsed.fieldnames or [])): fail('CSV-Kopf: datum;betrag;referenz;text')
    count=0; dup=0
    with db() as c:
        c.execute('BEGIN IMMEDIATE'); acct=get(c,body.get('bankaccount'),'bankaccount'); existing={r['data']['reference'] for r in allkind(c,'banktxn') if r['data']['bankaccount']==acct['id']}
        for x in parsed:
            if count+dup>=5000: fail('Maximal 5000 Zeilen')
            if x['referenz'] in existing: dup+=1; continue
            save(c,u,'banktxn',{'name':x['text'],'bankaccount':acct['id'],'date':x['datum'],'amount':x['betrag'],'reference':x['referenz']},'Erfasst'); count+=1; existing.add(x['referenz'])
    return {'created':count,'duplicates':dup}
@app.get('/api/audit')
def audit_list(u=Depends(auth)):
    admin(u)
    with db() as c: return [dict(x) for x in c.execute('SELECT id,at,user_id,action,record_id,detail FROM audit ORDER BY id DESC LIMIT 1000')]
PROVIDERS={'bank':'Bank / PSD2 / EBICS','mail':'E-Mail / Microsoft 365','ai':'KI-Modell','telephony':'Telefonie','signature':'Elektronische Signatur','messaging':'SMS / WhatsApp Business','accounting':'BMD / RZL','meter':'Messdienst / IoT','postal':'Postversand','legal':'Rechtsdaten / Indexwerte','insurance':'Versicherung','property':'Grundbuch / Immobilienportale'}
@app.get('/api/integrations')
def integrations(u=Depends(auth)):
    admin(u)
    with db() as c: saved={r['name']:json.loads(r['settings']) for r in c.execute('SELECT * FROM integrations')}
    return [{'id':k,'label':v,'config':saved.get(k,{}),'state':'BLOCKED_EXTERNAL','note':'Konfiguration gespeichert, Live-Adapter und Vertragstest noch offen.'} for k,v in PROVIDERS.items()]
@app.put('/api/integrations/{key}')
def integration(key:str,body:dict,u=Depends(auth)):
    admin(u)
    if key not in PROVIDERS: fail('Integration unbekannt',404)
    settings={k:str(body.get(k,''))[:1000] for k in ('provider','endpoint','client_id','secret_env','notes')}
    if settings['secret_env'] and not re.fullmatch(r'[A-Z][A-Z0-9_]{2,100}',settings['secret_env']): fail('Nur Name der Umgebungsvariable, kein Geheimnis')
    with db() as c: c.execute('INSERT INTO integrations VALUES(?,?,?) ON CONFLICT(name) DO UPDATE SET settings=excluded.settings,updated=excluded.updated',(key,json.dumps(settings),now())); audit(c,u,'integration.configure',detail={'integration':key})
    return {'state':'BLOCKED_EXTERNAL'}
@app.get('/api/insights')
def insights(u=Depends(auth)):
    with db() as c:
        by={k:allkind(c,k) for k in SCHEMA}; today=date.today().isoformat(); overdue=[]; warranty=[]; issues=[]; balances=[]; arrears=[]; claims=[]; patterns=[]; budgets=[]
        closed={'Erledigt','Abgerechnet','Archiviert','Durchgeführt','Gebucht','Intern bestätigt','Zuordnung geprüft'}
        for kind,rs in by.items():
            for r in rs:
                d=r['data']; due=d.get('due')
                if due and due<today and r['status'] not in closed: overdue.append({'id':r['id'],'kind':kind,'name':r['name'],'due':due,'status':r['status']})
        for a in by['asset']:
            w=a['data'].get('warranty');
            if w and w>=today: warranty.append({'id':a['id'],'kind':'asset','name':a['name'],'info':'Dokumentiertes Garantieende '+w})
            if not a['data'].get('due'): issues.append({'id':a['id'],'kind':'asset','name':a['name'],'info':'Nächster Prüftermin fehlt'})
        for p in by['property']:
            units=[r for r in by['unit'] if r['data']['property']==p['id']]
            if not units: issues.append({'id':p['id'],'kind':'property','name':p['name'],'info':'Keine Einheiten erfasst'})
            damages=[r for r in by['damage'] if r['data']['property']==p['id'] and r['status']!='Erledigt']
            if len(damages)>1: patterns.append({'id':p['id'],'kind':'property','name':p['name'],'info':f'{len(damages)} offene Schäden; Zusammenhang prüfen'})
        for a in by['bankaccount']:
            x=a['data']; balance=x.get('opening',0)+sum(t['data']['amount'] for t in by['banktxn'] if t['data']['bankaccount']==a['id'] and t['data']['date']>x.get('date','0000-00-00')); balances.append({'id':a['id'],'kind':'bankaccount','name':a['name'],'amount':balance})
        for ch in by['charge']:
            x=ch['data']; received=sum(t['data']['amount'] for t in by['banktxn'] if t['data'].get('charge')==ch['id'] and t['status']=='Zuordnung geprüft'); rest=x['amount']-received
            if ch['status']=='Intern bestätigt' and rest>0: arrears.append({'id':ch['id'],'kind':'charge','name':ch['name'],'amount':rest,'due':x['due'],'info':'Überfällig' if x['due']<today else 'Offen'})
        for cl in by['claim']:
            x=cl['data']; rest=x['claimed']-x.get('received',0)
            if rest>0: claims.append({'id':cl['id'],'kind':'claim','name':cl['name'],'amount':rest})
        for b in by['budget']:
            x=b['data']; budgets.append({'id':b['id'],'kind':'budget','name':b['name'],'amount':x.get('actual',0)-x['planned'],'info':'Ist minus Plan'})
        return {'counts':{k:len(v) for k,v in by.items()},'overdue':sorted(overdue,key=lambda a:a['due']),'warranty':warranty,'issues':issues,'balances':balances,'arrears':arrears,'claims':claims,'patterns':patterns,'budgets':budgets}
def display_data(kind,d):
    return {k:(str(Decimal(v)/100) if next((f['type'] for f in SCHEMA[kind]['fields'] if f['key']==k),None)=='money' else v) for k,v in d.items()}
@app.post('/api/damage/{rid}/case')
def damage_case(rid:int,u=Depends(auth)):
    write(u)
    with db() as c:
        c.execute('BEGIN IMMEDIATE'); r=get(c,rid,'damage'); d=r['data']
        if d.get('case'): return {'case':d['case']}
        case=save(c,u,'case',{'name':r['name'],'property':d['property'],'unit':d.get('unit'),'priority':d['priority'],'notes':d.get('notes','')},'Offen')
        save(c,u,'damage',{**display_data('damage',d),'case':case['id']},r['status'],r); return {'case':case['id']}
@app.post('/api/csv/import/{kind}')
def import_csv(kind:str,body:dict,u=Depends(auth)):
    write(u)
    if kind not in SCHEMA or kind in ('banktxn','invoice','charge','account','bankaccount','legalrule'): fail('CSV-Import für diesen Datentyp nicht freigegeben')
    txt=str(body.get('csv','')); parsed=csv.DictReader(io.StringIO(txt.lstrip('\ufeff')),delimiter=';')
    fields={f['key'] for f in SCHEMA[kind]['fields']}; required={f['key'] for f in SCHEMA[kind]['fields'] if f['required']}
    if not required.issubset(set(parsed.fieldnames or [])) or not set(parsed.fieldnames or []).issubset(fields): fail('CSV-Kopf muss Feldschlüssel enthalten: '+', '.join(sorted(required)))
    with db() as c:
        c.execute('BEGIN IMMEDIATE'); made=[]
        for i,x in enumerate(parsed,2):
            if i>1001: fail('Maximal 1000 Zeilen')
            try: made.append(save(c,u,kind,x,SCHEMA[kind]['states'][0]))
            except HTTPException as e: fail(f'Zeile {i}: {e.detail}',e.status_code)
        if body.get('preview',True): c.rollback(); return {'count':len(made),'preview':True}
        return {'count':len(made),'preview':False}
@app.get('/api/property/{rid}/overview')
def property_overview(rid:int,u=Depends(auth)):
    with db() as c:
        r=get(c,rid,'property'); groups={}
        for k in ('unit','asset','case','damage','maintenance','contract','project','invoice','charge','ownership','lease','deadline','compliance','key','meter'):
            groups[k]=[x for x in allkind(c,k) if prop(c,x)==rid]
        return {'property':r,'groups':groups}
@app.post('/api/calculation/costs')
def cost_preview(body:dict,u=Depends(auth)):
    """Explicit user-selected costs / units and area key; nonbinding simulation."""
    with db() as c:
        p=get(c,body.get('property'),'property'); ids=body.get('costs',[]); unit_ids=body.get('units',[])
        if not ids or not unit_ids or len(set(ids))!=len(ids) or len(set(unit_ids))!=len(unit_ids): fail('Eindeutige Kostenpositionen und Einheiten wählen')
        costs=[get(c,i,'cost') for i in ids]; units=[get(c,i,'unit') for i in unit_ids]
        if any(prop(c,r)!=p['id'] or r['status']=='Archiviert' for r in costs+units): fail('Alle Datensätze müssen zur gewählten Liegenschaft gehören und aktiv sein')
        if len({r['data']['period'] for r in costs})!=1: fail('Nur eine Abrechnungsperiode')
        total=sum(r['data']['amount'] for r in costs); areas=[Fraction(r['data']['area']) for r in units]; area=sum(areas); shares=[Fraction(total)*a/area for a in areas]; rounded=[int(s) for s in shares]; remainder=total-sum(rounded)
        for j in sorted(range(len(shares)),key=lambda j:(-(shares[j]-rounded[j]),units[j]['id']))[:remainder]: rounded[j]+=1
        return {'total':total,'allocation':[{'id':r['id'],'name':r['name'],'area':r['data']['area'],'amount':v} for r,v in zip(units,rounded)],'note':'Unverbindliche Flächenverteilung; kein Nachweis der rechtlichen Verrechenbarkeit oder des korrekten Schlüssels.'}
@app.get('/api/tender/{rid}/compare')
def compare(rid:int,u=Depends(auth)):
    with db() as c:
        get(c,rid,'tender'); quotes=[r for r in allkind(c,'quote') if r['data']['tender']==rid]; return sorted(quotes,key=lambda r:r['data']['amount'])
@app.get('/api/meter/{rid}/consumption')
def consumption(rid:int,u=Depends(auth)):
    with db() as c:
        get(c,rid,'meter'); rr=sorted([r for r in allkind(c,'reading') if r['data']['meter']==rid],key=lambda r:(r['data']['date'],r['id'])); result=[]
        for a,b in zip(rr,rr[1:]):
            delta=Decimal(b['data']['value'])-Decimal(a['data']['value']); result.append({'from':a['data']['date'],'to':b['data']['date'],'value':str(delta) if delta>=0 and a['data']['date']!=b['data']['date'] else None,'note':'Zählerwechsel, Rücklauf oder Doppelablesung prüfen' if delta<0 or a['data']['date']==b['data']['date'] else ''})
        return result
from improvements import register
register(app, db, auth, write, get, allkind, save, display_data, fail, prop)
from portal import register_portal
register_portal(app, db, auth, admin, get, allkind, save, audit, password_hash, fail, ROOT)
from mobile import register_mobile
register_mobile(app, db, auth, admin, get, allkind, save, audit, password_hash, fail, ROOT)
if __name__=='__main__':
    import uvicorn
    uvicorn.run(app,host='127.0.0.1',port=int(os.environ.get('PORT','8765')))
