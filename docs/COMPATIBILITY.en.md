# Compatibility

[Čeština](COMPATIBILITY.cs.md) | **English** · [Index](README.md)

Evidence as of 2026-12-03, not a guarantee of every combination. Published v0.8.2; expanded acceptance on unreleased main after PR #51.

| Environment | Evidence | Limitation |
|---|---|---|
| DokuWiki Mort 2026-07-14c, PHP 8.4.28 CLI, Ubuntu CI | E2E PASS in PR #51 | local HTTPS, synthetic data |
| Same DokuWiki, PHP 8.5.13 CLI, Ubuntu CI | E2E PASS in PR #51 | not production FPM |
| Synology Web Station, PHP 8.4, Mort c | basic non-destructive acceptance of published v0.8.2 | load, restore, installed hashes, transfers open |
| Ubuntu CI, Mort c, Nginx/PHP-FPM 8.4.28 | E2E PASS on original [PR #52 head](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47200693082), fresh CI required after integration | local TLS proxy, shared UID, synthetic data |
| Debian/LXC + Nginx/PHP-FPM | proposed | unverified |
| Apache/PHP-FPM | proposed | unverified |
| Other DokuWiki releases, PHP below 8.4 | not covered | exact-version media guard; PHP below 8.4 fails Composer requirement |

Expanded CI pins upstream MCP at `c44faefa170c63435ccd19c3a25e84e2e2a24c53`. The observed Mort c archive SHA-256 is not independent origin verification. Reassess ACL and media guard after changing DokuWiki or upstream; never automatically allow an unknown combination.

Evidence: [v0.8.2](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v0.8.2), [publication CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47191430494), [PR #51](https://github.com/Boym323/dokuwiki-mcp-oauth/pull/51), [main E2E](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47195765568). Actual OAuth, fileParams and picker support depends on client/account, not PHP alone. See [installation](INSTALL.md) and [release readiness](RELEASE_READINESS.en.md).
