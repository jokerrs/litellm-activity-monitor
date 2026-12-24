<?php
declare(strict_types=1);

function directory(): array
{
    $rows = queryRows('SELECT * FROM lam_api.directory()',[],true);
    $lookup = array_column($rows,null,'user_id');
    foreach (queryRows('SELECT user_id,email,user_alias,user_role FROM users') as $r) {
        $lookup[$r['user_id']] ??= $r + ['valid_sessions'=>0,'removed'=>true,'next_expiry'=>null,'last_login'=>null];
    }
    return $lookup;
}

function currentUsers(array $people, array $period): array
{
    $metrics = queryRows("SELECT s.user_id,count(DISTINCT s.session_id) AS sessions,
        count(p.id) AS views,sum(p.duration_seconds) AS seconds
        FROM sessions s JOIN page_views p USING(session_id)
        WHERE p.entered_at>=? AND p.entered_at<? GROUP BY s.user_id",$period);
    $summary = array_column($metrics,null,'user_id');
    $signals = queryRows("SELECT DISTINCT ON (s.user_id) s.user_id,s.last_seen,s.current_page,
        (s.ended_at IS NULL AND s.last_seen>now()-interval '45 seconds')::int AS live
        FROM sessions s ORDER BY s.user_id,live DESC,s.last_seen DESC");
    $signals = array_column($signals,null,'user_id');
    $paths = array_column(queryRows("SELECT DISTINCT ON (s.user_id) s.user_id,p.page_path
        FROM sessions s JOIN page_views p USING(session_id)
        ORDER BY s.user_id,p.entered_at DESC,p.id DESC"),'page_path','user_id');
    $out = [];
    foreach ($people as $id=>$u) {
        $row = $u + ($signals[$id] ?? []) + ($summary[$id] ?? []) +
            ['sessions'=>0,'views'=>0,'seconds'=>0,'last_seen'=>null,'current_page'=>null,'live'=>0];
        $row['status'] = !empty($u['removed']) ? 'Removed account' : present($row);
        $row['page'] = $row['status']==='Active now' ? $row['current_page'] : ($paths[$id] ?? null);
        unset($row['current_page'],$row['live'],$row['removed']);
        $out[] = $row;
    }
    usort($out,static fn($a,$b)=> ($b['status']==='Active now') <=> ($a['status']==='Active now')
        ?: strcmp($b['last_seen'] ?? '',$a['last_seen'] ?? ''));
    return $out;
}

function usageAvailable(string $source): bool
{
    $tables = ['audit'=>'LiteLLM_AuditLog','usage'=>'LiteLLM_SpendLogs'];
    return (bool)queryRows('SELECT (to_regclass(?) IS NOT NULL)::int AS found',
        ['public."'.$tables[$source].'"'],true)[0]['found'];
}

function activitySeries(array $period, ?string $uid): array
{
    return queryRows("SELECT date_trunc('hour',p.entered_at AT TIME ZONE ?) AS hour,
        count(*) AS views,sum(p.duration_seconds) AS seconds
        FROM page_views p JOIN sessions s USING(session_id)
        WHERE p.entered_at>=? AND p.entered_at<?".($uid===null?'':' AND s.user_id=?').
        ' GROUP BY 1 ORDER BY 1',
        [envValue('DISPLAY_TIMEZONE','UTC'),...$period,...($uid===null?[]:[$uid])]);
}

function report(string $page, array $period, ?string $uid, int $offset, int $limit, ?string $tab): array
{
    $cap = ' LIMIT '.($limit+1).' OFFSET '.$offset;
    $where = $uid===null?'':' AND s.user_id=?';
    $args = $uid===null?$period:[...$period,$uid];
    $extra = [];
    $rows = [];
    if ($page==='settings') {
        return ['rows'=>[
            ['setting'=>'Page tracking','value'=>envValue('TRACKING_ENABLED','false')],
            ['setting'=>'Public origin','value'=>envValue('PUBLIC_ORIGIN')],
            ['setting'=>'Base path','value'=>envValue('BASE_PATH')],
            ['setting'=>'Timezone','value'=>envValue('DISPLAY_TIMEZONE')],
            ['setting'=>'Local retention (days)','value'=>retention()],
            ['setting'=>'Dashboard signal interval','value'=>'15 seconds'],
            ['setting'=>'Active window','value'=>'45 seconds']
        ]];
    }
    if ($page==='security') {
        $rows = queryRows("SELECT created_at AS at_time,actor,action FROM events
            WHERE created_at>=? AND created_at<? ORDER BY id DESC".$cap,$period);
    } elseif ($page==='health') {
        $rows = queryRows("SELECT max(last_seen) AS last_signal,
            count(DISTINCT user_id) AS tracked_users,
            count(*) FILTER(WHERE ended_at IS NULL AND last_seen<now()-interval '45 seconds') AS stale_sessions
            FROM sessions");
        $rows[0]['gateway'] = queryRows('SELECT count(*) AS n FROM lam_api.directory()',[],true)[0]['n'].' accounts';
        $rows[0]['tracking'] = envValue('TRACKING_ENABLED');
        $rows[0]['last_cleanup'] = queryRows("SELECT max(created_at) AS t FROM events WHERE action='cleanup'")[0]['t'];
        $rows[0]['audit_table'] = usageAvailable('audit')?'Detected':'Unavailable';
        $rows[0]['spend_table'] = usageAvailable('usage')?'Detected':'Unavailable';
    } elseif ($page==='overview') {
        $agg = queryRows("SELECT count(*) AS views,count(DISTINCT s.user_id) AS visitors,
            count(DISTINCT p.session_id) AS sessions,coalesce(sum(p.duration_seconds),0) AS seconds
            FROM page_views p JOIN sessions s USING(session_id)
            WHERE p.entered_at>=? AND p.entered_at<?",$period)[0];
        $active = queryRows("SELECT DISTINCT user_id FROM sessions
            WHERE ended_at IS NULL AND last_seen>now()-interval '45 seconds'");
        $directory = queryRows('SELECT * FROM lam_api.directory()',[],true);
        $valid = array_column(array_filter($directory,fn($u)=>(int)$u['valid_sessions']>0),'user_id');
        $extra['metrics'] = $agg + ['active'=>count(array_intersect($valid,array_column($active,'user_id'))),
            'registered'=>count($directory),'authorized'=>count($valid)];
        $extra['series'] = activitySeries($period,null);
        $rows = queryRows("SELECT page_path AS page,count(*) AS views,sum(duration_seconds) AS seconds
            FROM page_views WHERE entered_at>=? AND entered_at<? GROUP BY page_path ORDER BY views DESC,page_path LIMIT 8",$period);
    } elseif ($page==='users' || $page==='live') {
        $rows = currentUsers(directory(),$period);
        if ($page==='live') $rows = array_values(array_filter($rows,fn($r)=>$r['status']==='Active now'));
        $rows = array_slice($rows,$offset,$limit+1);
    } elseif ($page==='sessions') {
        $rows = queryRows("SELECT s.user_id AS actor,s.started_at AS at_time,s.last_seen,s.ended_at,
            count(p.id) AS views,coalesce(sum(p.duration_seconds),0) AS seconds,s.session_id::text AS tab
            FROM sessions s LEFT JOIN page_views p USING(session_id)
            WHERE s.started_at<? AND s.last_seen>=?".$where."
            GROUP BY s.session_id ORDER BY s.started_at DESC,s.session_id".$cap,
            [$period[1],$period[0],...($uid===null?[]:[$uid])]);
    } elseif ($page==='pages') {
        $rows = queryRows("SELECT p.page_path AS page,count(*) AS views,count(DISTINCT s.user_id) AS visitors,
            sum(p.duration_seconds) AS seconds,round(avg(p.duration_seconds)) AS average_seconds
            FROM page_views p JOIN sessions s USING(session_id)
            WHERE p.entered_at>=? AND p.entered_at<?".$where."
            GROUP BY p.page_path ORDER BY views DESC,page".$cap,$args);
        $extra['series'] = activitySeries($period,$uid);
    } elseif ($page==='visits') {
        $rows = queryRows("SELECT s.user_id AS actor,p.entered_at AS at_time,p.page_path AS page,
            p.exited_at,p.duration_seconds AS seconds FROM page_views p JOIN sessions s USING(session_id)
            WHERE p.entered_at>=? AND p.entered_at<?".$where.($tab===null?'':' AND s.session_id=?').
            " ORDER BY p.entered_at DESC,p.id DESC".$cap,[...$args,...($tab===null?[]:[$tab])]);
    } elseif ($page==='logins') {
        $rows = queryRows("SELECT * FROM lam_api.logins(?,?,?) ORDER BY at_time DESC,actor".$cap,[$uid,...$period],true);
    } elseif ($page==='audit' || $page==='usage') {
        if (!usageAvailable($page)) return ['rows'=>[],'notice'=>'Gateway data source unavailable.'];
        $fn = $page==='audit'?'audit':'usage_by_model';
        $rows = queryRows("SELECT * FROM lam_api.$fn(?,?,?)".$cap,[$uid,...$period],true);
        if (!$rows && !$offset) $extra['notice']='No matching records. Check gateway logging and feature availability.';
    } elseif ($page==='keys' && $uid!==null) {
        $rows = queryRows("SELECT * FROM lam_api.key_labels(?)".$cap,[$uid],true);
    } elseif ($page==='timeline' && $uid!==null) {
        $sourceLimit = $limit+$offset+1;
        $rows = queryRows("SELECT p.entered_at AS at_time,'Visit' AS event,p.page_path AS detail,
            p.duration_seconds AS seconds FROM page_views p JOIN sessions s USING(session_id)
            WHERE p.entered_at>=? AND p.entered_at<? AND s.user_id=?
            ORDER BY p.entered_at DESC,p.id DESC LIMIT $sourceLimit",$args);
        $history = queryRows("SELECT at_time,'Login' AS event,status AS detail,NULL::int AS seconds
            FROM lam_api.logins(?,?,?) UNION ALL
            SELECT at_time,'Audit',concat_ws(' · ',action,object_type,fields),NULL::int
            FROM lam_api.audit(?,?,?) ORDER BY 1 DESC,2,3 LIMIT $sourceLimit",
            [$uid,...$period,$uid,...$period],true);
        $rows = array_merge($rows,$history);
        usort($rows,static fn($a,$b)=>strcmp($b['at_time'],$a['at_time']));
        $rows = array_slice($rows,$offset,$limit+1);
    } else {
        throw new InvalidArgumentException('Unknown view');
    }
    if ($uid!==null || isset($rows[0]['actor'])) {
        $people = directory();
        if ($uid!==null) {
            if (!isset($people[$uid])) reply(['error'=>'Unknown user'],404);
            $extra['profile'] = currentUsers([$uid=>$people[$uid]],$period)[0];
        }
        foreach ($rows as &$row) {
            if (!isset($row['actor'])) continue;
            $person = $people[$row['actor']] ?? [];
            $row['name'] = $person['email'] ?? $person['user_alias'] ?? $row['actor'];
        }
        unset($row);
    }
    return $extra+['rows'=>array_slice($rows,0,$limit),'more'=>count($rows)>$limit];
}
