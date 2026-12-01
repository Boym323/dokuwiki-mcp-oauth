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
            $this->message='CSRF validation failed.';return;
        }
        try {
            $this->load();
            $action=self::field('mcpoauth_action');
            if($action==='install') {
                if(self::field('private_confirm')!=='yes') throw new RuntimeException('Confirm that storage is inaccessible through all web aliases and accessible only to PHP/admin.');
                $r=Setup::install(self::field('base_url'),self::field('callback'),self::field('mcp_user'),self::field('private_dir'));
                $this->newSecret=$r['secret'];
                $this->message='OAuth configuration created. Copy the client secret now; it will not be shown again.';
            } elseif(in_array($action,['rotate','revoke','save'],true)) {
                if(self::field('change_confirm')!=='yes') throw new RuntimeException('Confirm token revocation and configuration change.');
                $writes=self::field('enable_writes')==='yes';
                $pages=preg_split('/\R/u',self::field('write_pages'),-1,PREG_SPLIT_NO_EMPTY)?:[];
                $pages=array_values(array_filter(array_map('trim',$pages),fn($p)=>$p!==''));
                $this->newSecret=Setup::update($action,self::field('callback'),$writes,$pages);
                $this->message='Operation completed. Reconnect ChatGPT if necessary.';
            } else throw new RuntimeException('Unknown action.');
            $this->success=true;
        } catch(Throwable $e) {
            // Known Setup validation messages contain no credentials. Unexpected exceptions are generic.
            $this->message=get_class($e)===RuntimeException::class?$e->getMessage():'Setup failed. Check PHP configuration and permissions.';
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
        if(!$this->adminSession()) {echo '<p>Administrator browser login required.</p>';return;}
        echo '<h1>DokuWiki MCP OAuth</h1><p>Direct HTTPS OAuth connection. No tunnel. Read-only by default.</p>';
        if($this->message!==null) echo '<p role="status">'.($this->success?'✓ ':'✗ ').self::esc($this->message).'</p>';
        try {$this->load();Setup::checkEnvironment();}
        catch(Throwable $e) {echo '<p>'.self::esc(get_class($e)===RuntimeException::class?$e->getMessage():'PHP environment check failed.').'</p>';return;}
        echo '<p>PHP extensions and original MCP plugin: OK.</p>';
        if(!file_exists(DOKU_CONF.'mcpoauth.path')&&!is_link(DOKU_CONF.'mcpoauth.path')) {
            echo '<h2>Initial setup</h2><p>Enter the exact callback shown by ChatGPT. The existing MCP user must be non-admin, in group mcp and allowed by Remote API. Its existing native token is reused or created by DokuWiki.</p>';
            $base='';
            if(is_string($conf['baseurl']??null)&&str_starts_with($conf['baseurl'],'https://')) {
                $base=rtrim($conf['baseurl'],'/').rtrim($conf['basedir']??'','/');
            }
            $this->formStart();
            $this->input('base_url','Public wiki base URL (HTTPS)',$base,'url');
            $this->input('callback','Exact ChatGPT OAuth callback','','url');
            $this->input('mcp_user','Existing MCP account','mcp_agent');
            $this->input('private_dir','Storage path (@data/mcpoauth for portable DokuWiki data storage, or an external absolute path)','@data/mcpoauth');
            echo '<p><strong>Portable storage:</strong> deny all HTTP access to DokuWiki data (including aliases) in your web server before setup. Non-secret probes must pass before any keys are created. Migration requires the same protection on the new host before copying private data.</p>';
            echo '<p><label><input type="checkbox" name="private_confirm" value="yes" required> I verified that storage is inaccessible through all web aliases/shared folders, writable by PHP, and the entire data directory is HTTP-denied if using portable mode.</label></p>';
            $this->button('install','Generate keys and configure OAuth');echo '</form>';
            echo '<p>If PHP cannot create a private directory, use DSM File Station to create an empty private folder with appropriate permissions. Never use a publicly served directory.</p>';
            return;
        }
        try {$c=config();}
        catch(Throwable) {echo '<p>Existing configuration is invalid or inaccessible. No files have been overwritten. Review the installation guide.</p>';return;}
        echo '<h2>Connection details</h2><dl>';
        foreach(['resource'=>'MCP server URL','issuer'=>'Issuer','client_id'=>'Client ID','redirect_uri'=>'Callback','user'=>'Wiki account'] as $key=>$label) {
            echo '<dt>'.self::esc($label).'</dt><dd><code>'.self::esc($c[$key]).'</code></dd>';
        }
        foreach(['authorize'=>'Authorization URL','token'=>'Token URL'] as $action=>$label) {
            echo '<dt>'.self::esc($label).'</dt><dd><code>'.self::esc($c['issuer'].'/oauth.php?action='.$action).'</code></dd>';
        }
        echo '<dt>Scopes</dt><dd><code>'.($c['enable_writes']?'wiki:read wiki:write':'wiki:read').'</code></dd></dl>';
        if($this->newSecret!==null) {
            echo '<p><strong>New client secret — shown once. Copy to your password manager and ChatGPT.</strong></p><p><code id="mcpoauth-new-secret">'.self::esc($this->newSecret).'</code></p>';
        } else echo '<p>Client secret is not stored in readable form. Rotate to generate a replacement.</p>';
        echo '<p>OAuth method: client_secret_basic (or client_secret_post), PKCE S256, OIDC disabled.</p>';
        echo '<h2>Configuration and revocation</h2><p>Changes revoke the current tokens. Enable writes only after a successful isolated test and review; existing wiki ACL still applies.</p>';
        $this->formStart();
        $this->input('callback','Exact ChatGPT OAuth callback',$c['redirect_uri'],'url');
        echo '<p><label><input type="checkbox" name="enable_writes" value="yes"'.($c['enable_writes']?' checked':'').'> Enable restricted writes</label></p>';
        echo '<p><label>Exact write page IDs (one per line)<br><textarea name="write_pages" rows="4" cols="55">'.self::esc(implode("\n",$c['write_pages'])).'</textarea></label></p>';
        echo '<p><label><input type="checkbox" name="change_confirm" value="yes" required> I understand that this operation revokes current OAuth tokens.</label></p>';
        $this->button('save','Save configuration');$this->button('rotate','Rotate client secret');$this->button('revoke','Revoke all current tokens');echo '</form>';
        echo '<h2>Local diagnostics</h2><p>Private configuration, key permissions and storage checks: OK.</p>';
        try {
            $jwt=\dokuwiki\JWT::validate($c['upstream_token']);
            echo '<p>Native token: '.($jwt->getUser()===$c['user']?'valid for configured user':'identity mismatch').'</p>';
        } catch(Throwable) {echo '<p>Native token invalid. Review the original MCP account.</p>';}
        echo '<p>Public reverse proxy, TLS, well-known metadata, effective ACL and ChatGPT authorization still need an end-to-end check.</p>';
    }
}
