'use strict';
const $ = id => document.getElementById(id);
const make = (tag, label, cls) => {
    const element = document.createElement(tag);
    if (label !== undefined) element.textContent = label;
    if (cls) element.className = cls;
    return element;
};
const views = {
    overview:'Overview', live:'Live activity', users:'Users', sessions:'Sessions',
    pages:'Page analytics', visits:'Page history', logins:'Login history', audit:'Audit log',
    usage:'Model usage', security:'Monitor access', health:'System health', settings:'Settings',
    timeline:'Timeline', keys:'Key aliases'
};
const hints = {
    overview:'Presence is live. Page counts and durations use the selected period.',
    users:'Select a user for their timeline. Presence, last seen and login state reflect the latest data.',
    live:'A visible tab reported activity within 45 seconds and the user has a valid dashboard session.',
    sessions:'Visible tab sessions overlapping this period. Open a session to see its visits within the date range.',
    visits:'Visits that started during this period. An empty exit time indicates a view that has not closed yet.',
    pages:'Only allowlisted paths are counted. Time is estimated from visible tabs.',
    usage:'Gateway totals by model. User profiles include only records explicitly attributed to that user ID.',
    audit:'Gateway changes by actor. Only selected field names are shown.',
    logins:'Dashboard credentials issued in this period. A valid session alone does not indicate activity.',
    security:'Monitor opening requests, denials, exports and hourly cleanup runs. This is an operational log.',
    settings:'Read-only configuration. Apply changes through the deployment environment.',
    health:'Current data sources and collection status. Cleanup runs hourly.',
    timeline:'Recorded page visits, dashboard logins and available audit events for this user.',
    keys:'Current non-dashboard key aliases and status. Key values are excluded.'
};
const groups = [
    ['Activity',['overview','live','users','sessions','pages','visits']],
    ['Gateway',['logins','audit','usage']],
    ['Administration',['security','health','settings']]
];
const profileViews = ['timeline','sessions','visits','pages','logins','audit','usage','keys'];
const titles = {at_time:'Time',name:'User',user_role:'Gateway role',page:'Page',seconds:'Duration',
    average_seconds:'Avg. duration',avg_ms:'Mean latency (ms)',tab:'Details',cost:'Spend',valid_sessions:'Valid logins'};
const labels = {active:'Active now',authorized:'With valid logins',registered:'Registered users',
    views:'Page views',visitors:'Visitors',sessions:'Tab sessions',seconds:'Recorded time'};
let data, page, user, tab, offset = 0, timer, request, zone = 'UTC', selection = {range:'7d'};
const n = x => Number(x).toLocaleString('en-US',{maximumFractionDigits:8});
const duration = value => {
    const s = Number(value), h = Math.floor(s/3600), m = Math.floor(s%3600/60);
    return [h && h+'h',m && m+'m', (!h || s%60) && s%60+'s'].filter(Boolean).join(' ') || '0s';
};
function stamp(v) {
    const date = new Date(String(v).replace(' ','T').replace(/([+-]\d\d)$/,'$1:00'));
    if (!Number.isFinite(date.getTime())) return '—';
    return date.toLocaleString('en-GB',{timeZone:zone,dateStyle:'medium',timeStyle:'medium'});
}
function link(label, name, uid, session) {
    const a = make('a',label);
    a.href = '#'+name+(uid ? '/'+encodeURIComponent(uid) : '')+(session ? '/'+session : '');
    if (page === name && (!user || user === uid)) a.setAttribute('aria-current','page');
    return a;
}
function nav(role) {
    $('nav').replaceChildren();
    for (const [title,items] of groups) {
        const list = items.filter(item => role === 'viewer' ? item === 'overview' : item !== 'settings' || role === 'owner');
        if (list.length) $('nav').append(make('small',title), ...list.map(item=>link(views[item],item)));
    }
}
function status(v) {
    return make('span',v,'badge '+(['Active now','valid'].includes(v) ? 'on' :
        ['Recently active','blocked'].includes(v) ? 'warm' : ''));
}
function drawProfile(person) {
    const box = $('profile');
    box.replaceChildren();
    if (!person) return;
    const meta = make('div',undefined,'identity');
    meta.append(link('← Users','users'),make('strong',person.email || person.user_alias || user),status(person.status));
    box.append(meta,make('p','Last seen '+(person.last_seen ? stamp(person.last_seen) : '—')+
        '  ·  '+n(person.valid_sessions)+' valid logins  ·  '+n(person.views)+' views  ·  '+duration(person.seconds)));
    const tabs = make('div',undefined,'tabs');
    profileViews.filter(v=>v!=='keys' || data.role==='owner').forEach(v=>tabs.append(link(views[v],v,user)));
    box.append(tabs);
}
function drawOverview() {
    $('metrics').replaceChildren();
    $('chart').replaceChildren();
    if (data.metrics) {
        for (const k of ['active','visitors','views','seconds']) {
            const item = make('article',undefined,'panel');
            const m = data.metrics;
            const note = {active:n(m.authorized)+' with valid logins', visitors:n(m.registered)+' registered users',
                views:n(m.sessions)+' tab sessions',seconds:duration(Math.round(m.seconds/(m.views||1)))+' per view'};
            item.append(make('span',labels[k]),make('strong',k==='seconds'?duration(m[k]):n(m[k])),make('span',note[k]));
            $('metrics').append(item);
        }
    }
    if (!data.series?.length) return;
    const panel = make('section',undefined,'panel chart');
    const hourly = new Date(data.range[1])-new Date(data.range[0])<=25*3600000;
    const totals = new Map();
    const key = date => new Intl.DateTimeFormat('sv-SE',{timeZone:zone,year:'numeric',month:'2-digit',day:'2-digit',
        ...(hourly ? {hour:'2-digit',hourCycle:'h23'} : {})}).format(date);
    const start = new Date(data.range[0]), end = new Date(data.range[1]);
    for (let ms = +start; ms < +end; ms += 3600000) totals.set(key(new Date(ms)),0);
    totals.set(key(new Date(+end-1)),0);
    data.series.forEach(s=>{
        const bucket=s.hour.substring(0,hourly?13:10).replace('T',' ');
        totals.set(bucket,(totals.get(bucket)||0)+Number(s.views));
    });
    const values = [...totals].sort(([a],[b])=>a.localeCompare(b));
    const max = Math.max(...totals.values(),1);
    const bars = make('div',undefined,'bars');
    const info = make('p', 'Peak • '+n(max)+' views');
    const title = make('div',undefined,'toolbar');
    title.append(make('h2',hourly?'Views by hour':'Views by day'),info);
    for (const [name,v] of values) {
        const label = name+(hourly?':00':'')+'  ·  '+n(v)+' views';
        const bar = make('button');
        bar.type='button';
        bar.title=label;
        bar.setAttribute('aria-label',label);
        const svg = document.createElementNS('http://www.w3.org/2000/svg','svg');
        svg.setAttribute('width','100%'); svg.setAttribute('height','100%');
        const rect = document.createElementNS(svg.namespaceURI,'rect');
        const height = v ? Math.max(3,v/max*100) : 1;
        rect.setAttribute('width','100%'); rect.setAttribute('height',height+'%');
        rect.setAttribute('y',100-height+'%'); rect.setAttribute('rx','3');
        svg.append(rect); bar.append(svg);
        for (const event of ['focus','mouseenter','click']) bar.addEventListener(event,()=>info.textContent=label);
        bars.append(bar);
    }
    const axis=make('div',undefined,'toolbar axis');
    for (const i of new Set([0,Math.floor(values.length/2),values.length-1])) {
        const t = values[i][0];
        axis.append(make('span',hourly?t.slice(5)+':00':t.slice(5)));
    }
    panel.append(title,bars,axis);
    $('chart').append(panel);
}
function cell(k,v,r) {
    if (k==='user_id') return link(r.email || r.user_alias || v,'timeline',v);
    if (k==='actor' && v) return link(r.name || v,'timeline',v);
    if (v===null || v==='') return '—';
    if (k==='status') return status(v);
    if (k==='tab') return link('View pages →','visits',r.actor,v);
    if (k.endsWith('seconds')) return duration(v);
    if (/(_at$|^at_time$|^last_|^next_expiry$)/.test(k)) return stamp(v);
    if (typeof v==='boolean') return v?'Yes':'No';
    if (typeof v==='number' || ['cost','avg_ms'].includes(k)) return n(v);
    return String(v);
}
function table() {
    if (!data) return;
    const rows = data.rows, q = $('search').value.toLowerCase();
    const filtered=rows.filter(r=>Object.values(r).some(v=>v!=null && String(v).toLowerCase().includes(q)));
    const keys = Object.keys(rows[0]||{}).filter(k=>!['email','user_alias','name'].includes(k));
    if (keys.includes('status') && keys.includes('user_id')) {
        keys.splice(keys.indexOf('status'),1); keys.splice(1,0,'status');
    }
    const grid = make('table'), head = grid.createTHead().insertRow();
    keys.forEach(k=>{
        const label = k==='user_id'||k==='actor' ? 'User' : k==='page' && page==='users' ? 'Latest page' :
            titles[k] || k[0].toUpperCase()+k.slice(1).replaceAll('_',' ');
        head.append(make('th',label));
    });
    const body=grid.createTBody();
    for (const row of filtered) {
        const tr = body.insertRow();
        keys.forEach(k=>tr.insertCell().append(cell(k,row[k],row)));
    }
    $('table').replaceChildren(filtered.length ? grid :
        make('p',q?'No matches in this batch.':data.notice || 'No records in this period.','empty'));
    $('count').textContent=rows.length ? (q ? filtered.length+' matches in ' : '')+
        'Rows '+n(offset+1)+'–'+n(offset+rows.length)+(data.more?' • more available':'') : '0 rows';
    $('prev').disabled=!offset;
    $('next').disabled=!data.more;
    $('export').disabled=!rows.length;
}
function render() {
    zone = data.timezone;
    nav(data.role);
    $('connection').className='ok';
    $('connection').textContent='Connected  ·  '+data.role;
    $('hint').textContent=hints[page]+(tab?' Filtered to one session.':'')+
        (!data.tracking && ['overview','visits','pages','live','sessions','users'].includes(page)?' Page tracking is off.':'');
    $('tableTitle').textContent=page==='overview'?'Top pages':views[page];
    $('period').hidden=['health','settings','keys'].includes(page);
    $('export').hidden=data.role==='viewer' || ['settings','health'].includes(page);
    $('panel').hidden=false;
    $('info').textContent='v'+data.version+'  ·  '+zone+'  ·  Updated '+stamp(data.generated)+
        ($('period').hidden?'':'  ·  '+data.range.map(stamp).join(' – '));
    drawProfile(data.profile);
    drawOverview();
    table();
}
function clear() {
    data = null;
    $('panel').hidden = true;
    for (const id of ['table','profile','metrics','chart','hint','info']) $(id).replaceChildren();
}
async function load(open=false,download=false) {
    clearTimeout(timer);
    request?.abort();
    const abort = request = new AbortController();
    const timeout=setTimeout(()=>abort.abort(),15000);
    $('message').textContent='';
    $('refresh').disabled=true;
    try {
        const res = await fetch('./api/', {
            method:'POST', credentials:'same-origin', redirect:'error', signal:abort.signal,
            headers:{'Content-Type':'application/json','X-Activity-Monitor':'1'},
            body: JSON.stringify({pageName:page,user,tab,offset,open,export:download,...selection})
        });
        if (!res.ok) throw Error((await res.json()).error || 'Access unavailable');
        if (download) {
            if (!res.headers.get('content-type')?.startsWith('text/csv')) throw Error('Export unavailable');
            const blob=await res.blob();
            if (request!==abort) return;
            const a=make('a');
            a.href=URL.createObjectURL(blob); a.download=page+'-'+offset+'.csv';
            a.click(); setTimeout(()=>URL.revokeObjectURL(a.href),10000);
        } else {
            const result=await res.json();
            if (request!==abort) return;
            data=result;
            render();
        }
    } catch (e) {
        if (request!==abort) return;
        clear();
        $('connection').textContent='Unavailable';
        $('connection').className='';
        $('message').append(make('p',e.message),link('Back to overview','overview'));
    } finally {
        clearTimeout(timeout);
        if (request===abort) {
            $('refresh').disabled=false;
            if (data && !offset && ['overview','users','live','health'].includes(page)) {
                timer=setTimeout(()=>{ if (!document.hidden) load(); },page==='live'?15000:60000);
            }
        }
    }
}
function change() {
    clear();
    offset=0;
    $('search').value='';
    try { [page,user,tab] = location.hash.slice(1).split('/').map(decodeURIComponent); }
    catch { page='overview'; user=tab=undefined; }
    if (!Object.hasOwn(views,page)) { page='overview'; user=tab=undefined; }
    $('title').textContent=views[page];
    $('section').textContent=user?'USER PROFILE':groups.find(g=>g[1].includes(page))?.[0] || 'Activity';
    document.title=views[page]+' · Activity Monitor';
    scrollTo(0,0);
    load(true);
}
function apply() {
    selection={range:$('range').value,from:$('from').value,to:$('to').value};
    change();
}
$('range').onchange=()=>{ $('dates').hidden=$('range').value!=='custom'; if ($('dates').hidden) apply(); };
$('apply').onclick=apply;
$('search').oninput=table;
$('refresh').onclick=()=>load();
$('export').onclick=()=>load(false,true);
for (const id of ['prev','next']) $(id).onclick=()=>{
    offset=Math.max(0,offset+(id==='next'?100:-100)); $('search').value=''; clear(); load();
};
$('theme').onclick=()=>{
    const theme=document.documentElement.dataset.theme==='dark'?'light':'dark';
    document.documentElement.dataset.theme=theme;
    try { localStorage.setItem('lam-theme',theme); } catch {}
};
try { document.documentElement.dataset.theme=localStorage.getItem('lam-theme')||'light'; } catch {}
window.addEventListener('hashchange',change);
document.addEventListener('visibilitychange',()=>{ if (!document.hidden) load(); });
window.addEventListener('pagehide',()=>{ clearTimeout(timer); request?.abort(); clear(); });
window.addEventListener('pageshow',e=>{ if (e.persisted) change(); });
change();
