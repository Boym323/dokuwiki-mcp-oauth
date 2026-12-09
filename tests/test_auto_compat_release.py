"""Offline release policy regressions; no GitHub writes, release or network."""
import os
from unittest.mock import patch
import auto_compat_release as release

def main():
    head="a"*40
    marker="compat: automatic patch [PR 123]\n\nmcpoauth-auto-patch-v1 456 789 "+head
    assert release.parse_marker(marker)==("123","456","789",head)
    for value in ("ordinary release",marker+"\nextra",marker.replace("123","0"),
                  marker.replace(head,"b"*39),marker.replace("mcpoauth-auto-patch-v1","manual")):
        assert release.parse_marker(value) is None
    assert release.exact_version("1.0.2","1.0.1")
    for candidate in ("1.0.1","1.0.3","1.1.0","2.0.0","1.0.2-rc.1","01.0.2"):
        assert not release.exact_version(candidate,"1.0.1")
    env=dict(GITHUB_ACTIONS="true",GITHUB_REPOSITORY=release.REPO,
             GITHUB_REF="refs/heads/main",GITHUB_EVENT_NAME="schedule",GITHUB_SHA=head)
    def fake_run(*args):
        if args[:2]==("git","status"): return ""
        if args[:2]==("git","rev-parse"): return head
        if args[:2]==("git","show"): return "normal maintainer merge"
        raise AssertionError(args)
    with patch.dict(os.environ,env,clear=True),patch.object(release,"run",side_effect=fake_run), \
         patch.object(release,"current_main",return_value=head),patch.object(release,"gh") as gh, \
         patch.object(release,"api") as api:
        release.main()
        gh.assert_not_called();api.assert_not_called()
    for ref in ("refs/heads/feature","refs/pull/66/merge"):
        with patch.dict(os.environ,dict(env,GITHUB_REF=ref),clear=True),patch.object(release,"gh") as gh:
            try: release.main()
            except ValueError: pass
            else: raise AssertionError("Non-main release allowed")
            gh.assert_not_called()
    assert release.download_command("actions/artifacts/123/zip")[3]=="Accept: application/vnd.github+json"
    assert release.download_command("releases/assets/456")[3]=="Accept: application/octet-stream"
    for path in ("actions/artifacts/0/zip","actions/artifacts/12","releases/assets/1?x=y","../../secret"):
        try: release.download_command(path)
        except ValueError: pass
        else: raise AssertionError("Unexpected download route accepted")
    print("PASS automatic release marker, exact patch increments, endpoint media types and ordinary/non-main no-write gates")

if __name__=="__main__":
    main()
