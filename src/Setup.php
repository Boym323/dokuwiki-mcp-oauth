<?php
declare(strict_types=1);
namespace DokuWikiMcpOAuth;

use RuntimeException;

/** Admin-only provisioning service. Portable storage requires protected DokuWiki data. */
final class Setup
{
    private static function outsideWeb(string $path): bool {
        $roots=[realpath(DOKU_INC),realpath($_SERVER['DOCUMENT_ROOT']??'')];
        if(!$roots[0]||!$roots[1]) return false;
        foreach($roots as $root) {
            if($path===$root||str_starts_with($path,$root.DIRECTORY_SEPARATOR)) return false;
        }
        return true;
    }

    public static function checkEnvironment(): void {
        if(PHP_VERSION_ID<80400||PHP_VERSION_ID>=90000) throw new RuntimeException('PHP 8.4+ is required.');
        foreach(['curl','pdo_sqlite','openssl','mbstring','json'] as $extension) {
            if(!extension_loaded($extension)) throw new RuntimeException('Missing PHP extension: '.$extension);
        }
        if(!is_file(DOKU_INC.'lib/plugins/mcp/mcp.php')||plugin_isdisabled('mcp')) {
            throw new RuntimeException('Install and enable the original MCP plugin first.');
        }
    }

    private static function httpsUrl(string $value,bool $base=false): string {
        if(strlen($value)>2048||preg_match('/[\x00-\x20\x7f]/',$value)!==0) throw new RuntimeException('Invalid HTTPS URL.');
        $p=parse_url($value);
        if(!$p||($p['scheme']??'')!=='https'||empty($p['host'])||isset($p['user'])||isset($p['pass'])||isset($p['fragment'])||
           ($base&&(isset($p['query'])||preg_match('~(?:^|/)\.\.?(/|$)|%|//~',$p['path']??'')))) throw new RuntimeException('Invalid HTTPS URL.');
        return $base?rtrim($value,'/'):$value;
    }

    /** Only an already existing, explicitly designated and nonprivileged MCP account. */
    private static function nativeToken(string $user): string {
        global $auth,$conf;
        if(!($conf['useacl']??false)||!($conf['remote']??false)||!$auth||
            $user===''||$auth->cleanUser($user)!==$user) throw new RuntimeException('Enable ACL and Remote API and select an existing account.');
        $data=$auth->getUserData($user);
        $groups=$data['grps']??[];
        if(!$data||!is_array($groups)||!in_array('mcp',$groups,true)||auth_isadmin($user,$groups,true)||
            auth_ismanager($user,$groups,false,true)||!auth_isMember($conf['remoteuser']??'',$user,$groups)) {
            throw new RuntimeException('Account must be in mcp, allowed by Remote API, and not an admin or manager.');
        }
        return \dokuwiki\JWT::fromUser($user)->getToken();
    }

    /** Create a private directory only if parent is safely outside known web roots.
     * An admin must independently verify aliases and shared-folder access. */
    private static function privateDir(string $requested): string {
        if($requested===''||$requested[0]!=='/'||str_contains($requested,"\0")) throw new RuntimeException('Enter an absolute private directory.');
        $requested=rtrim($requested,'/');
        $parent=realpath(dirname($requested));
        $name=basename($requested);
        if(!$parent||!self::outsideWeb($parent)||!preg_match('/^[A-Za-z0-9._-]+$/D',$name)||in_array($name,['.','..'],true)) {
            throw new RuntimeException('Choose a directory below a private parent outside the web roots.');
        }
        $dir=$parent.'/'.$name;
        Storage::prepareEmptyDirectory($dir);
        if(!self::outsideWeb($dir)) throw new RuntimeException('Directory must be private (0700), writable by PHP, and outside web roots.');
        return $dir;
    }

    private static function writeNew(string $path,string $content): void {
        $f=@fopen($path,'x+b');
        if(!$f) throw new RuntimeException('Cannot create private configuration file.');
        try {
            if(!chmod($path,0600)||fwrite($f,$content)!==strlen($content)||!fflush($f)) throw new RuntimeException('Cannot write private configuration file.');
        } catch(\Throwable $e) {
            fclose($f); @unlink($path); throw $e;
        }
        fclose($f);
    }

    private static function configText(array $cfg): string {
        return "<?php\n// Managed by DokuWiki MCP OAuth. Do not publish.\nreturn ".var_export($cfg,true).";\n";
    }

    /** Returns the new client secret exactly once. No plaintext secret in persistent config. */
    public static function install(string $base,string $callback,string $user,string $requested): array {
        self::checkEnvironment();
        $pointer=DOKU_CONF.'mcpoauth.path';
        if(file_exists($pointer)||is_link($pointer)) throw new RuntimeException('Already configured. Existing configuration is not overwritten.');
        if(!is_writable(DOKU_CONF)) throw new RuntimeException('DokuWiki conf directory must be writable by PHP.');
        $base=self::httpsUrl($base,true);
        $callback=self::httpsUrl($callback);
        $portable=$requested===Storage::STATE;
        $previous=umask(0077);
        $created=[];
        try {
            $dir=$portable?Storage::prepare($base):self::privateDir($requested);
            $native=self::nativeToken($user);
            $secret=bin2hex(random_bytes(32));
            $cfg=[
                'issuer'=>$base.'/lib/plugins/mcpoauth',
                'resource'=>$base.'/lib/plugins/mcpoauth/mcp.php',
                'upstream'=>$base.'/lib/plugins/mcp/mcp.php',
                'user'=>$user,'upstream_token'=>$native,
                'client_id'=>'chatgpt-dokuwiki-'.bin2hex(random_bytes(6)),
                'client_secret_hash'=>password_hash($secret,PASSWORD_DEFAULT),
                'redirect_uri'=>$callback,'state_dir'=>$portable?Storage::STATE:$dir,
                'encryption_key'=>bin2hex(random_bytes(32)),
                'enable_writes'=>false,'write_pages'=>[],
            ];
            $key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>3072]);
            if(!$key||!openssl_pkey_export($key,$private)) throw new RuntimeException('RSA key generation failed.');
            $detail=openssl_pkey_get_details($key);
            if(!is_array($detail)||empty($detail['key'])) throw new RuntimeException('RSA public key generation failed.');
            foreach(['private.pem'=>$private,'public.pem'=>$detail['key'],'local.php'=>self::configText($cfg)] as $name=>$value) {
                self::writeNew($dir.'/'.$name,$value); $created[]=$dir.'/'.$name;
            }
            // Publish only after all private files exist. Never replace an existing pointer.
            self::writeNew($pointer,($portable?Storage::POINTER:$dir.'/local.php')."\n"); $created[]=$pointer;
            config();
            return ['client_id'=>$cfg['client_id'],'secret'=>$secret];
        } catch(\Throwable $e) {
            foreach(array_reverse($created) as $path) @unlink($path);
            if($portable&&isset($dir)&&is_dir($dir)) { @unlink($dir.'/'.Storage::GUARD); @unlink($dir.'/.htaccess'); @rmdir($dir); }
            throw $e;
        } finally {umask($previous);}
    }

    /** Change an existing managed config without replacing keys or native token. */
    public static function update(string $action,?string $callback=null,bool $writes=false,array $pages=[],?array $mediaIds=null,?array $fileHosts=null,?bool $publicHttps=null,?bool $mediaAclAll=null,?int $streamMib=null,?int $streamTimeout=null,?array $deletePages=null): ?string {
        self::checkEnvironment();
        $cfg=config();
        $dir=$cfg['state_dir'];
        $path=$dir.'/local.php';
        $raw=trim((string)file_get_contents(DOKU_CONF.'mcpoauth.path'));
        if(realpath(Storage::resolvePointer($raw))!==$path||is_link($path)) {
            throw new RuntimeException('Existing configuration is not managed at state_dir/local.php; retain manual administration.');
        }
        $lock=@fopen($dir.'/exchange.lock','c');
        if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)) {
            if(is_resource($lock)) fclose($lock);
            throw new RuntimeException('Token exchange in progress. Try again.');
        }
        $tmp=null;
        try {
            // Reload after obtaining the lock; no stale overwrite.
            $cfg=config();
            $store=new Store($cfg);
            if($action==='revoke') {$store->revokeBinding();return null;}
            $secret=null;
            if($action==='rotate') {
                $secret=bin2hex(random_bytes(32));
                $cfg['client_secret_hash']=password_hash($secret,PASSWORD_DEFAULT);
            } elseif($action==='save') {
                $cfg['redirect_uri']=self::httpsUrl($callback??'');
                if($pages!==['*']) {
                    foreach($pages as $page) {
                        if(!is_string($page)||$page===''||str_contains($page,'*')||cleanID($page)!==$page) throw new RuntimeException('Write allowlist must contain exact canonical wiki IDs.');
                    }
                }
                if($writes&&!$pages) throw new RuntimeException('Write mode requires an explicit page allowlist.');
                $cfg['enable_writes']=$writes;
                $cfg['write_pages']=array_values(array_unique($pages));
                $deletes=$deletePages??($cfg['delete_pages']??[]);
                if(!ToolPolicy::validDeletePages($deletes,$writes,$cfg['write_pages'])) throw new RuntimeException('Invalid page deletion policy.');
                if($deletes!==($cfg['delete_pages']??[])) $cfg['page_delete_epoch']=bin2hex(random_bytes(32));
                $cfg['delete_pages']=$deletes;
                if($mediaAclAll!==null && $mediaAclAll!==($cfg['media_write_acl_all']??false)) {
                    $cfg['media_write_acl_all']=$mediaAclAll;
                    $cfg['media_write_epoch']=bin2hex(random_bytes(32));
                }
                if($mediaIds!==null) {
                    if(count($mediaIds)>1000) throw new RuntimeException('Invalid media write allowlist.');
                    foreach($mediaIds as $id) {
                        if(!is_string($id)||!MediaMutation::allowedId($id)||cleanID($id)!==$id)
                            throw new RuntimeException('Invalid media write allowlist.');
                    }
                    $mediaIds=array_values(array_unique($mediaIds));
                    if($mediaIds!==($cfg['media_write_ids']??[])) {
                        $cfg['media_write_ids']=$mediaIds;
                        $cfg['media_write_epoch']=bin2hex(random_bytes(32));
                    }
                }
                if(MediaMutation::destinationsConfigured($cfg)&&!MediaGuard::available()) throw new RuntimeException('Media request guard is not prepared.');
                if($fileHosts!==null) {
                    if(count($fileHosts)>10) throw new RuntimeException('Invalid media file host policy.');
                    foreach($fileHosts as $host) if(!is_string($host)||!FileImport::validHost($host))
                        throw new RuntimeException('Invalid media file host policy.');
                    $fileHosts=array_values(array_unique($fileHosts));
                    if($fileHosts&&!MediaMutation::destinationsConfigured($cfg)) throw new RuntimeException('File imports require media write IDs.');
                    if($fileHosts!==($cfg['media_file_hosts']??[])) {
                        $cfg['media_file_hosts']=$fileHosts;
                        $cfg['media_write_epoch']=bin2hex(random_bytes(32));
                    }
                }
                if($publicHttps!==null && $publicHttps!==($cfg['media_file_public_https']??false)) {
                    $cfg['media_file_public_https']=$publicHttps;
                    $cfg['media_write_epoch']=bin2hex(random_bytes(32));
                }
                if(($cfg['media_file_public_https']??false) && !MediaMutation::destinationsConfigured($cfg)) {
                    if($publicHttps===true) throw new RuntimeException('File imports require media write IDs.');
                    $cfg['media_file_public_https']=false;
                    $cfg['media_write_epoch']=bin2hex(random_bytes(32));
                }
                $mib=$streamMib??($cfg['media_stream_mib']??0);
                $timeout=$streamTimeout??($cfg['media_stream_timeout']??StreamMedia::DEFAULT_TIMEOUT);
                if(!StreamMedia::validSettings($mib,$timeout)) throw new RuntimeException('Invalid streaming media settings.');
                if($mib!==($cfg['media_stream_mib']??0)||$timeout!==($cfg['media_stream_timeout']??StreamMedia::DEFAULT_TIMEOUT))
                    $cfg['media_write_epoch']=bin2hex(random_bytes(32));
                $cfg['media_stream_mib']=$mib;$cfg['media_stream_timeout']=$timeout;
                if(!MediaMutation::destinationsConfigured($cfg)) $cfg['media_file_hosts']=[];
                if(FileImport::enabled($cfg)&&!MediaGuard::available()) throw new RuntimeException('Media request guard is not prepared.');
            } else throw new RuntimeException('Unknown setup action.');
            // Permanently revoke old binding before changing configuration. Failure is fail-closed.
            $store->revokeBinding();
            $tmp=$dir.'/config-'.bin2hex(random_bytes(12)).'.tmp';
            if($raw===Storage::POINTER) $cfg['state_dir']=Storage::STATE;
            self::writeNew($tmp,self::configText($cfg));
            if(!rename($tmp,$path)) throw new RuntimeException('Cannot replace private configuration.');
            if(function_exists('opcache_invalidate')) @opcache_invalidate($path,true);
            $tmp=null;
            return $secret;
        } finally {
            if($tmp!==null) @unlink($tmp);
            flock($lock,LOCK_UN); fclose($lock);
        }
    }
}
