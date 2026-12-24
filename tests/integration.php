<?php
declare(strict_types=1);
require __DIR__.'/unit.php';
check(getenv('LITELLM_DB')==='fixture' && str_starts_with(envValue('PG_HOST'),'lam-test-'),'Disposable cluster only');
$actor=['id'=>'demo','email'=>'demo@example.com','alias'=>'Demo','role'=>'proxy_admin'];
$input=['session'=>'00000000-0000-4000-8000-000000000001','page'=>'/ui/users/'];
track($actor,$input+['event'=>'leave']);
check(!queryRows('SELECT FROM sessions'),'Leave on an unknown session');
track($actor,$input+['event'=>'view']);
track($actor,$input+['event'=>'view']);
track($actor,$input+['event'=>'heartbeat']);
$range=period(['range'=>'24h']);
check(count(report('live',$range,null,0,100,null)['rows'])===1,'Live tab');
$input['page']='/ui/teams/';
recordEvent('test','demo');
track($actor,$input+['event'=>'view']);
track($actor,$input+['event'=>'leave']);
$range=period(['range'=>'24h']);
check(count(queryRows('SELECT id FROM page_views'))===2 && !queryRows('SELECT id FROM page_views WHERE exited_at IS NULL'),'Closed pages');
check(count(report('live',$range,null,0,100,null)['rows'])===0,'Idle after leave');
foreach (['overview','users','sessions','pages','visits','logins','audit','usage','health','settings','security'] as $name) {
    $result=report($name,$range,null,0,100,null);
    check(!empty($result['rows']),"No rows in $name");
}
foreach (['timeline','sessions','pages','visits','logins','audit','usage','keys'] as $name) {
    $result=report($name,$range,'demo',0,100,null);
    check((int)$result['profile']['views']===2,"Profile failed on $name");
}
check(count(report('visits',$range,'demo',0,100,$input['session'])['rows'])===2,'Tab details');
echo "Tracking, reporting and user history checks passed.\n";

// Check both sides of midnight without changing the HTTP fixture.
db()->beginTransaction();
queryRows("UPDATE sessions SET started_at='2025-01-01 23:59Z', last_seen='2025-01-02 00:01Z',
    ended_at='2025-01-02 00:01Z' WHERE session_id=?",[$input['session']]);
queryRows("UPDATE page_views SET entered_at=CASE WHEN page_path='/ui/users/' THEN '2025-01-01 23:59Z'::timestamptz
    ELSE '2025-01-02 00:00Z'::timestamptz END,duration_seconds=60 WHERE session_id=?",[$input['session']]);
foreach ([null,'demo'] as $filter) {
    foreach ([1,2] as $day) {
        $period=["2025-01-0{$day}T00:00:00Z",'2025-01-0'.($day+1).'T00:00:00Z'];
        $sessions=report('sessions',$period,$filter,0,100,null)['rows'];
        $visits=report('visits',$period,$filter,0,100,$input['session'])['rows'];
        check(count($sessions)===1 && count($visits)===1 && (int)$sessions[0]['views']===1 &&
            (int)$sessions[0]['seconds']===60 && (int)$visits[0]['seconds']===60,'Midnight session totals');
    }
}
db()->rollBack();
