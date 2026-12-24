<?php
declare(strict_types=1);
$origin = 'https://demo.example.org';
function request(string $path, int $expected, ?array $body=null, bool $session=false, ?string $source=null): string
{
    global $origin;
    $curl = curl_init('http://127.0.0.1/'.$path);
    $headers = ['Origin: '.($source ?? $origin),'Content-Type: application/json','X-Activity-Monitor: 1'];
    if ($body !== null) curl_setopt($curl,CURLOPT_POSTFIELDS,json_encode($body));
    if ($session) {
        $payload = json_encode(['user_id'=>'demo','key'=>'fixture-credential']);
        $headers[] = 'Cookie: token=test.'.rtrim(strtr(base64_encode($payload), '+/', '-_'),'=').'.fixture';
    }
    curl_setopt_array($curl,[CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>5]);
    $result = curl_exec($curl);
    $status = curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
    if ($status!==$expected || $result===false) throw new RuntimeException("HTTP $path expected $expected, got $status");
    return $result;
}
request('',200);
request('health.php',200);
request('api/',405);
$report = ['pageName'=>'overview'];
request('api/',401,$report);
request('api/',403,$report,true,'https://untrusted.example.org');
$role = $argv[1] ?? 'owner';
if ($role === 'none') {
    request('api/',403,$report,true);
    request('api/',403,['pageName'=>'visits','export'=>true],true);
    exit;
}
if ($role === 'viewer' || $role === 'auditor') {
    $data = json_decode(request('api/',200,$report,true),true);
    if ($data['role'] !== $role) throw new RuntimeException('Unexpected role');
    request('api/',403,['pageName'=>'settings'],true);
    request('api/',403,['pageName'=>'keys','user'=>'demo'],true);
    request('api/',$role==='viewer'?403:200,['pageName'=>'timeline','user'=>'demo'],true);
    request('api/',$role==='viewer'?403:200,['pageName'=>'visits','export'=>true],true);
    echo "HTTP role $role checks passed.\n";
    exit;
}
$overview = json_decode(request('api/',200,$report,true),true);
if ($overview['role']!=='owner' || (int)$overview['metrics']['views']!==2) throw new RuntimeException('Overview failed');
request('api/',200,['pageName'=>'timeline','user'=>'demo'],true);
request('api/',200,['pageName'=>'visits','export'=>true],true);
echo "HTTP authentication, origin, report and export checks passed.\n";
