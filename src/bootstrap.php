<?php
declare(strict_types=1);
namespace DokuWikiMcpOAuth;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\ResponseInterface;

function emit(ResponseInterface $response): never {
    http_response_code($response->getStatusCode());
    foreach($response->getHeaders() as $name=>$values) foreach($values as $v) header($name.': '.$v,false);
    echo (string)$response->getBody(); exit;
}
function json(array $data,int $status=200,array $headers=[]): never {
    emit(new Response($status,['Content-Type'=>'application/json','Cache-Control'=>'no-store']+$headers,json_encode($data,JSON_THROW_ON_ERROR)));
}
function config(): array {
    umask(0077);
    if (function_exists('plugin_isdisabled') && plugin_isdisabled('mcpoauth')) throw new \RuntimeException('Plugin disabled');
    $pointer = DOKU_CONF.'mcpoauth.path';
    if (!is_file($pointer)) throw new \RuntimeException('Not configured');
    $path = realpath(trim((string)file_get_contents($pointer)));
    $root = realpath(DOKU_INC);
    $web = realpath($_SERVER['DOCUMENT_ROOT']??'') ?: $root;
    if(!$path || !$root || !$web || str_starts_with($path,$root.DIRECTORY_SEPARATOR) ||
        str_starts_with($path,$web.DIRECTORY_SEPARATOR)) throw new \RuntimeException('Unsafe config location');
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
    if ($c['resource']!==$c['issuer'].'/mcp.php'||$c['upstream']===$c['resource']||
        strlen($c['encryption_key'])<32||!is_bool($c['enable_writes']??null)||!is_array($c['write_pages']??null)||
       preg_match('/[\r\n]/',$c['upstream_token'])||!str_starts_with($c['upstream'],substr($c['issuer'],0,strpos($c['issuer'],'/lib/plugins/')).'/lib/plugins/mcp/')) throw new \RuntimeException('Invalid configuration');
    $dir=realpath($c['state_dir']);
    if(!$dir||str_starts_with($dir.DIRECTORY_SEPARATOR,$root.DIRECTORY_SEPARATOR)||
       str_starts_with($dir.DIRECTORY_SEPARATOR,$web.DIRECTORY_SEPARATOR)||
       (fileperms($dir)&0077)!==0) throw new \RuntimeException('Unsafe state directory');
    $c['state_dir']=$dir;
    return $c;
}
function metadata(array $c): array {
    return ['issuer'=>$c['issuer'],'authorization_endpoint'=>$c['issuer'].'/oauth.php?action=authorize',
        'token_endpoint'=>$c['issuer'].'/oauth.php?action=token','response_types_supported'=>['code'],
        'grant_types_supported'=>['authorization_code','refresh_token'],
        'token_endpoint_auth_methods_supported'=>['client_secret_basic','client_secret_post'],
        'code_challenge_methods_supported'=>['S256'],'scopes_supported'=>($c['enable_writes']?['wiki:read','wiki:write']:['wiki:read'])];
}
function protectedMetadata(array $c): array {
    return ['resource'=>$c['resource'],'authorization_servers'=>[$c['issuer']],
        'bearer_methods_supported'=>['header'],'scopes_supported'=>($c['enable_writes']?['wiki:read','wiki:write']:['wiki:read'])];
}
function challenge(array $c): array {
    return ['WWW-Authenticate'=>'Bearer resource_metadata="'.$c['issuer'].'/oauth.php?action=resource-metadata"'];
}
