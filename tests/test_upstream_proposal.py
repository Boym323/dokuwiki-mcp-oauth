"""Offline automatic proposal gate tests; no GitHub or production actions."""
from propose_upstream_compatibility import job_result, WORKFLOWS, expected_files, expected_commit

def job(name,status="completed",conclusion="success"):
    return dict(name=name,status=status,conclusion=conclusion)

def main():
    required=WORKFLOWS["ci.yml"]
    good=[job(n) for n in required]
    assert job_result(good,required)
    assert not job_result(good[:-1],required)
    assert not job_result(good+[good[0]],required)
    assert not job_result(good+[job("other")],required)
    assert not job_result(good[:-1]+[job(good[-1]["name"],conclusion="skipped")],required)
    assert not job_result(good[:-1]+[job(good[-1]["name"],"in_progress",None)],required)
    assert not job_result(good[:-1]+[job(good[-1]["name"],conclusion="failure")],required)
    assert job_result(good+[job("optional",conclusion="skipped")],required,("optional",))
    assert not job_result(good+[job("optional")],required,("optional",))
    meta=dict(version='Release 2099-01-01a "Fixture"',commit="a"*40,sha256="b"*64,reviewed=False)
    files=expected_files(meta,"123")
    assert set(files)=={"src/ToolPolicy.php","docs/CHANGELOG.md","docs/CHANGELOG.en.md",
                       "docs/COMPATIBILITY.cs.md","docs/COMPATIBILITY.en.md"}
    assert "'"+meta["version"]+"' => '"+meta["commit"]+"'," in files["src/ToolPolicy.php"]
    assert "'"+meta["version"]+"' => '"+meta["sha256"]+"'," in files["src/ToolPolicy.php"]
    assert expected_commit(meta,"123").endswith("[run 123]")
    assert all("actions/runs/123" in value for name,value in files.items() if name.startswith("docs/"))
    print("PASS deterministic compatibility proposal and exact CI job gates")

if __name__=="__main__":
    main()
