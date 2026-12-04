# Releasing

[Čeština](RELEASING.cs.md) | **English** · [Index](README.md)

1. Owner approves scope and SemVer version. Distinguish PHP server plugin from client app version. Close [release gates](RELEASE_READINESS.en.md) for v1.0.0.
2. In a separate PR align VERSION, plugin.info.txt, CZ/EN guides, Composer lockfile when changed, both changelogs, exact stable tag and publication workflow. Move unreleased entries into the new section without rewriting history. Catalogue date matches plugin.info.txt.
3. Verify exact head/current base, required CI including PHP 8.4/8.5 E2E and artifact round-trip. Test updater changes against published predecessors and rollback. v0.8.1 is the mandatory bridge to PSR-7 3.x.
4. Merge after approval. Publish only the configured main commit after successful CI. Scheduled recovery checks only the explicit stable tag; existing releases, uncertain status or API failures must never replace assets.
5. Verify tag/commit, actual installation ZIP with vendor, SHA-256 and publication status. Automatic source archives are not installers. Never replace published assets; release a new version for corrections.

## Deployment

The host administrator approves deployment: consistent backup of code, conf/data and private OAuth state; drain traffic/workers, install and restart per [updates](UPDATES.md). Verify version, identity, scopes, ACL, guard, reads, authorized test operations and monitoring. Use verified rollback on failure; code rollback does not restore data. Record evidence and residual risks in authorized private operational documentation. Publication is not deployment.

Licence and public catalogue require separate approval and [checks](CATALOG.md). Green CI alone does not authorize v1.0.0.

## RC publication

v1.0.0-rc.1 is a test candidate, not stable. Scheduled stable recovery is disabled during the RC phase. Merge and push produce a verified CI artifact only, not a public release. After separate approval, a maintainer manually dispatches the workflow on current main with `publish_rc=true`; all four E2E legs and roundtrip must pass. The job checks exact main SHA, VERSION, existing stable v0.8.2 and API status (only 404 permits creation); publishes as prerelease without latest. No asset replacement. Stable 1.0.0 requires a separate PR, gate closure and restoration of the explicit stable mechanism.
