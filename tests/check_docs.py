"""Catch obsolete current guides and broken relative Markdown links."""
from pathlib import Path
import re
root=Path(__file__).resolve().parents[1]
version=(root/"VERSION").read_text().strip()
from auto_patch_metadata import GUIDES, version_marker
for name in GUIDES:
    assert (root/name).read_text().count(version_marker(version))==1, f"Source version marker mismatch: {name}"
pairs=[("README.md","README.en.md"),("docs/INSTALACE.cs.md","docs/INSTALL.md"),
("docs/PRUVODCE.cs.md","docs/SETUP.md"),("docs/CHATGPT.cs.md","docs/CHATGPT.md"),
("docs/MEDIA.cs.md","docs/MEDIA.md"),("docs/DIAGNOSTIKA.cs.md","docs/TROUBLESHOOTING.md"),
("docs/AKTUALIZACE.cs.md","docs/UPDATES.md"),("docs/MIGRACE.cs.md","docs/MIGRATION.md"),
("docs/CATALOG.cs.md","docs/CATALOG.md"),
("docs/ARCHITECTURE.cs.md","docs/ARCHITECTURE.en.md"),("docs/API.cs.md","docs/API.en.md"),
("docs/COMPATIBILITY.cs.md","docs/COMPATIBILITY.en.md"),("docs/TESTING.cs.md","docs/TESTING.en.md"),
("docs/RELEASING.cs.md","docs/RELEASING.en.md"),("docs/THREAT_MODEL.cs.md","docs/THREAT_MODEL.en.md"),
("docs/ROADMAP.cs.md","docs/ROADMAP.en.md")]
for pair in pairs:
    for name in pair:
        p=root/name
        text=p.read_text()
        if name in pairs[0]+pairs[1]+pairs[2]+pairs[3]+pairs[4]+pairs[8]:
            assert "v"+version in text, f"Current guide lacks version: {name}"
            assert "/releases/download/v0.3.0/" not in text, f"Obsolete install link: {name}"
        for link in re.findall(r"\[[^\]\n]*\]\(([^)\s]+)\)",text):
            if "://" in link or link.startswith("#"): continue
            path=link.split("#",1)[0]
            if path: assert (p.parent/path).is_file(), f"Broken relative link: {name}: {link}"
for name in ("docs/README.md","docs/GITHUB_CONFIGURATION.md","AGENTS.md","CONTRIBUTING.md","CODE_OF_CONDUCT.md","SUPPORT.md","SECURITY.md","docs/RELEASE_READINESS.cs.md","docs/RELEASE_READINESS.en.md","docs/MONITORING.cs.md","docs/MONITORING.en.md"):
    p=root/name
    for link in re.findall(r"\[[^\]\n]*\]\(([^)\s]+)\)",p.read_text()):
        if "://" in link or link.startswith("#"): continue
        path=link.split("#",1)[0]
        if path: assert (p.parent/path).is_file(), f"Broken relative link: {name}: {link}"
# Repository policy links in the install ZIP must not target omitted root files.
# These files exist in the source repository only, not in the package manifest.
for p in [root/"README.md",root/"README.en.md",*sorted((root/"docs").glob("*.md"))]:
    text=p.read_text()
    for link in re.findall(r"\[[^\]\n]*\]\(([^)\s]+)\)",text):
        if "://" in link or link.startswith("#"): continue
        path=link.split("#",1)[0]
        if path:
            target=(p.parent/path).resolve()
            assert target.is_file(), f"Broken relative link: {p.name}: {link}"
            assert target not in {root/n for n in ("AGENTS.md","SECURITY.md","SUPPORT.md","CONTRIBUTING.md","CODE_OF_CONDUCT.md")}, f"Packaged doc points to repository-only file: {p.name}: {link}"
    for image in re.findall(r'<img\s+[^>]*src="([^"]+)"',text):
        if "://" not in image:
            assert (p.parent/image).is_file(), f"Missing image: {p.name}: {image}"

for name in ("docs/README.md","SECURITY.md"):
    assert "v"+version in (root/name).read_text(), f"Current version absent: {name}"
for name in ("AGENTS.md","CONTRIBUTING.md","CODE_OF_CONDUCT.md","SECURITY.md","SUPPORT.md",
             ".github/CODEOWNERS",".github/dependabot.yml",".github/pull_request_template.md",
             ".github/ISSUE_TEMPLATE/config.yml",".github/ISSUE_TEMPLATE/bug_report.yml",
             ".github/ISSUE_TEMPLATE/feature_request.yml",".github/ISSUE_TEMPLATE/documentation.yml"):
    assert (root/name).is_file() and (root/name).stat().st_size>0, f"Missing community policy: {name}"

# Compare API table scope/tool groups against the executable baseline contract.
# tests/api_contract.php separately checks this baseline against runtime ToolPolicy.
contract=(root/"tests/api_contract.php").read_text()
groups=re.findall(r"\['scopes'=>\[(.*?)\],'tools'=>\[(.*?)\]\]",contract,re.S)
assert groups, "No MCP contract groups found"
expected={}
for scope_text,tool_text in groups:
    scopes=tuple(sorted(re.findall(r"'(wiki:[a-z:]+)'",scope_text)))
    tools=re.findall(r"'(core_[A-Za-z0-9]+)'",tool_text)
    assert scopes and tools and scopes not in expected, "Malformed MCP contract group"
    expected[scopes]=sorted(tools)
for name in ("docs/API.cs.md","docs/API.en.md"):
    actual={}
    for line in (root/name).read_text().splitlines():
        if not line.startswith("| ") or "\x60wiki:" not in line: continue
        cells=line.split("|")
        assert len(cells)==4, f"Invalid API table row: {name}"
        scopes=tuple(sorted(re.findall(r"\x60(wiki:[a-z:]+)\x60",cells[1])))
        tools=sorted(re.findall(r"\x60(core_[A-Za-z0-9]+)\x60",cells[2]))
        assert scopes not in actual, f"Duplicate scope row: {name}"
        actual[scopes]=tools
    assert actual==expected, f"MCP scope/tool documentation mismatch: {name}"
print("PASS bilingual current documentation, community policies, links, images and MCP contract")
