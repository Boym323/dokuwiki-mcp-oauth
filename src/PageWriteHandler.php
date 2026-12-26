<?php
declare(strict_types=1);
namespace DokuWikiMcpOAuth;

/** Page-write response contract after dispatcher policy and identity checks.
 * The supplied writer owns native ACL, lock, preconditions and confirmation. */
final class PageWriteHandler {
    public static function response(string $name,array $args,int|string $id,callable $write): array {
        if(!in_array($name,['core_savePage','core_appendPage','core_deletePage'],true))
            throw new \DomainException('Page operation denied');
        try {
            $write($name,$args);
            $result=['content'=>[['type'=>'text','text'=>($name==='core_deletePage'?'Page deletion confirmed. Historical revision retained.':'Page write confirmed. Re-read the page and its revision.')]],'isError'=>false];
        } catch(WikiToolException $e) {
            $result=['content'=>[['type'=>'text','text'=>$e->getMessage().' — re-read before retrying; do not assume the previous write failed.']],'isError'=>true];
        }
        return ['jsonrpc'=>'2.0','id'=>$id,'result'=>$result];
    }
}
