# In-wiki updates

[Čeština](AKTUALIZACE.cs.md) | **English**

[Home](../README.en.md) · [Setup](SETUP.md) · [Migration](MIGRATION.md)

## First installation of the updater

First install v0.2.3 or newer through the standard Extension Manager using a verified release ZIP. Earlier releases do not contain the updater. On Synology verify the Zip extension (ZipArchive) in the PHP-FPM Web Station profile; manual updates remain available without it. Installation and code backups require a valid protected OAuth storage configuration. PHP must be able to write to the conf and plugin directories. Git-managed and symlink-based installations are not supported.

## Check and install

1. In Administration → MCP OAuth, open Plugin updates and click Check for updates.
2. The installed version and highest eligible discovered version from the latest 30 releases of Boym323/dokuwiki-mcp-oauth are displayed. From v0.4.8, discovery also checks at most one next patch tag based on the higher of the installed and listed versions. In 1.0.0 automatic discovery skips versions with the `-rc.N` suffix; an RC requires explicit exact-version selection and must be marked prerelease. Other prereleases with a supported numeric version are labelled; drafts are excluded. Versions are compared semantically. If the desired release is absent from the list (e.g. a new minor release or multiple missing patches), enter its exact higher version number without the v prefix and click Check specific version. When upgrading from v0.4.8 to v0.5.0, enter `0.5.0` directly if the release list is stale. This calls only the fixed project's releases/tags/v{version} endpoint. The discovery source is displayed. A tag-detail HTTP 404 means not found; API denial, transport failure and invalid release metadata are errors, not proof that no update exists.
3. Review the changes, make a complete consistent wiki backup and stop active MCP requests. Confirm the installation. Unattended updates are not performed.
4. The plugin rechecks the exact selected tag and confirmed metadata. The higher selected version need not be highest in the list. Changed metadata requires new confirmation. It downloads only the specific release ZIP and corresponding SHA-256 file, validates size, hash, archive structure and version. If GitHub provides an asset digest, it also verifies that digest. It backs up code and uses the native DokuWiki installer.
5. Drain and restart all PHP workers serving the wiki after the update. Reload the admin page and verify OAuth metadata, reads, token renewal and restricted writes if enabled. OAuth configuration, keys, database and wiki data are not part of the update.

**Upgrade v0.5.0 → v0.5.1:** verify PHP-FPM capacity before deployment and real multi-file handoff/export in ChatGPT after restart. Rolling back to v0.5.0 does not change attachment data, but files above 8 MiB may require native media management. Do not change PHP memory limits without verifying host RAM and worker concurrency.

**From v0.5.0:** After installation the complete file manifest must match the ZIP except root `manager.dat`. Leftover files outside the package may trigger rollback; before retrying, the administrator must inspect their origin and backup offline. Do not remove them blindly.

SHA-256 from the same GitHub release protects against corruption and mismatched files; it is not an independent digital signature. You trust the project maintainer and GitHub. Test preview releases on an isolated copy first.

## Older updater cannot find the new release

This fix is included in v0.4.8 and later; it cannot change the already installed v0.4.6/v0.4.7 updater. Recheck the release list. If it remains stale while the exact release tag is available, a system administrator may use a one-time verified ZIP and the existing transactional Updater::applyPackage method in CLI as the actual PHP service account. First verify canonical paths, PHP 8.4 and extensions, a complete backup, all PHP workers and MCP traffic drained, protected storage, absence of both pending markers, and the pinned published ZIP SHA-256. Acquire the exclusive UpdateLock; do not overwrite live files or run the updater as root. If configuration or storage checks fail, do not bypass them. Upgrades from published v0.4.6/v0.4.7 packages are covered by integration tests. Adapt operational commands to the hosting environment and verified paths.

## Recovery

If a copy operation fails or installed files do not match, the updater attempts to restore and verify the previous code. A successful update retains the previous code backup in the protected updates directory under the configured OAuth storage. Use Restore previous version and confirm. Only plugin code is restored, not SQLite, tokens, keys or wiki data. Stop MCP traffic before rollback. Downgrades between incompatible data schemas may require a separate migration; v0.2.3 does not change the OAuth schema.

The updater uses a nonblocking lock at conf/mcpoauth-update.lock. MCP and OAuth return HTTP 503 during an exclusive lock or while conf/mcpoauth-update.pending exists. DokuWiki's native installer is not an atomic directory replacement; a PHP crash, another installer or completely damaged files can make the admin interface unavailable.

If admin recovery fails:

- Stop wiki traffic or access to the plugin at the web server. Do not continue simultaneous installation or file editing.
- Locate updates/previous.json in private storage. It references backup-…/code and its manifest. Verify the backup hash and integrity or use the verified previous release ZIP from GitHub Releases. The backup contains code, not token state.
- Restore only lib/plugins/mcpoauth from the verified source; preserve conf/mcpoauth.path and the entire OAuth state directory. When restoring from an archive, remove incomplete installation remnants only from the plugin code directory.
- Only after checking complete code, permissions and stopped update processes, remove conf/mcpoauth-update.pending. Do not remove the lock file during operation. Refresh PHP OPcache if required. Test OAuth and MCP.
- If unsure, keep the service offline and restore verified code. Do not restore an old token database without assessing the risk of reviving revoked tokens.

The updater does not alter NPM/Web Station rules. Data-directory protection and valid TLS access to GitHub remain prerequisites. Do not grant PHP-FPM write access to unrelated public directories.

## Upgrade v0.5.4 → v0.5.5

Restart PHP workers, verify installed version and core_getAccessStatus. Check navigation and MIME diagnostics. On DSM with blocked automatic writes use [manual preview](MEDIA.md). Code rollback does not revert MIME mappings or token state; restore configuration separately from verified backup. Limits are unchanged.

## Upgrade v0.5.5 → v0.5.6

Restart PHP workers after installation. Verify manual preview on DSM, including PHP-reported 0777. Compare both SHA-256 hashes before manual editing. Automatic writes under these modes remain denied; code rollback does not change MIME configuration or ACLs. Limits unchanged. See [attachment management](MEDIA.md).

## Upgrade v0.5.6 → v0.6.0

Disk streaming defaults to off. Restart PHP, verify status, opt in only deliberately. Test 32 MiB before higher limits. Code rollback/lower limits do not delete attachments, but large files may require native management. [Transfer limits](MEDIA.md).

## Upgrade v0.6.0 → v0.6.1

Existing stream settings remain. Opt-in mode now includes 3MF, subject to expanded ZIP/XML bounds; off mode unchanged. Restart PHP and check diagnostics and transfer. On rollback large 3MF may need native management. See [3MF limits](MEDIA.md).

## Upgrade v0.6.1 → v0.6.2

Page deletion remains disabled after upgrade. Existing OAuth tokens do not gain the new scope. If deletion is needed, review references and history, enter exact allowed IDs in administration, save (revokes tokens), and grant new OAuth consent. Verify `page_delete_configured` and `page_delete_authorized` through `core_getAccessStatus` and test a disposable page. Before rolling back disable deletion and revoke tokens; rolling back code does not restore deleted pages. Historical revisions remain. [Procedure](CHATGPT.md).

## Upgrade v0.6.2 → v0.6.3

Guard and internal intent changes require the usual drain and PHP worker restart. Preserve existing media-lock inode/ACL, settings and data. Check version, wait limits, 3MF upload and concurrent web navigation. Code rollback supported; do not change lock file or media history. Page deletion remains opt-in as in v0.6.2.

## Upgrade v0.6.3 → v0.6.4

Existing configuration and permissions remain unchanged. Explicitly opt in to wiki-wide deletion by entering `*` alone in both the writable page list and the separate deletion list. Saving revokes tokens; authorize `wiki:delete` alongside `wiki:read` and `wiki:write` again. Check `page_delete_acl_all`, `page_delete_configured` and `page_delete_authorized` through `core_getAccessStatus`. ACL, concrete target ID, revision and MD5, confirmation and revision history still apply. Before rollback to v0.6.3, disable wildcard deletion or replace it with exact IDs; older versions do not support this configuration. [Procedure](CHATGPT.md).


## Upgrade v0.6.4 → v0.7.0

Back up code, data, history and OAuth state; preserve the existing lock inode and ACL. Drain/restart PHP workers after installation. Settings/scopes remain unchanged; new transfers require both media scopes and native ACL/policy. Verify inventory, audit in a test namespace, batch preflight, copy and move of disposable unreferenced files, digests and history; actual picker export requires client support. Before rollback review incomplete operations and both source/destination IDs; code rollback does not revert files or links. [Attachment management](MEDIA.md).


## Upgrade v0.7.0 → v0.7.1

Back up code, data and OAuth state; preserve guard and ACL. Drain/restart PHP workers after installation. Permissions and configuration do not change. Refresh tool discovery and run non-mutating `core_preflightMediaMove` on a fresh disposable attachment with exact revision/SHA-256; on denial inspect administrator PHP logs (reason=). Unknown syntax remains blocked; this is not automatic compatibility with all plugins. Code rollback does not overwrite attachments or history.


## Upgrade v0.7.1 → v0.7.2

The reviewed WRAP 2026-06-02 exception changes neither ACL nor OAuth settings. Install only the verified ZIP and restart PHP workers. Run `core_preflightMediaMove` on a fresh disposable copy; inspect PHP logs if another blocker appears. Do not weaken protections or reuse a test filename already recorded on wiki pages. Modified WRAP versions require renewed review.


## Upgrade v0.7.2 → v0.7.3

The deleted media history fix changes neither OAuth nor ACL. After installation, check `core_getAccessStatus` (native_deleted_media_history_available), history of the previously deleted test source, and its archived revision/digest. No new authorization is needed.

## Upgrade v0.7.3 → v0.8.0

Monitoring uses the existing protected state directory; no OAuth database migration or reconsent is intended. Back up private state before deployment. Rollback retains monitoring files in state_dir, where older code does not manage them; removal is an administrator task. See [Monitoring](MONITORING.en.md).

### Planned major dependency transition

The native DokuWiki installer overlays files and does not remove obsolete files without deleted.files. Older updaters correctly reject an unexpected tree. The planned bridge retains PSR-7 2.x and safely prunes only obsolete vendor files matching the verified backup. Any other difference triggers rollback. Direct upgrades to PSR-7 3.x from old updaters are not supported or verified yet. Both the bridge and subsequent release require migration tests before deployment. Keep traffic drained until all PHP workers restart and acceptance passes.

## Upgrade v0.8.0 → v0.8.1

This compatible bridge retains PSR-7 2.13.6 and locks all 17 production packages. Back up code, configuration, data and private OAuth state. Use only the published v0.8.1 ZIP with verified SHA-256; if unavailable, do not install a candidate or source ZIP. Drain MCP traffic during the update, restart all PHP workers and verify version, OAuth state, reads, permissions and diagnostics. Rollback verifies the exact previous code tree. PSR-7 3.x is not included; its actual migration and rollback require separate validation. This bridge is not an independent security audit or v1.0.0.

## Upgrade v0.8.1 → v0.8.2 (PSR-7 3.6.0)

Server plugin v0.8.1 is the required compatible bridge for the built-in updater. From an older release, explicitly select v0.8.1, verify the published ZIP and SHA-256 (857cac0505ce3571dd50a17f55d2d41910c93617332ccd29b8a92f971b0bfe7a), restart all PHP workers and validate operation first. Direct upgrades from older updaters to v0.8.2 are unsupported. PR #46 CI confirmed rejection of the direct upgrade from v0.8.0, exact restoration of the previous tree, successful migration from published v0.8.1 to PSR-7 3.6.0, removal of five obsolete vendor files, rollback and repeated upgrade. The final v0.8.2 candidate requires its own CI. Back up code, configuration, wiki data and private OAuth state; use only the published v0.8.2 ZIP and its SHA-256. If unavailable, do not install a development candidate. Drain traffic, update, restart all PHP workers and verify version, OAuth, ACL, reads, attachments and monitoring. On failure use the verified rollback and restart PHP again. v0.8.2 publication CI and basic non-destructive production acceptance passed (2026-12-03). Full transfer/load acceptance, installed-file hashes and worker restart remain open. See [readiness](RELEASE_READINESS.en.md).

## Candidate v1.0.0-rc.1 (isolated testing only)

Stable v0.8.2 rejects `-rc.N` versions in its built-in updater. The candidate is never automatically offered to production. In an isolated test copy without production data or tokens, verify the explicitly authorized prerelease ZIP and SHA-256, drain traffic and stop all PHP workers, back up code, conf/data and private OAuth state. Replace the entire plugin directory using the verified package (not an overlay; private state must remain outside it), verify the manifest, restart and validate OAuth, ACL, guard, reads and media. To return, stop workers and restore the exact backed-up v0.8.2 code tree; do not restore stale token state without separate review. The new updater accepts strict `-rc.N` only with explicit selection and correct prerelease metadata; automatic discovery omits RCs. Independent audit and actual operational acceptance remain open. Test environments only.

## Upgrade from v0.8.2 or v1.0.0-rc.1 to stable v1.0.0

[v1.0.0](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v1.0.0) is publicly released as stable on 2026-12-07. Use `mcpoauth-v1.0.0.zip` (923443 bytes, SHA-256 `156434385df23c10d7374a26ec19ce96636dec41c207860c1517e58a939c77fa`) and the published checksum. CI verified repeated native upgrades and exact rollback from published v0.8.2 and RC1 using the original installer. Older versions must follow the migration bridges above. From RC1 select the numeric stable target 1.0.0, not another prerelease.

1. Verify the tag and both assets; back up code, wiki data, configuration and consistent private OAuth state.
2. Drain traffic and use the supported updater as documented above; never install an automatic source archive or overlay live code. Anonymous GitHub API denial is not proof of no update; verify the public release and use the verified offline procedure if necessary.
3. Restart PHP workers and validate version, identity, scopes, ACL, guard, authorized operations and monitoring. On failure restore the exact code backup and repeat the checks; do not automatically restore stale token state.

Basic live v1.0.0 checks passed following maintainer deployment. Anonymous updater transport, full real-host restore, client transfers and independent audit remain open. See [acceptance status](RELEASE_READINESS.en.md).
