"""Offline automatic proposal gate tests; no GitHub or production actions."""
from propose_upstream_compatibility import job_result, WORKFLOWS, expected_files, expected_commit, effective_main_rules_ok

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
    protection=[{"type":t} for t in ("pull_request","non_fast_forward","deletion")]
    names=WORKFLOWS["ci.yml"]|WORKFLOWS["compatibility.yml"]
    def strict_rule(contexts,strict=True):
        return {"type":"required_status_checks","parameters":{"strict_required_status_checks_policy":strict,
            "required_status_checks":[{"context":name} for name in sorted(contexts)]}}
    good_rule=strict_rule(names)
    assert effective_main_rules_ok(protection+[good_rule])
    assert not effective_main_rules_ok([])
    assert not effective_main_rules_ok(None)
    assert not effective_main_rules_ok([good_rule])
    for i in range(len(protection)):
        assert not effective_main_rules_ok(protection[:i]+protection[i+1:]+[good_rule])
    for name in names:
        assert not effective_main_rules_ok(protection+[strict_rule(names-{name})])
    assert not effective_main_rules_ok(protection+[strict_rule(names,False)])
    assert not effective_main_rules_ok(protection+[{"type":"required_status_checks","parameters":None}])
    assert not effective_main_rules_ok(protection+[{"type":"required_status_checks","parameters":{
        "strict_required_status_checks_policy":True,"required_status_checks":[{"context":None}]}}])
    assert effective_main_rules_ok(protection+[strict_rule(names|{"additional-check"})])
    meta=dict(version='Release 2099-01-01a "Fixture"',commit="a"*40,sha256="b"*64,reviewed=False)
    files=expected_files(meta,"123")
    assert set(files)=={"src/ToolPolicy.php","docs/CHANGELOG.md","docs/CHANGELOG.en.md",
                       "docs/COMPATIBILITY.cs.md","docs/COMPATIBILITY.en.md"}
    assert "'"+meta["version"]+"' => '"+meta["commit"]+"'," in files["src/ToolPolicy.php"]
    assert "'"+meta["version"]+"' => '"+meta["sha256"]+"'," in files["src/ToolPolicy.php"]
    assert expected_commit(meta,"123").endswith("[run 123]")
    assert all("actions/runs/123" in value for name,value in files.items() if name.startswith("docs/"))
    from auto_patch_metadata import next_version, EXTRA_FILES
    assert next_version("1.0.1")=="1.0.2"
    for value in ("1.0.1-rc.1","01.0.1","1.0.999999","1.0"):
        try: next_version(value)
        except ValueError: pass
        else: raise AssertionError(value)
    # Manual PRs legitimately contain Unreleased entries. Exercise both policies
    # using isolated fixtures, not the current working tree's release state.
    from pathlib import Path
    root=Path(__file__).resolve().parents[1]
    anchors={"docs/CHANGELOG.md":"## Nevydáno\n","docs/CHANGELOG.en.md":"## Unreleased\n"}
    def clean_read(name):
        text=(root/name).read_text()
        if name in anchors:
            anchor=anchors[name]
            prefix,tail=text.split(anchor,1)
            first=tail.index("## v")
            return prefix+anchor+"\n"+tail[first:]
        return text
    def dirty_read(name):
        text=clean_read(name)
        if name in anchors:
            anchor=anchors[name]
            return text.replace(anchor,anchor+"\n- Manual change fixture.\n",1)
        return text
    try:
        expected_files(meta,"123","2026-12-09",read=dirty_read)
    except ValueError as exc:
        assert str(exc)=="Unreleased entries require manual release"
    else:
        raise AssertionError("manual changes must block automatic release")
    auto=expected_files(meta,"123","2026-12-09",read=clean_read)
    assert set(auto)==set(files)|set(EXTRA_FILES)
    assert auto["VERSION"]==next_version((__import__("pathlib").Path(__file__).resolve().parents[1]/"VERSION").read_text().strip())+"\n"
    assert expected_commit(meta,"123",True).endswith("[auto-patch]")
    print("PASS deterministic compatibility proposal, patch metadata and exact CI job gates")

if __name__=="__main__":
    main()
