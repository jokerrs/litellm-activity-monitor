# Activity Monitor for LiteLLM

[![Tests](https://github.com/jokerrs/litellm-activity-monitor/actions/workflows/test.yml/badge.svg?branch=main)](https://github.com/jokerrs/litellm-activity-monitor/actions/workflows/test.yml) [![Release](https://img.shields.io/github/v/release/jokerrs/litellm-activity-monitor)](https://github.com/jokerrs/litellm-activity-monitor/releases/latest) [![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)

A self-hosted dashboard for LiteLLM Proxy operators. See which dashboard tabs have reported activity, open an individual timeline, review gateway logins and inspect available audit and model usage records. The application runs beside an existing gateway.

**0.5.1** · PHP, Apache, PostgreSQL and plain JavaScript. Independent community project. No LiteLLM source, license keys or hosted analytics service are included. This project is not affiliated with BerriAI.

**[Live demo — synthetic data](https://jokerrs.github.io/litellm-activity-monitor/demo/)**

[![Overview of the synthetic demo showing presence, session totals and daily page views](docs/screenshots/overview.jpg)](https://jokerrs.github.io/litellm-activity-monitor/demo/)

<details>
<summary>Users and presence in dark mode</summary>

![Synthetic user directory with current login state, activity and last visited page](docs/screenshots/users.jpg)

</details>

## What you can see

| View | Source and interpretation |
| --- | --- |
| Overview | Current active count, visitors, tab sessions, durations, hourly or daily views and top pages |
| Users | Registered accounts plus retained activity from removed accounts. Select a user to open their timeline. |
| Live activity | A visible tab reported a signal within 45 seconds and the account has a valid dashboard session. |
| Sessions and pages | Per-tab history, visit times and estimated duration. Select a session for its page sequence. |
| Login history | Dashboard credential issuance, expiration, blocking and deletion where recorded. Deletion can have multiple causes. |
| Audit log | Available gateway changes by actor, with selected field names only |
| Model usage | Requests, token counts, spend, failures and mean latency by model. Individual results use exact gateway user ID matches only. |
| Monitor access and health | Recorded monitor opens, denials, exports, data source checks and last cleanup |

Date filters include today, yesterday, rolling periods and custom calendar dates in the configured timezone. The footer shows the effective interval. Search and CSV export operate on the current batch of up to 100 rows. Search filters the display only. The overview lists eight top pages.

**Page history begins when collection starts.** You can import earlier activity if it was already recorded by a compatible monitor. A prior login cannot reconstruct pages. Browser signals are estimates, can be blocked or forged, and do not prove that a person read a page. Multiple visible windows can overlap.

## Before installing

- Use a Linux host with Bash, Docker Compose v2, curl, OpenSSL and access to the gateway's existing Docker network.
- The installer expects PostgreSQL in a local container on that network, port 5432, with `POSTGRES_USER` authorized to create roles, a database, a schema and functions. The PHP service uses a separate restricted login.
- Use an HTTPS admin origin, Nginx and a compatible LiteLLM installation serving `/ui/`. The gateway must deliver its dashboard `token` cookie to the monitor path and support `/management/v1/users/me`. See [compatibility and security](docs/security.md) before enabling it.
- Check your organization's requirements for collecting and retaining user activity. Page collection starts **off**. The gateway controls its own audit, usage and session data. Some features depend on gateway configuration or licensing.

## Install alongside a gateway

Clone the release you have reviewed. The installer pulls the matching [GHCR image](https://github.com/users/jokerrs/packages/container/package/litellm-activity-monitor) for Linux AMD64 or ARM64. Set `MONITOR_MODE=source` in `.env` to build locally. Existing installations should follow the [tag upgrade procedure](docs/operations.md#updates-and-recovery).

```bash
git clone --branch v0.5.1 https://github.com/jokerrs/litellm-activity-monitor.git
cd litellm-activity-monitor
umask 077
cp .env.example .env
chmod 600 .env
```

Edit `.env` locally. Use plain values without quotes, spaces or shell expressions. Set the real HTTPS origin without a trailing slash, Docker names, gateway database name, timezone and your own **user ID** in `OWNER_IDS`. Find the ID in your existing LiteLLM user details. No master key, license, session token or gateway database password belongs in this file. Keep collection disabled for the first run.

```bash
bash scripts/install.sh
curl -fsS http://127.0.0.1:4081/health.php
```

The installer checks for naming collisions and required columns, checks the selected image version, generates a dedicated database password and starts only the monitor web and cleanup services. Its default listener is loopback port 4081. A successful health response checks both databases and the expected rejection of an anonymous identity request. The worker reports successful maintenance cycles separately. Verify the authenticated UI separately.

1. If migrating, follow [the import instructions](docs/operations.md) before collecting new visits.
2. Include [nginx/monitor.conf](nginx/monitor.conf) in your restricted HTTPS admin server. Adapt the path and port if needed. Keep the same access controls as the dashboard. Replace any existing location for that path.
3. Run `nginx -t` and reload Nginx if validation passes. Sign in to LiteLLM, then open `/activity/` on that origin. Check that an unlisted account cannot view data.
4. To enable optional page analytics, review [the collection setup](docs/operations.md#enable-page-analytics). No change to LiteLLM's image or JavaScript bundles is required.

## Access

| Local role | Allowed reports |
| --- | --- |
| Viewer | Aggregate overview only, no CSV |
| Auditor | All reports and batch exports except settings and individual key aliases |
| Owner | All reports, current key aliases and read-only settings |
| Unlisted | No reports or exports |

Roles are assigned by comma-separated user IDs in the local environment. Gateway administrators receive no automatic monitor rights. Authorized dashboard users can send their own page events when enabled. Browser code has no role in assigning permissions.

## Operate and contribute

See [upgrades, backups and recovery](docs/operations.md) and [data boundaries](docs/security.md). Report sensitive issues [privately](SECURITY.md). To run the synthetic tests, use `node tests/demo.cjs`, `node tests/tracker.cjs` (requires PHP and Node.js), `php tests/unit.php` or `bash tests/docker.sh` on a disposable Docker host. The Docker test provisions its own temporary network and PostgreSQL container. Keep real deployments, usernames, cookies, logs and database exports out of issues and pull requests.

[MIT license](LICENSE)
