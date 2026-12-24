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
track($actor,$input+['event'=>'view']);
track($actor,$input+['event'=>'leave']);
$range=period(['range'=>'24h']);
check(count(queryRows('SELECT id FROM page_views'))===2 && !queryRows('SELECT id FROM page_views WHERE exited_at IS NULL'),'Closed pages');
check(count(report('live',$range,null,0,100,null)['rows'])===0,'Idle after leave');
recordEvent('test','demo');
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
