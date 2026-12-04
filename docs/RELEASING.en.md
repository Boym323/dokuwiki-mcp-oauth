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

## RC publication and numeric candidate

Published v1.0.0-rc.1 remains an immutable test prerelease. The numeric v1.0.0 candidate is unreleased; push, PR and manual CI dispatch only produce a verified artifact, all jobs at most contents: read. The RC publication job is retired and scheduled stable recovery remains disabled. The uploaded artifact contains the actual prebuilt migration-tested ZIP, its SHA-256, candidate-manifest.json identifying commit/tree and every file digest, and bilingual release notes. Roundtrip verifies revision identity, manifest and SHA-256. Never deploy this development ZIP in production. After gate closure and owner approval, prepare an explicit fail-closed publication mechanism for the exact verified main artifact; do not rebuild different unaudited bytes, replace an existing release or enable schedule before approval. Tag and publication date must match the actual candidate. Candidate changes require corresponding retest and independent review.
