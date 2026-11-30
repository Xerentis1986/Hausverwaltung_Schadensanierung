"""Separate local portal authentication and explicitly scoped data access.
No internal session or generic internal record endpoint is exposed to portal users.
"""
import hashlib, hmac, secrets, time, re
from datetime import date
from fastapi import Depends, Request
from fastapi.responses import JSONResponse, FileResponse

def register_portal(app, db, auth, admin, get, allkind, save, audit, password_hash, fail, ROOT):
    with db() as c:
        c.executescript('''CREATE TABLE IF NOT EXISTS portal_users(id INTEGER PRIMARY KEY,email TEXT NOT NULL UNIQUE,password TEXT NOT NULL,contact INTEGER NOT NULL REFERENCES records(id),role TEXT NOT NULL CHECK(role IN ('tenant','owner')),active INTEGER NOT NULL DEFAULT 1);
        CREATE TABLE IF NOT EXISTS portal_sessions(token TEXT PRIMARY KEY,portal_user INTEGER NOT NULL REFERENCES portal_users(id),csrf TEXT NOT NULL,expires INTEGER NOT NULL);
        CREATE TABLE IF NOT EXISTS portal_damage(damage INTEGER PRIMARY KEY REFERENCES records(id),portal_user INTEGER NOT NULL REFERENCES portal_users(id));''')
    attempts={}
    def portal_auth(req:Request):
        token=hashlib.sha256(req.cookies.get('md_portal','').encode()).hexdigest()
        with db() as c:
            r=c.execute('SELECT p.id,p.email,p.contact,p.role,s.csrf FROM portal_sessions s JOIN portal_users p ON p.id=s.portal_user WHERE s.token=? AND s.expires>? AND p.active=1',(token,int(time.time()))).fetchone()
        if not r: fail('Bitte am Portal anmelden',401)
        if req.method not in ('GET','HEAD','OPTIONS') and not hmac.compare_digest(req.headers.get('X-CSRF-Token',''),r['csrf']): fail('Ungültiger CSRF-Token',403)
        return dict(r)
    def scoped(c,u):
        today=date.today().isoformat(); kind='lease' if u['role']=='tenant' else 'ownership'; found={}
        contact=get(c,u['contact'],'contact')
        if contact['status']!='Aktiv': return found
        for r in allkind(c,kind):
            d=r['data']
            if r['status']!='Aktiv' or d['contact']!=u['contact'] or d['start']>today or (d.get('end') and d['end']<today): continue
            unit=get(c,d['unit'],'unit'); prop=get(c,unit['data']['property'],'property')
            if unit['status']=='Archiviert' or prop['status']!='Aktiv': continue
            found[unit['id']]={'id':unit['id'],'name':unit['name'],'property':prop['name'],'address':prop['data']['address']}
            if kind=='lease': found[unit['id']]['lease']={'start':d['start'],'end':d.get('end'),'rent':d['rent'],'operating':d.get('operating',0),'heating':d.get('heating',0)}
        return found
    @app.get('/portal')
    def portal_home(): return FileResponse(ROOT/'static/portal.html')
    @app.get('/api/portal-admin/users')
    def list_portal_users(u=Depends(auth)):
        admin(u)
        with db() as c: return [dict(r) for r in c.execute('SELECT id,email,contact,role,active FROM portal_users ORDER BY id')]
    @app.post('/api/portal-admin/users')
    def create_portal_user(body:dict,u=Depends(auth)):
        admin(u); email=str(body.get('email','')).strip().lower(); pw=str(body.get('password','')); role=body.get('role')
        if not re.fullmatch(r'[^\s@]+@[^\s@]+\.[^\s@]+',email) or not 12<=len(pw)<=256 or role not in ('tenant','owner'): fail('Ungültige Portaldaten')
        try: contact=int(body.get('contact'))
        except (TypeError,ValueError): fail('Kontakt auswählen')
        with db() as c:
            c.execute('BEGIN IMMEDIATE'); r=get(c,contact,'contact')
            if r['status']!='Aktiv': fail('Aktiver Kontakt erforderlich')
            if c.execute('SELECT 1 FROM portal_users WHERE email=?',(email,)).fetchone(): fail('Portal-E-Mail bereits vergeben',409)
            if not scoped(c,{'role':role,'contact':contact}): fail('Keine aktuell gültige aktive Zuordnung für diese Portalrolle vorhanden')
            pid=c.execute('INSERT INTO portal_users(email,password,contact,role) VALUES(?,?,?,?)',(email,password_hash(pw),contact,role)).lastrowid
            audit(c,u,'portal.user.create',detail={'portal_id':pid,'contact':contact,'role':role}); return {'id':pid}
    @app.post('/api/portal-admin/users/{pid}/disable')
    def disable(pid:int,u=Depends(auth)):
        admin(u)
        with db() as c:
            if not c.execute('UPDATE portal_users SET active=0 WHERE id=?',(pid,)).rowcount: fail('Portalbenutzer nicht gefunden',404)
            c.execute('DELETE FROM portal_sessions WHERE portal_user=?',(pid,)); audit(c,u,'portal.user.disable',detail={'portal_id':pid}); return {'ok':True}
    @app.post('/api/portal/login')
    def login(body:dict,req:Request):
        import os
        key=req.client.host if req.client else 'local'; stamp=time.monotonic(); recent=[x for x in attempts.get(key,[]) if stamp-x<300]
        if len(recent)>=12: fail('Zu viele Anmeldeversuche',429)
        attempts[key]=recent+[stamp]; email=str(body.get('email','')).strip().lower(); pw=str(body.get('password',''))
        if len(pw)>256: fail('Anmeldung fehlgeschlagen',401)
        with db() as c:
            r=c.execute('SELECT * FROM portal_users WHERE email=? AND active=1',(email,)).fetchone()
            if not r or not hmac.compare_digest(r['password'],password_hash(pw,r['password'].split('$')[0])): fail('Anmeldung fehlgeschlagen',401)
            token=secrets.token_urlsafe(32);csrf=secrets.token_urlsafe(24);c.execute('DELETE FROM portal_sessions WHERE expires<?',(int(time.time()),));c.execute('INSERT INTO portal_sessions VALUES(?,?,?,?)',(hashlib.sha256(token.encode()).hexdigest(),r['id'],csrf,int(time.time())+28800));attempts.pop(key,None)
        res=JSONResponse({'ok':True});res.set_cookie('md_portal',token,httponly=True,samesite='strict',secure=os.environ.get('MASTERDESK_HTTPS')=='1',max_age=28800);return res
    @app.post('/api/portal/logout')
    def logout(req:Request,u=Depends(portal_auth)):
        with db() as c:c.execute('DELETE FROM portal_sessions WHERE token=?',(hashlib.sha256(req.cookies['md_portal'].encode()).hexdigest(),))
        res=JSONResponse({'ok':True});res.delete_cookie('md_portal');return res
    @app.get('/api/portal/me')
    def me(u=Depends(portal_auth)):
        with db() as c:
            units=scoped(c,u); damages=[]
            for row in c.execute('SELECT damage FROM portal_damage WHERE portal_user=?',(u['id'],)):
                r=get(c,row['damage'],'damage')
                if r['data'].get('unit') in units and r['status']!='Archiviert': damages.append({'id':r['id'],'name':r['name'],'status':r['status'],'date':r['data']['date'],'unit':units[r['data']['unit']]['name']})
            return {'email':u['email'],'role':u['role'],'csrf':u['csrf'],'units':list(units.values()),'damages':damages}
    @app.post('/api/portal/damages')
    def create_damage(body:dict,u=Depends(portal_auth)):
        try: unit_id=int(body.get('unit'))
        except (ValueError,TypeError): fail('Einheit auswählen')
        name=str(body.get('name','')).strip(); notes=str(body.get('notes','')).strip()
        if not name or len(name)>160 or not notes or len(notes)>4000: fail('Betreff und Beschreibung erforderlich (max. 160 / 4000 Zeichen)')
        with db() as c:
            c.execute('BEGIN IMMEDIATE')
            if unit_id not in scoped(c,u): fail('Keine Zugriffsberechtigung für diese Einheit',403)
            unit=get(c,unit_id,'unit'); pid=unit['data']['property']; actor=c.execute("SELECT id FROM users WHERE role='admin' ORDER BY id LIMIT 1").fetchone()
            if not actor: fail('Interner Empfänger fehlt',503)
            # Internal record creator is the system's designated receiving admin; audit explicitly identifies portal origin.
            receiver={'id':actor['id']}; r=save(c,receiver,'damage',{'name':name,'property':pid,'unit':unit_id,'date':date.today().isoformat(),'priority':'Normal','notes':notes},'Offen')
            c.execute('INSERT INTO portal_damage VALUES(?,?)',(r['id'],u['id'])); audit(c,receiver,'portal.damage.received',r['id'],{'portal_id':u['id'],'contact':u['contact']}); return {'id':r['id']}
