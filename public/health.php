<?php
declare(strict_types=1);
require_once __DIR__.'/../src/core.php';
try {
    queryRows('SELECT 1 FROM events LIMIT 0');
    queryRows("SELECT lam_api.valid_session('','')",[],true);
    if (!extension_loaded('curl')) throw new RuntimeException();
    reply(['status'=>'ok','version'=>VERSION]);
} catch (Throwable $e) {
    reply(['status'=>'unavailable'],503);
}
