# Attachment management – v0.5.6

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
| STL and other technical types | 8 MiB |
| core_uploadMediaFiles batch | 1–3 files, max 8 MiB each, non-atomic |
| Inline Base64 | 64 KiB |
| Picker export | 1 MiB |
| HTTPS download | 5 s connect, 25 s transfer |

Not streaming or a host RAM guarantee. Re-read destinations after partial batch failure before retrying. ChatGPT export requires explicit consent and client support; larger files use native ACL links. Imports from exact approved HTTPS hosts or explicitly public HTTPS origins validate public IPv4 and TLS, prohibit redirects/proxies. Public mode needs independent egress protection; never document signed URLs.

## 4. Tools and acceptance tests

- core_getAccessStatus and core_whoAmI: configuration, granted scopes and identity.
- core_listMedia, core_searchMedia, core_getMediaInfo, core_getMediaHistory, core_getMediaUsage, core_getMedia, core_getMediaDigest, core_getMediaDownloadLink: ACL-aware reads.
- core_uploadMedia/core_uploadMediaFile/core_uploadMediaFiles: new destinations, never overwrite. core_replaceMedia/core_replaceMediaFile, core_deleteMedia and core_restoreMedia require revision/hash and native permissions.
- core_openMediaPicker and core_pickerProbeMediaFile, core_pickerUploadMediaFile, core_pickerReplaceMediaFile, core_pickerExportMedia: client UI; core_probeMediaFile and core_inspectMediaFile diagnose input shape.
- core_appendMediaLinks: 1–3 links to existing readable attachments with expected page revision and MD5; needs wiki:read, wiki:write and wiki:media:read. Links do not change ACL.

Use a small synthetic test attachment, verify digest, denied destination and stale revision, then real ChatGPT file handoff. Validators are not malware scanners: UTF-8, JSON/XML syntax (no DTD), bounded Office/3MF ZIP metadata without known macros/active components, archive/SQLite/PCAP/RouterOS backup signatures. No restore guarantee. Store sensitive files in protected namespaces, ideally encrypted. Do not enable HTML, SVG, executables or macro-enabled Office.

## 5. Updates and rollback

Rollback to v0.5.4 leaves the MIME file and changes intact; code rollback is not configuration rollback. Restart PHP and check status. Before rollback to v0.5.2 remove new IDs from exact lists, not files; before v0.5.1 disable ACL-wide mode or configure exact IDs. Older versions can have lower size limits. [Updates](UPDATES.md).
