#!/usr/bin/env python3
"""Offline proof of concept for issue #77; not part of the production updater.
Synthetic keys only. No signing of real release assets or network access.
"""
import hashlib
import json
from pathlib import Path
import re
import subprocess
import tempfile

REPO="Boym323/dokuwiki-mcp-oauth"
VERSION=re.compile(r"(?:0|[1-9][0-9]{0,5})\.(?:0|[1-9][0-9]{0,5})\.(?:0|[1-9][0-9]{0,5})")
MAX_ZIP=16*1024**2

def require(ok,message):
    if not ok:raise ValueError(message)

def sha(data):
    return hashlib.sha256(data).hexdigest()

def canonical(data):
    return (json.dumps(data,sort_keys=True,separators=(",",":"),ensure_ascii=True)+"\n").encode("ascii")

def openssl(*args):
    return subprocess.run(["openssl",*map(str,args)],check=True,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=30).stdout

def fingerprint(key):
    return sha(openssl("pkey","-pubin","-in",key,"-outform","DER"))

def version(value):
    require(isinstance(value,str) and VERSION.fullmatch(value),"Invalid stable version")
    return tuple(map(int,value.split(".")))

def verify(archive,manifest,signature,key,pin,expected_version,expected_commit,expected_tree,artifact_id,minimum_version):
    """Expected identity and SPKI pin must come from an independent trusted channel."""
    require(version(expected_version)>=version(minimum_version),"Downgrade denied")
    require(bool(re.fullmatch(r"[a-f0-9]{64}",pin)) and fingerprint(key)==pin,"Untrusted signing key")
    require(0<manifest.stat().st_size<=2048 and 0<signature.stat().st_size<=1024,"Invalid metadata size")
    # Verify exact bytes before interpreting fields.
    try:openssl("dgst","-sha256","-verify",key,"-signature",signature,manifest)
    except subprocess.CalledProcessError as exc:raise ValueError("Invalid signature") from exc
    raw=manifest.read_bytes()
    try:obj=json.loads(raw)
    except (ValueError,UnicodeError) as exc:raise ValueError("Invalid manifest") from exc
    fields={"schema","repository","version","source_commit","source_tree","artifact_id","archive_sha256","archive_bytes","key_id"}
    require(isinstance(obj,dict) and set(obj)==fields and canonical(obj)==raw,"Noncanonical manifest")
    require(type(obj["schema"]) is int and obj["schema"]==1 and obj["repository"]==REPO and obj["key_id"]==pin,"Invalid identity")
    require(obj["version"]==expected_version and obj["source_commit"]==expected_commit and obj["source_tree"]==expected_tree
            and bool(re.fullmatch(r"[a-f0-9]{40}",expected_commit)) and bool(re.fullmatch(r"[a-f0-9]{40}",expected_tree))
            and type(obj["artifact_id"]) is int and obj["artifact_id"]==artifact_id and artifact_id>0,"Unexpected release identity")
    require(type(obj["archive_bytes"]) is int and 0<obj["archive_bytes"]<=MAX_ZIP
            and archive.stat().st_size==obj["archive_bytes"] and isinstance(obj["archive_sha256"],str)
            and sha(archive.read_bytes())==obj["archive_sha256"],"Package mismatch")
    return obj

def main():
    with tempfile.TemporaryDirectory(prefix="mcpoauth-provenance-") as work:
        root=Path(work)
        def keys(name):
            private=root/(name+".pem");public=root/(name+".pub")
            openssl("genpkey","-algorithm","RSA","-pkeyopt","rsa_keygen_bits:3072","-out",private)
            openssl("pkey","-in",private,"-pubout","-out",public)
            return private,public
        private,public=keys("fixture")
        other_private,other_public=keys("other")
        pin=fingerprint(public)
        archive=root/"fixture.zip";archive.write_bytes(b"synthetic installer bytes")
        manifest=root/"manifest.json";signature=root/"manifest.sig"
        data=dict(schema=1,repository=REPO,version="1.0.2",source_commit="a"*40,source_tree="b"*40,
                  artifact_id=123,archive_sha256=sha(archive.read_bytes()),archive_bytes=archive.stat().st_size,key_id=pin)
        def sign(obj,signer=private,raw=None):
            manifest.write_bytes(canonical(obj) if raw is None else raw)
            openssl("dgst","-sha256","-sign",signer,"-out",signature,manifest)
        def check(**overrides):
            args=dict(archive=archive,manifest=manifest,signature=signature,key=public,pin=pin,
                      expected_version="1.0.2",expected_commit="a"*40,expected_tree="b"*40,artifact_id=123,minimum_version="1.0.1")
            return verify(**(args|overrides))
        def denied(label,**kw):
            try:check(**kw)
            except ValueError:print("PASS",label)
            else:raise AssertionError(label)
        sign(data)
        assert check()==data
        denied("untrusted key",key=other_public)
        denied("wrong commit",expected_commit="c"*40)
        denied("wrong tree",expected_tree="c"*40)
        denied("wrong artifact",artifact_id=124)
        denied("wrong release version",expected_version="1.0.3")
        denied("downgrade denied",minimum_version="1.0.3")
        archive.write_bytes(b"synthetic installer byteX")
        denied("modified installer")
        archive.write_bytes(b"synthetic installer bytes")
        manifest.write_bytes(canonical(data|{"artifact_id":124}))
        denied("modified manifest")
        sign(data,other_private)
        denied("wrong signer")
        sign(data,raw=canonical(data).replace(b'"schema":1',b'"schema":1,"schema":1'))
        denied("duplicate signed field")
        sign(data)
        # Explicit rollback requires an independently approved exact identity
        # and a separate minimum-version decision. No automatic downgrade.
        denied("implicit rollback remains denied",minimum_version="1.0.3")
        assert check(expected_version="1.0.2",minimum_version="1.0.2")==data
        print("PASS offline signed installer identity prototype and explicit rollback fixture")

if __name__=="__main__":
    main()
