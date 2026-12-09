"""Trusted proposal job: metadata only, never downloads or executes upstream archive.
The unprivileged integration matrix must have passed before invoking this script.
"""
import argparse
import json
import os
from pathlib import Path
import re
import subprocess
from upstream_fixture import ROOT, VERSION, SHA, discover, read_metadata, registry_patch, require

REPO = "Boym323/dokuwiki-mcp-oauth"
FILES = ["src/ToolPolicy.php", "docs/CHANGELOG.md", "docs/CHANGELOG.en.md",
         "docs/COMPATIBILITY.cs.md", "docs/COMPATIBILITY.en.md"]

def run(*args):
    return subprocess.check_output(args,cwd=ROOT,text=True).strip()

def gh(*args):
    return run("gh",*args)

def edit(path, anchor, text):
    p=ROOT/path
    old=p.read_text()
    require(old.count(anchor)==1,"Documentation anchor mismatch")
    p.write_text(old.replace(anchor,anchor+text,1))

def main():
    parser=argparse.ArgumentParser()
    parser.add_argument("--metadata",required=True)
    args=parser.parse_args()
    require(os.environ.get("GITHUB_ACTIONS")=="true" and os.environ.get("GITHUB_REPOSITORY")==REPO
            and os.environ.get("GITHUB_REF")=="refs/heads/main"
            and os.environ.get("GITHUB_EVENT_NAME") in ("schedule","workflow_dispatch"), "Trusted main proposal only")
    base=os.environ["GITHUB_SHA"]
    require(SHA.fullmatch(base) and run("git","rev-parse","HEAD")==base, "Wrong trusted checkout")
    def current_main():
        return gh("api","repos/"+REPO+"/git/ref/heads/main","--jq",".object.sha")
    require(current_main()==base and not run("git","status","--porcelain"), "Main moved or dirty checkout")
    meta=read_metadata(args.metadata)
    require(meta==discover("latest"), "Upstream metadata changed after testing")
    if meta["reviewed"] and meta["pinned"]:
        print("Already reviewed and archive pinned; no proposal")
        return
    date=VERSION.fullmatch(meta["version"])[1]
    branch="automation/dokuwiki-"+date+"-"+meta["commit"][:12]+"-"+meta["sha256"][:12]
    require(re.fullmatch(r"automation/dokuwiki-[0-9a-z-]+",branch),"Unsafe branch")
    existing=json.loads(gh("pr","list","--repo",REPO,"--state","all","--head",branch,"--json","number,url,state"))
    if existing:
        print("Existing proposal (not modified):",json.dumps(existing))
        return
    # A branch without a PR may be a partial previous operation. Never overwrite.
    branches=json.loads(gh("api","repos/"+REPO+"/branches?per_page=100","--paginate","--slurp"))
    require(not any(b["name"]==branch for page in branches for b in page),"Existing proposal branch requires manual review")
    path=ROOT/"src/ToolPolicy.php"
    text=path.read_text()
    if not meta["reviewed"]:
        text=registry_patch(text,meta)
    anchor="    public const MEDIA_ARCHIVE_SHA256 = [\n"
    require(text.count(anchor)==1,"Archive pin anchor mismatch")
    text=text.replace(anchor,anchor+"        '"+meta["version"]+"' => '"+meta["sha256"]+"',\n",1)
    path.write_text(text)
    run_id=os.environ["GITHUB_RUN_ID"]
    require(re.fullmatch(r"[1-9][0-9]{0,14}",run_id),"Invalid run ID")
    evidence="https://github.com/"+REPO+"/actions/runs/"+run_id
    identity=meta["version"]+"; commit "+meta["commit"]+"; SHA-256 "+meta["sha256"]
    cs="\n- Návrh kompatibility upstreamu: "+identity+". [Izolované PHP 8.4/8.5 E2E]("+evidence+"). Vyžaduje kontrolu zdrojových změn a schválení správce; bez automatického povolení na produkci.\n"
    en="\n- Upstream compatibility proposal: "+identity+". [Isolated PHP 8.4/8.5 E2E]("+evidence+"). Source review and maintainer approval required; no automatic production authorization.\n"
    edit("docs/CHANGELOG.md","## Nevydáno\n",cs)
    edit("docs/CHANGELOG.en.md","## Unreleased\n",en)
    for name,note in (("docs/COMPATIBILITY.cs.md",cs),("docs/COMPATIBILITY.en.md",en)):
        p=ROOT/name
        p.write_text(p.read_text()+"\n"+note)
    changed=run("git","diff","--name-only").splitlines()
    require(set(changed)==set(FILES),"Unexpected changed files")
    run("git","diff","--check")
    require(current_main()==base,"Main moved during proposal preparation")
    run("git","switch","-c",branch)
    run("git","config","user.name","github-actions[bot]")
    run("git","config","user.email","41898282+github-actions[bot]@users.noreply.github.com")
    run("git","add","--",*FILES)
    run("git","commit","-m","test: propose DokuWiki "+date+" compatibility")
    gh("auth","setup-git")
    require(current_main()==base,"Main moved before push")
    # New branch only. No force or changes to main.
    run("git","push","origin","HEAD:refs/heads/"+branch)
    body=("Automated draft proposal; never auto-merge.\n\nExact official release: "+identity+
          "\n\nBoth isolated PHP 8.4/8.5 smoke profiles passed in "+evidence+
          ". The temporary test gate was confined to read-only CI runners. "
          "The upstream code and media ACL changes still need review, and required PR CI must pass "
          "on the reviewed commit before approval. This is not a security audit or production deployment.\n")
    print(gh("pr","create","--repo",REPO,"--base","main","--head",branch,"--draft",
             "--title","compat: propose DokuWiki "+date+" support","--body",body))

if __name__=="__main__":
    main()
