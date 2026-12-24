<?php
declare(strict_types=1);
// Local fixture only. This file is outside the Docker build context.
if ($_SERVER['REQUEST_URI'] !== '/management/v1/users/me' ||
    ($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer fixture-credential') {
    http_response_code(401);
    exit;
}
header('Content-Type: application/json');
echo json_encode(['user_id'=>'demo','user_role'=>'proxy_admin']);
