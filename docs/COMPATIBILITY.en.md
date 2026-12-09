# Compatibility

[Čeština](COMPATIBILITY.cs.md) | **English** · [Index](README.md)

Evidence as of 2026-12-07, not a guarantee of every combination. Stable [v1.0.0](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v1.0.0), commit `db09e634ea2d13685765e2193cce1e02f54941d0`.

| Environment | Evidence | Limitation |
|---|---|---|
| DokuWiki Mort 2026-07-14c, PHP 8.4 and 8.5 CLI, Ubuntu CI | E2E and library matrix PASS | synthetic data and local HTTPS |
| Ubuntu CI, Mort c, Nginx/PHP-FPM 8.4 | two configurations including OPcache PASS | isolated CI, not production hosting |
| Debian 13 + Nginx/PHP-FPM 8.4 | internal native HTTPS E2E and isolated restore of an earlier candidate PASS | exact published ZIP not retested on that host; RAR SKIP; actual client unverified |
| Synology Web Station, PHP 8.4, Mort c | basic live acceptance of published v1.0.0 | full load, restore, installed hashes and transfers open |
| Apache/PHP-FPM | targeted TLS/UID probe PASS | full Apache E2E unverified |
| Other DokuWiki releases, PHP below 8.4 | not covered | exact-version media guard; PHP below 8.4 fails Composer requirement |

Exact released commit: [PHP CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47502953037) and [E2E CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47502953072) passed all seven jobs including artifact roundtrip; separate anonymous API acceptance not established. Actual client transfers, independent audit and distribution rights remain open.

The unreleased fix for Mort 2026-07-14d extends only the exact-version allowlist. The [upstream c→d comparison](https://github.com/dokuwiki/dokuwiki/compare/release-2026-07-14c...release-2026-07-14d) contains only VERSION and date handling in doku.php, with no changes to media ACL or media handling. Positive and negative contract tests are added; actual Mort d integration retesting and production acceptance remain open. The Mort c PASS matrix is not evidence of Mort d E2E.

Expanded CI pins upstream MCP at `c44faefa170c63435ccd19c3a25e84e2e2a24c53`. The observed Mort c archive SHA-256 is not independent origin verification. Reassess ACL and media guard after changing DokuWiki or upstream; never automatically allow an unknown combination.

Evidence: [v1.0.0 release](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v1.0.0), [original artifact staging](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47903849846), [historical v0.8.2 acceptance](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47191430494). Actual OAuth, fileParams and picker support depends on client/account, not PHP alone. See [installation](INSTALL.md) and [acceptance status](RELEASE_READINESS.en.md).

## Upstream compatibility automation (candidate v1.0.1)

`upstream-compatibility.yml` discovers the original stable installer daily, validates tag, exact commit, VERSION, size and official GitHub API digest, and rejects ambiguous metadata and unsafe archive paths. Isolated PHP 8.4/8.5 GitHub runners with read-only permissions run the current-plugin integration smoke suite including OAuth, media ACL, history, guard, attachments, import, Chromium and local load. Historical migration scenarios remain on pinned Mort c. An unknown version is allowed only in a disposable test checkout after verifying fail-closed behavior, never in main. A separate trusted job after both profiles pass re-fetches metadata and stages only a draft PR containing registry and digest changes; it neither reads nor executes test artifacts. GitHub Actions must be allowed to create PRs; GITHUB_TOKEN may suppress automatic CI on the proposal, so the maintainer must verify/trigger required PR CI and review upstream changes before merge. Automatic merge is now limited to the policy below; automatic release only under the separate narrow policy; no automatic deployment. Errors leave the production gate closed; CI logs explain the failure. GitHub API SHA-256 is not an independent signature. Normal CI now uses the original Mort d installer. Official GitHub API metadata (CI discover 48387751235): asset 849850335, 4168460 bytes, SHA-256 `7fcbffd115f53155525f243e591b492198df47c7244fc67a47cbe767e4a608b1` pinned in the registry; actual byte verification and integration tests on the new head are pending. Scheduled checks run E2E for a new or unpinned release; manual and PR runs also exercise known releases. New automation results are not yet verified.

## Automatic compatibility approval

The owner approved a narrow exception. Only the next patch letter of the same DokuWiki date and codename, a pinned predecessor, identical Git tree objects except VERSION and identical original installer contents after safe extraction (including normalized file modes) qualify. Any functional source change, different release family, missing digest or ambiguous identity requires maintainer review.

A separate read-only job compares archives without executing upstream code. A trusted main job on a subsequent run verifies the bot author, exact single proposal commit and parent, expected bytes of the registry, documentation and automatically generated version metadata, original successful run, every required CI job on exact head, current main and active GitHub strict status-check rule. It may mark the proposal ready and request squash merge with expected head SHA. It never fabricates a review of its own PR or uses an admin override. Required human review or workflow approval, missing strict rule, changed main or unsuccessful CI blocks automatic merge. Missing CI may be dispatched via supported workflow_dispatch; an existing GitHub approval requirement is not bypassed. The token must permit PR creation, dispatch and merge; repository settings have not been changed. A GITHUB_TOKEN merge may suppress subsequent push CI; automatic release requires successful exact main CI and explicitly dispatches missing runs; manual staging retains the main push requirement. Automatic merge may lead to a separate automatic patch release only after all [release gates](RELEASING.en.md) pass; it is not installation or independent audit. Live automatic merge rehearsal remains pending.
