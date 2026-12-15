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

// Browser diagnostics contain fixed reason codes only, never URLs, tokens,
// session identifiers, credentials, or authorization request parameters.
function mcpoauthConsentCs(array $q): bool {
    global $conf;
    $locale=$q['ui_locales']??($conf['lang']??'en');
    return is_string($locale)&&preg_match('/^cs(?:[-_ ]|$)/i',$locale)===1;
}
function mcpoauthConsentHtml(bool $cs,string $title,string $body,int $status=200): never {
    http_response_code($status);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="'.($cs?'cs':'en').'"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'.
        htmlspecialchars($title,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</title></head><body><main><h1>'.
        htmlspecialchars($title,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</h1>'.$body.'</main></body></html>';
    exit;
}
function mcpoauthConsentFailure(array $c,bool $cs,string $reason): never {
    \DokuWikiMcpOAuth\Monitoring::security($c,'security_consent_denied',403);
    error_log('mcpoauth: consent rejected reason='.$reason);
    $messages=[
        'session_inactive'=>['Relace DokuWiki není aktivní.','The DokuWiki session is not active.'],
        'login_required'=>['Přihlaste se jako nastavený účet MCP.','Sign in as the configured MCP account.'],
        'wrong_account'=>['Přihlášený účet neodpovídá nastavenému účtu MCP nebo má nepovolená oprávnění.','The signed-in account does not match the MCP account or has disallowed privileges.'],
        'session_save_failed'=>['Relaci DokuWiki se nepodařilo uložit.','The DokuWiki session could not be saved.'],
        'csrf_missing'=>['Ve formuláři chybí bezpečnostní token nebo má neplatný formát.','The form security token is missing or malformed.'],
        'consent_not_found'=>['Souhlas v této relaci nebyl nalezen. Mohl být již použit nebo byla změněna relace.','Consent was not found in this session. It may have been used or the session may have changed.'],
        'consent_expired'=>['Platnost souhlasu vypršela.','The consent has expired.'],
        'request_changed'=>['Parametry autorizačního požadavku se změnily.','The authorization request parameters changed.'],
        'decision_missing'=>['Formulář neobsahuje platnou volbu souhlasu.','The form does not contain a valid consent decision.'],
    ];
    $message=$messages[$reason]??['Autorizace byla odmítnuta.','Authorization was denied.'];
    $login=in_array($reason,['login_required','wrong_account','session_inactive'],true)
        ?'<p><a href="../../../doku.php?id=start&amp;do=login" target="_blank" rel="noopener noreferrer">'.($cs?'Otevřít přihlášení DokuWiki':'Open DokuWiki login').'</a></p>':'';
    mcpoauthConsentHtml($cs,$cs?'Autorizace DokuWiki MCP':'DokuWiki MCP authorization',
        '<p>'.($cs?$message[0]:$message[1]).'</p><p><code>access_denied / '.$reason.'</code></p>'.$login.
        '<p>'.($cs?'Zavřete toto okno a zahajte novou autorizaci z ChatGPT. Použijte stejný prohlížeč a účet MCP.':'Close this window and start a new authorization from ChatGPT. Use the same browser and MCP account.').'</p>',403);
}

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
            $store->pruneExpired();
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
    if(!in_array('wiki:read',$scopes,true)||array_diff($scopes,\DokuWikiMcpOAuth\supportedScopes($c))) json(['error'=>'invalid_scope'],400);
    $authorization=$server->validateAuthorizationRequest($request);
    $cs=mcpoauthConsentCs($q);
    $sessionUser=$_SESSION[DOKU_COOKIE]['auth']['user']??null;
    $sessionToken=$_SESSION[DOKU_COOKIE]['auth']['token']??null;
    if(session_status()!==PHP_SESSION_ACTIVE) mcpoauthConsentFailure($c,$cs,'session_inactive');
    if($sessionUser===null||empty($_SERVER['REMOTE_USER'])) mcpoauthConsentFailure($c,$cs,'login_required');
    if(($_SERVER['REMOTE_USER']??null)!==$c['user']||$sessionUser!==$c['user']||
      $sessionToken!==null||auth_isadmin()||auth_ismanager()) mcpoauthConsentFailure($c,$cs,'wrong_account');

    // Query order and percent-encoding are not meaningful. Bind the decoded
    // scalar parameters and the current authorization policy, not their order.
    foreach($q as $value) if(!is_string($value)) json(['error'=>'invalid_request'],400);
    ksort($q,SORT_STRING);
    $key=hash('sha256',json_encode([$q,$c['user'],$c['client_secret_hash'],$c['enable_writes'],$c['write_pages'],$c['delete_pages'],$c['page_delete_epoch'],$c['media_write_ids'],$c['media_write_acl_all'],$c['media_write_epoch'],$c['media_file_hosts'],$c['media_file_public_https']],JSON_THROW_ON_ERROR));
    $pending=$_SESSION['mcpoauth_consents_v027']??[];
    if(!is_array($pending)) $pending=[];
    if($method==='GET'){
        $now=time();
        foreach($pending as $id=>$item) {
            if(!is_array($item)||($item['expires']??0)<$now) unset($pending[$id]);
        }
        // Keep separate one-time forms for multiple tabs/reloads, bounded to 8.
        while(count($pending)>=8) array_shift($pending);
        $csrf=bin2hex(random_bytes(32));
        $pending[hash('sha256',$csrf)]=['request'=>$key,'expires'=>$now+600];
        $_SESSION['mcpoauth_consents_v027']=$pending;
        unset($_SESSION['mcpoauth_consent']); // discard pre-upgrade forms
        if(!session_write_close()) mcpoauthConsentFailure($c,$cs,'session_save_failed');
        // Chromium/WebKit may apply form-action to the redirect after POST.
        // Permit only the configured HTTPS callback origin; exact callback URI
        // is independently enforced above and by the OAuth library. Never
        // interpolate request parameters or arbitrary URL components into CSP.
        $callback=parse_url($c['redirect_uri']);
        $host=$callback['host']??'';
        if(($callback['scheme']??'')!=='https'||!is_string($host)||
            !(preg_match('/\A[a-zA-Z0-9.-]+\z/D',$host)===1||
              (str_starts_with($host,'[')&&str_ends_with($host,']')&&
               filter_var(substr($host,1,-1),FILTER_VALIDATE_IP,FILTER_FLAG_IPV6)!==false))) {
            json(['error'=>'invalid_request'],400);
        }
        $port=$callback['port']??443;
        if(!is_int($port)||$port<1||$port>65535) json(['error'=>'invalid_request'],400);
        $callbackOrigin='https://'.$host.($port===443?'':':'.$port);
        header("Content-Security-Policy: default-src 'none'; form-action 'self' ".$callbackOrigin."; frame-ancestors 'none'; base-uri 'none'");
        $formUrl=$c['issuer'].'/oauth.php?'.http_build_query($q,'','&',PHP_QUERY_RFC3986);
        $h=static fn(string $v):string=>htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $access=$cs?'Čtení dokumentace':'Read documentation';
        if(in_array('wiki:write',$scopes,true)) {
            $access.=$c['write_pages']===['*']?($cs?' a zápis do celé wiki podle ACL (bez mazání)':' and wiki-wide writes subject to ACL (no deletion)'):
                ($cs?' a zápis do povolených stránek podle ACL (bez mazání)':' and writes to allowed pages subject to ACL (no deletion)');
        }
        if(in_array('wiki:delete',$scopes,true)) {
            $access.=($c['delete_pages']??[])===['*']?
                ($cs?' a výslovné mazání všech stránek podle ACL (celá wiki, historie zůstává)':' and explicit deletion of all pages subject to ACL (wiki-wide, history remains)'):
                ($cs?' a výslovné mazání povolených stránek podle ACL (historie zůstává)':' and explicit deletion of allowed pages subject to ACL (history remains)');
        }
        if(in_array('wiki:media:read',$scopes,true)) {
            $access.=$cs?' a čtení, vyhledávání a stahování příloh podle ACL':' and reading, searching and downloading attachments subject to ACL';
        }
        if(in_array('wiki:media:write',$scopes,true)) {
            if(($c['media_write_acl_all']??false)===true) {
                $access.=$cs?' a nahrávání, náhrady, obnovu a mazání všech podporovaných příloh podle ACL (bez seznamu ID)':' and upload, replace, restore and delete all supported attachments subject to ACL (no ID list)';
            } else {
                $access.=$cs?' a nahrávání, náhrady, obnovu a mazání výslovně povolených příloh podle ACL':' and upload, replace, restore and delete explicitly allowed attachments subject to ACL';
            }
            if($c['media_file_public_https']) $access.=$cs?' včetně importu z libovolného veřejného HTTPS hostitele':' including imports from any public HTTPS host';
        }
        mcpoauthConsentHtml($cs,$cs?'Autorizovat ChatGPT':'Authorize ChatGPT',
            '<p>'.($cs?'Účet DokuWiki: ':'DokuWiki account: ').'<strong>'.$h($c['user']).'</strong></p><p>'.$h($access).'</p><p><code>'.$h($scope).'</code></p>'.
            '<form method="post" action="'.$h($formUrl).'"><input type="hidden" name="csrf" value="'.$csrf.'"><button type="submit" name="approve" value="yes">'.($cs?'Povolit':'Authorize').'</button> <button type="submit" name="approve" value="no">'.($cs?'Odmítnout':'Deny').'</button></form>'.
            '<p>'.($cs?'Platnost tohoto souhlasu je 10 minut.':'This consent is valid for 10 minutes.').'</p>');
    }
    $csrf=$_POST['csrf']??null;
    if(!is_string($csrf)||preg_match('/^[a-f0-9]{64}$/D',$csrf)!==1) mcpoauthConsentFailure($c,$cs,'csrf_missing');
    $id=hash('sha256',$csrf);
    $consent=$pending[$id]??null;
    if(!is_array($consent)) mcpoauthConsentFailure($c,$cs,'consent_not_found');
    // Consume this exact form before approving, including on validation failure.
    unset($pending[$id]);
    $_SESSION['mcpoauth_consents_v027']=$pending;
    if(!session_write_close()) mcpoauthConsentFailure($c,$cs,'session_save_failed');
    if(($consent['expires']??0)<time()) mcpoauthConsentFailure($c,$cs,'consent_expired');
    if(!is_string($consent['request']??null)||!hash_equals($consent['request'],$key)) mcpoauthConsentFailure($c,$cs,'request_changed');
    if(!in_array($_POST['approve']??null,['yes','no'],true)) mcpoauthConsentFailure($c,$cs,'decision_missing');
    if($_POST['approve']==='no') {
        $join=str_contains($c['redirect_uri'],'?')?'&':'?';
        emit(new Response(302,['Location'=>$c['redirect_uri'].$join.http_build_query(['error'=>'access_denied','state'=>$q['state']], '', '&', PHP_QUERY_RFC3986)]));
    }
    $authorization->setUser(new User($c['user']));
    $authorization->setAuthorizationApproved($_POST['approve']==='yes');
    emit($server->completeAuthorizationRequest($authorization,new Response()));
} catch(OAuthServerException $e) {
    // All callbacks validated above; return library response only for a valid token exchange.
    if(($action??'')==='token') {
        $response=$e->generateHttpResponse(new Response());
        \DokuWikiMcpOAuth\Monitoring::security($c,'security_oauth_exchange_denied',$response->getStatusCode());
        emit($response);
    }
    json(['error'=>'invalid_request'],400);
} catch(Throwable $e) {
    error_log('mcpoauth: authorization request failed');
    json(['error'=>'server_error'],500);
}
