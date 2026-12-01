# In-wiki updates (v0.2.3)

[Čeština](AKTUALIZACE.cs.md) | **English**

[Home](../README.en.md) · [Setup](SETUP.md) · [Migration](MIGRATION.md)

## First installation of the updater

First install v0.2.3 or newer through the standard Extension Manager using a verified release ZIP. Earlier releases do not contain the updater. On Synology verify the Zip extension (ZipArchive) in the PHP-FPM Web Station profile; manual updates remain available without it. Installation and code backups require a valid protected OAuth storage configuration. PHP must be able to write to the conf and plugin directories. Git-managed and symlink-based installations are not supported.

## Check and install

1. In Administration → MCP OAuth, open Plugin updates and click Check for updates.
2. The installed version and highest eligible version from the latest 30 releases of Boym323/dokuwiki-mcp-oauth are displayed. Prereleases are included and labelled; drafts are excluded. Versions are compared semantically, not by date.
3. Review the changes, make a complete consistent wiki backup and stop active MCP requests. Confirm the installation. Unattended updates are not performed.
4. The plugin rechecks the selected release, downloads only its specific release ZIP and corresponding SHA-256 file, validates size, hash, archive structure and version. If GitHub provides an asset digest, it also verifies that digest. It backs up code and uses the native DokuWiki installer.
5. Reload the admin page and verify OAuth metadata, reads, token renewal and restricted writes if enabled. OAuth configuration, keys, database and wiki data are not part of the update.

SHA-256 from the same GitHub release protects against corruption and mismatched files; it is not an independent digital signature. You trust the project maintainer and GitHub. Test preview releases on an isolated copy first.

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
