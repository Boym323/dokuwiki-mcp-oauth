<?php
declare(strict_types=1);
namespace DokuWikiMcpOAuth;

/** Opt-in single-lane disk staging. Only server-generated nonce paths.
 * No URL, provider file ID, credentials or file bytes in native JSON intents. */
final class StreamMedia {
    public const MIB=1048576;
    public const MAX=512*self::MIB;
    public const RESERVE=64*self::MIB;
    public const DEFAULT_TIMEOUT=120;
    public const LIMITS=[0,32,64,128,256,512];
    public static function validSettings(mixed $mib,mixed $timeout): bool {
        return is_int($mib)&&in_array($mib,self::LIMITS,true)&&is_int($timeout)&&$timeout>=25&&$timeout<=180;
    }
    public static function limit(array $c,string $id): int {
        $mib=$c['media_stream_mib']??0;
        return is_int($mib)&&in_array($mib,self::LIMITS,true)&&MediaFormats::streamable(pathinfo($id,PATHINFO_EXTENSION))?$mib*self::MIB:0;
    }
    public static function timeout(array $c): int {
        return $c['media_stream_timeout']??self::DEFAULT_TIMEOUT;
    }
    public static function path(array $c,string $nonce): string {
        if(!preg_match('/^[a-f0-9]{64}$/D',$nonce)) throw new MediaMutationException('invalid_media_intent');
        return $c['state_dir'].'/media-incoming-'.$nonce;
    }
    private static function same(string $path,$f,bool $single=true): bool {
        clearstatcache(true,$path);$a=@lstat($path);$b=@fstat($f);
        return is_array($a)&&is_array($b)&&($a['mode']&0170000)===0100000&&
            ($a['mode']&0077)===0&&(!$single||$a['nlink']===1)&&
            $a['dev']===$b['dev']&&$a['ino']===$b['ino']&&$a['uid']===$b['uid']&&
            (!function_exists('posix_geteuid')||$a['uid']===posix_geteuid());
    }
    /** Persistent lock must never be unlinked; one download through native reply. */
    public static function acquire(array $c) {
        $path=$c['state_dir'].'/media-stream.lock';
        clearstatcache(true,$path);
        if(is_link($path)) throw new MediaMutationException('stream_storage_unsafe');
        $f=@fopen($path,'x+b');
        if($f) {
            if(!@chmod($path,0600)) {fclose($f);throw new MediaMutationException('stream_storage_unsafe');}
        } else {
            if(!is_file($path)||is_link($path)) throw new MediaMutationException('stream_storage_unsafe');
            $f=@fopen($path,'r+b');
        }
        if(!$f||!self::same($path,$f)||!flock($f,LOCK_EX|LOCK_NB)||!self::same($path,$f)) {
            if(is_resource($f)) fclose($f);
            throw new MediaMutationException('stream_busy');
        }
        try {
            // The lane lock excludes active proxy downloads. Native consumers
            // claim by rename before processing; never reap a live incoming file.
            foreach(new \DirectoryIterator($c['state_dir']) as $e) {
                if(!preg_match('/^media-incoming-[a-f0-9]{64}$/D',$e->getFilename())) continue;
                if($e->isLink()||!$e->isFile()||$e->getMTime()>=time()-900||!@unlink($e->getPathname()))
                    throw new MediaMutationException('stream_busy');
            }
            return $f;
        } catch(\Throwable $e) {fclose($f);throw $e;}
    }
    public static function disk(string $dir,int $need): void {
        $free=@disk_free_space($dir);
        if($need<0||$need>self::MAX||$free===false||$free<$need+self::RESERVE)
            throw new MediaMutationException('stream_disk_space');
    }
    public static function create(string $path) {
        $f=@fopen($path,'x+b');
        if(!$f) throw new MediaMutationException('stream_storage_unsafe');
        if(!@chmod($path,0600)||!self::same($path,$f)) {
            fclose($f);@unlink($path);throw new MediaMutationException('stream_storage_unsafe');
        }
        return $f;
    }
    /** Exact size, streaming hash, regular private single-link inode. */
    public static function verify(string $path,int $size,string $hash,int $limit): void {
        if($size<1||$size>$limit||$limit>self::MAX||!preg_match('/^[a-f0-9]{64}$/D',$hash))
            throw new MediaMutationException('media_too_large_or_invalid');
        clearstatcache(true,$path);
        $before=@lstat($path);
        if(!is_array($before)||($before['mode']&0170000)!==0100000||($before['mode']&0077)!==0||
            $before['nlink']!==1||$before['size']!==$size) throw new MediaMutationException('stream_storage_unsafe');
        $f=@fopen($path,'rb');
        if(!$f) throw new MediaMutationException('stream_storage_unsafe');
        try {
            if(!self::same($path,$f)) throw new MediaMutationException('stream_storage_unsafe');
            $ctx=hash_init('sha256');$count=hash_update_stream($ctx,$f,$size+1);
            $after=fstat($f);
            if($count!==$size||!hash_equals($hash,hash_final($ctx))||!self::same($path,$f)||
                !is_array($after)||$after['size']!==$size||$after['mtime']!==$before['mtime']||
                $after['ctime']!==$before['ctime']) throw new MediaMutationException('media_hash_mismatch');
        } finally {fclose($f);}
    }
    /** Exclusive native guard means no live native stage can remain. */
    public static function nativeStage(array $c): string {
        if(!MediaGuard::exclusive()) throw new MediaMutationException('media_guard_busy');
        foreach(new \DirectoryIterator($c['state_dir']) as $e) {
            if(!preg_match('/^media-stream-stage-[a-f0-9]{64}$/D',$e->getFilename())) continue;
            if($e->isLink()||!$e->isFile()||!@unlink($e->getPathname()))
                throw new MediaMutationException('stream_storage_unsafe');
        }
        return $c['state_dir'].'/media-stream-stage-'.bin2hex(random_bytes(32));
    }
    /** Native worker takes ownership of an incoming file before the proxy can
     * clean its own path on HTTP timeout. No caller-supplied path. */
    public static function claim(array $c,string $nonce,int $size,string $hash,int $limit): string {
        $path=self::path($c,$nonce);
        $dest=self::nativeStage($c);
        self::verify($path,$size,$hash,$limit);
        if(file_exists($dest)||is_link($dest)||!@rename($path,$dest))
            throw new MediaMutationException('stream_storage_unsafe');
        try {self::verify($dest,$size,$hash,$limit);return $dest;}
        catch(\Throwable $e) {@unlink($dest);throw $e;}
    }
    /** Copy an existing historical source to a private stage without buffering. */
    public static function copy(string $source,string $dest,int $size,string $hash,int $limit): void {
        self::disk(dirname($dest),$size);
        $in=@fopen($source,'rb');
        if(!$in) throw new MediaMutationException('media_read_failed');
        $out=null;$created=false;
        try {
            $out=self::create($dest);$created=true;
            if(stream_copy_to_stream($in,$out,$size+1)!==$size||!fflush($out))
                throw new MediaMutationException('media_read_failed');
            fclose($out);$out=null;
            self::verify($dest,$size,$hash,$limit);
        } catch(\Throwable $e) {
            if(is_resource($out)) fclose($out);
            if($created) @unlink($dest);throw $e;
        } finally {fclose($in);}
    }
}
