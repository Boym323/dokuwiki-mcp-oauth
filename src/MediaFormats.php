<?php
declare(strict_types=1);
namespace DokuWikiMcpOAuth;
require_once __DIR__.'/ThreeMf.php';

/** Bounded attachment validators. Never execute, extract to disk, or render uploaded content. */
final class MediaFormats {
    private const TEXT=['txt','csv','tsv','json','jsonl','conf','cfg','ini','yaml','yml','toml','env','log','md','sql','rsc','properties','xml','gcode','obj','step','stp','eml','ics'];
    private const OFFICE=[
        'docx'=>['application/vnd.openxmlformats-officedocument.wordprocessingml.document','word/document.xml'],
        'xlsx'=>['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','xl/workbook.xml'],
        'pptx'=>['application/vnd.openxmlformats-officedocument.presentationml.presentation','ppt/presentation.xml'],
        'odt'=>['application/vnd.oasis.opendocument.text','content.xml'],
        'ods'=>['application/vnd.oasis.opendocument.spreadsheet','content.xml'],
        'odp'=>['application/vnd.oasis.opendocument.presentation','content.xml'],
        'odg'=>['application/vnd.oasis.opendocument.graphics','content.xml'],
        '3mf'=>['model/3mf','3D/3dmodel.model'],
    ];
    private const BINARY=['tar','gz','tgz','bz2','xz','7z','rar','sqlite','sqlite3','db','pcap','pcapng','backup'];
    public static function extensions(): array {
        return array_merge(['png','jpg','jpeg','gif','webp','pdf','zip','stl'],self::TEXT,array_keys(self::OFFICE),self::BINARY);
    }
    public static function streamable(string $ext): bool {
        return in_array($ext,['stl','3mf','pdf','zip',...self::BINARY],true);
    }
    /** Same signature/MIME policy as the legacy binary validators.
     * Large ASCII STL, text, images and Office are intentionally excluded
     * from the higher limit until full-file/native validation is reviewed. */
    public static function validateStream(string $ext,string $mime,bool $download,string $path,int $size,int $seconds=90): void {
        if(!self::streamable($ext)||!self::nativeMimeAllowed($ext,$mime,$download)||!class_exists(\finfo::class)) self::deny();
        $head=@file_get_contents($path,false,null,0,4096);
        if(!is_string($head)||strlen($head)!==min(4096,$size)) self::deny();
        if($ext==='3mf') {
            if(!str_starts_with($head,"PK\x03\x04")) self::deny();
            ThreeMf::validate($path,$size,$seconds);
            return;
        }
        if($ext==='stl') {
            $n=$size>=84?unpack('V',substr($head,80,4))[1]:-1;
            if($n<0||$n>intdiv($size-84,50)||$size!==84+50*$n) self::deny();
            return;
        }
        $actual=(new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $ok=match($ext) {
            'pdf'=>$actual==='application/pdf'&&str_starts_with($head,'%PDF-'),
            'zip'=>in_array($actual,['application/zip','application/x-zip'],true),
            'backup'=>$size>=9&&self::routerBackupHeader($head,$size),
            'tar'=>$size>=1024&&$size%512===0&&in_array($actual,['application/x-tar','application/x-gtar'],true),
            'gz','tgz'=>$size>=18&&str_starts_with($head,"\x1f\x8b\x08")&&in_array($actual,['application/gzip','application/x-gzip'],true),
            'bz2'=>$size>=14&&preg_match('/^BZh[1-9]/D',$head)&&$actual==='application/x-bzip2',
            'xz'=>$size>=32&&str_starts_with($head,"\xfd7zXZ\x00")&&$actual==='application/x-xz',
            '7z'=>$size>=32&&str_starts_with($head,"7z\xbc\xaf\x27\x1c")&&$actual==='application/x-7z-compressed',
            'rar'=>$size>=20&&str_starts_with($head,"Rar!\x1a\x07")&&in_array($actual,['application/x-rar','application/vnd.rar','application/x-rar-compressed'],true),
            'sqlite','sqlite3','db'=>$size>=512&&str_starts_with($head,"SQLite format 3\x00")&&in_array($actual,['application/vnd.sqlite3','application/x-sqlite3'],true),
            'pcap'=>$size>=24&&in_array(substr($head,0,4),["\xd4\xc3\xb2\xa1","\xa1\xb2\xc3\xd4","\x4d\x3c\xb2\xa1","\xa1\xb2\x3c\x4d"],true)&&in_array($actual,['application/vnd.tcpdump.pcap','application/x-pcap'],true),
            'pcapng'=>$size>=28&&str_starts_with($head,"\x0a\x0d\x0d\x0a")&&in_array(substr($head,8,4),["\x1a\x2b\x3c\x4d","\x4d\x3c\x2b\x1a"],true)&&in_array($actual,['application/vnd.tcpdump.pcap','application/x-pcapng','application/octet-stream'],true),
            default=>false
        };
        if(!$ok) self::deny();
    }
    public static function validId(string $id): bool {
        return strlen($id)<=255 && preg_match('/^[a-z0-9_][a-z0-9_-]*(?::[a-z0-9_][a-z0-9_-]*)*:[a-z0-9_][a-z0-9_-]*(?:\.tar(?=\.gz$|\.bz2$|\.xz$))?\.[a-z0-9]+$/D',$id)===1;
    }
    private static function deny(): never {throw new MediaMutationException('media_mime_denied');}
    /** Accept only safe native mappings, including forced download for non-inline formats. */
    public static function nativeMimeAllowed(string $ext,string $mime,bool $download): bool {
        $inline=['png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','gif'=>'image/gif','webp'=>'image/webp','pdf'=>'application/pdf'];
        if(isset($inline[$ext])) return $mime===$inline[$ext];
        if(!$download) return false;
        if(in_array($ext,self::TEXT,true)) return in_array($mime,['text/plain','text/csv','text/tab-separated-values','text/markdown','text/x-log','text/x-yaml','text/yaml','application/yaml','application/x-yaml','application/toml','application/json','application/x-ndjson','application/sql','application/xml','text/xml','message/rfc822','text/calendar','model/obj','model/step','application/step','application/octet-stream'],true);
        if(isset(self::OFFICE[$ext])) return $mime===self::OFFICE[$ext][0]||($ext==='3mf'&&in_array($mime,['application/vnd.ms-package.3dmanufacturing-3dmodel+xml','application/zip','application/octet-stream'],true));
        $map=[
            'backup'=>['application/octet-stream'],
            'zip'=>['application/zip'],'stl'=>['model/stl','application/sla','application/octet-stream'],
            'tar'=>['application/x-tar','application/x-gtar','application/octet-stream'],
            'gz'=>['application/gzip','application/x-gzip','application/octet-stream'],
            'tgz'=>['application/gzip','application/x-gzip','application/x-compressed-tar','application/octet-stream'],
            'bz2'=>['application/x-bzip2','application/octet-stream'],'xz'=>['application/x-xz','application/octet-stream'],
            '7z'=>['application/x-7z-compressed'],'rar'=>['application/rar','application/vnd.rar','application/x-rar','application/x-rar-compressed'],
            'sqlite'=>['application/vnd.sqlite3','application/x-sqlite3','application/octet-stream'],
            'sqlite3'=>['application/vnd.sqlite3','application/x-sqlite3','application/octet-stream'],
            'db'=>['application/vnd.sqlite3','application/x-sqlite3','application/octet-stream'],
            'pcap'=>['application/vnd.tcpdump.pcap','application/x-pcap','application/octet-stream'],
            'pcapng'=>['application/vnd.tcpdump.pcap','application/x-pcapng','application/octet-stream'],
        ];
        return in_array($mime,$map[$ext]??[],true);
    }
    /** Current native MIME configuration, not a promise of successful content validation or ACL. */
    public static function nativeReady(): array {
        $types=getMimeTypes();$ready=[];
        foreach(self::extensions() as $ext) {
            if(!isset($types[$ext])) continue;
            [$actual,$mime,$download]=mimetype('fixture:sample.'.$ext);
            if($actual===$ext&&self::nativeMimeAllowed($ext,$mime,(bool)$download)) $ready[]=$ext;
        }
        return $ready;
    }
    private static function xml(string $bytes): void {
        if(!class_exists(\XMLReader::class)||preg_match('/<!\s*(?:DOCTYPE|ENTITY)\b/i',$bytes)) self::deny();
        $reader=new \XMLReader();
        $old=libxml_use_internal_errors(true);libxml_clear_errors();
        try {
            if(!$reader->XML($bytes,null,LIBXML_NONET|LIBXML_COMPACT)) self::deny();
            $nodes=0;$root=false;
            while($reader->read()) {
                if(++$nodes>250000||$reader->depth>128||in_array($reader->nodeType,[\XMLReader::DOC_TYPE,\XMLReader::ENTITY_REF],true)) self::deny();
                if($reader->nodeType===\XMLReader::ELEMENT) $root=true;
            }
            if(!$root||libxml_get_errors()) self::deny();
        } finally {$reader->close();libxml_clear_errors();libxml_use_internal_errors($old);}
    }
    private static function text(string $ext,string $bytes): void {
        if(preg_match('//u',$bytes)!==1||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$bytes)!==0) self::deny();
        if($ext==='json') {
            try {json_decode($bytes,true,64,JSON_THROW_ON_ERROR);} catch(\Throwable) {self::deny();}
        } elseif($ext==='jsonl') {
            foreach(explode("\n",$bytes) as $line) {
                if(trim($line)==='') continue;
                try {json_decode($line,true,64,JSON_THROW_ON_ERROR);} catch(\Throwable) {self::deny();}
            }
        } elseif($ext==='xml') self::xml($bytes);
        elseif(in_array($ext,['step','stp'],true)&&(!str_starts_with(ltrim($bytes),"ISO-10303-21;")||!str_ends_with(rtrim($bytes),"END-ISO-10303-21;"))) self::deny();
        elseif($ext==='ics'&&(!str_starts_with(ltrim($bytes),"BEGIN:VCALENDAR")||!str_ends_with(rtrim($bytes),"END:VCALENDAR"))) self::deny();
    }
    /** Read bounded ZIP directory/metadata only. No extraction. Not a malware scanner. */
    private static function office(string $ext,string $bytes,string $state): void {
        if(!class_exists(\ZipArchive::class)||!str_starts_with($bytes,"PK\x03\x04")) self::deny();
        $path=$state.'/media-format-'.bin2hex(random_bytes(32));
        $zip=new \ZipArchive();$opened=false;
        try {
            Storage::writeNew($path,$bytes);
            if($zip->open($path,\ZipArchive::RDONLY|\ZipArchive::CHECKCONS)!==true) self::deny();
            $opened=true;
            if($zip->numFiles<1||$zip->numFiles>4096) self::deny();
            $total=0;$seen=[];
            for($i=0;$i<$zip->numFiles;$i++) {
                $s=$zip->statIndex($i);
                $name=$s['name']??null;$size=$s['size']??null;
                if(!is_string($name)||$name===''||strlen($name)>512||str_starts_with($name,'/')||
                    preg_match('~(?:^|/)\.\.?(?:/|$)|[\\\\:\x00-\x1f\x7f]~',$name)||
                    !is_int($size)||$size<0||$size>33554432||($s['encryption_method']??-1)!==0) self::deny();
                $key=strtolower($name);
                if(isset($seen[$key])||preg_match('~(?:^|/)(?:vbaproject[^/]*|activex|embeddings|scripts|basic)(?:/|$)~i',$name)) self::deny();
                $seen[$key]=true;$total+=$size;
                if($total>134217728) self::deny();
                $ops=0;$attr=0;
                if($zip->getExternalAttributesIndex($i,$ops,$attr)&&$ops===\ZipArchive::OPSYS_UNIX&&(($attr>>16)&0170000)===0120000) self::deny();
            }
            [$mime,$required]=self::OFFICE[$ext];
            if($zip->locateName($required)===false) self::deny();
            if(str_starts_with($ext,'od')) {
                $s=$zip->statName('mimetype');
                if(!$s||$s['size']!==strlen($mime)||$zip->getFromName('mimetype',256)!==$mime) self::deny();
                if($zip->locateName('META-INF/manifest.xml')===false) self::deny();
            } else {
                $s=$zip->statName('[Content_Types].xml');
                if(!$s||$s['size']<1||$s['size']>262144) self::deny();
                $meta=$zip->getFromName('[Content_Types].xml',262144);
                if(!is_string($meta)||strlen($meta)!==$s['size']||preg_match('/macroEnabled|vbaProject|activeX/i',$meta)) self::deny();
                self::xml($meta);
                $main=['docx'=>'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml',
                    'xlsx'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml',
                    'pptx'=>'application/vnd.openxmlformats-officedocument.presentationml.presentation.main+xml',
                    '3mf'=>'application/vnd.ms-package.3dmanufacturing-3dmodel+xml'];
                if(!str_contains($meta,$main[$ext])) self::deny();
            }
        } finally {if($opened)$zip->close();@unlink($path);}
    }
    private static function routerBackup(string $bytes): bool {
        return self::routerBackupHeader($bytes,strlen($bytes));
    }
    private static function routerBackupHeader(string $bytes,int $size): bool {
        if($size<9||strlen($bytes)<8) return false;
        $h=unpack('Vmagic/Vsize',substr($bytes,0,8));
        if(!$h||$h['size']!==$size) return false;
        return match($h['magic']) {
            0xB1A1AC88=>$size>8,
            0x7291A8EF=>$size>44,
            0x7391A8EF=>$size>76,
            default=>false
        };
    }
    public static function validate(string $ext,string $mime,bool $download,string $bytes,string $state): void {
        if(!self::nativeMimeAllowed($ext,$mime,$download)||!class_exists(\finfo::class)) self::deny();
        $actual=(new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if(in_array($ext,self::TEXT,true)) {self::text($ext,$bytes);return;}
        if(isset(self::OFFICE[$ext])) {
            if(!in_array($actual,['application/zip','application/x-zip','application/octet-stream',self::OFFICE[$ext][0]],true)) self::deny();
            self::office($ext,$bytes,$state);return;
        }
        $ok=match($ext) {
            // RouterOS known binary headers; encrypted bodies remain opaque.
            'backup'=>self::routerBackup($bytes),
            'tar'=>strlen($bytes)>=1024&&strlen($bytes)%512===0&&in_array($actual,['application/x-tar','application/x-gtar'],true),
            'gz','tgz'=>strlen($bytes)>=18&&str_starts_with($bytes,"\x1f\x8b\x08")&&in_array($actual,['application/gzip','application/x-gzip'],true),
            'bz2'=>strlen($bytes)>=14&&preg_match('/^BZh[1-9]/D',$bytes)&&$actual==='application/x-bzip2',
            'xz'=>strlen($bytes)>=32&&str_starts_with($bytes,"\xfd7zXZ\x00")&&$actual==='application/x-xz',
            '7z'=>strlen($bytes)>=32&&str_starts_with($bytes,"7z\xbc\xaf\x27\x1c")&&$actual==='application/x-7z-compressed',
            'rar'=>strlen($bytes)>=20&&str_starts_with($bytes,"Rar!\x1a\x07")&&in_array($actual,['application/x-rar','application/vnd.rar','application/x-rar-compressed'],true),
            'sqlite','sqlite3','db'=>strlen($bytes)>=512&&str_starts_with($bytes,"SQLite format 3\x00")&&in_array($actual,['application/vnd.sqlite3','application/x-sqlite3'],true),
            'pcap'=>strlen($bytes)>=24&&in_array(substr($bytes,0,4),["\xd4\xc3\xb2\xa1","\xa1\xb2\xc3\xd4","\x4d\x3c\xb2\xa1","\xa1\xb2\x3c\x4d"],true)&&in_array($actual,['application/vnd.tcpdump.pcap','application/x-pcap'],true),
            'pcapng'=>strlen($bytes)>=28&&str_starts_with($bytes,"\x0a\x0d\x0d\x0a")&&in_array(substr($bytes,8,4),["\x1a\x2b\x3c\x4d","\x4d\x3c\x2b\x1a"],true)&&in_array($actual,['application/vnd.tcpdump.pcap','application/x-pcapng','application/octet-stream'],true),
            default=>false
        };
        if(!$ok) self::deny();
    }
}
