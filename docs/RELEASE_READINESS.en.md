# v1.0.0 release readiness

[Čeština](RELEASE_READINESS.cs.md) | **English**

[Home](../README.en.md) · [Security](https://github.com/Boym323/dokuwiki-mcp-oauth/blob/main/SECURITY.md) · [Catalogue](CATALOG.md)

## Current status of published v1.0.0 (2026-12-07)

**Publication: PASS; basic live acceptance: PASS within the stated scope; full acceptance: open.** The maintainer published [stable Latest v1.0.0](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v1.0.0) and deployed it. The tag points directly to commit `db09e634ea2d13685765e2193cce1e02f54941d0`, tree `964ab687c890fc161c4f73cfa7c4f39737cddc5a`. The original installer from artifact 15926140846 (923443 bytes, SHA-256 `156434385df23c10d7374a26ec19ce96636dec41c207860c1517e58a939c77fa`) was staged and verified without rebuilding in [CI 47903849846](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47903849846); published assets match the verified draft according to the API. [PHP CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47502953037) and [E2E CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47502953072) passed all seven jobs for the exact candidate. Following release-mechanism PR #64, [PHP](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47907894988) and [E2E](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47907894994) on main passed all seven jobs.

Basic live checks confirmed version 1.0.0, the existing OAuth session, reads, revision-checked writes, an existing attachment digest and active guard. They did not cover new OAuth connectivity, negative ACL scenarios, client upload/export, load, or independent verification of installed hashes and backups.

| Gate | Current status and remaining work |
|---|---|
| G1 | BLOCKED – independent expert audit of the exact commit and ZIP |
| G2 | PARTIAL – combined load and failure scenarios on a real host |
| G3 | PASS – established PHP 8.4/8.5, Nginx/FPM CI and targeted Apache probe |
| G4 | PARTIAL – basic live checks, complete retest of the exact ZIP on another host open |
| G5 | PARTIAL – CI upgrade/rollback from 0.8.2/RC1 PASS, actual isolated restore open |
| G6 | PARTIAL – existing client connection works, new separate connection, fileParams/export/batch, RAR and client revocation unverified |
| G7 | BLOCKED – technical licences 17/17 verified, distribution-rights confirmation and catalogue registration open |
| Anonymous updater | BLOCKED – separate anonymous network test not established; ordinary CI using verified fixtures does not establish it |

Publication and deployment do not establish closure of remaining gates. Historical notes and original prerequisites below are retained as evidence of the preparation phase. Use the table above for current status; perform remaining tests safely in isolation.

## Historical v0.8.0 baseline (2026-12-03)

Production v0.8.0, main 9bda5f81f02845e7ff9b8df8dd9e79f078f1da80, [CI 47148183774](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47148183774) succeeded. Mort 2026-07-14c/PHP 8.4 CI and basic Synology DSM acceptance. Initial administration monitoring showed 11 requests, zero errors and three successful exclusive locks; this is not a load test. Existing isolated tests include near-128 MiB STL under 32 MiB PHP memory, OAuth rotation, migration, rollback, Chromium and security regressions. None replaces an actual client transfer or independent assessment. The stabilization branch at that time retained VERSION 0.8.0.

## Updated baseline after v0.8.2 (2026-12-03)

Published v0.8.2: commit [df01a554](https://github.com/Boym323/dokuwiki-mcp-oauth/commit/df01a5547f3c13d71cc32ce445aae632698293fa), [publication CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47191430494) and [PHP matrix](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47191430546) PASS. PSR-7 3.6.0 in the 17-package lockfile. Isolated CI verified actual upgrade from v0.8.1, removal of five vendor files, rejection of direct upgrade from v0.8.0, rollback and repeated upgrade (87 migration operations). Live basic v0.8.2 acceptance confirmed version, existing OAuth, five scopes, guard, 53 native and 17 streamed formats and an archived attachment digest. Installed hashes and PHP restart have not been independently verified.

### Expanded acceptance PR #51 – PASS

- Pin upstream MCP commit c44faefa170c63435ccd19c3a25e84e2e2a24c53 from successful v0.8.2 CI. Log the actual Mort c release archive SHA-256 for subsequent pinning; this is not independent digest verification.
- Full E2E on PHP 8.4 and 8.5 (PHP CLI server, local TLS proxy and real Chromium). Only PHP 8.4 builds the release artifact; both matrix jobs must succeed before round-trip and possible publication. CI verifies published v0.8.2 ZIP and checksum against the tag and GitHub asset digests.
- Mixed read-only profile: 1/4/8 concurrent MCP clients, 24 page reads each (4 intentional ACL denials), concurrent 12 authenticated HTML reads, monitoring off and on. 624 MCP and 72 HTML requests per PHP version. Independent client sessions, synthetic pages only; initial 20 CLI workers accommodate nested upstream calls. No unexpected errors, no restricted content leakage, unchanged page and ACL hashes; at most 1% audit loss for this enabled fixture profile and no new audited reads when disabled. Report p50/p95/p99/max in ms for each request group, not a production SLA. Intentional ACL denials are not unexpected errors.
- This profile does not validate production load, real ChatGPT fileParams at 128 MiB, concurrent writes, full disk or actual PHP-FPM on another host. Earlier CI exercised near-128 MiB STL over a local TLS provider, not an actual client transfer. The exact final candidate, independent audit, additional hosting, host restore and actual-client acceptance remain open. Licence and catalogue are owner decisions. VERSION stays 0.8.2.

Results: [PR E2E](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47194027563), [main E2E](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47195765568) and [main PHP matrix](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47195765791) PASS. PR matrix: 1248 MCP and 144 HTML requests, 208 intentional ACL denials, no unexpected errors, unchanged page/ACL hashes, monitoring on 624/624 records, off zero new audited reads. PHP 8.5 with 8 clients and monitoring enabled: PR p95 392.432 ms, p99 1417.676 ms; push p95 71.749 ms. Cause of outliers unproven. Integrity/loss criteria met, no approved latency SLA. Published v0.8.2 ZIP SHA-256 verified: `39d0a2a1158251f12ecacec57be2738c79a98d2e680643eb1ab7077225c55d54`. PR #51 merged at `b77bee1c0a425bd22c7c7aa8c7adf9734a52fc76`, not a new release.

### Real PHP-FPM in isolated CI – PR #52

[Before integration with PR #53](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47200693082), head 979457f3376c2f373498e1984f034cf657e64368 passed all three E2E legs, the PHP library matrix and artifact roundtrip. FPM job 144591178145 verified actual fpm-fcgi 8.4.28, Authorization forwarding, exact public admin-ui.js allowlist with internal paths denied, Chromium admin, direct GET/HEAD private and normalized path denial, 87 migration operations, restore including SQLite quick_check, restart and local TLS 128 MiB STL. Load: 624 MCP / 72 HTML, 312/312 audited reads enabled, zero new audited reads disabled, no unexpected errors. Eight clients: MCP p95 214.196 ms off / 227.420 ms on, enabled max 1206.401 ms. Not an SLA. Pin Mort c and published 0.8.2 SHA-256; require all three E2E legs before round-trip, one artifact from CLI 8.4.

Ubuntu 24.04 with a local TLS proxy and actual loopback Nginx/FPM under the same unprivileged user. FPM sessions survive worker restarts; OPcache off. Deliberate temporary exposure of synthetic data is a negative test, not a deployment configuration. Evidence does not establish a separate Debian/LXC host, Apache, separate UIDs, native TLS or every alias. Full new CI is required after integration with current main and documentation PR #53. VERSION 0.8.2, no new release.

A proposed additional CI leg adds full Nginx/FPM regression with active OPcache and a focused direct Apache TLS probe with separate UID. CI pending. Actual additional hosting is recommended to extend declared compatibility; a particular LXC is not mandatory. Independent audit and real production/client acceptance remain open.

### RC preparation (2026-12-04)

PR #54 approved and merged to main c249a0d1b0a4964fc13f04d1d8aeca80afaabf21; final PR CI 4/4 PASS, fourth Nginx/FPM leg with OPcache and targeted Apache TLS/UID probe. Main CI on that revision was still running during preparation. v1.0.0-rc.1 is for isolated acceptance and does not close unverified gates. Retain published historical migrations via v0.8.1 to v0.8.2; new tests verify old updater RC rejection, exact offline replacement and return to v0.8.2, repeated RC installation, OAuth state, ACL and grants. Updated updater restricts RC syntax, skips RC in automatic discovery, requires prerelease for explicit RC selection. Prepare separate manual prerelease publication, never publish on merge. RC CI results pending.


### Published RC1 and final-version format rehearsal

[v1.0.0-rc.1](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v1.0.0-rc.1) is a prerelease at commit `97103bfd87e4d2a6eed67e64939bf055b871318b`. [Main CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47323494559) and [publication CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47324415508) passed. The new regression downloads actual RC1 and checksum, checks the tag, metadata and both pinned hashes, rehearses native upgrade from both published 0.8.2 and RC1 to an isolated numeric VERSION 1.0.0 fixture and repeated exact baseline rollback, including identity, ACL and OAuth state. The disposable ZIP changes only two metadata files; it is not the final package and must never be published. New regression results pending CI. Independent audit, actual client and host recovery remain separate gates.

## Current state after PR #58 – 2026-12-04

Baseline commit `067d77848c4e5851be74d814ea60d24fc2adfa8d`, tree `33eda9b3e33378169af75ce95fd358faef5b8466`. [PHP CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47394028827) and [E2E CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47394028874) PASS: two PHP/library jobs, four full validation configurations and artifact roundtrip; RC publication job intentionally skipped. Published RC1 is an older revision; Latest remains v0.8.2. VERSION is unchanged.

- PR #56: actual published 0.8.2/RC1 regression, repeated update to the disposable numeric 1.0.0 fixture and rollback PASS; fixture ZIP is not a release.
- PR #57: bounded audit retry 5 → 20 ms, concurrency regression PASS. At most 0.1% lost records in documented eight-writer reruns; not a lossless security audit log.
- PR #58: PCAPNG MIME and header checks, positive and negative inline/stream tests PASS; not full format parsing.
- Internal acceptance on a separate Debian 13 / PHP 8.4 / Nginx-FPM environment with synthetic data: native HTTPS, isolated restore, OAuth rotation and rejection of old tokens PASS. Network format matrix 52/53; RAR SKIP (no valid fixture). Apache targeted probe only. Evidence is retained by the operator. This is not an independent audit or actual client/DSM acceptance.
- Local technical acceptance PASS within stated scope. Stable 1.0.0 **NOT READY**. The numeric final candidate is being prepared after PR #59; exact CI and audit remain required.

## Release gates

Each gate needs exact commit/CI, sanitized evidence, environment, date and result. Do not use production secrets. A PASS on another revision is not automatically a candidate PASS. The owner approves documented closure or explicit limitations; independent audit and blocking security findings cannot be waived merely by approval.

| Gate | Current phase | Acceptance |
|---|---|---|
| G1 independent security audit | BLOCKED | Independent reviewer, exact candidate, report, critical/high findings resolved and retested, accepted residual risks |
| G2 load and resilience | PARTIAL – isolated load and Debian evidence; DSM and full failure/transfer matrix open | Concurrent accepted audit record integrity, no wiki/ACL damage; actual 128 MiB transfer, HTML/MCP overlap, interruption, cleanup, timeout; p50/p95/p99, RAM, disk, errors and lock conflicts |
| G3 compatibility | PASS – documented Mort c / PHP 8.4–8.5 scope | Evidence on exact versions, distinguish unit/E2E, keep media fail-closed on unreviewed DokuWiki |
| G4 additional hosting | PASS – Debian/Nginx-FPM; Apache targeted probe only | Isolated deployment under actual PHP-FPM on another host (proposed Debian/LXC + Nginx, then Apache), TLS, all aliases, ACL, locks, transfer and restart |
| G5 backup/restore/migration | PASS – local Debian; DSM restore unverified | conf/data hashes and modes, SQLite integrity, read/refresh/revision write after restore, old token revoked on rotation; actual hosting separately |
| G6 MCP contract | PARTIAL – all 32 scope combinations PASS; actual client unverified | All 32 grant combinations, discovery/schema, private tools, errors, resource URI, actual ChatGPT fileParams/export, negative ACL, upgrade/rollback |
| G7 public catalogue | BLOCKED – licence choice approved; rights completeness and package verification pending | Owner-approved licence and distribution rights, safe contact, available ID, current template, sanitized screenshot, verified ZIP SHA-256 and plugin.info date; submission after approval |

## Compatibility matrix (scope, not new support claims)

| Environment | Evidence level |
|---|---|
| Ubuntu CI, Mort 2026-07-14c + pinned upstream, PHP 8.4/8.5 | library and four validation configurations PASS on stated main; fresh CI required for final candidate |
| Synology DSM / PHP 8.4 / Web Station | basic published v0.8.2 acceptance; load, client transfers, retention and restore open |
| Debian 13 / Nginx + PHP-FPM 8.4 | internal native acceptance and isolated restore PASS within documented scope; RAR SKIP |
| Apache + PHP-FPM | targeted TLS/UID probe PASS, not full Apache E2E |
| Other DokuWiki releases | unverified; retain exact-version media guard |

## Independent audit handoff and licence review

Prepare exact final commit and CI ZIP with manifest and SHA-256. The baseline above is not a final audited candidate. Provide source, [threat model](THREAT_MODEL.en.md), tests, CI and sanitized evidence through an authorized private channel. Verify reviewer independence from implementation; synthetic data only, no production tokens or private URLs. Report must identify scope, commit/digest, environment, date, method, severity and reproduction, fixes, retest and residual risks. Include OAuth/PKCE, tokens and restore, native identity and ACL/scopes, preconditions and confirmations, SSRF and transfer integrity, XSS/CSRF, private paths/aliases, concurrency/faults and updater including supply chain. G1 remains BLOCKED without independent findings.

Licence inventory: composer.lock has 17 production packages, 16 MIT and one BSD-3-Clause (lcobucci/jwt 5.7.0). Original LICENSE files for all 17 were retrieved at the exact source.reference commits. The [pinned upstream MCP README](https://github.com/cosmocode/dokuwiki-plugin-mcp/blob/c44faefa170c63435ccd19c3a25e84e2e2a24c53/README) specifies GPL version 2. The owner approved GPL-2.0-only for code for which the owner holds rights. Add the complete unchanged [GPLv2 text](LICENSE.txt), root LICENSE, Composer metadata and [inventory](THIRD_PARTY.json). CI is to check every vendor notice against the upstream Git blob ID and its identical inclusion in the ZIP. Do not add root LICENSE to ZIP: existing updaters allow only enumerated root files; the identical text under docs preserves that policy. Runtime-source notice scanning found no explicit third-party licence headers but cannot establish full code/artwork provenance or contributor rights. Licence choice is not a legal confirmation of all distribution rights. Verify provenance and exact ZIP CI results; G7 remains BLOCKED until rights and catalogue preparation are complete. See [catalogue](CATALOG.md).

## Risk register and initial internal review

Selected source paths reviewed; this is not an independent audit or comprehensive penetration test.

| ID | Risk or observation | Mitigation |
|---|---|---|
| R1 | Alternate HTTP alias exposes private state | Verify proxy/backend with non-secret probes before copying state; runtime guard cannot prove all aliases |
| R2 | Old backup resurrects revoked tokens | Offline isolated restore; never run cloned token state concurrently; assess revocation/rotation after stale restore |
| R3 | Locks, interruption and disk exhaustion cause incomplete operations/logs | Best-effort audit; re-read before retry; concurrent test, interrupted-line separation and staging cleanup |
| R4 | Picker cap varies by workers/client | DSM admin showed 1 MiB versus proxy 4 MiB; measure PHP processes and actual 1–4 MiB export |
| R5 | Scope or import abuse | Retain ACL/scopes, preconditions, explicit confirmation, no redirects, public IPv4 and format checks; independently review SSRF, OAuth, XSS, updater and races |
| R6 | Public repository licence unclear | GPL-2.0-only for project-owned code and 17 vendor notices established; contributor, artwork and distribution-rights confirmation remains open |
| R7 | GitHub release/CI trust | SHA-256 and manifest, least privilege, artifact provenance; independent supply-chain review |
| R8 | Audit is incomplete | Authenticated operations and selected native lock events only, contention can drop records; do not infer global error rate |

## Acceptance procedure

Load test only disposable synthetic installations. Start with 1, 4 and 8 concurrent clients, agree latency and loss thresholds before measuring, compare monitoring enabled and disabled. Measure p50/p95/p99, memory, disk, errors and locks. Exercise low memory, provider interruption, low disk, lock timeout, hash mismatch and ACL denial. Verify restored public URL, native identity, storage protection, SQLite and modes without exposing tokens. For full acceptance of published 1.0.0, close outstanding gates. Release code or package corrections under a new version, never overwrite existing release assets. Record exact revision, scope and limitations.
