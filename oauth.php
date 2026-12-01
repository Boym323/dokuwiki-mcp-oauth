<?php
declare(strict_types=1);
use DokuWikiMcpOAuth\{Store,User};
use GuzzleHttp\Psr7\{ServerRequest,Response};
use League\OAuth2\Server\{AuthorizationServer,Exception\OAuthServerException};
use League\OAuth2\Server\Grant\{AuthCodeGrant,RefreshTokenGrant};
use function DokuWikiMcpOAuth\{config,json,emit,metadata,protectedMetadata,checkRequestOrigin};
if(!defined('DOKU_INC')) define('DOKU_INC',__DIR__.'/../../../');
// Do not accept credentials through the consent URL or form; DokuWiki auth_setup
// would otherwise process them before our OAuth handler validates the request.
if (($_GET['action']??'metadata')==='authorize' &&
    (isset($_GET['u'])||isset($_GET['p'])||isset($_POST['u'])||isset($_POST['p'])||
     isset($_SERVER['HTTP_AUTHORIZATION'])||isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])||
     isset($_SERVER['PHP_AUTH_USER'])||isset($_SERVER['HTTP_X_DOKUWIKI_TOKEN']))) {
    http_response_code(403);header('Cache-Control: no-store');exit;
}
if (($_GET['action']??'metadata')!=='authorize') define('NOSESSION',true);
require_once DOKU_INC.'inc/init.php';
require_once __DIR__.'/src/UpdateLock.php';
\DokuWikiMcpOAuth\UpdateLock::endpoint();
// DokuWiki uses &amp; for HTML links. OAuth Location is a raw HTTP URI.
ini_set('arg_separator.output','&');
require_once __DIR__.'/vendor/autoload.php';
require_once __DIR__.'/src/bootstrap.php';
require_once __DIR__.'/src/OAuth.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
header('X-Content-Type-Options: nosniff');

try {
    $c=config();
    $action=$_GET['action']??'metadata';
    $method=$_SERVER['REQUEST_METHOD'];
    checkRequestOrigin($c,$action==='authorize');
    if($method==='GET' && $action==='metadata') json(metadata($c));
    if($method==='GET' && $action==='resource-metadata') json(protectedMetadata($c));
    $store=new Store($c);
    $server=new AuthorizationServer($store,$store,$store,$c['state_dir'].'/private.pem',$c['encryption_key']);
    $grant=new AuthCodeGrant($store,$store,new DateInterval('PT3M'));
    $grant->setRefreshTokenTTL(new DateInterval('P7D'));
    $refresh=new RefreshTokenGrant($store);
    $refresh->setRefreshTokenTTL(new DateInterval('P7D'));
    $server->enableGrantType($grant,new DateInterval('PT15M'));
    $server->enableGrantType($refresh,new DateInterval('PT15M'));
    $server->setDefaultScope('wiki:read');
    $request=ServerRequest::fromGlobals();
    if($method==='POST' && $action==='token'){
        if(session_status()===PHP_SESSION_ACTIVE) session_write_close();
        $body=$request->getParsedBody();
        if(!is_array($body)||!in_array($body['grant_type']??null,['authorization_code','refresh_token'],true)
          ||(isset($body['resource']) && $body['resource']!==$c['resource'])) json(['error'=>'invalid_request'],400);
        if($body['grant_type']==='authorization_code' &&
          (($body['redirect_uri']??null)!==$c['redirect_uri'] ||
          !is_string($body['code_verifier']??null) || !preg_match('/^[A-Za-z0-9._~-]{43,128}$/D',$body['code_verifier'])))
          json(['error'=>'invalid_request'],400);
        // Serialise code and refresh exchanges across workers. Library performs validation and revocation.
        $lock=fopen($c['state_dir'].'/exchange.lock','c');
        if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)) {
            if(is_resource($lock)) fclose($lock);
            json(['error'=>'temporarily_unavailable'],503,['Retry-After'=>'1']);
        }
        try {
            $store->db->beginTransaction();
            $response=$server->respondToAccessTokenRequest($request,new Response());
            $store->db->commit();
        } catch(Throwable $e) {
            if($store->db->inTransaction()) $store->db->rollBack();
            if($store->refreshReplay) $store->revokeBinding();
            throw $e;
        } finally {flock($lock,LOCK_UN); fclose($lock);}
        emit($response);
    }
    if($action!=='authorize'||!in_array($method,['GET','POST'],true)) json(['error'=>'invalid_request'],405);
    // Browser consent uses the existing wiki login, never a bearer-authenticated request.
    if(isset($_SERVER['HTTP_AUTHORIZATION']) || isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION']) || isset($_SERVER['PHP_AUTH_USER']) || isset($_SERVER['HTTP_X_DOKUWIKI_TOKEN'])) json(['error'=>'access_denied'],403);
    $q=$request->getQueryParams();
    if(($q['client_id']??null)!==$c['client_id']||($q['redirect_uri']??null)!==$c['redirect_uri']||
      ($q['response_type']??null)!=='code'||($q['code_challenge_method']??null)!=='S256'||
      !is_string($q['code_challenge']??null)||!preg_match('/^[A-Za-z0-9_-]{43}$/D',$q['code_challenge'])||
      !is_string($q['state']??null)||$q['state']===''||strlen($q['state'])>2048||
      (isset($q['resource'])&&$q['resource']!==$c['resource'])) json(['error'=>'invalid_request'],400);
    $scope=$q['scope']??'wiki:read';
    if(!is_string($scope)) json(['error'=>'invalid_scope'],400);
    $scopes=explode(' ',$scope);
    if(!in_array('wiki:read',$scopes,true)||array_diff($scopes,['wiki:read','wiki:write'])||
      (in_array('wiki:write',$scopes,true)&&!$c['enable_writes'])) json(['error'=>'invalid_scope'],400);
    $authorization=$server->validateAuthorizationRequest($request);
    $sessionUser=$_SESSION[DOKU_COOKIE]['auth']['user']??null;
    $sessionToken=$_SESSION[DOKU_COOKIE]['auth']['token']??null;
    if(($_SERVER['REMOTE_USER']??null)!==$c['user']||$sessionUser!==$c['user']||
      $sessionToken!==null||session_status()!==PHP_SESSION_ACTIVE||auth_isadmin()||auth_ismanager()) {
        http_response_code(403);header('Content-Type: text/html; charset=UTF-8');
        echo '<h1>DokuWiki MCP authorization</h1><p>Sign in as the configured non-admin MCP user in another tab, then reload this page. Do not enter credentials on a third-party site.</p><p><a href="../../../doku.php?id=start&amp;do=login" target="_blank" rel="noopener noreferrer">Open DokuWiki login</a></p>';
        exit;
    }
    $key=hash('sha256',json_encode($q,JSON_THROW_ON_ERROR));
    if($method==='GET'){
        $csrf=bin2hex(random_bytes(32));
        $_SESSION['mcpoauth_consent']=['csrf'=>$csrf,'request'=>$key,'expires'=>time()+180];
        header('Content-Type: text/html; charset=UTF-8');
        echo '<h1>Authorize ChatGPT</h1><p>Grant DokuWiki access as '.htmlspecialchars($c['user'],ENT_QUOTES,'UTF-8').
            ' with scopes '.htmlspecialchars($scope,ENT_QUOTES,'UTF-8').'.</p><form method="post"><input type="hidden" name="csrf" value="'.$csrf.'"><button name="approve" value="yes">Authorize</button><button name="approve" value="no">Deny</button></form>';
        exit;
    }
    $consent=$_SESSION['mcpoauth_consent']??[];
    unset($_SESSION['mcpoauth_consent']);
    if(!is_string($_POST['csrf']??null)||!hash_equals($consent['csrf']??'',$_POST['csrf'])||
      ($consent['request']??null)!==$key||($consent['expires']??0)<time()||
      !in_array($_POST['approve']??null,['yes','no'],true)) json(['error'=>'access_denied'],403);
    if($_POST['approve']==='no') {
        session_write_close();
        $join=str_contains($c['redirect_uri'],'?')?'&':'?';
        emit(new Response(302,['Location'=>$c['redirect_uri'].$join.http_build_query(['error'=>'access_denied','state'=>$q['state']], '', '&', PHP_QUERY_RFC3986)]));
    }
    $authorization->setUser(new User($c['user']));
    $authorization->setAuthorizationApproved($_POST['approve']==='yes');
    session_write_close();
    emit($server->completeAuthorizationRequest($authorization,new Response()));
} catch(OAuthServerException $e) {
    // All callbacks validated above; return library response only for a valid token exchange.
    if(($action??'')==='token') emit($e->generateHttpResponse(new Response()));
    json(['error'=>'invalid_request'],400);
} catch(Throwable $e) {
    error_log('mcpoauth: authorization request failed');
    json(['error'=>'server_error'],500);
}
