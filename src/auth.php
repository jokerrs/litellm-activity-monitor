<?php
declare(strict_types=1);

function rejectSession(): never
{
    reply(['error'=>'Sign in to LiteLLM with a valid dashboard session.'],401);
}

// The cookie is untrusted transport. Never use its role or email to grant access.
function identity(): array
{
    $cookie = $_COOKIE['token'] ?? '';
    if (!is_string($cookie) || strlen($cookie)>12000) rejectSession();
    $parts = explode('.', $cookie);
    if (count($parts)!==3) rejectSession();
    $raw = base64_decode(strtr($parts[1], '-_', '+/'), true);
    $payload = $raw === false ? null : json_decode($raw,true);
    $token = $payload['key'] ?? null;
    $uid = $payload['user_id'] ?? null;
    if (!is_string($token) || !preg_match('/^[\x21-\x7e]{12,1024}$/D',$token)
        || !is_string($uid) || $uid === '' || strlen($uid)>256 || str_contains($uid,"\0")
        || (isset($payload['exp']) && (int)$payload['exp'] <= time())) rejectSession();

    $valid = queryRows('SELECT lam_api.valid_session(?,?)::int AS ok', [hash('sha256',$token),$uid],true);
    if ((int)$valid[0]['ok'] !== 1) rejectSession();

    $url = rtrim(envValue('LITELLM_URL'),'/').'/management/v1/users/me';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>5, CURLOPT_CONNECTTIMEOUT=>2,
        CURLOPT_FOLLOWLOCATION=>false, CURLOPT_PROXY=>'',
        CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token,'Accept: application/json']
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
    if ($code === 401 || $code === 403) rejectSession();
    if ($code!==200 || !is_string($body)) reply(['error'=>'Gateway identity unavailable'],503);
    $user = json_decode($body,true);
    if (($user['user_id'] ?? null) !== $uid || !is_string($user['user_role'] ?? null)) rejectSession();
    return ['id'=>$uid,'email'=>$user['user_email'] ?? null,'alias'=>$user['user_alias'] ?? null,
        'role'=>$user['user_role'],'access'=>roleFor($uid)];
}
