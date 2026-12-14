<?php
declare(strict_types=1);
use DokuWikiMcpOAuth\{Store,ToolPolicy,Upstream,WikiToolException,MediaMutation,MediaMutationException,StreamMedia};
use GuzzleHttp\Psr7\ServerRequest;
use League\OAuth2\Server\ResourceServer;
use function DokuWikiMcpOAuth\{config,json,challenge,scopeChallenge,supportedScopes,checkRequestOrigin};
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
require_once __DIR__.'/src/MediaInventory.php';
require_once __DIR__.'/src/MediaAudit.php';
require_once __DIR__.'/src/FileShape.php';
require_once __DIR__.'/src/Upstream.php';

$monitorStarted=hrtime(true);
try {
    $c=config();
    checkRequestOrigin($c);
    $store=new Store($c);
    try {
        $request=(new ResourceServer($store,$c['state_dir'].'/public.pem'))->validateAuthenticatedRequest(ServerRequest::fromGlobals());
        if($request->getAttribute('oauth_client_id')!==$c['client_id']||
           $request->getAttribute('oauth_user_id')!==$c['user']) throw new RuntimeException('Token identity mismatch');
    } catch(Throwable) {
        \DokuWikiMcpOAuth\Monitoring::security($c,'security_token_denied',401);
        json(['error'=>'invalid_token'],401,challenge($c));
    }
    \DokuWikiMcpOAuth\Monitoring::begin($c,$monitorStarted);
    $scopes=$request->getAttribute('oauth_scopes',[]);
    $configuredScopes=supportedScopes($c);
    // Never infer media:read from a legacy wiki:read grant. Existing tokens
    // retain only the scopes actually signed and currently enabled.
    $scopes=array_values(array_intersect($configuredScopes,$scopes));
    if(!in_array('wiki:read',$scopes,true)) json(['error'=>'insufficient_scope'],403,challenge($c));
    header('Cache-Control: no-store');
    if($_SERVER['REQUEST_METHOD']!=='POST') json(['error'=>'method_not_allowed'],405,['Allow'=>'POST']);
    $body=file_get_contents('php://input',false,null,0,2*1024*1024+1);
    \DokuWikiMcpOAuth\Monitoring::input(is_string($body)?strlen($body):0);
    if(!is_string($body)||strlen($body)>2*1024*1024) json(['error'=>'request_too_large'],413);
    try {$rpc=json_decode($body,false,128,JSON_THROW_ON_ERROR);} catch(JsonException) {
        json(['jsonrpc'=>'2.0','id'=>null,'error'=>['code'=>-32700,'message'=>'Parse error']]);
    }
    \DokuWikiMcpOAuth\Monitoring::input(strlen($body),$rpc,ToolPolicy::allowedTools($configuredScopes));
    $id=($rpc instanceof stdClass)?($rpc->id??null):null;
    if(!is_string($id)&&!is_int($id)) $id=null;
    try {
        // Validate the request shape against configured policy first, so an
        // unknown tool or malformed call cannot trigger a consent prompt.
        $call=($rpc instanceof stdClass)&&($rpc->method??null)==='tools/call';
        ToolPolicy::assertAllowed($rpc,$call?$configuredScopes:$scopes);
        if($call) {
            $required=ToolPolicy::requiredScopes($rpc->params->name);
            if(array_diff($required,$scopes)) {
                if($id===null) throw new DomainException('Missing request ID');
                $hint=scopeChallenge($c,array_merge($scopes,$required));
                json(['jsonrpc'=>'2.0','id'=>$id,'result'=>[
                    'content'=>[['type'=>'text','text'=>'Additional OAuth authorization required. No operation was performed.']],
                    'isError'=>true,'_meta'=>['mcp/www_authenticate'=>[$hint]]]]);
            }
            // Independent execution gate: only signed, currently enabled scopes.
            ToolPolicy::assertAllowed($rpc,$scopes);
        }
    } catch(DomainException) {
        json(['jsonrpc'=>'2.0','id'=>$id,'error'=>['code'=>-32602,'message'=>'Request denied']]);
    }
    $method=$rpc->method;
    if(in_array($method,['notifications/initialized','notifications/cancelled'],true)) {
        \DokuWikiMcpOAuth\Monitoring::finish([],202,0);
        http_response_code(202);exit;
    }
    if($id===null) json(['error'=>'id_required'],400);
    if($method==='ping') json(['jsonrpc'=>'2.0','id'=>$id,'result'=>(object)[]]);
    $upstream=new Upstream($c);
    $upstream->assertIdentity();
    // Do not expose media tools on an upstream version whose media ACL was not inspected.
    $mediaSupported=false;
    if(in_array($method,['tools/list','resources/list','resources/read'],true) || ($method==='tools/call' && (ToolPolicy::isMediaRead($rpc->params->name)||ToolPolicy::isMediaWrite($rpc->params->name)||ToolPolicy::isMediaLink($rpc->params->name)||$rpc->params->name==='core_getAccessStatus'))) {
        try {$mediaSupported=ToolPolicy::supportsMediaRead($upstream->call('core_getWikiVersion'));}
        catch(WikiToolException $e) {if($e->getMessage()==='media_guard_busy') throw $e;error_log('mcpoauth: media version check unavailable');}
        catch(Throwable) {error_log('mcpoauth: media version check unavailable');}
    }
    // Native MCP debug logging contains full request and response bodies.
    // The configured upstream is this wiki's fixed native MCP endpoint.
    $binarySupported=$mediaSupported&&! \dokuwiki\Logger::getInstance(\dokuwiki\Logger::LOG_DEBUG)->isLogging();
    $mutationConfigured=$binarySupported&&MediaMutation::enabled($c);
    $mutationSupported=$mutationConfigured&&in_array('wiki:media:write',$scopes,true);
    if(in_array($method,['resources/list','resources/read'],true)) {
        if(!$binarySupported) {
            if($method==='resources/list') json(['jsonrpc'=>'2.0','id'=>$id,'result'=>['resources'=>[]]]);
            json(['jsonrpc'=>'2.0','id'=>$id,'error'=>['code'=>-32602,'message'=>'Resource unavailable']]);
        }
        $resource=['uri'=>ToolPolicy::PICKER_URI,'name'=>'DokuWiki attachment picker','mimeType'=>'text/html;profile=mcp-app'];
        if($method==='resources/list') json(['jsonrpc'=>'2.0','id'=>$id,'result'=>['resources'=>[$resource]]]);
        $html=file_get_contents(__DIR__.'/src/media-picker.html');
        if(!is_string($html)) throw new RuntimeException('Picker resource unavailable');
        $resource['text']=$html;
        $resource['_meta']=['ui'=>['prefersBorder'=>true,'csp'=>['connectDomains'=>[],'resourceDomains'=>[]]],
            'openai/widgetCSP'=>['connect_domains'=>[],'resource_domains'=>[]]];
        json(['jsonrpc'=>'2.0','id'=>$id,'result'=>['contents'=>[$resource]]]);
    }
    $forward=['jsonrpc'=>'2.0','id'=>$id,'method'=>$method];
    if($method==='tools/call') {
        $name=$rpc->params->name;
        $args=(array)($rpc->params->arguments??new stdClass());
        if($name==='core_getAccessStatus') {
            $native=[];
            try {
                $list=$upstream->rpc(['jsonrpc'=>'2.0','id'=>$id,'method'=>'tools/list']);
                $native=array_map(static fn($t)=>$t->name??null,$list['result']->tools??[]);
            } catch(Throwable) {error_log('mcpoauth: native media discovery unavailable');}
            $intentAvailable=in_array('plugin_mcpoauth_executeMediaIntent',$native,true);
            $digestAvailable=in_array('plugin_mcpoauth_mediaDigest',$native,true);
            $exportAvailable=in_array('plugin_mcpoauth_mediaExport',$native,true)&&\DokuWikiMcpOAuth\MediaGuard::available();
            $value=['version'=>trim(file_get_contents(__DIR__.'/VERSION')),
                'granted_scopes'=>$scopes,'configured_scopes'=>$configuredScopes,
                'page_delete_configured'=>in_array('wiki:delete',$configuredScopes,true),
                'page_delete_acl_all'=>($c['delete_pages']??[])===['*'],
                'page_delete_authorized'=>in_array('wiki:delete',$scopes,true)&&in_array('wiki:write',$scopes,true),
                'media_version_supported'=>$mediaSupported,'binary_enabled'=>$binarySupported,
                'guard_ready'=>\DokuWikiMcpOAuth\MediaGuard::available(),
                'media_destinations_configured'=>MediaMutation::destinationsConfigured($c),
                 'media_write_acl_all'=>($c['media_write_acl_all']??false),
                 'media_format_catalog'=>\DokuWikiMcpOAuth\MediaFormats::extensions(),
                 'media_formats_native_ready'=>\DokuWikiMcpOAuth\MediaFormats::nativeReady(),
                'file_source_configured'=>\DokuWikiMcpOAuth\FileImport::enabled($c),
                'native_media_intent_available'=>$intentAvailable,'native_media_digest_available'=>$digestAvailable,
                'native_deleted_media_history_available'=>$mediaSupported&&\DokuWikiMcpOAuth\MediaGuard::available()&&in_array('plugin_mcpoauth_deletedMediaHistory',$native,true),
                'media_write_configured'=>$mutationConfigured&&$intentAvailable,
                'media_write_authorized'=>$mutationSupported&&$intentAvailable,
                'file_upload_authorized'=>$mutationSupported&&$intentAvailable&&\DokuWikiMcpOAuth\FileImport::enabled($c),
                'binary_upload_max_bytes'=>MediaMutation::transferLimit('fixture:file.pdf'),
                'stream_upload_max_bytes'=>StreamMedia::limit($c,'fixture:file.stl'),
                'stream_upload_formats'=>array_values(array_filter(\DokuWikiMcpOAuth\MediaFormats::extensions(),[\DokuWikiMcpOAuth\MediaFormats::class,'streamable'])),
                'stream_timeout_seconds'=>StreamMedia::timeout($c),
                'media_guard_shared_wait_ms'=>\DokuWikiMcpOAuth\MediaGuard::SHARED_WAIT_MS,
                'media_guard_exclusive_wait_ms'=>\DokuWikiMcpOAuth\MediaGuard::EXCLUSIVE_WAIT_MS,
                'picker_export_max_bytes'=>$exportAvailable?Upstream::exportLimit():Upstream::MEDIA_EXPORT_LIMIT,
                'picker_guarded_export_available'=>$exportAvailable];
            json(['jsonrpc'=>'2.0','id'=>$id,'result'=>['content'=>[['type'=>'text','text'=>json_encode($value,JSON_THROW_ON_ERROR)]],'isError'=>false]]);
        }
        if($name==='core_inspectMediaFile') {
            if(!$binarySupported) json(['jsonrpc'=>'2.0','id'=>$id,'result'=>['content'=>[['type'=>'text','text'=>'Attachment diagnostics unavailable.']],'isError'=>true]]);
            $value=\DokuWikiMcpOAuth\FileShape::inspect($args['file']);
            json(['jsonrpc'=>'2.0','id'=>$id,'result'=>['content'=>[['type'=>'text','text'=>json_encode($value,JSON_THROW_ON_ERROR)]],'isError'=>false]]);
        }
        if($name==='core_openMediaPicker') {
            if(!$binarySupported) json(['jsonrpc'=>'2.0','id'=>$id,'result'=>['content'=>[['type'=>'text','text'=>'Attachment picker unavailable.']],'isError'=>true]]);
            $ready=$mutationSupported&&\DokuWikiMcpOAuth\FileImport::enabled($c);
            $result=['content'=>[['type'=>'text','text'=>'Select a non-sensitive file using the attachment picker. No transfer to the wiki occurs until you explicitly request it.']],
                'structuredContent'=>['writeConfigured'=>$ready,'legacyMaxBytes'=>MediaMutation::transferLimit('fixture:file.pdf'),'streamMaxBytes'=>StreamMedia::limit($c,'fixture:file.stl'),
                    'exportMaxBytes'=>\DokuWikiMcpOAuth\MediaGuard::available()?Upstream::exportLimit():Upstream::MEDIA_EXPORT_LIMIT],'isError'=>false];
            json(['jsonrpc'=>'2.0','id'=>$id,'result'=>$result]);
        }
        if(in_array($name,['core_probeMediaFile','core_pickerProbeMediaFile'],true)) {
            // Diagnostics do not contact any network destination or reveal a signed URL.
            try {
                if(!$binarySupported) throw new MediaMutationException('media_probe_unavailable');
                if(is_string($args['file'])) {
                    // A client that did not resolve fileParams supplies an ID alone.
                    // Never guess a URL or turn this diagnostic into a network request.
                    $value=['received'=>'file_id_only','configured'=>false,'fetched'=>false,'next'=>'open_media_picker'];
                    json(['jsonrpc'=>'2.0','id'=>$id,'result'=>['content'=>[['type'=>'text','text'=>json_encode($value,JSON_THROW_ON_ERROR)]],'isError'=>false]]);
                }
                $host=\DokuWikiMcpOAuth\FileImport::originHost($args['file']->download_url);
                $value=['host'=>$host,'configured'=>\DokuWikiMcpOAuth\FileImport::hostAllowed($host,$c),'fetched'=>false];
                $result=['content'=>[['type'=>'text','text'=>json_encode($value,JSON_THROW_ON_ERROR)]],'isError'=>false];
            } catch(Throwable) {
                $result=['content'=>[['type'=>'text','text'=>'Attachment origin unavailable or invalid.']],'isError'=>true];
            }
            json(['jsonrpc'=>'2.0','id'=>$id,'result'=>$result]);
        }
        if(ToolPolicy::isMediaRead($name)||ToolPolicy::isMediaWrite($name)) {
            $mediaId=in_array($name,['core_listMedia','core_searchMedia','core_getMediaInventory'],true)?($args['namespace']??''):($args['media']??'');
            if(!$mediaSupported || ($mediaId!=='' && cleanID($mediaId)!==$mediaId)) {
                json(['jsonrpc'=>'2.0','id'=>$id,'result'=>['content'=>[['type'=>'text','text'=>'Media operation unavailable or invalid ID.']],'isError'=>true]]);
            }
        }
        if(ToolPolicy::isBatchUpload($name)) {
            // Validate every target and origin before any network fetch or mutation.
            // Each single upload still performs its own native guard and ACL checks.
            $items=[];$failed=false;
            try {
                if(!$mutationSupported||!\DokuWikiMcpOAuth\FileImport::enabled($c)) throw new MediaMutationException('media_write_denied');
                foreach($args['media_ids'] as $i=>$media) {
                    if(!MediaMutation::destinationAllowed($c,$media))
                        throw new MediaMutationException('media_write_denied');
                    \DokuWikiMcpOAuth\FileImport::host($args['files'][$i]->download_url,$c['media_file_hosts']??[],($c['media_file_public_https']??false)===true);
                }
                if(($args['strict_preflight']??false)===true) foreach($args['media_ids'] as $media) {
                    $check=MediaMutation::request($c,$upstream,'core_preflightMediaUpload',['media'=>$media]);
                    if(($check['ready']??false)!==true||($check['id']??null)!==$media)
                        throw new MediaMutationException('media_preflight_denied');
                }
            } catch(Throwable) {
                json(['jsonrpc'=>'2.0','id'=>$id,'result'=>['content'=>[['type'=>'text','text'=>'Batch preflight denied; no upload attempted.']],'isError'=>true]]);
            }
            foreach($args['media_ids'] as $i=>$media) {
                if($failed) {$items[]=['id'=>$media,'status'=>'not_attempted'];continue;}
                try {
                    $value=MediaMutation::request($c,$upstream,'core_uploadMediaFile',['media'=>$media,'file'=>$args['files'][$i]]);
                    if(($value['ok']??false)!==true||($value['id']??null)!==$media||!is_int($value['revision']??null)||$value['revision']<=0||!is_int($value['size']??null)||$value['size']<1||$value['size']>MediaMutation::snapshotLimit($c,$media)||!is_string($value['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$value['sha256'])) throw new MediaMutationException('media_operation_unconfirmed');
                    $items[]=['id'=>$media,'status'=>'confirmed','revision'=>$value['revision'],'size'=>$value['size'],'sha256'=>$value['sha256']];
                } catch(Throwable) {
                    $failed=true;
                    $items[]=['id'=>$media,'status'=>'unconfirmed'];
                }
            }
            $value=['complete'=>!$failed,'items'=>$items,'note'=>'Non-atomic batch. Re-read unconfirmed targets before retrying. Confirmed uploads are retained.'];
            json(['jsonrpc'=>'2.0','id'=>$id,'result'=>['content'=>[['type'=>'text','text'=>json_encode($value,JSON_THROW_ON_ERROR)]],'isError'=>$failed]]);
        }
        if(ToolPolicy::isMediaLink($name)) {
            try {
                if(!$mediaSupported) throw new WikiToolException('media_unavailable');
                // Check native media ACL/existence; this does not change file ACL.
                // Page and media operations are separate, not a transaction.
                $links=[];
                foreach($args['media_ids'] as $media) {
                    if(cleanID($media)!==$media) throw new WikiToolException('invalid_media_id');
                    $info=$upstream->call('core_getMediaInfo',['media'=>$media]);
                    if(!is_array($info)||($info['id']??null)!==$media||!is_int($info['revision']??null)||$info['revision']<=0)
                        throw new WikiToolException('media_missing_or_changed');
                    $label=substr($media,strrpos($media,':')+1);
                    $links[]='  * {{:'.$media.'?linkonly|'.$label.'}}';
                }
                $upstream->write('core_appendPage',['page'=>$args['page'],'text'=>"\n\n".implode("\n",$links)."\n",'summary'=>'attachment links','expected_revision'=>$args['expected_revision'],'expected_hash'=>$args['expected_hash']]);
                $result=['content'=>[['type'=>'text','text'=>'Attachment links appended. Re-read the page and media before retrying; media ACL unchanged.']],'isError'=>false];
            } catch(Throwable) {
                $result=['content'=>[['type'=>'text','text'=>'Attachment links not confirmed; re-read page and media before retrying.']],'isError'=>true];
            }
            json(['jsonrpc'=>'2.0','id'=>$id,'result'=>$result]);
        }
        if(ToolPolicy::isMediaWrite($name)) {
            try {
                if(!$mutationSupported) throw new MediaMutationException('media_write_denied');
                $value=MediaMutation::request($c,$upstream,$name,$args);
                $result=['content'=>[['type'=>'text','text'=>json_encode($value,JSON_THROW_ON_ERROR)]],'isError'=>($value['complete']??true)!==true];
            } catch(MediaMutationException|WikiToolException $e) {
                $result=['content'=>[['type'=>'text','text'=>$e->getMessage().' — re-read before retrying; do not assume the previous operation failed.']],'isError'=>true];
            } catch(Throwable) {
                $result=['content'=>[['type'=>'text','text'=>'media_operation_unconfirmed — re-read before retrying.']],'isError'=>true];
            }
            json(['jsonrpc'=>'2.0','id'=>$id,'result'=>$result]);
        }
        if(in_array($name,['core_getMediaDigest','core_getMediaDownloadLink'],true)) {
            try {
                if($name==='core_getMediaDigest') {
                    if(!\DokuWikiMcpOAuth\MediaGuard::available()) throw new WikiToolException('media_guard_unavailable');
                    $value=$upstream->call('plugin_mcpoauth_mediaDigest',['media'=>$args['media'],'rev'=>$args['rev']??0],StreamMedia::limit($c,$args['media'])>0?StreamMedia::timeout($c):25);
                    if(is_array($value)&&($value['ok']??null)===false&&($value['error']??null)==='media_guard_busy') throw new WikiToolException('media_guard_busy');
                    if(!is_array($value)||($value['ok']??false)!==true||($value['id']??null)!==$args['media']||
                        !is_int($value['size']??null)||!is_int($value['revision']??null)||!is_string($value['sha256']??null)||
                        !preg_match('/^[a-f0-9]{64}$/D',$value['sha256'])) throw new WikiToolException('media_digest_unavailable');
                } else {
                    $info=$upstream->call('core_getMediaInfo',['media'=>$args['media'],'rev'=>$args['rev']??0]);
                    if(!is_array($info)||($info['id']??null)!==$args['media']||!is_int($info['revision']??null)||
                        $info['revision']<=0||!is_int($info['size']??null)) throw new WikiToolException('media_missing_or_changed');
                    $base=substr($c['issuer'],0,-strlen('/lib/plugins/mcpoauth'));
                    $value=['id'=>$args['media'],'revision'=>$info['revision'],'size'=>$info['size'],
                        'url'=>$base.'/lib/exe/fetch.php?'.http_build_query(['media'=>$args['media'],'rev'=>$info['revision']], '', '&', PHP_QUERY_RFC3986),
                        'requires_wiki_login'=>true];
                }
                $result=['content'=>[['type'=>'text','text'=>json_encode($value,JSON_THROW_ON_ERROR)]],'isError'=>false];
            } catch(Throwable $e) {
                if($e instanceof WikiToolException&&$e->getMessage()==='media_guard_busy') throw $e;
                $result=['content'=>[['type'=>'text','text'=>'Media digest or download link unavailable.']],'isError'=>true];
            }
            json(['jsonrpc'=>'2.0','id'=>$id,'result'=>$result]);
        }
        if($name==='core_auditMedia') {
            $value=\DokuWikiMcpOAuth\MediaAudit::run($args['media_ids'],$args['mode'],
                static function(string $media,string $mode,int $cap) use($upstream) {
                    if(cleanID($media)!==$media) throw new WikiToolException('invalid_media_id');
                    if($mode==='duplicates') {
                        if(!\DokuWikiMcpOAuth\MediaGuard::available()||!MediaMutation::allowedId($media))
                            throw new WikiToolException('media_digest_unavailable');
                        return $upstream->call('plugin_mcpoauth_mediaDigest',['media'=>$media,'rev'=>0,'maxBytes'=>$cap]);
                    }
                    // Require successful current native media ACL/existence check even
                    // if the index itself returns an empty list.
                    $info=$upstream->call('core_getMediaInfo',['media'=>$media]);
                    if(!is_array($info)||($info['id']??null)!==$media||!is_int($info['revision']??null)||
                        $info['revision']<=0||!is_int($info['permission']??null)||$info['permission']<1)
                        throw new WikiToolException('media_missing_or_changed');
                    return $upstream->call('core_getMediaUsage',['media'=>$media]);
                });
            json(['jsonrpc'=>'2.0','id'=>$id,'result'=>['content'=>[['type'=>'text','text'=>json_encode($value,JSON_THROW_ON_ERROR)]],'isError'=>false]]);
        }
        if($name==='core_getMediaInventory') {
            try {
                $namespace=$args['namespace']??'';
                $depth=$args['depth']??1;
                $items=$upstream->call('core_listMedia',['namespace'=>$namespace,'depth'=>$depth]);
                $value=\DokuWikiMcpOAuth\MediaInventory::summarize($items,$namespace,$depth);
                $result=['content'=>[['type'=>'text','text'=>json_encode($value,JSON_THROW_ON_ERROR)]],'isError'=>false];
            } catch(WikiToolException $e) {
                if($e->getMessage()==='media_guard_busy') throw $e;
                $result=['content'=>[['type'=>'text','text'=>'Media inventory unavailable.']],'isError'=>true];
            } catch(\DomainException) {
                $result=['content'=>[['type'=>'text','text'=>'Media inventory exceeds limits or contains invalid metadata. Narrow the namespace or depth.']],'isError'=>true];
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
                if($e->getMessage()==='media_guard_busy') throw $e;
                $result=['content'=>[['type'=>'text','text'=>'Media search unavailable.']],'isError'=>true];
            }
            json(['jsonrpc'=>'2.0','id'=>$id,'result'=>$result]);
        }
        if($name==='core_pickerExportMedia') {
            try {
                if(!$binarySupported||!MediaMutation::allowedId($args['media'])) throw new WikiToolException('media_export_denied');
                $value=\DokuWikiMcpOAuth\MediaGuard::available()?$upstream->readExport($args):$upstream->readMedia($args,Upstream::MEDIA_EXPORT_LIMIT);
                // Only the user-controlled component receives the bytes.
                // Never place file content in model-visible text/structuredContent.
                $result=['content'=>[['type'=>'text','text'=>'Attachment ready for explicit export in the component.']],'_meta'=>['attachment'=>$value],'isError'=>false];
            } catch(Throwable $e) {
                if($e instanceof WikiToolException&&$e->getMessage()==='media_guard_busy') throw $e;
                $result=['content'=>[['type'=>'text','text'=>'Attachment export unavailable (ACL, format, size or revision).']],'isError'=>true];
            }
            json(['jsonrpc'=>'2.0','id'=>$id,'result'=>$result]);
        }
        if($name==='core_getMedia') {
            try {
                if(!$binarySupported) throw new WikiToolException('media_debug_logging_enabled');
                $media=$upstream->readMedia($args);
                $result=['content'=>[['type'=>'text','text'=>json_encode($media,JSON_THROW_ON_ERROR)]],'isError'=>false];
            } catch(WikiToolException $e) {
                if($e->getMessage()==='media_guard_busy') throw $e;
                $result=['content'=>[['type'=>'text','text'=>$e->getMessage()]],'isError'=>true];
            }
            json(['jsonrpc'=>'2.0','id'=>$id,'result'=>$result]);
        }
        if($name==='core_getMediaHistory') {
            try {
                try {
                    // Preserve native pagination and compatibility for live IDs.
                    $history=$upstream->call($name,$args);
                } catch(WikiToolException $e) {
                    if($e->getMessage()!=='wiki_error'||!$mediaSupported||
                        !\DokuWikiMcpOAuth\MediaGuard::available()) throw $e;
                    // Do not bypass native ACL failures: this private method
                    // independently rechecks identity, media ACL and absence.
                    $archived=$upstream->call('plugin_mcpoauth_deletedMediaHistory',
                        ['media'=>$args['media'],'first'=>$args['first']??0]);
                    if(is_array($archived)&&($archived['ok']??null)===false&&($archived['error']??null)==='media_guard_busy')
                        throw new WikiToolException('media_guard_busy');
                    if(!is_array($archived)||($archived['ok']??false)!==true||
                        ($archived['id']??null)!==$args['media'])
                        throw new WikiToolException('invalid_media_history');
                    $history=$archived['items']??null;
                }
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
                if($e->getMessage()==='media_guard_busy') throw $e;
                $result=['content'=>[['type'=>'text','text'=>'Media history unavailable.']],'isError'=>true];
            }
            json(['jsonrpc'=>'2.0','id'=>$id,'result'=>$result]);
        }
        if(in_array($name,['core_savePage','core_appendPage','core_deletePage'],true)) {
            try {
                $upstream->write($name,$args);
                $result=['content'=>[['type'=>'text','text'=>($name==='core_deletePage'?'Page deletion confirmed. Historical revision retained.':'Page write confirmed. Re-read the page and its revision.')]],'isError'=>false];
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
    if($method==='initialize' && isset($response['result'])) {
        $response['result']->capabilities=(object)array_replace((array)($response['result']->capabilities??new stdClass()),['resources'=>(object)[]]);
    }
    if($method==='tools/list' && isset($response['result']->tools)) {
        // Descriptors describe administrator-enabled capabilities, not the
        // current token's authorization. Calls still enforce the real token.
        $allowed=ToolPolicy::allowedTools($configuredScopes);
        $tools=array_values(array_filter($response['result']->tools,fn($tool)=>in_array($tool->name??null,$allowed,true) && !ToolPolicy::isMediaWrite($tool->name) && !ToolPolicy::isMediaLink($tool->name) && $tool->name!=='core_pickerExportMedia' && ($mediaSupported || !ToolPolicy::isMediaRead($tool->name)) && ($binarySupported || !in_array($tool->name,['core_getMedia','core_probeMediaFile','core_inspectMediaFile'],true))));
        $tools[]=(object)['name'=>'core_getAccessStatus',
            'description'=>'Read current OAuth scopes and media readiness flags; no credentials, file IDs, paths, or URLs. Does not change anything.',
            'inputSchema'=>(object)['type'=>'object','properties'=>(object)[],'additionalProperties'=>false],
            'annotations'=>(object)['readOnlyHint'=>true,'destructiveHint'=>false,'openWorldHint'=>false,'idempotentHint'=>true]];
        if(in_array('core_deletePage',$allowed,true)) {
            $tools=array_values(array_filter($tools,static fn($t)=>$t->name!=='core_deletePage'));
            $tools[]=(object)['name'=>'core_deletePage',
                'description'=>'Explicit destructive operation: delete one existing canonical page within the separate administrator-configured deletion policy (exact IDs or wiki-wide ACL mode) only after user authorization, current revision and MD5, native ACL and visible indexed backlink checks. History remains; not a secure purge. Review other references independently.',
                'inputSchema'=>(object)['type'=>'object','properties'=>(object)[
                    'page'=>(object)['type'=>'string','maxLength'=>255],
                    'expected_revision'=>(object)['type'=>'integer','minimum'=>1],
                    'expected_hash'=>(object)['type'=>'string','pattern'=>'^[a-f0-9]{32}$'],
                    'confirm'=>(object)['type'=>'boolean','enum'=>[true]]],
                    'required'=>['page','expected_revision','expected_hash','confirm'],'additionalProperties'=>false],
                'annotations'=>(object)['readOnlyHint'=>false,'destructiveHint'=>true,'openWorldHint'=>false,'idempotentHint'=>false]];
        }
        if($mediaSupported && in_array('core_auditMedia',$allowed,true) &&
            in_array('core_getMediaUsage',array_map(static fn($t)=>$t->name??null,$tools),true) &&
            \DokuWikiMcpOAuth\MediaGuard::available() && in_array('plugin_mcpoauth_mediaDigest',
                array_map(static fn($t)=>$t->name??null,$response['result']->tools),true)) {
            $tools=array_values(array_filter($tools,static fn($t)=>$t->name!=='core_auditMedia'));
            $tools[]=(object)['name'=>'core_auditMedia',
                'description'=>'Read-only audit of 1–3 explicitly selected media IDs. Duplicates: SHA-256 of checked revisions (max 32 MiB/file, 64 MiB total). References: counts of visible indexed references, not proof of orphan status. Partial results possible. Never deletes or scans a namespace.',
                'inputSchema'=>(object)['type'=>'object','properties'=>(object)[
                    'media_ids'=>(object)['type'=>'array','items'=>(object)['type'=>'string','maxLength'=>255],'minItems'=>1,'maxItems'=>3],
                    'mode'=>(object)['type'=>'string','enum'=>['duplicates','references']]],
                    'required'=>['media_ids','mode'],'additionalProperties'=>false]];
        }
        if($mediaSupported && in_array('core_getMediaInventory',$allowed,true) &&
            in_array('core_listMedia',array_map(static fn($t)=>$t->name??null,$tools),true)) {
            $tools=array_values(array_filter($tools,static fn($t)=>$t->name!=='core_getMediaInventory'));
            $tools[]=(object)['name'=>'core_getMediaInventory',
                'description'=>'Read-only inventory of current ACL-visible media returned by native listing within namespace and depth. Counts and bytes by exact namespace and final extension. No history, filesystem scan, hashes or deletion decisions. Max 10000 items and 200 groups per dimension; narrow on error.',
                'inputSchema'=>(object)['type'=>'object','properties'=>(object)[
                    'namespace'=>(object)['type'=>'string','default'=>'','maxLength'=>255],
                    'depth'=>(object)['type'=>'integer','minimum'=>1,'maximum'=>3,'default'=>1]],
                    'additionalProperties'=>false]];
        }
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
        if($mutationConfigured && in_array('plugin_mcpoauth_executeMediaIntent',
            array_map(static fn($t)=>$t->name??null,$response['result']->tools),true)) {
            $media=(object)['type'=>'string','description'=>'Canonical media ID permitted by configured policy and ACL'];
            $rev=(object)['type'=>'integer','minimum'=>1,'description'=>'Current revision'];
            $sha=(object)['type'=>'string','pattern'=>'^[a-f0-9]{64}$','description'=>'SHA-256 of exact bytes'];
            $data=(object)['type'=>'string','maxLength'=>87384,'description'=>'Canonical Base64; original bytes max 64 KiB'];
            $defs=[
                'core_preflightMediaUpload'=>['Advisory native destination check: configured policy, ACL, current target absence and MIME mapping. Does not fetch or write a file; checks repeat on upload.',['media'=>$media]],
                'core_copyMedia'=>['Copy a current, readable source revision to a new same-extension attachment; never overwrite. Up to 32 MiB subject to configured format limits; 3MF not supported by this transfer tool. Destination ACL may differ from source.',['media'=>$media,'source_media'=>$media,'source_revision'=>$rev,'source_sha256'=>$sha]],
                'core_preflightMediaMove'=>['Advisory reference and ACL check before a move, with a specific source revision/SHA-256 and absent same-extension destination. No media or page changes, no reservation, not content validation. Full checks repeat on actual move. Failure details only in server log.',['media'=>$media,'source_media'=>$media,'source_revision'=>$rev,'source_sha256'=>$sha]],
                'core_moveMedia'=>['Explicit non-atomic move or rename of an unreferenced attachment. Confirm destination first, then guarded source deletion retaining native history. Both IDs require destination policy; source delete ACL, same extension, max 32 MiB, no 3MF. Does not rewrite links or move history. Re-read both IDs if incomplete.',['media'=>$media,'source_media'=>$media,'source_revision'=>$rev,'source_sha256'=>$sha,'confirm'=>(object)['type'=>'boolean','enum'=>[true]]]],
                'core_uploadMedia'=>['Create a new attachment; never overwrite.',['media'=>$media,'base64'=>$data,'sha256'=>$sha]],
                'core_replaceMedia'=>['Replace current media after checking revision and SHA-256; preserve native history.',
                    ['media'=>$media,'base64'=>$data,'sha256'=>$sha,'expected_revision'=>$rev,'expected_sha256'=>$sha]],
                'core_deleteMedia'=>['Delete only an unused attachment after revision, SHA-256 and reference checks.',
                    ['media'=>$media,'expected_revision'=>$rev,'expected_sha256'=>$sha]],
                'core_restoreMedia'=>['Restore a historical media revision; use revision 0 and empty expected SHA-256 if the current file was deleted.',
                    ['media'=>$media,'source_revision'=>$rev,'source_sha256'=>$sha,
                        'expected_revision'=>(object)['type'=>'integer','minimum'=>0],
                        'expected_sha256'=>(object)['type'=>'string','pattern'=>'^(|[a-f0-9]{64})$']]],
            ];
            foreach($defs as $name=>[$description,$properties]) {
                if(!in_array($name,$allowed,true)) continue;
                $tools[]=(object)['name'=>$name,'description'=>$description.' Requires the dedicated media write scope, configured destination policy, native ACL and request guard.',
                    'inputSchema'=>(object)['type'=>'object','properties'=>(object)$properties,
                        'required'=>array_keys($properties),'additionalProperties'=>false]];
            }
        }
        if($mutationConfigured && \DokuWikiMcpOAuth\FileImport::enabled($c) && in_array('plugin_mcpoauth_executeMediaIntent',
            array_map(static fn($t)=>$t->name??null,$response['result']->tools),true)) {
            $file=(object)['type'=>'object','properties'=>(object)[
                'download_url'=>(object)['type'=>'string'],'file_id'=>(object)['type'=>'string'],
                'mime_type'=>(object)['type'=>'string'],'file_name'=>(object)['type'=>'string']],
                'required'=>['download_url','file_id'],'additionalProperties'=>false];
            foreach(['core_uploadMediaFile','core_replaceMediaFile','core_pickerUploadMediaFile','core_pickerReplaceMediaFile'] as $name) {
                $properties=['media'=>(object)['type'=>'string'],'file'=>$file];
                if(in_array($name,['core_replaceMediaFile','core_pickerReplaceMediaFile'],true)) {
                    $properties['expected_revision']=(object)['type'=>'integer','minimum'=>1];
                    $properties['expected_sha256']=(object)['type'=>'string','pattern'=>'^[a-f0-9]{64}$'];
                }
                $tools[]=(object)['name'=>$name,'description'=>'Transfer an authorized ChatGPT file to a wiki attachment permitted by policy and ACL (legacy 8/12 MiB, opt-in disk streaming up to the configured per-format limit; check core_getAccessStatus). '.(in_array($name,['core_uploadMediaFile','core_pickerUploadMediaFile'],true)?'Never overwrites.':'Requires current revision and SHA-256; replaces existing file.'),
                    'inputSchema'=>(object)['type'=>'object','properties'=>(object)$properties,
                        'required'=>array_keys($properties),'additionalProperties'=>false],
                    '_meta'=>str_starts_with($name,'core_picker')?(object)['ui'=>(object)['visibility'=>['app']],'openai/widgetAccessible'=>true,'openai/visibility'=>'private']:(object)['openai/fileParams'=>['file']]];
            }
        }
        if($mutationConfigured && \DokuWikiMcpOAuth\FileImport::enabled($c) && in_array('core_uploadMediaFiles',$allowed,true) && in_array('plugin_mcpoauth_executeMediaIntent',
            array_map(static fn($t)=>$t->name??null,$response['result']->tools),true)) {
            $tools[]=(object)['name'=>'core_uploadMediaFiles',
                'description'=>'Upload 1–3 authorized ChatGPT attachments in matching order. Optional strict_preflight checks all destinations with native ACL, absence and MIME mapping before any download. Checks are advisory, repeated at upload. Legacy 8/12 MiB each or configured per-format stream limit; never overwrite. Non-atomic: stop on first unconfirmed item; retain confirmed files. Re-read before retrying.',
                'inputSchema'=>(object)['type'=>'object','properties'=>(object)[
                    'media_ids'=>(object)['type'=>'array','items'=>(object)['type'=>'string'],'minItems'=>1,'maxItems'=>3],
                    'files'=>(object)['type'=>'array','items'=>$file,'minItems'=>1,'maxItems'=>3],
                    'strict_preflight'=>(object)['type'=>'boolean','default'=>false]],
                    'required'=>['media_ids','files'],'additionalProperties'=>false],
                '_meta'=>(object)['openai/fileParams'=>['files']]];
        }
        if($mediaSupported && in_array('core_appendMediaLinks',$allowed,true)) {
            $tools[]=(object)['name'=>'core_appendMediaLinks',
                'description'=>'Append 1–10 links to existing readable media to an existing writable page using its current revision and MD5. Does not upload files or grant media access. Page readers may see media names; choose destinations deliberately. Re-read before retrying.',
                'inputSchema'=>(object)['type'=>'object','properties'=>(object)[
                    'page'=>(object)['type'=>'string'],
                    'media_ids'=>(object)['type'=>'array','items'=>(object)['type'=>'string'],'minItems'=>1,'maxItems'=>10],
                    'expected_revision'=>(object)['type'=>'integer','minimum'=>1],
                    'expected_hash'=>(object)['type'=>'string','pattern'=>'^[a-f0-9]{32}$']],
                    'required'=>['page','media_ids','expected_revision','expected_hash'],'additionalProperties'=>false],
                'annotations'=>(object)['readOnlyHint'=>false,'destructiveHint'=>false,'openWorldHint'=>false,'idempotentHint'=>false]];
        }
        if($binarySupported&&in_array('core_pickerExportMedia',$allowed,true)) {
            $tools[]=(object)['name'=>'core_pickerExportMedia',
                'description'=>'Read up to 4 MiB of an authorized attachment revision with native guard and sufficient memory in both workers (otherwise 1 MiB); private export component only; no public URL, no page or media mutation. Only explicit user action in the component may save it to ChatGPT.',
                'inputSchema'=>(object)['type'=>'object','properties'=>(object)[
                    'media'=>(object)['type'=>'string'],'rev'=>(object)['type'=>'integer','minimum'=>0,'default'=>0]],
                    'required'=>['media'],'additionalProperties'=>false],
                '_meta'=>(object)['ui'=>(object)['visibility'=>['app']],'openai/widgetAccessible'=>true,'openai/visibility'=>'private']];
        }
        if($binarySupported&&in_array('core_openMediaPicker',$allowed,true)) {
            $tools[]=(object)['name'=>'core_openMediaPicker','title'=>'DokuWiki: vybrat přílohu','description'=>'Open an interactive user-controlled attachment picker. Use when automatic fileParams resolution does not work. The picker can diagnose the origin, upload an explicitly selected file if configured, or export a readable attachment up to 4 MiB with native guard and memory budget, after user confirmation.',
                'inputSchema'=>(object)['type'=>'object','properties'=>(object)[],'additionalProperties'=>false],
                'outputSchema'=>(object)['type'=>'object','properties'=>(object)['writeConfigured'=>(object)['type'=>'boolean'],
                    'legacyMaxBytes'=>(object)['type'=>'integer'],'streamMaxBytes'=>(object)['type'=>'integer'],
                    'exportMaxBytes'=>(object)['type'=>'integer']],'required'=>['writeConfigured','legacyMaxBytes','streamMaxBytes','exportMaxBytes'],'additionalProperties'=>false],
                '_meta'=>(object)['ui'=>(object)['resourceUri'=>ToolPolicy::PICKER_URI],'openai/outputTemplate'=>ToolPolicy::PICKER_URI]];
        }
        if($binarySupported&&in_array('core_inspectMediaFile',$allowed,true)) {
            $tools[]=(object)['name'=>'core_inspectMediaFile','title'=>'Inspect attachment argument shape',
                'description'=>'Diagnostic only. Select an actual attachment from the chat. Returns fixed field names, types and validation flags, never values, IDs, URL, file name, contents or unknown keys. Does not fetch, resolve DNS, upload or alter configuration.',
                'inputSchema'=>(object)['type'=>'object','properties'=>(object)['file'=>(object)['type'=>'object',
                    'properties'=>(object)['download_url'=>(object)['type'=>'string'],'file_id'=>(object)['type'=>'string'],
                        'mime_type'=>(object)['type'=>'string'],'file_name'=>(object)['type'=>'string']],
                    'required'=>['download_url','file_id'],'additionalProperties'=>false]],
                    'required'=>['file'],'additionalProperties'=>false],
                '_meta'=>(object)['openai/fileParams'=>['file']]];
        }
        if($binarySupported&&in_array('core_probeMediaFile',$allowed,true)) {
            foreach(['core_probeMediaFile','core_pickerProbeMediaFile'] as $probeName) {
            $tools[]=(object)['name'=>$probeName,'description'=>'Report only the HTTPS hostname of a ChatGPT attachment URL and whether it is configured. Does not fetch, resolve DNS, upload, reveal the URL or change settings.',
                'inputSchema'=>(object)['type'=>'object','properties'=>(object)['file'=>(object)['type'=>'object',
                    'properties'=>(object)['download_url'=>(object)['type'=>'string'],'file_id'=>(object)['type'=>'string'],
                        'mime_type'=>(object)['type'=>'string'],'file_name'=>(object)['type'=>'string']],
                    'required'=>['download_url','file_id'],'additionalProperties'=>false]],
                    'required'=>['file'],'additionalProperties'=>false],
                '_meta'=>$probeName==='core_pickerProbeMediaFile'?(object)['ui'=>(object)['visibility'=>['app']],'openai/widgetAccessible'=>true,'openai/visibility'=>'private']:(object)['openai/fileParams'=>['file']]];
            }
        }
        if($mediaSupported) {
            $readDefs=['core_getMediaDownloadLink'=>'Returns a native wiki download URL for a readable media revision. The browser must independently satisfy wiki ACL; no credentials or public access are granted.'];
            if(\DokuWikiMcpOAuth\MediaGuard::available() && in_array('plugin_mcpoauth_mediaDigest',
                array_map(static fn($t)=>$t->name??null,$response['result']->tools),true))
                $readDefs['core_getMediaDigest']='Get SHA-256, revision and size without returning file bytes (legacy max 12 MiB or configured per-format stream limit; requires native request guard).';
            foreach($readDefs as $name=>$description) if(in_array($name,$allowed,true)) {
                $tools[]=(object)['name'=>$name,'description'=>$description,
                    'inputSchema'=>(object)['type'=>'object','properties'=>(object)[
                        'media'=>(object)['type'=>'string'],'rev'=>(object)['type'=>'integer','minimum'=>0,'default'=>0]],
                        'required'=>['media'],'additionalProperties'=>false]];
            }
        }
        foreach($tools as $tool) {
            $write=in_array($tool->name,['core_savePage','core_appendPage'],true);
            $scheme=[['type'=>'oauth2','scopes'=>ToolPolicy::requiredScopes($tool->name)]];
            $tool->securitySchemes=$scheme;
            if(ToolPolicy::isMediaRead($tool->name)||ToolPolicy::isMediaWrite($tool->name)) {
                $tool->annotations=(object)['readOnlyHint'=>ToolPolicy::isMediaRead($tool->name)||in_array($tool->name,['core_preflightMediaUpload','core_preflightMediaMove'],true),
                    'destructiveHint'=>in_array($tool->name,['core_moveMedia','core_replaceMedia','core_deleteMedia','core_restoreMedia','core_replaceMediaFile','core_pickerReplaceMediaFile'],true),
                    'openWorldHint'=>ToolPolicy::isFileWrite($tool->name)||ToolPolicy::isBatchUpload($tool->name),'idempotentHint'=>ToolPolicy::isMediaRead($tool->name)||in_array($tool->name,['core_preflightMediaUpload','core_preflightMediaMove'],true)];
            }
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
                $tool->description.=' Returns revision, type and size change only; author, IP and summary are omitted. Retained revisions of deleted/moved-away files are supported with a ready native guard; first is a raw changelog offset, missing bytes are skipped.';
                if(isset($tool->inputSchema->properties->first)) $tool->inputSchema->properties->first->maximum=10000;
            }
            if($tool->name==='core_getMediaUsage') {
                $tool->description.=' Returns indexed references visible to the caller only; an empty list is not proof that deletion is safe.';
            }
            if($tool->name==='core_aclCheck') {
                unset($tool->inputSchema->properties->user,$tool->inputSchema->properties->groups);
            }
            if($write) {
                $tool->description='Write nonempty page content only. Empty or whitespace-only text is denied; use the separately authorized delete operation if enabled. Requires the current revision and MD5 hash from core_getPageInfo; for a new page use revision 0 and empty hash. Writes require DokuWiki ACL and either an explicitly allowed page ID or administrator-enabled wiki-wide write mode.';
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
    if($e instanceof WikiToolException&&$e->getMessage()==='media_guard_busy') json(['error'=>'media_guard_busy'],503,['Retry-After'=>'5']);
    error_log('mcpoauth: MCP request failed');
    json(['error'=>'server_error'],500);
}
