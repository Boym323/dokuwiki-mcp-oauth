<?php
declare(strict_types=1);
namespace DokuWikiMcpOAuth;

/** Aggregate only native ACL-filtered metadata; no filesystem access or extra RPCs. */
final class MediaInventory {
    public const MAX_ITEMS=10000;
    public const MAX_GROUPS=200;

    private static function add(array &$groups,string $key,int $size): void {
        if(!isset($groups[$key])) {
            if(count($groups)>=self::MAX_GROUPS) throw new \DomainException('Inventory group limit');
            $groups[$key]=['count'=>0,'bytes'=>0];
        }
        $groups[$key]['count']++;
        $groups[$key]['bytes']+=$size;
    }

    public static function summarize(mixed $items,string $namespace,int $depth): array {
        if(!is_array($items)||!array_is_list($items)||count($items)>self::MAX_ITEMS||
            $depth<1||$depth>3) throw new \DomainException('Invalid inventory listing');
        $seen=[];$namespaces=[];$extensions=[];$bytes=0;
        foreach($items as $item) {
            $id=is_array($item)?($item['id']??null):null;
            $size=is_array($item)?($item['size']??null):null;
            if(!is_string($id)||$id===''||strlen($id)>255||
                !is_int($size)||$size<0||!is_int($item['permission']??null)||$item['permission']<1||
                ($namespace!==''&&!str_starts_with($id,$namespace.':'))||
                isset($seen[$id])||$size>PHP_INT_MAX-$bytes)
                throw new \DomainException('Invalid inventory item');
            $seen[$id]=true;
            $bytes+=$size;
            $pos=strrpos($id,':');
            $ns=$pos===false?'':substr($id,0,$pos);
            $filename=$pos===false?$id:substr($id,$pos+1);
            $ext=strtolower(pathinfo($filename,PATHINFO_EXTENSION));
            self::add($namespaces,$ns,$size);
            self::add($extensions,$ext,$size);
        }
        ksort($namespaces,SORT_STRING);ksort($extensions,SORT_STRING);
        $rows=static function(array $groups,string $field): array {
            $out=[];
            foreach($groups as $key=>$value) $out[]=[$field=>(string)$key]+$value;
            return $out;
        };
        return ['namespace'=>$namespace,'depth'=>$depth,'coverage'=>'native_acl_visible_listing',
            'count'=>count($seen),'bytes'=>$bytes,'by_namespace'=>$rows($namespaces,'namespace'),
            'by_extension'=>$rows($extensions,'extension')];
    }
}
