# Changelog

## 0.5.0 — first public release

- Self-hosted PHP/Apache dashboard with PostgreSQL storage and Docker Compose installation.
- Dashboard session validation and independent owner, auditor and viewer access policies.
- Optional visible-tab tracking, SPA navigation, heartbeat and authentication recovery.
- User timelines, login history, audit and usage reports, date filters and batch CSV exports.
- Legacy activity import, retention cleanup, backups and upgrade scripts.
- Synthetic tracker, role policy, HTTP permission and database integration tests.

### Limitations

- Page analytics are estimates of visible-tab activity, not proof of human engagement. Collection is disabled by default.
- Compatibility has been exercised with LiteLLM v1.115.0; other versions require validation.
- CSV exports are limited to the current batch of up to 100 rows.
- Upgrade success has been exercised; automatic rollback after a failed upgrade has not been validated in production.
- Role integration tests use synthetic gateway identities. Production verification of non-owner roles remains deployment-specific.

Review the security and operations documentation before enabling collection.
