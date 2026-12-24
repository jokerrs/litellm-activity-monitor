<?php
declare(strict_types=1);

const VERSION = '0.5.1';
const LIVE_SECONDS = 45;

function identityUrl(): string
{
    return rtrim(envValue('LITELLM_URL'),'/').'/management/v1/users/me';
}

function envValue(string $key, string $fallback = ''): string
{
    $value = getenv($key);
    return $value === false || $value === '' ? $fallback : $value;
}

function db(bool $gateway = false): PDO
{
    static $pool = [];
    $name = $gateway ? envValue('LITELLM_DB') : 'lam_activity';
    if (!isset($pool[$name])) {
        $pdo = new PDO('pgsql:host='.envValue('PG_HOST').';dbname='.$name.';connect_timeout=3',
            'lam_app', envValue('DB_PASSWORD'), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        $pdo->exec("SET TIME ZONE 'UTC'; SET statement_timeout='10s'; SET lock_timeout='3s'");
        $pool[$name] = $pdo;
    }
    return $pool[$name];
}

function queryRows(string $sql, array $params = [], bool $gateway = false): array
{
    $stmt = db($gateway)->prepare($sql);
    $stmt->execute($params);
    return $stmt->columnCount() ? $stmt->fetchAll() : [];
}

function reply(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Cache-Control: private, no-store');
    header('Content-Type: application/json; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function recordEvent(string $event, ?string $actor = null): void
{
    queryRows('INSERT INTO events(actor,action) VALUES (?,?)', [$actor, $event]);
}

function roleFor(string $uid): string
{
    foreach (['owner', 'auditor', 'viewer'] as $role) {
        $ids = array_filter(array_map('trim', explode(',', envValue(strtoupper($role).'_IDS'))), 'strlen');
        if ($uid !== '' && in_array($uid, $ids, true)) return $role;
    }
    return 'none';
}

function allowed(string $role, string $page, bool $export): bool
{
    return match ($role) {
        'owner' => true,
        'auditor' => !in_array($page, ['settings','keys'], true),
        'viewer' => !$export && $page === 'overview',
        default => false,
    };
}

function retention(): int
{
    return min(365, max(1, (int)envValue('RETENTION_DAYS','90')));
}

function period(array $input, ?DateTimeImmutable $clock = null): array
{
    $tz = new DateTimeZone(envValue('DISPLAY_TIMEZONE','UTC'));
    $now = ($clock ?? new DateTimeImmutable())->setTimezone($tz);
    $today = $now->setTime(0,0);
    $floor = $now->sub(new DateInterval('PT'.(retention()*24).'H'));
    $end = $now;
    $range = $input['range'] ?? '7d';
    if ($range === 'custom') {
        $parse = static function ($value) use ($tz) {
            if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
                throw new InvalidArgumentException('Invalid calendar date');
            }
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $tz);
            if (!$date || $date->format('Y-m-d') !== $value) throw new InvalidArgumentException('Invalid calendar date');
            return $date;
        };
        $start = $parse($input['from'] ?? null);
        $end = min($now, $parse($input['to'] ?? null)->modify('+1 day'));
    } else {
        $start = match ($range) {
            'today' => $today,
            'yesterday' => $today->modify('-1 day'),
            '24h' => $now->sub(new DateInterval('PT24H')),
            '7d','30d','90d' => $now->modify('-'.(int)$range.' days'),
            default => throw new InvalidArgumentException('Invalid period')
        };
        if ($range === 'yesterday') $end = $today;
    }
    $start = max($floor, $start);
    if ($start >= $end) throw new InvalidArgumentException('Empty range or outside retention');
    // PostgreSQL stores microseconds. Truncation drops events from the current second.
    $format = 'Y-m-d\TH:i:s.uP';
    return [$start->format($format), $end->format($format)];
}

function present(array $row): string
{
    if (!empty($row['live']) && (int)$row['valid_sessions'] > 0) return 'Active now';
    if (empty($row['last_seen'])) return 'Not tracked';
    return strtotime($row['last_seen']) >= time()-300 ? 'Recently active' : 'Inactive';
}

function csvValue(mixed $v): string
{
    $s = (string)$v;
    return preg_match('/^[\s\x00-\x1f]*[=+\-@]|^[\t\r\n]/u',$s) ? "'".$s : $s;
}
