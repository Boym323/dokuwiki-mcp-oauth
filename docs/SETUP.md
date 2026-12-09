# v1.0.0 setup wizard without SSH

**Verze zdroje / Source version: v1.0.1.** Dostupnost vydání / Published availability: [GitHub Releases](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/latest). Historické odkazy níže jsou referenční / Historical links below are reference baselines.


**The historical verified baseline is [v1.0.0](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v1.0.0), published on 2026-12-07.** Use only the published installation ZIP with verified SHA-256. Validate each new deployment in isolation first; see [readiness](RELEASE_READINESS.en.md).

[Čeština](PRUVODCE.cs.md) | **English**

[Home](../README.en.md) · [Installation](INSTALL.md) · [ChatGPT](CHATGPT.md) · [Troubleshooting](TROUBLESHOOTING.md)

Guide for v1.0.0; verify the published stable release before installation. Validate each new deployment on an isolated wiki copy and start with read-only access.

## 1. Installation

- Download the installer ZIP matching the latest stable release (historical example: **mcpoauth-v1.0.0.zip**) from [GitHub Releases](https://github.com/Boym323/dokuwiki-mcp-oauth/releases), if available. Verify its SHA-256. Do not use the source-code ZIP without dependencies.
- Upload the ZIP through DokuWiki Extension Manager. Keep the original mcp plugin enabled. Existing v0.1.0 configuration is preserved.
- Open Administration → MCP OAuth as an authenticated wiki administrator.

## 2. Setup wizard

Enter the public HTTPS wiki URL, the exact callback URL from the ChatGPT form, an existing non-admin account (e.g. mcp_agent), and the default @data/mcpoauth storage value or an absolute external private directory path. The account must belong to group mcp, be allowed to use the Remote API, and have restricted ACLs.

Portable @data/mcpoauth uses DokuWiki's data directory and requires HTTP denial of the entire data directory. See [migration and server protection](MIGRATION.md). An external private directory must be outside all web roots and aliases. In both cases the directory must be empty, mode 0700 and writable by PHP-FPM. The plugin creates it if a safe existing parent is writable and automatically sets mode 0700 on existing empty storage. It never changes ownership or nonempty directories. On Synology you may need to create a private folder using DSM File Station and configure PHP-FPM permissions; also check open_basedir. Use verified local paths rather than guesses. Never grant access to all users or use chmod 777.

Confirm the private location and click Generate keys and configure OAuth. The wizard generates RSA 3072 keys, a random Client ID and Client Secret, its hash, and a separate encryption key. It reuses the selected user's native API token or creates it through DokuWiki. Configuration is stored in protected storage, with a pointer in conf; portable paths are relative to the wiki data directory. SQLite is initialized on first use. Existing configuration is not overwritten.

The new Client Secret appears only in the response to creation or rotation. Save it immediately in a password manager. Never paste it into chat, logs or issues. Subsequent visits do not display the secret. If lost, use Rotate client secret, which revokes the previous configuration's tokens.

## 3. Connect ChatGPT

Copy the MCP server URL, Client ID and OAuth endpoints from the admin interface. Enter the original newly generated Client Secret into ChatGPT, not the native DokuWiki token. Choose OAuth, a user-defined client, client_secret_basic, PKCE S256, wiki:read and disabled OIDC. The configured callback must match the client's exactly.

If discovery fails, the two exact well-known reverse proxy rewrites may still be necessary; see [INSTALL.md](INSTALL.md#4-reverse-proxy--nginx-proxy-manager). The plugin does not change NPM or Web Station. Verify TLS and sufficient FPM capacity for nested requests. The server must also be able to access its own public domain.

For authorization, sign into the wiki in the browser used by ChatGPT as mcp_agent, not as the administrator. Follow the [read-only test](CHATGPT.md#4-acceptance-test-in-chat).

## 4. Further administration

- Save configuration: change the callback URL, restricted write mode and exact page IDs; current tokens are revoked. Enable writes only after testing on an isolated wiki.
- Rotate client secret: generate a replacement secret; update the OAuth client.
- Revoke all current tokens: revoke tokens for the current configuration, not the original MCP native token. In-flight requests may complete. During an incident, block new requests at the proxy first.
- Local diagnostics: check PHP, the original plugin, private files and native-token identity. This does not verify public HTTPS or ChatGPT connectivity.

An existing v0.1.0 or v0.2.0 configuration at state_dir/local.php can be managed if PHP can write it and permissions are correct. Other manually configured locations must remain manually managed; the wizard does not relocate them automatically.

If setup fails, see [troubleshooting](TROUBLESHOOTING.md). Manual key generation is an alternative, not a routine requirement.

Subsequent versions can be installed from administration: [updates and recovery](UPDATES.md).

Since v0.2.5, enter `*` alone in the writable page list for all pages permitted by the MCP account ACL. Editing requires Edit, creation requires Create. Deletion is disabled by default. Enter exact page IDs in the independent deletion list or `*` alone if writes are also set to `*`. An empty deletion list disables deletion. Every call requires a concrete page and confirmation. Review references and history, save configuration and grant `wiki:delete` alongside `wiki:read` and `wiki:write`. Revision history is not deleted. The change revokes existing OAuth tokens.

## Administration overview from v0.5.4

The installed version label is neutral; local readiness and estimated limits are distinct from the current ChatGPT token and target ACL. Settings are grouped. Saving revokes tokens; rotation and revocation have separate confirmations and never save unsaved settings. After code installation or rollback restart all PHP workers and reopen administration; the stale configuration form is suppressed after code replacement.

## Attachments and navigation

Select a section or All sections. Configure attachments separately: prepare the guard only with writes disabled, restart all PHP workers, activate the guard and choose exact IDs or ACL-wide mode. Saving settings revokes tokens; MIME changes do not. Filter formats in the MIME section; on DSM automatic writes may be blocked. Use the [manual preview and verification procedure](MEDIA.md).

## Version 1.0.0 operational notes

Version 1.0.0: contention on media read tools returns HTTP 503, Retry-After: 5 and media_guard_busy; retry safe reads after release. Never replay ambiguous writes before checking the result. Run CLI maintenance (e.g. bin/indexer.php) as the actual PHP-FPM user, not another UID; an invalid/busy guard reports STDERR and exits 1. Never remove or change locks online. media_filesystem_mismatch means staging state_dir and the destination media directory are not on the same filesystem or cannot be verified. Move storage through an approved offline migration; no non-atomic fallback. For portable storage enforce static web-server denial of data, provide capacity for nested requests and measure concurrency on the target host. Prefer private external state_dir outside every webroot and alias on the same filesystem; do not disable runtime HTTPS protection.
