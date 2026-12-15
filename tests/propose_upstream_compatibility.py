"""Trusted main-only controller. Never executes upstream or proposal code.
Policy approval is not a fabricated GitHub review. Existing branch rules apply.
"""
import argparse
import json
import os
from pathlib import Path
import re
import subprocess
from upstream_fixture import ROOT, VERSION, SHA, discover, read_metadata, registry_patch, require
from auto_patch_metadata import EXTRA_FILES, STABLE, patch_metadata

REPO = "Boym323/dokuwiki-mcp-oauth"
FILES = ["src/ToolPolicy.php", "docs/CHANGELOG.md", "docs/CHANGELOG.en.md",
         "docs/COMPATIBILITY.cs.md", "docs/COMPATIBILITY.en.md"]
WORKFLOWS = {
    "ci.yml": {"verify (8.4, cli, c)", "verify (8.5, cli, c)",
               "verify (8.4, nginx-fpm, c)", "verify (8.4, nginx-fpm-opcache-apache, c)",
               "verify (8.4, cli, reviewed-latest)", "verify (8.5, cli, reviewed-latest)",
               "artifact_roundtrip"},
    "compatibility.yml": {"php (8.4)", "php (8.5)"},
    "upstream-compatibility.yml": {"discover", "test (8.4)", "test (8.5)"},
}
ID = re.compile(r"[1-9][0-9]{0,14}")

def run(*args):
    return subprocess.check_output(args,cwd=ROOT,text=True).strip()

def gh(*args):
    return run("gh",*args)

def api(path):
    return json.loads(gh("api", "repos/"+REPO+"/"+path))

def pages(path,key=None):
    raw=json.loads(gh("api","--paginate","--slurp","repos/"+REPO+"/"+path))
    return [item for page in raw for item in (page[key] if key else page)]

def current_main():
    return api("git/ref/heads/main")["object"]["sha"]

def add_at(text,anchor,value):
    require(text.count(anchor)==1,"Unexpected documentation or registry anchor")
    return text.replace(anchor,anchor+value,1)

def expected_files(meta,run_id,release_date=None,read=None):
    require(ID.fullmatch(run_id),"Invalid run ID")
    read=read or (lambda name:(ROOT/name).read_text())
    contents={name:read(name) for name in FILES}
    policy=contents["src/ToolPolicy.php"]
    if not meta["reviewed"]:
        policy=registry_patch(policy,meta)
    policy=add_at(policy,"    public const MEDIA_ARCHIVE_SHA256 = [\n",
                  "        '"+meta["version"]+"' => '"+meta["sha256"]+"',\n")
    contents["src/ToolPolicy.php"]=policy
    evidence="https://github.com/"+REPO+"/actions/runs/"+run_id
    identity=meta["version"]+"; commit "+meta["commit"]+"; SHA-256 "+meta["sha256"]
    cs="\n- Návrh kompatibility upstreamu: "+identity+". [Izolované PHP 8.4/8.5 E2E]("+evidence+"). Automatické schválení jen podle přísné politiky změny VERSION; jinak ruční review. Bez automatického nasazení.\n"
    en="\n- Upstream compatibility proposal: "+identity+". [Isolated PHP 8.4/8.5 E2E]("+evidence+"). Automatic approval only under the strict VERSION-only policy; otherwise manual review. No automatic deployment.\n"
    contents["docs/CHANGELOG.md"]=add_at(contents["docs/CHANGELOG.md"],"## Nevydáno\n",cs)
    contents["docs/CHANGELOG.en.md"]=add_at(contents["docs/CHANGELOG.en.md"],"## Unreleased\n",en)
    contents["docs/COMPATIBILITY.cs.md"]+="\n"+cs
    contents["docs/COMPATIBILITY.en.md"]+="\n"+en
    if release_date is not None:
        patch_metadata(read,contents,release_date)
    return contents

def expected_commit(meta,run_id,automatic=False):
    return "test: propose DokuWiki "+VERSION.fullmatch(meta["version"])[1]+" compatibility [run "+run_id+"]"+(" [auto-patch]" if automatic else "")

def run_date(run_id):
    require(ID.fullmatch(run_id),"Invalid proposal run")
    return api("actions/runs/"+run_id)["created_at"][:10]

def published_base(base):
    version=(ROOT/"VERSION").read_text().strip()
    require(STABLE.fullmatch(version),"Invalid base version")
    release=api("releases/latest")
    return (release["tag_name"]=="v"+version and not release["draft"] and not release["prerelease"]
            and api("commits/v"+version)["sha"]==base)


def job_result(jobs,required,allowed_skipped=()):
    names=[j["name"] for j in jobs]
    if len(names)!=len(set(names)):
        return False
    actual={j["name"]:j for j in jobs}
    return (required<=actual.keys() and set(actual)<=required|set(allowed_skipped)
            and all(actual[n]["status"]=="completed" and actual[n]["conclusion"]=="success" for n in required)
            and all(actual[n]["status"]=="completed" and actual[n]["conclusion"]=="skipped"
                    for n in set(actual)-required))

def original_run_ok(run_id,base):
    value=api("actions/runs/"+run_id)
    workflow=api("actions/workflows/upstream-compatibility.yml")["id"]
    return (value["workflow_id"]==workflow and value["head_sha"]==base and value["head_branch"]=="main"
            and value["event"] in ("schedule","workflow_dispatch") and value["status"]=="completed"
            and value["conclusion"]=="success" and value["head_repository"]["full_name"]==REPO
            and value["repository"]["full_name"]==REPO
            and job_result(pages("actions/runs/"+run_id+"/jobs?filter=latest&per_page=100","jobs"),
                           {"discover","test (8.4)","test (8.5)","eligibility","propose"}))

def check_workflow(workflow,required,head,branch,number):
    wid=api("actions/workflows/"+workflow)["id"]
    runs=pages("actions/workflows/"+workflow+"/runs?head_sha="+head+"&per_page=100","workflow_runs")
    valid=[r for r in runs if r["workflow_id"]==wid and r["head_sha"]==head
           and r["head_branch"]==branch and r["event"] in ("pull_request","workflow_dispatch")
           and r["head_repository"]["full_name"]==REPO and r["repository"]["full_name"]==REPO
           and (r["event"]!="pull_request" or any(p["number"]==number for p in r["pull_requests"]))]
    if not valid:
        # workflow_dispatch is an explicit GitHub-supported exception to token recursion filtering.
        gh("api","--method","POST","repos/"+REPO+"/actions/workflows/"+workflow+"/dispatches",
           "-f","ref="+branch)
        print("Dispatched exact proposal workflow:",workflow)
        return False
    latest=max(valid,key=lambda r:(r["run_number"],r["run_attempt"],r["id"]))
    if latest["status"]!="completed" or latest["conclusion"]!="success":
        print("Workflow not successful:",workflow,latest["status"],latest["conclusion"])
        return False
    return job_result(pages("actions/runs/"+str(latest["id"])+"/jobs?filter=latest&per_page=100","jobs"),
                      required,("eligibility","propose") if workflow=="upstream-compatibility.yml" else ())

def effective_main_rules_ok(rules):
    """Conservative policy: one active strict rule covers every required job.
    Effective branch rules cannot prove tag protection or bypass configuration;
    those remain separately reviewed operator settings.
    """
    if not isinstance(rules,list) or not all(isinstance(r,dict) for r in rules):
        return False
    if not {"pull_request","non_fast_forward","deletion"}<={r.get("type") for r in rules if isinstance(r.get("type"),str)}:
        return False
    required=WORKFLOWS["ci.yml"]|WORKFLOWS["compatibility.yml"]
    for rule in rules:
        params=rule.get("parameters")
        if rule.get("type")!="required_status_checks" or not isinstance(params,dict) or params.get("strict_required_status_checks_policy") is not True:
            continue
        checks=params.get("required_status_checks")
        if not isinstance(checks,list) or not all(isinstance(c,dict) and isinstance(c.get("context"),str) for c in checks):
            continue
        names={c["context"] for c in checks}
        if required<=names:
            return True
    return False

def strict_rules():
    # The merge REST endpoint has an expected head, not an expected base.
    # Refuse the automatic path unless effective rules protect main and
    # enforce all current required CI contexts on an up-to-date branch.
    return effective_main_rules_ok(api("rules/branches/main"))

def verify_pr(pr,meta,base,branch):
    require(pr["state"]=="open" and not pr["merged"] and pr["user"]["login"]=="github-actions[bot]"
            and pr["base"]["ref"]=="main" and pr["base"]["sha"]==base
            and pr["base"]["repo"]["full_name"]==REPO and pr["head"]["repo"]["full_name"]==REPO
            and pr["head"]["ref"]==branch and pr["commits"]==1, "Unexpected proposal identity/base")
    head=pr["head"]["sha"]
    require(SHA.fullmatch(head),"Invalid proposal head")
    gh("auth","setup-git")
    run("git","fetch","--no-tags","origin","refs/heads/"+branch)
    require(run("git","rev-parse","FETCH_HEAD")==head,"Proposal head moved")
    require(run("git","rev-list","--parents","-n","1",head)==head+" "+base,"Unexpected proposal ancestry")
    message=run("git","show","-s","--format=%B",head)
    match=re.fullmatch(r"test: propose DokuWiki [0-9a-z-]+ compatibility \[run ([1-9][0-9]{0,14})\] \[auto-patch\]",message)
    require(match and message==expected_commit(meta,match[1],True),"Unexpected automatic proposal commit message")
    require(original_run_ok(match[1],base),"Original trusted proposal run not successful")
    changes=run("git","diff","--name-status",base,head).splitlines()
    expected=expected_files(meta,match[1],run_date(match[1]))
    require(set(changes)=={"M\t"+f for f in expected}
            and not run("git","diff","--summary",base,head),"Unexpected changed paths or file modes")
    for name,value in expected.items():
        raw=subprocess.check_output(["git","show",head+":"+name],cwd=ROOT)
        require(raw==value.encode("utf-8"),"Unexpected proposal file bytes: "+name)
    return head,match[1]

def progress(pr,meta,base,branch,automatic):
    if not automatic:
        print("Manual review required; no automatic approval")
        return
    require(published_base(base),"Automatic patch requires exact published baseline")
    head,origin=verify_pr(pr,meta,base,branch)
    number=pr["number"]
    require(type(number) is int and number>0,"Invalid PR number")
    if pr["draft"]:
        gh("pr","ready",str(number),"--repo",REPO)
    checks=[check_workflow(w,j,head,branch,number) for w,j in WORKFLOWS.items()]
    if not all(checks):
        print("Waiting for all exact-head checks; no merge")
        return
    if not strict_rules():
        print("No enforced strict up-to-date status-check ruleset; manual merge required")
        return
    fresh=api("pulls/"+str(number))
    require(current_main()==base and fresh["base"]["sha"]==base and fresh["head"]["sha"]==head
            and fresh["state"]=="open" and not fresh["draft"] and fresh["mergeable"] is True
            and fresh["mergeable_state"]=="clean","PR changed or branch protection prevents merge")
    require(meta==discover("latest"),"Upstream metadata changed before merge")
    require(current_main()==base,"Main moved before merge")
    # No admin override, no direct push and no fake approval of the bot's own PR.
    merge_run=os.environ["GITHUB_RUN_ID"]
    require(ID.fullmatch(merge_run),"Invalid merge run ID")
    title="compat: automatic patch [PR "+str(number)+"]"
    marker="mcpoauth-auto-patch-v1 "+origin+" "+merge_run+" "+head
    result=json.loads(gh("api","--method","PUT","repos/"+REPO+"/pulls/"+str(number)+"/merge",
                         "-f","sha="+head,"-f","merge_method=squash","-f","commit_title="+title,"-f","commit_message="+marker))
    require(result["merged"] is True,"GitHub refused automatic policy-approved merge")
    print("PASS automatic compatibility policy approval and merge:",number,result["sha"])

def main():
    parser=argparse.ArgumentParser()
    parser.add_argument("--metadata",required=True)
    parser.add_argument("--automatic",choices=["true","false"],default="false")
    args=parser.parse_args()
    require(os.environ.get("GITHUB_ACTIONS")=="true" and os.environ.get("GITHUB_REPOSITORY")==REPO
            and os.environ.get("GITHUB_REF")=="refs/heads/main"
            and os.environ.get("GITHUB_EVENT_NAME") in ("schedule","workflow_dispatch"), "Trusted main proposal only")
    base=os.environ["GITHUB_SHA"]
    require(SHA.fullmatch(base) and run("git","rev-parse","HEAD")==base, "Wrong trusted checkout")
    require(current_main()==base and not run("git","status","--porcelain"),"Main moved or dirty checkout")
    meta=read_metadata(args.metadata)
    require(meta==discover("latest"),"Upstream metadata changed after testing")
    if meta["reviewed"] and meta["pinned"]:
        print("Already reviewed and archive pinned; no proposal")
        return
    automatic=args.automatic=="true" and published_base(base)
    if args.automatic=="true" and not automatic:
        print("Unpublished or divergent main baseline; manual release required")
    date=VERSION.fullmatch(meta["version"])[1]
    branch="automation/dokuwiki-"+date+"-"+meta["commit"][:12]+"-"+meta["sha256"][:12]
    require(re.fullmatch(r"automation/dokuwiki-[0-9a-z-]+",branch),"Unsafe branch")
    existing=json.loads(gh("pr","list","--repo",REPO,"--state","all","--head",branch,"--json","number,url,state"))
    if existing:
        require(len(existing)==1,"Ambiguous proposal")
        if existing[0]["state"]!="OPEN":
            print("Closed proposal; no retry or overwrite")
            return
        progress(api("pulls/"+str(existing[0]["number"])),meta,base,branch,automatic)
        return
    require(not any(b["name"]==branch for b in pages("branches?per_page=100")),"Existing branch requires manual review")
    run_id=os.environ["GITHUB_RUN_ID"]
    if automatic:
        try:
            expected=expected_files(meta,run_id,run_date(run_id))
        except ValueError as exc:
            print("Manual release required:",str(exc))
            automatic=False
            expected=expected_files(meta,run_id)
    else:
        expected=expected_files(meta,run_id)
    for name,value in expected.items():
        (ROOT/name).write_text(value)
    require(set(run("git","diff","--name-only").splitlines())==set(expected),"Unexpected changed files")
    run("git","diff","--check")
    require(current_main()==base,"Main moved during proposal preparation")
    run("git","switch","-c",branch)
    run("git","config","user.name","github-actions[bot]")
    run("git","config","user.email","41898282+github-actions[bot]@users.noreply.github.com")
    run("git","add","--",*expected)
    run("git","commit","-m",expected_commit(meta,run_id,automatic))
    gh("auth","setup-git")
    require(current_main()==base,"Main moved before push")
    run("git","push","origin","HEAD:refs/heads/"+branch)
    body=("Automated draft compatibility proposal. Only the exact VERSION-only policy may approve automatically. "
          "Only an exact published baseline permits automatic patch metadata and release; other changes require manual review. No automatic deployment.\n\n"
          "Exact official version: "+meta["version"]+"\nCommit: "+meta["commit"]+"\nSHA-256: "+meta["sha256"]+
          "\n\nIsolated PHP 8.4/8.5 tests: https://github.com/"+REPO+"/actions/runs/"+run_id+
          "\n\nAll required PR checks and branch rules still apply.")
    print(gh("pr","create","--repo",REPO,"--base","main","--head",branch,"--draft",
             "--title","compat: propose DokuWiki "+date+" support","--body",body))
    # The originating run is not yet complete. A subsequent scheduled/manual
    # run revalidates the proposal and starts any missing exact-head CI.

if __name__=="__main__":
    main()
