<?php
declare(strict_types=1);
namespace DokuWikiMcpOAuth;

/**
 * Opt-in whole-request coordination for native DokuWiki requests.
 * The administrator creates this stable lock file with PHP stopped/drained.
 * Never remove or replace it while the wiki is running. Local filesystem only.
 */
final class MediaGuard {
    private static $handle=null;
    private static bool $exclusive=false;
    public static function path(): string {return DOKU_CONF.'mcpoauth-media.lock';}
    public static function available(): bool {
        clearstatcache(true,self::path());
        $s=@lstat(self::path());
        return is_array($s)&&($s['mode']&0170000)===0100000&&($s['mode']&0077)===0&&is_writable(self::path());
    }
    private static function sameFile($f): bool {
        clearstatcache(true,self::path());
        $a=@lstat(self::path());$b=fstat($f);
        return self::available()&&is_array($a)&&is_array($b)&&$a['dev']===$b['dev']&&$a['ino']===$b['ino'];
    }
    public static function beginNativeRequest(): void {
        // The companion endpoints do not directly mutate wiki data and may call
        // the native API/protection probes. Avoid self-deadlock.
        $script=realpath($_SERVER['SCRIPT_FILENAME']??'');
        foreach(['mcp.php','oauth.php','storage-check.php'] as $name) {
            if($script!==false&&$script===realpath(dirname(__DIR__).'/'.$name)) return;
        }
        if(!file_exists(self::path())&&!is_link(self::path())) return;
        if(!self::available()) self::busy();
        $f=@fopen(self::path(),'r+b');
        if(!$f||!self::sameFile($f)||!flock($f,LOCK_SH|LOCK_NB)||!self::sameFile($f)) {
            if(is_resource($f)) fclose($f);
            self::busy();
        }
        self::$handle=$f;
        // Hold to PHP request shutdown; never release in an event AFTER hook.
    }
    public static function upgrade(): void {
        if(!is_resource(self::$handle)||!self::sameFile(self::$handle)||
            !flock(self::$handle,LOCK_EX|LOCK_NB)||!self::sameFile(self::$handle)) {
            throw new \RuntimeException('media_guard_busy');
        }
        self::$exclusive=true;
    }
    public static function exclusive(): bool {
        return self::$exclusive&&is_resource(self::$handle)&&self::sameFile(self::$handle);
    }
    private static function busy(): never {
        http_response_code(503);
        header('Content-Type: application/json');header('Cache-Control: no-store');header('Retry-After: 5');
        echo '{"error":"media_guard_busy"}';exit;
    }
}
