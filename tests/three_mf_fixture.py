"""Synthetic 3MF test fixture, no real customer models committed."""
import sys
import zipfile
import random
from pathlib import Path

TYPES=b'''<?xml version="1.0" encoding="UTF-8"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
<Default Extension="model" ContentType="application/vnd.ms-package.3dmanufacturing-3dmodel+xml"/>
</Types>'''
RELS=b'''<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rel-1" Type="http://schemas.microsoft.com/3dmanufacturing/2013/01/3dmodel" Target="/3D/3dmodel.model"/>
</Relationships>'''
START=b'<model unit="millimeter" xmlns="http://schemas.microsoft.com/3dmanufacturing/core/2015/02"><resources><object id="1" type="model"><mesh><vertices>\n'
END=b'</vertices><triangles><triangle v1="0" v2="1" v3="2"/></triangles></mesh></object></resources><build><item objectid="1"/></build></model>'
SMALL=START+b'<vertex x="0" y="0" z="0"/><vertex x="1" y="0" z="0"/><vertex x="0" y="1" z="0"/>'+END

def generate(directory):
    directory=Path(directory)
    directory.mkdir(parents=True,exist_ok=True)
    def package(name,model=SMALL,types=TYPES,rels=RELS,extras=(),compression=zipfile.ZIP_DEFLATED):
        with zipfile.ZipFile(directory/name,'w',compression,compresslevel=5) as z:
            z.writestr('[Content_Types].xml',types)
            z.writestr('_rels/.rels',rels)
            z.writestr('3D/3dmodel.model',model)
            for path,data in extras: z.writestr(path,data)
    # Large geometry similar to the real 220 MiB XML model. Reuse a block
    # larger than DEFLATE's window, with varied coordinates, no giant strings.
    rng=random.Random(631)
    block=b''.join(f'<vertex x="{rng.randrange(10**9)}" y="{rng.randrange(10**9)}" z="{rng.randrange(10**9)}"/>\n'.encode() for _ in range(12000))
    with zipfile.ZipFile(directory/'large.3mf','w',zipfile.ZIP_DEFLATED,compresslevel=5) as z:
        z.writestr('[Content_Types].xml',TYPES)
        z.writestr('_rels/.rels',RELS)
        z.writestr('Metadata/Slic3r_PE.config',b'layer_height = 0.2\n')
        with z.open('3D/3dmodel.model','w') as f:
            f.write(START)
            for _ in range((220*1048576)//len(block)+1): f.write(block)
            f.write(END)
    with zipfile.ZipFile(directory/'large.3mf') as z:
        assert z.getinfo('3D/3dmodel.model').file_size>=220*1048576
    assert 8*1048576<(directory/'large.3mf').stat().st_size<128*1048576
    package('small.3mf')
    package('wrong-root.3mf',b'<notmodel/>')
    package('malformed.3mf',SMALL[:-8])
    package('dtd.3mf',b'<!DOCTYPE model [<!ENTITY x SYSTEM "file:///etc/passwd">]>'+SMALL)
    package('entity.3mf',b'<!DOCTYPE model [<!ENTITY a "x">]>'+SMALL.replace(b'<resources>',b'<resources>&a;'))
    package('wrong-type.3mf',types=TYPES.replace(b'3dmodel+xml',b'other+xml'))
    package('external.3mf',rels=RELS.replace(b'Target="/3D/3dmodel.model"',b'Target="https://example.com/evil" TargetMode="External"'))
    package('missing-rel.3mf',rels=RELS.replace(b'2013/01/3dmodel',b'2013/01/other'))
    package('traversal.3mf',extras=[('../escape',b'x')])
    package('duplicate.3mf',extras=[('3d/3DMODEL.MODEL',b'x')])
    package('active.3mf',extras=[('Metadata/scripts/run',b'x')])
    package('ratio.3mf',extras=[('Metadata/huge.txt',b'x'*(3*1048576))])
    package('xml-dtd.3mf',extras=[('Metadata/extra.xml',b'<!DOCTYPE x><x/>')])
    link=zipfile.ZipInfo('Metadata/link')
    link.create_system=3
    link.external_attr=0o120777<<16
    package('symlink.3mf',extras=[(link,b'/etc/passwd')])
    package('crc.3mf',compression=zipfile.ZIP_STORED)
    p=directory/'crc.3mf'
    data=p.read_bytes()
    assert data.count(SMALL)==1
    p.write_bytes(data.replace(SMALL,SMALL.replace(b'unit="millimeter"',b'unit="centimeter"')))
    p=directory/'trailing.3mf'
    p.write_bytes((directory/'small.3mf').read_bytes()+b'extra')
    # Many tiny entries: central-directory preflight rejects before opening libzip.
    with zipfile.ZipFile(directory/'entries.3mf','w') as z:
        for i in range(4097): z.writestr(f'x{i}',b'')
    print("Synthetic 3MF fixture:",(directory/'large.3mf').stat().st_size,"bytes compressed")

if __name__=="__main__":
    generate(sys.argv[1])
