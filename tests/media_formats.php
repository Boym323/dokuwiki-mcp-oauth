<?php
declare(strict_types=1);
use DokuWikiMcpOAuth\{MediaFormats,MediaMutation,MediaMutationException,Storage};
require __DIR__.'/../src/MediaMutation.php';
require __DIR__.'/../src/Storage.php';
$dir=sys_get_temp_dir().'/mcpoauth-formats-'.bin2hex(random_bytes(16));
if(!mkdir($dir,0700)) throw new RuntimeException('fixture directory');
function check(bool $ok,string $label): void {
    if(!$ok) throw new RuntimeException($label);
    echo "PASS ".$label."\n";
}
function denied(callable $f,string $label): void {
    try {$f();} catch(MediaMutationException) {check(true,$label);return;}
    throw new RuntimeException('Accepted: '.$label);
}
try {
    foreach(MediaFormats::extensions() as $ext) check(MediaMutation::allowedId('test:sample.'.$ext),'catalog ID '.$ext);
    foreach(['tar.gz','tar.bz2','tar.xz'] as $ext) check(MediaMutation::allowedId('test:archive.'.$ext),'compound '.$ext);
    foreach(['php','html','svg','exe','sh','docm','xlsm','js','php.gz','../a.gz'] as $ext) check(!MediaMutation::allowedId('test:sample.'.$ext),'unsafe ID '.$ext);
    foreach(['rsc','yaml','yml','env','log','sql','md','ini','cfg','toml','gcode','obj','conf','properties'] as $ext) {
        MediaFormats::validate($ext,'text/plain',true,"fixture=value\n",$dir);
        check(true,'text download '.$ext);
    }
    denied(fn()=>MediaFormats::validate('rsc','text/plain',false,"fixture",$dir),'inline config denied');
    denied(fn()=>MediaFormats::validate('rsc','text/html',true,"fixture",$dir),'unsafe MIME mapping denied');
    denied(fn()=>MediaFormats::validate('rsc','text/plain',true,"\0ELF",$dir),'binary config denied');
    MediaFormats::validate('jsonl','application/x-ndjson',true,"{\"key\":1}\n{\"key\":2}\n",$dir);
    denied(fn()=>MediaFormats::validate('jsonl','application/x-ndjson',true,"{invalid}",$dir),'invalid JSONL denied');
    MediaFormats::validate('xml','application/xml',true,'<root><v>1</v></root>',$dir);
    denied(fn()=>MediaFormats::validate('xml','application/xml',true,'<!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><x>&e;</x>',$dir),'XML external entity denied');
    denied(fn()=>MediaFormats::validate('xml','application/xml',true,'<root>',$dir),'malformed XML denied');
    MediaFormats::validate('step','text/plain',true,"ISO-10303-21;\nEND-ISO-10303-21;",$dir);
    denied(fn()=>MediaFormats::validate('step','text/plain',true,'wrong',$dir),'bad STEP denied');
    // Debian libmagic may identify structurally valid PCAPNG as application/octet-stream.
    $pcapng="\x0a\x0d\x0d\x0a".pack('N',28)."\x1a\x2b\x3c\x4d".pack('nn',1,0).pack('q',-1).pack('N',28);
    $pcapng.=pack('NNnnNN',1,20,1,0,65535,20);
    $actual=(new finfo(FILEINFO_MIME_TYPE))->buffer($pcapng);
    check(in_array($actual,['application/vnd.tcpdump.pcap','application/x-pcapng','application/octet-stream'],true),'valid PCAPNG fixture MIME detected');
    MediaFormats::validate('pcapng','application/x-pcapng',true,$pcapng,$dir);
    $pcapngPath=$dir.'/capture.pcapng';file_put_contents($pcapngPath,$pcapng);
    MediaFormats::validateStream('pcapng','application/x-pcapng',true,$pcapngPath,strlen($pcapng));
    unlink($pcapngPath);
    $badPcapng=substr_replace($pcapng,"\x00\x00\x00\x00",8,4);
    denied(fn()=>MediaFormats::validate('pcapng','application/x-pcapng',true,$badPcapng,$dir),'invalid PCAPNG byte-order marker denied');
    $badPcapngPath=$dir.'/invalid.pcapng';file_put_contents($badPcapngPath,$badPcapng);
    denied(fn()=>MediaFormats::validateStream('pcapng','application/x-pcapng',true,$badPcapngPath,strlen($badPcapng)),'invalid streamed PCAPNG byte-order marker denied');
    unlink($badPcapngPath);
    check(true,'PCAPNG inline/stream accept generic MIME only with valid signature and byte-order marker');
    $gzip=gzencode(str_repeat('fixture',64));
    MediaFormats::validate('gz','application/gzip',true,$gzip,$dir);
    denied(fn()=>MediaFormats::validate('gz','application/gzip',true,'not gzip',$dir),'bad gzip denied');
    $backup=pack('VV',0x7391A8EF,100).str_repeat("\x7f",92);
    MediaFormats::validate('backup','application/octet-stream',true,$backup,$dir);
    denied(fn()=>MediaFormats::validate('backup','application/octet-stream',true,$backup.'x',$dir),'RouterOS header size mismatch denied');
    $office=function(array $files)use($dir): string {
        $path=$dir.'/fixture.zip';$z=new ZipArchive();
        if($z->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true) throw new RuntimeException('zip fixture');
        foreach($files as $name=>$content) $z->addFromString($name,$content);
        $z->close();$bytes=file_get_contents($path);unlink($path);return $bytes;
    };
    $main='application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml';
    $mime='application/vnd.openxmlformats-officedocument.wordprocessingml.document';
    $files=['[Content_Types].xml'=>'<Types><Override PartName="/word/document.xml" ContentType="'.$main.'"/></Types>','word/document.xml'=>'<document/>'];
    MediaFormats::validate('docx',$mime,true,$office($files),$dir);
    check(true,'bounded DOCX metadata accepted');
    denied(fn()=>MediaFormats::validate('docx',$mime,true,$office($files+['word/vbaProject.bin'=>'bad']),$dir),'macro package denied');
    denied(fn()=>MediaFormats::validate('docx',$mime,true,$office($files+['../escape'=>'bad']),$dir),'ZIP traversal denied');
    denied(fn()=>MediaFormats::validate('docx',$mime,true,$office(['other.txt'=>'bad']),$dir),'wrong office package denied');
    $odt='application/vnd.oasis.opendocument.text';
    MediaFormats::validate('odt',$odt,true,$office(['mimetype'=>$odt,'content.xml'=>'<content/>','META-INF/manifest.xml'=>'<manifest/>']),$dir);
    check(true,'ODT metadata accepted');
    check(glob($dir.'/media-format-*')===[],'validation scratch files cleaned');
} finally {foreach(glob($dir.'/*') as $f) @unlink($f);rmdir($dir);}
