"""Verify original locked production licence notices and the packaged copies.

Git blob IDs identify upstream licence file bytes, not a signature or legal audit.
An intentional dependency change requires a reviewed inventory update.
"""
import hashlib
import json
from pathlib import Path
import sys
import zipfile

ROOT = Path(__file__).resolve().parents[1]
GPL_BLOB = "d159169d1050894d3ea3b98e1c965c4058208fe1"

def require(ok, message):
    if not ok:
        raise ValueError(message)

def git_blob(data):
    return hashlib.sha1(b"blob " + str(len(data)).encode("ascii") + b"\0" + data,
                        usedforsecurity=False).hexdigest()

def verify_notice(read, path, expected):
    try:
        data = read(path)
    except (OSError, KeyError) as exc:
        raise ValueError(f"Missing licence notice: {path}") from exc
    require(bool(data) and git_blob(data) == expected, f"Licence notice changed: {path}")

def self_test():
    sample = b"synthetic notice"
    expected = git_blob(sample)
    verify_notice(lambda _: sample, "fixture", expected)
    for reader in (lambda _: b"changed", lambda _: b"", lambda _: {}["fixture"]):
        try:
            verify_notice(reader, "fixture", expected)
        except ValueError:
            continue
        raise AssertionError("Invalid notice accepted")

def main():
    self_test()
    require(len(sys.argv) in (1, 2), "usage: check_licenses.py [candidate.zip]")
    read = lambda rel: (ROOT / rel).read_bytes()
    lock = json.loads(read("composer.lock"))
    project = json.loads(read("composer.json"))
    inventory = json.loads(read("docs/THIRD_PARTY.json"))
    require(project.get("license") == inventory.get("project_license") == "GPL-2.0-only",
            "Project licence metadata mismatch")
    require(inventory.get("schema") == 1 and inventory.get("project_license_git_blob") == GPL_BLOB,
            "Unexpected inventory schema or GPL text")
    verify_notice(read, "LICENSE", GPL_BLOB)
    verify_notice(read, "docs/LICENSE.txt", GPL_BLOB)
    packages = lock["packages"]
    entries = inventory["packages"]
    by_name = {entry["name"]: entry for entry in entries}
    require(len(by_name) == len(entries) == len(packages), "Incomplete or duplicate licence inventory")
    require(set(by_name) == {package["name"] for package in packages}, "Inventory package set mismatch")
    expected = {"docs/LICENSE.txt": GPL_BLOB}
    for package in packages:
        name = package["name"]
        entry = by_name[name]
        require(entry["version"] == package["version"]
                and entry["license"] == package["license"]
                and entry["source_url"] == package["source"]["url"]
                and entry["source_reference"] == package["source"]["reference"],
                f"Locked dependency licence review required: {name}")
        require(package["license"] in (["MIT"], ["BSD-3-Clause"]),
                f"Unreviewed dependency licence: {name}")
        path = f"vendor/{name}/LICENSE"
        require(entry["notice"] == path, f"Unexpected licence path: {name}")
        expected[path] = entry["notice_git_blob"]
        verify_notice(read, path, expected[path])
    # The installed package set must match the production lock, not dev extras.
    installed = json.loads(read("vendor/composer/installed.json"))
    installed_by_name = {package["name"]: package for package in installed["packages"]}
    require(set(installed_by_name) == set(by_name), "Installed production packages differ from lock")
    for package in packages:
        actual = installed_by_name[package["name"]]
        require(actual["version"] == package["version"]
                and actual["source"]["reference"] == package["source"]["reference"],
                f"Installed version/reference mismatch: {package['name']}")
    if len(sys.argv) == 2:
        with zipfile.ZipFile(sys.argv[1]) as archive:
            names = archive.namelist()
            require(len(names) == len(set(names)), "Duplicate ZIP entries")
            packed = lambda rel: archive.read("mcpoauth/" + rel)
            for path, digest in expected.items():
                verify_notice(packed, path, digest)
            for path in ("composer.json", "composer.lock", "docs/THIRD_PARTY.json",
                         "vendor/composer/installed.json"):
                require(packed(path) == read(path), f"Packaged licence metadata mismatch: {path}")
            require("mcpoauth/LICENSE" not in names,
                    "Root LICENSE is intentionally excluded for historical updater compatibility")
    print(f"PASS GPLv2 text and {len(packages)} locked original notices"
          + (" in candidate ZIP" if len(sys.argv) == 2 else " in installed dependencies"))

if __name__ == "__main__":
    main()
