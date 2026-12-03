# v1.0.0 release readiness

[Čeština](RELEASE_READINESS.cs.md) | **English**

[Home](../README.en.md) · [Security](../SECURITY.md) · [Catalogue](CATALOG.md)

## Baseline (2026-12-03)

Production v0.8.0, main 9bda5f81f02845e7ff9b8df8dd9e79f078f1da80, [CI 47148183774](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47148183774) succeeded. Mort 2026-07-14c/PHP 8.4 CI and basic Synology DSM acceptance. Initial administration monitoring showed 11 requests, zero errors and three successful exclusive locks; this is not a load test. Existing isolated tests include near-128 MiB STL under 32 MiB PHP memory, OAuth rotation, migration, rollback, Chromium and security regressions. None replaces an actual client transfer or independent assessment. The stabilization branch retains VERSION 0.8.0 and is not an installation release.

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
