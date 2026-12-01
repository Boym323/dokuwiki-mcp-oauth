<?php
declare(strict_types=1);
namespace DokuWikiMcpOAuth;

use RuntimeException;

/** Portable storage uses only DokuWiki's default data directory or a separately
 * configured data directory outside the web roots. HTTP denial is mandatory
 * for the default in-tree directory; probes supplement, not replace, server ACL. */
final class Storage
{
    public const POINTER='@data/mcpoauth/local.php';
    public const STATE='@data/mcpoauth';
    public const GUARD='storage-guard.txt';

    public static function outsideWeb(string $path): bool {
        $roots=[realpath(DOKU_INC),realpath($_SERVER['DOCUMENT_ROOT']??'')];
        if(!$roots[0]||!$roots[1]) return false;
        foreach($roots as $root) {
            if($path===$root||str_starts_with($path,$root.DIRECTORY_SEPARATOR)) return false;
        }
        return true;
    }

    public static function dataRoot(): string {
        global $conf;
        $savedir=$conf['savedir']??'';
        if(!is_string($savedir)||$savedir==='') throw new RuntimeException('DokuWiki data directory unavailable.');
        $root=realpath(DOKU_INC);
        $data=realpath(str_starts_with($savedir,'/')?$savedir:DOKU_INC.$savedir);
        if(!$root||!$data||!is_dir($data)) throw new RuntimeException('DokuWiki data directory unavailable.');
        // Only the canonical default in-tree directory has a known HTTP URL.
        if($data!==$root.'/data'&&!self::outsideWeb($data)) throw new RuntimeException('Custom in-web-root data directories are not supported.');
        return $data;
    }
    public static function directory(): string {
        $dir=self::dataRoot().'/mcpoauth';
        if(is_link($dir)) throw new RuntimeException('Portable storage must not be a symlink.');
        return $dir;
    }
    public static function publicData(): bool {
        return !self::outsideWeb(self::dataRoot());
    }
    public static function resolvePointer(string $pointer): string {
        return $pointer===self::POINTER?self::directory().'/local.php':$pointer;
    }
    private static function fetch(string $url): array {
        $ch=curl_init($url);
        $body='';
        curl_setopt_array($ch,[CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CONNECTTIMEOUT=>3,
            CURLOPT_TIMEOUT=>5,CURLOPT_HTTPHEADER=>['Cache-Control: no-cache','Pragma: no-cache'],
            CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk) use (&$body): int {
                if(strlen($body)+strlen($chunk)>65536) return 0;
                $body.=$chunk;return strlen($chunk);
            }]);
        $ok=curl_exec($ch);
        $status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if($ok===false) throw new RuntimeException('Storage HTTP protection check failed; verify TLS, DNS and proxy access.');
        return [$status,$body];
    }
    private static function deny(string $url): void {
        [$status]=self::fetch($url);
        if(!in_array($status,[403,404],true)) throw new RuntimeException('Storage is not HTTP-protected. Deny all access to DokuWiki data before continuing.');
    }
    public static function writeNew(string $path,string $content): void {
        $f=@fopen($path,'x+b');
        if(!$f) throw new RuntimeException('Cannot create private storage file.');
        try {
            if(!chmod($path,0600)||fwrite($f,$content)!==strlen($content)||!fflush($f)) throw new RuntimeException('Cannot write private storage file.');
        } catch(\Throwable $e) {fclose($f);@unlink($path);throw $e;}
        fclose($f);
    }

    /** Tighten permissions only on an empty directory reserved for setup.
     * Do not change parent permissions, ownership, populated storage or symlinks. */
    public static function prepareEmptyDirectory(string $dir): void {
        clearstatcache(true,$dir);
        if(is_link($dir)||(!is_dir($dir)&&!@mkdir($dir,0700))) {
            throw new RuntimeException('Cannot create storage directory. Check PHP write access to its parent.');
        }
        clearstatcache(true,$dir);
        if(is_link($dir)||realpath($dir)!==$dir) throw new RuntimeException('Portable storage must not be a symlink.');
        $entries=@scandir($dir);
        if($entries===false) throw new RuntimeException('Cannot inspect storage directory. Check PHP access.');
        if(array_diff($entries,['.','..'])) throw new RuntimeException('Portable storage directory must be empty; existing files are not overwritten.');
        $mode=fileperms($dir);
        if($mode===false||($mode&0777)!==0700) {
            if(!@chmod($dir,0700)) throw new RuntimeException('Cannot set storage permissions to 0700. Check PHP ownership or hosting ACL.');
        }
        clearstatcache(true,$dir);
        $mode=fileperms($dir);
        if(is_link($dir)||realpath($dir)!==$dir||$mode===false||($mode&0777)!==0700||!is_readable($dir)||!is_writable($dir)||!is_executable($dir)) {
            throw new RuntimeException('Portable data directory must be writable and mode 0700.');
        }
    }

    /** Test non-secret files BEFORE generating/storing credentials. A separate
     * positive-control endpoint verifies this is the same live installation. */
    public static function prepare(string $base): string {
        $dir=self::directory();
        self::prepareEmptyDirectory($dir);
        $created=[];
        $nonce=bin2hex(random_bytes(16));
        try {
            self::writeNew($dir.'/.htaccess',"Require all denied\n");$created[]=$dir.'/.htaccess';
            if(self::publicData()){
                foreach(['txt','pem','sqlite','php','tmp','lock','token'] as $ext){
                    $name='probe-'.$nonce.'.'.$ext;
                    self::writeNew($dir.'/'.$name,'mcpoauth-probe-'.$nonce);$created[]=$dir.'/'.$name;
                }
                [$status,$body]=self::fetch($base.'/lib/plugins/mcpoauth/storage-check.php?check='.$nonce);
                if($status!==200||$body!=='mcpoauth-probe-'.$nonce) throw new RuntimeException('Storage check did not reach this wiki instance.');
                foreach(['txt','pem','sqlite','php','tmp','lock','token'] as $ext) {
                    self::deny($base.'/data/mcpoauth/probe-'.$nonce.'.'.$ext.'?check='.$nonce);
                }
            }
            self::writeNew($dir.'/'.self::GUARD,'mcpoauth storage guard; no secrets');
            foreach(array_slice($created,1) as $p) @unlink($p);
            return $dir;
        } catch(\Throwable $e) {
            foreach(array_reverse($created) as $p) @unlink($p);
            throw $e;
        }
    }

    /** Check known HTTP route on every configured portable request. This is
     * defense in depth, NOT proof that alternate aliases cannot expose files. */
    public static function verify(string $dir,string $base): void {
        if($dir!==self::directory()||!is_file($dir.'/'.self::GUARD)||is_link($dir.'/'.self::GUARD)) throw new RuntimeException('Portable storage guard missing.');
        if(self::publicData()) self::deny($base.'/data/mcpoauth/'.self::GUARD.'?check='.bin2hex(random_bytes(12)));
    }
}
