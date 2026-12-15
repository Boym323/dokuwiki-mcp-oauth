# Attachment management – v1.0.0

**Verze zdroje / Source version: v1.0.2.** Dostupnost vydání / Published availability: [GitHub Releases](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/latest). Historické odkazy níže jsou referenční / Historical links below are reference baselines.


**The historical verified baseline is [v1.0.0](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v1.0.0), published on 2026-12-07.** Use only the published installation ZIP with verified SHA-256. Validate each new deployment in isolation first; see [readiness](RELEASE_READINESS.en.md).

[Čeština](MEDIA.cs.md) | **English**

[Home](../README.en.md) · [Setup](SETUP.md) · [Troubleshooting](TROUBLESHOOTING.md) · [Historical development evidence (Czech)](MEDIA.history.cs.md)

## 1. Access and setup

Attachments are separate from page writes. Verify the non-admin MCP identity and wiki:media:read; mutations require wiki:media:write, the media guard and configured destinations. Prepare the guard with media writes disabled, drain and restart all PHP workers and confirm activation. Choose exact canonical IDs or explicit ACL-wide mode. An empty list with ACL mode off disables writes. Saving settings revokes tokens; reauthorize. Native AUTH_UPLOAD for creation/replacement and AUTH_DELETE for deletion, revision, SHA-256, reference and guard checks remain mandatory. No unrestricted overwrite or page deletion.

## 2. Catalog and MIME

53 extensions: PNG/JPG/JPEG/GIF/WebP/PDF; DOCX/XLSX/PPTX/ODT/ODS/ODP/ODG; STL/3MF/STEP/STP/OBJ/GCODE; ZIP/TAR/GZ/TGZ/BZ2/XZ/7Z/RAR/BACKUP; SQLite/SQLite3/DB/PCAP/PCAPNG; TXT/CSV/TSV/JSON/JSONL/CONF/CFG/INI/YAML/YML/TOML/ENV/LOG/MD/SQL/RSC/PROPERTIES/XML/EML/ICS. Compound tar.gz, tar.bz2 and tar.xz are supported canonical IDs. Native MIME configuration is independent. Except images/PDF, forced download is required. See [example mappings](mime.technical.conf).

Open Attachment formats and MIME configuration in administration. Search/filter, select non-ready formats or preview all missing. For a standard safe conf/mime.local.conf, inspect and confirm the preview. The plugin creates and reads back a private JSON backup in state_dir, atomically replaces the file and rereads native MIME. Unrelated lines remain; replaced mappings are commented. Stale previews are rejected. Changes affect native media management globally, not ACL or OAuth. Upgrading alone never enables formats.

### Synology DSM and extended ACLs

Group-writable files (e.g. 0770) or unusual ownership can block automatic writes. Diagnostics report mode, UID/GID and the specific reason; mode bits are not a full DSM ACL analysis. Automatic replacement preserving extended DSM ACLs has not been verified. Do not bypass checks, blindly chmod/chown or recursively change permissions.

On DSM, root reported 0770 and http reported 0777 for the same files. PHP mode alone does not establish write access for all accounts. From v0.5.6 strictly read-only manual preview accepts both modes but still refuses symlinks, hardlinks, special bits, oversized or inconsistent files. It grants no write authorization. Automatic write protection is unchanged.

1. Choose manual preview selected/all missing formats. It emits only necessary catalog mappings and makes no changes.
2. Server administrator drains PHP requests and concurrent edits. Verify actual path, regular single-link file; record stat and synoacltool -get on DSM. Manage custom/protected cascades and nonregular files individually.
3. Compare `sha256sum conf/mime.conf conf/mime.local.conf` with both preview hashes; regenerate on mismatch. Back up original bytes outside the web root and verify equality and SHA-256. Append approved lines after a newline to the existing mime.local.conf without replacing the inode or changing ownership/ACLs. Restore original bytes in the same inode on failure before restarting. No concurrent editing.
4. Compare stat/ACL, restart PHP and inspect core_getAccessStatus media_format_catalog and media_formats_native_ready. Repeat a small real upload and digest. MIME readiness is not a guarantee of successful content validation or ACL.

Automatic mime-backup-*.json contains exists, mode, uid, gid, base64, sha256, replacement_sha256 and extensions. For offline restoration verify current replacement hash and decoded original bytes/hash. Do not overwrite later independent changes; with exists=false remove only the newly created file. Custom ACLs require administrator-managed recovery.

## 3. Transfer limits

| Operation | Limit |
|---|---|
| Single-file import | 8 MiB; selected PNG/JPEG/GIF/WebP, PDF and ZIP up to 12 MiB only with finite PHP memory_limit and at least 192 MiB remaining in both PHP processes |
| STL and other technical types (legacy) | 8 MiB |
| Disk import of reviewed binary formats | off by default; 32/64/128/256/512 MiB opt-in |
| core_uploadMediaFiles batch | 1–3 files, per-format/mode limit, non-atomic |
| Inline Base64 | 64 KiB |
| Picker export | 1 MiB, up to 4 MiB with native guard and sufficient memory in both workers |
| HTTPS download | 5 s connect, 25 s transfer |

The legacy buffered path is not streaming or a host RAM guarantee. Re-read destinations after partial batch failure before retrying. ChatGPT export requires explicit consent and client support; larger files use native ACL links. Imports from exact approved HTTPS hosts or explicitly public HTTPS origins validate public IPv4 and TLS, prohibit redirects/proxies. Public mode needs independent egress protection; never document signed URLs.

### Disk import (v0.6.0)

Select 32, 64, 128, 256 or 512 MiB and per-phase timeout 25–180 s (download and native save; total time may be longer). Zero retains legacy mode. Saving settings revokes tokens as before. Higher limits apply to binary STL, 3MF, PDF, ZIP, TAR/GZ/TGZ/BZ2/XZ/7Z/RAR, SQLite/SQLite3/DB, PCAP/PCAPNG and RouterOS BACKUP. ASCII STL above 8 MiB, images, Office and text retain legacy limits; native MIME must match, including forced download. Binary validators check type/signatures, not malware or restore correctness.

Authorized HTTPS downloads keep origin checks, pinned public IPv4, TLS and no redirects. Bytes enter a private nonce file and are hashed incrementally. Native one-time intent contains no large Base64 or URL, only size/hash and destination. Native worker rechecks hash, identity, ACL, guard, revision and type and saves through media_save on the same filesystem without clobbering new destinations. Large restore copies historical bytes in chunks. Initial staging free space must exceed limit + 64 MiB; reserve is rechecked during download and before archiving large revisions on mediaolddir. This is a conservative check, not a reserved disk quota. One proxy stream at a time through a private lock, native mutations under the common exclusive guard. Ordinary failures remove incoming files; stale incoming remnants are reaped after 15 minutes on next stream and native stages on the next native stream mutation under exclusive guard. Never remove lock files while serving requests. On ambiguous timeout reread the target and digest before retrying.

Check core_getAccessStatus: stream_upload_max_bytes, stream_upload_formats, stream_timeout_seconds. 128 MiB is the verified isolated TLS test target (CI 47080332904 before final version metadata); 512 MiB is a configuration ceiling, not proven client, DSM, reverse proxy or PHP-FPM capacity. Start at 32 MiB on the real host, then measure 64 and 128 MiB. Observe both workers' peak RSS, elapsed time, free disk, logs and historical revisions. Picker export 1–4 MiB depending on guard and memory, inline Base64 64 KiB, batch 1–3. Before lowering limits or rolling back, inventory large attachments: files remain, but older MCP may not support digest/replace/restore/delete. Use native ACL-aware media management; do not delete data.

## 4. Tools and acceptance tests

- core_getAccessStatus and core_whoAmI: configuration, granted scopes and identity.
- core_listMedia, core_searchMedia, core_getMediaInfo, core_getMediaHistory, core_getMediaUsage, core_getMedia, core_getMediaDigest, core_getMediaDownloadLink: ACL-aware reads.
- core_uploadMedia/core_uploadMediaFile/core_uploadMediaFiles: new destinations, never overwrite. core_replaceMedia/core_replaceMediaFile, core_deleteMedia and core_restoreMedia require revision/hash and native permissions.
- core_openMediaPicker and core_pickerProbeMediaFile, core_pickerUploadMediaFile, core_pickerReplaceMediaFile, core_pickerExportMedia: client UI; core_probeMediaFile and core_inspectMediaFile diagnose input shape.
- core_appendMediaLinks: 1–10 links to existing readable attachments with expected page revision and MD5; needs wiki:read, wiki:write and wiki:media:read. Links do not change ACL.

Use a small synthetic test attachment, verify digest, denied destination and stale revision, then real ChatGPT file handoff. Validators are not malware scanners: UTF-8, JSON/XML syntax (no DTD), bounded Office/3MF ZIP metadata without known macros/active components, archive/SQLite/PCAP/RouterOS backup signatures. No restore guarantee. Store sensitive files in protected namespaces, ideally encrypted. Do not enable HTML, SVG, executables or macro-enabled Office.

## 5. Updates and rollback

Rollback to v0.5.4 leaves the MIME file and changes intact; code rollback is not configuration rollback. Restart PHP and check status. Before rollback to v0.5.2 remove new IDs from exact lists, not files; before v0.5.1 disable ACL-wide mode or configure exact IDs. Older versions can have lower size limits. [Updates](UPDATES.md).

### Large 3MF since v0.6.1

When streaming is enabled, the configured compressed attachment limit also applies to 3MF. Original bytes including slicer settings are preserved. Preflight ZIP: max 4096 entries, 8 MiB central directory, ordinary single-disk ZIP (no ZIP64 directory), STORE/DEFLATE, no encryption, unsafe paths, case-insensitive duplicate entries, links or known active components. Expanded bounds: 512 MiB per model, 768 MiB total, 32 MiB per other entry, 256 KiB required OPC metadata; ratio max 200:1 except entries up to 1 MiB. Actual size and CRC checked by chunks. 3D/3dmodel.model, content type and root relationship required. XMLReader reads UTF-8 XML/model/rels directly from ZIP stream, no DTD, entities, external relationships, extraction, DOM or LIBXML_PARSEHUGE; 30 million nodes total, depth 128, 64 attributes per node, native timeout minus 10 seconds for validation. Not full geometry or 3MF specification validation; some variants may be rejected. Streaming off retains legacy validation and 8 MiB limit. After rollback to 0.6.0, large 3MF may require native management. Production acceptance requires real ChatGPT 3MF transfer, matching SHA-256 and DSM time/RSS measurement.

### Shorter exclusive lock since v0.6.3

Streamed 3MF upload/replace validates ZIP/XML in the private proxy phase before native dispatch, without the wiki-wide exclusive guard. The one-time intent carries an internal validation receipt bound to exact size, SHA-256 and MIME. Native claim rechecks hash before and after taking ownership, current MIME, identity, ACL, revision and save. The receipt is not a client argument. Restore, digest, delete and other formats retain their previous guard scope. Total client operation time may include download, validation and native save, not one timeout. Shared acquisition waits about 750 ms, exclusive conversion 1500 ms; failed conversion restores the shared lock or ends the request with 503. Longer contention can still produce 503. Only lock acquisition is retried, never the write. Reread target and digest after ambiguous results. Never delete or replace the live lock inode.


### Since v0.7.0 – read-only inventory 

`core_getMediaInventory` aggregates only current metadata returned by native ACL-filtered `core_listMedia`. Requires `wiki:read` and `wiki:media:read`, namespace and depth 1–3. Returns counts and bytes by exact namespace and final extension; root namespace is empty. At most 10,000 items and 200 groups per dimension; narrow the query on error. Not a complete filesystem inventory, history, duplicate detection or deletion evidence. No content reads, additional network requests or mutations. Results may change between calls.


`core_auditMedia` (since v0.7.0) accepts 1–3 explicit IDs and `duplicates` or `references` mode. Duplicates compare SHA-256 and size of checked revisions, max 32 MiB per file and 64 MiB per call, additionally subject to native limits. References count visible indexed links after native ACL and existence checks; an empty result is not proof of orphan status. Partial results are possible; stop on busy. A 12-second budget for starting the next item is not a hard timeout of an already running RPC. No automatic deletion. v0.7.0 raises `core_appendMediaLinks` to 10; upload remains 1–3 files.


### Since v0.7.0 – safe transfers and preflight

`core_preflightMediaUpload` checks destination policy, native ACL, target absence and MIME mapping without downloading or writing an attachment. `core_uploadMediaFiles` optionally accepts `strict_preflight=true`, checking all destinations before the first download; these are not reservations and per-operation checks still apply. The batch remains non-atomic, 1–3 files.

`core_copyMedia` and `core_moveMedia` require both media scopes, explicit `source_media`, `source_revision`, `source_sha256` and a new same-extension target `media`. Up to 32 MiB subject to format limits; 3MF is not allowed in these operations (large files use the existing upload path). Copy may have different destination ACL, does not transfer history and leaves the source unchanged. Move/rename additionally requires `confirm=true`, policy for both IDs, native source DELETE ACL, revision history and the existing full reference checks including hidden pages. Does not rewrite links. Confirm the new no-clobber copy first, then separately checked source deletion retaining history. If the second part fails, the confirmed destination remains and the result is incomplete; re-read both IDs, never automatically replay. Not an atomic move or secure erasure.


### Since v0.7.0 – larger private export

With the native guard and a finite PHP memory_limit leaving at least 96 MiB in both workers, the picker can export up to 4 MiB. Native reads cap actual bytes before Base64 and verify revision/SHA-256 and ACL; private component `_meta` only, no public URL or response-text bytes. Without a guard the original 1 MiB path remains; a lower native worker budget can reduce the effective limit below the proxy diagnostic. Larger files use a native authenticated download link. Saving into ChatGPT depends on client support and explicit user confirmation; the real client remains unverified.


### Move diagnostics – v0.7.1

`core_preflightMediaMove` takes the same destination, source, revision and SHA-256 as move (without `confirm`). Under the native guard checks source DELETE permission, both ID policies, target absence, MIME mapping, source revision/digest, history setting and the full conservative reference scan. Does not validate file content or move or reserve the target; all checks repeat on move. In PHP logs look for `mcpoauth: media reference scan blocked reason=`; e.g. `unreviewed_plugin` (optional sanitized syntax identifier), `dynamic_html_php`, `deadline`, `page_size_limit`, `page_count_limit`, `total_size_limit`, `symlink`, `page_path_mismatch`, `page_read_failed`, `scan_exception`, `literal_name_match`, `indexed_reference`, `parsed_reference`. MCP error remains generic; logs omit hidden page IDs, paths, contents and exception messages. Do not allow unknown syntax without review. A literal filename in documentation still conservatively blocks deletion even without indexed links; test with a fresh ID not yet recorded in wiki pages.


### WRAP compatibility – v0.7.2

**Reference-check scaling (#80, unreleased).** The complete conservative scan is limited to 5,000 pages, 1 MiB per page, 32 MiB total and a monotonic 10-second budget. Budget exhaustion denies destructive operations rather than trusting an incomplete index. An isolated benchmark adds 100, 500 and 5,001 hidden synthetic pages, an oversized page and recovery; results apply only to that fixture. Alternatives considered: an exact content + parser/plugin-version cache key could avoid parsing, but completeness, invalidation of ACL and dynamic syntax, and concurrent editing must be verified. An asynchronous index or mtime alone without full validation is not sufficient authority. Keep the full scan until a reliable model is approved; larger wikis use native management after individual reference review and draining concurrent edits. This is not an atomic snapshot of all wiki editing.

Reviewed structural syntax of WRAP 2026-06-02 ([upstream commit](https://github.com/selfthinker/dokuwiki_plugin_wrap/commit/fa67e7a80de989acd188fa6e714eba9b92d74a2b)) no longer interrupts the reference scan. Only exact instruction shapes for div, block, WRAP, span, inline, wrap and internal closesection are allowed. On first occurrence per scan, actual size and SHA-256 of 12 source files are checked, not just version metadata. The parser emits wrapped content as separate calls, so nested media references and unknown plugins remain checked. Modified/different WRAP versions stay blocked; plugin updates require a new review, restart PHP workers after installation. Reference checks cover wiki page sources, not arbitrary references generated by external CSS/JS, templates or ODT export styles. No wildcard plugin-prefix exemption.


### History after deletion or move (v0.7.3)

`core_getMediaHistory` falls back to a guarded native path on native history error for IDs without a current file. Requires `wiki:media:read`, native READ ACL and ready guard, validates changelog and attic paths, returns only retained readable revisions and `id`, `revision`, `type`, `sizechange`. `first` counts raw changelog rows (including skipped deletion entries), max 10000; changelog cap 2 MiB and `recent` 1–1000. Does not synthesize or write history. Live IDs retain native behavior.


### PCAPNG MIME on Debian

On hosts where libmagic cannot distinguish valid PCAPNG from generic binary data, it may report `application/octet-stream`. When the extension is explicitly mapped to `!application/x-pcapng`, validation accepts that generic result only together with the PCAPNG magic and byte-order marker.

## Version 1.0.0 operational notes

Version 1.0.0: contention on media read tools returns HTTP 503, Retry-After: 5 and media_guard_busy; retry safe reads after release. Never replay ambiguous writes before checking the result. Run CLI maintenance (e.g. bin/indexer.php) as the actual PHP-FPM user, not another UID; an invalid/busy guard reports STDERR and exits 1. Never remove or change locks online. media_filesystem_mismatch means staging state_dir and the destination media directory are not on the same filesystem or cannot be verified. Move storage through an approved offline migration; no non-atomic fallback. For portable storage enforce static web-server denial of data, provide capacity for nested requests and measure concurrency on the target host. Prefer private external state_dir outside every webroot and alias on the same filesystem; do not disable runtime HTTPS protection.
