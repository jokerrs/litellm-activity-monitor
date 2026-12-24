<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require __DIR__.'/../src/track.php';
require __DIR__.'/../src/reports.php';
require __DIR__.'/../src/auth.php';
function check(bool $pass, string $message): void
{
    if (!$pass) throw new RuntimeException($message);
}
putenv('DISPLAY_TIMEZONE=Europe/Paris');
putenv('RETENTION_DAYS=90');
putenv('OWNER_IDS=amy, b');
putenv('AUDITOR_IDS=c');
putenv('VIEWER_IDS=d');
check(roleFor('a')==='none' && roleFor('b')==='owner' && roleFor('c')==='auditor','Explicit access');
check(!allowed('none','overview',false) && !allowed('viewer','overview',true)
    && allowed('viewer','overview',false) && !allowed('auditor','keys',false)
    && !allowed('auditor','settings',false) && allowed('owner','settings',false),'Role policy');
check(present(['valid_sessions'=>5,'live'=>0,'last_seen'=>null])==='Not tracked','No false presence');
check(present(['valid_sessions'=>1,'live'=>1])==='Active now','Live tab');
check(present(['valid_sessions'=>1,'live'=>0,'last_seen'=>gmdate('c')])==='Recently active','Recent activity');
check(present(['valid_sessions'=>1,'live'=>0,'last_seen'=>'2000-01-01T00:00:00Z'])==='Inactive','Old activity');
[, $end] = period(['range'=>'today'],new DateTimeImmutable('2026-07-01T12:34:56.123456Z'));
check(str_contains($end,'.123456'),'Subsecond interval boundary');
check(csvValue(' =1+1')==="' =1+1" && csvValue('demo')==='demo','CSV formulas');
[$a,$b] = period(['range'=>'yesterday'],new DateTimeImmutable('2026-03-30T12:00:00Z'));
check(strtotime($b)-strtotime($a)===23*3600,'Yesterday across spring DST');
[$a,$b] = period(['range'=>'custom','from'=>'2026-10-25','to'=>'2026-10-25'],new DateTimeImmutable('2026-10-27T00:00:00Z'));
check(strtotime($b)-strtotime($a)===25*3600,'Custom dates across fall DST');
try {
    period(['range'=>'custom','from'=>'2026-02-30','to'=>'2026-03-01']);
    throw new RuntimeException('Invalid date accepted');
} catch (InvalidArgumentException $e) {}
try {
    track([],['session'=>'00000000-0000-4000-8000-000000000001','event'=>'view','page'=>'/ui/?private=1']);
    throw new RuntimeException('Full URL accepted');
} catch (InvalidArgumentException $e) {}
echo "Policy, presence, date, CSV and route checks passed.\n";
