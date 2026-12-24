<?php
declare(strict_types=1);
header('Content-Type: text/javascript; charset=UTF-8');
header('Cache-Control: no-store');
header('Cross-Origin-Resource-Policy: same-origin');
header('X-Content-Type-Options: nosniff');
if (getenv('TRACKING_ENABLED') !== 'true') exit;
$routes = json_decode(file_get_contents(__DIR__.'/../src/routes.json'),true,512,JSON_THROW_ON_ERROR);
?>
(() => {
    'use strict';
    if (window.__litellmActivity || !document.currentScript || !crypto.randomUUID) return;
    const api = new URL('api/', document.currentScript.src);
    if (api.origin !== location.origin) return;
    window.__litellmActivity = true;
    const routes = new Set(<?=json_encode($routes,JSON_HEX_TAG|JSON_HEX_AMP)?>);
    let session = crypto.randomUUID(), current = '', last = 0, busy = false, retry = 0;
    async function send(event, page) {
        const id = session;
        busy = true;
        try {
            const response = await fetch(api, {
                method: 'POST', mode: 'same-origin', credentials: 'same-origin',
                redirect: 'error', referrerPolicy: 'no-referrer', keepalive: true,
                headers: {'Content-Type':'application/json', 'X-Activity-Monitor':'1'},
                body: JSON.stringify({pageName:'track', session:id, event, page}),
                signal: AbortSignal.timeout(8000)
            });
            if (response.status === 401 || response.status === 403) {
                if (session === id) {
                    current = '';
                    session = crypto.randomUUID();
                    busy = false;
                    last = 0;
                    retry = Date.now()+15000;
                }
                return;
            }
            if (!response.ok || !(await response.json()).ok) throw Error();
        } catch {
            if (id === session) { last = 0; retry = Date.now()+15000; }
        } finally { if (session === id) busy = false; }
    }
    function leave() {
        if (current) send('leave',current);
        current = '';
        session = crypto.randomUUID();
        busy = false;
        last = 0;
    }
    function sample() {
        const path = location.pathname.replace(/\/?$/, '/');
        if (document.visibilityState !== 'visible' || !routes.has(path)) {
            if (current) leave();
            return;
        }
        const now = Date.now();
        if (busy || now < retry) return;
        if (path !== current || now-last >= 15000) {
            const event = path === current ? 'heartbeat' : 'view';
            current = path;
            last = now;
            send(event,path);
        }
    }
    addEventListener('pagehide',leave);
    addEventListener('pageshow',sample);
    document.addEventListener('visibilitychange',sample);
    setInterval(sample,1000);
    sample();
})();
