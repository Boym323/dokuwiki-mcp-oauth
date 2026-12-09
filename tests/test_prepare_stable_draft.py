"""Invalid inputs must fail before any GitHub CLI access (no network or release)."""
from pathlib import Path
import os
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[1]
SCRIPT = ROOT / "tests/prepare_stable_draft.sh"

def main():
    with tempfile.TemporaryDirectory() as tmp:
        tmp = Path(tmp)
        mark = tmp / "gh-called"
        fake = tmp / "gh"
        fake.write_text("#!/bin/sh\nprintf called > \"$MARK\"\nexit 99\n")
        fake.chmod(0o700)
        env = dict(os.environ, PATH=str(tmp) + os.pathsep + os.environ["PATH"],
                   MARK=str(mark), GH_REPO="Boym323/dokuwiki-mcp-oauth",
                   GITHUB_REF="refs/heads/main", GITHUB_EVENT_NAME="workflow_dispatch",
                   OPERATION="verify", CANDIDATE="a"*40, OUTER_HASH="b"*64,
                   INSTALLER_HASH="c"*64, CI_RUN="123", COMPAT_RUN="456", ARTIFACT="789",
                   GITHUB_SHA="a"*40)
        cases = [
            {"GH_REPO": "other/repo"}, {"GITHUB_REF": "refs/heads/feature"},
            {"GITHUB_EVENT_NAME": "push"}, {"OPERATION": "publish"},
            {"CANDIDATE": "main"}, {"OUTER_HASH": "b"*63},
            {"INSTALLER_HASH": "C"*64}, {"CI_RUN": "-1"},
            {"COMPAT_RUN": "123"}, {"ARTIFACT": "1; touch bad"},
            {"ARTIFACT": "99999999999999999999"},
        ]
        for change in cases:
            result = subprocess.run(["bash", str(SCRIPT)], cwd=ROOT, env=dict(env, **change),
                                    capture_output=True, timeout=5)
            assert result.returncode != 0 and not mark.exists(), change
        print("PASS draft staging rejects unsafe inputs before GitHub access:", len(cases))

if __name__ == "__main__":
    main()
