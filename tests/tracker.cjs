const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const { execFileSync } = require('node:child_process');
const source = execFileSync('php', ['public/tracker.php'], {
    env: {...process.env, TRACKING_ENABLED:'true'}, encoding:'utf8'
});
async function scenario(failure) {
    let now = 100000, tick, serial = 0;
    const calls = [];
    const context = {
        window: {}, document: {currentScript:{src:'https://demo.example.org/activity/tracker.php'},
            visibilityState:'visible', addEventListener() {}},
        location:{origin:'https://demo.example.org',pathname:'/ui/users/'},
        crypto:{randomUUID:()=>String(++serial)}, URL, AbortSignal,
        Date:{now:()=>now}, addEventListener(){}, setInterval(fn){tick=fn;},
        fetch: async (_, options) => {
            calls.push(JSON.parse(options.body));
            if(calls.length===1 && failure==='network') throw Error('offline');
            const status = calls.length===1 && failure!=='network' ? failure : 200;
            return {status,ok:status===200,json:async()=>({ok:true})};
        }
    };
    const flush = ()=>new Promise(resolve=>setImmediate(resolve));
    vm.runInNewContext(source,context);
    await flush();
    assert.equal(calls.length,1);
    now+=14999; tick(); await flush();
    assert.equal(calls.length,1,'backoff');
    now++; tick(); await flush();
    assert.equal(calls.length,2,'recovery');
    if(failure!=='network') {
        assert.equal(calls[1].event,'view');
        assert.notEqual(calls[0].session,calls[1].session);
    }
    now+=15000; tick(); await flush();
    assert.equal(calls.length,3);
    assert.equal(calls[2].event,'heartbeat');
    assert.equal(calls[2].session,calls[1].session);
}
(async()=>{for(const failure of [401,403,'network']) await scenario(failure);
    console.log('Tracker recovery tests passed');
})().catch(error=>{console.error(error);process.exitCode=1;});
