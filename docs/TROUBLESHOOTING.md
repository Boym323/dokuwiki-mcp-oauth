# Troubleshooting and operations

[Čeština](DIAGNOSTIKA.cs.md) | **English**

[Home](../README.en.md) · [Setup wizard](SETUP.md) · [Installation](INSTALL.md) · [ChatGPT](CHATGPT.md)

## Quick diagnostics

| Symptom | What to check |
|---|---|
| ZIP installation fails | Use the actual release asset containing vendor/autoload.php, not GitHub's source ZIP; verify the mcpoauth root directory. |
| Setup wizard missing or fails | Admin browser session, original MCP enabled, PHP modules, writable conf and empty protected storage inaccessible through all web aliases, mode 0700, open_basedir. |
| Portable storage check fails | Deny all HTTP access to data at the proxy and backend, verify TLS/DNS and server-side access to the public domain. See [migration](MIGRATION.md). |
| HTTP 404 | Plugin path, Web Station rules, exact well-known rewrites and wiki subdirectory. |
| HTTP 500 server_error | PHP 8.4 FPM and modules, conf/mcpoauth.path, private directory/key permissions, open_basedir, readable vendor, PHP error log. |
| HTTP 401 without a token | Expected; check WWW-Authenticate with resource_metadata. |
| HTTP 401 after authorization | Check the new OAuth token (not the native token), expiration/renewal, RSA public.pem and configuration changes. |
| HTTP 403 invalid_host | Proxy must preserve the public Host, including the port when used. |
| HTTP 403 invalid_origin | MCP rejects foreign Origin values. Do not bypass with a wildcard; record actual client behavior without secrets. |
| OAuth discovery fails | Both well-known URLs must return JSON with exactly matching issuer and resource; check direct metadata endpoints. |
| OAuth invalid_request | Exact callback, ID, state, response_type=code, PKCE S256 and resource. |
| OAuth invalid_client | ID and original client secret, not its hash; client_secret_basic or client_secret_post. |
| OAuth invalid_scope | Start with wiki:read only. wiki:write requires enable_writes=true and new consent. |
| OAuth invalid_grant | Expired or reused authorization code/refresh token, incorrect verifier or redirect URI. Start a new authorization flow. |
| HTTP 503 temporarily_unavailable | Another token exchange is in progress; retry after Retry-After. Check concurrency and SQLite if repeated. |
| Consent returns 403 | Sign in through the standard DokuWiki login as mcp_agent in the authorization browser; admin, manager and token sessions are rejected. |
| MCP call 500 / timeout | TLS/DNS and upstream MCP reachability from Synology, native token, Remote API group, core_whoAmI identity, PHP-FPM and proxy capacity. |
| write_page_denied | Writes disabled or page ID not exactly listed in write_pages. |
| write_acl_denied | ACL for mcp_agent: creation requires create; modification requires edit. |
| page_locked / another_write_in_progress | An edit is in progress. Do not override the lock without checking. |
| revision_conflict | The document changed. Read the current content, hash and revision, then prepare a new change. |
| write_not_confirmed / write_confirmation_failed | State uncertain; read actual content and history before retrying. |

## Server checks without credentials

```sh
BASE=https://wiki.example.invalid
ISSUER="$BASE/lib/plugins/mcpoauth"

curl -fsS "$ISSUER/oauth.php?action=metadata"
curl -fsS "$ISSUER/oauth.php?action=resource-metadata"
curl -fsS "$BASE/.well-known/oauth-authorization-server/lib/plugins/mcpoauth"
curl -fsS "$BASE/.well-known/oauth-protected-resource/lib/plugins/mcpoauth/mcp.php"
curl -sS -i -X POST -H 'Content-Type: application/json' \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}' "$ISSUER/mcp.php"
```

Expect HTTP 200 for metadata and HTTP 401 for anonymous MCP. No secrets are required. Verify that requests do not redirect to insecure HTTP. If direct metadata works but well-known routes do not, troubleshoot the reverse proxy.

## Security and routine maintenance

- Track updates to DokuWiki, upstream MCP, PHP and Composer dependencies. Repeat CI and staging integration tests after changes.
- Keep keys, token database and local.php outside public directories and aliases. Backups of these files are sensitive.
- Limit logging, request sizes and concurrency at the proxy. Never include tokens in logs, screenshots, issues or chat. Share only necessary sanitized errors.
- Only one registered client and wiki account are supported. Do not enable unrestricted anonymous access or public dynamic registration.
- If the native token may have leaked, revoke it in DokuWiki. Do not rely on switching configuration back for permanent revocation; stop traffic, revoke tokens and rotate keys as needed.
- During an incident, follow the safe shutdown section of the installation guide.

## Reporting GitHub issues

Include plugin, DokuWiki, PHP and DSM versions, web server/proxy type, sanitized HTTP response, expected and actual behavior, reproduction steps and whether the problem occurs during discovery, consent, token exchange or MCP calls. Never attach actual local.php, JWTs, client secrets, token databases, private wiki content or private keys.

Current limits: ChatGPT connectivity and controlled writes were verified on one Synology deployment running v0.2.8. Validate PHP-FPM capacity, ACL and storage protection for each deployment. An independent security review has not yet been completed.

## Attachments and MIME

| Symptom | Check |
|---|---|
| media_extension_denied | Native MIME does not allow the extension; compare catalog and media_formats_native_ready. |
| media_mime_denied | MIME, forced-download or content validation mismatch; do not use unsafe mappings. |
| Automatic MIME write blocked | Inspect mode, UID/GID and reason in administration; DSM group ACLs require manual preview. |
| Missing media scope | core_getAccessStatus and new consent; discovery is not a grant. |
| ACL / guard / revision | Check target ACL and guard; reread revision/digest. |
| Large file | Disk import subject to configuration and format, up to 512 MiB configuration ceiling; picker 1–4 MiB depending on guard and memory. |

[Attachment management](MEDIA.md).

On DSM, `stat` run as root can report 0770 while `sudo -u http stat` reports 0777 for the same file. Diagnostics report PHP's view, not effective ACLs. From v0.5.6 manual preview is read-only under both modes; follow [attachment management](MEDIA.md) for actual edits.

Disk transfer: stream_busy indicates a held lane or recent orphan stage; stream_disk_space indicates insufficient reserve; stream_storage_unsafe means private storage failed validation. After timeout reread target and digest. Do not remove lock or live stages. [Transfers](MEDIA.md).

Streamed 3MF: media_mime_denied means rejected ZIP, CRC, OPC/XML or expansion limits; media_validation_timeout means validation exceeded its time budget. See [3MF limits](MEDIA.md). Raising the attachment size does not raise ZIP/XML safety bounds.

Since v0.6.3: media_guard_busy remains a protective HTTP 503 with Retry-After: 5. Ordinary HTML GET/HEAD navigation gets a bilingual explanation; API JSON is unchanged. core_getAccessStatus reports media_guard_shared_wait_ms=750 and media_guard_exclusive_wait_ms=1500; guard_ready means configured, not presently unlocked. Logs mcpoauth: 3mf prevalidation elapsed_ms and media guard exclusive wait_ms/elapsed_ms allow comparison; elapsed is measured until the shutdown callback begins, not exact full release. No file contents, URLs or tokens are logged. For persistent failures inspect PHP workers/logs; never remove the lock. Reread target and hash after ambiguous writes.


Since v0.7.0: an incomplete audit is a partial result, not evidence that a file or references are absent. After an incomplete `core_moveMedia`, re-read source and destination; never automatically retry. Transfer never overwrites the destination or updates links. Preflight is not a reservation. For private export check guard, both PHP workers' memory_limit, client support and `picker_export_max_bytes` (proxy ceiling).


For `media_reference_check_incomplete`, use `core_preflightMediaMove` (since v0.7.1) and look for `mcpoauth: media reference scan blocked reason=` in administrator PHP logs. The reason is not returned to the client to avoid exposing hidden pages. An `unreviewed_plugin` identifier is for subsequent security review only. Zero indexed references do not establish safe move or deletion. See [attachment management](MEDIA.md).


On the tested DSM host, PHP `mcpoauth:` messages were recorded in `/volume1/@appdata/WebStation/log/apache24_error_log` (2026-12-03). For `reason=unreviewed_plugin plugin=wrap_divwrap`, v0.7.2 permits only reviewed source files of WRAP 2026-06-02. If denial persists, verify source SHA-256 and actual worker restart; do not automatically exempt other unknown syntax.


In v0.7.3, `native_deleted_media_history_available` indicates the guarded native fallback. `Media history unavailable.` can indicate inaccessible IDs, absent/oversized changelog, guard, mediarevisions settings or invalid paths. Do not bypass ACL; retained revision history is not a backup or inventory of deleted files.

## MCP monitoring (v0.8.0)

Admin → MCP OAuth → Diagnostics: up to seven UTC days of request, error, byte and lock statistics; 0–90 day retention. Best-effort metrics do not cover all HTTP traffic. See [Monitoring and diagnostics](MONITORING.en.md).

## Candidate 1.0.0 operational notes

Candidate 1.0.0: contention on media read tools returns HTTP 503, Retry-After: 5 and media_guard_busy; retry safe reads after release. Never replay ambiguous writes before checking the result. Run CLI maintenance (e.g. bin/indexer.php) as the actual PHP-FPM user, not another UID; an invalid/busy guard reports STDERR and exits 1. Never remove or change locks online. media_filesystem_mismatch means staging state_dir and the destination media directory are not on the same filesystem or cannot be verified. Move storage through an approved offline migration; no non-atomic fallback. For portable storage enforce static web-server denial of data, provide capacity for nested requests and measure concurrency on the target host. Prefer private external state_dir outside every webroot and alias on the same filesystem; do not disable runtime HTTPS protection.
