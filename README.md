# Activity Monitor for LiteLLM

Independent, self-hosted dashboard for LiteLLM Proxy operators. Inspect dashboard sessions, explore opt-in UI page activity and review available gateway audit and usage data. No hosted analytics service.

**Development preview.** This branch is under construction. It is not a production release.

## Design

- PHP and PostgreSQL, with a separate activity database and restricted access to gateway data.
- Explicit owner, auditor and viewer roles. No access by default.
- Opt-in page measurements with a route allowlist. No page contents, prompts or full URLs.
- Per-deployment configuration outside Git. Keep credentials, database dumps and real activity data off GitHub.

This is a community project, not affiliated with or endorsed by BerriAI. It does not include LiteLLM code or provide an Enterprise license.

## License

MIT. See [LICENSE](LICENSE).
