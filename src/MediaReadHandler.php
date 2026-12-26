<?php
declare(strict_types=1);
namespace DokuWikiMcpOAuth;

/** Build read-only media inventory/search responses after dispatcher authorization. */
final class MediaReadHandler {
    public static function inventoryResponse(array $args,int|string $id,callable $listMedia): array {
        try {
            $namespace=$args['namespace']??'';
            $depth=$args['depth']??1;
            $items=$listMedia($namespace,$depth);
            $value=MediaInventory::summarize($items,$namespace,$depth);
            $result=['content'=>[['type'=>'text','text'=>json_encode($value,JSON_THROW_ON_ERROR)]],'isError'=>false];
        } catch(WikiToolException $e) {
            if($e->getMessage()==='media_guard_busy') throw $e;
            $result=['content'=>[['type'=>'text','text'=>'Media inventory unavailable.']],'isError'=>true];
        } catch(\\DomainException) {
            $result=['content'=>[['type'=>'text','text'=>'Media inventory exceeds limits or contains invalid metadata. Narrow the namespace or depth.']],'isError'=>true];
        }
        return ['jsonrpc'=>'2.0','id'=>$id,'result'=>$result];
    }

    public static function searchResponse(array $args,int|string $id,callable $listMedia): array {
        try {
            $items=$listMedia($args['namespace']??'',$args['depth']??1);
            if(!is_array($items)||!array_is_list($items)) throw new WikiToolException('invalid_media_listing');
            $query=strtolower(trim($args['query']));
            $matches=[];
            foreach($items as $item) {
                if(!is_array($item)||!is_string($item['id']??null)||
                    !is_int($item['permission']??null)||$item['permission']<1) throw new WikiToolException('invalid_media_listing');
                if(str_contains(strtolower($item['id']),$query)) $matches[]=$item;
            }
            usort($matches,static fn($a,$b)=>strcmp($a['id'],$b['id']));
            $offset=$args['offset']??0;
            $limit=$args['limit']??50;
            $value=['total'=>count($matches),'offset'=>$offset,'limit'=>$limit,
                'items'=>array_slice($matches,$offset,$limit)];
            $result=['content'=>[['type'=>'text','text'=>json_encode($value,JSON_THROW_ON_ERROR)]],'isError'=>false];
        } catch(WikiToolException $e) {
            if($e->getMessage()==='media_guard_busy') throw $e;
            $result=['content'=>[['type'=>'text','text'=>'Media search unavailable.']],'isError'=>true];
        }
        return ['jsonrpc'=>'2.0','id'=>$id,'result'=>$result];
    }
}
