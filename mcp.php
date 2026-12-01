<?php
declare(strict_types=1);
use DokuWikiMcpOAuth\{Store,ToolPolicy,Upstream};
use GuzzleHttp\Psr7\ServerRequest;
use League\OAuth2\Server\ResourceServer;
use function DokuWikiMcpOAuth\{config,json,challenge};
if(!defined('DOKU_INC')) define('DOKU_INC',__DIR__.'/../../../');
// Do not let the wiki authenticate the OAuth access token as a native wiki token.
define('NOSESSION',true);
require_once DOKU_INC.'inc/init.php';
require_once __DIR__.'/vendor/autoload.php';
require_once __DIR__.'/src/bootstrap.php';
require_once __DIR__.'/src/OAuth.php';
require_once __DIR__.'/src/ToolPolicy.php';
require_once __DIR__.'/src/Upstream.php';

try {
    $c=config();
    $store=new Store($c);
    try {
        $request=(new ResourceServer($store,$c['state_dir'].'/public.pem'))->validateAuthenticatedRequest(ServerRequest::fromGlobals());
        if($request->getAttribute('oauth_client_id')!==$c['client_id']||
           $request->getAttribute('oauth_user_id')!==$c['user']) throw new RuntimeException('Token identity mismatch');
    } catch(Throwable) {json(['error'=>'invalid_token'],401,challenge($c));}
    $scopes=$request->getAttribute('oauth_scopes',[]);
    if(!$c['enable_writes']) $scopes=array_values(array_diff($scopes,['wiki:write']));
    if(!in_array('wiki:read',$scopes,true)) json(['error'=>'insufficient_scope'],403,challenge($c));
    if($_SERVER['REQUEST_METHOD']!=='POST') json(['error'=>'method_not_allowed'],405,['Allow'=>'POST']);
    $body=file_get_contents('php://input',false,null,0,2*1024*1024+1);
    if(!is_string($body)||strlen($body)>2*1024*1024) json(['error'=>'request_too_large'],413);
    try {$rpc=json_decode($body,false,128,JSON_THROW_ON_ERROR);} catch(JsonException) {
        json(['jsonrpc'=>'2.0','id'=>null,'error'=>['code'=>-32700,'message'=>'Parse error']]);
    }
    $id=($rpc instanceof stdClass)?($rpc->id??null):null;
    if(!is_null($id)&&!is_string($id)&&!is_int($id)) $id=null;
    try{ToolPolicy::assertAllowed($rpc,$scopes);}catch(DomainException) {
        json(['jsonrpc'=>'2.0','id'=>$id,'error'=>['code'=>-32602,'message'=>'Request denied']]);
    }
    $method=$rpc->method;
    if(in_array($method,['notifications/initialized','notifications/cancelled'],true)) {
        http_response_code(202);exit;
    }
    if(!property_exists($rpc,'id')) json(['error'=>'id_required'],400);
    if($method==='ping') json(['jsonrpc'=>'2.0','id'=>$id,'result'=>(object)[]]);
    $upstream=new Upstream($c);
    $upstream->assertIdentity();
    // Writes deliberately remain blocked until a revision-aware integration test and review.
    if($method==='tools/call' && in_array($rpc->params->name,['core_savePage','core_appendPage'],true)) {
        json(['jsonrpc'=>'2.0','id'=>$id,'result'=>['content'=>[['type'=>'text','text'=>'Writes disabled pending integration validation']],'isError'=>true]]);
    }
    $forward=json_decode($body,true,128,JSON_THROW_ON_ERROR);
    $response=$upstream->rpc($forward);
    if($method==='tools/list' && isset($response['result']['tools'])) {
        $allowed=ToolPolicy::allowedTools(['wiki:read']);
        $response['result']['tools']=array_values(array_filter($response['result']['tools'],fn($tool)=>in_array($tool['name']??null,$allowed,true)));
    }
    json($response);
} catch(Throwable $e) {
    error_log('mcpoauth: MCP request failed');
    json(['error'=>'server_error'],500);
}
