"""Read-only release surveillance. Never executes upstream code or changes allowlist."""
import base64
import json
import re
import subprocess
from pathlib import Path
ROOT = Path(__file__).resolve().parents[1]
UPSTREAM = "repos/dokuwiki/dokuwiki"

def gh(path):
    return json.loads(subprocess.check_output(["gh", "api", path], text=True))

def php(code, *args):
    return subprocess.check_output(["php", "-r", 'require "src/ToolPolicy.php"; ' + code, *args],
                                   cwd=ROOT, text=True)

def main():
    registry = json.loads(php(r"echo json_encode(\DokuWikiMcpOAuth\ToolPolicy::MEDIA_RELEASES);"))
    assert registry and all(re.fullmatch(r"[0-9a-f]{40}", sha) for sha in registry.values())
    release = gh(UPSTREAM + "/releases/latest")
    tag = release["tag_name"]
    assert release["draft"] is False and release["prerelease"] is False
    assert re.fullmatch(r"release-\d{4}-\d{2}-\d{2}[a-z]?", tag), "Unknown upstream tag format; manual review required"
    sha = gh(UPSTREAM + "/commits/" + tag)["sha"]
    assert re.fullmatch(r"[0-9a-f]{40}", sha)
    data = gh(UPSTREAM + "/contents/VERSION?ref=" + sha)
    assert data["encoding"] == "base64" and data["size"] < 256
    version = "Release " + base64.b64decode(data["content"]).decode("ascii").strip()
    assert re.fullmatch(r'Release \d{4}-\d{2}-\d{2}[a-z]? "[A-Za-z0-9 -]+"', version)
    allowed = php(r"echo \DokuWikiMcpOAuth\ToolPolicy::supportsMediaRead($argv[1]) ? 'yes' : 'no';", version)
    print("Official upstream", tag, sha, version, "gate:", allowed)
    if version in registry:
        assert registry[version] == sha and allowed == "yes", "Reviewed version identity changed"
        print("PASS reviewed upstream identity; integration CI remains separate")
        return
    assert allowed == "no", "Unknown version incorrectly authorized"
    baseline = registry[sorted(registry)[-1]]
    delta = gh(UPSTREAM + "/compare/" + baseline + "..." + sha)
    print("Review required. Changed files (API may truncate):")
    for item in delta.get("files", []):
        print(json.dumps({"filename": item["filename"], "status": item["status"]}, ensure_ascii=True))
    raise SystemExit("New upstream release denied as expected; review source and add pinned integration fixture before allowing.")

if __name__ == "__main__":
    main()
