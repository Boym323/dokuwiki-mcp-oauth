<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
require __DIR__.'/../src/OAuth.php';

use DokuWikiMcpOAuth\{Store,User};
use GuzzleHttp\Psr7\{ServerRequest,Response};
use League\OAuth2\Server\{AuthorizationServer,ResourceServer,Exception\OAuthServerException};
use League\OAuth2\Server\Grant\{AuthCodeGrant,RefreshTokenGrant};

function check(bool $ok,string $label): void {
    if(!$ok) throw new RuntimeException('FAIL '.$label);
    echo 'PASS '.$label.PHP_EOL;
}
function denied(callable $fn,string $label): void {
    try {$fn();} catch(OAuthServerException) {check(true,$label);return;}
    throw new RuntimeException('FAIL '.$label);
}
$dir=sys_get_temp_dir().'/mcpoauth-'.bin2hex(random_bytes(8));
mkdir($dir,0700);umask(0077);
try {
    $key=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
    if(!$key||!openssl_pkey_export($key,$private)) throw new RuntimeException('RSA generation failed');
    file_put_contents($dir.'/private.pem',$private); chmod($dir.'/private.pem',0600);
    file_put_contents($dir.'/public.pem',openssl_pkey_get_details($key)['key']);chmod($dir.'/public.pem',0600);
    $secret=bin2hex(random_bytes(32));
    $cfg=['state_dir'=>$dir,'client_id'=>'test-chat','client_secret_hash'=>password_hash($secret,PASSWORD_DEFAULT),
      'user'=>'mcp_agent','redirect_uri'=>'https://client.example.invalid/callback','resource'=>'https://wiki.example.invalid/mcp',
      'enable_writes'=>true,'write_pages'=>['test'],'upstream_token'=>'fake'];
    $store=new Store($cfg);
    $server=new AuthorizationServer($store,$store,$store,$dir.'/private.pem',bin2hex(random_bytes(32)));
    $grant=new AuthCodeGrant($store,$store,new DateInterval('PT3M'));
    $grant->setRefreshTokenTTL(new DateInterval('P7D'));
    $refresh=new RefreshTokenGrant($store);
    $refresh->setRefreshTokenTTL(new DateInterval('P7D'));
    $server->enableGrantType($grant,new DateInterval('PT15M'));
    $server->enableGrantType($refresh,new DateInterval('PT15M'));
    $server->setDefaultScope('wiki:read');
    $resource=new ResourceServer($store,$dir.'/public.pem');
    $verifier=str_repeat('a',64);
    $challenge=rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'=');
    $q=['client_id'=>$cfg['client_id'],'redirect_uri'=>$cfg['redirect_uri'],'response_type'=>'code',
        'scope'=>'wiki:read','state'=>'test-state','code_challenge'=>$challenge,'code_challenge_method'=>'S256'];
    $authorize=static fn(array $q)=>$server->validateAuthorizationRequest((new ServerRequest('GET','https://wiki.example.invalid/authorize'))->withQueryParams($q));
    denied(fn()=>$authorize(array_replace($q,['redirect_uri'=>'https://evil.example.invalid/'])),'wrong callback');
    $auth=$authorize($q);
    $auth->setUser(new User($cfg['user']));
    $auth->setAuthorizationApproved(true);
    $response=$server->completeAuthorizationRequest($auth,new Response());
    parse_str(parse_url($response->getHeaderLine('Location'),PHP_URL_QUERY),$result);
    check(($result['state']??null)==='test-state'&&isset($result['code']),'authorization code and state');
    $body=['grant_type'=>'authorization_code','client_id'=>$cfg['client_id'],'client_secret'=>$secret,
        'redirect_uri'=>$cfg['redirect_uri'],'code'=>$result['code'],'code_verifier'=>$verifier];
    $exchange=static function(array $body) use($server,$store):array {
        $store->db->beginTransaction();
        try {
            $r=$server->respondToAccessTokenRequest((new ServerRequest('POST','https://wiki.example.invalid/token',
                ['Content-Type'=>'application/x-www-form-urlencoded']))->withParsedBody($body),new Response());
            $store->db->commit();
            return json_decode((string)$r->getBody(),true,512,JSON_THROW_ON_ERROR);
        } catch(Throwable $e) {
            if($store->db->inTransaction()) $store->db->rollBack();
            if($store->refreshReplay) $store->revokeBinding();
            throw $e;
        }
    };
    denied(fn()=>$exchange(array_replace($body,['client_secret'=>'bad'])),'wrong client secret');
    denied(fn()=>$exchange(array_replace($body,['code_verifier'=>str_repeat('b',64)])),'wrong PKCE');
    $tokens=$exchange($body);
    check(isset($tokens['access_token'],$tokens['refresh_token']),'access and refresh tokens');
    $authenticate=static fn(string $token)=>$resource->validateAuthenticatedRequest(new ServerRequest('POST',$cfg['resource'],['Authorization'=>'Bearer '.$token]));
    $r=$authenticate($tokens['access_token']);
    check($r->getAttribute('oauth_user_id')===$cfg['user']&&$r->getAttribute('oauth_client_id')===$cfg['client_id']
        &&$r->getAttribute('oauth_scopes')===['wiki:read'],'verified token identity and scope');
    denied(fn()=>$exchange($body),'authorization code replay');
    $rb=['grant_type'=>'refresh_token','client_id'=>$cfg['client_id'],'client_secret'=>$secret,'refresh_token'=>$tokens['refresh_token']];
    denied(fn()=>$exchange($rb+['scope'=>'wiki:read wiki:write']),'refresh scope escalation');
    denied(fn()=>$exchange($rb+['scope'=>'wiki:read wiki:media:read']),'refresh cannot add media read');
    denied(fn()=>$exchange($rb+['scope'=>'wiki:read wiki:media:write']),'refresh cannot add media write');
    denied(fn()=>$exchange($rb+['scope'=>'wiki:read wiki:write wiki:delete']),'refresh cannot add deletion scope');
    $new=$exchange($rb);
    denied(fn()=>$authenticate($tokens['access_token']),'old access token revoked');
    check($authenticate($new['access_token'])->getAttribute('oauth_user_id')===$cfg['user'],'refresh succeeds');
    denied(fn()=>$exchange($rb),'refresh token replay');
    denied(fn()=>$authenticate($new['access_token']),'replay revokes new access token');
    check($store->refreshReplay,'replay flagged');
} finally {
    unset($store,$server,$resource);
    foreach(glob($dir.'/*')?:[] as $f) unlink($f);
    rmdir($dir);
}
