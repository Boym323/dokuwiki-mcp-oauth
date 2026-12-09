"""Main-only automatic patch promotion. Never runs upstream archives or proposal code.

The only publication authority is the owner-approved VERSION-only compatibility
merge, bound to its exact original and merge workflow runs, proposal and tree.
A failure or partial draft is left untouched for explicit maintainer recovery.
"""
import hashlib
import json
import os
from pathlib import Path
import re
import stat
import subprocess
import tempfile
import zipfile

from upstream_fixture import ROOT, VERSION as UPSTREAM_VERSION, SHA, DIGEST, discover, require
from auto_patch_metadata import STABLE, next_version
from propose_upstream_compatibility import (REPO, WORKFLOWS, ID, api, pages, gh, run,
    current_main, expected_files, expected_commit, original_run_ok, run_date, job_result, strict_rules)
from candidate_manifest import manifest, ROOT_FILES, ROOT_DIRS

MARKER = re.compile(r"compat: automatic patch \[PR ([1-9][0-9]{0,14})\]\n\n"
                    r"mcpoauth-auto-patch-v1 ([1-9][0-9]{0,14}) ([1-9][0-9]{0,14}) ([0-9a-f]{40})")
MAX_OUTER = 16*1024**2

def parse_marker(message):
    match=MARKER.fullmatch(message)
    return match.groups() if match else None

def exact_version(version,previous):
    return STABLE.fullmatch(version) is not None and STABLE.fullmatch(previous) is not None and version==next_version(previous)

def git_bytes(ref,name):
    return subprocess.check_output(["git","show",ref+":"+name],cwd=ROOT)

def assert_main(head):
    require(current_main()==head and run("git","rev-parse","HEAD")==head,"Main changed")

def exact_runs(workflow,head,branch,events,number=None):
    wid=api("actions/workflows/"+workflow)["id"]
    runs=pages("actions/workflows/"+workflow+"/runs?head_sha="+head+"&per_page=100","workflow_runs")
    valid=[r for r in runs if r["workflow_id"]==wid and r["head_sha"]==head
           and r["head_branch"]==branch and r["event"] in events
           and r["head_repository"]["full_name"]==REPO and r["repository"]["full_name"]==REPO
           and (r["event"]!="pull_request" or any(p["number"]==number for p in r["pull_requests"]))]
    if not valid:
        return None
    latest=max(valid,key=lambda r:(r["run_number"],r["run_attempt"],r["id"]))
    return latest

def successful(r,workflow):
    return (r is not None and r["status"]=="completed" and r["conclusion"]=="success"
            and job_result(pages("actions/runs/"+str(r["id"])+"/jobs?filter=latest&per_page=100","jobs"),
                           WORKFLOWS[workflow],("eligibility","propose") if workflow=="upstream-compatibility.yml" else ()))

def verify_provenance(head,marker):
    number,origin,merge_run,proposal=marker
    require(origin!=merge_run,"Unexpected origin/merge run identity")
    parents=run("git","rev-list","--parents","-n","1",head).split()
    require(len(parents)==2 and parents[0]==head and SHA.fullmatch(parents[1]),"Not a single-parent squash")
    base=parents[1]
    previous=git_bytes(base,"VERSION").decode("ascii").strip()
    version=(ROOT/"VERSION").read_text().strip()
    require(exact_version(version,previous),"Not the immediate stable patch")
    latest=api("releases/latest")
    require(latest["tag_name"]=="v"+previous and not latest["draft"] and not latest["prerelease"]
            and api("commits/v"+previous)["sha"]==base,"Published baseline changed or contains unrelated commits")
    pr=api("pulls/"+number)
    require(pr["merged"] is True and pr["state"]=="closed" and pr["merged_by"]["login"]=="github-actions[bot]"
            and pr["user"]["login"]=="github-actions[bot]" and pr["merge_commit_sha"]==head
            and pr["base"]["ref"]=="main" and pr["base"]["repo"]["full_name"]==REPO
            and pr["head"]["repo"]["full_name"]==REPO and pr["head"]["sha"]==proposal
            and pr["commits"]==1,"Not an exact bot-merged compatibility proposal")
    require(original_run_ok(origin,base) and original_run_ok(merge_run,base),"Trusted proposal/merge run incomplete or unsuccessful")
    meta=discover("latest")
    require(meta["reviewed"] and meta["pinned"],"Current official upstream is not reviewed/pinned")
    upstream_date=UPSTREAM_VERSION.fullmatch(meta["version"])[1]
    branch="automation/dokuwiki-"+upstream_date+"-"+meta["commit"][:12]+"-"+meta["sha256"][:12]
    require(pr["head"]["ref"]==branch,"Unexpected proposal branch")
    # Fetch the inert Git objects only; never checkout or execute proposal/base files.
    run("git","fetch","--no-tags","origin","refs/pull/"+number+"/head")
    require(run("git","rev-parse","FETCH_HEAD")==proposal
            and run("git","rev-list","--parents","-n","1",proposal)==proposal+" "+base
            and run("git","rev-parse",proposal+"^{tree}")==run("git","rev-parse",head+"^{tree}"),
            "Proposal/merge tree or ancestry mismatch")
    old_meta=dict(meta,reviewed=False,pinned=False)
    require(run("git","show","-s","--format=%B",proposal)==expected_commit(old_meta,origin,True),"Wrong automatic proposal marker")
    expected=expected_files(old_meta,origin,run_date(origin),read=lambda name:git_bytes(base,name).decode("utf-8"))
    require(set(run("git","diff","--name-status",base,head).splitlines())=={"M\t"+f for f in expected}
            and not run("git","diff","--summary",base,head),"Unexpected changed paths or modes")
    for name,value in expected.items():
        require(git_bytes(head,name)==value.encode("utf-8"),"Unexpected release content: "+name)
    # Revalidate exact-head CI before accepting the merged proposal.
    for workflow in WORKFLOWS:
        r=exact_runs(workflow,proposal,branch,("pull_request","workflow_dispatch"),int(number))
        require(successful(r,workflow),"Missing or unsuccessful proposal CI: "+workflow)
    require(strict_rules(),"Strict branch protection not established")
    return base,previous,version

def prepare_ci(head):
    result={}
    for workflow in WORKFLOWS:
        r=exact_runs(workflow,head,"main",("push","workflow_dispatch"))
        if r is None:
            assert_main(head)
            gh("api","--method","POST","repos/"+REPO+"/actions/workflows/"+workflow+"/dispatches","-f","ref=main")
            print("Dispatched exact main CI:",workflow)
        elif successful(r,workflow):
            result[workflow]=r["id"]
        else:
            print("Main CI not successful:",workflow,r["status"],r["conclusion"])
    return result if len(result)==len(WORKFLOWS) else None

def sha(path):
    with Path(path).open("rb") as f:
        return hashlib.file_digest(f,"sha256").hexdigest()

def download_command(path):
    # Actions ZIP endpoint returns a redirect and requires the normal JSON
    # media type. Only release asset downloads request octet-stream.
    if re.fullmatch(r"actions/artifacts/[1-9][0-9]{0,14}/zip",path):
        accept="application/vnd.github+json"
    elif re.fullmatch(r"releases/assets/[1-9][0-9]{0,14}",path):
        accept="application/octet-stream"
    else:
        raise ValueError("Unexpected binary download endpoint")
    return ["gh","api","-H","Accept: "+accept,"repos/"+REPO+"/"+path]

def download_api(path,dest):
    with Path(dest).open("xb") as f:
        subprocess.run(download_command(path),cwd=ROOT,stdout=f,check=True,timeout=120)

def candidate(work,head,run_id,version,*,artifact_head=None):
    # PR evidence uses a synthetic merge checkout while the API records PR head.
    # Publication callers omit artifact_head and require exact main on both sides.
    expected_head=head if artifact_head is None else artifact_head
    require(SHA.fullmatch(head) and SHA.fullmatch(expected_head),"Invalid candidate commit")
    assets=[a for a in pages("actions/runs/"+str(run_id)+"/artifacts?per_page=100","artifacts")
            if a["name"]=="mcpoauth-candidate"]
    require(len(assets)==1,"Expected one original candidate artifact")
    a=assets[0]
    digest=a.get("digest")
    require(not a["expired"] and a["workflow_run"]["id"]==int(run_id)
            and a["workflow_run"]["head_sha"]==expected_head and
            type(a["id"]) is int and a["id"]>0 and 0<a["size_in_bytes"]<=MAX_OUTER and
            isinstance(digest,str) and digest.startswith("sha256:") and DIGEST.fullmatch(digest[7:]),
            "Invalid candidate artifact metadata")
    outer=work/"outer.zip"
    download_api("actions/artifacts/"+str(a["id"])+"/zip",outer)
    require(outer.stat().st_size==a["size_in_bytes"] and sha(outer)==digest[7:],"Original outer artifact digest mismatch")
    names={"mcpoauth-candidate.zip","mcpoauth-candidate.zip.sha256","candidate-manifest.json","release-notes.md"}
    with zipfile.ZipFile(outer) as z:
        entries=z.infolist()
        require(len(entries)==len(names) and set(z.namelist())==names
                and all(not i.is_dir() and not stat.S_ISLNK(i.external_attr>>16) for i in entries)
                and sum(i.file_size for i in entries)<=24*1024**2,"Unsafe outer archive")
        for i in entries:
            (work/i.filename).write_bytes(z.read(i))
    zip_path=work/"mcpoauth-candidate.zip"
    m=manifest(zip_path)
    require(m==json.loads((work/"candidate-manifest.json").read_text()) and m["version"]==version
            and m["source_commit"]==head,"Candidate manifest mismatch")
    digest_zip=sha(zip_path)
    require((work/"mcpoauth-candidate.zip.sha256").read_text()==digest_zip+"  mcpoauth-candidate.zip\n",
            "Candidate checksum file mismatch")
    # Independently bind every packaged non-vendor byte to the reviewed Git tree.
    names_git=subprocess.check_output(["git","ls-files","-z"],cwd=ROOT).decode("utf-8").split("\0")
    tracked={n for n in names_git if n in ROOT_FILES or n.split("/",1)[0] in ROOT_DIRS-{"vendor"}}
    packaged={n for n in m["files"] if not n.startswith("vendor/")}
    require(tracked==packaged,"Packaged source set does not equal tracked source")
    for name in tracked:
        data=git_bytes(head,name)
        require(m["files"][name]=={"size":len(data),"sha256":hashlib.sha256(data).hexdigest()},
                "Packaged source byte mismatch: "+name)
    verified=work/"verified-notes.md"
    subprocess.run(["python3",str(ROOT/"tests/check_changelog.py"),str(verified)],cwd=ROOT,check=True)
    require(verified.read_bytes()==(work/"release-notes.md").read_bytes(),"Release notes mismatch")
    name="mcpoauth-v"+version+".zip"
    installer=work/name
    zip_path.rename(installer)
    checksum=work/(name+".sha256")
    checksum.write_text(digest_zip+"  "+name+"\n")
    return a["id"],installer,checksum,verified

def release_entries(tag):
    return [r for r in pages("releases?per_page=100") if r["tag_name"]==tag]

def remote_tag(tag):
    return run("git","ls-remote","--tags","origin","refs/tags/"+tag,"refs/tags/"+tag+"^{}")

def immutable_assets(release):
    # Downloads may update download_count/updated_at; compare only immutable
    # identity/content fields, not mutable counters.
    return sorted((a["id"],a["name"],a["size"],a["state"],a.get("digest"))
                  for a in release["assets"])

def verify_assets(release,head,files,work,expect_draft):
    require(release["draft"] is expect_draft and release["prerelease"] is False
            and release["target_commitish"]==head and len(release["assets"])==len(files),"Unexpected release state")
    assets={a["name"]:a for a in release["assets"]}
    require(set(assets)=={f.name for f in files},"Unexpected release asset names")
    for path in files:
        a=assets[path.name]
        require(a["state"]=="uploaded" and a["size"]==path.stat().st_size
                and a.get("digest")=="sha256:"+sha(path),"Release asset digest mismatch")
        downloaded=work/("roundtrip-"+str(expect_draft)+"-"+path.name)
        download_api("releases/assets/"+str(a["id"]),downloaded)
        require(downloaded.read_bytes()==path.read_bytes(),"Release asset bytes differ")

def main():
    require(os.environ.get("GITHUB_ACTIONS")=="true" and os.environ.get("GITHUB_REPOSITORY")==REPO
            and os.environ.get("GITHUB_REF")=="refs/heads/main"
            and os.environ.get("GITHUB_EVENT_NAME") in ("schedule","workflow_dispatch"),"Trusted main only")
    head=os.environ["GITHUB_SHA"]
    require(SHA.fullmatch(head) and not run("git","status","--porcelain"),"Invalid trusted checkout")
    assert_main(head)
    marker=parse_marker(run("git","show","-s","--format=%B",head))
    if marker is None:
        print("No eligible automatic patch merge at current main; no publication")
        return
    version=(ROOT/"VERSION").read_text().strip()
    require(STABLE.fullmatch(version),"Invalid stable candidate")
    tag="v"+version
    existing=release_entries(tag)
    if existing:
        if len(existing)==1 and not existing[0]["draft"] and not existing[0]["prerelease"] and api("commits/"+tag)["sha"]==head:
            print("Already published; no assets modified")
            return
        raise ValueError("Existing/partial release: manual recovery only")
    require(not remote_tag(tag),"Existing tag: manual recovery only")
    base,previous,version=verify_provenance(head,marker)
    runs=prepare_ci(head)
    if runs is None:
        print("Awaiting successful exact main CI; no publication")
        return
    with tempfile.TemporaryDirectory() as tmp:
        work=Path(tmp)
        artifact,installer,checksum,notes=candidate(work,head,runs["ci.yml"],version)
        assert_main(head)
        require(api("releases/latest")["tag_name"]=="v"+previous and api("commits/v"+previous)["sha"]==base
                and not release_entries(tag) and not remote_tag(tag) and strict_rules(),
                "Publication baseline/rules changed")
        final_notes=work/"final-notes.md"
        final_notes.write_text(notes.read_text()+"\n\n"
            +"Automated VERSION-only compatibility patch under owner-approved policy; not an independent audit or deployment.\n"
            +"Automatická kompatibilitní oprava pouze VERSION podle schválené politiky; nejde o nezávislý audit ani nasazení.\n\n"
            +"Commit: "+head+"\n\nPR: #"+marker[0]+"\n\nCI: "+", ".join(str(x) for x in runs.values())
            +"\n\nArtifact: "+str(artifact)+"\n\nInstaller SHA-256: "+sha(installer)+"\n")
        gh("release","create",tag,str(installer),str(checksum),"--target",head,"--draft","--latest=false",
           "--title",tag,"--notes-file",str(final_notes),"--repo",REPO)
        staged=release_entries(tag)
        require(len(staged)==1,"Expected one draft")
        draft=staged[0]
        verify_assets(draft,head,(installer,checksum),work,True)
        assert_main(head)
        require(api("releases/latest")["tag_name"]=="v"+previous and api("commits/v"+previous)["sha"]==base
                and strict_rules(),"Publication baseline changed after staging")
        require(all(successful(exact_runs(w,head,"main",("push","workflow_dispatch")),w)
                    for w in WORKFLOWS),"Main CI changed after staging")
        # No overwrite/rebuild. Publish only the already verified draft ID.
        current=api("releases/"+str(draft["id"]))
        require(current["draft"] and current["tag_name"]==tag and current["target_commitish"]==head
                and current["body"]==draft["body"] and immutable_assets(current)==immutable_assets(draft),"Draft changed")
        assert_main(head)
        published=json.loads(gh("api","--method","PATCH","repos/"+REPO+"/releases/"+str(draft["id"]),
                                "-F","draft=false","-f","make_latest=true"))
        require(published["id"]==draft["id"] and published["tag_name"]==tag,"Unexpected publication response")
        require(api("commits/"+tag)["sha"]==head and api("releases/latest")["id"]==published["id"],
                "Published tag/latest mismatch")
        verify_assets(published,head,(installer,checksum),work,False)
        print("PASS automatic compatibility patch publication:",tag,head,sha(installer))

if __name__=="__main__":
    main()
