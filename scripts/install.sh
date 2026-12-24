#!/usr/bin/env bash
set -euo pipefail
source "$(dirname "$0")/common.sh"
collision=$(pg_sql "$LITELLM_DB" -Atc "SELECT EXISTS(SELECT FROM pg_roles WHERE rolname IN ('lam_app','lam_bridge')) OR EXISTS(SELECT FROM pg_database WHERE datname='lam_activity') OR to_regnamespace('lam_api') IS NOT NULL")
[[ "$collision" = f ]] || die "Monitor names already exist. Check the target cluster. For an installed monitor use scripts/update.sh."
if [[ -z ${seen[DB_PASSWORD]+x} ]]; then
    DB_PASSWORD=$(openssl rand -hex 32)
    printf '\nDB_PASSWORD=%s\n' "$DB_PASSWORD" >> .env
fi
[[ "$DB_PASSWORD" =~ ^[a-f0-9]{64}$ ]] || die "Remove a blank password line and retry."
preflight
{ printf '\\set password %s\n' "$DB_PASSWORD"; cat sql/bootstrap.sql; } |
    pg_sql "$LITELLM_DB" -v gateway="$LITELLM_DB"
migrate
start_monitor
echo "Check the Nginx example before publishing $PUBLIC_ORIGIN$BASE_PATH/."
