<?php
declare(strict_types=1);

require_once __DIR__.'/../../src/core.php';
require_once __DIR__.'/../../src/auth.php';
require_once __DIR__.'/../../src/track.php';
require_once __DIR__.'/../../src/reports.php';

try {
    if ($_SERVER['REQUEST_METHOD']!=='POST') reply(['error'=>'POST required'],405);
    if (empty($_SERVER['HTTP_ORIGIN']) || $_SERVER['HTTP_ORIGIN']!==envValue('PUBLIC_ORIGIN')
        || ($_SERVER['HTTP_X_ACTIVITY_MONITOR'] ?? '')!=='1'
        || trim(explode(';',$_SERVER['CONTENT_TYPE'] ?? '')[0])!=='application/json') {
        reply(['error'=>'Invalid request origin or type'],403);
    }
    $raw = file_get_contents('php://input',false,null,0,8193);
    if (strlen($raw)>8192) reply(['error'=>'Request too large'],413);
    $input = json_decode($raw,true);
    $page = $input['pageName'] ?? '';
    if (!is_string($page) || !is_array($input)) reply(['error'=>'Invalid request'],400);
    if ($page==='track' && envValue('TRACKING_ENABLED')!=='true') reply(['enabled'=>false]);
    $user = identity();
    if ($page==='track') {
        track($user,$input);
        reply(['ok'=>true]);
    }
    $export = ($input['export'] ?? false) === true;
    if (!allowed($user['access'],$page,$export)) {
        recordEvent('Access denied',$user['id']);
        reply(['error'=>'Monitor access is not granted for this view.'],403);
    }
    $uid = $input['user'] ?? null;
    $tab = $input['tab'] ?? null;
    if ($uid!==null && (!is_string($uid) || $uid==='' || strlen($uid)>256 || str_contains($uid,"\0")
        || !in_array($page,['sessions','pages','visits','logins','audit','usage','keys','timeline'],true))) {
        throw new InvalidArgumentException('Invalid user');
    }
    if ($tab!==null && ($page!=='visits' || !is_string($tab)
        || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$tab))) {
        throw new InvalidArgumentException('Invalid session');
    }
    $period = period($input);
    $offset = $input['offset'] ?? 0;
    if (!is_int($offset) || $offset<0 || $offset>1000000) throw new InvalidArgumentException('Invalid offset');
    $limit = 100;
    $data = report($page,$period,$uid,$offset,$limit,$tab);
    if ($export) {
        recordEvent('CSV export: '.$page,$user['id']);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="activity.csv"');
        header('Cache-Control: no-store, private');
        $out = fopen('php://output','wb');
        fwrite($out,"\xEF\xBB\xBF");
        $fields = array_keys($data['rows'][0] ?? []);
        if ($fields) fputcsv($out,$fields,';','"','');
        foreach ($data['rows'] as $row) {
            fputcsv($out,array_map(fn($k)=>csvValue($row[$k] ?? null),$fields),';','"','');
        }
        exit;
    }
    if (!empty($input['open'])) recordEvent('Monitor view: '.$page,$user['id']);
    reply($data+['role'=>$user['access'],'version'=>VERSION,'timezone'=>envValue('DISPLAY_TIMEZONE','UTC'),
        'tracking'=>envValue('TRACKING_ENABLED')==='true','range'=>$period,'generated'=>gmdate('c')]);
} catch (InvalidArgumentException $e) {
    reply(['error'=>$e->getMessage()],400);
} catch (Throwable $e) {
    error_log('Monitor request failed: '.get_class($e).' / '.(int)$e->getCode());
    reply(['error'=>'Data source unavailable. Check database compatibility and gateway connectivity.'],503);
}
