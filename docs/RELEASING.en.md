# Releasing

[Čeština](RELEASING.cs.md) | **English** · [Index](README.md)

1. Owner approves scope and SemVer version. Distinguish PHP server plugin from client app version. Document closure of applicable [acceptance gates](RELEASE_READINESS.en.md); record any exception through an explicit owner decision.
2. In a separate PR align VERSION, plugin.info.txt, CZ/EN guides, Composer lockfile when changed, both changelogs, exact stable tag and publication workflow. Move unreleased entries into the new section without rewriting history. Catalogue date matches plugin.info.txt.
3. Verify exact head/current base, required CI including PHP 8.4/8.5 E2E and artifact round-trip. Test updater changes against published predecessors and rollback. v0.8.1 is the mandatory bridge to PSR-7 3.x.
4. Merge after approval. Explicitly prepare a draft for the verified commit and exact CI artifact, verify downloaded assets and publish separately after approval. Scheduled automatic publication is restricted to the exception below; existing releases, uncertain status or API failures must never replace assets.
5. Verify tag/commit, actual installation ZIP with vendor, SHA-256 and publication status. Automatic source archives are not installers. Never replace published assets; release a new version for corrections.

## Deployment

The host administrator approves deployment: consistent backup of code, conf/data and private OAuth state; drain traffic/workers, install and restart per [updates](UPDATES.md). Verify version, identity, scopes, ACL, guard, reads, authorized test operations and monitoring. Use verified rollback on failure; code rollback does not restore data. Record evidence and residual risks in authorized private operational documentation. Publication is not deployment.

Licence and public catalogue require separate approval and [checks](CATALOG.md). Green CI alone does not authorize publication.

## Actual v1.0.0 release and current workflow

[v1.0.0](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v1.0.0) was published by the maintainer on 2026-12-07 as stable Latest at commit `db09e634ea2d13685765e2193cce1e02f54941d0`. Original installer artifact 15926140846 was verified and staged as a draft in [CI 47903849846](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47903849846), without rebuilding. Published RC1 remains an immutable prerelease. Publication does not establish full acceptance.

After PR #64, main includes `.github/workflows/prepare-v100-draft.yml`, a manual workflow scoped exclusively to the frozen v1.0.0 candidate. `verify` checks the original artifact, `draft` only stages an unpublished release and refuses an existing tag/release. Do not run draft mode for already published 1.0.0; prepare and test a separate procedure pinned to the next version's exact commit and artifact. Standard CI builds candidates without publication. No automatic stable publication or schedule; preserve the original ZIP and tag. See [acceptance status](RELEASE_READINESS.en.md).

## Generic stable draft staging (candidate v1.0.1)

After merge and both successful main push CI runs, use manual workflow `prepare-stable-draft.yml`. Supply exact current main commit, ci.yml and compatibility.yml run IDs, original mcpoauth-candidate artifact ID, expected outer archive SHA-256 and installer SHA-256. Run verify first, then explicitly approved draft mode. Version/tag derive from VERSION. The workflow checks the original artifact, manifest, notes, SHA-256, absence of the tag/release and monotonic stable version. It never replaces files or publishes. After both files have been verified by download, the maintainer decides separately whether to publish; do not automatically recreate an incomplete draft or delete its assets. Historical 1.0.0 workflow is not for later versions. The new procedure requires CI, review and a practical verify-mode trial before use.

## Automatic compatibility patch release (owner-approved exception)

After the strict [compatibility policy](COMPATIBILITY.en.md) is satisfied, the generated PR includes the next patch version, both changelogs, plugin metadata and guide source-version markers. Automation requires main to be exactly the latest published stable commit, an empty Unreleased section, upstream VERSION-only changes and all PR gates. Other changes or unpublished work require the manual path. The squash commit binds exact proposal, run and head IDs; hourly `auto-compat-release.yml` verifies provenance, tree identity, version and rules. Missing main CI is explicitly dispatched; failed or incomplete CI blocks publication. Normal CI also rehearses migration from the immediately preceding published installer. The original verified CI artifact, manifest, SHA-256 and packaged non-vendor source bytes are compared with the exact Git tree, without rebuilding. Stage a draft, download and verify both assets; after rechecking main, CI, prior release and rules, publish only that draft ID and verify tag and Latest. Existing tags/releases and partial drafts are never overwritten, requiring manual recovery. Significant versions, functional changes, independent audit, distribution rights and operational acceptance are not automatically approved; the exception replaces only the separate publication approval for this narrow patch. Deployment always requires host administrator approval. Live automatic publication rehearsal has not yet been performed.
