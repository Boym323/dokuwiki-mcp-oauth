# Compatibility

[Čeština](COMPATIBILITY.cs.md) | **English** · [Index](README.md)

Evidence as of 2026-12-04, not a guarantee of every combination. Stable v0.8.2; unreleased main after PR #58 `067d77848c4e5851be74d814ea60d24fc2adfa8d`. Published RC1 is an older revision.

| Environment | Evidence | Limitation |
|---|---|---|
| DokuWiki Mort 2026-07-14c, PHP 8.4 and 8.5 CLI, Ubuntu CI | E2E and library matrix PASS | synthetic data and local HTTPS |
| Ubuntu CI, Mort c, Nginx/PHP-FPM 8.4 | two configurations including OPcache PASS | isolated CI, not production hosting |
| Debian 13 + Nginx/PHP-FPM 8.4 | internal native HTTPS E2E and isolated restore PASS | network format matrix 52/53; RAR SKIP; actual client unverified |
| Synology Web Station, PHP 8.4, Mort c | basic acceptance of published v0.8.2 | candidate, load, restore, installed hashes and transfers open |
| Apache/PHP-FPM | targeted TLS/UID probe PASS | full Apache E2E unverified |
| Other DokuWiki releases, PHP below 8.4 | not covered | exact-version media guard; PHP below 8.4 fails Composer requirement |

Exact baseline: [PHP CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47394028827) and [E2E CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47394028874) PASS, including artifact roundtrip. Final candidate requires fresh CI; actual client transfers, independent audit and licence remain open.

Expanded CI pins upstream MCP at `c44faefa170c63435ccd19c3a25e84e2e2a24c53`. The observed Mort c archive SHA-256 is not independent origin verification. Reassess ACL and media guard after changing DokuWiki or upstream; never automatically allow an unknown combination.

Evidence: [v0.8.2](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v0.8.2), [publication CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47191430494), [PR #51](https://github.com/Boym323/dokuwiki-mcp-oauth/pull/51), [main E2E](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47195765568). Actual OAuth, fileParams and picker support depends on client/account, not PHP alone. See [installation](INSTALL.md) and [release readiness](RELEASE_READINESS.en.md).
