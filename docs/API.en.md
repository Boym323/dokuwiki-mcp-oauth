# MCP API

[Čeština](API.cs.md) | **English** · [Index](README.md)

## Tool contract

The 43-name baseline is tested across all 32 combinations of five scopes (tests/api_contract.php). Scopes are necessary, not sufficient: configuration, native ACL, format readiness, preconditions and confirmations remain independent. Discovery describes configured capabilities; check actual grants with core_getAccessStatus. This is not a full JSON schema; use tools/list and src/ToolPolicy.php for exact arguments.

| Required scopes | Tools |
|---|---|
| `wiki:read` | `core_getAccessStatus`, `core_whoAmI`, `core_getWikiVersion`, `core_aclCheck`, `core_listPages`, `core_searchPages`, `core_getPage`, `core_getPageInfo`, `core_getPageHistory`, `core_getPageLinks`, `core_getRecentPageChanges` |
| `wiki:read` + `wiki:write` | `core_savePage`, `core_appendPage` |
| `wiki:read` + `wiki:write` + `wiki:delete` | `core_deletePage` |
| `wiki:read` + `wiki:media:read` | `core_listMedia`, `core_getMediaInfo`, `core_getMediaHistory`, `core_getMediaUsage`, `core_getMedia`, `core_searchMedia`, `core_getMediaInventory`, `core_auditMedia`, `core_getMediaDigest`, `core_getMediaDownloadLink`, `core_probeMediaFile`, `core_openMediaPicker`, `core_pickerProbeMediaFile`, `core_inspectMediaFile`, `core_pickerExportMedia` |
| `wiki:read` + `wiki:media:write` | `core_preflightMediaUpload`, `core_uploadMedia`, `core_replaceMedia`, `core_deleteMedia`, `core_restoreMedia`, `core_uploadMediaFile`, `core_replaceMediaFile`, `core_pickerUploadMediaFile`, `core_pickerReplaceMediaFile`, `core_uploadMediaFiles` |
| `wiki:read` + `wiki:media:read` + `wiki:media:write` | `core_copyMedia`, `core_moveMedia`, `core_preflightMediaMove` |
| `wiki:read` + `wiki:write` + `wiki:media:read` | `core_appendMediaLinks` |

## Protocol and safe use

- JSON-RPC 2.0 lifecycle: initialize, ping, notifications/initialized, notifications/cancelled, tools/list, tools/call; resources/list and resources/read only for the static picker `ui://mcpoauth/media-picker.html`. Private native intents are not public API.
- Unauthenticated calls require OAuth; missing scopes never authorize operations. ACL denial, JSON-RPC error and tool isError differ from HTTP success. See [troubleshooting](TROUBLESHOOTING.md).
- Save/append confirmation requires matching normalized content and native MD5, with a current revision check after read-back. Native MD5 hashes trimmed text, so full text is checked as well. If a plugin or dynamic template changes the content, the result may be unconfirmed even after a write. Re-read state after such a response; never automatically repeat append. This is not an atomic transaction with external editors.
- Read current content, revision and MD5 before page changes; creation, edit and explicit deletion have different preconditions. Deletion requires confirm; wildcard is policy, not a request ID.
- Check destination policy, format, revision and SHA-256 before media mutations. Move requires confirmation; batches are not atomic. After timeout or media_guard_busy re-read state before retrying. See [media](MEDIA.md).
- Tool, scope and argument changes require contract/schema review, bilingual docs and negative tests; actual client acceptance remains separate.
