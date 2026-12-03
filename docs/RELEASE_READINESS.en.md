# v1.0.0 release readiness

[Čeština](RELEASE_READINESS.cs.md) | **English**

[Home](../README.en.md) · [Security](../SECURITY.md) · [Catalogue](CATALOG.md)

## Baseline (2026-12-03)

Production v0.8.0, main 9bda5f81f02845e7ff9b8df8dd9e79f078f1da80, [CI 47148183774](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47148183774) succeeded. Mort 2026-07-14c/PHP 8.4 CI and basic Synology DSM acceptance. Initial administration monitoring showed 11 requests, zero errors and three successful exclusive locks; this is not a load test. Existing isolated tests include near-128 MiB STL under 32 MiB PHP memory, OAuth rotation, migration, rollback, Chromium and security regressions. None replaces an actual client transfer or independent assessment. The stabilization branch retains VERSION 0.8.0 and is not an installation release.

## Updated baseline after v0.8.2 (2026-12-03)

Published v0.8.2: commit [df01a554](https://github.com/Boym323/dokuwiki-mcp-oauth/commit/df01a5547f3c13d71cc32ce445aae632698293fa), [publication CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47191430494) and [PHP matrix](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47191430546) PASS. PSR-7 3.6.0 in the 17-package lockfile. Isolated CI verified actual upgrade from v0.8.1, removal of five vendor files, rejection of direct upgrade from v0.8.0, rollback and repeated upgrade (87 migration operations). Live basic v0.8.2 acceptance confirmed version, existing OAuth, five scopes, guard, 53 native and 17 streamed formats and an archived attachment digest. Installed hashes and PHP restart have not been independently verified.

### Expanded acceptance phase (candidate, CI results pending)

- Pin upstream MCP commit c44faefa170c63435ccd19c3a25e84e2e2a24c53 from successful v0.8.2 CI. Log the actual Mort c release archive SHA-256 for subsequent pinning; this is not independent digest verification.
- Full E2E on PHP 8.4 and 8.5 (PHP CLI server, local TLS proxy and real Chromium). Only PHP 8.4 builds the release artifact; both matrix jobs must succeed before round-trip and possible publication. CI verifies published v0.8.2 ZIP and checksum against the tag and GitHub asset digests.
- Mixed read-only profile: 1/4/8 concurrent MCP clients, 24 page reads each (4 intentional ACL denials), concurrent 12 authenticated HTML reads, monitoring off and on. 624 MCP and 72 HTML requests per PHP version. Independent client sessions, synthetic pages only; initial 20 CLI workers accommodate nested upstream calls. No unexpected errors, no restricted content leakage, unchanged page and ACL hashes; at most 1% audit loss for this enabled fixture profile and no new audited reads when disabled. Report p50/p95/p99/max in ms for each request group, not a production SLA. Intentional ACL denials are not unexpected errors.
- This profile does not validate production load, real ChatGPT fileParams at 128 MiB, concurrent writes, full disk or actual PHP-FPM on another host. Earlier CI exercised near-128 MiB STL over a local TLS provider, not an actual client transfer. The exact final candidate, independent audit, additional hosting, host restore and actual-client acceptance remain open. Licence and catalogue are owner decisions. VERSION stays 0.8.2.

### Previous phase results and additional hosting

PR #51 merged to main ([commit](https://github.com/Boym323/dokuwiki-mcp-oauth/commit/b77bee1c0a425bd22c7c7aa8c7adf9734a52fc76)); [main CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47195765568) PASS. Full E2E on PHP 8.4.28 and 8.5.13, 87 migration operations per version, 1248 MCP and 144 HTML requests in the PR matrix, 624/624 audit records, zero unexpected errors. Eight clients with monitoring enabled: p95 70.151 ms (8.4) and 392.432 ms (8.5), repeated push CI 60.249 and 71.749 ms; tail latency varies even with monitoring disabled, cause unverified. Not a production SLA.

The next phase adds a third full E2E environment: Ubuntu 24.04, Nginx and real PHP-FPM 8.4. Dedicated unprivileged instances listen only on loopback; the SAPI must be fpm-fcgi and CLI/FPM PHP versions must match exactly. Run existing OAuth, ACL, Chromium, media, migration, rollback, restart and mixed read-only load scenarios. With protection enabled, Nginx itself must deny private paths, normalized path variants and HEAD without the outer TLS fixture enforcing denial. Deliberately disabling protection is only a negative test with synthetic data; the fixture configuration **is not a production deployment guide**. Never use it on a live wiki. All three E2E legs must pass before round-trip; only CLI 8.4 builds the artifact. PHP-FPM sessions use isolated local storage preserved across restarts; OPcache is off. Pin Mort c and published v0.8.2 ZIP SHA-256 values observed in prior successful CI. New results are pending.

This does not validate another real production host, Debian/LXC, Apache, different webserver/FPM accounts or all possible HTTP aliases. Fixture processes share one unprivileged account and TLS terminates at the local fixture proxy. Independent audit remains open.

## Release gates

Each gate needs exact commit/CI, sanitized evidence, environment, date and result. Do not use production secrets. A PASS on another revision is not automatically a candidate PASS. The owner approves documented closure or explicit limitations; independent audit and blocking security findings cannot be waived merely by approval.

| Gate | Current phase | Acceptance |
|---|---|---|
| G1 independent security audit | Open | Independent reviewer, exact candidate, report, critical/high findings resolved and retested, accepted residual risks |
| G2 load and resilience | Expanded tests prepared, CI pending when created | Concurrent accepted audit record integrity, no wiki/ACL damage; actual 128 MiB transfer, HTML/MCP overlap, interruption, cleanup, timeout; p50/p95/p99, RAM, disk, errors and lock conflicts |
| G3 compatibility | Mort c/PHP 8.4 historical baseline; PHP 8.5 unit matrix added | Evidence on exact versions, distinguish unit/E2E, keep media fail-closed on unreviewed DokuWiki |
| G4 additional hosting | Open | Isolated deployment under actual PHP-FPM on another host (proposed Debian/LXC + Nginx, then Apache), TLS, all aliases, ACL, locks, transfer and restart |
| G5 backup/restore/migration | Offline backup/restore test prepared | conf/data hashes and modes, SQLite integrity, read/refresh/revision write after restore, old token revoked on rotation; actual hosting separately |
| G6 MCP contract | Tool/scope contract test added | All 32 grant combinations, discovery/schema, private tools, errors, resource URI, actual ChatGPT fileParams/export, negative ACL, upgrade/rollback |
| G7 public catalogue | Draft metadata exists; open | Owner-approved licence and distribution rights, safe contact, available ID, current template, sanitized screenshot, verified ZIP SHA-256 and plugin.info date; submission after approval |

## Compatibility matrix (scope, not new support claims)

| Environment | Evidence level |
|---|---|
| Ubuntu CI, PHP 8.4, Mort 2026-07-14c + pinned upstream | Historical v0.8.0 E2E PASS; exact candidate CI required |
| Ubuntu CI, PHP 8.5 | Proposed unit/library matrix; E2E unverified |
| Synology DSM / PHP 8.4 / Web Station | Basic v0.8.0 production acceptance; load, actual client transfers, retention and restore open |
| Debian/LXC, Nginx + PHP-FPM | Proposed additional host, unverified |
| Apache + PHP-FPM | Proposed test, unverified |
| Other DokuWiki releases | Unverified; retain exact-version media guard |

## Risk register and initial internal review

Selected source paths reviewed; this is not an independent audit or comprehensive penetration test.

| ID | Risk or observation | Mitigation |
|---|---|---|
| R1 | Alternate HTTP alias exposes private state | Verify proxy/backend with non-secret probes before copying state; runtime guard cannot prove all aliases |
| R2 | Old backup resurrects revoked tokens | Offline isolated restore; never run cloned token state concurrently; assess revocation/rotation after stale restore |
| R3 | Locks, interruption and disk exhaustion cause incomplete operations/logs | Best-effort audit; re-read before retry; concurrent test, interrupted-line separation and staging cleanup |
| R4 | Picker cap varies by workers/client | DSM admin showed 1 MiB versus proxy 4 MiB; measure PHP processes and actual 1–4 MiB export |
| R5 | Scope or import abuse | Retain ACL/scopes, preconditions, explicit confirmation, no redirects, public IPv4 and format checks; independently review SSRF, OAuth, XSS, updater and races |
| R6 | Public repository licence unclear | Common LICENSE/COPYING paths not found during review; owner must confirm contributor and dependency/distribution rights and choose licence |
| R7 | GitHub release/CI trust | SHA-256 and manifest, least privilege, artifact provenance; independent supply-chain review |
| R8 | Audit is incomplete | Authenticated operations and selected native lock events only, contention can drop records; do not infer global error rate |

## Acceptance procedure

Load test only disposable synthetic installations. Start with 1, 4 and 8 concurrent clients, agree latency and loss thresholds before measuring, compare monitoring enabled and disabled. Measure p50/p95/p99, memory, disk, errors and locks. Exercise low memory, provider interruption, low disk, lock timeout, hash mismatch and ACL denial. Verify restored public URL, native identity, storage protection, SQLite and modes without exposing tokens. Close gates and then update VERSION, bilingual changelog, installation docs and release workflow as a separate approved change. Do not publish stable 1.0.0 before acceptance.
