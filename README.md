# DokuWiki MCP OAuth

**Status: v0.2.0 preview; not yet approved for production.**

[Releases](https://github.com/Boym323/dokuwiki-mcp-oauth/releases) · [CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions)

## Quick setup / Rychlé nastavení

Install the release ZIP, open **Administration → MCP OAuth**, enter the public wiki URL, exact ChatGPT callback, existing non-admin MCP user and an empty private directory outside the web root. The wizard generates the OAuth client, RSA keys and encryption key and reuses or creates the native token. Copy the new client secret once. No shell is required if the web process can create/write the private directory and config pointer. See [the v0.2.0 Czech wizard guide](docs/PRUVODCE.cs.md). Existing installations are not overwritten.

## Documentation / Dokumentace

| Guide | Language |
|---|---|
| [Installation and configuration](docs/INSTALL.md) | English |
| [Instalace na Synology a nastavení reverse proxy](docs/INSTALACE.cs.md) | Čeština |
| [Připojení ChatGPT a testování](docs/CHATGPT.cs.md) | Čeština |
| [Diagnostika, provoz a bezpečné odstavení](docs/DIAGNOSTIKA.cs.md) | Čeština |

Pro instalaci použijte ZIP z GitHub Releases obsahující závislosti Composeru, nikoliv automatický archiv zdrojového kódu. Začněte v režimu pouze pro čtení na testovací instanci.

The companion endpoints and OAuth flow are implemented in `main` (merged PR #1). See [installation and ChatGPT configuration](docs/INSTALL.md). CI builds an installable ZIP only after lint, dependency audit, policy tests and the OAuth library integration tests pass. An isolated DokuWiki Mort integration test passed in CI; actual Synology/FPM deployment and ChatGPT end-to-end testing remain required.

Goal: connect ChatGPT directly to a DokuWiki MCP endpoint over HTTPS, using OAuth authorization code with PKCE, without a tunnel or a separate service/container. Target: DokuWiki Mort, PHP 8.4. Keep the existing upstream MCP plugin and wiki authentication functional. Prefer a companion extension over modifying upstream files, subject to integration testing.

## Design

- Use a maintained PHP OAuth server library (`league/oauth2-server` 9.5.0), not a custom cryptographic implementation. Pin and audit dependencies.
- Register one OAuth client manually with the exact callback URI shown by the ChatGPT configuration. No wildcard redirects, automatic public registration or anonymous access in the initial release.
- Publish RFC 8414 authorization server and RFC 9728 protected resource metadata. Advertise the latter in the 401 Bearer challenge. Require PKCE S256 and validate client, callback, resource, audience, issuer, expiration, scopes and revocation as appropriate to the token format. Use atomically consumed one-time authorization codes and rotated refresh tokens with reuse detection.
- Authenticate and obtain consent through an existing DokuWiki login session, enforce CSRF protection and verify remote API entitlement. The companion is intentionally single-user: authorization is restricted to the configured existing wiki login and each upstream operation uses the separately stored native token of that same non-admin account, checked against `core_whoAmI`. Preserve user ACL for every wiki operation. Never hand a pre-existing wiki API token to the OAuth client. Confirm that DokuWiki user context and ACL enforcement remain intact before enabling writes.
- Keep signing keys, OAuth client secrets and token state outside the web root and repository. No tokens, wiki content, passwords or authorization headers in logs. Rate limit auth and token endpoints. Use HTTPS and fixed configured public URLs; do not trust arbitrary forwarded host headers.
- Enforce an explicit server-side MCP tool allowlist and scopes `wiki:read` and `wiki:write`. Read-only by default. Reject direct JSON-RPC method fallbacks and batches; deny administrative methods, media writes, rename/move and deletion. Reject empty/whitespace-only page replacements. Recheck ACL and concurrent changes before writing; retain DokuWiki revisions. Filter advertised tools by scope and expose OAuth security schemes. Audit write metadata without content or secrets.

## Release gates

1. Unit and integration tests on PHP 8.4, including wrong/missing PKCE, unregistered redirect, authorization-code replay, concurrent exchanges, expired/revoked/wrong-audience token, scope escalation, raw RPC bypass and blank page writes.
2. Test against a non-production DokuWiki instance with a non-admin user: login, search, get page, create and update test page, verify revision and reject unauthorized page access, deletion and admin actions.
3. Confirm end-to-end discovery, consent, token refresh and tool calls in ChatGPT using a manually registered client. Do not assume compatibility from a successful tools/list response.
4. Provide a Synology deployment and rollback guide, locked dependencies, CI and secret-handling instructions. No production deployment until reviewed and verified.

## References

- Upstream: https://github.com/cosmocode/dokuwiki-plugin-mcp
- OAuth library: https://oauth2.thephpleague.com/
- ChatGPT authentication: https://developers.openai.com/plugins/build/auth
- MCP authorization: https://modelcontextprotocol.io/specification/2025-11-25/basic/authorization
- Reference only (not safe to deploy as-is): https://github.com/NFAcz/dokuwiki-plugin-mcp
