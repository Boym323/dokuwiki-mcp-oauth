<?php
declare(strict_types=1);
namespace DokuWikiMcpOAuth;

use RuntimeException;

/** Stable lock outside the replaceable plugin directory. Held for the request.
 * No token or configuration data is stored here. */
final class UpdateLock
{
    private static $handle=null;
    private static bool $exclusive=false;
    public static function marker(): string {return DOKU_CONF.'mcpoauth-update.pending';}
    public static function pending(): bool {return file_exists(self::marker())||is_link(self::marker());}
    public static function acquire(bool $exclusive=false,bool $allowPending=false): void {
        if(self::$handle!==null) {
            if($exclusive&&!self::$exclusive) throw new RuntimeException('Update lock unavailable.');
            if(!$allowPending&&self::pending()) throw new RuntimeException('Update recovery required.');
            return;
        }
        $path=DOKU_CONF.'mcpoauth-update.lock';
        if(is_link($path)||(file_exists($path)&&!is_file($path))) throw new RuntimeException('Update lock unavailable.');
        $old=umask(0077);
        try {$f=@fopen($path,'c+b');} finally {umask($old);}
        if(!$f||!flock($f,($exclusive?LOCK_EX:LOCK_SH)|LOCK_NB)) {
            if(is_resource($f)) fclose($f);
            throw new RuntimeException('Update lock unavailable.');
        }
        if(!$allowPending&&self::pending()) {fclose($f);throw new RuntimeException('Update recovery required.');}
        self::$handle=$f;
        self::$exclusive=$exclusive;
    }
    public static function exclusive(): bool {return self::$exclusive&&is_resource(self::$handle);}
    public static function begin(): void {
        if(!self::exclusive()||self::pending()) throw new RuntimeException('Update recovery required.');
        $old=umask(0077);
        try {$f=@fopen(self::marker(),'xb');} finally {umask($old);}
        if(!$f) throw new RuntimeException('Cannot create maintenance marker.');
        fclose($f);
    }
    public static function finish(): void {
        if(!self::exclusive()||is_link(self::marker())||!@unlink(self::marker())) throw new RuntimeException('Cannot clear maintenance marker.');
    }
    public static function endpoint(): void {
        try {self::acquire();}
        catch(\Throwable) {
            http_response_code(503);
            header('Content-Type: application/json');
            header('Cache-Control: no-store');
            header('Retry-After: 30');
            echo '{"error":"temporarily_unavailable"}';exit;
        }
    }
}
