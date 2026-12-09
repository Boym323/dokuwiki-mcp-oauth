"""No-network regression checks for owner release authorization."""
import os
from unittest.mock import patch
import publish_approved_release as p

def main():
    head="a"*40
    proposal="b"*40
    text="release: authorize v1.0.1 [PR 67]\n\nmcpoauth-owner-release-v1 "+proposal
    assert p.parse_marker(text)==("1.0.1","67",proposal)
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
