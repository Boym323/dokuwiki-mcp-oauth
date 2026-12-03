<?php
declare(strict_types=1);
namespace DokuWikiMcpOAuth;

/** Small, explicit read-only selections; never scan/hash an entire namespace. */
final class MediaAudit {
    public const MAX_FILE_BYTES=33554432;
    public const MAX_TOTAL_BYTES=67108864;

    public static function run(array $ids,string $mode,callable $read): array {
        if(count($ids)<1||count($ids)>3||!in_array($mode,['duplicates','references'],true))
            throw new \DomainException('Invalid audit selection');
        $items=[];$groups=[];$complete=true;$remaining=self::MAX_TOTAL_BYTES;
        $deadline=hrtime(true)+12000000000;$stopped=false;
        foreach($ids as $id) {
            if($stopped||hrtime(true)>=$deadline||($mode==='duplicates'&&$remaining<=0)) {
                $items[]=['id'=>$id,'status'=>'not_attempted'];$complete=false;continue;
            }
            $cap=min(self::MAX_FILE_BYTES,$remaining);
            try {
                $value=$read($id,$mode,$cap);
                if(is_array($value)&&($value['error']??null)==='media_guard_busy') {
                    $items[]=['id'=>$id,'status'=>'busy'];$complete=false;$stopped=true;continue;
                }
                if($mode==='duplicates') {
                    if(!is_array($value)||($value['ok']??false)!==true||($value['id']??null)!==$id||
                        !is_int($value['size']??null)||$value['size']<1||$value['size']>$cap||
                        !is_int($value['revision']??null)||$value['revision']<1||
                        !is_string($value['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$value['sha256']))
                        throw new \DomainException('Digest unavailable');
                    $remaining-=$value['size'];
                    $item=['id'=>$id,'status'=>'checked','size'=>$value['size'],'revision'=>$value['revision'],'sha256'=>$value['sha256']];
                    $key=$value['sha256'].':'.$value['size'];
                    $groups[$key][]=$item;
                } else {
                    if(!is_array($value)||!array_is_list($value)) throw new \DomainException('Reference lookup unavailable');
                    $item=['id'=>$id,'status'=>'checked','visible_indexed_reference_count'=>count($value),
                        'reference_state'=>$value===[]?'no_visible_indexed_references':'visible_indexed_references'];
                }
                $items[]=$item;
            } catch(WikiToolException $e) {
                $busy=$e->getMessage()==='media_guard_busy';
                $items[]=['id'=>$id,'status'=>$busy?'busy':'unavailable'];$complete=false;
                // A failed hash may have consumed the full admitted cap.
                if($mode==='duplicates') $remaining-=$cap;
                if($busy) $stopped=true;
            } catch(\Throwable) {
                $items[]=['id'=>$id,'status'=>'unavailable'];$complete=false;
                if($mode==='duplicates') $remaining-=$cap;
            }
        }
        $duplicates=[];
        foreach($groups as $group) if(count($group)>1) $duplicates[]=[
            'sha256'=>$group[0]['sha256'],'size'=>$group[0]['size'],
            'members'=>array_map(static fn($item)=>['id'=>$item['id'],'revision'=>$item['revision']],$group)];
        return ['mode'=>$mode,'complete'=>$complete,'items'=>$items,'duplicate_groups'=>$duplicates,
            'coverage'=>$mode==='duplicates'?'checked_revisions_only':'visible_indexed_references_only',
            'note'=>'Not a snapshot or deletion authorization. Unavailable and unattempted files are not evidence of absence.'];
    }
}
