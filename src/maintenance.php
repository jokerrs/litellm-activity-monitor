<?php
declare(strict_types=1);
require_once __DIR__.'/core.php';
if (PHP_SAPI !== 'cli') exit(1);

function maintain(bool $prune): void
{
    $pdo = db();
    $pdo->beginTransaction();
    $pdo->exec("WITH stale AS (
        SELECT session_id FROM sessions WHERE ended_at IS NULL AND last_seen < now()-interval '45 seconds'
        ORDER BY last_seen LIMIT 1000 FOR UPDATE SKIP LOCKED
    ), closed AS (
        UPDATE sessions s SET ended_at=last_seen,current_page=NULL FROM stale
        WHERE s.session_id=stale.session_id RETURNING s.session_id
    )
    UPDATE page_views p SET exited_at=p.last_seen FROM closed
    WHERE p.session_id=closed.session_id AND exited_at IS NULL");
    if ($prune) {
        $cutoff = "now()-interval '".retention()." days'";
        $pdo->exec("DELETE FROM page_views WHERE entered_at < $cutoff AND exited_at IS NOT NULL");
        $pdo->exec("DELETE FROM sessions WHERE last_seen < $cutoff AND ended_at IS NOT NULL");
        $pdo->exec("DELETE FROM users u WHERE last_seen < $cutoff
            AND NOT EXISTS (SELECT FROM sessions s WHERE u.user_id=s.user_id)");
        $pdo->exec("DELETE FROM events WHERE created_at < $cutoff");
        recordEvent('cleanup');
    }
    $pdo->commit();
}

$next = 0;
do {
    try {
        $prune = time() >= $next;
        maintain($prune);
        if (in_array('--loop',$argv,true) && !touch('/tmp/lam-maintenance.ok')) {
            throw new RuntimeException('Cannot update worker heartbeat');
        }
        if ($prune) $next = time()+3600;
    } catch (Throwable $e) {
        fwrite(STDERR,"Monitor cleanup failed. Check database permissions and connectivity.\n");
        exit(1);
    }
    if (!in_array('--loop',$argv,true)) break;
    sleep(60);
} while (true);
