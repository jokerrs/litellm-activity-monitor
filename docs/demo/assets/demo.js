'use strict';
// Synthetic fixtures only. No network, authentication or production data.
async function demoFetch(_url, options) {
 const q=JSON.parse(options.body), now=Date.now(), day=86400000;
 const iso=t=>new Date(t).toISOString();
 const endToday=Date.parse(iso(now).slice(0,10))+day;
 let end=now,start=now-7*day;
 if(q.range==='today') start=endToday-day;
 else if(q.range==='yesterday'){end=endToday-day;start=end-day;}
 else if(q.range==='24h')start=now-day;
 else if(q.range==='30d')start=now-30*day;
 else if(q.range==='90d')start=now-90*day;
 else if(q.range==='custom'){start=Date.parse(q.from);end=Date.parse(q.to)+day;if(!Number.isFinite(start)||!Number.isFinite(end)||end<=start||end-start>91*day)return new Response(JSON.stringify({error:'Choose a valid range of up to 91 days.'}),{status:400});}
 const people=['Alex Morgan','Jamie Chen','Sam Rivera','Taylor Reed','Jordan Lee','Casey Patel'].map((name,i)=>({user_id:'demo-'+(i+1),email:name.toLowerCase().replace(' ','.')+'@example.invalid',user_role:i<2?'proxy_admin':'internal_user',status:i<2?'Active now':i<4?'Recently active':'Inactive',valid_sessions:i<4?1:0,last_seen:iso(now-i*3600000)}));
 const paths=['/ui/','/ui/models/','/ui/teams/','/ui/users/','/ui/usage/','/ui/keys/','/ui/settings/'];
 const all=Array.from({length:900},(_,i)=>{const p=people[i%6],t=now-(i*37+Math.floor(i/6)%7*13)*60000,s=20+(i*71)%280;return {user_id:p.user_id,email:p.email,tab:'demo-tab-'+Math.floor(i/3),page:paths[(i*5+Math.floor(i/7))%7],entered_at:iso(t),exited_at:iso(t+s*1000),seconds:s};});
 const inRange=t=>Date.parse(t)>=start&&Date.parse(t)<end;
 const visits=all.filter(v=>inRange(v.entered_at)&&(!q.user||v.user_id===q.user)&&(!q.tab||v.tab===q.tab));
 const sum=a=>a.reduce((n,v)=>n+v.seconds,0);
 const pages=paths.map(page=>{const a=visits.filter(v=>v.page===page);return {page,views:a.length,seconds:sum(a),average_seconds:Math.round(sum(a)/(a.length||1))};}).filter(x=>x.views).sort((a,b)=>b.views-a.views);
 const users=people.map(p=>{const a=visits.filter(v=>v.user_id===p.user_id);return {...p,views:a.length,seconds:sum(a),page:a[0]?.page||null};});
 const logins=Array.from({length:60},(_,i)=>({user_id:people[i%6].user_id,email:people[i%6].email,created_at:iso(now-i*9*3600000),status:i<4?'valid':'expired',expires_at:iso(now-i*9*3600000+day)})).filter(x=>inRange(x.created_at)&&(!q.user||x.user_id===q.user));
 const audit=logins.filter((_,i)=>i%3===0).map(x=>({actor:x.user_id,name:x.email,at_time:x.created_at,action:'updated',table_name:'model',fields:'model_name'}));
 const sessions=[...new Set(visits.map(v=>v.tab))].map(tab=>{const a=visits.filter(v=>v.tab===tab);return {actor:a[0].user_id,name:a[0].email,tab,started_at:a.at(-1).entered_at,last_seen:a[0].exited_at,views:a.length,seconds:sum(a)};});
 const series=Object.entries(visits.reduce((a,v)=>{const h=v.entered_at.slice(0,13)+':00:00Z';a[h]=(a[h]||0)+1;return a;},{})).map(([hour,views])=>({hour,views}));
 const usage=['demo-reasoning','demo-chat','demo-embedding','demo-fast'].map((model,i)=>{const requests=Math.floor(visits.length*(12-i*2));return {model,requests,input_tokens:requests*(750+i*200),output_tokens:requests*220,cost:Number((requests*.003*(i+1)).toFixed(2)),failures:Math.floor(requests/100),avg_ms:420+i*310};});
 const reports={overview:pages.slice(0,8),users,live:users.filter(x=>x.status==='Active now'),sessions,pages,visits,logins,audit,usage,timeline:[...visits.map(v=>({at_time:v.entered_at,event:'Page visit',detail:v.page})),...logins.map(v=>({at_time:v.created_at,event:'Login',detail:v.status})),...audit.map(v=>({at_time:v.at_time,event:'Audit',detail:v.action}))].sort((a,b)=>b.at_time.localeCompare(a.at_time)),keys:[{alias:'demo-service',status:'valid'},{alias:'demo-testing',status:'valid'}],security:logins.map(v=>({actor:v.user_id,name:v.email,at_time:v.created_at,event:'monitor_open'})),health:[{component:'Synthetic data provider',status:'Available'},{component:'Production connection',status:'Disabled'}],settings:[{setting:'Mode',value:'Read-only demo'},{setting:'Retention',value:'90 days (simulated)'},{setting:'Tracking',value:'Simulated only'}]};
 const rows=reports[q.pageName]||[],offset=Math.max(0,Number(q.offset)||0),batch=rows.slice(offset,offset+100);
 if(q.export){const keys=Object.keys(batch[0]||{}),esc=v=>'"'+String(v??'').replaceAll('"','""')+'"';return new Response([keys.map(esc).join(','),...batch.map(r=>keys.map(k=>esc(r[k])).join(','))].join('\r\n'),{headers:{'Content-Type':'text/csv; charset=UTF-8'}});}
 return new Response(JSON.stringify({role:'owner',timezone:'UTC',version:'0.5.0-demo',tracking:true,generated:iso(now),range:[iso(start),iso(end)],rows:batch,more:rows.length>offset+100,profile:q.user?users.find(p=>p.user_id===q.user):null,...(q.pageName==='overview'?{metrics:{active:2,authorized:4,registered:6,visitors:new Set(visits.map(v=>v.user_id)).size,views:visits.length,sessions:sessions.length,seconds:sum(visits)},series}:{})}),{headers:{'Content-Type':'application/json'}});
}
