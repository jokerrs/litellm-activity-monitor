#!/usr/bin/env bash
set -euo pipefail
umask 077
cd "$(dirname "${BASH_SOURCE[0]}")/.."
die() { echo "$*" >&2; exit 1; }
[[ -f .env && ! -L .env ]] || die "Copy .env.example to .env and configure it first."
chmod 600 .env
declare -A seen=()
while IFS= read -r line || [[ -n "$line" ]]; do
    [[ -z "$line" || "$line" = \#* ]] && continue
    [[ "$line" =~ ^([A-Z_]+)=([a-zA-Z0-9._:/,@-]*)$ ]] || die "Invalid .env entry. Use plain key=value lines."
    key=${BASH_REMATCH[1]}
    value=${BASH_REMATCH[2]}
    case "$key" in
        MONITOR_MODE|MONITOR_IMAGE|PUBLIC_ORIGIN|BASE_PATH|DISPLAY_TIMEZONE|LITELLM_URL|LITELLM_DB|PG_CONTAINER|PG_HOST|GATEWAY_NETWORK|LOCAL_PORT|OWNER_IDS|AUDITOR_IDS|VIEWER_IDS|TRACKING_ENABLED|RETENTION_DAYS|DB_PASSWORD) ;;
        *) die "Unexpected setting $key" ;;
    esac
    [[ -z ${seen[$key]+x} ]] || die "Duplicate setting $key"
    seen[$key]=1
    printf -v "$key" '%s' "$value"
done < .env
for key in PUBLIC_ORIGIN BASE_PATH DISPLAY_TIMEZONE LITELLM_URL LITELLM_DB PG_CONTAINER PG_HOST GATEWAY_NETWORK LOCAL_PORT OWNER_IDS TRACKING_ENABLED RETENTION_DAYS; do
    [[ -n ${seen[$key]+x} && -n ${!key:-} ]] || die "Set $key in .env"
done
[[ "$PUBLIC_ORIGIN" =~ ^https://[[:alnum:].-]+(:[0-9]+)?$ && "$PUBLIC_ORIGIN" != https://gateway.example.com ]] || die "Set a real HTTPS PUBLIC_ORIGIN without a trailing slash."
[[ "$BASE_PATH" =~ ^/[a-zA-Z0-9_-]+$ ]] || die "Use a single URL path segment with a leading slash."
[[ "$LITELLM_URL" =~ ^https?://[[:alnum:].-]+(:[0-9]+)?$ ]] || die "Set LITELLM_URL to a trusted gateway origin."
[[ "$LITELLM_DB" =~ ^[a-zA-Z_][a-zA-Z0-9_]*$ && "$LITELLM_DB" != lam_activity ]] || die "Invalid gateway database"
[[ "$PG_CONTAINER" =~ ^[[:alnum:]][[:alnum:]_.-]*$ && "$PG_HOST" =~ ^[[:alnum:]_.-]+$ ]] || die "Invalid PostgreSQL configuration"
[[ "$LOCAL_PORT" =~ ^[1-9][0-9]{3,4}$ && "$LOCAL_PORT" -le 65535 ]] || die "Invalid local port"
[[ "$RETENTION_DAYS" =~ ^[1-9][0-9]{0,2}$ && "$RETENTION_DAYS" -le 365 ]] || die "Retention must be 1–365 days"
[[ "$TRACKING_ENABLED" = true || "$TRACKING_ENABLED" = false ]] || die "Set TRACKING_ENABLED to true or false"
[[ "$OWNER_IDS" =~ ^[a-zA-Z0-9._:@-]+(,[a-zA-Z0-9._:@-]+)*$ ]] || die "Set OWNER_IDS to your LiteLLM user ID"
# Ignore ambient image overrides. Both services use the same reviewed artifact.
[[ -n ${seen[MONITOR_MODE]+x} ]] || MONITOR_MODE=registry
[[ -n ${seen[MONITOR_IMAGE]+x} ]] || MONITOR_IMAGE=
release=$(sed -n "s/^const VERSION = '\([0-9.]*\)';$/v\1/p" src/core.php)
[[ "$release" =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ ]] || die "Missing release version"
case "$MONITOR_MODE" in
    registry)
        MONITOR_IMAGE=${MONITOR_IMAGE:-ghcr.io/jokerrs/litellm-activity-monitor:$release}
        [[ "$MONITOR_IMAGE" =~ ^[a-z0-9][a-z0-9._:/-]+(:v[0-9]+\.[0-9]+\.[0-9]+|@sha256:[a-f0-9]{64})$ ]] ||
            die "Use an image pinned by release tag or digest"
        [[ "$MONITOR_IMAGE" == *:"$release" || "$MONITOR_IMAGE" == *@sha256:* ]] ||
            die "MONITOR_IMAGE must match $release"
        ;;
    source)
        [[ -z "$MONITOR_IMAGE" ]] || die "Remove MONITOR_IMAGE in source mode"
        MONITOR_IMAGE=litellm-activity-monitor:local
        ;;
    *) die "Set MONITOR_MODE to registry or source" ;;
esac
export MONITOR_IMAGE
if [[ -z ${seen[DB_PASSWORD]+x} ]]; then unset DB_PASSWORD; fi
if [[ -n ${DB_PASSWORD:-} ]]; then
    [[ "$DB_PASSWORD" =~ ^[a-f0-9]{64}$ ]] || die "Expected a generated database password"
fi
compose() { docker compose --env-file .env -p litellm-monitor "$@"; }
pg_sql() {
    docker exec -i "$PG_CONTAINER" sh -c '
        db=$1
        shift
        exec psql -X -q -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d "$db" "$@"
    ' sh "$@"
}
preflight() {
    docker network inspect "$GATEWAY_NETWORK" >/dev/null
    pg_sql "$LITELLM_DB" < sql/preflight.sql >/dev/null
    compose config --quiet
    if [[ "$MONITOR_MODE" = source ]]; then
        docker build --tag "$MONITOR_IMAGE" .
    else
        docker pull "$MONITOR_IMAGE"
    fi
    docker run --rm --network none "$MONITOR_IMAGE" php -r '
        require "/var/www/src/core.php";
        exit("v".VERSION === $argv[1] ? 0 : 1);
    ' "$release" || die "Image version does not match the checkout"
    compose run --rm --no-deps --pull never web php -r 'new DateTimeZone(getenv("DISPLAY_TIMEZONE"));'
}
migrate() {
    pg_sql "$LITELLM_DB" < sql/gateway.sql
    pg_sql lam_activity < sql/activity.sql
}
start_monitor() {
    compose up -d --no-build --pull never --force-recreate || return 1
    for attempt in {1..25}; do
        if curl -fsS --noproxy '*' --max-time 3 "http://127.0.0.1:$LOCAL_PORT/health.php" 2>/dev/null | grep -q '"status":"ok"' &&
            compose exec -T worker php -r '
                require "/var/www/src/core.php";
                // v0.5.0 rollback images predate the heartbeat.
                exit(VERSION === "0.5.0" || @filemtime("/tmp/lam-maintenance.ok") > time()-150 ? 0 : 1);
            ' 2>/dev/null; then
            echo "Database, gateway and worker checks passed on port $LOCAL_PORT."
            return 0
        fi
        sleep 1
    done
    echo "Health check failed. Inspect docker compose logs." >&2
    return 1
}
