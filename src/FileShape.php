<?php
declare(strict_types=1);
namespace DokuWikiMcpOAuth;

/**
 * Diagnostic projection, not a normalization or import policy.
 * All output keys and string values are fixed vocabulary. No arbitrary input
 * key, ID, URL, name, content, length or exception is returned or logged.
 */
final class FileShape {
    private const FIELDS=['download_url','file_id','mime_type','file_name',
        'downloadUrl','fileId','mimeType','fileName','id','url','name','type',
        'size','size_bytes','file','files','file_ids'];
    private static function kind(mixed $v): string {
        return match(true) {
            $v instanceof \stdClass=>'object',is_array($v)=>'array',is_string($v)=>'string',
            is_int($v)=>'integer',is_float($v)=>'number',is_bool($v)=>'boolean',
            $v===null=>'null',default=>'other'
        };
    }
    private static function shape(mixed $v,int $depth=0): array {
        $r=['type'=>self::kind($v)];
        if(is_string($v)) {
            $r['bare_id_format']=preg_match('/^file_[a-zA-Z0-9_-]{1,250}$/D',$v)===1;
            $r['https_prefix']=str_starts_with($v,'https://');
            if($depth===0&&strlen($v)<=16384&&in_array(substr(ltrim($v),0,1),['{','['],true)) {
                try {$r['json_string_shape']=self::shape(json_decode($v,false,16,JSON_THROW_ON_ERROR),1);}
                catch(\JsonException) {$r['json_string_invalid']=true;}
            }
        }
        if(is_array($v)) {
            $r['empty']=$v===[];
            $r['multiple']=count($v)>1;
            if($depth<2&&$v!==[]) $r['first_item']=self::shape($v[0],$depth+1);
        }
        if($v instanceof \stdClass) {
            $fields=get_object_vars($v);
            $r['fields']=[];
            foreach(self::FIELDS as $key) {
                if(!array_key_exists($key,$fields)) continue;
                $r['fields'][$key]=self::kind($fields[$key]);
            }
            $r['unknown_fields_present']=array_diff_key($fields,array_fill_keys(self::FIELDS,true))!==[];
            $r['unexpected_for_strict_descriptor']=array_diff_key($fields,array_fill_keys(['download_url','file_id','mime_type','file_name'],true))!==[];
            $id=$fields['file_id']??null;$url=$fields['download_url']??null;
            $r['file_id_legacy_format']=is_string($id)&&preg_match('/^[a-zA-Z0-9_-]{1,256}$/D',$id)===1;
            $r['file_id_valid']=ToolPolicy::validProviderFileId($id);
            $r['file_id_empty']=is_string($id)&&$id==='';
            $r['download_url_string_within_limit']=is_string($url)&&strlen($url)<=8192;
            $r['download_url_https_prefix']=is_string($url)&&str_starts_with($url,'https://');
            foreach(['mime_type','file_name'] as $key) {
                $r[$key.'_valid']=!isset($fields[$key])||(is_string($fields[$key])&&strlen($fields[$key])<=512);
            }
            $r['strict_descriptor_shape_valid']=!$r['unexpected_for_strict_descriptor']&&$r['file_id_valid']&&
                $r['download_url_string_within_limit']&&$r['mime_type_valid']&&$r['file_name_valid'];
            if($depth<2) foreach(['file','files'] as $key) {
                if(isset($fields[$key])&&(is_array($fields[$key])||$fields[$key] instanceof \stdClass))
                    $r[$key.'_shape']=self::shape($fields[$key],$depth+1);
            }
        }
        return $r;
    }
    public static function inspect(mixed $value): array {
        return ['diagnostic_version'=>2,'fetched'=>false,'shape'=>self::shape($value)];
    }
}
