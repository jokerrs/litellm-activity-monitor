# Security and compatibility

## Supported shape

The adapter targets the LiteLLM 1.115-style PostgreSQL tables and dashboard flow. Different builds and authentication modes can change these interfaces. The preview has synthetic integration coverage. Verify against your own version before a rollout.

- The UI is on the same trusted HTTPS origin as the monitor. A dashboard cookie named `token` must cover the monitor prefix and carry a JSON payload with a user ID and dashboard key. An opaque session, a cookie scoped to `/ui` only, or a different identity endpoint requires a new adapter. Do not weaken cookie protection or paste a token into JavaScript to work around incompatibility.
- PHP treats that payload as untrusted transport. It uses the embedded key as a bearer credential, checks its SHA-256 digest and account association against the gateway database, requires an unexpired, unblocked `litellm-dashboard` entry and confirms the same ID with the configured LiteLLM identity endpoint. It ignores claimed roles and email addresses. The local allowlist grants report access.
- The web process handles live dashboard credentials. Deploy only code you trust. Keep port 4081 on loopback, restrict container network membership, trust the internal gateway URL and use protected links between components. The sample uses HTTP within a private Docker network. Never send requests to a shared or untrusted gateway. Restrict the admin host with your existing VPN, SSO or network policy.
- The API accepts only same-origin JSON POST requests with an explicit custom header. The public HTML shell contains no account or report data. Prevent shared response caching. Keep cookies, request bodies, authorization headers and full URLs out of infrastructure logs.
- Use stable IDs in the allowlists. A reused ID inherits its old permissions and can combine histories. Remove access promptly and recreate the web service after configuration changes.

## Database boundary

One deployment per cluster. Installation creates `lam_app` (login), `lam_bridge` (no login), `lam_activity` (database) and `lam_api` (schema in the LiteLLM database). The installer requires an administrator that can set the bridge role. No grants on gateway tables go directly to the application role. The bridge has selected column grants and owns read-only security-definer functions with a fixed search path. The application can read those projections, validate session digest/ID pairs, and manage monitor records. Review existing grants to PUBLIC in the cluster. This design assumes the gateway does not make its tables generally readable.

Gateway timestamps are assumed to be UTC values stored without a timezone. Optional sources include deleted dashboard keys, audit events and spend logs. A missing table and an empty result have different meanings. Check column compatibility before upgrades. Audit summaries compare only selected JSON field names. Model use is read from the gateway spend table. Shared keys, absent owner IDs and unmapped records can cause profile totals to differ from gateway totals.

## Data handling

Inform users of scope, purpose, access and retention before enabling tracking. Monitor records contain user IDs, account email or alias, role, random tab identifiers, allowlisted routes, timestamps and durations. The tracker never reads cookies or browser storage, page content, prompts, form values or query parameters. The server receives a session cookie for authentication. Browser code uses same-origin requests and has no external dependencies.

Use non-sensitive key aliases, model names and user identifiers. Treat exports and backups as confidential. Monitor access events are operational and do not provide tamper-proof evidence. Server-side access controls and a gateway audit trail remain important. Revoke any session or credential disclosed in a support conversation and verify that it no longer works. Do not include secrets in GitHub reports.
