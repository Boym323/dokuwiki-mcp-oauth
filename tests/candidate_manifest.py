"""Bind the exact numeric CI installer to the checked-out revision and file bytes.
No network, secrets, signing claims, publication or extraction.
"""
import hashlib
import json
from pathlib import Path, PurePosixPath
import re
import stat
import subprocess
import sys
import zipfile

ROOT = Path(__file__).resolve().parents[1]
ROOT_FILES = set("VERSION plugin.info.txt README.md README.en.md composer.json composer.lock config.example.php oauth.php mcp.php admin.php admin.svg logo.svg storage-check.php action.php remote.php".split())
ROOT_DIRS = {"src", "docs", "lang", "vendor"}

def require(ok, message):
    if not ok:
        raise ValueError(message)

def sha(data):
    return hashlib.sha256(data).hexdigest()

def git(ref):
    value = subprocess.check_output(["git", "rev-parse", ref], cwd=ROOT, text=True).strip()
    require(bool(re.fullmatch(r"[a-f0-9]{40}", value)), "Invalid Git object ID")
    return value

def manifest(package):
    require(package.is_file() and 0 < package.stat().st_size <= 16 * 1024**2, "Invalid archive size")
    version = (ROOT / "VERSION").read_text().strip()
    require(bool(re.fullmatch(r"(?:0|[1-9][0-9]{0,5})\.(?:0|[1-9][0-9]{0,5})\.(?:0|[1-9][0-9]{0,5})", version)),
            "Only a canonical stable numeric candidate is accepted")
    files = {}
    seen = set()
    expanded = 0
    with zipfile.ZipFile(package) as archive:
        for info in archive.infolist():
            name = info.filename
            require(name not in seen and len(seen) < 5000, "Duplicate or excessive ZIP entries")
            seen.add(name)
            require(name.startswith("mcpoauth/") and "\\" not in name
                    and not any(part in ("", ".", "..") for part in name.rstrip("/").split("/")),
                    "Unsafe ZIP path")
            require(not stat.S_ISLNK(info.external_attr >> 16), "ZIP symlink")
            if info.is_dir():
                continue
            relative = name[len("mcpoauth/"):]
            parts = PurePosixPath(relative).parts
            require(bool(parts) and (parts[0] in ROOT_DIRS and len(parts) > 1
                                     or len(parts) == 1 and relative in ROOT_FILES),
                    "Unexpected ZIP file")
            expanded += info.file_size
            require(expanded <= 64 * 1024**2, "Expanded ZIP too large")
            data = archive.read(info)
            require(len(data) == info.file_size, "Invalid ZIP size")
            files[relative] = {"size": len(data), "sha256": sha(data)}
        require(ROOT_FILES.issubset(files) and "vendor/autoload.php" in files
                and "docs/LICENSE.txt" in files and "docs/THIRD_PARTY.json" in files,
                "Incomplete candidate")
        require(archive.read("mcpoauth/VERSION").strip().decode("ascii") == version,
                "Candidate version mismatch")
        require(("desc v" + version + " ").encode() in archive.read("mcpoauth/plugin.info.txt"),
                "Candidate plugin metadata mismatch")
    return {"schema": 1, "version": version, "source_commit": git("HEAD"),
            "source_tree": git("HEAD^{tree}"), "archive_sha256": sha(package.read_bytes()),
            "archive_bytes": package.stat().st_size, "files": files}

def main():
    require(len(sys.argv) == 4 and sys.argv[1] in ("create", "verify"),
            "usage: candidate_manifest.py create|verify ZIP MANIFEST")
    mode, package, output = sys.argv[1], Path(sys.argv[2]), Path(sys.argv[3])
    actual = manifest(package)
    if mode == "create":
        output.write_text(json.dumps(actual, indent=2, sort_keys=True) + "\n", encoding="utf-8")
    else:
        require(json.loads(output.read_text(encoding="utf-8")) == actual,
                "Candidate source or package manifest mismatch")
    print("PASS candidate manifest", actual["source_commit"], actual["source_tree"],
          actual["archive_sha256"], len(actual["files"]), "files")

if __name__ == "__main__":
    main()
