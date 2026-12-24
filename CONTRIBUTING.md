# Contributing

Thank you for helping improve Activity Monitor for LiteLLM.

## Getting started

Search existing issues before opening a new one. For larger changes, discuss the design first. Fork the repository, create a branch from main, and keep changes focused.

## Development and tests

Use PHP, PostgreSQL, vanilla JavaScript and Docker Compose. Follow the existing coding style. Use a disposable test environment, never a production gateway.

Run the following from the repository root:

```bash
for file in scripts/*.sh tests/*.sh; do bash -n "$file"; done
node --check public/assets/app.js
node tests/tracker.cjs
php tests/unit.php
bash tests/docker.sh
```

The Docker suite provisions isolated synthetic gateway data. Add regression tests for behavior changes, including authorization, session handling and migrations where applicable.

## Pull requests

Describe the problem, solution, tests performed and compatibility implications. Update documentation for configuration or behavior changes. Explain migration and rollback considerations when changing the database.

Never include real credentials, session cookies, user identities, prompts, production logs or database exports. Use synthetic fixtures and screenshots.

Report security vulnerabilities according to SECURITY.md rather than in public issues. Follow CODE_OF_CONDUCT.md. Contributions are submitted under the project's MIT license.
