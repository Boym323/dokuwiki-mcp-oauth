# DokuWiki MCP OAuth

<img src="logo.svg" alt="MCP OAuth logo" width="96" height="96">

[Čeština](README.md) | **English**

**Code version: v0.8.1. See GitHub Releases for publication status and verified installation packages.**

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

[Documentation index](docs/README.md) · [Contributing](CONTRIBUTING.md) · [Support](SUPPORT.md) · [Security](SECURITY.md) · [Code of conduct](CODE_OF_CONDUCT.md)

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

## Attachments

- Non-mutating move preflight and categorized reference-scan blockers in server logs; hidden-reference protections retained.
- Attachment inventory by namespace and extension, bounded SHA-256 duplicate audit and visible reference counts; empty references do not establish safe deletion.
- Native destination preflight and optional strict batch preflight; copy and explicit non-atomic same-extension move/rename, no overwrite, up to 32 MiB subject to format (excluding 3MF), retaining original-ID history on deletion.
- Upload one or a batch of 1–3 real attachments to destinations allowed by ACL and configured attachment policy; batch uploads never overwrite and are not atomic. After partial failure, re-read destinations before retrying.
- Append 1–10 links to existing readable attachments after reading the current page revision and MD5. Linking does not alter media ACL; filenames may become visible to page readers.
- Export a readable attachment into ChatGPT via the picker after explicit consent and SHA-256 verification, max 4 MiB with native guard and sufficient memory in both PHP workers, otherwise 1 MiB. File library availability depends on the client; larger files use native ACL-aware download links.
- Import PDF, ZIP and selected images up to 12 MiB only with a finite PHP memory_limit and at least 192 MiB remaining in both PHP processes; otherwise 8 MiB. Other formats remain at 8 MiB, model Base64 at 64 KiB. This is the legacy buffered path, not a host RAM guarantee. After rollback to v0.5.0, attachments above 8 MiB may require native media management.
- Admin overview groups saved exact destinations by namespace without broadening permissions.

## Architecture and security

- The separate mcpoauth plugin uses the original MCP and league/oauth2-server 9.5.0.
- One registered OAuth client and one selected non-admin account. Exact callback URL, no wildcards or public dynamic registration.
- RFC 8414 and RFC 9728 metadata, PKCE S256, one-time authorization codes, time-limited tokens and refresh token rotation with replay detection.
- Consent through an existing DokuWiki session, CSRF protection and core_whoAmI identity verification. The native token is never shared with the OAuth client; DokuWiki ACLs apply.
- Keys and token state in a non-public external or protected data directory, outside the repository. HTTPS, Host and Origin checks. Operators must configure request limits and restrict sensitive logging at the reverse proxy.
- Scopes `wiki:read` (pages, required base), `wiki:write` (page writes), `wiki:media:read` (attachments), and `wiki:media:write` (allowed attachment mutations); read-only by default. From v0.4.7 media reading requires explicit consent, including after upgrade. `core_getAccessStatus` reports current token grants and media readiness. Discovery describes configured capabilities; a call missing a required scope returns an OAuth challenge without performing the operation. Writes to explicitly allowed page IDs or the entire wiki (`*`) subject to ACL, with revision and hash checks. Blank writes, administrative tools and moving are blocked. Explicit deletion is available only through `core_deletePage`, an independent administrator-configured deletion policy (exact IDs or explicit wiki-wide mode) and separate `wiki:delete` scope. Write audit logs exclude content and secrets.
- The wizard supports secret rotation, revocation of current tokens and local diagnostics.

## Verification and deployment gates

The v0.2.8 baseline passed [CI run 274](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/46684316294), including 160 PASS messages, real Chromium, storage migration, token refresh and rollback. On 1 December 2026, live ChatGPT connectivity on Synology running DokuWiki Mort and PHP 8.4 was verified, including create, read, append, update, three historical revisions and rejection of incorrect hashes, stale revisions and blank writes. This historical test does not establish operation of every later version. See GitHub Actions and the changelog for current evidence.

Validate ACL, HTTPS, storage protection and PHP-FPM capacity for each deployment. An independent security audit has not been completed; token refresh, forbidden ACL and migration were tested separately in CI rather than on production hosting. Start with an isolated wiki copy.

## References

- [Original MCP plugin](https://github.com/cosmocode/dokuwiki-plugin-mcp)
- [OAuth library](https://oauth2.thephpleague.com/)
- [ChatGPT authentication](https://developers.openai.com/plugins/build/auth)
- [MCP authorization specification](https://modelcontextprotocol.io/specification/2025-11-25/basic/authorization)
- [Reference fork (not safe to deploy unmodified)](https://github.com/NFAcz/dokuwiki-plugin-mcp)

Wiki-wide write mode: enable restricted writes and enter `*` alone in the page allowlist. MCP account ACLs still apply. `*` in the write list alone never enables deletion; separately configure exact deletion IDs or `*` alone in the deletion list. New OAuth consent and explicit confirmation of each page are required. History remains. The change revokes existing OAuth tokens.

### Optional ACL-only attachment destinations (from v0.5.2)

Enable **Allow attachment writes according to DokuWiki ACL (no ID list required)** in the administrator form, confirm token revocation, then reauthorize. Disabled by default; exact IDs remain the fallback when unchecked. Native per-operation ACL, guard, supported canonical IDs and formats, hashes, revisions and reference checks remain mandatory. Before downgrading to 0.5.1 turn this mode off and configure exact IDs or disable imports. Check `media_write_acl_all` in access status.

### Technical attachments (from v0.5.3)

Expanded validated catalog and MIME diagnostics; see [example local MIME configuration](docs/mime.technical.conf). Merge only needed mappings into DokuWiki's conf/mime.local.conf; all new types require forced download. Store sensitive configuration and backups in protected namespaces only. Text UTF-8 checks, structured JSON/XML checks, bounded Office/3MF ZIP metadata checks and binary signatures do not constitute malware scanning or restore verification. RouterOS backup headers are based on the community format documentation at https://github.com/BigNerd95/RouterOS-Backup-Tools#header-structure; encrypted content is never decrypted. Before rollback to 0.5.2 remove new IDs from the exact list, not the files. New formats have a legacy 8 MiB limit unless reviewed for disk streaming.

### Local MIME management (v0.5.4)

Administration can preview and explicitly apply individual or all missing catalog mappings. The standard local MIME file is changed atomically after creating a private JSON backup in protected state storage (original existence, permissions/ownership, Base64 bytes and SHA-256, replacement digest). Unrelated mappings remain; replaced active lines are commented. A failed readback attempts restoration if no concurrent change is detected. Custom/protected cascades, unsafe files and unsupported ownership changes require manual editing. This is a global DokuWiki MIME change, not an ACL or token change. Do not concurrently edit MIME outside this plugin. Verify with a new MCP request. No MIME changes on upgrade alone.

### Administration and Synology DSM (v0.5.6)

Dashboard cards, section navigation, format groups and filter. MIME management previews selected missing formats and applies them with a private backup if the safety checks pass (since v0.5.4). v0.5.6 explains the specific blocked file, mode and UID/GID and provides a manual preview. On DSM with inherited ACLs it does not change ownership, permissions or bypass automatic-write checks. See [attachment management](docs/MEDIA.md). Automatic replacement preserving extended DSM ACLs is not verified. OAuth permissions were unchanged by that administration revision.

From v0.5.6 manual preview also works with PHP-reported 0777 on DSM; compare both SHA-256 hashes before manual editing. Automatic mutation still rejects group/world-write modes. Groups start collapsed with a missing-only filter.

### Opt-in disk transfer since v0.6.0

Off after upgrade. In Settings → Import files from ChatGPT select 32/64/128/256/512 MiB for binary STL, PDF, ZIP, archives, database files, PCAP and RouterOS backup. Per-phase timeout 25–180 s. Private staging with SHA-256, free-space and concurrency checks, without whole-file Base64 between PHP processes. From v0.6.1, opt-in disk streaming also supports 3MF with bounded ZIP/XML validation and no extraction to disk. Other formats, large ASCII STL, inline content and picker export retain legacy limits. Client or DSM capacity is not guaranteed. Test the host before enabling or raising the limit; [details and rollback](docs/MEDIA.md).

### Media guard since v0.6.3

Expensive streamed 3MF upload/replace validation runs outside the exclusive guard; native save preserves ACL, revision, MIME and SHA-256. Shared acquisition waits approximately 750 ms, exclusive conversion 1500 ms. Longer contention may still return HTTP 503; re-read state after ambiguous writes rather than blindly retrying. See [troubleshooting](docs/TROUBLESHOOTING.md).

[Monitoring and diagnostics](docs/MONITORING.en.md)

[Release readiness v1.0.0](docs/RELEASE_READINESS.en.md) · [Security policy](SECURITY.md)
