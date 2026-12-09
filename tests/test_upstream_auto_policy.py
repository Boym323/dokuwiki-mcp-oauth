"""Offline automatic approval policy regressions."""
from pathlib import Path
import tempfile
from upstream_auto_policy import next_patch, inventory

def main():
    a='Release 2026-07-14d "Mort"'
    assert next_patch(a,'Release 2026-07-14e "Mort"')
    for b in ('Release 2026-07-14f "Mort"','Release 2026-07-15e "Mort"',
              'Release 2026-07-14e "Other"','Release 2026-07-14c "Mort"',
              'Release 2026-07-14e "Mort" ','unknown'):
        assert not next_patch(a,b),b
    with tempfile.TemporaryDirectory() as tmp:
        p=Path(tmp);a=p/"a";b=p/"b";a.mkdir();b.mkdir()
        (a/"VERSION").write_text("old");(b/"VERSION").write_text("new")
        (a/"code.php").write_text("same");(b/"code.php").write_text("same")
        assert inventory(a)==inventory(b)
        (b/"code.php").write_text("different")
        assert inventory(a)!=inventory(b)
        (b/"code.php").write_text("same")
        (b/"code.php").chmod(0o755)
        assert inventory(a)!=inventory(b)
        (b/"code.php").chmod((a/"code.php").stat().st_mode&0o777)
        (b/"new.php").write_text("new")
        assert inventory(a)!=inventory(b)
    print("PASS automatic approval version-only and archive inventory policy")

if __name__=="__main__":
    main()
