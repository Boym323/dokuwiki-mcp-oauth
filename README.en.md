# DokuWiki MCP OAuth

[Čeština](README.md) | **English**

**Status: v0.2.8 preview — not yet approved for production.**

[Releases](https://github.com/Boym323/dokuwiki-mcp-oauth/releases) · [CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions) · [Changelog](docs/CHANGELOG.en.md)

The extension connects ChatGPT directly to DokuWiki over HTTPS and OAuth with PKCE, without a tunnel or an additional server or container. Target environment: DokuWiki Mort and PHP 8.4. The original MCP plugin and normal wiki authentication are preserved.

![MCP OAuth logo](logo.svg)

## Quick setup

1. Install the v0.2.8 release ZIP containing Composer dependencies, not the automatically generated source archive.
2. Open Administration → MCP OAuth.
3. Enter the public HTTPS wiki URL, exact callback URL from ChatGPT, existing non-admin MCP account and portable @data/mcpoauth storage (or a private external directory).
4. The wizard generates the OAuth client, RSA and encryption keys and retrieves or creates the native token. Save the client secret securely when it is displayed once.
5. Connect ChatGPT with read-only access first.

SSH is unnecessary if PHP can create the private directory and write the configuration pointer. Portable @data/mcpoauth requires HTTP denial of the entire data directory before key generation. Existing configuration is not overwritten. Reverse proxy configuration may still be necessary.

## Documentation

The administration interface follows the wiki's Czech or English language; other languages fall back to English. [Catalog submission draft](docs/CATALOG.md) is prepared, not submitted.

| Guide | Contents |
|---|---|
| [Setup wizard without SSH](docs/SETUP.md) | Recommended v0.2.8 procedure |
| [Installation on Synology](docs/INSTALL.md) | Prerequisites, alternative manual setup, reverse proxy, checks and shutdown |
| [Connect ChatGPT](docs/CHATGPT.md) | OAuth form, authorization, read and write tests |
| [Portable storage and migration](docs/MIGRATION.md) | Relocate to a new host while retaining the domain |
| [In-wiki updates](docs/UPDATES.md) | Verified GitHub updates and code recovery |
| [Troubleshooting and operations](docs/TROUBLESHOOTING.md) | Errors, maintenance and issue reporting |

## Architecture and security

- The separate mcpoauth plugin uses the original MCP and league/oauth2-server 9.5.0.
- One registered OAuth client and one selected non-admin account. Exact callback URL, no wildcards or public dynamic registration.
- RFC 8414 and RFC 9728 metadata, PKCE S256, one-time authorization codes, time-limited tokens and refresh token rotation with replay detection.
- Consent through an existing DokuWiki session, CSRF protection and core_whoAmI identity verification. The native token is never shared with the OAuth client; DokuWiki ACLs apply.
- Keys and token state in a non-public external or protected data directory, outside the repository. HTTPS, Host and Origin checks. Operators must configure request limits and restrict sensitive logging at the reverse proxy.
- Scopes wiki:read and wiki:write; read-only by default. Writes only to explicitly allowed page IDs, with revision and hash checks. Blank writes, administrative tools, moving and deletion are blocked. Write audit logs exclude content and secrets.
- The wizard supports secret rotation, revocation of current tokens and local diagnostics.

## Verification and deployment gates

Previous automated tests in [CI run 42](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/46652264534) passed on isolated DokuWiki Mort and PHP 8.4, including the original OAuth/MCP flow and admin wizard. The new build also tests portable storage and wiki relocation. The build generates an installation ZIP with dependencies, a lock file and SHA-256.

Actual ChatGPT connectivity and Synology deployment have not yet been verified. Before production use, perform independent security review and test discovery, consent, refresh and MCP calls on an isolated wiki; verify ACLs, denied writes and revision history. A successful tools/list alone is insufficient.

## References

- [Original MCP plugin](https://github.com/cosmocode/dokuwiki-plugin-mcp)
- [OAuth library](https://oauth2.thephpleague.com/)
- [ChatGPT authentication](https://developers.openai.com/plugins/build/auth)
- [MCP authorization specification](https://modelcontextprotocol.io/specification/2025-11-25/basic/authorization)
- [Reference fork (not safe to deploy unmodified)](https://github.com/NFAcz/dokuwiki-plugin-mcp)

Wiki-wide write mode: enable restricted writes and enter `*` alone in the page allowlist. MCP account ACLs and deletion protection still apply. The change revokes existing OAuth tokens.
