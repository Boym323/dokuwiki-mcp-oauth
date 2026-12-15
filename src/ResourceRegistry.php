<?php
declare(strict_types=1);
namespace DokuWikiMcpOAuth;

/** Fixed MCP resource registry. Caller must enforce signed scopes and ToolPolicy first. */
final class ResourceRegistry {
    public static function response(string $method,int|string $id,bool $binarySupported): array {
        if(!in_array($method,['resources/list','resources/read'],true))
            throw new \DomainException('Resource denied');
        if(!$binarySupported) {
            if($method==='resources/list') return ['jsonrpc'=>'2.0','id'=>$id,'result'=>['resources'=>[]]];
            return ['jsonrpc'=>'2.0','id'=>$id,'error'=>['code'=>-32602,'message'=>'Resource unavailable']];
        }
        $resource=['uri'=>ToolPolicy::PICKER_URI,'name'=>'DokuWiki attachment picker','mimeType'=>'text/html;profile=mcp-app'];
        if($method==='resources/list') return ['jsonrpc'=>'2.0','id'=>$id,'result'=>['resources'=>[$resource]]];
        $html=file_get_contents(__DIR__.'/media-picker.html');
        if(!is_string($html)) throw new \RuntimeException('Picker resource unavailable');
        $resource['text']=$html;
        $resource['_meta']=['ui'=>['prefersBorder'=>true,'csp'=>['connectDomains'=>[],'resourceDomains'=>[]]],
            'openai/widgetCSP'=>['connect_domains'=>[],'resource_domains'=>[]]];
        return ['jsonrpc'=>'2.0','id'=>$id,'result'=>['contents'=>[$resource]]];
    }
}
