"""Read-only CI retrieval of the immediately previous published stable installer."""
import hashlib
import json
import os
from pathlib import Path
import re
import stat
import subprocess
import zipfile
from auto_patch_metadata import STABLE,next_version
from upstream_fixture import ROOT,require,DIGEST,SHA
from propose_upstream_compatibility import REPO,api

def sha(path):
    with path.open("rb") as f:
        return hashlib.file_digest(f,"sha256").hexdigest()

def main():
    current=(ROOT/"VERSION").read_text().strip()
    require(STABLE.fullmatch(current),"Invalid current version")
    release=api("releases/latest")
    tag=release["tag_name"]
    require(tag.startswith("v") and STABLE.fullmatch(tag[1:]) and not release["draft"] and not release["prerelease"],
            "Invalid stable baseline")
    previous=tag[1:]
    if next_version(previous)!=current:
        print("Not an immediate patch candidate; historical migration fixtures retained")
        return
    commit=api("commits/"+tag)["sha"]
    require(SHA.fullmatch(commit),"Invalid predecessor commit")
    subprocess.run(["git","merge-base","--is-ancestor",commit,"HEAD"],cwd=ROOT,check=True)
    name="mcpoauth-"+tag+".zip"
    target=Path(os.environ["RUNNER_TEMP"])/("predecessor-"+name)
    checksum=target.with_suffix(".zip.sha256")
    for filename,dest in ((name,target),(name+".sha256",checksum)):
        matches=[a for a in release["assets"] if a["name"]==filename]
        require(len(matches)==1,"Expected exact predecessor asset")
        a=matches[0]
        url="https://github.com/"+REPO+"/releases/download/"+tag+"/"+filename
        digest=a.get("digest")
        require(a["state"]=="uploaded" and a["browser_download_url"]==url
                and 0<a["size"]<=16*1024**2 and isinstance(digest,str) and digest.startswith("sha256:")
                and DIGEST.fullmatch(digest[7:]),"Invalid predecessor asset metadata")
        require(not dest.exists(),"Refusing to overwrite predecessor")
        subprocess.run(["curl","--fail","--silent","--show-error","--location","--max-redirs","5",
                        "--proto","=https","--proto-redir","=https","--max-time","120",
                        "--max-filesize","16777216","--output",str(dest),url],check=True)
        require(dest.stat().st_size==a["size"] and sha(dest)==digest[7:],"Predecessor asset digest mismatch")
    digest=sha(target)
    require(checksum.read_text()==digest+"  "+name+"\n","Predecessor checksum mismatch")
    with zipfile.ZipFile(target) as z:
        entries=z.infolist()
        require(len(entries)<5000 and len({i.filename for i in entries})==len(entries)
                and sum(i.file_size for i in entries)<=64*1024**2,"Invalid predecessor ZIP inventory")
        for i in entries:
            require(i.filename.startswith("mcpoauth/") and "\\" not in i.filename
                    and all(p not in ("",".","..") for p in i.filename.rstrip("/").split("/"))
                    and not stat.S_ISLNK(i.external_attr>>16),"Unsafe predecessor ZIP")
        require(z.read("mcpoauth/VERSION").decode("ascii").strip()==previous
                and z.testzip() is None,"Predecessor VERSION or integrity mismatch")
    with open(os.environ["GITHUB_ENV"],"a") as out:
        print("MCP_IMMEDIATE_PREDECESSOR_ZIP="+str(target),file=out)
        print("MCP_IMMEDIATE_PREDECESSOR_VERSION="+previous,file=out)
        print("MCP_IMMEDIATE_PREDECESSOR_SHA256="+digest,file=out)
    print("PASS exact published immediate predecessor",tag,commit,digest)

if __name__=="__main__":
    main()
