#!/usr/bin/env python3
"""Check both changelogs and produce bilingual release notes from VERSION."""
from datetime import date
from pathlib import Path
import os
import re
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[1]
FILES = ("docs/CHANGELOG.md", "docs/CHANGELOG.en.md")
VERSION = r"(?:0|[1-9][0-9]{0,5})\.(?:0|[1-9][0-9]{0,5})\.(?:0|[1-9][0-9]{0,5})(?:-rc\.[1-9][0-9]{0,5})?"

def version_key(v):
    core, sep, rc = v.partition("-rc.")
    return (*map(int, core.split(".")), 0 if sep else 1, int(rc) if sep else 0)


def fail(message):
    raise SystemExit("Changelog: " + message)


def read(path, unreleased):
    lines = (ROOT / path).read_text(encoding="utf-8").splitlines()
    sections = {}
    current = None
    for line in lines:
        if line.startswith("## "):
            if line == "## " + unreleased:
                current = "unreleased"
            else:
                match = re.fullmatch(r"## v(" + VERSION + r") – (\d{4}-\d{2}-\d{2})", line)
                if not match:
                    fail(f"{path}: invalid section {line}")
                try:
                    date.fromisoformat(match[2])
                except ValueError:
                    fail(f"{path}: invalid date {line}")
                current = match[1]
            if current in sections:
                fail(f"{path}: duplicate section {current}")
            sections[current] = [line]
        elif current is not None:
            sections[current].append(line)
    keys = list(sections)
    if not keys or keys[0] != "unreleased":
        fail(f"{path}: missing top unreleased section")
    if keys[1:] != sorted(keys[1:], key=version_key, reverse=True):
        fail(f"{path}: releases must be newest first")
    for v in keys[1:]:
        if not any(line.startswith("- ") and not line.startswith("- [PR #") for line in sections[v][1:]):
            fail(f"{path}: empty release {v}")
    return sections


def main():
    assert version_key("1.0.0-rc.1") < version_key("1.0.0-rc.2") < version_key("1.0.0")
    assert version_key("0.8.2") < version_key("1.0.0-rc.1")
    current = (ROOT / "VERSION").read_text().strip()
    if not re.fullmatch(VERSION, current):
        fail("invalid VERSION")
    cs, en = (read(p, heading) for p, heading in zip(FILES, ("Nevydáno", "Unreleased")))
    if list(cs) != list(en) or list(cs)[1:2] != [current]:
        fail("both languages must contain the same versions; latest must match VERSION")
    for version in list(cs)[1:]:
        if cs[version][0] != en[version][0]:
            fail(f"date mismatch for {version}")
    base = os.environ.get("CHANGELOG_BASE", "")
    if base:
        if not re.fullmatch(r"[a-f0-9]{40}", base):
            fail("invalid base commit")
        changed = set(subprocess.check_output(
            ["git", "diff", "--name-only", base + "...HEAD"], cwd=ROOT, text=True
        ).splitlines())
        functional = any(
            p.startswith(("src/", "lang/", ".github/workflows/", "tests/")) or p in {
                "VERSION", "admin.php", "mcp.php", "oauth.php", "storage-check.php", "action.php", "remote.php",
                "composer.json", "composer.lock", "plugin.info.txt", "config.example.php"
            } for p in changed
        )
        if functional and not set(FILES).issubset(changed):
            fail("functional, test or CI PRs must update both changelog files")
    print("PASS bilingual changelog: " + ", ".join(list(cs)[1:]))
    if len(sys.argv) > 1:
        if len(sys.argv) != 2:
            fail("usage: check_changelog.py [release-notes-output]")
        body = "# DokuWiki MCP OAuth v" + current + "\n\n"
        body += "## Čeština\n\n" + "\n".join(cs[current][1:]).strip() + "\n\n"
        body += "## English\n\n" + "\n".join(en[current][1:]).strip() + "\n\n"
        body += "Validate each deployment / Ověřte každé nasazení. Independent security review is required for ordinary releases; the documented owner-approved VERSION-only compatibility exception has separate exact-source, CI and publication gates.\n"
        Path(sys.argv[1]).write_text(body, encoding="utf-8")


if __name__ == "__main__":
    main()
