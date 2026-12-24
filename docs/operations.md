# Operations

## Configuration and deployment

Keep a private copy of `.env` outside the checkout. Restrict its permissions to the operator. Do not source it in a shell. The scripts parse a fixed set of plain settings. The installer checks gateway columns before provisioning and refuses collisions with existing roles or a database. Database creation is separate from the transaction that provisions the roles. If setup stops partway, review the error and the created objects before retrying. Never drop an existing database to make the installer proceed.

| Setting | Meaning |
| --- | --- |
| `MONITOR_MODE` | `registry` (default, including older configurations) pulls the version from the checkout. `source` builds a local image. |
| `MONITOR_IMAGE` | Optional trusted mirror in registry mode, pinned to the matching tag or SHA-256 digest. Leave unset to follow release tags automatically. Omit in source mode. |
| `PUBLIC_ORIGIN` | HTTPS scheme and host of the LiteLLM admin site. Include any non-default port. No trailing slash. |
| `BASE_PATH`, `LOCAL_PORT` | External path prefix and local loopback port. Manually match both in the Nginx snippets. |
| `LITELLM_URL` | Trusted internal LiteLLM HTTP(S) origin, reachable from the monitor. |
| `PG_CONTAINER`, `PG_HOST` | Docker name used for administrator commands and DNS hostname used by PHP. Both must point to the same PostgreSQL cluster. |
| `GATEWAY_NETWORK`, `LITELLM_DB` | Existing external Docker network name and LiteLLM database name. |
| `OWNER_IDS`, `AUDITOR_IDS`, `VIEWER_IDS` | Comma-separated stable gateway user IDs. The first matching role wins, in this order. |
| `DISPLAY_TIMEZONE` | IANA timezone. Database sessions use UTC. |
| `TRACKING_ENABLED` | Set to `true` only after configuring the optional integration and your information policy. |
| `RETENTION_DAYS` | 1–365 days, default 90. Applies to local activity records and the date filter floor. |
| `DB_PASSWORD` | Generated on first installation. Do not edit without rotating the database login at the same time. |

A private preview can use `BASE_PATH=/activity-preview` and port 4081. Replace every `/activity` prefix in your copy of the Nginx examples. Never expose the listener on a public interface. Keep the original admin host restrictions, TLS, upstream configuration and request limits. The application posts to `api/` relative to its external path. The trailing slash on the Nginx proxy target strips that prefix for Apache.

## Health checks

Keep `health.php` local. It queries both databases and calls `/management/v1/users/me` without credentials or redirects. The gateway must respond with HTTP 401 or 403 within two seconds. A timeout, 404, redirect or unexpected success fails readiness. Verify a real authenticated login separately. The worker records a heartbeat after each successful maintenance transaction. A heartbeat older than 150 seconds fails the worker probe. A rollback to 0.5.0 can check only whether the old worker runs.

Session times describe the tab lifetime. Counts and durations use visits that started inside the selected period, matching Page history. Visits spanning midnight are attributed to their start date.

## Import existing page history

Use only with the legacy 0.4-style PostgreSQL schema on the same cluster. The source must contain `users`, `sessions` and `page_views` with the columns in [the import script](../scripts/import-legacy.sh). It must be a trusted activity database, distinct from the LiteLLM database. The script takes a consistent read-only snapshot and copies selected columns to the new database. IP addresses, user agents and old local audit records are omitted. Open visits are closed at their last signal. The live gateway supplies account, login and audit data independently.

1. Back up the existing activity database. Pause its tracker and writes for the final copy. Leave LiteLLM and PostgreSQL running.
2. Install the new monitor separately with tracking disabled. Confirm the target contains no user, session or page records. Choose retention before importing. An hourly cleanup may remove history outside that window.
3. Use the **database name** as the argument. The following is an example.

```bash
bash scripts/import-legacy.sh legacy_activity
```

Compare the printed totals with the old database. Check a known account and select a historical date. New page row IDs are generated on import. The transaction aborts on existing history or unexpected path formats. Writes made to the original database after the snapshot are not synchronized. Do not run two trackers on the same page.

## Enable page analytics

No tracker is required for login, audit or model reports. Before enabling collection, disclose what is measured, who can access it and when it expires. Configure the web service and your existing UI proxy together.

1. Set `TRACKING_ENABLED=true` and run `bash scripts/compose.sh up -d --pull never --no-build --force-recreate web` from the repository. Update the worker too if the retention setting changed.
2. Review [the optional snippet](../nginx/track-ui.conf). It requires Nginx's HTTP substitution module. Place it inside the existing proxy location for LiteLLM UI HTML, with the original upstream headers and `proxy_pass`. Remove conflicting legacy script injection. Keep large static assets in their existing location where possible. Do not weaken CSP. If the cookie or policy does not support this integration, leave collection disabled.
3. Check `nginx -t` before reloading. Reload the browser tab and verify one script is loaded and `POST /activity/api/` succeeds. Open a second test account, navigate between two allowlisted UI pages, then switch tabs and confirm the change in the monitor. To disable, remove the snippet and set the flag back to `false`, then recreate the web service.

A tab sends a signal on entry and roughly every 15 seconds while visible. The collector samples navigation once per second. Hidden tabs stop sending heartbeats. The monitor does not track itself. Each interval contributes up to 20 seconds. Events can arrive late or get lost when a browser closes. A page becomes inactive after 45 seconds without a signal. The worker closes stale views every minute at the last signal and prunes old records hourly. The monitor distinguishes recent (within five minutes), inactive, never tracked and removed accounts. Changing the range affects metrics, while current presence, login validity, key aliases and health remain current.

## Updates and recovery

Review the release first, especially SQL and proxy settings. Back up the cluster and keep a private copy of the existing configuration. Check for local edits before switching. These commands also work from the detached checkout created by the install instructions. Replace the example tag with the reviewed target. If using a mirror, update its pin in `.env` to match.

Use `bash scripts/compose.sh` for configuration changes so source builds and registry installs use the same image as the installer. The release tag is the default for direct Compose commands. Avoid deploying the floating `latest` tag.

```bash
git status --short
target=v0.5.1
git fetch origin tag "$target" && git switch --detach "refs/tags/$target" || exit 1
bash scripts/update.sh
docker compose ps
curl -fsS http://127.0.0.1:4081/health.php
```

The updater saves a private application dump, the gateway bridge schema, and the current environment in `backups/`, then tags the running web image before pulling or building its replacement. It verifies the local tag matches the running image. If a new web service fails its startup check it attempts to restore the previous image. The rollback restarts both containers using the backup tag. It leaves the checkout and `.env` in place. Before the next recreation, return to the previous compatible tag and configuration or correct the failed update. Database changes are retained. Review any schema incompatibility and restore from a verified backup if needed. Automatic database restoration could overwrite newer writes. A failed migration requires operator review. A startup check does not validate real user access or Nginx routing. Keep backups private and expire them separately. The monitor never purges gateway tables.

For a manual application rollback, select the printed backup image tag and run `MONITOR_IMAGE=litellm-activity-monitor:backup-YYYYMMDD-HHMMSS docker compose up -d --no-build --pull never`. Restore a compatible configuration if needed. For a legacy cutover, restore the old Nginx locations and original tracker, then resume the original monitor. New records are not copied back. To stop this deployment use `docker compose down` in its checkout. Its PostgreSQL database, schema and roles remain for recovery.
