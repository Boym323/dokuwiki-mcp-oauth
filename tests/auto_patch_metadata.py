"""Deterministic metadata-only patch release preparation (no network or writes)."""
from datetime import date
import re
from upstream_fixture import require

GUIDES_CS = ("README.md","docs/INSTALACE.cs.md","docs/PRUVODCE.cs.md","docs/CHATGPT.cs.md",
             "docs/MEDIA.cs.md","docs/CATALOG.cs.md")
GUIDES_EN = ("README.en.md","docs/INSTALL.md","docs/SETUP.md","docs/CHATGPT.md",
             "docs/MEDIA.md","docs/CATALOG.md","SECURITY.md")
GUIDES = GUIDES_CS + GUIDES_EN + ("docs/README.md",)
EXTRA_FILES = ("VERSION","plugin.info.txt") + GUIDES
STABLE = re.compile(r"(?:0|[1-9][0-9]{0,5})\.(?:0|[1-9][0-9]{0,5})\.(?:0|[1-9][0-9]{0,5})")

def next_version(value):
    require(STABLE.fullmatch(value),"Invalid stable baseline")
    major,minor,patch=map(int,value.split("."))
    require(patch<999999,"Patch version exhausted")
    return f"{major}.{minor}.{patch+1}"

def replace_one(text,old,new):
    require(text.count(old)==1,"Expected exact metadata marker")
    return text.replace(old,new,1)

def version_marker(version):
    return "**Verze zdroje / Source version: v"+version+".**"

def patch_metadata(read,contents,day):
    require(date.fromisoformat(day).isoformat()==day,"Invalid release date")
    old=read("VERSION").strip()
    new=next_version(old)
    contents["VERSION"]=new+"\n"
    plugin=read("plugin.info.txt")
    plugin=replace_one(plugin,"desc v"+old+" ","desc v"+new+" ")
    plugin,n=re.subn(r"(?m)^date \d{4}-\d{2}-\d{2}$","date "+day,plugin)
    require(n==1,"Invalid plugin date")
    contents["plugin.info.txt"]=plugin
    for name in GUIDES:
        content=read(name)
        contents[name]=replace_one(content,version_marker(old),version_marker(new))
        if name in ("docs/CATALOG.cs.md","docs/CATALOG.md"):
            contents[name],n=re.subn(r"(?m)^lastupdate : \d{4}-\d{2}-\d{2}$","lastupdate : "+day,contents[name])
            require(n==1,"Invalid catalog date")
    for name,heading in (("docs/CHANGELOG.md","Nevydáno"),("docs/CHANGELOG.en.md","Unreleased")):
        original=read(name)
        anchor="## "+heading+"\n"
        require(original.count(anchor)==1,"Invalid changelog anchor")
        tail=original.split(anchor,1)[1]
        first=tail.find("## v")
        require(first>=0 and not tail[:first].strip(),"Unreleased entries require manual release")
        # Only the single generated compatibility entry becomes a new release section.
        changed=contents[name]
        prefix,tail=changed.split(anchor,1)
        first=tail.find("## v")
        entry=tail[:first].strip()
        require(entry.startswith("- ") and "\n- " not in entry,"Unexpected release entry")
        contents[name]=prefix+anchor+"\n## v"+new+" – "+day+"\n\n"+entry+"\n\n"+tail[first:]
    return contents
