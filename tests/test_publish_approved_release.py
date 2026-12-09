"""No-network regression checks for owner release authorization."""
import os
from unittest.mock import patch
import publish_approved_release as p

def main():
    head="a"*40
    proposal="b"*40
    text="release: authorize v1.0.1 [PR 67]\n\nmcpoauth-owner-release-v2 "+proposal+" 123 456"
    assert p.parse_marker(text)==("1.0.1","67",proposal,"123","456")
    for value in (text+" extra",text.replace("1.0.1","01.0.1"),text.replace("67","0"),
                  text.replace(proposal,"c"*39),"ordinary merge","compat: automatic patch"):
        assert p.parse_marker(value) is None
    pr=dict(number=67,merged=True,state="closed",merged_by={"login":p.OWNER},merge_commit_sha=head,
            base={"ref":"main","repo":{"full_name":p.REPO}},
            head={"repo":{"full_name":p.REPO},"sha":proposal})
    assert p.authorized_pr(pr,head,proposal,"67")
    for edit in (dict(merged=False),dict(state="open"),dict(merged_by={"login":"github-actions[bot]"}),
                 dict(merge_commit_sha="c"*40),dict(head={"repo":{"full_name":"other/repo"},"sha":proposal})):
        assert not p.authorized_pr(dict(pr,**edit),head,proposal,"67")
    assert p.version_key("1.0.10")>p.version_key("1.0.9")
    base="c"*40;tree="d"*40
    r=dict(workflow_id=10,event="pull_request",head_repository={"full_name":p.REPO},
           repository={"full_name":p.REPO},head_branch="fix/example",head_sha=proposal,
           status="completed",conclusion="success",created_at="2026-12-09T20:00:00Z",
           updated_at="2026-12-09T20:01:00Z",pull_requests=[])
    args=(10,p.REPO,"fix/example",proposal,"67",base,tree,"2026-12-09T20:02:00Z")
    assert p.pr_run_identity(r,*args)
    assert p.pr_run_identity(dict(r,pull_requests=[{"number":67,"head":{"sha":proposal},"base":{"sha":base}}]),*args)
    for edit in (dict(event="push"),dict(workflow_id=11),dict(head_branch="other"),
                 dict(conclusion="failure"),dict(updated_at="2026-12-09T20:03:00Z"),
                 dict(pull_requests=[{"number":68,"head":{"sha":proposal},"base":{"sha":base}}])):
        assert not p.pr_run_identity(dict(r,**edit),*args)
    with patch.object(p,"api",return_value={"tree":{"sha":tree},"parents":[{"sha":base},{"sha":proposal}]}):
        assert p.pr_run_identity(dict(r,head_sha="e"*40),*args)
    with patch.object(p,"api",return_value={"tree":{"sha":"f"*40},"parents":[{"sha":base},{"sha":proposal}]}):
        assert not p.pr_run_identity(dict(r,head_sha="e"*40),*args)
    env=dict(GITHUB_ACTIONS="true",GITHUB_REPOSITORY=p.REPO,GITHUB_REF="refs/heads/main",
             GITHUB_EVENT_NAME="push",GITHUB_SHA=head)
    with patch.dict(os.environ,env,clear=True),patch.object(p,"assert_main"), \
         patch.object(p,"run",side_effect=["","ordinary merge"]),patch.object(p,"gh") as gh,patch.object(p,"api") as api:
        p.main()
        gh.assert_not_called();api.assert_not_called()
    with patch.dict(os.environ,dict(env,GITHUB_REF="refs/heads/feature"),clear=True),patch.object(p,"gh") as gh:
        try: p.main()
        except ValueError: pass
        else: raise AssertionError("Non-main publication accepted")
        gh.assert_not_called()
    print("PASS explicit ordinary release owner, exact PR identity and no-write gates")

if __name__=="__main__":
    main()
