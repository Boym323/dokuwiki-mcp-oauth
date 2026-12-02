# Portable storage and DokuWiki migration

[Čeština](MIGRACE.cs.md) | **English**

[Home](../README.en.md) · [Setup wizard](SETUP.md) · [Installation](INSTALL.md)

## 1. Portable storage (v0.2.1)

In Administration → MCP OAuth, the default storage value is `@data/mcpoauth`. It refers to the configured DokuWiki data directory, normally `data/mcpoauth`. The pointer in `conf/mcpoauth.path` contains `@data/mcpoauth/local.php`; the private configuration uses a relative marker rather than a host-specific absolute path.

For example, the actual location on Synology might be `/volume1/web/dokuwiki.boym.cz/data/mcpoauth`, or after relocation to LXC, `/var/www/dokuwiki/data/mcpoauth`. These are examples; verify your actual configuration.

External absolute storage from v0.2.0 remains supported and is safer if data-directory protection cannot be guaranteed. Existing configuration is not relocated automatically. A custom data directory outside web roots is supported; nonstandard data paths inside web roots are rejected.

## 2. Security before installation

The data directory must not be accessible through any web alias, HTTP port, alternative domain, direct backend access or PHP script execution. Configure web-server protection before installation and key generation. .htaccess alone does not work on Nginx. Protect all other non-public DokuWiki directories as well.

Example for Nginx, when the wiki is at the domain root, in server context:

```nginx
location = /data { return 403; }
location ^~ /data/ { return 403; }
```

For a wiki in a subdirectory, add the relevant prefix. On Apache, deny access to the actual entire data directory, for example Require all denied in the appropriate Directory block. Verify the configuration and every access route. On Synology, protection may be needed in Nginx Proxy Manager and the Web Station backend. Never expose an unprotected backend.

During portable setup the plugin first creates non-secret probes with different extensions and checks over HTTPS that requests return 403 or 404. A positive control verifies that the request reaches the same installation. Only then are keys generated. During normal requests it checks that a non-secret guard file is inaccessible; on failure it stops OAuth/MCP processing.

**These checks do not prove protection against every alias or possible path.** If the administrator removes web-server protection, the static server may expose files without invoking the plugin. Configure protection before copying any secret data to a new host. If exposure is suspected, stop traffic and rotate all affected keys and tokens.

## 3. Move to a new host while retaining the domain

1. Prepare PHP 8.4, DokuWiki, original MCP and mcpoauth on the destination. Ensure required extensions, adequate FPM capacity, HTTPS, public domain, OAuth well-known rewrites and server-side access to the public URL.
2. **Before copying secrets**, verify that data-directory access is denied through every route. Use only non-secret test files on the destination; test direct backend, proxy and unauthenticated access. Checking the old server through existing DNS is insufficient.
3. Stop writes and all OAuth/MCP requests on the source. Make a consistent backup of the complete wiki, including `conf`, `data`, DokuWiki metadata and `data/mcpoauth` with keys, configuration and SQLite. No database writes may occur during copying. The backup contains secrets.
4. Restore the wiki to the new path. Set PHP-FPM ownership, mode 0700 on the private directory and 0600 on its files. Preserve users, ACLs, Remote API settings, native token and its metadata storage including `_htcookiesalt2`. Adapt other absolute paths in DokuWiki configuration to the new host. Do not change the plugin's relative markers.
5. Point the domain to the new host. Preserve the exact public base URL (including any subdirectory), issuer, resource, callback and OAuth client. Do not run the old instance concurrently with a copy of the same token state.
6. Verify metadata, HTTP 401 without a token, MCP account identity, reads, renewal of an existing OAuth token and a revision-checked test-page write if enabled.

When URLs, keys, database, configuration and the native token remain unchanged, a filesystem path change does not require reauthorization by itself. Token expiration, domain/subdirectory changes, data loss or security changes may require reconnection. Do not restore an old token database into a running installation without assessing the risk of reviving revoked tokens.

## 4. Upgrade and rollback

Upgrading from v0.2.0 to v0.2.1 preserves existing external configuration. Moving an already configured external installation into the data directory is not automatic; retain external storage or perform a new setup after safe shutdown and revocation. Do not overwrite existing keys. v0.2.0 does not support portable configuration; rollback requires a safe pre-upgrade backup or external configuration. Restoring old tokens is not secure revocation.

## Media guard and MIME

During a consistent offline migration preserve conf/mcpoauth-media.lock and any marker, conf/mime.local.conf, conf and data including media history, indexes and private mime-backup-*.json files. Resolve incomplete guard activation and verify the guard after restart. Recheck ACL, ownership and native MIME on the new host. [Attachment management](MEDIA.md).
