<?php
declare(strict_types=1);

function track(array $user, array $input): void
{
    $sid = $input['session'] ?? '';
    $event = $input['event'] ?? '';
    $page = $input['page'] ?? '';
    $paths = json_decode(file_get_contents(__DIR__.'/routes.json'),true,512,JSON_THROW_ON_ERROR);
    if (!is_string($sid) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD',$sid)
        || !in_array($event,['view','heartbeat','leave'],true) || !in_array($page,$paths,true)) {
        throw new InvalidArgumentException('Invalid tracking event');
    }
    $uid = $user['id'];
    $pdo = db();
    $pdo->beginTransaction();
    // Serialize duplicate/reordered requests for this browser tab.
    queryRows('SELECT pg_advisory_xact_lock(hashtextextended(lower(?),0))',[$sid]);
    $session = queryRows('SELECT user_id,current_page,ended_at FROM sessions WHERE session_id=? FOR UPDATE',[$sid])[0] ?? null;
    if ($session && $session['user_id'] !== $uid) {
        $pdo->rollBack();
        reply(['error'=>'Session mismatch'],403);
    }
    if ($event==='leave' && (!$session || $session['current_page']!==$page)) {
        $pdo->commit();
        return;
    }
    queryRows('INSERT INTO users(user_id,email,user_alias,user_role) VALUES (?,?,?,?)
        ON CONFLICT (user_id) DO UPDATE SET email=excluded.email,user_alias=excluded.user_alias,
        user_role=excluded.user_role,last_seen=now()',[$uid,$user['email'],$user['alias'],$user['role']]);
    if (!$session) queryRows('INSERT INTO sessions(session_id,user_id) VALUES (?,?)',[$sid,$uid]);
    $view = queryRows("SELECT id,page_path, (last_seen < now()-interval '45 seconds')::int AS stale
        FROM page_views WHERE session_id=? AND exited_at IS NULL FOR UPDATE",[$sid])[0] ?? null;
    if ($view && (int)$view['stale']) {
        queryRows('UPDATE page_views SET exited_at=last_seen WHERE id=?',[$view['id']]);
        $view = null;
    }
    $close = $event==='leave' || ($view && $view['page_path']!==$page);
    if ($view) {
        queryRows("UPDATE page_views p SET duration_seconds=p.duration_seconds+(elapsed.ms/1000),
            remainder_ms=elapsed.ms%1000,last_seen=now(),
            exited_at=CASE WHEN ?::int=1 THEN now() ELSE NULL END
            FROM (SELECT id,remainder_ms+greatest(0,least(20000,
                floor(extract(epoch FROM now()-last_seen)*1000)::bigint))::int AS ms
                FROM page_views WHERE id=?) elapsed WHERE elapsed.id=p.id",
            [(int)$close,$view['id']]);
    }
    if ($event==='leave') {
        queryRows('UPDATE sessions SET last_seen=now(),ended_at=now(),current_page=NULL WHERE session_id=?',[$sid]);
    } else {
        if (!$view || $close) queryRows('INSERT INTO page_views(session_id,page_path) VALUES (?,?)',[$sid,$page]);
        queryRows('UPDATE sessions SET last_seen=now(),current_page=?,ended_at=NULL WHERE session_id=?',[$page,$sid]);
    }
    $pdo->commit();
}
