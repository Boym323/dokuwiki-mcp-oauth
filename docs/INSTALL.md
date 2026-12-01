# Installation on Synology (staging candidate only)

Do not install this on a public production wiki until the real DokuWiki integration test and security review pass. The original `mcp` plugin must remain installed and working; this companion has base name `mcpoauth`.

## Prerequisites

- DokuWiki Mort, PHP 8.4 FPM with curl, pdo_sqlite, openssl, mbstring and JSON; a PHP-FPM pool with at least two available workers (the companion calls the upstream endpoint over HTTPS).
- Existing non-admin account `mcp_agent`, group `mcp`, Remote API allowed for that group, verified native API token. Never put credentials into GitHub, ChatGPT messages or shell history.
- Preserve the public HTTP Host at the reverse proxy. Browser RPC requests from foreign origins are rejected; server-to-server requests without Origin are allowed. Configure proxy rate and request-size limits before making the endpoints public. TLS verification and server-side DNS/routing to the existing native MCP endpoint must succeed. Disable sensitive upstream debug logging; do not log request/response bodies or OAuth query parameters.
- Exact OAuth callback URI shown by the ChatGPT form. Register one confidential client manually, with a cryptographically random secret. No dynamic registration.
- Back up DokuWiki; test on an isolated copy without sensitive production data.

## Installation package

For the published v0.1.0 prerelease, use the `mcpoauth-v0.1.0.zip` asset from [GitHub Releases](https://github.com/Boym323/dokuwiki-mcp-oauth/releases). Verify its SHA-256 against the companion `.sha256` asset. Install by release asset URL in DokuWiki Extension Manager, or upload the verified ZIP. For development CI artifacts, extract the outer Actions archive first. Ensure the installed directory is `lib/plugins/mcpoauth`, not nested. The ZIP includes Composer dependencies and lock file. The GitHub source archive alone does not include them.

## Private configuration

Create a private directory outside the web root, owner the PHP-FPM account, mode 0700. Generate a 2048-bit or larger RSA key pair (`openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:3072 -out private.pem`, then `openssl pkey -in private.pem -pubout -out public.pem`), mode 0600. Set the directory as `state_dir`. Copy the example configuration to that directory as `local.php`, mode 0600. Generate a random encryption key (at least 32 bytes of entropy). Generate the client secret separately and store only its `password_hash(..., PASSWORD_DEFAULT)` in the configuration; enter the original secret in the ChatGPT form. Do not copy secret values into the public repo. Point `conf/mcpoauth.path` at the absolute private config file path, one line. The PHP-FPM user must be able to read it. Keep write mode false.

Set the URLs using your actual wiki base URL and exact callback:

- issuer: `https://<wiki-host>/lib/plugins/mcpoauth`
- resource: `https://<wiki-host>/lib/plugins/mcpoauth/mcp.php`
- upstream: `https://<wiki-host>/lib/plugins/mcp/mcp.php`

Configure the reverse proxy to route the following exact paths to the respective PHP endpoints (preserve TLS, never add anonymous access):

- `/.well-known/oauth-authorization-server/lib/plugins/mcpoauth` → `/lib/plugins/mcpoauth/oauth.php?action=metadata`
- `/.well-known/oauth-protected-resource/lib/plugins/mcpoauth/mcp.php` → `/lib/plugins/mcpoauth/oauth.php?action=resource-metadata`

For a wiki in a subdirectory, use the complete issuer/resource path in the well-known route. Validate the proxy configuration before reloading. The 401 challenge also advertises the protected resource metadata URL directly.

## ChatGPT

Create a custom MCP plugin: server URL = resource above, authentication = OAuth, user-defined client, exact registered client ID and original secret, token endpoint auth = client_secret_basic (or client_secret_post), PKCE S256, default and base scope wiki:read. If discovery is unavailable, enter issuer and endpoint URLs manually:

- authorization URL: issuer + `/oauth.php?action=authorize`
- token URL: issuer + `/oauth.php?action=token`
- resource: exact resource URL above
- no registration URL, no OIDC

Log into DokuWiki in the authorization browser as the configured non-admin MCP user (not as admin), then approve the explicit consent request. Verify core_whoAmI, core_searchPages, core_getPageInfo. Discovery, consent, refresh and tools/list must be tested in the actual ChatGPT client.

## Write validation

Only after a successful read-only test and independent review, enable writes and set the exact allowlisted staging page ID. Changing config invalidates existing tokens; reauthorize with wiki:read and wiki:write. Create a test page with expected_revision=0 and expected_hash="", read info, update with the exact current revision/hash, verify new content and history. Attempt a stale-revision write, a blank write, an unlisted-page write and an admin call; all must fail. Do not perform live concurrent edits using the same service account outside the gateway. The native API remains independent and must be kept restricted.

Only after these tests, add `nodered` to the write allowlist. Read its existing contents/history and preserve them when documenting the actual Node-RED installation.

## Revocation and rollback

Disable the companion in Extension Manager and remove the private config pointer; check the endpoint is inaccessible. To revoke all companion tokens, stop new traffic and remove/rotate the private OAuth database and encryption/signing keys; rotate the client secret and revoke the original DokuWiki API token if exposure is suspected. Restore the original native plugin/config if necessary. Do not delete the original wiki pages or history. Keep PHP-FPM and reverse proxy request size/time/rate limits in place.
