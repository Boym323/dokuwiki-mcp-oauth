"""Catch obsolete current guides and broken relative Markdown links."""
from pathlib import Path
import re
root=Path(__file__).resolve().parents[1]
version=(root/"VERSION").read_text().strip()
pairs=[("README.md","README.en.md"),("docs/INSTALACE.cs.md","docs/INSTALL.md"),
("docs/PRUVODCE.cs.md","docs/SETUP.md"),("docs/CHATGPT.cs.md","docs/CHATGPT.md"),
("docs/MEDIA.cs.md","docs/MEDIA.md"),("docs/DIAGNOSTIKA.cs.md","docs/TROUBLESHOOTING.md"),
("docs/AKTUALIZACE.cs.md","docs/UPDATES.md"),("docs/MIGRACE.cs.md","docs/MIGRATION.md"),
("docs/CATALOG.cs.md","docs/CATALOG.md")]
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
for name in ("docs/README.md","docs/GITHUB_CONFIGURATION.md","CONTRIBUTING.md","CODE_OF_CONDUCT.md","SUPPORT.md","SECURITY.md","docs/RELEASE_READINESS.cs.md","docs/RELEASE_READINESS.en.md","docs/MONITORING.cs.md","docs/MONITORING.en.md"):
    p=root/name
    for link in re.findall(r"\[[^\]\n]*\]\(([^)\s]+)\)",p.read_text()):
        if "://" in link or link.startswith("#"): continue
        path=link.split("#",1)[0]
        if path: assert (p.parent/path).is_file(), f"Broken relative link: {name}: {link}"
print("PASS bilingual current documentation versions, community docs and relative links")
