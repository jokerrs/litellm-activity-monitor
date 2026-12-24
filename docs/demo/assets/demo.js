'use strict';
// A frozen, synthetic UTC snapshot. Keep the same clock across refreshes in this tab.
function snapshotClock() {
    const now = Date.now();
    try {
        const key = 'lam-demo-051';
        const previous = Number(sessionStorage.getItem(key));
        if (previous > 0 && previous <= now && new Date(previous).toISOString().slice(0,10) ===
            new Date(now).toISOString().slice(0,10)) return previous;
        sessionStorage.setItem(key, String(now));
    } catch {}
    return now;
}

function demoProvider(now) {
    const day = 86400000, today = Math.floor(now/day)*day;
    const iso = t => new Date(t).toISOString();
    const paths = ['/ui/','/ui/models-and-endpoints/','/ui/teams/','/ui/users/','/ui/usage/','/ui/api-keys/','/ui/router-settings/'];
    const people = ['Alex Morgan','Jamie Chen','Sam Rivera','Taylor Reed','Jordan Lee','Casey Patel'].map((name,i)=>({
        user_id:'demo-'+(i+1), email:name.toLowerCase().replace(' ','.')+'@example.invalid',
        user_role:i<2?'proxy_admin':'internal_user'
    }));
    const owner = p => ({actor:p.user_id,name:p.email});
    const newest = (a,b) => b.at_time.localeCompare(a.at_time);
    const all = [], credentials = [], changes = [], calls = [];
    const models = ['demo-reasoning','demo-chat','demo-embedding','demo-fast'];
    for (let d=0; d<90; ++d) {
        for (const [i,p] of people.entries()) {
            const age = d ? d*86400 - ((d*319+i*733)%14400) : [6,22,94,238,5400,10200][i];
            const seen = now-age*1000, login = seen-4500000;
            const expires = login+(i<4?12:2)*3600000;
            credentials.push({...owner(p),at_time:iso(login),expires_at:iso(expires),status:expires>now?'valid':'expired'});
            if ((d+i)%3===0) changes.push({...owner(p),at_time:iso(seen-60000),action:'updated',object_type:'model',fields:'model_name'});
            for (let j=0; j<1+(d*7+i*3)%5; ++j) {
                const tab = 'demo-'+i+'-'+d+'-'+j;
                let exit = seen-j*900000;
                for (let k=0; k<2+(d+i+j)%3; ++k) {
                    const seconds = 20+(d*53+i*41+j*71+k*23)%180;
                    const page = paths[(d+i+j*2-k+paths.length)%paths.length];
                    const start = exit-seconds*1000;
                    all.push({...owner(p),tab,page,at_time:iso(start),last_seen:iso(exit),seconds,
                        exited_at:k===0 && exit>now-45000?null:iso(exit)});
                    exit = start;
                }
            }
            // Model request batches have their own schedule and volumes.
            for (let m=0; m<models.length; ++m) {
                calls.push({...owner(p),model:models[m],at_time:iso(now-d*day-(i*70+m*47+10)*60000),
                    requests:12+(d*17+i*23+m*37)%139});
            }
        }
    }
    all.sort(newest);
    credentials.sort(newest);
    changes.sort(newest);
    const directory = people.map(p=>{
        const v = all.find(x=>x.actor===p.user_id);
        const valid_sessions = credentials.filter(x=>x.actor===p.user_id && x.status==='valid').length;
        const age = now-Date.parse(v.last_seen);
        const status = valid_sessions && !v.exited_at && age<45000 ? 'Active now' : age<=300000?'Recently active':'Inactive';
        return {...p,status,valid_sessions,last_seen:v.last_seen,page:v.page};
    });
    const date = value => {
        const t = Date.parse(value);
        return typeof value==='string' && Number.isFinite(t) && iso(t).slice(0,10)===value ? t : NaN;
    };
    const sum = rows => rows.reduce((n,v)=>n+v.seconds,0);
    const unique = (rows,key) => new Set(rows.map(v=>v[key])).size;
    const error = message => Response.json({error:message},{status:400});
    return async function fetchReport(_url,options) {
        const q = JSON.parse(options.body);
        let start = now-7*day, end = now;
        switch (q.range || '7d') {
            case 'today': start=today; break;
            case 'yesterday': start=today-day; end=today; break;
            case '24h': start=now-day; break;
            case '7d': break;
            case '30d': start=now-30*day; break;
            case '90d': start=now-90*day; break;
            case 'custom': {
                const from=date(q.from), to=date(q.to);
                if (!(from<=to && to<=today && to-from<=90*day && to+day>now-90*day))
                    return error('Choose valid dates within the last 90 days of the demo.');
                start=Math.max(from,now-90*day);
                end=Math.min(to+day,now);
                break;
            }
            default: return error('Unknown range.');
        }
        const lower=iso(start), upper=iso(end);
        const matches = v => (!q.user || v.actor===q.user) && v.at_time>=lower && v.at_time<upper;
        const visits = all.filter(v=>matches(v) && (!q.tab || v.tab===q.tab));
        const groups = new Map(), hours = new Map();
        for (const v of visits) {
            if (!groups.has(v.tab)) groups.set(v.tab,[]);
            groups.get(v.tab).push(v);
            const hour = v.at_time.slice(0,13)+':00:00Z';
            hours.set(hour,1+(hours.get(hour)||0));
        }
        const sessions = Array.from(groups,([tab,a])=>({
            actor:a[0].actor,name:a[0].name,at_time:a.at(-1).at_time,last_seen:a[0].last_seen,
            ended_at:a[0].exited_at,views:a.length,seconds:sum(a),tab
        })).sort(newest);
        const pages = paths.map(page=>{
            const a=visits.filter(v=>v.page===page);
            return {page,views:a.length,visitors:unique(a,'actor'),seconds:sum(a),average_seconds:Math.round(sum(a)/(a.length||1))};
        }).filter(x=>x.views).sort((a,b)=>b.views-a.views);
        const users = directory.map(p=>{
            const a=all.filter(v=>v.actor===p.user_id && matches(v));
            return {...p,views:a.length,seconds:sum(a)};
        });
        const logins=credentials.filter(matches), audit=changes.filter(matches);
        const usage=models.map((model,i)=>{
            const requests=calls.filter(v=>v.model===model && matches(v)).reduce((n,v)=>n+v.requests,0);
            return {model,requests,input_tokens:requests*(750+i*200),output_tokens:i===2?0:requests*220,
                cost:Number((requests*.003*(i+1)).toFixed(3)),failures:Math.floor(requests/100),avg_ms:420+i*310};
        }).filter(x=>x.requests);
        const live=users.filter(x=>x.status==='Active now');
        const reports={
            overview:pages.slice(0,8),users,live,sessions,pages,logins,audit,usage,
            visits:visits.map(({actor,name,at_time,page,exited_at,seconds})=>({actor,name,at_time,page,exited_at,seconds})),
            timeline:[...visits.map(v=>({at_time:v.at_time,event:'Page visit',detail:v.page})),
                ...logins.map(v=>({at_time:v.at_time,event:'Login',detail:v.status})),
                ...audit.map(v=>({at_time:v.at_time,event:'Audit',detail:v.action}))].sort(newest),
            keys:[{alias:'demo-service',status:'valid'},{alias:'demo-testing',status:'valid'}],
            security:logins.map(v=>({actor:v.actor,name:v.name,at_time:v.at_time,action:'monitor_open'})),
            health:[{component:'Synthetic data provider',status:'Available'},{component:'Production connection',status:'Disabled'}],
            settings:[{setting:'Mode',value:'Read-only snapshot'},{setting:'Retention',value:'90 days (simulated)'},{setting:'Tracking',value:'Simulated only'}]
        };
        if (!Object.hasOwn(reports,q.pageName)) return error('Unknown view.');
        const rows=reports[q.pageName], offset=Math.max(0,Number(q.offset)||0), batch=rows.slice(offset,offset+100);
        if (q.export) {
            const keys=Object.keys(batch[0]||{}), esc=v=>'"'+String(v??'').replaceAll('"','""')+'"';
            return new Response([keys.map(esc).join(','),...batch.map(r=>keys.map(k=>esc(r[k])).join(','))].join('\r\n'),
                {headers:{'Content-Type':'text/csv; charset=UTF-8'}});
        }
        const result={role:'owner',timezone:'UTC',version:'0.5.1-demo',tracking:true,generated:iso(now),
            range:[iso(start),iso(end)],rows:batch,more:rows.length>offset+100,profile:q.user?users.find(p=>p.user_id===q.user):null};
        if (q.pageName==='overview') result.metrics={active:live.length,authorized:users.filter(u=>u.valid_sessions).length,
            registered:people.length,visitors:unique(visits,'actor'),views:visits.length,sessions:sessions.length,seconds:sum(visits)};
        if (q.pageName==='overview'||q.pageName==='pages') result.series=Array.from(hours,([hour,views])=>({hour,views}));
        return Response.json(result);
    };
}
const demoFetch = demoProvider(snapshotClock());
if (typeof module!=='undefined') module.exports=demoProvider;
