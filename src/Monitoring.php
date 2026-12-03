<?php
declare(strict_types=1);
namespace DokuWikiMcpOAuth;

/** Best-effort, metadata-only MCP telemetry. Never participates in authorization. */
final class Monitoring {
    public const MAX_DAY_BYTES=2097152;
    public const DEFAULT_DAYS=30;
    private static ?array $context=null;
    public static function retention(array $c): int {
        $n=$c['monitor_retention_days']??self::DEFAULT_DAYS;
        return is_int($n)&&$n>=0&&$n<=90?$n:0;
    }
    public static function begin(array $c,int $started): void {
        if(self::retention($c)>0) self::$context=['config'=>$c,'started'=>$started,'method'=>'unknown','tool'=>'','in'=>0];
    }
    public static function input(int $bytes,mixed $rpc=null,array $allowed=[]): void {
        if(self::$context===null) return;
        self::$context['in']=max(0,$bytes);
        if(!($rpc instanceof \stdClass)) return;
        $method=$rpc->method??null;
        if(!in_array($method,['initialize','ping','notifications/initialized','notifications/cancelled','tools/list','tools/call','resources/list','resources/read'],true)) return;
        self::$context['method']=$method;
        if($method==='tools/call'&&($rpc->params??null) instanceof \stdClass) {
            $name=$rpc->params->name??null;
            if(is_string($name)&&in_array($name,$allowed,true)) self::$context['tool']=$name;
        }
    }
    public static function outcome(array $data,int $status): string {
        if(($data['error']??null)==='media_guard_busy') return 'guard_busy';
        $result=$data['result']??null;
        $failed=is_array($result)?($result['isError']??false):($result instanceof \stdClass?($result->isError??false):false);
        if($failed===true) {
            $content=is_array($result)?($result['content']??[]):($result->content??[]);
            $first=is_array($content)?($content[0]??null):null;
            $value=is_array($first)?($first['text']??null):($first instanceof \stdClass?($first->text??null):null);
            if(is_string($value)&&($value==='media_guard_busy'||str_starts_with($value,'media_guard_busy —'))) return 'guard_busy';
            return 'tool_error';
        }
        if($status>=400) return 'http_error';
        if(isset($data['error'])) return 'rpc_error';
        return 'ok';
    }
    public static function finish(array $data,int $status,int $bytes): void {
        $ctx=self::$context;
        self::$context=null;
        if($ctx===null) return;
        try {
            self::record($ctx['config'],[
                'ts'=>time(),'method'=>$ctx['method'],'tool'=>$ctx['tool'],'outcome'=>self::outcome($data,$status),
                'http'=>$status,'in'=>$ctx['in'],'out'=>max(0,$bytes),'ms'=>max(0,(int)((hrtime(true)-$ctx['started'])/1000000))
            ]);
        } catch(\Throwable) { /* telemetry must not affect the response */ }
    }
    private static function safe(string $path): bool {
        clearstatcache(true,$path);
        $s=@lstat($path);
        return is_array($s)&&($s['mode']&0170000)===0100000&&($s['mode']&0777)===0600&&$s['nlink']===1&&
            (!function_exists('posix_geteuid')||$s['uid']===posix_geteuid());
    }
    private static function open(string $path,bool $create) {
        $f=false;
        if($create&&!file_exists($path)&&!is_link($path)) {
            $old=umask(0077);
            try {$f=@fopen($path,'x+b');} finally {umask($old);}
            if($f&&!@chmod($path,0600)) {fclose($f);return false;}
        }
        if(!$f) {
            if(!self::safe($path)) return false;
            $f=@fopen($path,$create?'r+b':'rb');
        }
        if(!$f) return false;
        $s=fstat($f);
        clearstatcache(true,$path);
        $p=@lstat($path);
        if(!self::safe($path)||!is_array($p)||!is_array($s)||$p['ino']!==$s['ino']||$p['dev']!==$s['dev']) {fclose($f);return false;}
        return $f;
    }
    private static function dir(array $c): string {
        $d=$c['state_dir']??'';
        if(!is_string($d)||$d===''||realpath($d)!==$d||!is_dir($d)||is_link($d)||(fileperms($d)&0077)!==0)
            throw new \RuntimeException('Monitoring storage unavailable');
        return $d;
    }
    private static function path(string $dir,string $day): string {return $dir.'/monitor-'.$day.'.txt';}
    private static function locked(string $dir) {
        $f=self::open($dir.'/monitor.lock',true);
        if(!$f) return false;
        if(!flock($f,LOCK_EX|LOCK_NB)) {fclose($f);return false;}
        return $f;
    }
    private static function prune(string $dir,int $days,int $now): void {
        $cutoff=gmdate('Y-m-d',$now-($days-1)*86400);
        foreach(glob($dir.'/monitor-????-??-??.txt')?:[] as $p) {
            if(preg_match('/^monitor-(\d{4}-\d{2}-\d{2})\.txt$/D',basename($p),$m)&&$m[1]<$cutoff&&self::safe($p)) @unlink($p);
        }
    }
    private static function valid(array $r): bool {
        if(array_keys($r)!==['ts','method','tool','outcome','http','in','out','ms']) return false;
        foreach(['ts','http','in','out','ms'] as $k) if(!is_int($r[$k])||$r[$k]<0) return false;
        return in_array($r['method'],['unknown','initialize','ping','notifications/initialized','notifications/cancelled','tools/list','tools/call','resources/list','resources/read'],true)&&
            is_string($r['tool'])&&($r['tool']===''||in_array($r['tool'],ToolPolicy::allowedTools(['wiki:read','wiki:write','wiki:delete','wiki:media:read','wiki:media:write']),true))&&
            in_array($r['outcome'],['ok','guard_busy','tool_error','http_error','rpc_error'],true)&&$r['http']<=599;
    }
    /** Public for tests; reject arbitrary fields and non-allowlisted names. */
    public static function record(array $c,array $r): bool {
        try {
            $days=self::retention($c);
            if(!$days||!self::valid($r)) return false;
            $now=time();
            if(abs($now-$r['ts'])>60) return false;
            $dir=self::dir($c);
            $lock=self::locked($dir);
            if(!$lock) return false;
            try {
                self::prune($dir,$days,$now);
                $f=self::open(self::path($dir,gmdate('Y-m-d',$now)),true);
                if(!$f) return false;
                try {
                    $line=json_encode($r,JSON_THROW_ON_ERROR)."\n";
                    $size=fstat($f)['size'];
                    if($size+strlen($line)>self::MAX_DAY_BYTES||fseek($f,0,SEEK_END)!==0) return false;
                    if(fwrite($f,$line)!==strlen($line)||!fflush($f)) {@ftruncate($f,$size);return false;}
                    return true;
                } finally {fclose($f);}
            } finally {fclose($lock);}
        } catch(\Throwable) {return false;}
    }
    /** Bounded 7-day summary. No raw log data or arbitrary labels are returned. */
    public static function summary(array $c): array {
        $days=self::retention($c);
        $result=['days'=>min(7,$days),'retention'=>$days,'count'=>0,'errors'=>0,'guard_busy'=>0,'in'=>0,'out'=>0,'ms'=>0,'max_ms'=>0,'tools'=>[],'full_days'=>0];
        if(!$days) return $result;
        $dir=self::dir($c);$lock=self::locked($dir);
        if(!$lock) throw new \RuntimeException('Monitoring busy');
        try {
            self::prune($dir,$days,time());
            for($i=0;$i<$result['days'];$i++) {
                $p=self::path($dir,gmdate('Y-m-d',time()-$i*86400));
                if(!file_exists($p)&&!is_link($p)) continue;
                $f=self::open($p,false);
                if(!$f) throw new \RuntimeException('Monitoring unavailable');
                try {
                    $size=fstat($f)['size'];
                    if($size>self::MAX_DAY_BYTES) throw new \RuntimeException('Monitoring unavailable');
                    if($size>=self::MAX_DAY_BYTES-1024) $result['full_days']++;
                    while(($line=fgets($f,1024))!==false) {
                        $r=json_decode($line,true);
                        if(!is_array($r)||!self::valid($r)) continue;
                        $result['count']++;
                        if($r['outcome']!=='ok') $result['errors']++;
                        if($r['outcome']==='guard_busy') $result['guard_busy']++;
                        foreach(['in','out','ms'] as $k) $result[$k]+=$r[$k];
                        $result['max_ms']=max($result['max_ms'],$r['ms']);
                        $label=$r['tool']!==''?$r['tool']:$r['method'];
                        $result['tools'][$label]=($result['tools'][$label]??0)+1;
                    }
                } finally {fclose($f);}
            }
        } finally {fclose($lock);}
        arsort($result['tools']);
        return $result;
    }
}
