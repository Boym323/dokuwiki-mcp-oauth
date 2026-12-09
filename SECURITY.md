# Security policy

**Verze zdroje / Source version: v1.0.1.** Dostupnost vydání / Published availability: [GitHub Releases](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/latest). Historické odkazy níže jsou referenční / Historical links below are reference baselines.


DokuWiki MCP OAuth brokers access to private wiki content and potentially destructive operations. Start with a dedicated non-administrator account, read-only scopes and a disposable test wiki. Keep the upstream MCP endpoint and protected state under the existing native access policy; never expose keys, OAuth databases or backup archives through HTTP. Do not treat metadata-only monitoring as a complete or tamper-evident audit.

## Supported versions and reporting

Use the latest verified stable release from GitHub Releases. Older versions do not have a guaranteed security backport policy. The project is not yet independently audited. For threat boundaries and residual risks see the [threat model](docs/THREAT_MODEL.en.md) and release gates.

## Reporting vulnerabilities

Do not publish tokens, client secrets, private pages, signed file URLs, production logs, exploitable reproduction details or private backups in public issues. If GitHub private vulnerability reporting is enabled, use the repository Security tab; otherwise arrange a private channel with the maintainer before sharing sensitive details. For non-sensitive bugs, use the issue tracker. Include affected versions, a sanitized reproduction on a disposable wiki, impact, and relevant environment details.

## Release assurance

The historical [stable baseline is v1.0.0](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v1.0.0), published on 2026-12-07. Publication and passing automated CI do not establish full production readiness. Independent review of the exact released commit and installer, remediation of high/critical findings and documented acceptance of residual risks remain required for full assurance. See [acceptance status](docs/RELEASE_READINESS.en.md). No guarantee of support for untested versions or hosting environments is implied.

## Česky

Citlivé bezpečnostní chyby hlaste soukromě správci projektu; veřejně nesdílejte tajné údaje ani zneužitelné detaily. Začněte na izolované wiki pouze pro čtení. CI a interní kontrola nenahrazují nezávislý audit. Stabilní 1.0.0 byla vydána; úplná akceptace dosud neuzavřena. Stav akceptace: [připravenost v1.0.0](docs/RELEASE_READINESS.cs.md).
