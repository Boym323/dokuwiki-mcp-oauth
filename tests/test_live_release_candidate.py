"""Read-only rehearsal of the exact promotion verifier against this CI's artifact."""
import json
import os
from pathlib import Path
import tempfile

from test_signed_provenance import REPO, canonical, fingerprint, openssl, verify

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
        # Bind the actual verified installer and original numeric artifact ID
        # to a signed manifest. The ephemeral test key is never distributed,
        # not a trust anchor and not authorization to release anything.
        root=Path(tmp)
        private=root/"proof-private.pem";public=root/"proof-public.pem"
        openssl("genpkey","-algorithm","RSA","-pkeyopt","rsa_keygen_bits:3072","-out",private)
        openssl("pkey","-in",private,"-pubout","-out",public)
        pin=fingerprint(public)
        tree=run("git","rev-parse","HEAD^{tree}")
        manifest=root/"proof-manifest.json";signature=root/"proof-manifest.sig"
        document=dict(schema=1,repository=REPO,version=version,source_commit=head,source_tree=tree,
                      artifact_id=aid,archive_sha256=sha(installer),archive_bytes=installer.stat().st_size,key_id=pin)
        manifest.write_bytes(canonical(document))
        openssl("dgst","-sha256","-sign",private,"-out",signature,manifest)
        args=dict(archive=installer,manifest=manifest,signature=signature,key=public,pin=pin,expected_version=version,
                  expected_commit=head,expected_tree=tree,artifact_id=aid,minimum_version=version)
        require(verify(**args)==document,"Exact candidate signature proof mismatch")
        def rejected(**override):
            try:verify(**(args|override))
            except ValueError:return
            raise ValueError("Invalid candidate identity accepted")
        rejected(artifact_id=aid+1)
        rejected(expected_commit=("a" if head[0]!="a" else "b")+head[1:])
        rejected(expected_tree=("a" if tree[0]!="a" else "b")+tree[1:])
        bad=root/"tampered.zip"
        raw=installer.read_bytes()
        bad.write_bytes(raw[:-1]+bytes([raw[-1]^1]))
        rejected(archive=bad)
        # Ensure the original package remains intact and no signature/key
        # persists beyond TemporaryDirectory or appears in an artifact.
        require(installer.read_bytes()==original.read_bytes(),"Original installer changed")
        print("PASS signed manifest proof on actual original CI artifact",aid,head,tree,sha(installer))

if __name__=="__main__":
    main()
