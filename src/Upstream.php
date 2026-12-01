<?php
declare(strict_types=1);
namespace DokuWikiMcpOAuth;

/** Fixed HTTPS upstream; no client-supplied URL, cookies, headers or redirects. */
final class Upstream {
    public function __construct(private array $c) {}
    public function rpc(array $request): array {
        $curl=curl_init($this->c['upstream']);
        curl_setopt_array($curl,[
            CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($request,JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$this->c['upstream_token'],'Content-Type: application/json','Accept: application/json'],
            CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>25,
        ]);
        $out=curl_exec($curl);
        $status=curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        if(!is_string($out)||$status!==200||strlen($out)>16*1024*1024) throw new \RuntimeException('Upstream unavailable');
        $data=json_decode($out,true,512,JSON_THROW_ON_ERROR);
        if(!is_array($data)||($data['jsonrpc']??null)!=='2.0') throw new \RuntimeException('Invalid upstream response');
        return $data;
    }
    public function call(string $name,array $args=[]): mixed {
        $r=$this->rpc(['jsonrpc'=>'2.0','id'=>1,'method'=>'tools/call','params'=>['name'=>$name,'arguments'=>(object)$args]]);
        if(isset($r['error'])||($r['result']['isError']??true)!==false) throw new \RuntimeException('Wiki tool failed');
        $text=$r['result']['content'][0]['text']??null;
        if(!is_string($text)) throw new \RuntimeException('Invalid wiki response');
        $decoded=json_decode($text,true);
        return json_last_error()===JSON_ERROR_NONE?$decoded:$text;
    }
    public function assertIdentity(): void {
        $who=$this->call('core_whoAmI');
        if(!is_array($who)||($who['login']??null)!==$this->c['user']||
            ($who['isadmin']??true)!==false||($who['ismanager']??true)!==false||
            !in_array('mcp',$who['groups']??[],true)) throw new \RuntimeException('Unexpected upstream identity');
    }
}
