<?php
declare(strict_types=1);

use dokuwiki\Extension\AdminPlugin;
use DokuWikiMcpOAuth\{Setup,Updater,UpdateLock,UpdateException,MediaGuard,MediaMutation,StreamMedia,MimeConfig,MimeConfigException};
use function DokuWikiMcpOAuth\config;

if(!defined('DOKU_INC')) die();
require_once __DIR__.'/src/UpdateLock.php';
require_once __DIR__.'/src/Updater.php';

class admin_plugin_mcpoauth extends AdminPlugin
{
    private ?string $message=null;
    private ?string $newSecret=null;
    private bool $success=false;
    private bool $updateChecked=false;
    private bool $codeChanged=false;
    private ?array $mimePlan=null;
    private ?array $mimeResult=null;
    private ?array $mimeManual=null;
    private ?array $updateInfo=null;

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
        if($e instanceof MimeConfigException) {
            $localized=$this->t($e->getMessage());
            return $localized!==''?$localized:$this->t('mime_write_failed');
        }
        if($e instanceof UpdateException) {
            $localized=$this->t($e->getMessage());
            return $localized!==''?$localized:$this->t('update_failed');
        }
        if(get_class($e)!==RuntimeException::class) return $this->t($fallback);
        $message=$e->getMessage();
        if(preg_match('/^Missing PHP extension: ([a-z_]+)$/D',$message,$m)) return sprintf($this->t('error_extension'),$m[1]);
        $keys = [
            'Update lock unavailable.'=>'update_busy',
            'Update recovery required.'=>'update_recovery',
            'Cannot create maintenance marker.'=>'update_backup',
            'Cannot clear maintenance marker.'=>'update_recovery',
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
            'Cannot create storage directory. Check PHP write access to its parent.'=>'error_storage_create',
            'Cannot inspect storage directory. Check PHP access.'=>'error_storage_inspect',
            'Cannot set storage permissions to 0700. Check PHP ownership or hosting ACL.'=>'error_storage_chmod',
            'Portable data directory must be writable and mode 0700.'=>'error_portable_dir',
            'Portable storage directory must be empty; existing files are not overwritten.'=>'error_portable_empty',
            'Storage check did not reach this wiki instance.'=>'error_instance',
            'Portable storage guard missing.'=>'error_guard',
            'Media request guard is not prepared.'=>'media_guard_missing',
            'File imports require media write IDs.'=>'error_media_ids_required',
            'Invalid media write allowlist.'=>'error_media_ids',
            'Invalid media file host policy.'=>'error_media_hosts',
            'Invalid attachment origin mode.'=>'error_media_mode',
            'Disable media writes before preparing guard.'=>'error_media_disable_first',
            'Cannot create media guard file.'=>'error_media_create',
            'Cannot secure media guard file.'=>'error_media_permissions',
            'Invalid media guard file.'=>'error_media_guard_invalid',
             'Invalid streaming media settings.'=>'error_stream_settings',
            'Media guard preparation required.'=>'error_media_prepare_first',
            'Media guard activation busy.'=>'error_media_busy',
            'Cannot activate media guard.'=>'error_media_activate',
            'Confirm media guard preparation.'=>'error_media_confirm',
            'Confirm all PHP workers have been drained and restarted.'=>'error_media_restart',
            'Finish media guard activation before updating or rolling back.'=>'error_media_finish_first',
        ];
        return isset($keys[$message])?$this->t($keys[$message]):$this->t($fallback);
    }
    private function load(): void {
        if(!is_file(__DIR__.'/vendor/autoload.php')) throw new RuntimeException('Install the release ZIP including vendor.');
        require_once __DIR__.'/vendor/autoload.php';
        require_once __DIR__.'/src/bootstrap.php';
        require_once __DIR__.'/src/OAuth.php';
        require_once __DIR__.'/src/Setup.php';
        require_once __DIR__.'/src/Upstream.php';
        require_once __DIR__.'/src/MimeConfig.php';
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
            $action=self::field('mcpoauth_action');
            $updateAction=in_array($action,['update_check','update_check_tag','update_apply','update_rollback'],true);
            UpdateLock::acquire(in_array($action,['update_apply','update_rollback','media_prepare','media_activate','mime_apply'],true),$updateAction);
            if(in_array($action,['update_check','update_check_tag'],true)) {
                $requested=$action==='update_check_tag'?self::field('update_tag'):null;
                $this->updateInfo=Updater::check($requested);
                $this->updateChecked=true;
                $this->message=$this->t('update_checked');
            } elseif(in_array($action,['update_apply','update_rollback'],true)) {
                if(self::field('update_confirm')!=='yes') throw new UpdateException('update_confirm_required');
                $this->load();
                $cfg=config();
                if(MediaGuard::pending()) throw new RuntimeException('Finish media guard activation before updating or rolling back.');
                if($action==='update_apply') {
                    if(UpdateLock::pending()) throw new UpdateException('update_recovery');
                    Updater::install($cfg,self::field('update_version'),self::field('update_fingerprint'));
                    $this->message=$this->t('update_installed');
                    $this->codeChanged=true;
                } else {
                    Updater::rollback($cfg);
                    $this->message=$this->t('update_rolled_back');
                    $this->codeChanged=true;
                }
            } elseif($action==='install') {
                $this->load();
                if(self::field('private_confirm')!=='yes') throw new RuntimeException('Confirm that storage is inaccessible through all web aliases and accessible only to PHP/admin.');
                $r=Setup::install(self::field('base_url'),self::field('callback'),self::field('mcp_user'),self::field('private_dir'));
                $this->newSecret=$r['secret'];
                $this->message=$this->t('created');
            } elseif(in_array($action,['media_prepare','media_activate'],true)) {
                $this->load();
                Setup::checkEnvironment();
                $cfg=config();
                if($action==='media_prepare') {
                    if(self::field('media_prepare_confirm')!=='yes') throw new RuntimeException('Confirm media guard preparation.');
                    MediaGuard::prepare($cfg);
                    $this->message=$this->t(MediaGuard::available()?'media_guard_ready':'media_prepared');
                } else {
                    if(self::field('media_restart_confirm')!=='yes') throw new RuntimeException('Confirm all PHP workers have been drained and restarted.');
                    MediaGuard::activate($cfg);
                    $this->message=$this->t('media_activated');
                }
            } elseif(in_array($action,['mime_preview','mime_preview_all','mime_apply','mime_manual','mime_manual_all'],true)) {
                $this->load();Setup::checkEnvironment();$cfg=config();
                $selected=$_POST['mime_exts']??[];
                if(!is_array($selected)) throw new MimeConfigException('mime_select');
                if($action==='mime_apply') {
                    if(self::field('mime_confirm')!=='yes') throw new MimeConfigException('mime_confirm_required');
                    $this->mimeResult=MimeConfig::apply($cfg,$selected,self::field('mime_fingerprint'));
                    $this->message=$this->t('mime_saved');
                } elseif(in_array($action,['mime_manual','mime_manual_all'],true)) {
                    $this->mimeManual=MimeConfig::manualPlan($selected,$action==='mime_manual_all');
                    $this->message=$this->t('mime_manual_ready');
                } else {
                    $plan=MimeConfig::plan($selected,$action==='mime_preview_all');
                    // Keep only the presentation data, not raw configuration bytes.
                    $this->mimePlan=['changes'=>$plan['changes'],'fingerprint'=>$plan['fingerprint']];
                    $this->message=$this->t('mime_preview_ready');
                }
            } elseif($action==='monitor_retention') {
                $this->load();$cfg=config();
                $value=self::field('monitor_retention');
                if(!preg_match('/^(0|[1-9][0-9]?)$/D',$value)||(int)$value>90) throw new RuntimeException('Invalid monitoring retention');
                \DokuWikiMcpOAuth\Monitoring::setRetention($cfg,(int)$value);
                $this->message=$this->t('monitor_saved');
            } elseif(in_array($action,['rotate','revoke','save'],true)) {
                $this->load();
                if(self::field('change_confirm')!=='yes') throw new RuntimeException('Confirm token revocation and configuration change.');
                if($action==='rotate'||$action==='revoke') {
                    $this->newSecret=Setup::update($action);
                    $this->message=$this->t($action==='rotate'?'rotate_completed':'revoke_completed');
                    $this->success=true;return;
                }
                $writes=self::field('enable_writes')==='yes';
                $pages=preg_split('/\R/u',self::field('write_pages'),-1,PREG_SPLIT_NO_EMPTY)?:[];
                $pages=array_values(array_filter(array_map('trim',$pages),fn($p)=>$p!==''));
                $deletePages=preg_split('/\R/u',self::field('delete_pages'),-1,PREG_SPLIT_NO_EMPTY)?:[];
                $deletePages=array_values(array_filter(array_map('trim',$deletePages),fn($p)=>$p!==''));
                $mediaIds=preg_split('/\R/u',self::field('media_write_ids'),-1,PREG_SPLIT_NO_EMPTY)?:[];
                $mediaIds=array_values(array_filter(array_map('trim',$mediaIds),fn($p)=>$p!==''));
                $fileHosts=preg_split('/\R/u',self::field('media_file_hosts'),-1,PREG_SPLIT_NO_EMPTY)?:[];
                $fileHosts=array_values(array_filter(array_map('trim',$fileHosts),fn($p)=>$p!==''));
                $mode=self::field('media_file_mode');
                if(!in_array($mode,['','exact','public'],true)) throw new RuntimeException('Invalid attachment origin mode.');
                $mib=self::field('media_stream_mib');$seconds=self::field('media_stream_timeout');
                if(($mib!==''&&!preg_match('/^\d{1,3}$/D',$mib))||
                   ($seconds!==''&&!preg_match('/^\d{1,3}$/D',$seconds)))
                    throw new RuntimeException('Invalid streaming media settings.');
                $this->newSecret=Setup::update($action,self::field('callback'),$writes,$pages,$mediaIds,$fileHosts,$mode==='public',self::field('media_write_acl_all')==='yes',
                    $mib===''?null:(int)$mib,$seconds===''?null:(int)$seconds,$deletePages);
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

    private function overview(array $c): void {
        $pages=!$c['enable_writes']?'state_off':($c['write_pages']===['*']?'state_acl':'state_exact');
        $media=!MediaMutation::destinationsConfigured($c)?'state_off':(($c['media_write_acl_all']??false)?'state_acl':'state_exact');
        $guard=MediaGuard::available();
        $mediaEnabled=$guard&&MediaMutation::destinationsConfigured($c);
        $source=\DokuWikiMcpOAuth\FileImport::enabled($c);
        echo '<h2 id="mcpoauth-overview">'.$this->e('overview').'</h2><p>'.$this->e('overview_help').'</p>';
        echo '<nav aria-label="'. $this->e('sections').'"><ul>';
        echo '<li><a href="#mcpoauth-overview">'.$this->e('nav_overview').'</a></li>';
        foreach(['updates'=>'nav_updates','connection'=>'nav_connection','guard'=>'nav_guard','config'=>'nav_config','mime'=>'nav_mime','tokens'=>'nav_tokens','diagnostics'=>'nav_diagnostics'] as $id=>$key)
            echo '<li><a href="#mcpoauth-'.self::esc($id).'">'.$this->e($key).'</a></li>';
        echo '<li id="mcpoauth-all"><a href="#mcpoauth-all" data-mcp-all>'.$this->e('nav_all').'</a></li></ul></nav><div class="mcp-grid">';
        $rows=[
            'page_settings'=>$this->t($pages),
            'media_settings'=>$this->t($media).($media!=='state_off'&&!$guard?' – '.$this->t('state_blocked'):''),
            'import_settings'=>$this->t(!$mediaEnabled||!$source?'state_off':(($c['media_file_public_https']??false)?'state_public':'state_hosts')),
            'media_guard'=>$this->t($guard?'state_ready':'state_blocked'),
            'limit_import'=>sprintf('%d MiB / %d MiB',(int)(MediaMutation::LEGACY_LIMIT/1048576),(int)(MediaMutation::transferLimit('fixture:file.pdf')/1048576)),
            'limit_stream'=>($c['media_stream_mib']??0)>0?(string)$c['media_stream_mib'].' MiB':$this->t('state_off'),
            'limit_inline'=>'64 KiB',
            'limit_export'=>sprintf('%d MiB',(int)(\DokuWikiMcpOAuth\Upstream::MEDIA_EXPORT_LIMIT/1048576)),
        ];
        $formats=\DokuWikiMcpOAuth\MediaFormats::nativeReady();
        $rows['mime_title']=count($formats).' / '.count(\DokuWikiMcpOAuth\MediaFormats::extensions());
        foreach($rows as $key=>$value) echo '<div class="mcp-stat"><span>'.$this->e($key).'</span><strong>'.self::esc($value).'</strong></div>';
        echo '</div><p class="mcp-note">'.$this->e('limit_help').'</p>';
    }
    private function monitoringPanel(array $c): void {
        echo '<h3>'.$this->e('monitor_title').'</h3><p>'.$this->e('monitor_help').'</p>';
        try {$s=\DokuWikiMcpOAuth\Monitoring::summary($c);}
        catch(Throwable) {echo '<p>'.$this->e('monitor_unavailable').'</p>';return;}
        $this->formStart();
        echo '<p><label>'.$this->e('monitor_retention').' <input type="number" min="0" max="90" step="1" name="monitor_retention" value="'.self::esc((string)$s['retention']).'" required></label></p><p>'.$this->e('monitor_retention_help').'</p>';
        $this->button('monitor_retention',$this->t('monitor_save'));echo '</form>';
        if(!$s['retention']) {echo '<p>'.$this->e('monitor_disabled').'</p>';return;}
        echo '<p>'.self::esc(sprintf($this->t('monitor_window'),$s['days'],$s['retention'])).'</p><dl>';
        foreach(['count','errors','guard_busy','in','out','media_in','media_out','guard_hits','native_count','native_busy','native_max_wait','native_hold','max_ms','full_days'] as $key)
            echo '<dt>'.$this->e('monitor_'.$key).'</dt><dd>'.self::esc((string)$s[$key]).'</dd>';
        echo '<dt>'.$this->e('monitor_avg').'</dt><dd>'.self::esc($s['count']?number_format($s['ms']/$s['count'],1):'0').'</dd>';
        echo '<dt>'.$this->e('monitor_native_avg').'</dt><dd>'.self::esc($s['native_count']?number_format($s['native_wait']/$s['native_count'],1):'0').'</dd></dl>';
        echo '<table class="inline"><thead><tr><th>'.$this->e('monitor_operation').'</th><th>'.$this->e('monitor_count').'</th></tr></thead><tbody>';
        foreach($s['tools'] as $name=>$count) echo '<tr><td>'.self::esc($name).'</td><td>'.self::esc((string)$count).'</td></tr>';
        echo '</tbody></table><h4>'.$this->e('monitor_security_title').'</h4><dl>';
        foreach($s['security'] as $name=>$count) echo '<dt>'.$this->e('monitor_'.$name).'</dt><dd>'.self::esc((string)$count).'</dd>';
        echo '<dt>'.$this->e('monitor_security_full_days').'</dt><dd>'.self::esc((string)$s['security_full_days']).'</dd></dl>';
    }
    private function mimePanel(): void {
        echo '<h2 id="mcpoauth-mime">'.$this->e('mime_title').'</h2><p>'.$this->e('mime_scope_warning').'</p>';
        try {$rows=MimeConfig::report();}
        catch(Throwable $e) {echo '<p role="alert">'.self::esc($this->error($e,'mime_write_failed')).'</p>';return;}
        $ready=count(array_filter($rows,fn($row)=>$row['ready']));
        echo '<div class="mcp-progress"><strong>'.self::esc(sprintf($this->t('mime_count'),$ready,count($rows))).'</strong><progress value="'.$ready.'" max="'.count($rows).'" aria-label="'.$this->e('mime_title').'"></progress></div>';
        $diag=MimeConfig::diagnostics();
        echo '<details class="mcp-diagnostic"'.(!$diag['automatic']?' open':'').'><summary>'.$this->e('mime_diag_title').'</summary><p>'.$this->e($diag['automatic']?'mime_diag_auto':'mime_diag_manual').'</p><div class="mcp-table"><table class="inline"><thead><tr><th>'.$this->e('mime_diag_file').'</th><th>'.$this->e('mime_diag_mode').'</th><th>UID / GID</th><th>'.$this->e('mime_status').'</th></tr></thead><tbody>';
        foreach($diag['files'] as $row) echo '<tr><th scope="row">'.self::esc($row['name']).'</th><td>'.self::esc($row['mode']??'—').'</td><td>'.self::esc(($row['uid']??'—').' / '.($row['gid']??'—')).'</td><td>'.$this->e($row['reason']).'</td></tr>';
        echo '</tbody></table></div>';
        if(!$diag['standard_cascade']) echo '<p>'.$this->e('mime_custom_cascade').'</p>';
        if(!$diag['directory_writable']) echo '<p>'.$this->e('mime_diag_directory').'</p>';
        echo '<p class="mcp-note">'.$this->e('mime_diag_acl_caveat').'</p></details>';
        if($this->mimeManual!==null) {
            echo '<div class="mcp-callout"><h3>'.$this->e('mime_manual_title').'</h3><p>'.$this->e('mime_manual_help').'</p><p>'.$this->e('mime_manual_hash_help').'</p><dl><dt>mime.conf SHA-256</dt><dd><code>'.self::esc($this->mimeManual['base_sha256']).'</code></dd><dt>mime.local.conf SHA-256</dt><dd><code>'.self::esc($this->mimeManual['local_sha256']??$this->t('mime_diag_absent')).'</code></dd></dl><pre>'.self::esc($this->mimeManual['lines']).'</pre><p>'.$this->e('mime_manual_verify').'</p></div>';
        }
        if($this->mimeResult!==null) {
            echo '<p>'.self::esc(sprintf($this->t('mime_backup'),$this->mimeResult['backup'])).'</p><p>'.$this->e('mime_reload').'</p>';
        }
        if($this->mimePlan!==null) {
            echo '<h3>'.$this->e('mime_preview_title').'</h3>';
            $this->formStart();
            echo '<table class="inline"><thead><tr><th scope="col">'.$this->e('mime_extension').'</th><th scope="col">'.$this->e('mime_current').'</th><th scope="col">'.$this->e('mime_proposed').'</th></tr></thead><tbody>';
            foreach($this->mimePlan['changes'] as $ext=>$row) {
                echo '<tr><th scope="row">'.self::esc($ext).'</th><td><code>'.self::esc($row['current']?:$this->t('mime_unset')).'</code></td><td><code>'.self::esc($row['proposed']).'</code></td></tr>';
            }
            echo '</tbody></table>';
            foreach(array_keys($this->mimePlan['changes']) as $ext)
                echo '<input type="hidden" name="mime_exts[]" value="'.self::esc($ext).'">';
            echo '<input type="hidden" name="mime_fingerprint" value="'.self::esc($this->mimePlan['fingerprint']).'">';
            echo '<p><label><input type="checkbox" name="mime_confirm" value="yes" required> '.$this->e('mime_confirm').'</label></p>';
            $this->button('mime_apply',$this->t('mime_apply'));echo '</form>';
        }
        echo '<details class="mcp-format-catalog" open><summary>'.$this->e('media_formats').'</summary>';
        $this->formStart();
        $groups=[
            'mime_group_visual'=>['png','jpg','jpeg','gif','webp','pdf'],
            'mime_group_office'=>['docx','xlsx','pptx','odt','ods','odp','odg'],
            'mime_group_3d'=>['stl','3mf','step','stp','obj','gcode'],
            'mime_group_archive'=>['zip','tar','gz','tgz','bz2','xz','7z','rar','backup'],
            'mime_group_data'=>['sqlite','sqlite3','db','pcap','pcapng'],
        ];
        $groups['mime_group_text']=array_values(array_diff(array_keys($rows),...array_values($groups)));
        echo '<div class="mcp-filter" hidden><label>'.$this->e('mime_search').' <input type="search" data-mcp-search></label><label><input type="checkbox" data-mcp-missing checked> '.$this->e('mime_only_missing').'</label></div>';
        if($ready<count($rows)) {
            echo '<div class="mcp-actions mcp-actions-top">';
            $this->button($diag['automatic']?'mime_preview_all':'mime_manual_all',$this->t($diag['automatic']?'mime_preview_all':'mime_manual_all'));
            echo '</div>';
        }
        foreach($groups as $label=>$exts) {
            $count=count(array_filter($exts,fn($ext)=>$rows[$ext]['ready']));
            echo '<details class="mcp-format-group"><summary>'.$this->e($label).' <span class="mcp-count">'.$count.' / '.count($exts).'</span></summary>';
            echo '<div class="mcp-table"><table class="inline mcp-mime-table"><colgroup><col class="mcp-ext"><col class="mcp-mapping"><col class="mcp-mapping"><col class="mcp-state"></colgroup><thead><tr><th scope="col">'.$this->e('mime_extension').'</th><th scope="col">'.$this->e('mime_current').'</th><th scope="col">'.$this->e('mime_proposed').'</th><th scope="col">'.$this->e('mime_status').'</th></tr></thead><tbody>';
            foreach($exts as $ext) {
                $row=$rows[$ext];
                echo '<tr data-mcp-format="'.self::esc($ext).'" data-mcp-ready="'.($row['ready']?'yes':'no').'"><th scope="row"><label>';
                if(!$row['ready']) echo '<input type="checkbox" name="mime_exts[]" value="'.self::esc($ext).'"> ';
                echo self::esc($ext).'</label></th><td><code>'.self::esc($row['current']?:$this->t('mime_unset')).'</code></td><td><code>'.self::esc($row['ready']?'—':$row['proposed']).'</code></td><td class="'.($row['ready']?'mcp-ready':'mcp-warning').'">'.$this->e($row['ready']?'mime_ready':'mime_missing').'</td></tr>';
            }
            echo '</tbody></table></div></details>';
        }
        if($ready<count($rows)) {
            echo '<div class="mcp-actions">';
            if($diag['automatic']) {
                $this->button('mime_preview',$this->t('mime_preview'));
            }
            $this->button('mime_manual',$this->t('mime_manual'));
            if($diag['automatic']) $this->button('mime_manual_all',$this->t('mime_manual_all'));
            echo '</div>';
        }
        echo '</form></details><p>'.$this->e('media_formats_help').'</p>';
    }
    private function updaterPanel(?array $cfg): void {
        echo '<h2 id="mcpoauth-updates">'.$this->e('update_title').'</h2>';
        echo '<p>'.$this->e('update_help').'</p>';
        try {$current=Updater::version();}
        catch(Throwable) {echo '<p>'.$this->e('update_version_invalid').'</p>';return;}
        echo '<p>'.$this->e('update_current').': <code>'.self::esc($current).'</code> · <a href="https://github.com/Boym323/dokuwiki-mcp-oauth/releases">GitHub Releases</a></p>';
        if(UpdateLock::pending()) echo '<p role="alert">'.$this->e('update_recovery').'</p>';
        if(!class_exists(\ZipArchive::class)) echo '<p>'.$this->e('update_zip_missing').'</p>';
        if($cfg===null) echo '<p>'.$this->e('update_config_required').'</p>';
        $this->formStart();
        $this->button('update_check',$this->t('update_check'));
        echo '</form>';
        $this->formStart();
        echo '<p><label>'.$this->e('update_tag_label').'<br><input class="edit" type="text" name="update_tag" maxlength="20" placeholder="0.6.1" required></label></p>';
        $this->button('update_check_tag',$this->t('update_check_tag'));
        echo '</form>';
        if($this->updateChecked) {
            $r=$this->updateInfo;
            if($r===null) echo '<p>'.$this->e('update_no_release').'</p>';
            else {
                echo '<p>'.$this->e('update_available').': <code>'.self::esc($r['version']).'</code>'.($r['preview']?' ('.$this->e('update_preview').')':'').'</p>';
                echo '<p>'.$this->e($r['source']==='tag'?'update_source_tag':'update_source_list').'</p>';
                if($r['notes']!=='') echo '<pre style="white-space:pre-wrap;overflow-wrap:anywhere;max-height:24em;overflow:auto">'.self::esc($r['notes']).'</pre>';
                if(version_compare($r['version'],$current,'>')) {
                    if($cfg!==null&&class_exists(\ZipArchive::class)&&!UpdateLock::pending()) {
                        $this->formStart();
                        echo '<input type="hidden" name="update_version" value="'.self::esc($r['version']).'">';
                        echo '<input type="hidden" name="update_fingerprint" value="'.self::esc(Updater::fingerprint($r)).'">';
                        echo '<p><label><input type="checkbox" name="update_confirm" value="yes" required> '.$this->e('update_confirm').'</label></p>';
                        $this->button('update_apply',$this->t('update_apply'));echo '</form>';
                    }
                } else echo '<p>'.$this->e('update_latest').'</p>';
            }
        }
        if($cfg!==null) {
            try {$previous=Updater::previous($cfg);}
            catch(Throwable) {echo '<p>'.$this->e('update_backup').'</p>';return;}
            if($previous!==null) {
                echo '<p>'.$this->e('update_previous').': <code>'.self::esc($previous).'</code></p>';
                $this->formStart();
                echo '<p><label><input type="checkbox" name="update_confirm" value="yes" required> '.$this->e('update_rollback_confirm').'</label></p>';
                $this->button('update_rollback',$this->t('update_rollback'));echo '</form>';
            }
        }
    }

    public function html() {
        global $conf;
        if(!$this->adminSession()) {echo '<p>'.$this->e('admin_required').'</p>';return;}
        try {UpdateLock::acquire(false,true);}
        catch(Throwable $e) {echo '<p>'.$this->e('update_busy').'</p>';return;}
        try {$displayVersion=Updater::version();} catch(Throwable) {$displayVersion='?';}
        $action=self::field('mcpoauth_action');
        $pane=match(true) {
            $this->newSecret!==null=>'connection',
            str_starts_with($action,'monitor_')=>'diagnostics',
            str_starts_with($action,'mime_')=>'mime',
            str_starts_with($action,'media_')=>'guard',
            str_starts_with($action,'update_')=>'updates',
            $action==='save'=>'config',
            $action==='revoke'=>'tokens',
            default=>'overview',
        };
        echo '<div id="mcpoauth-admin" data-mcp-default="'.self::esc($pane).'"><style>';
        readfile(__DIR__.'/src/admin-ui.css');
        echo '</style><script defer src="'.self::esc(DOKU_BASE.'lib/plugins/mcpoauth/src/admin-ui.js').'"></script>';
        try {$this->renderAdmin($displayVersion);} finally {echo '</div>';}
    }
    private function renderAdmin(string $displayVersion): void {
        global $conf;
        echo '<h1><img src="'.self::esc(DOKU_BASE.'lib/plugins/mcpoauth/logo.svg').'" alt="" width="40" height="40" style="vertical-align:middle"> DokuWiki MCP OAuth</h1><p>'.self::esc(sprintf($this->t('release'),$displayVersion)).' · <a href="https://github.com/Boym323/dokuwiki-mcp-oauth">'.$this->e('documentation').'</a></p><p>'.$this->e('intro').'</p>';
        if($this->message!==null) echo '<p class="mcp-callout '.($this->success?'mcp-ready':'mcp-warning').'" role="'.($this->success?'status':'alert').'">'.($this->success?'✓ ':'✗ ').self::esc($this->message).'</p>';
        // A successful code replacement may still be executing the old PHP class.
        // Do not render a mixed-version configuration form or call old methods.
        if($this->codeChanged) {
            global $ID;
            echo '<p><a href="'.self::esc(wl($ID,['do'=>'admin','page'=>'mcpoauth'])).'">'.$this->e('reload_admin').'</a></p>';
            return;
        }
        try {$this->load();Setup::checkEnvironment();}
        catch(Throwable $e) {echo '<p>'.self::esc($this->error($e,'environment_failed')).'</p>';$this->updaterPanel(null);return;}
        echo '<p>'.$this->e('environment_ok').'</p>';
        if(!file_exists(DOKU_CONF.'mcpoauth.path')&&!is_link(DOKU_CONF.'mcpoauth.path')) {
            $this->updaterPanel(null);
            if(UpdateLock::pending()) return;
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
        catch(Throwable) {echo '<p>'.$this->e('invalid_config').'</p>';$this->updaterPanel(null);return;}
        $this->overview($c);
        echo '<section class="mcp-panel" data-mcp-pane="updates">';$this->updaterPanel($c);echo '</section>';
        if(UpdateLock::pending()) return;
        echo '<section class="mcp-panel" data-mcp-pane="connection"><h2 id="mcpoauth-connection">'.$this->e('connection').'</h2><dl>';
        foreach(['resource'=>$this->t('resource'),'issuer'=>$this->t('issuer'),'client_id'=>$this->t('client_id'),'redirect_uri'=>$this->t('callback_label'),'user'=>$this->t('wiki_account')] as $key=>$label) {
            echo '<dt>'.self::esc($label).'</dt><dd><code>'.self::esc($c[$key]).'</code></dd>';
        }
        foreach(['authorize'=>$this->t('authorize'),'token'=>$this->t('token')] as $action=>$label) {
            echo '<dt>'.self::esc($label).'</dt><dd><code>'.self::esc($c['issuer'].'/oauth.php?action='.$action).'</code></dd>';
        }
        echo '<dt>'.$this->e('scopes').'</dt><dd><code>'.self::esc(implode(' ',\DokuWikiMcpOAuth\supportedScopes($c))).'</code></dd></dl>';
        if($this->newSecret!==null) {
            echo '<p><strong>'.$this->e('new_secret').'</strong></p><p><code id="mcpoauth-new-secret">'.self::esc($this->newSecret).'</code></p>';
        } else echo '<p>'.$this->e('secret_hidden').'</p>';
        echo '<p>'.$this->e('method').'</p>';
        echo '</section><section class="mcp-panel" data-mcp-pane="guard"><h2 id="mcpoauth-guard">'.$this->e('media_setup').'</h2>';
        $guardStatus=MediaGuard::status();
        echo '<p>'.$this->e('media_guard').' '.$this->e(match($guardStatus) {
            'ready'=>'media_guard_ready','pending'=>'media_guard_pending','incomplete'=>'media_guard_incomplete',
            'invalid'=>'error_media_guard_invalid',default=>'media_guard_missing',
        }).'</p>';
        // Only fixed metadata, never full paths, file contents or credentials.
        if($guardStatus==='invalid'||$guardStatus==='incomplete') {
            echo '<ul>';
            foreach(MediaGuard::diagnostics() as $name=>$d) {
                $label=$this->t($name==='lock'?'media_diag_lock':'media_diag_pending');
                if(!$d['present']) $detail=$this->t('media_diag_absent');
                else {
                    $detail=sprintf($this->t('media_diag_detail'),$d['mode'],
                        $this->t($d['regular']?'media_diag_yes':'media_diag_no'),
                        $this->t($d['single_link']?'media_diag_yes':'media_diag_no'),
                        $this->t($d['empty']?'media_diag_yes':'media_diag_no'),
                        $this->t($d['writable']?'media_diag_yes':'media_diag_no'),
                        $this->t($d['owner']===null?'media_diag_unknown':($d['owner']?'media_diag_yes':'media_diag_no')));
                }
                echo '<li>'.self::esc($label.': '.$detail).'</li>';
            }
            echo '</ul>';
        }
        if(in_array($guardStatus,['missing','incomplete'],true)||MediaGuard::canRepairMarker()) {
            $this->formStart();
            echo '<p><label><input type="checkbox" name="media_prepare_confirm" value="yes" required> '.$this->e('media_prepare_confirm').'</label></p>';
            $this->button('media_prepare',$this->t('media_prepare'));echo '</form>';
        } elseif($guardStatus==='pending') {
            echo '<p>'.$this->e('media_restart_help').'</p>';
            $this->formStart();
            echo '<p><label><input type="checkbox" name="media_restart_confirm" value="yes" required> '.$this->e('media_restart_confirm').'</label></p>';
            $this->button('media_activate',$this->t('media_activate'));echo '</form>';
        }
        echo '</section><section class="mcp-panel" data-mcp-pane="config"><h2 id="mcpoauth-config">'.$this->e('config').'</h2><p>'.$this->e('config_help').'</p>';
        $this->formStart();
        $this->input('callback',$this->t('callback'),$c['redirect_uri'],'url');
        echo '<fieldset><legend>'.$this->e('page_settings').'</legend>';
        echo '<p><label><input type="checkbox" name="enable_writes" value="yes"'.($c['enable_writes']?' checked':'').'> '.$this->e('enable_writes').'</label></p>';
        echo '<p><label>'.$this->e('pages').'<br><textarea name="write_pages" rows="4" cols="55">'.self::esc(implode("\n",$c['write_pages'])).'</textarea></label></p>';
        echo '<p><label>'.$this->e('delete_pages').'<br><textarea name="delete_pages" rows="3" cols="55">'.self::esc(implode("\n",$c['delete_pages']??[])).'</textarea></label></p><p>'.$this->e('delete_pages_help').'</p>';
        echo '</fieldset><fieldset><legend>'.$this->e('media_settings').'</legend>';
        echo '<p><label><input type="checkbox" name="media_write_acl_all" value="yes"'.(($c['media_write_acl_all']??false)===true?' checked':'').'> '.$this->e('media_acl_all').'</label></p><p>'.$this->e('media_acl_all_help').'</p>';
        echo '<p><label>'.$this->e('media_ids').'<br><textarea name="media_write_ids" rows="8" cols="72">'.self::esc(implode("\n",$c['media_write_ids']??[])).'</textarea></label></p>';
        // Admin-only, read-only overview of the currently saved exact IDs.
        // Never expand namespaces into write permission.
        $groups=[];
        foreach($c['media_write_ids']??[] as $media) {
            $namespace=substr($media,0,strrpos($media,':'));
            $groups[$namespace][]=$media;
        }
        ksort($groups,SORT_STRING);
        echo '<details id="mcpoauth-media-targets"><summary>'.self::esc(sprintf($this->t('media_ids_summary'),count($c['media_write_ids']??[]),count($groups))).'</summary>';
        foreach($groups as $namespace=>$ids) {
            sort($ids,SORT_STRING);
            echo '<h4>'.self::esc($namespace).'</h4><ul>';
            foreach($ids as $media) echo '<li><code>'.self::esc($media).'</code></li>';
            echo '</ul>';
        }
        echo '</details><p>'.self::esc(sprintf($this->t('media_transfer_limit'),(int)(MediaMutation::transferLimit('fixture:file.pdf')/1048576))).'</p>';
        echo '</fieldset><fieldset><legend>'.$this->e('import_settings').'</legend>';
        $public=($c['media_file_public_https']??false)===true;
        echo '<p><label>'.$this->e('media_file_mode').' <select name="media_file_mode"><option value="exact"'.(!$public?' selected':'').'>'.$this->e('media_file_exact').'</option><option value="public"'.($public?' selected':'').'>'.$this->e('media_file_public').'</option></select></label></p>';
        echo '<p>'.$this->e('media_file_warning').'</p>';
        echo '<p><label>'.$this->e('media_file_hosts').'<br><textarea name="media_file_hosts" rows="3" cols="55">'.self::esc(implode("\n",$c['media_file_hosts']??[])).'</textarea></label></p>';
        echo '<p><label>'.$this->e('limit_stream').' <select name="media_stream_mib">';
        foreach(StreamMedia::LIMITS as $n)
            echo '<option value="'.$n.'"'.($n===($c['media_stream_mib']??0)?' selected':'').'>'.self::esc($n===0?$this->t('state_off'):$n.' MiB').'</option>';
        echo '</select></label></p><p><label>'.$this->e('stream_timeout').' <input type="number" min="25" max="180" step="1" name="media_stream_timeout" value="'.($c['media_stream_timeout']??StreamMedia::DEFAULT_TIMEOUT).'" required></label></p><p>'.$this->e('stream_help').'</p>';
        echo '</fieldset><p><label><input type="checkbox" name="change_confirm" value="yes" required> '.$this->e('revoke_confirm').'</label></p>';
        $this->button('save',$this->t('save'));echo '</form>';
        echo '</section><section class="mcp-panel" data-mcp-pane="mime">';$this->mimePanel();
        echo '</section><section class="mcp-panel mcp-sensitive" data-mcp-pane="tokens"><h2 id="mcpoauth-tokens">'.$this->e('token_actions').'</h2><p>'.$this->e('token_actions_help').'</p>';
        foreach(['rotate','revoke'] as $action) {
            $this->formStart();
            echo '<p>'.$this->e($action.'_help').'</p><p><label><input type="checkbox" name="change_confirm" value="yes" required> '.$this->e('revoke_confirm').'</label></p>';
            $this->button($action,$this->t($action));echo '</form>';
        }
        echo '</section><section class="mcp-panel" data-mcp-pane="diagnostics"><h2 id="mcpoauth-diagnostics">'.$this->e('diagnostics').'</h2><p>'.$this->e('storage_ok').'</p>';
        try {
            $jwt=\dokuwiki\JWT::validate($c['upstream_token']);
            echo '<p>'.$this->e('native').' '.($jwt->getUser()===$c['user']?$this->e('native_valid'):$this->e('native_mismatch')).'</p>';
        } catch(Throwable) {echo '<p>'.$this->e('native_invalid').'</p>';}
        echo '<p>'.$this->e('diagnostics_help').'</p>';
        $this->monitoringPanel($c);
        echo '</section>';
    }
}
