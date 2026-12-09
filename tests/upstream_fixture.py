"""Discover, verify and stage official DokuWiki release fixtures.

Metadata is obtained from the official GitHub repository. A digest supplied by
GitHub is transport/integrity evidence, not an independent publisher signature.
Unknown versions remain denied by the real plugin. Only a disposable CI checkout
may receive a temporary exact registry entry for compatibility testing.
"""
import argparse
import base64
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import tarfile

ROOT = Path(__file__).resolve().parents[1]
UPSTREAM = "repos/dokuwiki/dokuwiki"
REPO_URL = "https://github.com/dokuwiki/dokuwiki"
VERSION = re.compile(r'Release (\d{4}-\d{2}-\d{2}[a-z]?) "[A-Za-z0-9 -]+"')
SHA = re.compile(r"[0-9a-f]{40}")
DIGEST = re.compile(r"[0-9a-f]{64}")
MAX_ARCHIVE = 64 * 1024**2
MAX_EXPANDED = 512 * 1024**2

def require(ok, message):
    if not ok:
        raise ValueError(message)

def gh(path):
    return json.loads(subprocess.check_output(["gh", "api", path], text=True))

def php(code, *args):
    return subprocess.check_output(["php", "-r", 'require "src/ToolPolicy.php"; ' + code, "--", *args],
                                   cwd=ROOT, text=True)

def registry():
    result = json.loads(php(r"echo json_encode(\DokuWikiMcpOAuth\ToolPolicy::MEDIA_RELEASES);"))
    require(isinstance(result, dict) and result and all(VERSION.fullmatch(k) and SHA.fullmatch(v)
            for k, v in result.items()), "Invalid reviewed release registry")
    return result

def archive_pins():
    pins = json.loads(php(r"echo json_encode(\DokuWikiMcpOAuth\ToolPolicy::MEDIA_ARCHIVE_SHA256);"))
    require(isinstance(pins, dict) and all(VERSION.fullmatch(k) and DIGEST.fullmatch(v)
            for k,v in pins.items()), "Invalid archive digest registry")
    require(set(pins) <= set(registry()), "Archive digest without reviewed release")
    return pins

def allowed(version):
    return php(r"echo \DokuWikiMcpOAuth\ToolPolicy::supportsMediaRead($argv[1]) ? 'yes' : 'no';", version) == "yes"

def discover(selection):
    known = registry()
    if selection == "reviewed":
        version = max(known, key=lambda x: VERSION.fullmatch(x)[1])
        date = VERSION.fullmatch(version)[1]
        release = gh(UPSTREAM + "/releases/tags/release-" + date)
    else:
        require(selection == "latest", "Invalid release selection")
        release = gh(UPSTREAM + "/releases/latest")
    tag = release["tag_name"]
    require(release["draft"] is False and release["prerelease"] is False
            and re.fullmatch(r"release-\d{4}-\d{2}-\d{2}[a-z]?", tag), "Unexpected upstream release")
    date = tag.removeprefix("release-")
    commit = gh(UPSTREAM + "/commits/" + tag)["sha"]
    require(SHA.fullmatch(commit), "Invalid upstream commit")
    version_file = gh(UPSTREAM + "/contents/VERSION?ref=" + commit)
    require(version_file["encoding"] == "base64" and 0 < version_file["size"] < 256, "Invalid source VERSION")
    raw = base64.b64decode("".join(version_file["content"].split()), validate=True)
    require(len(raw) == version_file["size"], "Source VERSION size mismatch")
    version = "Release " + raw.decode("ascii").strip()
    match = VERSION.fullmatch(version)
    require(match and match[1] == date, "Tag/source VERSION mismatch")
    name = "dokuwiki-" + date + ".tgz"
    assets = [a for a in release["assets"] if a["name"] == name]
    require(len(assets) == 1, "Expected exactly one official installer asset")
    asset = assets[0]
    url = REPO_URL + "/releases/download/" + tag + "/" + name
    digest = asset.get("digest")
    require(asset["state"] == "uploaded" and asset["browser_download_url"] == url
            and type(asset["id"]) is int and asset["id"] > 0
            and type(asset["size"]) is int and 0 < asset["size"] <= MAX_ARCHIVE
            and isinstance(digest, str) and digest.startswith("sha256:")
            and DIGEST.fullmatch(digest[7:]), "Official installer metadata/digest unavailable")
    digest = digest[7:]
    require(allowed(version) == (version in known), "Exact compatibility gate mismatch")
    if version in known:
        require(known[version] == commit, "Reviewed upstream commit changed")
    if selection == "reviewed":
        require(version in known, "Selected release is not reviewed")
    pins = archive_pins()
    if version in pins:
        require(pins[version] == digest, "Reviewed archive digest changed")
    if version not in known:
        require(date > max(VERSION.fullmatch(v)[1] for v in known), "Unexpected older unreviewed release")
    return dict(tag=tag, version=version, commit=commit, asset_id=asset["id"],
                sha256=digest, size=asset["size"], url=url, reviewed=version in known,
                pinned=version in pins)

def read_metadata(path):
    value = json.loads(Path(path).read_text())
    require(type(value) is dict and set(value) == {"tag","version","commit","asset_id","sha256","size","url","reviewed","pinned"},
            "Invalid fixture metadata schema")
    match = VERSION.fullmatch(value["version"])
    require(match and value["tag"] == "release-" + match[1] and SHA.fullmatch(value["commit"])
            and DIGEST.fullmatch(value["sha256"]) and type(value["size"]) is int
            and 0 < value["size"] <= MAX_ARCHIVE and type(value["asset_id"]) is int and value["asset_id"] > 0
            and type(value["reviewed"]) is bool and type(value["pinned"]) is bool
            and value["url"] == REPO_URL + "/releases/download/" + value["tag"] + "/dokuwiki-" + match[1] + ".tgz",
            "Invalid fixture metadata values")
    return value

def hash_file(path):
    with Path(path).open("rb") as f:
        return hashlib.file_digest(f, "sha256").hexdigest()

def verify_archive(path, meta):
    path = Path(path)
    require(path.is_file() and path.stat().st_size == meta["size"] and hash_file(path) == meta["sha256"],
            "Official archive size/digest mismatch")

def download(meta, path):
    path = Path(path)
    require(not path.exists(), "Refusing to overwrite fixture")
    subprocess.run(["curl","--fail","--silent","--show-error","--location","--max-redirs","5",
                    "--proto","=https","--proto-redir","=https","--max-time","120",
                    "--max-filesize",str(MAX_ARCHIVE),"--output",str(path),meta["url"]],check=True)
    verify_archive(path, meta)

def extract(path, meta, dest):
    verify_archive(path, meta)
    dest = Path(dest)
    require(dest.is_dir() and not any(dest.iterdir()), "Fixture destination must be empty")
    seen = set()
    root = None
    size = 0
    with tarfile.open(path, "r:gz") as archive:
        for index, info in enumerate(archive):
            require(index < 50000, "Too many archive members")
            parts = info.name.rstrip("/").split("/")
            require(parts and all(p not in ("", ".", "..") and "\\" not in p for p in parts),
                    "Unsafe archive path")
            if root is None:
                root = parts[0]
            require(parts[0] == root and (info.isfile() or info.isdir()), "Unsafe archive member")
            if len(parts) == 1:
                require(info.isdir(), "Expected installer root directory")
                continue
            relative = "/".join(parts[1:])
            require(relative not in seen, "Duplicate archive member")
            seen.add(relative)
            size += info.size
            require(size <= MAX_EXPANDED, "Expanded archive exceeds limit")
            info.name = relative
            archive.extract(info, dest, filter="data")
    require((dest / "VERSION").is_file() and
            "Release " + (dest / "VERSION").read_text().strip() == meta["version"],
            "Installer VERSION mismatch")
    require((dest / "doku.php").is_file(), "Installer missing doku.php")
    print("PASS original official installer", meta["tag"], meta["commit"], meta["sha256"], flush=True)

def registry_patch(text, meta):
    version, commit = meta["version"], meta["commit"]
    require(VERSION.fullmatch(version) and SHA.fullmatch(commit), "Unsafe registry entry")
    require("'" + version + "' =>" not in text, "Version already registered")
    anchor = "    public const MEDIA_RELEASES = [\n"
    require(text.count(anchor) == 1, "Registry anchor mismatch")
    return text.replace(anchor, anchor + "        '" + version + "' => '" + commit + "',\n", 1)

def temporary_gate(meta):
    require(os.environ.get("GITHUB_ACTIONS") == "true" and os.environ.get("MCP_EPHEMERAL_UPSTREAM_TEST") == "1",
            "Temporary gate is CI-only")
    require(not allowed(meta["version"]) and not meta["reviewed"], "Expected unknown version denied")
    path = ROOT / "src/ToolPolicy.php"
    require(not subprocess.check_output(["git","status","--porcelain","--","src/ToolPolicy.php"],cwd=ROOT,text=True).strip(),
            "Dirty compatibility registry")
    path.write_text(registry_patch(path.read_text(), meta))
    require(allowed(meta["version"]), "Temporary exact gate not enabled")
    print("Temporary test checkout only; production remains fail-closed")

def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("mode", choices=["discover","download","extract","temporary-gate"])
    parser.add_argument("--selection", choices=["latest","reviewed"], default="latest")
    parser.add_argument("--metadata", required=True, type=Path)
    parser.add_argument("--archive", type=Path)
    parser.add_argument("--dest", type=Path)
    args = parser.parse_args()
    if args.mode == "discover":
        meta = discover(args.selection)
        args.metadata.write_text(json.dumps(meta,sort_keys=True)+"\n")
        print(json.dumps(meta,sort_keys=True))
    else:
        meta = read_metadata(args.metadata)
        if args.mode == "download":
            download(meta,args.archive)
        elif args.mode == "extract":
            extract(args.archive,meta,args.dest)
        else:
            temporary_gate(meta)

if __name__ == "__main__":
    main()
