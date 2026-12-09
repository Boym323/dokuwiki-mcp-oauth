"""Conservative automatic approval: only a version-label-only upstream update.
No code from either upstream archive is executed in this check.
"""
import argparse
import hashlib
import json
import os
from pathlib import Path
import tempfile
from upstream_fixture import VERSION, UPSTREAM, discover, download, extract, gh, read_metadata, require

def next_patch(old,new):
    a,b=VERSION.fullmatch(old),VERSION.fullmatch(new)
    if not a or not b:
        return False
    x,y=a[1],b[1]
    return (len(x)==len(y)==11 and x[:10]==y[:10]
            and ord(y[-1])==ord(x[-1])+1 and old.split('"')[1]==new.split('"')[1])

def source_tree(commit):
    tree=gh(UPSTREAM+"/git/commits/"+commit)["tree"]["sha"]
    value=gh(UPSTREAM+"/git/trees/"+tree)
    require(value["truncated"] is False,"Truncated source tree")
    entries=value["tree"]
    require(len({e["path"] for e in entries})==len(entries),"Duplicate tree path")
    require(any(e["path"]=="VERSION" and e["type"]=="blob" for e in entries),"Missing VERSION")
    return {e["path"]:(e["mode"],e["type"],e["sha"]) for e in entries if e["path"]!="VERSION"}

def inventory(root):
    result={}
    for path in root.rglob("*"):
        relative=path.relative_to(root).as_posix()
        if relative=="VERSION":
            continue
        require(not path.is_symlink(),"Unexpected symlink")
        mode=path.stat().st_mode & 0o777
        if path.is_file():
            with path.open("rb") as f:
                result[relative]=("file",mode,hashlib.file_digest(f,"sha256").hexdigest())
        elif path.is_dir():
            result[relative]=("directory",mode)
        else:
            raise ValueError("Unexpected archive member")
    return result

def eligible(meta):
    if meta["reviewed"] or meta["pinned"]:
        return False
    old=discover("reviewed")
    if not old["pinned"] or not next_patch(old["version"],meta["version"]):
        return False
    # Compare immutable source tree object identities, not a truncated files list.
    delta=gh(UPSTREAM+"/compare/"+old["commit"]+"..."+meta["commit"])
    if (delta["status"]!="ahead" or delta["merge_base_commit"]["sha"]!=old["commit"]
        or not 1<=delta["ahead_by"]<=10 or delta["behind_by"]!=0
        or delta["commits"][-1]["sha"]!=meta["commit"]):
        return False
    if source_tree(old["commit"])!=source_tree(meta["commit"]):
        return False
    # Independently compare actual original installer bytes after safe extraction.
    # An asset is not proven to match its source by its GitHub digest alone.
    with tempfile.TemporaryDirectory() as tmp:
        tmp=Path(tmp)
        for label,item in (("base",old),("new",meta)):
            archive=tmp/(label+".tgz")
            dest=tmp/label
            dest.mkdir()
            download(item,archive)
            extract(archive,item,dest)
        return inventory(tmp/"base")==inventory(tmp/"new")

def main():
    parser=argparse.ArgumentParser()
    parser.add_argument("--metadata",required=True)
    args=parser.parse_args()
    meta=read_metadata(args.metadata)
    require(meta==discover("latest"),"Upstream metadata changed")
    result=eligible(meta)
    print("Automatic approval eligibility:",result,flush=True)
    with open(os.environ["GITHUB_OUTPUT"],"a") as out:
        print("eligible="+str(result).lower(),file=out)

if __name__=="__main__":
    main()
