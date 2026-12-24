#!/usr/bin/env bash
# Dedicated GitHub-hosted runner only. Exercise both modes with disposable services.
set -euo pipefail
[[ ${GITHUB_ACTIONS:-} = true && ${RUNNER_ENVIRONMENT:-} = github-hosted ]] || exit 1
cd "$(dirname "$0")/.."
umask 077
id="lam-test-$(openssl rand -hex 6)"
tmp=$(mktemp -d)
cp -r scripts src public sql compose.yaml .dockerignore Dockerfile "$tmp/"
cp tests/{fixture.sql,identity.php} .env.example "$tmp/"
cd "$tmp"
[[ -z $(docker ps -aq --filter label=com.docker.compose.project=litellm-monitor) ]] || exit 1
cleanup() {
    docker compose down >/dev/null 2>&1 || true
    docker rm -fv "$id-pg" "$id-identity" "$id-registry" >/dev/null 2>&1 || true
    docker network rm "$id" >/dev/null 2>&1 || true
    rm -rf "$tmp"
}
trap cleanup EXIT
docker network create "$id"
docker run -d --name "$id-pg" --network "$id" -e POSTGRES_USER=postgres -e POSTGRES_DB=fixture \
    -e POSTGRES_PASSWORD="$(openssl rand -hex 32)" postgres:17-alpine
docker run -d --name "$id-registry" -p 127.0.0.1:5050:5000 registry:2
docker build -t "$id:web" .
docker run -d --name "$id-identity" --network "$id" -v "$PWD/identity.php:/identity.php:ro" \
    "$id:web" php -S 0.0.0.0:8080 /identity.php
for attempt in {1..45}; do
    if docker exec "$id-pg" pg_isready -h 127.0.0.1 -U postgres -d fixture >/dev/null; then break; fi
    sleep 1
done
docker exec -i "$id-pg" psql -v ON_ERROR_STOP=1 -U postgres -d fixture < fixture.sql
sed -e "s/^PG_HOST=.*/PG_HOST=$id-pg/" -e "s/^PG_CONTAINER=.*/PG_CONTAINER=$id-pg/" \
    -e 's/^OWNER_IDS=.*/OWNER_IDS=demo/' -e "s/^GATEWAY_NETWORK=.*/GATEWAY_NETWORK=$id/" \
    -e 's|^PUBLIC_ORIGIN=.*|PUBLIC_ORIGIN=https://demo.example.org|' \
    -e "s|^LITELLM_URL=.*|LITELLM_URL=http://$id-identity:8080|" \
    -e 's/^LITELLM_DB=.*/LITELLM_DB=fixture/' .env.example > .env
# An old .env without mode or image must select the matching GHCR tag.
sed -i '/^MONITOR_MODE=/d' .env
tag=$(docker run --rm "$id:web" php -r 'require "/var/www/src/core.php"; echo "v".VERSION;')
(source scripts/common.sh; [[ "$MONITOR_IMAGE" = "ghcr.io/jokerrs/litellm-activity-monitor:$tag" ]])
image="127.0.0.1:5050/monitor:$tag"
docker tag "$id:web" "$image"
docker push "$image"
docker image rm "$image"
echo "MONITOR_IMAGE=$image" >> .env
bash scripts/install.sh
[[ $(docker inspect -f '{{.Config.Image}}' "$(docker compose ps -q web)") = "$image" ]]
if bash scripts/install.sh; then echo "Duplicate install accepted"; exit 1; fi
sed -i '/^MONITOR_IMAGE=/d' .env
echo MONITOR_MODE=source >> .env
bash scripts/update.sh
running_image() { docker inspect -f '{{.Image}}' "$(docker compose ps -q "$1")"; }
before=$(running_image web)
[[ "$before" = "$(running_image worker)" ]]
docker compose exec -T worker php -r 'exit(is_file("/tmp/lam-maintenance.ok") ? 0 : 1);'
docker stop "$id-identity"
[[ $(curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1:4081/health.php) = 503 ]]
docker start "$id-identity"
echo '<?php http_response_code(503);' > public/health.php
if bash scripts/update.sh > update.log 2>&1; then echo "Unhealthy update accepted"; exit 1; fi
cat update.log
grep -q 'Previous image restored' update.log
[[ "$before" = "$(running_image web)" && "$before" = "$(running_image worker)" ]]
curl -fsS http://127.0.0.1:4081/health.php
echo 'Registry install, source update, identity outage and rollback passed.'
