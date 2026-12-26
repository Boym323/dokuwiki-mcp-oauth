# Changelog – DokuWiki MCP OAuth

[Čeština](CHANGELOG.md) | **English**

[Home](../README.en.md) · [GitHub Releases](https://github.com/Boym323/dokuwiki-mcp-oauth/releases)

Notable changes are listed newest first. Version numbers follow semantic versioning. The dates below identify the corresponding code merges into main; they do not establish that an installation ZIP is available. Versions through v0.2.8 were previews; v0.3.0 is the first stable release. Passing CI does not replace verification of the actual ChatGPT client, hosting environment or independent security review.

## Unreleased

## v1.0.2 – 2026-12-15

- CI: all four workflows pin `shivammathur/setup-php` to the verified upstream v2.41.0 commit (`c91f2a269170e088f7ac26baf75b2ed61772ce8a`). The action adds PHP 8.6 support and now updates PHP to the latest available patch release by default; the explicitly configured matrix lines remain 8.4 and 8.5.

- Updated `guzzlehttp/psr7` from 3.6.0 to 3.7.0. Adds URL userinfo redaction in exception messages and stack traces, plus stream fixes; recorded in PR #98.

- PRs #96–#99 are merged; main `5c06e52f` passed the PHP compatibility and validation workflows (2026-12-26). The publish workflow completed without a release because the exact authorization marker is absent. v1.0.2 has not been published or deployed. G1 independent audit, effective GitHub protection, live acceptance and distribution decisions remain open.

- #77: Signature proof on the actual original CI artifact and its exact identity, using an ephemeral key and negative tests; no production signing, publication or trust-policy change.

- #79: Second small refactoring step: extract page mutation responses from the dispatcher, preserving ACL, scope, preconditions, message text and no replay. Contract tests and relative no-I/O microbenchmark.

- #75: Extend documented Nginx rate-profile testing to real DokuWiki/PHP-FPM (consent, refresh, attachment, 401/429, recovery); no production configuration change.

- #73: Successful OAuth exchanges remove up to 256 expired records in the same transaction, creating an expiry index on existing SQLite databases. Unexpired revoked tokens remain available for replay detection. Added migration, bounded cleanup and rollback regression tests; individual and integrated CI #92 PASS.

- #76: Separate best-effort counters for rejected Host/Origin, MCP tokens, OAuth token exchanges and consent sessions/forms. Fixed categories without sensitive data; independent daily cap, shared retention and admin display. Regression tests added; individual and integrated CI #92 PASS.

- #72: Page write confirmation now requires exact expected normalized text and native MD5, with a revision recheck after read-back. Ambiguous mutations are never retried automatically; positive and negative integration tests added. Individual and integrated CI #92 PASS.

- #75: Optional Nginx profile with separate and aggregate OAuth/MCP limits, 429 and Retry-After; isolated test uses documented configuration. Production capacity and actual proxy profile require verification.

- #74: Extended isolated four-worker FPM test with controlled native RPC delay, 503 outage, recovery, latency and available RSS sampling. Documented capacity limitations; production acceptance remains open.

- #77: Proposed independent manifest signature and offline proof with temporary keys, identity, integrity and explicit rollback checks. No production updater or distribution-policy change; approval and integration remain open.

- #78: Explicit request-admission revocation boundary, administrator warning and isolated concurrency tests for revocation, refresh, native ACL and media-policy changes. No authorization expansion or claim of atomic cancellation of admitted operations.

- #79: First incremental extraction of the MCP resource registry from the dispatcher, preserving authorization, URI, CSP and exact responses; added contract tests. No public API change.
- #79: Extracted media inventory and search responses. Preserved native ACL filtering, namespace/depth, sorting, pagination and `media_guard_busy` propagation; added contract tests.

- #80: Monotonic reference-scan deadline and isolated benchmark with 100/500/5001 additional hidden pages, oversized-content rejection and recovery. Existing limits and full scan retained; index optimization not approved.

- #71: Automatic compatibility exception requires effective main protection (PR, no force push/deletion) and strict current checks for all nine CI jobs; corrected recommended check names and added negative tests. Actual GitHub settings remain unchanged.

## v1.0.1 – 2026-12-09

- Second live promotion attempt in PR #68 reached PR evidence artifact download; GitHub rejected octet-stream on the Actions ZIP endpoint (HTTP 415). Separate Accept media types for Actions ZIP and release assets, add a download timeout and rehearse the same publisher verifier in mandatory read-only artifact_roundtrip CI, including source bytes and equality of both download transports. No authorization or integrity check weakened; new rehearsal pending.

- Fix first live promotion attempt in PR #67: v2 authorization binds both successful PR CI run IDs; direct identity, completion before merge and SHA-256 verification of the tested PR tree manifest. Contradictory associations or trees are rejected; compare immutable draft asset properties rather than mutable download counters. New live rehearsal pending.

- Restore automatic ordinary release publication after explicit owner authorization: exact squash merge approval marker, PR/version/head binding, tree equality, successful PR and main CI, original artifact, SHA-256, verified draft and publication of its exact ID. An ordinary merge without the marker publishes nothing. No automatic installation or asset overwrite. Live publication rehearsal is pending.

- Owner-approved automatic publication for the narrow compatibility patch only: exact published baseline, empty Unreleased, automatic patch increment, synchronized metadata and bilingual changelogs, exact squash provenance, required PR/main CI (dispatch missing runs), immediate published predecessor migration and original artifact with source tree, SHA-256 and draft roundtrip checks. Publish only the exact verified draft ID; no overwrite, rebuild or deployment. Other releases remain manual. Automatic publication and new CI are unverified.

- Owner-approved automatic compatibility approval: only exact VERSION-label changes in original upstream source and installer, pinned predecessor, next patch letter in the same family, exact generated PR, successful required CI and enforced strict branch rules. Separate read-only comparison, no review/protection bypass, no automatic release or installation. Functional changes require maintainer review. Negative regressions added; actual automatic merge and new CI remain unverified.

- Pin the original Mort d SHA-256 from the official GitHub API (discover CI 48387751235, asset 849850335, 4168460 bytes): `7fcbffd115f53155525f243e591b492198df47c7244fc67a47cbe767e4a608b1`. Daily checks verify unchanged pinned release identity without repeating the full matrix; manual/PR runs retain it. Integration results for the new head are pending.

- Original upstream installer: tag/commit identity, GitHub SHA-256 and size, safe extraction, actual live fixture version. Latest reviewed release on PHP 8.4/8.5 replaces reconstructed Mort d; original Mort c and historical migration tests remain. Daily latest official release check tests both PHP versions in read-only jobs, with a temporary gate only in the test checkout; a separate trusted main job may create a draft compatibility PR with exact commit/digest after PASS, never merge or publish. Missing digest, error or changed metadata block the proposal. GitHub API digest is not an independent signature. Negative archive/registry tests added; new CI and practical draft PR rehearsal not yet evidenced.

- Add direct migration and repeated rollback between the original published v1.0.0 and the candidate on the reviewed Mort c fixture; add syntax checks and invalid-input rejection for the draft staging script. CI results pending.

- Generic manual `prepare-stable-draft.yml` verifies both successful CI runs on exact current main, original artifact, SHA-256, manifest and release notes; derives the tag from VERSION, never rebuilds or publishes. Existing tags/releases, ambiguous API results or unsuccessful CI block staging. Daily read-only upstream surveillance checks identity and fail-closed behavior; new versions are flagged for review, never automatically authorized. CI, review, actual draft staging and publication are not yet evidenced.

- Generic build and manifest derive the version from VERSION; historical installers and metadata-only fixture stay pinned. A central exact-version registry records reviewed upstream commits. A separate Mort d CI profile reconstructs the reviewed exact upstream delta on the pinned c archive, not the original d archive. CI results are not yet evidenced.

- Fix media regression after upgrading DokuWiki to Mort d (target release 1.0.1): add exact `Release 2026-07-14d "Mort"` to the allowlist. [Upstream c→d comparison](https://github.com/dokuwiki/dokuwiki/compare/release-2026-07-14c...release-2026-07-14d) changes only VERSION and date handling in doku.php. Unknown-version and debug-logging checks, ACL and guard remain unchanged. Positive and negative contract regressions added; CI, Mort d integration verification, independent review and publication not yet evidenced.

- CI/CD (PR #64): restore manual draft staging from the immutable original artifact; PR and main CI passed all seven jobs. No automatic publication or schedule; the earlier workflow successfully staged the draft, published by the maintainer on 2026-12-07. A separate documentation PR synchronizes public guides with the actual release without altering the tag, installer or runtime.

## v1.0.0 – 2026-12-04

- **Publication on 2026-12-07:** [stable Latest v1.0.0](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v1.0.0), commit `db09e634ea2d13685765e2193cce1e02f54941d0`, ZIP SHA-256 `156434385df23c10d7374a26ec19ce96636dec41c207860c1517e58a939c77fa`, final PHP/E2E CI all seven jobs passed. Entries below are historical development notes, not current pending CI status. Full acceptance and distribution rights remain open; see [acceptance status](RELEASE_READINESS.en.md).

- L-01 retest: the private deleted-attachment history fallback preserves confirmed `media_guard_busy` when shared-to-exclusive lock conversion fails; other errors remain generic. Add a focused integration regression for HTTP 503, Retry-After, monitoring, unchanged data and reading after lock release. Fresh CI pending; no permission or write-retry changes.

- Static-review remediation (PR #61): read tools consistently signal confirmed `media_guard_busy` with HTTP 503 and Retry-After, including late contention and monitoring. The CLI guard reports an error to STDERR and exits 1; the same-filesystem check precedes preflight and archival without weakening atomic writes.

- Extend regressions with actual HTTPS retrieval of published v0.8.2 and a bounded four-worker portable FPM read/write profile. Final PR #61 passed 14/14 push/PR jobs; the first main run after merge failed in the live HTTPS probe (`update_api_denied`), while the other three E2E legs and PHP matrix passed. This is not a full network install, concurrent large-stream profile or DSM acceptance. The RAR network matrix, independent audit and actual client remain open. The final candidate requires fresh verification; no release/deployment.

- CI: separate actual HTTPS ZIP and sidecar retrieval through the production downloader from anonymous GitHub API availability. The mandatory test uses authenticated, already verified CI metadata and checks the exact tag, digest and size; without this fixture the separate full anonymous test still fails on denial. Both the first main run and its retry after PR #61 failed with `update_api_denied`; fresh CI is pending. Exact-candidate anonymous network acceptance remains open and is not established by green CI. Runtime and security checks unchanged.

- Numeric 1.0.0 candidate for isolated acceptance only: build the exact CI ZIP before E2E, validate SHA-256 and source commit/tree manifest, repeat native upgrade and exact rollback from published v0.8.2 and RC1 using the actual package and retain the original metadata-only fixture. Preserve existing CI and licence checks; retire the RC publication job, leave stable publication and scheduling disabled. Fresh CI and independent audit pending. Not a release or production deployment.

- Pin every external GitHub Action in both workflows to the exact 40-character SHA used by successful PR #59 runs at previous head `fc5e77a`: checkout v7, setup-php v2, upload-artifact v7 and download-artifact v8. Preserve inputs, permissions, tests and publication conditions. This is not a tool upgrade or a comprehensive supply-chain audit. Final PR #59 head `511afcf` passed all 14 required push/PR jobs; PR merged.

- Following owner approval, prepare GPL-2.0-only for project-owned code, identical complete GPLv2 text in the repository and installer `docs/`, Composer metadata and an inventory of 17 original vendor notices checked at pinned upstream revisions. CI checks the inventory against the lockfile and unchanged notices in the built ZIP. Preserve existing updater allowlist and third-party licences. Code/artwork provenance and distribution-rights review remain release conditions; both PHP and E2E workflows passed on previous head `fc5e77a`, including licence notices in the built ZIP and artifact roundtrip (CI 47409552532/47409552509/47409564149/47409564151).

- Align current compatibility and v1.0.0 gate evidence after PR #58; prepare independent audit scope and licence inventory. No runtime, licence, VERSION or publication mechanism change, and no claim of completed independent audit.

- PCAPNG validation now accepts hosts where libmagic reports `application/octet-stream` when the explicit native MIME mapping is configured; content remains constrained by PCAPNG header checks. Regression coverage includes inline and streamed validation.

- Debian 13 / PHP 8.4 acceptance observed 3.55% dropped audit records with eight concurrent writers under the former 5 ms budget. Increased the bounded non-blocking retry to 20 ms. The subsequent hosted HTTPS E2E profile at 1/4/8 clients accepted all expected audit reads (24/96/192), with no unexpected errors; direct load reruns accepted 250/250, 1000/1000 and 1999/2000. record() p95 varied up to 7.814 ms on reruns, so 5 ms is not guaranteed. PR #57 and subsequent main CI PASS.


- CI: verify the actual published RC1 (tag, size, both pinned SHA-256 digests, downloaded ZIP and checksum), native update and repeated rollback from both published 0.8.2 and RC1 to a disposable numeric 1.0.0 fixture with version metadata changes only. No stable release, production deployment or runtime code change; PR #56 and subsequent main CI PASS.

- Isolate RC transaction backup metadata from historical numeric migrations; archive the backup after stopping PHP, verify unchanged OAuth state and retain all existing security and migration tests. CI 47317982501 failed with `update_backup` at 0.3.0 → 0.3.1; fix verified in final CI and RC1 publication.

## v1.0.0-rc.1 – 2026-12-04

- Preliminary v1.0.0-rc.1 for isolated acceptance only, not a stable release. Strict RC format, explicit RC selection in the new updater, no automatic RC offering, transition and restoration checks. Publish only by separately authorized manual CI dispatch as a prerelease; scheduled stable publication disabled. Published v0.8.2 remains the stable baseline. Independent audit, actual client transfers, host load/restore and licence remain open.

- v1.0.0 stabilization: a fourth mandatory E2E leg retains the complete Nginx/FPM suite with OPcache enabled and adds a direct Apache TLS probe with separate UID, OAuth, ACL and private-path checks. CI pending; not full Apache E2E or production hosting.

- v1.0.0 stabilization: third full E2E leg using actual Nginx + PHP-FPM 8.4, SAPI and restart checks, direct private-path denial in the isolated backend. Pin verified Mort c and v0.8.2 archive SHA-256 values; no production change.

- CI checks required community files, local links and images, packaged documentation links, both API tables against the contract, and both changelogs for test, workflow and native entry-point changes.

- Align public documentation after v0.8.2 and PR #51; add governance, architecture, MCP contract, compatibility, testing, release procedure, threat model and roadmap. No server API changes.

- v1.0.0 stabilization: full PHP 8.4/8.5 E2E matrix, pinned upstream MCP and mixed HTTPS load with 1/4/8 MCP clients plus HTML reads, monitoring on/off comparison, ACL/data integrity and audit loss checks. Verify published v0.8.2 in CI; no new release.

## v0.8.2 – 2026-12-03

- Verified migration from published v0.8.1, removal of five obsolete vendor files, exact restoration of the previous tree on rollback and repeated upgrade. Direct upgrades from v0.8.0 to v0.8.2 remain unsupported; use the v0.8.1 bridge.

- Update PSR-7 to 3.6.0 with a verified lockfile. Require published v0.8.1 as the transition bridge; CI covers actual vendor changes, direct upgrade denial by the old updater and exact rollback.

## v0.8.1 – 2026-12-03

- Update CI tools checkout v7, upload-artifact v7 and download-artifact v8; validate ZIP transfer and SHA-256 without publishing in PRs.
- Migration regression from the published v0.8.0 to v0.8.1 candidate, rollback and repeated upgrade. PSR-7 3.x is not included in this release.

- Track verified Composer lockfile with the compatible PSR-7 2.13.6 dependency set and enforce unchanged locked installs in CI.

- Prepare a safe dependency transition: prune only obsolete vendor files matching the verified backup after native installation; retain exact package verification and rollback. Keep PSR-7 2.x for a compatible bridge.

- Bounded audit lock retry (5 ms intended wait budget, non-blocking flock), persistent-lock regression test and p50/p95/p99/max measurements for 1, 4 and 8 writers. ACL, OAuth and media guard remain unchanged.

- Add community files, issue/PR templates, CODEOWNERS, weekly Dependabot configuration and a public documentation index; repository settings documented as proposals, licence pending.

- Freeze baseline tool names and grant contract for all 32 combinations; v1.0.0 release gates, risk register and responsible vulnerability reporting guidance.

- v1.0.0 preparation: isolate interrupted audit lines, multiprocess monitoring test, separate PHP 8.4/8.5 unit/library compatibility matrix, and actual offline wiki backup/restore in the integration fixture.

## v0.8.0 – 2026-12-03

- Measure accepted media bytes, verified exports, native exclusive lock wait/hold and upstream conflicts; admin retention setting does not revoke OAuth.

- First iteration of authenticated MCP monitoring: bounded metadata audit, JSON byte counts, latency, error responses and diagnostics summary. Retention in private configuration; no payloads or secrets.
- [Monitoring and diagnostics](MONITORING.en.md).

## v0.7.3 – 2026-12-03

- Fix archived media history after deletion or move: guarded native fallback for absent current IDs, with identity, READ ACL, path and resource checks; no changelog writes or personal metadata. Existing live-file history behavior is unchanged.
- Regression tests for actual move, offsets, revoked ACL, and upgrade/rollback from published v0.7.2.

## v0.7.2 – 2026-12-03

- Reference scans accept only reviewed structural instructions of WRAP 2026-06-02 (pinned upstream commit and actual PHP source SHA-256). Nested content and unknown plugins remain checked; modified WRAP code stays blocked.

## v0.7.1 – 2026-12-03

- Non-mutating `core_preflightMediaMove` and categorized reference-scan blockers in server logs; no hidden page names or content in MCP responses. Unknown syntax, ACL and history protections retained; deadline checked after parsing a page as well.

## v0.7.0 – 2026-12-03

- Private picker export up to 4 MiB with native guard and sufficient memory in both PHP workers; native actual-byte cap and SHA-256, original 1 MiB path retained.
- Native destination preflight, optional strict batch preflight, safe same-extension copy and explicit non-atomic move/rename with source revision and SHA-256 checks, no overwrite, reference checks and retained source history on deletion. 32 MiB cap subject to format, excluding 3MF.
- Read-only attachment inventory by namespace and extension; bounded SHA-256 audit of explicitly selected files and counts of visible indexed references with native ACL. Native digest cap for audits, partial results and stop on busy; no automatic deletion. Append up to 10 attachment links at once.

## v0.6.4 – 2026-12-03

- Optional wiki-wide page deletion: `*` alone in `delete_pages` only with wiki-wide writes (`write_pages=['*']`). Default deny, independent OAuth scope and revocation on policy changes, exact individual target IDs, native ACL, preconditions, visible indexed backlinks and history unchanged. New `page_delete_acl_all` diagnostic flag; no bulk deletion or implicit enablement on upgrade.

## v0.6.3 – 2026-12-03

- Shorter exclusive media guard: streamed 3MF upload/replace performs expensive ZIP/XML validation in private proxy staging; the one-time native intent carries a size/SHA-256/MIME-bound receipt. Native claim rechecks hash, current MIME policy, identity, ACL, revision and safe save. Restore and other operations retain existing validation. Shared acquisition waits approximately 750 ms, exclusive conversion 1500 ms; restore shared coordination on failed conversion. Retry acquisition only, never ambiguous writes. Friendly HTTP 503 for HTML GET/HEAD; API JSON and Retry-After 5 retained. Wait limits in diagnostics and guard/validation timing in logs without payloads or URLs.

## v0.6.2 – 2026-12-03

- explicit `core_deletePage`, disabled by default, exact administrator-approved IDs, independent `wiki:delete` OAuth scope, native ACL, preconditions, visible indexed backlinks and historical revision verification; ordinary blank writes remain denied. Not secure erasure.

## v0.6.1 – 2026-12-03

- Disk import and restore of 3MF when streaming is enabled: validate the original private ZIP without extraction; preflight central directory (max 4096 entries, 8 MiB), STORE/DEFLATE only, no encryption, max 512 MiB expanded model, 768 MiB total, 32 MiB other member, 256 KiB required metadata, max 200:1 ratio (exception up to 1 MiB), actual size and CRC by chunks. PHP 8.4 XMLReader::fromStream, no DTD/entities/external relationships, bounded time/depth/node count; required 3D/3dmodel.model and OPC content type/relationship. Original bytes and slicer metadata preserved. Not complete 3MF spec validation or malware scanning. Legacy mode and other types unchanged.

## v0.6.0 – 2026-12-03

- Opt-in disk transfer for selected binary attachments with private nonce staging, incremental SHA-256, concurrency and size/disk checks, native ACL and revisions. Default mode unchanged. Configurable 32–512 MiB and per-phase 25–180 s timeout. Large text, Office, images and ASCII STL beyond legacy limits are not supported in this iteration. Export and inline limits unchanged. Actual client/DSM limits require measurement.

## v0.5.6 – 2026-12-03

- Fix manual MIME preview on DSM, where PHP can report 0777 while root reports 0770. Write security rules are unchanged; manual preview checks regular single-link files, bounds, consistency and hashes of both sources, without granting write permission. Effective ACL interpretation and automatic DSM ACL preservation remain unverified. Collapsed groups, default missing-only filter, primary action at top, shorter navigation and stable MIME table columns.

## v0.5.5 – 2026-12-02

- Responsive administration dashboard, section navigation, MIME groups and filter. File/mode/UID/GID and specific blocking reason diagnostics. Manual preview for DSM and other ACL hosts without permission changes; automatic replacement preserving extended DSM ACLs remains unverified, automatic-write protections unchanged. Limits unchanged.
- Aligned Czech/English installation and operations guides, separated media development history, new English MIME guide and automated documentation checks.

## v0.5.4 – 2026-12-02

- Native MIME management: catalog table, select individual or all non-ready formats, exact change preview, explicit confirmation, private backup, atomic write to standard mime.local.conf only and fresh readback. Preserves unrelated mappings, rejects stale previews, nonstandard cascades and unsafe files. No automatic enablement on upgrade or token changes. UI explains the global native DokuWiki effect.

- Administration review: neutral installed-version label, local configuration and limit overview, navigation and separated settings and sensitive token forms; corrected ACL, guard and PHP restart guidance. No stale configuration form after code replacement. Administrator session, CSRF and explicit confirmation protections remain. Production verification pending.

## v0.5.3 – 2026-12-02

- Expanded technical attachment catalog for configuration, exports, logs, macro-free office documents, 3D models, archives, SQLite databases, packet captures and known RouterOS backup headers. New MIME readiness diagnostics in admin and core_getAccessStatus; local MIME configuration remains an independent requirement. New types are download-only, never executed or extracted; structured types and binary signatures are checked, not malware-scanned or verified restorable. Compound tar.gz/tar.bz2/tar.xz supported. Development only, no production verification yet.

## v0.5.2 – 2026-12-02

- Optional attachment writes governed by native ACL without an ID list (`media_write_acl_all=true`), disabled by default. Explicit administrator activation revokes tokens and changes the epoch; exact IDs remain an optional mode. Format, ACL, guard, revision, integrity and reference checks remain. Before rollback to 0.5.1 disable this mode and configure exact IDs or disable imports. Production verification pending.

## v0.5.1 – 2026-12-02

### Attachment usability – first iteration
- core_uploadMediaFiles: 1–3 ChatGPT files paired with explicit media_ids by array order, max 8 MiB each, preflight all exact destination IDs and origins. Each transfer uses existing native intent, ACL and guard; never overwrites. Non-atomic batch, stops on first unconfirmed item, retains confirmed files, skips remaining items. Re-read before retrying.
- core_appendMediaLinks: append 1–3 existing readable media links to an existing page, wiki:read + wiki:write + wiki:media:read, native ACL and expected revision/MD5, generated links only, no arbitrary wiki text. Does not change media ACL; page readers may see filenames. Media checks and page write are not atomic. The first iteration passed 595 PASS log entries (CI 46952359065); the complete candidate and live ChatGPT array fileParams require further verification. Publication requires full CI including migration from published v0.5.0 and rollback. Added: private picker export to ChatGPT (1 MiB, media-read ACL, component SHA-256 verification, explicit consent and library save request; actual client support must be verified), grouped admin overview of saved exact destinations without widening permissions. PDF, ZIP and selected images up to 12 MiB only with a finite PHP memory_limit and at least 192 MiB remaining process budget; otherwise 8 MiB, other formats 8 MiB. Not streaming or a host memory guarantee. After rollback to v0.5.0, files above 8 MiB may require native media management. Exact decoded Base64 size is checked in the native intent before decoding; boundary tests added.

## v0.5.0 – 2026-12-02

### CI/CD resilience
- Scheduled recovery checks the exact configured stable tag on main twice per hour to address observed missing automatic push runs. Only confirmed release absence triggers full CI; existing assets are never replaced, and malformed responses or API failures stop recovery. Publication also verifies the current main commit. No additional secret is required. Actual scheduled execution has not yet been verified.

### Updater security
- After native installation the complete file tree must match the verified ZIP manifest, except the root `manager.dat` generated by Extension Manager. Unexpected or obsolete files cause rejection and rollback; files in the prior installation are not silently deleted. Added unit tests and an integration scenario for a successful native copy with an unexpected file. CI verification is pending.
- Migration from the published v0.4.8 (pinned SHA-256), rollback and OAuth state preservation are included in integration coverage. Only successful main-branch CI may publish the stable release, after a push or an explicit manual dispatch with publishing selected; manual runs default to verification only. Production upload, replace, restore, revision-conflict and disallowed-ID tests were performed on v0.4.8, not v0.5.0. Restarting PHP after installation remains mandatory.

## v0.4.8 – 2026-12-02

### Discovery compatibility with legacy OAuth tokens
- v0.4.7 required wiki:media:read for listing and reading the static picker HTML template even though discovery already advertised it. This can prevent app refresh before the new scope is granted. v0.4.8 allows a verified wiki:read token to list/read only this fixed static template; it contains no wiki data, secrets or per-user configuration. Media reads/writes, opening the picker and its RPCs retain their original scope requirements. Arbitrary URIs remain denied; when binary support is disabled the resource list is empty.
- Tests cover initialize/tools/list/resources/list/resources/read with base-only and real migrated legacy tokens, plus denial of media data reads and writes without the required grant. The specific client refresh failure is not yet confirmed by client logs.

### Direct release-tag lookup and installation
- Automatic discovery checks the release list plus at most one next patch tag based on the higher of the installed and listed versions. Handles the observed GitHub list/detail inconsistency without unbounded tag probing. Explicit newer-version lookup in the admin UI bypasses the list entirely.
- Installation revalidates the exact tag and confirmed metadata (version, name, size, digest and preview flag), rather than requiring it to remain highest in the list. Explicit administrator consent, CSRF, locks, limits, TLS, ZIP/SHA-256 verification, transactional backup and rollback remain. No arbitrary URLs or install-based downgrades.
- Displays discovery source and distinguishes missing tag, invalid release metadata, API denial/rate limit and server failure. HTTP 404 means absence only for exact tag lookup.
- Tests cover stale release lists, exact-tag lookup, error handling, changed confirmation metadata, and upgrades/rollback from published v0.4.6 and v0.4.7. Includes v0.4.7 OAuth fixes. Preview; existing older updaters lack this feature and may need a one-time verified upgrade.

## v0.4.7 – 2026-12-02

### OAuth discovery and independent media read
- New wiki:media:read scope; wiki:read remains mandatory for all tools but no longer includes media reads. Existing tokens retain explicitly granted scopes; media reading requires new consent, with no silent privilege expansion.
- Authenticated discovery describes administrator-configured capabilities rather than already-granted scopes. Per-tool securitySchemes and metadata mirror; missing scopes return MCP mcp/www_authenticate requesting existing grants plus the required scope. Calls without required scopes are denied before upstream dispatch or download. ACL, media guard, exact IDs and network constraints unchanged.
- New core_getAccessStatus returns actual granted/configured scopes, version and guard/native-method/import readiness flags without credentials, paths or specific IDs.
- Tests of all 16 scope combinations, OAuth step-up, explicit consent, no side effects on denial, upgrade from published v0.4.6 and rollback. Preview; actual ChatGPT client remains to be verified.

## v0.4.6 – 2026-12-02

### Guard permissions on ACL-enabled hosting
- Explicitly chmod newly created files to 0600 and verify inode identity before and after chmod rather than relying solely on umask. Never replace or repair an existing coordination lock online.
- Admin diagnostics distinguish presence, mode, regular file, link count, empty file, writability and verifiable ownership without exposing paths or contents. Recovery limited to an empty regular single-link marker owned by the verified PHP user when no lock exists and media writes are disabled. Other invalid states remain blocked.
- Linux inherited default ACL reproduction and regression tests for recoverable marker and symlink/hardlink denial, upgrade from published v0.4.5. Preview. Actual DSM failure cause remains unverified.

## v0.4.5 – 2026-12-02

### Media guard preparation from administration
- Two-stage preparation: administrator with CSRF and explicit confirmation creates a new stable 0600 lock and pending marker without SSH. Media writes and digests remain disabled until explicit confirmation of full PHP worker drain/restart and successful exclusive locking. Plugin cannot independently prove restart; never replaces existing paths or changes their permissions. Failure stays blocked; preparation is retryable.
- Specific Czech and English media policy errors, updates/rollback blocked during preparation. Existing valid manually prepared locks retained; regular file, 0600, single hardlink and owner checks where POSIX is available. Preparation does not alter OAuth configuration or enable writes. Activation requires administrator confirmation, not guessed worker state.
- Integration tests for admin/CSRF/retry/pending gate/actual restart/concurrency/subsequent authorized upload, upgrade from published v0.4.4 and rollback. Preview.

## v0.4.4 – 2026-12-02

### Optional public HTTPS imports
- Administrators may explicitly select all public HTTPS hosts instead of exact hosts. Existing configurations and default remain exact; empty exact list disables imports.
- Media scope, exact destinations, ACL, guard, revisions, MIME, SHA-256 and limits remain enforced. All IPv4 DNS answers checked, pinned IP, TLS, no proxy or redirects; explicit additional special-purpose IPv4 exclusions. Public mode increases authorized misuse risk and requires independent egress protection; switching revokes tokens and changes OAuth/intent binding.
- Admin, reauthorization, TLS import without host list, private address/redirect/size rejection tests; pinned v0.4.3 exact-mode upgrade and rollback. Preview release.

## v0.4.3 – 2026-12-02

### Real attachment handoff fix
- Production v0.4.2 diagnostics confirmed the expected object and fields but rejected the file_id format. The ID is opaque companion metadata, never used for authorization, URL construction or destination paths. Require a string of at most 8192 bytes (including empty), without relying on an undocumented provider format.
- Shared validation and diagnostics v2, unusual/long ID tests, unchanged type and size limits, OAuth, ACL, guard, HTTPS allowlist, DNS/TLS, MIME and SHA-256 checks. Actual published v0.4.2 migration and rollback tests. Preview; real import remains unconfirmed.

## v0.4.2 – 2026-12-02

### Attachment handoff diagnostics
- Separate read-only core_inspectMediaFile reports argument type, known field presence, value types and strict validation flags only. Diagnoses objects, arrays and JSON strings. Never returns values, URLs, IDs, filenames or unknown keys; never fetches or writes.
- Import and OAuth enforcement unchanged. Integration tests including migration from actual published v0.4.1 and rollback. Preview release; real fileParams rejection cause remains unconfirmed.

## v0.4.1 – 2026-12-02

### Preview attachment transport fix
- Unresolved fileParams diagnostic: a bare file ID reports status without fetching, not a URL or permission to write. Direct import still requires the complete object.
- Alternative component for choosing from ChatGPT Library or local disk uses authorized window.openai APIs and private tools without automatic fileParams conversion. Explicit destination and operation confirmation; existing allowlist, OAuth, guard, MIME and SHA-256 remain enforced. Real-client transfer and component remain unverified.
- Restricted static MCP resource, no arbitrary paths, external scripts or component network access. Diagnostic, ACL and alias import tests; publish only as pre-release after successful CI.

## v0.4.0 – 2026-12-01

### Preview (controlled deployment validation)
- After upgrade and rollback, restart all PHP workers and verify MCP discovery; CI observed intermittent previous tool sets despite verified files on disk. Added best-effort OPcache invalidation after installation; not a substitute for restart.
- Diagnostic core_probeMediaFile reports only the syntactically valid HTTPS attachment hostname and allowlist status, without DNS, fetching or writing; supports safe real-client import setup. Hidden and denied when debug logging is enabled.
- Media listing, search, metadata, history and references; inline Base64 up to 64 KiB, SHA-256 and native download link. Upload, replace, restore and delete with separate OAuth scope and exact IDs, disabled by default. Shared native request lock, native ACL, preconditions, verified archive and conservative reference checks.
- Attachment import via openai/fileParams up to 8 MiB with explicitly approved HTTPS hosts, public IPv4 validation and pinning, no redirects. Extension/MIME/content checks, private one-time intent, SHA-256, no credential or signed URL sharing. Browser download requires independent DokuWiki authorization.
- Integration tests for ACL, concurrency, CRUD, larger files and upgrade from v0.3.0 via v0.3.1. Real ChatGPT client, Synology, memory/log configuration and security review remain stable-release gates. Publish the pre-release only from main after successful CI; install v0.3.1 first. Restart PHP after installation, keep media writes disabled until environment validation. Backup and rollback are available in administration.

## v0.3.1 – 2026-12-01

### Migration bridge (candidate)
- The updater accepts exactly two future root files, action.php and remote.php. The bridge package itself does not contain them, so the v0.3.0 updater accepts it. All other ZIP security restrictions remain.
- The bridge introduces no media tools or OAuth state changes. Publish and install v0.3.1 before publishing v0.4.0; the old updater selects the highest version and could otherwise skip the bridge. Do not release until installation and rollback have been verified.

## v0.3.0 – 2026-12-01

### Stable release
- First stable release following successful live v0.2.8 validation on Synology and ChatGPT on 1 December 2026. Functional code, dependencies and storage format remain unchanged. Version, documentation and publishing workflow updated (no prerelease flag).
- Live test: non-admin MCP identity, create, read, append and update a test page, retrieve all three revisions, reject stale revision, wrong hash and blank write. Existing documentation was unchanged.
- v0.2.8 baseline: [CI run 274](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/46684316294), 160 PASS messages including Chromium, PKCE, refresh, ACL, migration and rollback. Publication of v0.3.0 requires a full CI rerun.

### Upgrade and limitations
- Upgrade via MCP OAuth administration; no new keys, client or permission configuration required. ZIP and SHA-256 are published together. Validate each deployment separately; an independent security audit has not yet been completed. Refresh, forbidden ACL and migration were separately tested in CI, not on production hosting.

## v0.2.8 – 2026-12-01

### Fixed
- Consent-page CSP `form-action` allows self and only the registered HTTPS callback origin, permitting the browser to follow the redirect after form submission. Exact callback URL, one-time consent, PKCE and ACL checks remain enforced; other responses retain their existing CSP.

### Verification and limitations
- HTTP integration checks the CSP; CI adds real Chromium with a local client on a different origin, consent submission and code exchange. This is not production ChatGPT or Safari. Live hosting still requires verification.
- Start a fresh authorization after upgrading. Existing keys and configuration remain intact.

## v0.2.7 – 2026-12-01

### Fixed
- Independent, single-use consent forms bound to the authenticated session and specific request including current configuration. Up to eight pending forms, ten-minute lifetime. Query parameter ordering does not change their meaning.
- Explicit form action uses the validated local authorization URL; session saving is checked before rendering consent and before issuing a code.

### Added
- Czech and English consent UI and distinct diagnostics for session, CSRF, expiration and changed parameters. Logs contain only fixed rejection reasons, never secrets.

### Verification and limitations
- Integration coverage for concurrent pending forms, reordered parameters, modified requests, consent replay and Czech UI. PKCE, Origin and ACL checks remain intact. The actual cause of the reported Synology access_denied is not yet confirmed; a fresh live authorization is required.
- Upgrading leaves saved keys, client and OAuth database unchanged. Start a fresh authorization after upgrading; old open forms cannot be reused.

## v0.2.6 – 2026-12-01

### Fixed
- OAuth GET navigation no longer uses the MCP-specific Origin restriction. Consent with an opaque `null` Origin still requires a valid session and request-bound one-time CSRF token. Explicit foreign origins on consent POST remain rejected.
- Host, PKCE, callback, resource and scope checks remain intact. Origin checks for MCP and the token endpoint are unchanged; no CORS grant is added.

### Verification and limitations
- Integration coverage simulates ChatGPT navigation, opaque origins, rejection of foreign POST and invalid CSRF. Actual ChatGPT connectivity must be verified on the deployment.

## v0.2.5 – 2026-12-01

### Added
- A standalone `*` in the page allowlist explicitly enables wiki-wide writes subject to the MCP account's ACL. An empty list or a mixture of wildcard and page IDs is not accepted when writes are enabled.
- Identity, ACL, revision, hash and lock checks remain in force; deletion and administrative tools remain blocked. Configuration changes revoke existing OAuth tokens.

### Verification and limitations
- Integration coverage checks page creation outside the former allowlist and rejection of writes to an ACL-denied namespace. Actual ChatGPT connectivity requires separate validation.

## v0.2.4 – 2026-12-01

### Fixed
- The setup wizard automatically sets mode 0700 on empty storage, including a pre-existing directory with broader permissions. It rechecks PHP access after changing permissions. Ownership, parent directories and nonempty directories are not modified; HTTP protection remains mandatory.
- Distinct localized errors for directory creation, inspection and permission changes.

### Verification and limitations
- Regression tests cover a pre-existing empty 0755 directory and preservation of nonempty storage. Actual DSM ACL behavior requires hosting validation.
- If OAuth setup is incomplete, update using the verified ZIP in Extension Manager.

### Added
- Bilingual changelog covering all previous versions.
- Maintenance rules and CI changelog validation; input for new release notes.

## v0.2.3 – 2026-12-01

### Added
- Update checks and installation from MCP OAuth administration, with semantic version comparison, release notes and explicit administrator confirmation.
- SHA-256, size and ZIP structure validation; fixed GitHub Releases source.
- Code backup in protected storage, recovery after copy failures and manual rollback.
- Request lock and incomplete-update marker; Czech and English recovery guides.

### Verification and limitations
- CI run 147: native DokuWiki Mort installer, simulated failure, update to test version 0.2.4 and rollback; configuration, keys, SQLite and existing OAuth access remained intact.
- Initial updater installation is manual. Subsequent updates require PHP Zip and working protected storage. SHA-256 from the same release is not an independent signature. A PHP crash may require manual code recovery; OAuth data is not rolled back.
- [PR #5](https://github.com/Boym323/dokuwiki-mcp-oauth/pull/5) · [CI run 147](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/46664744007)

## v0.2.2 – 2026-12-01

### Added
- Czech and English administration, including known validation errors; English fallback for other languages.
- Original SVG logo and DokuWiki catalog submission draft.

### Changed
- Plugin name, author and description; documentation updated for the new interface.

### Verification and limitations
- CI run 114: Czech administration, translated errors, English fallback and existing OAuth/migration tests.
- Public catalog registration has not been performed. The v0.2.2 tag was unavailable when reconstructing this history; this entry is based on the merged PR, not a verified release package.
- [PR #4](https://github.com/Boym323/dokuwiki-mcp-oauth/pull/4) · [CI run 114](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/46660223986)

## v0.2.1 – 2026-12-01

### Added
- Portable `@data/mcpoauth` storage with a relative configuration pointer.
- Non-secret preflight probes before key generation and runtime storage protection checks.
- Bilingual migration guide for retaining the public URL; compatibility with v0.2.0 external storage.

### Verification and limitations
- CI run 86: relocation of a test wiki to a different absolute path, existing OAuth token, refresh and revision-checked writes.
- In-tree storage requires denial of all HTTP access at the proxy and backend. Plugin checks do not replace web-server protection of all aliases.
- [PR #3](https://github.com/Boym323/dokuwiki-mcp-oauth/pull/3) · [CI run 86](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/46658316227)

## v0.2.0 – 2026-12-01

### Added
- DokuWiki admin wizard generating RSA keys, OAuth client credentials and encryption key, and retrieving a native token.
- One-time secret display, secret rotation, current token revocation and local diagnostics.
- Administration settings for restricted writes and exact page allowlist.

### Verification and limitations
- CI run 42: administrator access, CSRF, private storage, preservation of existing configuration and revocation.
- Manual key generation is no longer needed when PHP permissions are adequate. The original wizard uses an external private directory.
- [PR #2](https://github.com/Boym323/dokuwiki-mcp-oauth/pull/2) · [CI run 42](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/46652264534)

## v0.1.0 – 2026-12-01

### Added
- Initial standalone companion for direct HTTPS/OAuth access to the original MCP plugin without a tunnel.
- Authorization code flow with PKCE S256, authorization-server and protected-resource metadata, consent through a DokuWiki account and SQLite token state.
- Read-only by default, optional writes to allowlisted pages with ACL, revision and hash checks; deletion and administration blocked.
- Manual configuration, installation guide, tests and ZIP build with Composer dependencies.

### Verification and limitations
- CI run 25: OAuth, security regressions and DokuWiki Mort integration.
- Preview release, manual key generation and configuration. Actual ChatGPT connectivity was not verified.
- [PR #1](https://github.com/Boym323/dokuwiki-mcp-oauth/pull/1) · [CI run 25](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/46649110742)
