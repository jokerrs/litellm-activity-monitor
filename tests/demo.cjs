'use strict';
const assert = require('node:assert/strict');
const provider = require('../docs/demo/assets/demo.js');
const routes = require('../src/routes.json');
const now = Date.parse('2026-12-24T12:00:00Z');
const fetchDemo = provider(now);
const request = (pageName,options={})=>fetchDemo('',{body:JSON.stringify({pageName,...options})});
const get = async (...args)=>(await request(...args)).json();
async function test() {
    const overview=await get('overview');
    const first=await get('sessions');
    const sessions=[...first.rows];
    while (sessions.length<overview.metrics.sessions) {
        const batch=await get('sessions',{offset:sessions.length});
        assert(batch.rows.length);
        sessions.push(...batch.rows);
    }
    assert.deepEqual(await get('sessions'),first);
    assert.equal(sessions.length,overview.metrics.sessions);
    let views=0;
    for (const {actor,tab,views:count,seconds} of sessions) {
        const {rows}=await get('visits',{user:actor,tab});
        assert.equal(rows.length,count);
        assert.equal(rows.reduce((s,v)=>s+v.seconds,0),seconds);
        assert(rows.every(v=>v.actor===actor && !('tab' in v) && routes.includes(v.page)));
        assert(rows.slice(1).every(v=>v.exited_at), 'Only the latest visit can be open');
        views+=count;
    }
    assert.equal(views,overview.metrics.views);
    for (const u of (await get('users')).rows) {
        const age=(now-Date.parse(u.last_seen))/1000;
        assert.equal(u.status,age<45 && u.valid_sessions?'Active now':age<=300?'Recently active':'Inactive');
    }
    for (const login of (await get('logins')).rows)
        assert.equal(login.status,Date.parse(login.expires_at)>now?'valid':'expired');
    const thirty=await get('overview',{range:'30d'}), ninety=await get('overview',{range:'90d'});
    assert(ninety.metrics.views>thirty.metrics.views && thirty.metrics.views>views);
    for (const to of ['2026-12-25','2026-11-31','2026-12-01'])
        assert.equal((await request('overview',{range:'custom',from:'2026-12-23',to})).status,400);
    assert.deepEqual((await get('usage')).rows,(await get('usage',{tab:'missing'})).rows);
    assert((await get('visits')).more && (await get('visits',{offset:100})).rows.length);
    console.log('Demo verified:',sessions.length,'sessions,',views,'views, 30/90 days:',thirty.metrics.views,ninety.metrics.views);
}
test().catch(e=>{console.error(e);process.exitCode=1;});
