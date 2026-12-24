#!/usr/bin/env bash
# Run from a reviewed checkout, after git pull --ff-only.
set -euo pipefail
source "$(dirname "$0")/common.sh"
[[ -n ${DB_PASSWORD:-} ]] || die "Missing monitor password"
snapshot="backups/$(date -u +%Y%m%d-%H%M%S)"
mkdir -p backups
mkdir -m 700 "$snapshot"
docker exec "$PG_CONTAINER" sh -c 'exec pg_dump -U "$POSTGRES_USER" -Fc lam_activity' > "$snapshot/activity.dump"
docker exec "$PG_CONTAINER" sh -c 'exec pg_dump -U "$POSTGRES_USER" -n lam_api -s "$1"' sh "$LITELLM_DB" > "$snapshot/bridge.sql"
cp .env "$snapshot/"
old_tag="litellm-activity-monitor:backup-${snapshot##*/}"
running=$(compose ps -q web)
[[ -n "$running" ]] || die "Start the current monitor first"
image=$(docker inspect --format '{{.Config.Image}}' "$running")
[[ $(docker image inspect --format '{{.Id}}' "$image") = $(docker inspect --format '{{.Image}}' "$running") ]] ||
    die "The local tag no longer matches the running image. Resolve before updating."
docker image tag "$image" "$old_tag"
echo "Local backup $snapshot. Previous image $old_tag"
preflight
migrate
if ! start_monitor; then
    echo "Restoring the previous application image. Schema changes are retained." >&2
    docker image tag "$old_tag" litellm-activity-monitor:local
    start_monitor
    exit 1
fi
