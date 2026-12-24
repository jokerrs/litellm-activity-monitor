#!/usr/bin/env bash
# Runs against a new, disposable network, database container and synthetic gateway only.
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
id="lam-test-$(openssl rand -hex 6)"
tmp=$(mktemp -d)
cleanup() {
    docker rm -fv "$id-web" "$id-pg" >/dev/null 2>&1 || true
    docker network rm "$id" >/dev/null 2>&1 || true
    docker image rm "$id:web" >/dev/null 2>&1 || true
    rm -rf "$tmp"
}
trap cleanup EXIT
docker build -t "$id:web" .
docker network create --internal "$id" >/dev/null
docker run --name "$id-pg" -d --network "$id" -e POSTGRES_USER=postgres -e POSTGRES_DB=fixture \
    -e POSTGRES_PASSWORD="$(openssl rand -hex 32)" postgres:17-alpine >/dev/null
for attempt in {1..45}; do
    if docker exec "$id-pg" pg_isready -h 127.0.0.1 -U postgres -d fixture >/dev/null 2>&1; then break; fi
    sleep 1
done
cp -r scripts sql src "$tmp/"
sed -e "s/^PG_HOST=.*/PG_HOST=$id-pg/" -e "s/^PG_CONTAINER=.*/PG_CONTAINER=$id-pg/" \
    -e 's/^OWNER_IDS=.*/OWNER_IDS=demo/' -e 's/^PUBLIC_ORIGIN=.*/PUBLIC_ORIGIN=https:\/\/demo.example.org/' \
    -e 's/^LITELLM_DB=.*/LITELLM_DB=fixture/' .env.example > "$tmp/.env"
printf 'DB_PASSWORD=%s\n' "$(openssl rand -hex 32)" >> "$tmp/.env"
(
    source "$tmp/scripts/common.sh"
    pg_sql fixture < "$OLDPWD/tests/fixture.sql"
    pg_sql fixture < sql/preflight.sql
    { printf '\\set password %s\n' "$DB_PASSWORD"; cat sql/bootstrap.sql; } | pg_sql fixture -v gateway=fixture
    migrate
    migrate
    pg_sql fixture < "$OLDPWD/tests/verify.sql"
    pg_sql fixture -c "CREATE DATABASE legacy"
    pg_sql legacy < sql/activity.sql
    pg_sql legacy <<'SQL'
INSERT INTO users(user_id,user_role) VALUES('legacy','internal_user');
INSERT INTO sessions(session_id,user_id) VALUES('10000000-0000-4000-8000-000000000001','legacy');
INSERT INTO page_views(session_id,page_path) VALUES('10000000-0000-4000-8000-000000000001','/ui/home/');
SQL
    bash scripts/import-legacy.sh legacy
    [[ $(pg_sql lam_activity -Atc 'SELECT count(*) FROM page_views WHERE exited_at IS NOT NULL') = 1 ]]
    if bash scripts/import-legacy.sh legacy >/dev/null 2>&1; then echo 'Duplicate import accepted'; exit 1; fi
    pg_sql lam_activity -c "DELETE FROM users WHERE user_id='legacy'"
)
docker run --rm --network "$id" --env-file "$tmp/.env" -v "$PWD/tests:/var/www/tests:ro" \
    "$id:web" php /var/www/tests/integration.php
docker run --rm --network "$id" --env-file "$tmp/.env" "$id:web" php /var/www/src/maintenance.php

docker exec "$id-pg" psql -U postgres -d fixture -v ON_ERROR_STOP=1 \
    -c "UPDATE public.\"LiteLLM_VerificationToken\" SET token=encode(sha256('fixture-credential'::bytea),'hex')"
docker run -d --name "$id-web" --network "$id" --env-file "$tmp/.env" \
    -e LITELLM_URL=http://127.0.0.1:8080 -v "$PWD/tests:/var/www/tests:ro" "$id:web" >/dev/null
docker exec -d "$id-web" php -S 127.0.0.1:8080 /var/www/tests/identity.php
for attempt in {1..15}; do
    if docker exec "$id-web" php -r 'exit(@fsockopen("127.0.0.1",8080) && @fsockopen("127.0.0.1",80) ? 0 : 1);'; then break; fi
    sleep 1
done
docker exec "$id-web" php /var/www/tests/http.php

for role in auditor viewer none; do
    docker rm -f "$id-web" >/dev/null
    auditor=; viewer=
    if [[ $role = auditor ]]; then auditor=demo; fi
    if [[ $role = viewer ]]; then viewer=demo; fi
    docker run -d --name "$id-web" --network "$id" --env-file "$tmp/.env" \
        -e OWNER_IDS= -e AUDITOR_IDS="$auditor" -e VIEWER_IDS="$viewer" \
        -e LITELLM_URL=http://127.0.0.1:8080 -v "$PWD/tests:/var/www/tests:ro" "$id:web" >/dev/null
    docker exec -d "$id-web" php -S 127.0.0.1:8080 /var/www/tests/identity.php
    for attempt in {1..15}; do
        if docker exec "$id-web" php -r 'exit(@fsockopen("127.0.0.1",8080) && @fsockopen("127.0.0.1",80) ? 0 : 1);'; then break; fi
        sleep 1
    done
    docker exec "$id-web" php /var/www/tests/http.php "$role"
done
