"""Local, deterministic management reports. No legal conclusions or AI claims."""
from datetime import date,timedelta
from decimal import Decimal, ROUND_HALF_UP
from collections import defaultdict

def register(app, db, auth, write, get, allkind, save, display_data, fail, prop):
    from fastapi import Depends
    @app.get('/api/management')
    def management(u=Depends(auth)):
        with db() as c:
            kinds=('property','unit','asset','damage','maintenance','deadline','compliance','case','task','cost','fee','time','employee','contract','order','invoice','vendor','contact','lease','reserve','project','legalrule','message','charge','banktxn','claim')
            b={k:allkind(c,k) for k in kinds}; today=date.today(); ds=today.isoformat(); year=str(today.year); end=(today+timedelta(days=90)).isoformat(); closed={'Erledigt','Archiviert','Abgerechnet','Durchgeführt'}
            byid={r['id']:r for rs in b.values() for r in rs}; byprop=defaultdict(lambda:defaultdict(list))
            for k,rs in b.items():
                for r in rs:
                    p=prop(c,r)
                    if p: byprop[p][k].append(r)
            def rr(r,**kw): return {'id':r['id'],'name':r['name'],**kw}
            health=[]; costs=[]; profit=[]; repair=[]; renew=[]; supplier=[]; vacancy=[]; special=[]; obligations=[]; forecast=[]
            for p in b['property']:
                g=byprop[p['id']]; units=g['unit']; assets=g['asset']; area=sum((Decimal(x['data']['area']) for x in units),Decimal(0));
                pending=[r for k in ('maintenance','deadline','compliance') for r in g[k] if r['status'] not in closed and r['data'].get('due','9999')<ds]; damages=[r for r in g['damage'] if r['status'] not in closed]; missing=sum(not r['data'].get('due') for r in assets)
                health.append(rr(p,units=len(units),assets=len(assets),overdue=len(pending),damages=len(damages),missing=missing,state='Handlungsbedarf' if pending or damages else 'Daten ergänzen' if not assets or not units or missing else 'Keine erfassten Warnungen'))
                for q in units:
                    if q['status']=='Leerstand': vacancy.append(rr(q,property=p['name'],area=q['data']['area']))
                for period in sorted({x['data']['period'] for x in g['cost']}):
                    selected=[x for x in g['cost'] if x['data']['period']==period]; total=sum(x['data']['amount'] for x in selected)
                    costs.append(rr(p,period=period,total=total,area=str(area),per_area=int((Decimal(total)/area).quantize(Decimal('1'),rounding=ROUND_HALF_UP)) if area else None,positions=len(selected)))
                # Explicit current-year observation, incomplete time cost -> no profit inference.
                fees=[x for x in g['fee'] if x['data']['period']==year or x['data']['period'].startswith(year+'-')]; times=[x for x in g['time'] if x['data']['date'].startswith(year)]; income=sum(x['data']['amount']+x['data'].get('extra',0) for x in fees); hours=sum((Decimal(x['data']['hours']) for x in times),Decimal(0)); unknown=0; labor=Decimal(0)
                for t in times:
                    employee=byid.get(t['data']['employee']); rate=employee['data'].get('rate') if employee else None
                    if rate is None: unknown+=1
                    else: labor+=Decimal(t['data']['hours'])*rate
                cost=int(labor.quantize(Decimal('1'),rounding=ROUND_HALF_UP)); profit.append(rr(p,year=year,fees=income,hours=str(hours),labor=cost,missing=unknown,margin=income-cost if fees and times and not unknown else None))
                for a in assets:
                    d=a['data']; future=d.get('due'); age=(today-date.fromisoformat(d['installed'])).days//365 if d.get('installed') else None
                    checks=[x for x in g['maintenance'] if x['data']['asset']==a['id']]; repair.append(rr(a,property=p['name'],age=age,due=future,checks=len(checks),state='Überfällig' if future and future<ds else 'Binnen 90 Tagen' if future and future<=end else 'Kein Termin erfasst' if not future else 'Termin geplant'))
                for t in g['contract']:
                    d=t['data']; due=d.get('due')
                    if due and due<=end: renew.append(rr(t,property=p['name'],kind=d['kind'],due=due,partner=byid.get(d['contact'],{}).get('name','–')))
                for k in ('deadline','compliance','maintenance'):
                    for t in g[k]:
                        if t['status'] not in closed: obligations.append(rr(t,property=p['name'],due=t['data'].get('due'),state=t['status'],kind=k))
                for t in g['time']:
                    if t['data'].get('case'): special.append(rr(t,property=p['name'],hours=t['data']['hours'],case=byid.get(t['data']['case'],{}).get('name','–'),date=t['data']['date']))
                snapshots=sorted(g['reserve'],key=lambda x:(x['data']['date'],x['id']),reverse=True)
                if snapshots:
                    d=snapshots[0]['data']; projects=sum(x['data'].get('budget',0) for x in g['project'] if x['status'] not in closed); forecast.append(rr(p,asof=d['date'],balance=d['balance'],monthly=d['monthly'],project=projects,scenario=d['balance']+12*d['monthly']-projects))
            for contact in b['contact']:
                orders=[x for x in b['order'] if x['data']['vendor']==contact['id']]
                if orders: supplier.append(rr(contact,orders=len(orders),completed=sum(x['status']=='Erledigt' for x in orders),overdue=sum(x['status'] not in closed and x['data'].get('due','9999')<ds for x in orders),volume=sum(x['data']['amount'] for x in orders)))
            return dict(health=health,costs=costs,profit=profit,repair=repair,renew=sorted(renew,key=lambda x:x['due']),supplier=supplier,vacancy=vacancy,special=special,obligations=sorted(obligations,key=lambda x:x['due'] or '9999'),forecast=forecast)
    @app.post('/api/message/{rid}/case')
    def message_case(rid:int,u=Depends(auth)):
        write(u)
        with db() as c:
            c.execute('BEGIN IMMEDIATE'); r=get(c,rid,'message'); d=r['data']
            if d.get('case'): return {'case':d['case']}
            if not d.get('property'): fail('Liegenschaft zuerst zuordnen')
            case=save(c,u,'case',{'name':r['name'],'property':d['property'],'contact':d.get('contact'),'priority':'Normal','notes':d.get('body','')},'Offen')
            save(c,u,'message',{**display_data('message',d),'case':case['id']},'In Bearbeitung',r); return {'case':case['id']}
