# Contributing / Přispívání

Thank you for helping improve DokuWiki MCP OAuth. Read the [documentation index](docs/README.md), [security policy](SECURITY.md) and [release readiness](docs/RELEASE_READINESS.en.md). Czech and English contributions are welcome. Work on disposable fixtures, never a production wiki.

## Development

Follow the mandatory [repository instructions](AGENTS.md), [test methodology](docs/TESTING.en.md) and [release procedure](docs/RELEASING.en.md).

- Use PHP 8.4 with Composer 2 and the extensions listed in composer.json. PHP 8.5 has unit/library and full isolated CLI-server E2E coverage in PR #51; this does not assert production PHP-FPM compatibility.
- Install dependencies with `composer install --no-interaction --no-dev --prefer-dist`. Do not commit vendor, private configuration, credentials or fixture state.
- Run `composer audit --no-dev`, `python3 tests/check_licenses.py`, `php tests/tool_policy.php`, `php tests/api_contract.php`, `php tests/monitoring.php`, `php tests/monitoring_load.php`, `php tests/oauth_flow.php` and `python3 tests/check_docs.py`. The authoritative full test procedure is in the CI workflows; the end-to-end harness needs a disposable Linux environment, local HTTPS fixture and pinned migration assets. Do not execute its host-network setup on production.
- Create a focused feature branch and PR. Include reproduction, tests, compatibility and security effects, rollback considerations, and both changelogs for functional changes. Do not change VERSION or release assets without an approved release decision.
- Preserve native ACL, scopes, revision/hash preconditions, explicit confirmation, HTTPS and storage protection; do not broaden access to work around failing tests.
- Dependencies and automated dependency PRs require review, exact-version testing and release-gate checks. No automatic merge or production deployment is authorized by CI.

## Review and licence

Use [Issues](https://github.com/Boym323/dokuwiki-mcp-oauth/issues) for sanitized non-sensitive reports and [SECURITY.md](SECURITY.md) for vulnerabilities. Do not submit confidential or third-party code without rights. The maintainer approved [GPL-2.0-only](LICENSE) for project-owned code; existing third-party terms and notices remain in effect. Submit only material you are entitled to contribute under the project licence, disclose any incorporated third-party source and applicable terms, and retain original notices. Review provenance and distribution rights before accepting external code or releasing. This guide does not establish copyright ownership or retrospectively grant rights to earlier releases.

## Česky

Pracujte v izolovaném prostředí, na samostatné větvi. Doplňte testy a oba changelogy, zachovejte ACL i OAuth a neukládejte tajné údaje do repozitáře. Vydání schvaluje správce projektu; bez jeho rozhodnutí neměňte licenci ani číslo verze. Úplný postup ověření určuje CI.
