# Operations

## Configuration and deployment

Keep a private copy of `.env` outside the checkout. Restrict its permissions to the operator. Do not source it in a shell. The scripts parse a fixed set of plain settings. The installer checks gateway columns before provisioning and refuses collisions with existing roles or a database. Database creation is separate from the transaction that provisions the roles. If setup stops partway, review the error and the created objects before retrying. Never drop an existing database to make the installer proceed.

| Setting | Meaning |
| --- | --- |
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

1. Set `TRACKING_ENABLED=true` and run `docker compose up -d --no-build --force-recreate web` from the repository. Update the worker too if the retention setting changed.
2. Review [the optional snippet](../nginx/track-ui.conf). It requires Nginx's HTTP substitution module. Place it inside the existing proxy location for LiteLLM UI HTML, with the original upstream headers and `proxy_pass`. Remove conflicting legacy script injection. Keep large static assets in their existing location where possible. Do not weaken CSP. If the cookie or policy does not support this integration, leave collection disabled.
3. Check `nginx -t` before reloading. Reload the browser tab and verify one script is loaded and `POST /activity/api/` succeeds. Open a second test account, navigate between two allowlisted UI pages, then switch tabs and confirm the change in the monitor. To disable, remove the snippet and set the flag back to `false`, then recreate the web service.

A tab sends a signal on entry and roughly every 15 seconds while visible. The collector samples navigation once per second. Hidden tabs stop sending heartbeats. The monitor does not track itself. Each interval contributes up to 20 seconds. Events can arrive late or get lost when a browser closes. A page becomes inactive after 45 seconds without a signal. The worker closes stale views every minute at the last signal and prunes old records hourly. The monitor distinguishes recent (within five minutes), inactive, never tracked and removed accounts. Changing the range affects metrics, while current presence, login validity, key aliases and health remain current.

## Updates and recovery

Review the change first, especially SQL and proxy settings. Run from the same Git branch you installed. Back up the full cluster according to your normal policy.

```bash
git status --short
git pull --ff-only
bash scripts/update.sh
docker compose ps
curl -fsS http://127.0.0.1:4081/health.php
```

The updater saves a private application dump, the gateway bridge schema, and the current environment in `backups/`, then tags the running web image before building. It verifies the local tag matches the running image. If a new web service fails its startup check it attempts to restore the previous image. Database changes are retained. A failed migration requires operator review. A startup check does not validate real user access or Nginx routing. Keep backups private and expire them separately. The monitor never purges gateway tables.

For a manual application rollback, select the printed backup image tag and run `MONITOR_IMAGE=litellm-activity-monitor:backup-YYYYMMDD-HHMMSS docker compose up -d --no-build --pull never`. Restore a compatible configuration if needed. For a legacy cutover, restore the old Nginx locations and original tracker, then resume the original monitor. New records are not copied back. To stop this deployment use `docker compose down` in its checkout. Its PostgreSQL database, schema and roles remain for recovery.
