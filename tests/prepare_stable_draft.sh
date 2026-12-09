#!/usr/bin/env bash
# Main-only manual staging. Never publish, replace assets or rebuild the package.
set -euo pipefail
[[ "$GH_REPO" == "Boym323/dokuwiki-mcp-oauth" && "$GITHUB_REF" == "refs/heads/main" && "$GITHUB_EVENT_NAME" == "workflow_dispatch" ]]
[[ "$OPERATION" == verify || "$OPERATION" == draft ]]
[[ "$CANDIDATE" =~ ^[0-9a-f]{40}$ && "$OUTER_HASH" =~ ^[0-9a-f]{64}$ && "$INSTALLER_HASH" =~ ^[0-9a-f]{64}$ ]]
for id in "$CI_RUN" "$COMPAT_RUN" "$ARTIFACT"; do [[ "$id" =~ ^[1-9][0-9]{0,14}$ ]]; done
[[ "$CI_RUN" != "$COMPAT_RUN" ]]
root=$(git rev-parse --show-toplevel)
cd "$root"
[[ "$(git rev-parse HEAD)" == "$CANDIDATE" && "$GITHUB_SHA" == "$CANDIDATE" ]]
assert_main() {
    [[ "$(gh api "repos/$GH_REPO/git/ref/heads/main" --jq .object.sha)" == "$CANDIDATE" ]]
}
assert_main
version=$(cat VERSION)
[[ "$version" =~ ^(0|[1-9][0-9]{0,5})\.(0|[1-9][0-9]{0,5})\.(0|[1-9][0-9]{0,5})$ ]]
tag="v$version"
work=$(mktemp -d "$RUNNER_TEMP/mcpoauth-promote.XXXXXX")
trap 'rm -rf "$work"' EXIT
cd "$work"
check_run() {
    local run=$1 workflow=$2
    local workflow_id
    workflow_id=$(gh api "repos/$GH_REPO/actions/workflows/$workflow" --jq .id)
    gh api "repos/$GH_REPO/actions/runs/$run" > "run-$run.json"
    jq -e --arg sha "$CANDIDATE" --arg repo "$GH_REPO" --argjson wid "$workflow_id" '
        .workflow_id == $wid and .head_sha == $sha and .head_branch == "main"
        and .event == "push" and .status == "completed" and .conclusion == "success"
        and .head_repository.full_name == $repo and .repository.full_name == $repo
    ' "run-$run.json" >/dev/null
    gh api --paginate "repos/$GH_REPO/actions/runs/$run/jobs?filter=latest&per_page=100" |
        jq -se '[.[].jobs[]] | length > 0 and all(.[]; .status == "completed" and .conclusion == "success")' >/dev/null
}
check_run "$CI_RUN" ci.yml
check_run "$COMPAT_RUN" compatibility.yml
gh api --paginate "repos/$GH_REPO/actions/runs/$CI_RUN/artifacts?per_page=100" |
    jq -se --arg sha "$CANDIDATE" --arg digest "sha256:$OUTER_HASH" --argjson aid "$ARTIFACT" '
        [.[].artifacts[] | select(.name == "mcpoauth-candidate")] |
        if length == 1 then .[0] else error("Expected one candidate artifact") end |
        select(.id == $aid and .expired == false and .digest == $digest
               and .workflow_run.head_sha == $sha and .size_in_bytes > 0
               and .size_in_bytes <= 16777216)
    ' > artifact.json
gh api "repos/$GH_REPO/actions/artifacts/$ARTIFACT/zip" > outer.zip
[[ "$(wc -c < outer.zip)" -eq "$(jq -er .size_in_bytes artifact.json)" ]]
printf '%s  outer.zip\n' "$OUTER_HASH" | sha256sum -c -
python3 - <<'PY'
import stat, zipfile
from pathlib import Path
expected = {"mcpoauth-candidate.zip", "mcpoauth-candidate.zip.sha256", "candidate-manifest.json", "release-notes.md"}
with zipfile.ZipFile("outer.zip") as archive:
    entries = archive.infolist()
    assert len(entries) == len(expected) and set(archive.namelist()) == expected
    assert sum(i.file_size for i in entries) <= 24 * 1024**2
    assert all(not i.is_dir() and not stat.S_ISLNK(i.external_attr >> 16) for i in entries)
    for info in entries:
        Path(info.filename).write_bytes(archive.read(info))
PY
printf '%s  mcpoauth-candidate.zip\n' "$INSTALLER_HASH" | cmp - mcpoauth-candidate.zip.sha256
sha256sum -c mcpoauth-candidate.zip.sha256
python3 "$root/tests/candidate_manifest.py" verify mcpoauth-candidate.zip candidate-manifest.json
python3 "$root/tests/check_changelog.py" verified-notes.md
cmp release-notes.md verified-notes.md
unzip -tq mcpoauth-candidate.zip
cp mcpoauth-candidate.zip "mcpoauth-$tag.zip"
sha256sum "mcpoauth-$tag.zip" > "mcpoauth-$tag.zip.sha256"
if [[ "$OPERATION" == verify ]]; then
    echo "PASS: original $tag candidate verified; no release changed."
    exit 0
fi
# Check all releases (including drafts) and exact API absence; ambiguous errors fail closed.
gh api --paginate "repos/$GH_REPO/releases?per_page=100" |
    jq -se --arg tag "$tag" 'add | all(.tag_name != $tag)' >/dev/null
for endpoint in "releases/tags/$tag" "git/ref/tags/$tag"; do
    status=$(curl --silent --show-error --max-time 30 --proto '=https' \
        -H "Authorization: Bearer $GH_TOKEN" -H 'Accept: application/vnd.github+json' \
        --output response.json --write-out '%{http_code}' "https://api.github.com/repos/$GH_REPO/$endpoint")
    [[ "$status" == 404 ]]
done
latest=$(gh api "repos/$GH_REPO/releases/latest" --jq .tag_name)
python3 - "$latest" "$tag" <<'PY'
import re, sys
def version(tag):
    assert re.fullmatch(r"v(?:0|[1-9][0-9]{0,5})\.(?:0|[1-9][0-9]{0,5})\.(?:0|[1-9][0-9]{0,5})", tag)
    return tuple(map(int, tag[1:].split(".")))
assert version(sys.argv[1]) < version(sys.argv[2]), "Not a new stable version"
PY
assert_main
{
    printf '## Draft only / Pouze návrh vydání\n\n'
    printf 'Original CI installer, not rebuilt. Independent review and operational acceptance must be resolved separately before publication. / Původní CI instalátor bez rebuildu; před publikací samostatně uzavřít nezávislou kontrolu a provozní akceptaci.\n\n'
    printf 'Commit: %s\n\nCI runs: %s, %s\n\nArtifact: %s\n\nInstaller SHA-256: %s\n\n' "$CANDIDATE" "$CI_RUN" "$COMPAT_RUN" "$ARTIFACT" "$INSTALLER_HASH"
    cat release-notes.md
} > draft-notes.md
gh release create "$tag" "mcpoauth-$tag.zip" "mcpoauth-$tag.zip.sha256" --target "$CANDIDATE" \
    --draft --latest=false --title "$tag — draft" --notes-file draft-notes.md
gh api --paginate "repos/$GH_REPO/releases?per_page=100" |
    jq -se --arg tag "$tag" '[add[] | select(.tag_name==$tag)] | if length==1 then .[0] else error("Expected one draft") end' > draft.json
jq -e --arg sha "$CANDIDATE" '.draft==true and .target_commitish==$sha and .prerelease==false and (.assets|length)==2' draft.json >/dev/null
mkdir roundtrip
for name in "mcpoauth-$tag.zip" "mcpoauth-$tag.zip.sha256"; do
    id=$(jq -er --arg name "$name" '.assets[] | select(.name==$name and .state=="uploaded") | .id' draft.json)
    gh api -H 'Accept: application/octet-stream' "repos/$GH_REPO/releases/assets/$id" > "roundtrip/$name"
    cmp "$name" "roundtrip/$name"
done
(cd roundtrip && sha256sum -c "mcpoauth-$tag.zip.sha256")
[[ "$(gh api "repos/$GH_REPO/releases/latest" --jq .tag_name)" == "$latest" ]]
echo "PASS: verified unpublished draft $tag. Stable publication deliberately not performed."
