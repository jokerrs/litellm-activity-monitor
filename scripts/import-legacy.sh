#!/usr/bin/env bash
# Run while the old writer is paused, before enabling page tracking on this instance.
set -euo pipefail
source "$(dirname "$0")/common.sh"
src=${1:-}
[[ "$src" =~ ^[a-zA-Z_][a-zA-Z0-9_]*$ && "$src" != lam_activity && "$src" != "$LITELLM_DB" ]] ||
    die "Pass the name of a separate, legacy activity database in the same cluster."
[[ "$TRACKING_ENABLED" = false ]] || die "Import before turning on tracking."
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
# PostgreSQL text COPY escapes embedded newlines, tabs and backslashes.
# Read in one consistent snapshot. No IP address, user agent or credential is selected.
pg_sql "$src" -At > "$tmp/data" <<'SQL'
BEGIN TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY;
SET LOCAL TIME ZONE 'UTC';
\echo COPY public.users(user_id,email,user_alias,user_role,first_seen,last_seen) FROM STDIN;
COPY (SELECT user_id,email,user_alias,user_role,first_seen,last_seen FROM public.users) TO STDOUT;
\echo '\\.'
\echo COPY public.sessions(session_id,user_id,started_at,last_seen,ended_at,current_page) FROM STDIN;
COPY (SELECT session_id,user_id,started_at,last_seen,coalesce(ended_at,last_seen),NULL::text FROM public.sessions) TO STDOUT;
\echo '\\.'
\echo COPY public.page_views(session_id,page_path,entered_at,last_seen,exited_at,duration_seconds) FROM STDIN;
COPY (SELECT session_id,page_path,entered_at,last_seen,coalesce(exited_at,last_seen),duration_seconds FROM public.page_views ORDER BY id) TO STDOUT;
\echo '\\.'
COMMIT;
SQL
[[ $(grep -Fxc '\.' "$tmp/data") = 3 ]] || die "Unexpected COPY output. Nothing imported."
{
    cat <<'SQL'
BEGIN;
SET LOCAL lock_timeout='5s';
LOCK public.users,public.sessions,public.page_views IN ACCESS EXCLUSIVE MODE;
DO $$
BEGIN
  IF EXISTS(SELECT FROM public.users) OR EXISTS(SELECT FROM public.sessions) OR EXISTS(SELECT FROM public.page_views)
    THEN RAISE EXCEPTION 'Target activity history must be empty'; END IF;
END $$;
SQL
    cat "$tmp/data"
    cat <<'SQL'
DO $$
BEGIN
  IF EXISTS(SELECT FROM public.page_views WHERE page_path !~ '^/ui/([a-zA-Z0-9_-]+/)*$')
    THEN RAISE EXCEPTION 'Unexpected legacy path. Review the source before importing'; END IF;
END $$;
SELECT (SELECT count(*) FROM public.users) AS users,
       (SELECT count(*) FROM public.sessions) AS sessions,
       (SELECT count(*) FROM public.page_views) AS page_views;
COMMIT;
SQL
} | pg_sql lam_activity
