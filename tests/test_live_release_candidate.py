"""Read-only rehearsal of the exact promotion verifier against this CI's artifact."""
import json
import os
from pathlib import Path
import tempfile

from auto_compat_release import candidate, run, sha
from upstream_fixture import ROOT, require, SHA

def main():
    require(os.environ.get("GITHUB_ACTIONS")=="true" and
            os.environ.get("GITHUB_REPOSITORY")=="Boym323/dokuwiki-mcp-oauth","CI only")
    event=os.environ["GITHUB_EVENT_NAME"]
    head=os.environ["GITHUB_SHA"]
    require(SHA.fullmatch(head) and run("git","rev-parse","HEAD")==head,"Checkout mismatch")
    if event=="pull_request":
        pr=json.loads(Path(os.environ["GITHUB_EVENT_PATH"]).read_text())["pull_request"]
        artifact_head=pr["head"]["sha"]
    else:
        require(event in ("push","workflow_dispatch"),"Unexpected CI event")
        artifact_head=head
    version=(ROOT/"VERSION").read_text().strip()
    with tempfile.TemporaryDirectory() as tmp:
        aid,installer,checksum,notes=candidate(Path(tmp),head,int(os.environ["GITHUB_RUN_ID"]),
                                              version,artifact_head=artifact_head)
        original=ROOT/"candidate/mcpoauth-candidate.zip"
        require(installer.read_bytes()==original.read_bytes(),"Two download transports differ")
        require(notes.read_bytes()==(ROOT/"candidate/release-notes.md").read_bytes(),"Notes differ")
        print("PASS live release candidate transport and source verification",aid,sha(installer))

if __name__=="__main__":
    main()
