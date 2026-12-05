<?php
declare(strict_types=1);
namespace DokuWikiMcpOAuth;

/**
 * Opt-in whole-request coordination for native DokuWiki requests.
 * The admin can stage a stable lock, then activate after all PHP workers are drained.
 * Never remove or replace it while the wiki is running. Local filesystem only.
 */
final class MediaGuard {
    private static $handle=null;
    private static bool $exclusive=false;
    public const SHARED_WAIT_MS=750;
    public const EXCLUSIVE_WAIT_MS=1500;
    private const RETRY_US=25000;
    /** Retry only acquisition, never replay a wiki operation. */
    private static function waitLock($f,int $mode,int $milliseconds): bool {
        $deadline=hrtime(true)+$milliseconds*1000000;
        do {
            if(!self::sameFile($f)) return false;
            if(flock($f,$mode|LOCK_NB)) return self::sameFile($f);
            if(hrtime(true)>=$deadline) return false;
            usleep(self::RETRY_US);
        } while(hrtime(true)<$deadline);
        return false;
    }
    public static function path(): string {return DOKU_CONF.'mcpoauth-media.lock';}
    public static function pendingPath(): string {return DOKU_CONF.'mcpoauth-media.pending';}
    private static function exists(string $path): bool {
        clearstatcache(true,$path);
        return file_exists($path)||is_link($path);
    }
    public static function pending(): bool {return self::exists(self::pendingPath());}
    private static function inspect(string $path): array {
        clearstatcache(true,$path);
        $s=@lstat($path);
        if(!is_array($s)) return ['present'=>false];
        return ['present'=>true,'regular'=>($s['mode']&0170000)===0100000,
            'mode'=>sprintf('%04o',$s['mode']&07777),'single_link'=>$s['nlink']===1,
            'empty'=>$s['size']===0,'writable'=>is_writable($path),
            'owner'=>function_exists('posix_geteuid')?$s['uid']===posix_geteuid():null];
    }
    public static function diagnostics(): array {
        return ['lock'=>self::inspect(self::path()),'pending'=>self::inspect(self::pendingPath())];
    }
    private static function privateFile(string $path): bool {
        $s=self::inspect($path);
        return $s['present']&&$s['regular']&&$s['mode']==='0600'&&$s['single_link']&&$s['writable']&&$s['owner']!==false;
    }
    // A stranded, empty preparation marker can be tightened only when no
    // lock exists and the effective PHP owner can actually be verified.
    // Never repair or replace an existing coordination lock online.
    public static function canRepairMarker(): bool {
        if(self::exists(self::path())) return false;
        $s=self::inspect(self::pendingPath());
        return $s['present']&&$s['regular']&&$s['single_link']&&$s['empty']&&
            $s['owner']===true&&$s['mode']!=='0600';
    }
    private static function matchesOpenFile(string $path,$f): bool {
        clearstatcache(true,$path);
        $a=@lstat($path);$b=fstat($f);
        return is_array($a)&&is_array($b)&&($a['mode']&0170000)===0100000&&
            $a['nlink']===1&&$b['nlink']===1&&$a['dev']===$b['dev']&&$a['ino']===$b['ino'];
    }
    private static function setPrivateMode(string $path,$f): void {
        // conf must be a trusted local directory; verify identity around chmod.
        if(!self::matchesOpenFile($path,$f)||!@chmod($path,0600)||
            !self::matchesOpenFile($path,$f)||!self::privateFile($path))
            throw new \RuntimeException('Cannot secure media guard file.');
    }
    private static function repairMarker(): void {
        if(!self::canRepairMarker()) throw new \RuntimeException('Invalid media guard file.');
        $path=self::pendingPath();
        $f=@fopen($path,'r+b');
        if(!$f) throw new \RuntimeException('Cannot secure media guard file.');
        try {
            if(!self::canRepairMarker()||!self::matchesOpenFile($path,$f))
                throw new \RuntimeException('Invalid media guard file.');
            self::setPrivateMode($path,$f);
        } finally {fclose($f);}
    }
    public static function available(): bool {return !self::pending()&&self::privateFile(self::path());}
    public static function status(): string {
        if(self::pending()) {
            if(!self::privateFile(self::pendingPath())) return 'invalid';
            if(!self::exists(self::path())) return 'incomplete';
            return self::privateFile(self::path())?'pending':'invalid';
        }
        if(!self::exists(self::path())) return 'missing';
        return self::available()?'ready':'invalid';
    }
    private static function createPrivate(string $path): void {
        // Exclusive creation; explicit chmod only of this new inode.
        $old=umask(0077);
        try {$f=@fopen($path,'x+b');} finally {umask($old);}
        if(!$f) throw new \RuntimeException('Cannot create media guard file.');
        // Inherited directory ACLs may override umask. Explicitly tighten
        // permissions on this newly created inode, never an existing lock.
        try {self::setPrivateMode($path,$f);} finally {fclose($f);}
    }
    public static function prepare(array $c): void {
        if(($c['media_write_acl_all']??false)===true||!empty($c['media_write_ids'])) throw new \RuntimeException('Disable media writes before preparing guard.');
        $status=self::status();
        if($status==='ready'||$status==='pending') return;
        if($status==='invalid'&&self::canRepairMarker()) {
            self::repairMarker();$status=self::status();
        }
        if(!in_array($status,['missing','incomplete'],true)) throw new \RuntimeException('Invalid media guard file.');
        // Marker first: a crash can leave an incomplete preparation, never a
        // new ready guard. Ordinary requests start coordinating as soon as the
        // lock exists, but MCP media mutations/digests stay disabled.
        if($status==='missing') self::createPrivate(self::pendingPath());
        self::createPrivate(self::path());
        if(self::status()!=='pending') throw new \RuntimeException('Invalid media guard file.');
    }
    public static function activate(array $c): void {
        if(($c['media_write_acl_all']??false)===true||!empty($c['media_write_ids'])) throw new \RuntimeException('Disable media writes before preparing guard.');
        if(self::status()!=='pending') throw new \RuntimeException('Media guard preparation required.');
        // Caller is an authenticated administrator who has explicitly confirmed
        // a full drain/restart. We cannot independently prove old worker exit.
        // This request must have joined the new lock at native initialization.
        if(!is_resource(self::$handle)||!self::sameFile(self::$handle)||
            !flock(self::$handle,LOCK_EX|LOCK_NB)||!self::sameFile(self::$handle))
            throw new \RuntimeException('Media guard activation busy.');
        self::$exclusive=true;
        if(self::status()!=='pending'||!@unlink(self::pendingPath())||!self::available())
            throw new \RuntimeException('Cannot activate media guard.');
    }
    private static function sameFile($f): bool {
        clearstatcache(true,self::path());
        $a=@lstat(self::path());$b=fstat($f);
        return self::privateFile(self::path())&&is_array($a)&&is_array($b)&&$a['dev']===$b['dev']&&$a['ino']===$b['ino'];
    }
    public static function beginNativeRequest(): void {
        // The companion endpoints do not directly mutate wiki data and may call
        // the native API/protection probes. Avoid self-deadlock.
        $script=realpath($_SERVER['SCRIPT_FILENAME']??'');
        foreach(['mcp.php','oauth.php','storage-check.php'] as $name) {
            if($script!==false&&$script===realpath(dirname(__DIR__).'/'.$name)) return;
        }
        if(!file_exists(self::path())&&!is_link(self::path())) return;
        if(!self::privateFile(self::path())) self::busy();
        $f=@fopen(self::path(),'r+b');
        if(!$f||!self::sameFile($f)||!self::waitLock($f,LOCK_SH,self::SHARED_WAIT_MS)||!self::sameFile($f)) {
            if(is_resource($f)) fclose($f);
            self::busy();
        }
        self::$handle=$f;
        // Hold to PHP request shutdown; never release in an event AFTER hook.
    }
    public static function upgrade(array $c=[]): void {
        if(!self::available()||!is_resource(self::$handle)||!self::sameFile(self::$handle)) {
            if($c&&class_exists(Monitoring::class,false)) Monitoring::nativeGuard($c,false,0);
            throw new \RuntimeException('media_guard_busy');
        }
        if(self::$exclusive) return;
        $start=hrtime(true);
        if(!self::waitLock(self::$handle,LOCK_EX,self::EXCLUSIVE_WAIT_MS)) {
            // flock conversion may release the original shared lock. Never
            // resume native request dispatch without restoring coordination.
            $wait=(int)((hrtime(true)-$start)/1000000);
            $restored=self::waitLock(self::$handle,LOCK_SH,self::SHARED_WAIT_MS);
            if($c&&class_exists(Monitoring::class,false)) Monitoring::nativeGuard($c,false,$wait);
            if(!$restored) self::busy();
            throw new \RuntimeException('media_guard_busy');
        }
        self::$exclusive=true;
        if(!self::available()) self::busy();
        $acquired=hrtime(true);
        $wait=(int)(($acquired-$start)/1000000);
        register_shutdown_function(static function()use($acquired,$wait,$c):void {
            $held=(int)((hrtime(true)-$acquired)/1000000);
            error_log('mcpoauth: media guard exclusive wait_ms='.$wait.' elapsed_ms='.$held);
            if($c&&class_exists(Monitoring::class,false)) Monitoring::nativeGuard($c,true,$wait,$held);
        });
    }
    public static function exclusive(): bool {
        return self::available()&&self::$exclusive&&is_resource(self::$handle)&&self::sameFile(self::$handle);
    }
    private static function busy(): never {
        if(PHP_SAPI==='cli') {
            fwrite(STDERR,"media_guard_busy — run maintenance as the PHP-FPM user and check the existing guard.\n");
            exit(1);
        }
        http_response_code(503);
        header('Cache-Control: no-store');header('Retry-After: 5');
        header('X-Content-Type-Options: nosniff');
        // Only ordinary browser navigations get HTML. Never replay a POST,
        // render caller input or change the machine-readable API contract.
        $method=$_SERVER['REQUEST_METHOD']??'';
        $script=realpath($_SERVER['SCRIPT_FILENAME']??'');
        $html=in_array($method,['GET','HEAD'],true)&&
            defined('DOKU_INC')&&$script!==false&&$script===realpath(DOKU_INC.'doku.php')&&
            str_contains(strtolower($_SERVER['HTTP_ACCEPT']??''),'text/html');
        if($html) {
            header('Content-Type: text/html; charset=UTF-8');
            header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; base-uri 'none'");
            if($method!=='HEAD') echo '<!doctype html><html lang="cs"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>DokuWiki – dočasně obsazeno / Temporarily busy</title><h1>DokuWiki je dočasně obsazená</h1><p>Probíhá chráněná operace s přílohami. Obnovte tuto stránku za několik sekund.</p><p lang="en">A protected attachment operation is in progress. Refresh this page in a few seconds.</p></html>';
        } else {
            header('Content-Type: application/json');
            if($method!=='HEAD') echo '{"error":"media_guard_busy"}';
        }
        exit;
    }
}
