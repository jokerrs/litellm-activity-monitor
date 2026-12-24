<?php
declare(strict_types=1);
require_once __DIR__.'/../src/core.php';
try {
    queryRows('SELECT 1 FROM events LIMIT 0');
    queryRows("SELECT lam_api.valid_session('','')",[],true);
    // No browser cookies or bearer token. A protected endpoint should reject this probe.
    $probe = curl_init(identityUrl());
    curl_setopt_array($probe, [
        CURLOPT_CONNECTTIMEOUT=>1, CURLOPT_TIMEOUT=>2, CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_PROXY=>'', CURLOPT_HTTPHEADER=>['Accept: application/json'],
        CURLOPT_WRITEFUNCTION=>static fn($ch,$chunk)=>strlen($chunk)
    ]);
    if (!curl_exec($probe) || !in_array(curl_getinfo($probe,CURLINFO_RESPONSE_CODE),[401,403],true)) {
        throw new RuntimeException('Identity endpoint unavailable');
    }
    reply(['status'=>'ok','version'=>VERSION]);
} catch (Throwable $e) {
    reply(['status'=>'unavailable'],503);
}
