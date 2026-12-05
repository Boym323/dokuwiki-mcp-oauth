# Testing methodology

[Čeština](TESTING.cs.md) | **English** · [Index](README.md)

| Layer | Evidence |
|---|---|
| Static checks | PHP syntax, both changelogs, documentation/links, Composer lock/platform/audit |
| Unit/library | ToolPolicy, all 32 scope combinations, OAuth, monitoring, formats, FileImport, guard, updater |
| Integration | Mort c and pinned MCP, local HTTPS, Chromium, PHP 8.4/8.5, negative ACL, refresh, guard, migration/rollback |
| Packaging | verified dependency ZIP, SHA-256, artifact round-trip |
| Acceptance | actual client, additional hosting, production configuration and security review |

In an isolated development copy run `composer install --no-interaction --no-dev --prefer-dist`, `composer audit --no-dev`, `python3 tests/check_changelog.py`, `python3 tests/check_docs.py`, `php tests/tool_policy.php`, `php tests/api_contract.php`, `php tests/monitoring.php`, `php tests/monitoring_load.php 4`, `php tests/oauth_flow.php`. The authoritative complete sequence is the CI workflow. E2E requires disposable Linux, certificates and network fixtures; never run it with production secrets or against a live wiki.

## Criteria and evidence

The fourth `nginx-fpm-opcache-apache` leg repeats the complete E2E suite with active OPcache (timestamp validation, revalidate_freq=0, file_update_protection=0). A focused real Apache loopback probe terminates TLS directly, checks distinct webserver UID, actual cached PHP script, Authorization forwarding, OAuth identity, ACL and private-path protection. It shares FPM and the synthetic wiki; the original proxy remains for race injection. Not full Apache E2E; no new hosting claim before CI results.

- Test success and denial; do not weaken ACL/preconditions to pass tests. Re-read state and verify rollback after failures.
- Report p50/p95/p99/max, denials, data integrity and environment; compare monitoring on/off. Intentional ACL denials are not unexpected errors.
- PR #51 isolated read-only HTTPS profile: 1/4/8 clients, at most 1% audit loss when enabled, no new audited reads when disabled; no unexpected errors or changed hashes. No approved latency SLA. Actual transfers and concurrent writes require separate testing.
- Record commit, runtime versions, CI run, date, scenario, result and limitations. PASS on another revision does not validate the candidate; PASS log lines are not unique test counts.

See [readiness](RELEASE_READINESS.en.md), [compatibility](COMPATIBILITY.en.md) and [AGENTS.md](https://github.com/Boym323/dokuwiki-mcp-oauth/blob/main/AGENTS.md).

The deleted-attachment history regression holds an independent shared lock only at the private fallback, exercising actual failed exclusive conversion rather than initial native request denial. Expect HTTP 503, Retry-After 5, guard_busy monitoring, unchanged changelog and media, and successful reading after release; negative ACL cases remain mandatory.

## Updater network acceptance

The mandatory PHP 8.4 CLI real HTTPS downloader test uses pre-fetched authenticated and verified metadata for published v0.8.2 (`MCP_UPDATER_METADATA_FILE`, test only), but actual `Updater::get()` retrieves the ZIP and checksum via HTTPS without passing the CI token; digest, size, archive, foreign-host denial and response-limit checks remain mandatory. Without the fixture, `MCP_UPDATER_NETWORK_TEST=1 php tests/updater.php` also exercises anonymous API transport and fails on denial. Run it in an isolated environment or manually via workflow_dispatch with `live_anonymous_metadata=true`. Record anonymous network acceptance separately for the exact candidate; ordinary green CI does not establish that path. This is not a full network installation. No production tokens or runtime changes.
