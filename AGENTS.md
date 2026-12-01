# Repository contribution instructions

Czech is the primary documentation language; maintain an equivalent English version.

## Changelog / evidence of changes

- Every functional change, fix, security change, dependency change or breaking change must update both `docs/CHANGELOG.md` and `docs/CHANGELOG.en.md` in the same PR.
- Record changes under **Nevydáno / Unreleased** while developing; for release, move the corresponding entries into a new matching `## vX.Y.Z – YYYY-MM-DD` section immediately below it. Update VERSION, plugin metadata and the release workflow consistently.
- Keep sections newest first, dates identical, and older history intact. Record actual verification (PR, CI run, test evidence), limitations and migration/rollback notes when relevant. Do not claim production deployment, release assets or ChatGPT connectivity without evidence.
- CI checks version alignment and requires both changelogs for functional PRs. Run `python3 tests/check_changelog.py` before merging. Release notes are generated from the current version section, not Unreleased. Never replace an already published release asset simply to update documentation.
