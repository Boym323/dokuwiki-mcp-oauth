<?php
declare(strict_types=1);
use DokuWikiMcpOAuth\{Store,ToolPolicy,Upstream,WikiToolException,MediaMutation,MediaMutationException};
use GuzzleHttp\Psr7\ServerRequest;
use League\OAuth2\Server\ResourceServer;
use function DokuWikiMcpOAuth\{config,json,challenge,checkRequestOrigin};
if(!defined('DOKU_INC')) define('DOKU_INC',__DIR__.'/../../../');
// Do not let the wiki authenticate the OAuth access token as a native wiki token.
define('NOSESSION',true);
require_once DOKU_INC.'inc/init.php';
require_once __DIR__.'/src/UpdateLock.php';
\DokuWikiMcpOAuth\UpdateLock::endpoint();
require_once __DIR__.'/vendor/autoload.php';
require_once __DIR__.'/src/bootstrap.php';
require_once __DIR__.'/src/OAuth.php';
require_once __DIR__.'/src/ToolPolicy.php';
require_once __DIR__.'/src/Upstream.php';

try {
    $c=config();
    checkRequestOrigin($c);
    $store=new Store($c);
    try {
        $request=(new ResourceServer($store,$c['state_dir'].'/public.pem'))->validateAuthenticatedRequest(ServerRequest::fromGlobals());
        if($request->getAttribute('oauth_client_id')!==$c['client_id']||
           $request->getAttribute('oauth_user_id')!==$c['user']) throw new RuntimeException('Token identity mismatch');
    } catch(Throwable) {json(['error'=>'invalid_token'],401,challenge($c));}
    $scopes=$request->getAttribute('oauth_scopes',[]);
    if(!$c['enable_writes']) $scopes=array_values(array_diff($scopes,['wiki:write']));
    if(empty($c['media_write_ids'])) $scopes=array_values(array_diff($scopes,['wiki:media:write']));
    if(!in_array('wiki:read',$scopes,true)) json(['error'=>'insufficient_scope'],403,challenge($c));
    header('Cache-Control: no-store');
    if($_SERVER['REQUEST_METHOD']!=='POST') json(['error'=>'method_not_allowed'],405,['Allow'=>'POST']);
    $body=file_get_contents('php://input',false,null,0,2*1024*1024+1);
    if(!is_string($body)||strlen($body)>2*1024*1024) json(['error'=>'request_too_large'],413);
    try {$rpc=json_decode($body,false,128,JSON_THROW_ON_ERROR);} catch(JsonException) {
        json(['jsonrpc'=>'2.0','id'=>null,'error'=>['code'=>-32700,'message'=>'Parse error']]);
    }
    $id=($rpc instanceof stdClass)?($rpc->id??null):null;
    if(!is_string($id)&&!is_int($id)) $id=null;
    try{ToolPolicy::assertAllowed($rpc,$scopes);}catch(DomainException) {
        json(['jsonrpc'=>'2.0','id'=>$id,'error'=>['code'=>-32602,'message'=>'Request denied']]);
    }
    $method=$rpc->method;
    if(in_array($method,['notifications/initialized','notifications/cancelled'],true)) {
        http_response_code(202);exit;
    }
    if($id===null) json(['error'=>'id_required'],400);
    if($method==='ping') json(['jsonrpc'=>'2.0','id'=>$id,'result'=>(object)[]]);
    $upstream=new Upstream($c);
    $upstream->assertIdentity();
    // Do not expose media tools on an upstream version whose media ACL was not inspected.
    $mediaSupported=false;
    if($method==='tools/list' || ($method==='tools/call' && (ToolPolicy::isMediaRead($rpc->params->name)||ToolPolicy::isMediaWrite($rpc->params->name)))) {
        try {$mediaSupported=ToolPolicy::supportsMediaRead($upstream->call('core_getWikiVersion'));}
        catch(Throwable) {error_log('mcpoauth: media version check unavailable');}
    }
    // Native MCP debug logging contains full request and response bodies.
    // The configured upstream is this wiki's fixed native MCP endpoint.
    $binarySupported=$mediaSupported&&! \dokuwiki\Logger::getInstance(\dokuwiki\Logger::LOG_DEBUG)->isLogging();
    $mutationSupported=$binarySupported&&MediaMutation::enabled($c)&&in_array('wiki:media:write',$scopes,true);
    $forward=['jsonrpc'=>'2.0','id'=>$id,'method'=>$method];
    if($method==='tools/call') {
        $name=$rpc->params->name;
        $args=(array)($rpc->params->arguments??new stdClass());
        if(ToolPolicy::isMediaRead($name)||ToolPolicy::isMediaWrite($name)) {
            $mediaId=in_array($name,['core_listMedia','core_searchMedia'],true)?($args['namespace']??''):($args['media']??'');
            if(!$mediaSupported || ($mediaId!=='' && cleanID($mediaId)!==$mediaId)) {
                json(['jsonrpc'=>'2.0','id'=>$id,'result'=>['content'=>[['type'=>'text','text'=>'Media operation unavailable or invalid ID.']],'isError'=>true]]);
            }
        }
        if(ToolPolicy::isMediaWrite($name)) {
            try {
                if(!$mutationSupported) throw new MediaMutationException('media_write_denied');
                $value=MediaMutation::request($c,$upstream,$name,$args);
                $result=['content'=>[['type'=>'text','text'=>json_encode($value,JSON_THROW_ON_ERROR)]],'isError'=>false];
            } catch(MediaMutationException $e) {
                $result=['content'=>[['type'=>'text','text'=>$e->getMessage().' — re-read before retrying; do not assume the previous operation failed.']],'isError'=>true];
            } catch(Throwable) {
                $result=['content'=>[['type'=>'text','text'=>'media_operation_unconfirmed — re-read before retrying.']],'isError'=>true];
            }
            json(['jsonrpc'=>'2.0','id'=>$id,'result'=>$result]);
        }
        if($name==='core_searchMedia') {
            try {
                $items=$upstream->call('core_listMedia',['namespace'=>$args['namespace']??'','depth'=>$args['depth']??1]);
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
                $result=['content'=>[['type'=>'text','text'=>'Media search unavailable.']],'isError'=>true];
            }
            json(['jsonrpc'=>'2.0','id'=>$id,'result'=>$result]);
        }
        if($name==='core_getMedia') {
            try {
                if(!$binarySupported) throw new WikiToolException('media_debug_logging_enabled');
                $media=$upstream->readMedia($args);
                $result=['content'=>[['type'=>'text','text'=>json_encode($media,JSON_THROW_ON_ERROR)]],'isError'=>false];
            } catch(WikiToolException $e) {
                $result=['content'=>[['type'=>'text','text'=>$e->getMessage()]],'isError'=>true];
            }
            json(['jsonrpc'=>'2.0','id'=>$id,'result'=>$result]);
        }
        if($name==='core_getMediaHistory') {
            try {
                $history=$upstream->call($name,$args);
                if(!is_array($history)||!array_is_list($history)) throw new WikiToolException('invalid_media_history');
                $safe=[];
                foreach($history as $item) {
                    if(!is_array($item)||($item['id']??null)!==$args['media']||
                        !is_int($item['revision']??null)||$item['revision']<=0||
                        !is_int($item['sizechange']??null)||!is_string($item['type']??null)) {
                        throw new WikiToolException('invalid_media_history');
                    }
                    $safe[]=array_intersect_key($item,array_flip(['id','revision','type','sizechange']));
                }
                $result=['content'=>[['type'=>'text','text'=>json_encode($safe,JSON_THROW_ON_ERROR)]],'isError'=>false];
            } catch(WikiToolException $e) {
                $result=['content'=>[['type'=>'text','text'=>'Media history unavailable.']],'isError'=>true];
            }
            json(['jsonrpc'=>'2.0','id'=>$id,'result'=>$result]);
        }
        if(in_array($name,['core_savePage','core_appendPage'],true)) {
            try {
                $upstream->write($name,$args);
                $result=['content'=>[['type'=>'text','text'=>'Page write confirmed. Re-read the page and its revision.']],'isError'=>false];
            } catch(WikiToolException $e) {
                $result=['content'=>[['type'=>'text','text'=>$e->getMessage().' — re-read before retrying; do not assume the previous write failed.']],'isError'=>true];
            }
            json(['jsonrpc'=>'2.0','id'=>$id,'result'=>$result]);
        }
        if($name==='core_getPageInfo') $args['hash']=true;
        $forward['params']=['name'=>$name,'arguments'=>(object)$args];
    } elseif($method==='initialize') {
        if(!($rpc->params??null) instanceof stdClass) json(['error'=>'invalid_request'],400);
        $forward['params']=$rpc->params;
    }
    $response=$upstream->rpc($forward);
    if($method==='tools/list' && isset($response['result']->tools)) {
        $allowed=ToolPolicy::allowedTools($scopes);
        $tools=array_values(array_filter($response['result']->tools,fn($tool)=>in_array($tool->name??null,$allowed,true) && !ToolPolicy::isMediaWrite($tool->name) && ($mediaSupported || !ToolPolicy::isMediaRead($tool->name)) && ($binarySupported || $tool->name!=='core_getMedia')));
        if($mediaSupported && in_array('core_searchMedia',$allowed,true) &&
            in_array('core_listMedia',array_map(static fn($t)=>$t->name??null,$tools),true)) {
            $tools=array_values(array_filter($tools,static fn($t)=>$t->name!=='core_searchMedia'));
            $tools[]=(object)['name'=>'core_searchMedia',
                'description'=>'Search readable media IDs by a literal ASCII substring. Search is limited to the requested namespace and depth; pagination is over the current result, not a snapshot.',
                'inputSchema'=>(object)['type'=>'object','properties'=>(object)[
                    'namespace'=>(object)['type'=>'string','default'=>''],
                    'depth'=>(object)['type'=>'integer','minimum'=>1,'maximum'=>3,'default'=>1],
                    'query'=>(object)['type'=>'string','minLength'=>1,'maxLength'=>100],
                    'limit'=>(object)['type'=>'integer','minimum'=>1,'maximum'=>100,'default'=>50],
                    'offset'=>(object)['type'=>'integer','minimum'=>0,'maximum'=>10000,'default'=>0]],
                    'required'=>['query'],'additionalProperties'=>false]];
        }
        if($mutationSupported && in_array('plugin_mcpoauth_executeMediaIntent',
            array_map(static fn($t)=>$t->name??null,$response['result']->tools),true)) {
            $media=(object)['type'=>'string','description'=>'Explicitly allowed canonical media ID'];
            $rev=(object)['type'=>'integer','minimum'=>1,'description'=>'Current revision'];
            $sha=(object)['type'=>'string','pattern'=>'^[a-f0-9]{64}
            $write=in_array($tool->name,['core_savePage','core_appendPage'],true);
            $scheme=[['type'=>'oauth2','scopes'=>ToolPolicy::isMediaWrite($tool->name)?['wiki:read','wiki:media:write']:($write?['wiki:read','wiki:write']:['wiki:read'])]];
            $tool->securitySchemes=$scheme;
            $tool->_meta=(object)(array_replace((array)($tool->_meta??new stdClass()),['securitySchemes'=>$scheme]));
            if($tool->name==='core_listMedia') {
                unset($tool->inputSchema->properties->pattern,$tool->inputSchema->properties->hash);
                if(isset($tool->inputSchema->properties->depth)) {
                    $tool->inputSchema->properties->depth->minimum=1;
                    $tool->inputSchema->properties->depth->maximum=3;
                }
            }
            if($tool->name==='core_getMediaInfo') {
                unset($tool->inputSchema->properties->author);
            }
            if($tool->name==='core_getMedia') {
                $tool->description.=' Inline Base64 JSON with revision, size and SHA-256; maximum 64 KiB of original bytes. Requires disabled native debug logging. Does not provide a downloadable client file.';
            }
            if($tool->name==='core_getMediaHistory') {
                $tool->description.=' Returns revision, type and size change only; author, IP and summary are omitted.';
                if(isset($tool->inputSchema->properties->first)) $tool->inputSchema->properties->first->maximum=10000;
            }
            if($tool->name==='core_getMediaUsage') {
                $tool->description.=' Returns indexed references visible to the caller only; an empty list is not proof that deletion is safe.';
            }
            if($tool->name==='core_aclCheck') {
                unset($tool->inputSchema->properties->user,$tool->inputSchema->properties->groups);
            }
            if($write) {
                $tool->description.=' Requires the current revision and MD5 hash from core_getPageInfo; for a new page use revision 0 and empty hash. Writes require DokuWiki ACL and either an explicitly allowed page ID or administrator-enabled wiki-wide write mode.';
                $tool->inputSchema->properties->expected_revision=(object)['type'=>'integer','description'=>'Current revision, or 0 for creation'];
                $tool->inputSchema->properties->expected_hash=(object)['type'=>'string','description'=>'Current MD5 hash, or empty for creation'];
                $tool->inputSchema->required=array_values(array_unique(array_merge($tool->inputSchema->required??[],['expected_revision','expected_hash'])));
            }
            $tool->inputSchema->additionalProperties=false;
        }
        $response['result']->tools=$tools;
    }
    json($response);
} catch(Throwable $e) {
    error_log('mcpoauth: MCP request failed');
    json(['error'=>'server_error'],500);
}
,'description'=>'SHA-256 of exact bytes'];
            $data=(object)['type'=>'string','maxLength'=>87384,'description'=>'Canonical Base64; original bytes max 64 KiB'];
            $defs=[
                'core_uploadMedia'=>['Create a new attachment; never overwrite.',['media'=>$media,'base64'=>$data,'sha256'=>$sha]],
                'core_replaceMedia'=>['Replace current media after checking revision and SHA-256; preserve native history.',
                    ['media'=>$media,'base64'=>$data,'sha256'=>$sha,'expected_revision'=>$rev,'expected_sha256'=>$sha]],
                'core_deleteMedia'=>['Delete only an unused attachment after revision, SHA-256 and reference checks.',
                    ['media'=>$media,'expected_revision'=>$rev,'expected_sha256'=>$sha]],
                'core_restoreMedia'=>['Restore a historical media revision; use revision 0 and empty expected SHA-256 if the current file was deleted.',
                    ['media'=>$media,'source_revision'=>$rev,'source_sha256'=>$sha,
                        'expected_revision'=>(object)['type'=>'integer','minimum'=>0],
                        'expected_sha256'=>(object)['type'=>'string','pattern'=>'^(|[a-f0-9]{64})
            $write=in_array($tool->name,['core_savePage','core_appendPage'],true);
            $scheme=[['type'=>'oauth2','scopes'=>$write?['wiki:read','wiki:write']:['wiki:read']]];
            $tool->securitySchemes=$scheme;
            $tool->_meta=(object)(array_replace((array)($tool->_meta??new stdClass()),['securitySchemes'=>$scheme]));
            if($tool->name==='core_listMedia') {
                unset($tool->inputSchema->properties->pattern,$tool->inputSchema->properties->hash);
                if(isset($tool->inputSchema->properties->depth)) {
                    $tool->inputSchema->properties->depth->minimum=1;
                    $tool->inputSchema->properties->depth->maximum=3;
                }
            }
            if($tool->name==='core_getMediaInfo') {
                unset($tool->inputSchema->properties->author);
            }
            if($tool->name==='core_getMedia') {
                $tool->description.=' Inline Base64 JSON with revision, size and SHA-256; maximum 64 KiB of original bytes. Requires disabled native debug logging. Does not provide a downloadable client file.';
            }
            if($tool->name==='core_getMediaHistory') {
                $tool->description.=' Returns revision, type and size change only; author, IP and summary are omitted.';
                if(isset($tool->inputSchema->properties->first)) $tool->inputSchema->properties->first->maximum=10000;
            }
            if($tool->name==='core_getMediaUsage') {
                $tool->description.=' Returns indexed references visible to the caller only; an empty list is not proof that deletion is safe.';
            }
            if($tool->name==='core_aclCheck') {
                unset($tool->inputSchema->properties->user,$tool->inputSchema->properties->groups);
            }
            if($write) {
                $tool->description.=' Requires the current revision and MD5 hash from core_getPageInfo; for a new page use revision 0 and empty hash. Writes require DokuWiki ACL and either an explicitly allowed page ID or administrator-enabled wiki-wide write mode.';
                $tool->inputSchema->properties->expected_revision=(object)['type'=>'integer','description'=>'Current revision, or 0 for creation'];
                $tool->inputSchema->properties->expected_hash=(object)['type'=>'string','description'=>'Current MD5 hash, or empty for creation'];
                $tool->inputSchema->required=array_values(array_unique(array_merge($tool->inputSchema->required??[],['expected_revision','expected_hash'])));
            }
            $tool->inputSchema->additionalProperties=false;
        }
        $response['result']->tools=$tools;
    }
    json($response);
} catch(Throwable $e) {
    error_log('mcpoauth: MCP request failed');
    json(['error'=>'server_error'],500);
}
]]],
            ];
            foreach($defs as $name=>[$description,$properties]) {
                $tools[]=(object)['name'=>$name,'description'=>$description.' Requires the dedicated media write scope, exact allowlist, native ACL and request guard.',
                    'inputSchema'=>(object)['type'=>'object','properties'=>(object)$properties,
                        'required'=>array_keys($properties),'additionalProperties'=>false]];
            }
        }
        foreach($tools as $tool) {
            $write=in_array($tool->name,['core_savePage','core_appendPage'],true);
            $scheme=[['type'=>'oauth2','scopes'=>$write?['wiki:read','wiki:write']:['wiki:read']]];
            $tool->securitySchemes=$scheme;
            $tool->_meta=(object)(array_replace((array)($tool->_meta??new stdClass()),['securitySchemes'=>$scheme]));
            if($tool->name==='core_listMedia') {
                unset($tool->inputSchema->properties->pattern,$tool->inputSchema->properties->hash);
                if(isset($tool->inputSchema->properties->depth)) {
                    $tool->inputSchema->properties->depth->minimum=1;
                    $tool->inputSchema->properties->depth->maximum=3;
                }
            }
            if($tool->name==='core_getMediaInfo') {
                unset($tool->inputSchema->properties->author);
            }
            if($tool->name==='core_getMedia') {
                $tool->description.=' Inline Base64 JSON with revision, size and SHA-256; maximum 64 KiB of original bytes. Requires disabled native debug logging. Does not provide a downloadable client file.';
            }
            if($tool->name==='core_getMediaHistory') {
                $tool->description.=' Returns revision, type and size change only; author, IP and summary are omitted.';
                if(isset($tool->inputSchema->properties->first)) $tool->inputSchema->properties->first->maximum=10000;
            }
            if($tool->name==='core_getMediaUsage') {
                $tool->description.=' Returns indexed references visible to the caller only; an empty list is not proof that deletion is safe.';
            }
            if($tool->name==='core_aclCheck') {
                unset($tool->inputSchema->properties->user,$tool->inputSchema->properties->groups);
            }
            if($write) {
                $tool->description.=' Requires the current revision and MD5 hash from core_getPageInfo; for a new page use revision 0 and empty hash. Writes require DokuWiki ACL and either an explicitly allowed page ID or administrator-enabled wiki-wide write mode.';
                $tool->inputSchema->properties->expected_revision=(object)['type'=>'integer','description'=>'Current revision, or 0 for creation'];
                $tool->inputSchema->properties->expected_hash=(object)['type'=>'string','description'=>'Current MD5 hash, or empty for creation'];
                $tool->inputSchema->required=array_values(array_unique(array_merge($tool->inputSchema->required??[],['expected_revision','expected_hash'])));
            }
            $tool->inputSchema->additionalProperties=false;
        }
        $response['result']->tools=$tools;
    }
    json($response);
} catch(Throwable $e) {
    error_log('mcpoauth: MCP request failed');
    json(['error'=>'server_error'],500);
}
