<?php
declare(strict_types=1);

use dokuwiki\Extension\AdminPlugin;
use DokuWikiMcpOAuth\Setup;
use function DokuWikiMcpOAuth\config;

if(!defined('DOKU_INC')) die();

class admin_plugin_mcpoauth extends AdminPlugin
{
    private ?string $message=null;
    private ?string $newSecret=null;
    private bool $success=false;

    public function getMenuText($language) {return 'MCP OAuth';}
    public function forAdminOnly() {return true;}

    private function adminSession(): bool {
        // doku.php closes the authenticated session before dispatching admin actions.
        return auth_isadmin()&&session_id()!==''&&
            !empty($_SESSION[DOKU_COOKIE]['auth']['user'])&&
            ($_SESSION[DOKU_COOKIE]['auth']['user']===($_SERVER['REMOTE_USER']??null))&&
            !isset($_SESSION[DOKU_COOKIE]['auth']['token'])&&
            !isset($_SERVER['HTTP_AUTHORIZATION'])&&!isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])&&
            !isset($_SERVER['HTTP_X_DOKUWIKI_TOKEN'])&&!isset($_SERVER['PHP_AUTH_USER']);
    }
    private function t(string $key): string {return $this->getLang($key);}
    private function e(string $key): string {return self::esc($this->t($key));}
    private function error(Throwable $e,string $fallback): string {
        if(get_class($e)!==RuntimeException::class) return $this->t($fallback);
        $message=$e->getMessage();
        if(preg_match('/^Missing PHP extension: ([a-z_]+)$/D',$message,$m)) return sprintf($this->t('error_extension'),$m[1]);
        $keys = [
            'Confirm that storage is inaccessible through all web aliases and accessible only to PHP/admin.'=>'confirm_storage',
            'Confirm token revocation and configuration change.'=>'confirm_change',
            'Unknown action.'=>'unknown',
            'Install the release ZIP including vendor.'=>'error_vendor',
            'PHP 8.4+ is required.'=>'error_php',
            'Install and enable the original MCP plugin first.'=>'error_original',
            'Invalid HTTPS URL.'=>'error_url',
            'Enable ACL and Remote API and select an existing account.'=>'error_account',
            'Account must be in mcp, allowed by Remote API, and not an admin or manager.'=>'error_account_role',
            'Enter an absolute private directory.'=>'error_absolute',
            'Choose a directory below a private parent outside the web roots.'=>'error_parent',
            'Cannot create private directory. Use DSM File Station to grant access.'=>'error_mkdir',
            'Directory must be private (0700), writable by PHP, and outside web roots.'=>'error_dir',
            'Choose an empty private directory; existing data is not overwritten.'=>'error_empty',
            'Cannot create private configuration file.'=>'error_config_create',
            'Cannot write private configuration file.'=>'error_config_write',
            'Already configured. Existing configuration is not overwritten.'=>'error_existing',
            'DokuWiki conf directory must be writable by PHP.'=>'error_conf',
            'RSA key generation failed.'=>'error_rsa',
            'RSA public key generation failed.'=>'error_rsa_public',
            'Existing configuration is not managed at state_dir/local.php; retain manual administration.'=>'error_managed',
            'Token exchange in progress. Try again.'=>'error_lock',
            'Write allowlist must contain exact canonical wiki IDs.'=>'error_allowlist',
            'Write mode requires an explicit page allowlist.'=>'error_allowlist_empty',
            'Unknown setup action.'=>'error_action',
            'Cannot replace private configuration.'=>'error_replace',
            'DokuWiki data directory unavailable.'=>'error_data',
            'Custom in-web-root data directories are not supported.'=>'error_custom_data',
            'Portable storage must not be a symlink.'=>'error_symlink',
            'Storage HTTP protection check failed; verify TLS, DNS and proxy access.'=>'error_http',
            'Storage is not HTTP-protected. Deny all access to DokuWiki data before continuing.'=>'error_protected',
            'Cannot create private storage file.'=>'error_file_create',
            'Cannot write private storage file.'=>'error_file_write',
            'Portable data directory must be writable and mode 0700.'=>'error_portable_dir',
            'Portable storage directory must be empty; existing files are not overwritten.'=>'error_portable_empty',
            'Storage check did not reach this wiki instance.'=>'error_instance',
            'Portable storage guard missing.'=>'error_guard',
        ];
        return isset($keys[$message])?$this->t($keys[$message]):$this->t($fallback);
    }
    private function load(): void {
        if(!is_file(__DIR__.'/vendor/autoload.php')) throw new RuntimeException('Install the release ZIP including vendor.');
        require_once __DIR__.'/vendor/autoload.php';
        require_once __DIR__.'/src/bootstrap.php';
        require_once __DIR__.'/src/OAuth.php';
        require_once __DIR__.'/src/Setup.php';
    }
    private static function field(string $name): string {
        $v=$_POST[$name]??'';
        return is_string($v)?trim($v):'';
    }

    public function handle() {
        if(!$this->adminSession()) return;
        // Never allow an admin page containing a newly generated secret to be cached.
        header('Cache-Control: no-store, private, max-age=0');
        header('Referrer-Policy: no-referrer');
        header('X-Frame-Options: DENY');
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!isset($_POST['mcpoauth_action'])) return;
        $token=self::field('sectok');
        if($token===''||!checkSecurityToken($token)) {
            $this->message=$this->t('csrf');return;
        }
        try {
            $this->load();
            $action=self::field('mcpoauth_action');
            if($action==='install') {
                if(self::field('private_confirm')!=='yes') throw new RuntimeException('Confirm that storage is inaccessible through all web aliases and accessible only to PHP/admin.');
                $r=Setup::install(self::field('base_url'),self::field('callback'),self::field('mcp_user'),self::field('private_dir'));
                $this->newSecret=$r['secret'];
                $this->message=$this->t('created');
            } elseif(in_array($action,['rotate','revoke','save'],true)) {
                if(self::field('change_confirm')!=='yes') throw new RuntimeException('Confirm token revocation and configuration change.');
                $writes=self::field('enable_writes')==='yes';
                $pages=preg_split('/\R/u',self::field('write_pages'),-1,PREG_SPLIT_NO_EMPTY)?:[];
                $pages=array_values(array_filter(array_map('trim',$pages),fn($p)=>$p!==''));
                $this->newSecret=Setup::update($action,self::field('callback'),$writes,$pages);
                $this->message=$this->t('completed');
            } else throw new RuntimeException('Unknown action.');
            $this->success=true;
        } catch(Throwable $e) {
            // Known Setup validation messages contain no credentials. Unexpected exceptions are generic.
            $this->message=$this->error($e,'setup_failed');
        }
    }

    private static function esc(string $s): string {return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
    private function formStart(): void {
        global $ID;
        echo '<form method="post" autocomplete="off" action="'.self::esc(wl($ID)).'">';
        formSecurityToken();
        echo '<input type="hidden" name="do" value="admin"><input type="hidden" name="page" value="mcpoauth">';
    }
    private function input(string $name,string $label,string $value='',string $type='text'): void {
        echo '<p><label>'.self::esc($label).'<br><input class="edit" type="'.self::esc($type).'" name="'.self::esc($name).'" value="'.self::esc($value).'" size="65" required></label></p>';
    }
    private function button(string $action,string $label): void {
        echo '<button type="submit" class="button" name="mcpoauth_action" value="'.self::esc($action).'">'.self::esc($label).'</button> ';
    }

    public function html() {
        global $conf;
        if(!$this->adminSession()) {echo '<p>'.$this->e('admin_required').'</p>';return;}
        echo '<h1><img src="'.self::esc(DOKU_BASE.'lib/plugins/mcpoauth/logo.svg').'" alt="" width="40" height="40" style="vertical-align:middle"> DokuWiki MCP OAuth</h1><p>'.$this->e('release').' · <a href="https://github.com/Boym323/dokuwiki-mcp-oauth">'.$this->e('documentation').'</a></p><p>'.$this->e('intro').'</p>';
        if($this->message!==null) echo '<p role="status">'.($this->success?'✓ ':'✗ ').self::esc($this->message).'</p>';
        try {$this->load();Setup::checkEnvironment();}
        catch(Throwable $e) {echo '<p>'.self::esc($this->error($e,'environment_failed')).'</p>';return;}
        echo '<p>'.$this->e('environment_ok').'</p>';
        if(!file_exists(DOKU_CONF.'mcpoauth.path')&&!is_link(DOKU_CONF.'mcpoauth.path')) {
            echo '<h2>'.$this->e('initial').'</h2><p>'.$this->e('initial_help').'</p>';
            $base='';
            if(is_string($conf['baseurl']??null)&&str_starts_with($conf['baseurl'],'https://')) {
                $base=rtrim($conf['baseurl'],'/').rtrim($conf['basedir']??'','/');
            }
            $this->formStart();
            $this->input('base_url',$this->t('base'),$base,'url');
            $this->input('callback',$this->t('callback'),'','url');
            $this->input('mcp_user',$this->t('user'),'mcp_agent');
            $this->input('private_dir',$this->t('storage'),'@data/mcpoauth');
            echo '<p><strong>'.$this->e('portable').'</strong> '.$this->e('portable_help').'</p>';
            echo '<p><label><input type="checkbox" name="private_confirm" value="yes" required> '.$this->e('storage_check').'</label></p>';
            $this->button('install',$this->t('generate'));echo '</form>';
            echo '<p>'.$this->e('folder_help').'</p>';
            return;
        }
        try {$c=config();}
        catch(Throwable) {echo '<p>'.$this->e('invalid_config').'</p>';return;}
        echo '<h2>'.$this->e('connection').'</h2><dl>';
        foreach(['resource'=>$this->t('resource'),'issuer'=>$this->t('issuer'),'client_id'=>$this->t('client_id'),'redirect_uri'=>$this->t('callback_label'),'user'=>$this->t('wiki_account')] as $key=>$label) {
            echo '<dt>'.self::esc($label).'</dt><dd><code>'.self::esc($c[$key]).'</code></dd>';
        }
        foreach(['authorize'=>$this->t('authorize'),'token'=>$this->t('token')] as $action=>$label) {
            echo '<dt>'.self::esc($label).'</dt><dd><code>'.self::esc($c['issuer'].'/oauth.php?action='.$action).'</code></dd>';
        }
        echo '<dt>'.$this->e('scopes').'</dt><dd><code>'.($c['enable_writes']?'wiki:read wiki:write':'wiki:read').'</code></dd></dl>';
        if($this->newSecret!==null) {
            echo '<p><strong>'.$this->e('new_secret').'</strong></p><p><code id="mcpoauth-new-secret">'.self::esc($this->newSecret).'</code></p>';
        } else echo '<p>'.$this->e('secret_hidden').'</p>';
        echo '<p>'.$this->e('method').'</p>';
        echo '<h2>'.$this->e('config').'</h2><p>'.$this->e('config_help').'</p>';
        $this->formStart();
        $this->input('callback',$this->t('callback'),$c['redirect_uri'],'url');
        echo '<p><label><input type="checkbox" name="enable_writes" value="yes"'.($c['enable_writes']?' checked':'').'> '.$this->e('enable_writes').'</label></p>';
        echo '<p><label>'.$this->e('pages').'<br><textarea name="write_pages" rows="4" cols="55">'.self::esc(implode("\n",$c['write_pages'])).'</textarea></label></p>';
        echo '<p><label><input type="checkbox" name="change_confirm" value="yes" required> '.$this->e('revoke_confirm').'</label></p>';
        $this->button('save',$this->t('save'));$this->button('rotate',$this->t('rotate'));$this->button('revoke',$this->t('revoke'));echo '</form>';
        echo '<h2>'.$this->e('diagnostics').'</h2><p>'.$this->e('storage_ok').'</p>';
        try {
            $jwt=\dokuwiki\JWT::validate($c['upstream_token']);
            echo '<p>'.$this->e('native').' '.($jwt->getUser()===$c['user']?$this->e('native_valid'):$this->e('native_mismatch')).'</p>';
        } catch(Throwable) {echo '<p>'.$this->e('native_invalid').'</p>';}
        echo '<p>'.$this->e('diagnostics_help').'</p>';
    }
}
