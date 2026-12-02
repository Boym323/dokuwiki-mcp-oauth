#!/usr/bin/env python3
"""Fail-closed release recovery decision; no network or credentials here."""
import json
import re
import sys
import unittest
from pathlib import Path


def release_needed(status, payload, tag):
    if not re.fullmatch(r"v(?:0|[1-9]\d*)\.(?:0|[1-9]\d*)\.(?:0|[1-9]\d*)", tag):
        raise ValueError("Invalid release tag")
    if not isinstance(payload, dict):
        raise ValueError("Invalid release API response")
    if status == 404 and payload.get("message") == "Not Found":
        return True
    if status != 200 or payload.get("tag_name") != tag:
        raise ValueError("Unexpected release API status or tag")
    if payload.get("draft") is not False or payload.get("prerelease") is not False:
        raise ValueError("Existing release is not stable; investigate manually")
    assets = payload.get("assets")
    if not isinstance(assets, list):
        raise ValueError("Invalid release assets")
    expected = {f"mcpoauth-{tag}.zip", f"mcpoauth-{tag}.zip.sha256"}
    found = {a.get("name") for a in assets if isinstance(a, dict) and a.get("state") == "uploaded"
             and type(a.get("size")) is int and a["size"] > 0}
    if not expected.issubset(found):
        raise ValueError("Existing release has incomplete assets; never overwrite")
    return False


class RecoveryTests(unittest.TestCase):
    tag = "v0.5.1"

    def published(self):
        return {"tag_name": self.tag, "draft": False, "prerelease": False,
                "assets": [{"name": n, "state": "uploaded", "size": 1}
                           for n in ("mcpoauth-v0.5.1.zip", "mcpoauth-v0.5.1.zip.sha256")]}

    def test_missing(self):
        self.assertTrue(release_needed(404, {"message": "Not Found"}, self.tag))

    def test_published(self):
        self.assertFalse(release_needed(200, self.published(), self.tag))

    def test_api_errors(self):
        for status in (301, 401, 403, 429, 500, 503):
            with self.subTest(status=status), self.assertRaises(ValueError):
                release_needed(status, {"message": "Not Found"}, self.tag)

    def test_invalid_missing(self):
        with self.assertRaises(ValueError):
            release_needed(404, {}, self.tag)

    def test_wrong_tag(self):
        with self.assertRaises(ValueError):
            release_needed(200, self.published(), "v0.5.2")

    def test_unstable(self):
        for field in ("draft", "prerelease"):
            with self.subTest(field=field), self.assertRaises(ValueError):
                release_needed(200, {**self.published(), field: True}, self.tag)

    def test_incomplete(self):
        with self.assertRaises(ValueError):
            release_needed(200, {**self.published(), "assets": []}, self.tag)

    def test_bad_tag(self):
        with self.assertRaises(ValueError):
            release_needed(404, {"message": "Not Found"}, "../bad")


if __name__ == "__main__":
    if sys.argv[1:] == ["--self-test"]:
        unittest.main(argv=[sys.argv[0]])
    elif len(sys.argv) == 4:
        needed = release_needed(int(sys.argv[1]), json.loads(Path(sys.argv[2]).read_text()), sys.argv[3])
        print("needed=" + str(needed).lower())
    else:
        sys.exit("usage: release_recovery_check.py STATUS JSON TAG | --self-test")
