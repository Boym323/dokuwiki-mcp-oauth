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
    public static function path(): string {return DOKU_CONF.'mcpoauth-media.lock';}
    public static function pendingPath(): string {return DOKU_CONF.'mcpoauth-media.pending';}
    private static function exists(string $path): bool {
        clearstatcache(true,$path);
        return file_exists($path)||is_link($path);
    }
    public static function pending(): bool {return self::exists(self::pendingPath());}
    private static function privateFile(string $path): bool {
        clearstatcache(true,$path);
        $s=@lstat($path);
        return is_array($s)&&($s['mode']&0170000)===0100000&&($s['mode']&0777)===0600&&
            $s['nlink']===1&&is_writable($path)&&
            (!function_exists('posix_geteuid')||$s['uid']===posix_geteuid());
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
        // Exclusive creation, no replacement, no chmod of existing paths.
        $old=umask(0077);
        try {$f=@fopen($path,'x+b');} finally {umask($old);}
        if(!$f) throw new \RuntimeException('Cannot create media guard file.');
        fclose($f);
        if(!self::privateFile($path)) throw new \RuntimeException('Invalid media guard file.');
    }
    public static function prepare(array $c): void {
        if(!empty($c['media_write_ids'])) throw new \RuntimeException('Disable media writes before preparing guard.');
        $status=self::status();
        if($status==='ready'||$status==='pending') return;
        if(!in_array($status,['missing','incomplete'],true)) throw new \RuntimeException('Invalid media guard file.');
        // Marker first: a crash can leave an incomplete preparation, never a
        // new ready guard. Ordinary requests start coordinating as soon as the
        // lock exists, but MCP media mutations/digests stay disabled.
        if($status==='missing') self::createPrivate(self::pendingPath());
        self::createPrivate(self::path());
        if(self::status()!=='pending') throw new \RuntimeException('Invalid media guard file.');
    }
    public static function activate(array $c): void {
        if(!empty($c['media_write_ids'])) throw new \RuntimeException('Disable media writes before preparing guard.');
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
        if(!$f||!self::sameFile($f)||!flock($f,LOCK_SH|LOCK_NB)||!self::sameFile($f)) {
            if(is_resource($f)) fclose($f);
            self::busy();
        }
        self::$handle=$f;
        // Hold to PHP request shutdown; never release in an event AFTER hook.
    }
    public static function upgrade(): void {
        if(!self::available()||!is_resource(self::$handle)||!self::sameFile(self::$handle)||
            !flock(self::$handle,LOCK_EX|LOCK_NB)||!self::sameFile(self::$handle)||!self::available()) {
            throw new \RuntimeException('media_guard_busy');
        }
        self::$exclusive=true;
    }
    public static function exclusive(): bool {
        return self::available()&&self::$exclusive&&is_resource(self::$handle)&&self::sameFile(self::$handle);
    }
    private static function busy(): never {
        http_response_code(503);
        header('Content-Type: application/json');header('Cache-Control: no-store');header('Retry-After: 5');
        echo '{"error":"media_guard_busy"}';exit;
    }
}
