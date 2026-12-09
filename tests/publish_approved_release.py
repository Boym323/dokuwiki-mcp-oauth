"""Publish an explicitly owner-authorized ordinary stable release.

Only an exact owner-merged PR with an explicit authorization marker in its
squash commit can activate this path. Never execute an artifact or upstream code.
"""
import json
import os
from pathlib import Path
import re
import tempfile
import zipfile
import stat

from auto_patch_metadata import STABLE
from upstream_fixture import ROOT, SHA, DIGEST, require
from auto_compat_release import (api, gh, run, assert_main, exact_runs, successful,
    prepare_ci, candidate, release_entries, remote_tag, verify_assets, sha, WORKFLOWS,
    pages, download_api, MAX_OUTER, immutable_assets)

REPO = "Boym323/dokuwiki-mcp-oauth"
OWNER = "Boym323"
MARKER = re.compile(r"release: authorize v([0-9.]+) \[PR ([1-9][0-9]{0,14})\]\n\n"
                    r"mcpoauth-owner-release-v2 ([0-9a-f]{40}) ([1-9][0-9]{0,14}) ([1-9][0-9]{0,14})")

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

def pr_run_identity(r,wid,repo,branch,proposal,number,base,tree,merged_at):
    # Closed PRs may have no pull_requests association in a workflow-run response.
    # An explicit run ID, same-repo event/ref, exact head (or verified merge commit),
    # and pre-merge completion remain mandatory. Never accept another PR.
    if not (r["workflow_id"]==wid and r["event"]=="pull_request"
            and r["head_repository"]["full_name"]==repo and r["repository"]["full_name"]==repo
            and r["head_branch"]==branch and r["status"]=="completed" and r["conclusion"]=="success"
            and r["created_at"]<=r["updated_at"]<=merged_at):
        return False
    associations=r.get("pull_requests") or []
    if associations and not any(p["number"]==int(number) and p.get("head",{}).get("sha")==proposal
                                and p.get("base",{}).get("sha")==base for p in associations):
        return False
    if r["head_sha"]==proposal:
        return True
    if not SHA.fullmatch(r["head_sha"]):
        return False
    merge=api("git/commits/"+r["head_sha"])
    return (merge["tree"]["sha"]==tree and [p["sha"] for p in merge["parents"]]==[base,proposal])

def verify_pr_tree(run_id,r,proposal,base,tree,version):
    # The PR package is evidence only, never the release installer. Bind the
    # actual checked-out PR merge tree to the authorized main tree.
    artifacts=[a for a in pages("actions/runs/"+run_id+"/artifacts?per_page=100","artifacts")
               if a["name"]=="mcpoauth-candidate"]
    require(len(artifacts)==1,"Expected one PR candidate artifact")
    a=artifacts[0]
    digest=a.get("digest")
    require(not a["expired"] and a["workflow_run"]["id"]==int(run_id)
            and a["workflow_run"]["head_sha"]==r["head_sha"]
            and type(a["id"]) is int and a["id"]>0 and 0<a["size_in_bytes"]<=MAX_OUTER
            and isinstance(digest,str) and digest.startswith("sha256:") and DIGEST.fullmatch(digest[7:]),
            "PR candidate artifact identity/digest invalid")
    with tempfile.TemporaryDirectory() as tmp:
        outer=Path(tmp)/"pr.zip"
        download_api("actions/artifacts/"+str(a["id"])+"/zip",outer)
        require(outer.stat().st_size==a["size_in_bytes"] and sha(outer)==digest[7:],"PR artifact digest mismatch")
        with zipfile.ZipFile(outer) as z:
            entries=z.infolist()
            require(len(entries)==4 and set(z.namelist())=={"mcpoauth-candidate.zip","mcpoauth-candidate.zip.sha256",
                      "candidate-manifest.json","release-notes.md"}
                    and sum(i.file_size for i in entries)<=24*1024**2
                    and all(not i.is_dir() and not stat.S_ISLNK(i.external_attr>>16) for i in entries),
                    "Unsafe PR artifact")
            manifest=json.loads(z.read("candidate-manifest.json"))
    require(manifest["version"]==version and manifest["source_tree"]==tree
            and SHA.fullmatch(manifest["source_commit"]),"PR CI tested a different source tree")
    source=manifest["source_commit"]
    if source!=proposal:
        merge=api("git/commits/"+source)
        require(merge["tree"]["sha"]==tree and [p["sha"] for p in merge["parents"]]==[base,proposal],
                "PR candidate is not the exact tested merge tree")
    print("PASS approved PR CI artifact tree",run_id,tree,flush=True)

def verify_authorization(head,marker):
    version,number,proposal,ci_id,php_id=marker
    require(ci_id!=php_id,"Duplicate approved CI IDs")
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
    tree=run("git","rev-parse",head+"^{tree}")
    for workflow,run_id in (("ci.yml",ci_id),("compatibility.yml",php_id)):
        r=api("actions/runs/"+run_id)
        wid=api("actions/workflows/"+workflow)["id"]
        require(r["id"]==int(run_id)
                and pr_run_identity(r,wid,REPO,pr["head"]["ref"],proposal,number,base,tree,pr["merged_at"])
                and successful(r,workflow),"Missing exact approved PR CI: "+workflow)
        if workflow=="ci.yml":
            verify_pr_tree(run_id,r,proposal,base,tree,version)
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
                and current["body"]==draft["body"] and immutable_assets(current)==immutable_assets(draft),"Draft changed")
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
