"""Offline regression tests: metadata, archive bytes, unsafe tar members and gate patch."""
import hashlib
import io
import json
from pathlib import Path
import tarfile
import tempfile
from upstream_fixture import extract, read_metadata, registry_patch, REPO_URL

def denied(fn):
    try:
        fn()
    except (ValueError, KeyError, TypeError, OSError, tarfile.TarError):
        return
    raise AssertionError("Invalid fixture accepted")

def make_archive(path, extra=None):
    with tarfile.open(path, "w:gz") as archive:
        for name, body in (("dokuwiki/VERSION", b'2099-01-01a "Fixture"\n'), ("dokuwiki/doku.php", b"<?php")):
            info=tarfile.TarInfo(name)
            info.size=len(body)
            archive.addfile(info,io.BytesIO(body))
        if extra is not None:
            archive.addfile(extra, io.BytesIO(b"x"*extra.size) if extra.isfile() else None)

def metadata(path):
    tag="release-2099-01-01a"
    return dict(tag=tag,version='Release 2099-01-01a "Fixture"',commit="a"*40,asset_id=1,
                sha256=hashlib.sha256(path.read_bytes()).hexdigest(),size=path.stat().st_size,
                url=REPO_URL+"/releases/download/"+tag+"/dokuwiki-2099-01-01a.tgz",
                reviewed=False,pinned=False)

def main():
    with tempfile.TemporaryDirectory() as tmp:
        tmp=Path(tmp)
        archive=tmp/"fixture.tgz"
        make_archive(archive)
        meta=metadata(archive)
        p=tmp/"metadata.json"
        p.write_text(json.dumps(meta))
        assert read_metadata(p)==meta
        dest=tmp/"ok";dest.mkdir()
        extract(archive,meta,dest)
        assert (dest/"VERSION").read_text().strip()=='2099-01-01a "Fixture"'
        for change in ({"sha256":"0"*64},{"size":meta["size"]+1},{"version":'Release 2099-01-01b "Fixture"'}):
            dest=tmp/("invalid-"+next(iter(change)));dest.mkdir()
            denied(lambda:extract(archive,dict(meta,**change),dest))
        for index,change in enumerate(({"url":"https://evil.example/fixture.tgz"},{"commit":"a"*39},
                                      {"tag":"release-2099-01-01b"},{"asset_id":True},{"unknown":1})):
            p.write_text(json.dumps(dict(meta,**change)))
            denied(lambda:read_metadata(p))
        for i,name in enumerate(("dokuwiki/../../escape","/absolute","other/file","dokuwiki/VERSION")):
            info=tarfile.TarInfo(name);info.size=1
            path=tmp/f"bad-{i}.tgz";make_archive(path,info)
            dest=tmp/f"bad-{i}";dest.mkdir()
            denied(lambda:extract(path,metadata(path),dest))
        info=tarfile.TarInfo("dokuwiki/link");info.type=tarfile.SYMTYPE;info.linkname="/etc/passwd"
        path=tmp/"link.tgz";make_archive(path,info)
        dest=tmp/"link";dest.mkdir()
        denied(lambda:extract(path,metadata(path),dest))
        source="    public const MEDIA_RELEASES = [\n    ];\n"
        patched=registry_patch(source,meta)
        assert "'Release 2099-01-01a \"Fixture\"' => '"+"a"*40+"'," in patched
        denied(lambda:registry_patch(patched,meta))
        denied(lambda:registry_patch(source,dict(meta,commit="x")))
        assert not (tmp/"escape").exists()
    print("PASS official upstream fixture integrity, unsafe archive and exact registry regressions")

if __name__=="__main__":
    main()
