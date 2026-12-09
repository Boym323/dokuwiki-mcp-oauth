# Repository contribution instructions

Czech is the primary documentation language; maintain an equivalent English version.

## Changelog / evidence of changes

- Every functional change, fix, security change, dependency change or breaking change must update both `docs/CHANGELOG.md` and `docs/CHANGELOG.en.md` in the same PR.
- Record changes under **Nevydáno / Unreleased** while developing; for release, move the corresponding entries into a new matching `## vX.Y.Z – YYYY-MM-DD` section immediately below it. Update VERSION, plugin metadata and the release workflow consistently.
- Keep sections newest first, dates identical, and older history intact. Record actual verification (PR, CI run, test evidence), limitations and migration/rollback notes when relevant. Do not claim production deployment, release assets or ChatGPT connectivity without evidence.
- CI checks version alignment and requires both changelogs for functional, test and workflow PRs. Both languages of the API table must match the executable scope contract. Run `python3 tests/check_changelog.py` before merging. Release notes are generated from the current version section, not Unreleased. Never replace an already published release asset simply to update documentation.

## CI/CD recovery / Obnova CI/CD

- Standard CI builds and verifies candidate packages only. Stable publication and scheduled recovery are disabled. Prepare an explicitly approved draft from the exact verified original artifact, verify assets and publish separately; never rebuild or overwrite the published assets. Use `prepare-stable-draft.yml` for later stable candidates after both exact main CI runs pass; verify mode precedes separately approved draft and publication. The historical `prepare-v100-draft.yml` remains scoped to v1.0.0 only. Scheduled upstream tests run official archives with read-only permissions. A separate trusted main-only job may propose a draft compatibility PR after both PHP profiles pass; never authorize or merge automatically.
- Standardní CI pouze sestavuje a ověřuje kandidáty. Automatická stabilní publikace a schedule jsou vypnuty. Připravit výslovně schválený draft z ověřeného původního artefaktu, ověřit assety a zveřejnit samostatně; bez rebuildu a přepisu publikovaných souborů. Pro další stabilní kandidáty použít `prepare-stable-draft.yml` po obou úspěšných CI přesného main; nejdříve verify, poté schválený draft a oddělená publikace. Historický `prepare-v100-draft.yml` zůstává pouze pro 1.0.0. Pravidelná kontrola upstreamu testuje originální archivy s čtecím oprávněním. Oddělená důvěryhodná úloha z main může po PASS obou PHP profilů připravit draft PR, nikoli jej automaticky schválit či sloučit.

## Mandatory development workflow / Povinný postup vývoje

1. Read the relevant existing documentation, source, tests and open PRs before changes. For private installations use the operator's authorized technical documentation; never copy private deployment details into this public repository.
2. Start from the verified main commit, work in a focused feature branch and open a PR. Do not push directly to main, merge, publish a release or deploy without explicit maintainer approval. Do not force-push or rewrite published history.
3. Preserve OAuth PKCE, token validation/rotation, native identity and ACL, independent scopes, exact target policy, revision/hash preconditions, explicit confirmations, HTTPS, storage protection and fail-closed behaviour. Never bypass these to make a test pass. Do not add a capability or expand access without explicit design/security review.
4. Update tests for positive and negative cases, relevant CZ/EN documentation and both changelogs for functional changes. Record architectural decisions in the PR and update the [architecture](docs/ARCHITECTURE.cs.md) or [threat model](docs/THREAT_MODEL.cs.md) when applicable. Retain historical evidence without treating it as current validation.
5. Review Composer lockfile and dependency changes, platform requirements, security advisories, migration and rollback. Never auto-merge dependency PRs. Test published predecessor packages for changes affecting updater or packaging. Keep pinned test fixtures deliberate.
6. Verify all required CI on the exact head and current base. Failed, skipped-required, cancelled or pending checks are not PASS. A code review is not an independent security audit. Do not count PASS log lines as unique tests.
7. For release follow [RELEASING](docs/RELEASING.cs.md) and [release gates](docs/RELEASE_READINESS.cs.md). Preserve existing assets; never use a development ZIP on production. Main may contain unreleased changes while VERSION still names the published baseline.
8. For deployment follow the operator-approved backup, restart, verification and rollback process. Distinguish published package, installed files, live version and operational acceptance. Record significant actual changes and test evidence in the authorized private operational documentation, verify the write, and report any failure. No real secrets, production endpoints, private pages or logs in public files, commits, issues or CI artifacts.
9. Do not change project licence, publication rights, sponsorship, public contact, repository security settings or production permission policies without owner authorization. File-based rules are not proof that GitHub rulesets are enabled.

### Český souhrn

Před prací načíst dokumentaci, kód, testy a otevřené PR. Samostatná větev, přesná revize a schválení merge/vydání/nasazení; žádný přímý push do main ani přepis historie. Zachovat všechny bezpečnostní hranice, doplnit kladné i záporné testy, oba changelogy a CZ/EN návody. Závislosti kontrolovat s lockfile, migrací a rollbackem. Nezaměňovat CI za nezávislý audit ani za produkční akceptaci. Pro skutečný provoz aktualizovat schválenou neveřejnou dokumentaci a ověřit zápis; tajné údaje nikdy nezveřejňovat. Licence a zásadní nastavení schvaluje vlastník. Podrobnosti viz [metodika testování](docs/TESTING.cs.md), [postup vydání](docs/RELEASING.cs.md) a [nastavení GitHubu](docs/GITHUB_CONFIGURATION.md).
