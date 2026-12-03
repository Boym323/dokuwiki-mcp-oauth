<?php
declare(strict_types=1);
namespace DokuWikiMcpOAuth;

/** Bounded OPC/3MF validation in private staging. Never extract, rewrite,
 * render, execute or resolve package relationships. Not a slicer validator. */
final class ThreeMf {
    private const MODEL='3D/3dmodel.model';
    private const TYPE='application/vnd.ms-package.3dmanufacturing-3dmodel+xml';
    private const NS_MODEL='http://schemas.microsoft.com/3dmanufacturing/core/2015/02';
    private const NS_TYPES='http://schemas.openxmlformats.org/package/2006/content-types';
    private const NS_RELS='http://schemas.openxmlformats.org/package/2006/relationships';
    private const REL_MODEL='http://schemas.microsoft.com/3dmanufacturing/2013/01/3dmodel';
    public const MAX_MODEL=512*1048576;
    public const MAX_TOTAL=768*1048576;
    private const MAX_OTHER=32*1048576;
    private const MAX_META=262144;
    private const MAX_NODES=30000000;
    private static function deny(): never {throw new MediaMutationException('media_mime_denied');}
    private static function time(float $deadline): void {
        if(hrtime(true)/1e9>$deadline) throw new MediaMutationException('media_validation_timeout');
    }
    private static function safeName(string $name): bool {
        return $name!==''&&strlen($name)<=512&&preg_match('//u',$name)===1&&
            !str_starts_with($name,'/')&&!str_contains($name,'//')&&
            !preg_match('~(?:^|/)\.\.?(?:/|$)|[\\\\:%#?\x00-\x1f\x7f]~',$name)&&
            !preg_match('~(?:^|/)(?:vbaproject[^/]*|activex|embeddings|scripts|basic)(?:/|$)~i',$name);
    }
    private static function stream(\ZipArchive $zip,int $i) {
        $f=$zip->getStreamIndex($i);
        if(!is_resource($f)) self::deny();
        return $f;
    }
    /** Independently verify actual decompressed size and CRC, not only
     * attacker-controlled central directory metadata. Bounded chunks. */
    private static function checkBytes(\ZipArchive $zip,int $i,array $s,float $deadline): void {
        $f=self::stream($zip,$i);
        try {
            $count=0;$hash=hash_init('crc32b');
            $xml=preg_match('/\.(?:xml|rels|model)$/iD',$s['name'])===1;$carry='';
            while(!feof($f)) {
                self::time($deadline);
                $chunk=@fread($f,65536);
                if($chunk===false||($chunk===''&&!feof($f))) self::deny();
                $count+=strlen($chunk);
                if($count>$s['size']) self::deny();
                if($xml) {
                    // Require UTF-8-compatible XML, and refuse DTD/entity
                    // declarations before libxml sees the first byte.
                    if(str_contains($chunk,"\0")||preg_match('/<!\s*(?:DOCTYPE|ENTITY)\b/i',$carry.$chunk)) self::deny();
                    $carry=substr($carry.$chunk,-32);
                }
                hash_update($hash,$chunk);
            }
            if($count!==$s['size']||!hash_equals(sprintf('%08x',$s['crc']),hash_final($hash))) self::deny();
        } finally {fclose($f);}
    }
    /** XMLReader::fromStream (PHP >=8.4) reads directly from a bounded ZIP
     * member; no filesystem extraction, DOM or XML entity expansion. */
    private static function xml(\ZipArchive $zip,int $i,array $s,float $deadline,int &$nodes): void {
        $f=self::stream($zip,$i);$r=null;
        $old=libxml_use_internal_errors(true);libxml_clear_errors();
        try {
            $flags=LIBXML_NONET|LIBXML_COMPACT|(defined('LIBXML_NO_XXE')?constant('LIBXML_NO_XXE'):0);
            $r=\XMLReader::fromStream($f,'UTF-8',$flags);
            foreach([\XMLReader::LOADDTD,\XMLReader::DEFAULTATTRS,\XMLReader::VALIDATE,\XMLReader::SUBST_ENTITIES] as $prop)
                if(!$r->setParserProperty($prop,false)) self::deny();
            $name=$s['name'];$lower=strtolower($name);
            $model=str_ends_with($lower,'.model');
            $rels=str_ends_with($lower,'.rels');
            $types=$name==='[Content_Types].xml';
            $root=false;$mainType=false;$modelLinks=0;$resources=false;$build=false;
            while($r->read()) {
                if(++$nodes>self::MAX_NODES||$r->depth>128||$r->attributeCount>64||
                    in_array($r->nodeType,[\XMLReader::DOC_TYPE,\XMLReader::ENTITY,\XMLReader::ENTITY_REF,\XMLReader::NOTATION],true)) self::deny();
                if(($nodes&4095)===0) {
                    self::time($deadline);
                    if(libxml_get_last_error()!==false) self::deny();
                }
                if($r->nodeType!==\XMLReader::ELEMENT) continue;
                if(!$root) {
                    if($r->depth!==0) self::deny();
                    if($model&&($r->localName!=='model'||$r->namespaceURI!==self::NS_MODEL)) self::deny();
                    if($types&&($r->localName!=='Types'||$r->namespaceURI!==self::NS_TYPES)) self::deny();
                    if($rels&&($r->localName!=='Relationships'||$r->namespaceURI!==self::NS_RELS)) self::deny();
                    $root=true;
                }
                if($model&&$r->depth===1&&$r->namespaceURI===self::NS_MODEL) {
                    if($r->localName==='resources') $resources=true;
                    if($r->localName==='build') $build=true;
                }
                if($types&&$r->depth===1&&$r->namespaceURI===self::NS_TYPES) {
                    $ct=$r->getAttribute('ContentType')??'';
                    if(preg_match('/macroEnabled|vbaProject|activeX/i',$ct)) self::deny();
                    if($ct===self::TYPE&&(($r->localName==='Default'&&strtolower($r->getAttribute('Extension')??'')==='model')||
                        ($r->localName==='Override'&&$r->getAttribute('PartName')==='/'.self::MODEL))) $mainType=true;
                }
                if($rels&&$r->depth===1&&$r->localName==='Relationship'&&$r->namespaceURI===self::NS_RELS) {
                    $target=$r->getAttribute('Target')??'';
                    $mode=$r->getAttribute('TargetMode');
                    if(($mode!==null&&$mode!=='Internal')||!self::safeName(ltrim($target,'/'))||str_starts_with($target,'//')) self::deny();
                    if($name==='_rels/.rels'&&$r->getAttribute('Type')===self::REL_MODEL) {
                        if(ltrim($target,'/')!==self::MODEL||++$modelLinks!==1) self::deny();
                    }
                }
            }
            self::time($deadline);
            if(!$root||libxml_get_last_error()!==false||($types&&!$mainType)||
                ($name==='_rels/.rels'&&$modelLinks!==1)||($name===self::MODEL&&(!$resources||!$build))) self::deny();
        } catch(MediaMutationException $e) {throw $e;}
        catch(\Throwable) {self::deny();}
        finally {
            if($r!==null) $r->close();
            if(is_resource($f)) fclose($f);
            libxml_clear_errors();libxml_use_internal_errors($old);
        }
    }
    /** Refuse huge/ambiguous central directories before libzip allocates
     * per-entry structures. Supported limits fit ordinary single-disk ZIP. */
    private static function directory(string $path,int $size): int {
        $f=@fopen($path,'rb');
        if(!$f) self::deny();
        try {
            $st=fstat($f);
            $n=min($size,65557);
            if(!is_array($st)||$st['size']!==$size||$n<22||fseek($f,-$n,SEEK_END)!==0) self::deny();
            $tail=stream_get_contents($f,$n);
            if(!is_string($tail)||strlen($tail)!==$n) self::deny();
            $pos=strrpos($tail,"PK\x05\x06");
            if($pos===false||strlen($tail)-$pos<22) self::deny();
            $e=unpack('vdisk/vcentralDisk/vdiskEntries/vtotalEntries/VcentralSize/VcentralOffset/vcommentSize',substr($tail,$pos+4,18));
            if(!$e||$e['disk']!==0||$e['centralDisk']!==0||$e['diskEntries']!==$e['totalEntries']||
                $e['totalEntries']<1||$e['totalEntries']>4096||$e['centralSize']<46||
                $e['centralSize']>8*1048576||$e['centralOffset']<4||
                $e['centralOffset']+$e['centralSize']!==$size-$n+$pos||
                $e['commentSize']!==$n-$pos-22) self::deny();
            return $e['totalEntries'];
        } finally {fclose($f);}
    }
    public static function validate(string $path,int $size,int $seconds=90): void {
        if(!class_exists(\ZipArchive::class)||!class_exists(\XMLReader::class)||!method_exists(\XMLReader::class,'fromStream')||
            $size<1||$seconds<1||$seconds>180) self::deny();
        $deadline=hrtime(true)/1e9+$seconds;
        $expectedEntries=self::directory($path,$size);
        $zip=new \ZipArchive();$opened=false;
        try {
            if($zip->open($path,\ZipArchive::RDONLY|\ZipArchive::CHECKCONS)!==true) self::deny();
            $opened=true;
            if($zip->numFiles!==$expectedEntries) self::deny();
            $total=0;$packed=0;$seen=[];$entries=[];$required=[];
            for($i=0;$i<$zip->numFiles;$i++) {
                self::time($deadline);
                $s=$zip->statIndex($i);$name=$s['name']??null;$n=$s['size']??null;$c=$s['comp_size']??null;
                if(!is_string($name)||!self::safeName($name)||!is_int($n)||!is_int($c)||$n<0||$c<0||$c>$size||
                    !is_int($s['crc']??null)||($s['encryption_method']??-1)!==0||
                    !in_array($s['comp_method']??-1,[\ZipArchive::CM_STORE,\ZipArchive::CM_DEFLATE],true)) self::deny();
                $key=strtolower(rtrim($name,'/'));$dir=str_ends_with($name,'/');
                $model=str_ends_with($key,'.model');
                $limit=$model?self::MAX_MODEL:self::MAX_OTHER;
                if($name==='[Content_Types].xml'||$name==='_rels/.rels') $limit=self::MAX_META;
                if(isset($seen[$key])||$n>$limit||($dir&&$n!==0)||
                    $n>max(1048576,$c*200)||($n>0&&$c===0)) self::deny();
                $seen[$key]=true;$total+=$n;$packed+=$c;
                if($total>self::MAX_TOTAL||$packed>$size) self::deny();
                $ops=0;$attr=0;
                if(!$zip->getExternalAttributesIndex($i,$ops,$attr)) self::deny();
                if($ops===\ZipArchive::OPSYS_UNIX) {
                    $kind=($attr>>16)&0170000;
                    if(!in_array($kind,[0,$dir?0040000:0100000],true)) self::deny();
                }
                if(!$dir) {
                    $entries[$i]=$s;
                    $required[$name]=true;
                }
            }
            foreach(['[Content_Types].xml','_rels/.rels',self::MODEL] as $name)
                if(!isset($required[$name])) self::deny();
            $nodes=0;
            foreach($entries as $i=>$s) {
                self::checkBytes($zip,$i,$s,$deadline);
                $name=strtolower($s['name']);
                if(preg_match('/\.(?:xml|rels|model)$/D',$name)) self::xml($zip,$i,$s,$deadline,$nodes);
            }
        } catch(MediaMutationException $e) {throw $e;}
        catch(\Throwable) {self::deny();}
        finally {if($opened) $zip->close();}
    }
}
