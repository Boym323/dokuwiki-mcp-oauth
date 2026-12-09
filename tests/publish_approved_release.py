"""Publish an explicitly owner-authorized ordinary stable release.

Only an exact owner-merged PR with an explicit authorization marker in its
squash commit can activate this path. Never execute an artifact or upstream code.
"""
import json
import os
from pathlib import Path
import re
import tempfile

from auto_patch_metadata import STABLE
from upstream_fixture import ROOT, SHA, require
from auto_compat_release import (api, gh, run, assert_main, exact_runs, successful,
    prepare_ci, candidate, release_entries, remote_tag, verify_assets, sha, WORKFLOWS)

REPO = "Boym323/dokuwiki-mcp-oauth"
OWNER = "Boym323"
MARKER = re.compile(r"release: authorize v([0-9.]+) \[PR ([1-9][0-9]{0,14})\]\n\n"
                    r"mcpoauth-owner-release-v1 ([0-9a-f]{40})")

def parse_marker(message):
    m=MARKER.fullmatch(message)
    return m.groups() if m and STABLE.fullmatch(m[1]) else None

def version_key(value):
    require(STABLE.fullmatch(value),"Invalid numeric release version")
    return tuple(map(int,value.split(".")))

def authorized_pr(pr,head,proposal,number):
    return (pr["number"]==int(number) and pr["merged"] is True and pr["state"]=="closed"
            and pr["merged_by"]["login"]==OWNER and pr["merge_commit_sha"]==head
            and pr["base"]["ref"]=="main" and pr["base"]["repo"]["full_name"]==REPO
            and pr["head"]["repo"]["full_name"]==REPO and pr["head"]["sha"]==proposal)

def verify_authorization(head,marker):
    version,number,proposal=marker
    require((ROOT/"VERSION").read_text().strip()==version,"Approval version differs from VERSION")
    pr=api("pulls/"+number)
    require(authorized_pr(pr,head,proposal,number),"Not an exact owner-authorized merge")
    parents=run("git","rev-list","--parents","-n","1",head).split()
    require(len(parents)==2 and parents[0]==head and SHA.fullmatch(parents[1]),"Expected squash merge")
    base=parents[1]
    run("git","fetch","--no-tags","origin","refs/pull/"+number+"/head")
    require(run("git","rev-parse","FETCH_HEAD")==proposal
            and run("git","rev-parse",proposal+"^{tree}")==run("git","rev-parse",head+"^{tree}")
            and run("git","merge-base",base,proposal)==base,"Approved PR tree or base differs")
    for workflow in ("ci.yml","compatibility.yml"):
        r=exact_runs(workflow,proposal,pr["head"]["ref"],("pull_request",),int(number))
        require(successful(r,workflow),"Missing exact approved PR CI: "+workflow)
    latest=api("releases/latest")
    previous=latest["tag_name"]
    require(previous.startswith("v") and not latest["draft"] and not latest["prerelease"]
            and version_key(previous[1:])<version_key(version),"Not a new stable release")
    previous_commit=api("commits/"+previous)["sha"]
    require(SHA.fullmatch(previous_commit) and run("git","merge-base",previous_commit,head)==previous_commit,
            "Published predecessor is not an ancestor")
    return version,previous,previous_commit

def baseline(head,previous,previous_commit,tag):
    assert_main(head)
    latest=api("releases/latest")
    require(latest["tag_name"]==previous and not latest["draft"] and not latest["prerelease"]
            and api("commits/"+previous)["sha"]==previous_commit,"Published baseline changed")
    require(not release_entries(tag) and not remote_tag(tag),"Existing release/tag; no overwrite")

def main():
    require(os.environ.get("GITHUB_ACTIONS")=="true" and os.environ.get("GITHUB_REPOSITORY")==REPO
            and os.environ.get("GITHUB_REF")=="refs/heads/main"
            and os.environ.get("GITHUB_EVENT_NAME") in ("push","schedule","workflow_dispatch","workflow_run"),
            "Trusted main only")
    head=os.environ["GITHUB_SHA"]
    require(SHA.fullmatch(head) and not run("git","status","--porcelain"),"Invalid checkout")
    assert_main(head)
    marker=parse_marker(run("git","show","-s","--format=%B",head))
    if marker is None:
        print("No explicit ordinary release approval; no publication")
        return
    version=marker[0]
    tag="v"+version
    existing=release_entries(tag)
    if existing:
        if len(existing)==1 and not existing[0]["draft"] and not existing[0]["prerelease"] and api("commits/"+tag)["sha"]==head:
            print("Already published; no assets modified")
            return
        raise ValueError("Existing/partial release: manual recovery only")
    require(not remote_tag(tag),"Existing tag: manual recovery only")
    version,previous,previous_commit=verify_authorization(head,marker)
    runs=prepare_ci(head)
    if runs is None:
        print("Awaiting exact main CI; no publication")
        return
    with tempfile.TemporaryDirectory() as tmp:
        work=Path(tmp)
        artifact,installer,checksum,notes=candidate(work,head,runs["ci.yml"],version)
        baseline(head,previous,previous_commit,tag)
        require(verify_authorization(head,marker)==(version,previous,previous_commit),"Approval changed")
        final_notes=work/"approved-notes.md"
        final_notes.write_text(notes.read_text()+"\n\n"
            +"Publication explicitly approved by the repository owner; this does not establish independent security review or operational acceptance.\n"
            +"Publikaci výslovně schválil vlastník; nejde o potvrzení nezávislého bezpečnostního auditu ani provozní akceptace.\n\n"
            +"Commit: "+head+"\n\nPR: #"+marker[1]+"\n\nCI: "+", ".join(str(x) for x in runs.values())
            +"\n\nArtifact: "+str(artifact)+"\n\nInstaller SHA-256: "+sha(installer)+"\n")
        gh("release","create",tag,str(installer),str(checksum),"--target",head,"--draft","--latest=false",
           "--title",tag,"--notes-file",str(final_notes),"--repo",REPO)
        staged=release_entries(tag)
        require(len(staged)==1,"Expected one draft")
        draft=staged[0]
        verify_assets(draft,head,(installer,checksum),work,True)
        assert_main(head)
        require(verify_authorization(head,marker)==(version,previous,previous_commit),"Approval changed")
        # Require the original successful run IDs to remain the selected exact runs.
        require(all((r:=exact_runs(w,head,"main",("push","workflow_dispatch"))) is not None
                    and r["id"]==runs[w] and successful(r,w) for w in WORKFLOWS),"Main CI changed")
        current=api("releases/"+str(draft["id"]))
        require(current["draft"] and current["tag_name"]==tag and current["target_commitish"]==head
                and current["body"]==draft["body"] and current["assets"]==draft["assets"],"Draft changed")
        assert_main(head)
        require(not remote_tag(tag),"Tag appeared before publication")
        published=json.loads(gh("api","--method","PATCH","repos/"+REPO+"/releases/"+str(draft["id"]),
                                "-F","draft=false","-f","make_latest=true"))
        require(published["id"]==draft["id"] and published["tag_name"]==tag,"Unexpected publication response")
        require(api("commits/"+tag)["sha"]==head and api("releases/latest")["id"]==published["id"],
                "Published tag/latest mismatch")
        verify_assets(published,head,(installer,checksum),work,False)
        print("PASS explicitly authorized stable release:",tag,head,sha(installer))

if __name__=="__main__":
    main()
