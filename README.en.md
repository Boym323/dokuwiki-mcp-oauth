# DokuWiki MCP OAuth

**Verze zdroje / Source version: v1.0.1.** Dostupnost vydání / Published availability: [GitHub Releases](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/latest). Historické odkazy níže jsou referenční / Historical links below are reference baselines.


<img src="logo.svg" alt="MCP OAuth logo" width="96" height="96">

[Čeština](README.md) | **English**

**Historical verified baseline: [v1.0.0](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v1.0.0) (2026-12-07).** Independent expert review and part of operational acceptance remain open.

[Releases](https://github.com/Boym323/dokuwiki-mcp-oauth/releases) · [CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions) · [Changelog](docs/CHANGELOG.en.md)

The extension connects ChatGPT directly to DokuWiki over HTTPS and OAuth with PKCE, without a tunnel or an additional server or container. Target environment: DokuWiki Mort and PHP 8.4. The original MCP plugin and normal wiki authentication are preserved.

## Quick setup

1. Install the latest verified stable release ZIP containing Composer dependencies, not the automatically generated source archive.
2. Open Administration → MCP OAuth.
3. Enter the public HTTPS wiki URL, exact callback URL from ChatGPT, existing non-admin MCP account and portable @data/mcpoauth storage (or a private external directory).
4. The wizard generates the OAuth client, RSA and encryption keys and retrieves or creates the native token. Save the client secret securely when it is displayed once.
5. Connect ChatGPT with read-only access first.

SSH is unnecessary if PHP can create the private directory and write the configuration pointer. Portable @data/mcpoauth requires HTTP denial of the entire data directory before key generation. Existing configuration is not overwritten. Reverse proxy configuration may still be necessary.

## Documentation

[Documentation index](docs/README.md) · [Contributing](https://github.com/Boym323/dokuwiki-mcp-oauth/blob/main/CONTRIBUTING.md) · [Support](https://github.com/Boym323/dokuwiki-mcp-oauth/blob/main/SUPPORT.md) · [Security](https://github.com/Boym323/dokuwiki-mcp-oauth/blob/main/SECURITY.md) · [Code of conduct](https://github.com/Boym323/dokuwiki-mcp-oauth/blob/main/CODE_OF_CONDUCT.md)

The administration interface follows the wiki's Czech or English language; other languages fall back to English. [Catalog submission draft](docs/CATALOG.md) is prepared, not submitted.

| Guide | Contents |
|---|---|
| [Setup wizard without SSH](docs/SETUP.md) | Current setup and administration |
| [Installation on Synology](docs/INSTALL.md) | Prerequisites, alternative manual setup, reverse proxy, checks and shutdown |
| [Connect ChatGPT](docs/CHATGPT.md) | OAuth form, authorization, read and write tests |
| [Portable storage and migration](docs/MIGRATION.md) | Relocate to a new host while retaining the domain |
| [In-wiki updates](docs/UPDATES.md) | Verified GitHub updates and code recovery |
| [Attachment management](docs/MEDIA.md) | 53 formats, MIME, ACL, limits, import/export and DSM |
| [Troubleshooting and operations](docs/TROUBLESHOOTING.md) | Errors, maintenance and issue reporting |
| [v1.0.0 acceptance status](docs/RELEASE_READINESS.en.md) | Acceptance evidence, matrix and residual risks |

## Features and security

- HTTPS and OAuth PKCE S256, one registered client and non-admin MCP identity; native ACL remains authoritative.
- Read pages/history/search; optional revision/hash-checked writes and explicit page deletion with separate grant.
- Media history, inventory, digest, preflight, copy and explicit non-atomic move without overwrite; ACL, formats and preconditions always apply.
- 53 native and 17 streamed formats; 32–512 MiB opt-in disk streaming is a configuration ceiling, not a client capacity guarantee. Buffered import typically 8 MiB (selected formats up to 12 MiB with enough memory), model Base64 64 KiB, picker 1–4 MiB depending on workers. See [media](docs/MEDIA.md).
- Private keys, SQLite and staging; protected data paths, metadata-only monitoring with 30-day default retention, verified updates and code rollback.

[Architecture](docs/ARCHITECTURE.en.md) · [43 tools and scopes](docs/API.en.md) · [Threat model](docs/THREAT_MODEL.en.md) · [Monitoring](docs/MONITORING.en.md)

## Verification and upgrades

Published **v1.0.0** corresponds to commit `db09e634ea2d13685765e2193cce1e02f54941d0`. [PHP CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47502953037) and [E2E CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47502953072) passed all seven jobs, including installer and 528-file manifest verification. PHP 8.4/8.5 and Nginx/FPM were exercised in isolated CI, Apache in a targeted probe. Basic live v1.0.0 checks were recorded following maintainer deployment; this is not full hosting or client-transfer acceptance or an independent audit. See [compatibility](docs/COMPATIBILITY.en.md) and [acceptance status](docs/RELEASE_READINESS.en.md).

When upgrading v0.8.0 to v0.8.2, use the mandatory v0.8.1 bridge. Verify ZIP/SHA-256, back up, drain traffic, restart all PHP workers and validate your deployment. [Update procedure](docs/UPDATES.md).

## Development and history

[Repository rules](https://github.com/Boym323/dokuwiki-mcp-oauth/blob/main/AGENTS.md) · [Testing](docs/TESTING.en.md) · [Releasing](docs/RELEASING.en.md) · [Roadmap](docs/ROADMAP.en.md) · [Changelog](docs/CHANGELOG.en.md). Historical details remain in the changelog, guides and [previous README revision](https://github.com/Boym323/dokuwiki-mcp-oauth/blob/b77bee1c0a425bd22c7c7aa8c7adf9734a52fc76/README.en.md).

Original [MCP plugin](https://github.com/cosmocode/dokuwiki-plugin-mcp), [OAuth library](https://oauth2.thephpleague.com/), [MCP authorization specification](https://modelcontextprotocol.io/specification/2025-11-25/basic/authorization). Project code for which the maintainer holds distribution rights is designated [GNU GPL version 2](docs/LICENSE.txt) (`GPL-2.0-only`) for this project. Bundled libraries retain their own notices in `vendor/`; see the [third-party inventory](docs/THIRD_PARTY.json). The original MCP plugin and DokuWiki are installed separately under their own licences. This does not grant third-party rights. The release is public; full distribution-rights confirmation and catalogue registration remain open; see [release gates](docs/RELEASE_READINESS.en.md) for provenance and exact installation ZIP verification.
