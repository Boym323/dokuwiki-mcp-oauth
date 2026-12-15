<?php
declare(strict_types=1);
namespace DokuWikiMcpOAuth;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
require_once __DIR__.'/Storage.php';
require_once __DIR__.'/ToolPolicy.php';
require_once __DIR__.'/MediaGuard.php';
require_once __DIR__.'/MediaMutation.php';
require_once __DIR__.'/FileImport.php';
require_once __DIR__.'/Monitoring.php';

function emit(ResponseInterface $response): never {
    http_response_code($response->getStatusCode());
    foreach($response->getHeaders() as $name=>$values) foreach($values as $v) header($name.': '.$v,false);
    echo (string)$response->getBody(); exit;
}
function json(array $data,int $status=200,array $headers=[]): never {
    $encoded=json_encode($data,JSON_THROW_ON_ERROR);
    Monitoring::finish($data,$status,strlen($encoded));
    emit(new Response($status,['Content-Type'=>'application/json','Cache-Control'=>'no-store']+$headers,$encoded));
}
function config(): array {
    umask(0077);
    if (function_exists('plugin_isdisabled') && plugin_isdisabled('mcpoauth')) throw new \RuntimeException('Plugin disabled');
    $pointer = DOKU_CONF.'mcpoauth.path';
    if (!is_file($pointer)) throw new \RuntimeException('Not configured');
    if(is_link($pointer)) throw new \RuntimeException('Unsafe config pointer');
    $raw=trim((string)file_get_contents($pointer));
    $portable=$raw===Storage::POINTER;
    $target=Storage::resolvePointer($raw);
    if(is_link($target)) throw new \RuntimeException('Unsafe config file');
    $path = realpath($target);
    $root = realpath(DOKU_INC);
    $web = realpath($_SERVER['DOCUMENT_ROOT']??'') ?: $root;
    if(!$path || !$root || !$web || (!$portable&&!Storage::outsideWeb($path)) ||
        ($portable&&$path!==Storage::directory().'/local.php')) throw new \RuntimeException('Unsafe config location');
    if (!is_file($path) || (fileperms($path)&0037)!==0) throw new \RuntimeException('Unsafe config permissions');
    $c = require $path;
    if (!is_array($c)) throw new \RuntimeException('Invalid config');
    foreach(['issuer','resource','upstream','redirect_uri','state_dir','client_id','client_secret_hash','user','upstream_token','encryption_key'] as $k) {
        if (!is_string($c[$k]??null)||trim($c[$k])===''||str_starts_with($c[$k],'REPLACE')) throw new \RuntimeException('Incomplete config');
    }
    foreach(['issuer','resource','upstream','redirect_uri'] as $k) {
        $u=parse_url($c[$k]);
        if(!$u||($u['scheme']??'')!=='https'||empty($u['host'])||(isset($u['user'])||isset($u['pass']))||isset($u['fragment'])) throw new \RuntimeException('Invalid URL');
    }
    if (!str_ends_with($c['issuer'],'/lib/plugins/mcpoauth')||
        $c['resource']!==$c['issuer'].'/mcp.php'||
        $c['upstream']!==substr($c['issuer'],0,-strlen('/lib/plugins/mcpoauth')).'/lib/plugins/mcp/mcp.php'||
        strlen($c['encryption_key'])<32||!is_bool($c['enable_writes']??null)||!is_array($c['write_pages']??null)||
       preg_match('/[\x00-\x20\x7f]/',$c['upstream_token'])!==0) throw new \RuntimeException('Invalid configuration');
    if($portable!==($c['state_dir']===Storage::STATE)) throw new \RuntimeException('Storage mode mismatch');
    $dir=realpath($portable?Storage::directory():$c['state_dir']);
    if(!$dir||(!$portable&&!Storage::outsideWeb($dir))||
       (fileperms($dir)&0077)!==0) throw new \RuntimeException('Unsafe state directory');
    foreach (['private.pem','public.pem'] as $key) {
        $p=$dir.'/'.$key;
        if(!is_file($p)||is_link($p)||(fileperms($p)&0077)!==0) throw new \RuntimeException('Unsafe key file');
    }
    foreach (['oauth.sqlite','oauth.sqlite-journal','oauth.sqlite-wal','oauth.sqlite-shm','exchange.lock','write.lock'] as $file) {
        $p=$dir.'/'.$file;
        if(is_link($p)||(file_exists($p)&&(!is_file($p)||(fileperms($p)&0077)!==0))) throw new \RuntimeException('Unsafe state file');
    }
    if($c['write_pages']!==['*']) {
        foreach ($c['write_pages'] as $page) {
            if(!is_string($page)||$page===''||str_contains($page,'*')||cleanID($page)!==$page) throw new \RuntimeException('Invalid write page');
        }
    }
    $c['delete_pages']=$c['delete_pages']??[];
    $c['page_delete_epoch']=$c['page_delete_epoch']??'';
    if(!ToolPolicy::validDeletePages($c['delete_pages'],$c['enable_writes'],$c['write_pages'])||
        !is_string($c['page_delete_epoch'])||
        ($c['page_delete_epoch']!==''&&!preg_match('/^[a-f0-9]{64}$/D',$c['page_delete_epoch']))||
        ($c['delete_pages']&&$c['page_delete_epoch']==='')) throw new \RuntimeException('Invalid page deletion policy');
    $c['media_write_ids']=$c['media_write_ids']??[];
    $c['media_write_acl_all']=$c['media_write_acl_all']??false;
    $c['media_write_epoch']=$c['media_write_epoch']??'';
    if(!is_array($c['media_write_ids'])||!array_is_list($c['media_write_ids'])||count($c['media_write_ids'])>1000||
        !is_bool($c['media_write_acl_all'])||!is_string($c['media_write_epoch'])||
        ($c['media_write_epoch']!==''&&!preg_match('/^[a-f0-9]{64}$/D',$c['media_write_epoch']))||
        (MediaMutation::destinationsConfigured($c)&&$c['media_write_epoch']==='')) throw new \RuntimeException('Invalid media write configuration');
    foreach($c['media_write_ids'] as $id) {
        if(!is_string($id)||!MediaMutation::allowedId($id)||cleanID($id)!==$id) throw new \RuntimeException('Invalid media write ID');
    }
    $c['media_file_hosts']=$c['media_file_hosts']??[];
    $c['media_file_public_https']=$c['media_file_public_https']??false;
    if(!is_bool($c['media_file_public_https'])||
        ($c['media_file_public_https']&&!MediaMutation::destinationsConfigured($c))) throw new \RuntimeException('Invalid public HTTPS media policy');
    if(!is_array($c['media_file_hosts'])||!array_is_list($c['media_file_hosts'])||count($c['media_file_hosts'])>10||
        ($c['media_file_hosts']&&!MediaMutation::destinationsConfigured($c))) throw new \RuntimeException('Invalid media file host policy');
    foreach($c['media_file_hosts'] as $host) if(!is_string($host)||!FileImport::validHost($host))
        throw new \RuntimeException('Invalid media file host');
    $c['media_stream_mib']=$c['media_stream_mib']??0;
    $c['media_stream_timeout']=$c['media_stream_timeout']??StreamMedia::DEFAULT_TIMEOUT;
    if(!StreamMedia::validSettings($c['media_stream_mib'],$c['media_stream_timeout']))
        throw new \RuntimeException('Invalid streaming media settings.');
    if($portable) Storage::verify($dir,substr($c['issuer'],0,-strlen('/lib/plugins/mcpoauth')));
    $c['state_dir']=$dir;
    return $c;
}
/** Reject unexpected Host and cross-origin RPC; allow only the browser consent flow's documented exceptions. No CORS grant. */
function checkRequestOrigin(array $c,bool $browserConsent=false): void {
    $parts=parse_url($c['resource']);
    $host=$parts['host'].(isset($parts['port'])?':'.$parts['port']:'');
    if(strcasecmp($_SERVER['HTTP_HOST']??'',$host)!==0) {
        Monitoring::security($c,'security_host_denied',403);
        json(['error'=>'invalid_host'],403);
    }
    $origin=$_SERVER['HTTP_ORIGIN']??null;
    if($browserConsent) {
        $method=$_SERVER['REQUEST_METHOD']??'';
        // Authorization GET is a browser navigation, not an RPC or approval.
        // POST may have an opaque Origin ("null") due to no-referrer or a
        // browser context. Approval still requires the exact authenticated
        // wiki session, request-bound one-time CSRF token and valid PKCE.
        if($method==='GET'||($method==='POST'&&$origin==='null')) return;
    }
    if($origin!==null && $origin!=='https://'.$host) {
        Monitoring::security($c,'security_origin_denied',403);
        json(['error'=>'invalid_origin'],403);
    }
}
function supportedScopes(array $c): array {
    $scopes=['wiki:read'];
    if($c['enable_writes']) $scopes[]='wiki:write';
    if($c['enable_writes']&&!empty($c['delete_pages'])) $scopes[]='wiki:delete';
    $scopes[]='wiki:media:read';
    if(MediaMutation::destinationsConfigured($c)) $scopes[]='wiki:media:write';
    return $scopes;
}
function metadata(array $c): array {
    return ['issuer'=>$c['issuer'],'authorization_endpoint'=>$c['issuer'].'/oauth.php?action=authorize',
        'token_endpoint'=>$c['issuer'].'/oauth.php?action=token','response_types_supported'=>['code'],
        'grant_types_supported'=>['authorization_code','refresh_token'],
        'token_endpoint_auth_methods_supported'=>['client_secret_basic','client_secret_post'],
        'code_challenge_methods_supported'=>['S256'],'scopes_supported'=>supportedScopes($c)];
}
function protectedMetadata(array $c): array {
    return ['resource'=>$c['resource'],'authorization_servers'=>[$c['issuer']],
        'bearer_methods_supported'=>['header'],'scopes_supported'=>supportedScopes($c)];
}
function challenge(array $c): array {
    return ['WWW-Authenticate'=>'Bearer resource_metadata="'.$c['issuer'].'/oauth.php?action=resource-metadata"'];
}
/** Reauthorization hint only; never grant a scope not explicitly consented. */
function scopeChallenge(array $c,array $scopes): string {
    $scopes=array_values(array_intersect(supportedScopes($c),$scopes));
    return challenge($c)['WWW-Authenticate'].', error="insufficient_scope", error_description="Additional authorization required", scope="'.implode(' ',$scopes).'"';
}
