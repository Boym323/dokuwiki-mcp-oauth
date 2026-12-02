# Repository contribution instructions

Czech is the primary documentation language; maintain an equivalent English version.

## Changelog / evidence of changes

- Every functional change, fix, security change, dependency change or breaking change must update both `docs/CHANGELOG.md` and `docs/CHANGELOG.en.md` in the same PR.
- Record changes under **Nevydáno / Unreleased** while developing; for release, move the corresponding entries into a new matching `## vX.Y.Z – YYYY-MM-DD` section immediately below it. Update VERSION, plugin metadata and the release workflow consistently.
- Keep sections newest first, dates identical, and older history intact. Record actual verification (PR, CI run, test evidence), limitations and migration/rollback notes when relevant. Do not claim production deployment, release assets or ChatGPT connectivity without evidence.
- CI checks version alignment and requires both changelogs for functional PRs. Run `python3 tests/check_changelog.py` before merging. Release notes are generated from the current version section, not Unreleased. Never replace an already published release asset simply to update documentation.

## CI/CD recovery / Obnova CI/CD

- Scheduled release recovery checks the exact explicitly configured stable tag twice per hour, on the original main branch only. Keep `STABLE_RELEASE_TAG`, VERSION and the stable publishing job aligned when preparing a stable release. Do not enable scheduled stable publishing for a preview. Existing releases, malformed responses and API failures must never cause replacement of assets; full verification is mandatory before publication.
- Plánovaná obnova kontroluje výslovně určený stabilní tag dvakrát za hodinu pouze na původní hlavní větvi. Při přípravě stabilního vydání slaďte `STABLE_RELEASE_TAG`, VERSION a publikační job. Nepoužívejte plánovanou stabilní publikaci pro preview. Existující vydání, neplatná odpověď ani chyba API nesmí vyvolat přepsání assetů; před publikací je povinné úplné CI.
