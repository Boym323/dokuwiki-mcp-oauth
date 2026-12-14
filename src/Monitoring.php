<?php
declare(strict_types=1);
namespace DokuWikiMcpOAuth;

/** Best-effort, metadata-only MCP telemetry. Never participates in authorization. */
final class Monitoring {
    public const MAX_DAY_BYTES=2097152;
    public const MAX_SECURITY_DAY_BYTES=65536;
    private const SECURITY_METHODS=['security_host_denied','security_origin_denied','security_token_denied',
        'security_oauth_exchange_denied','security_consent_denied'];
    public const DEFAULT_DAYS=30;
    public const WRITE_LOCK_WAIT_US=20000;
    private const LOCK_RETRY_US=250;
    private static ?array $context=null;
    public static function retention(array $c): int {
        $n=$c['monitor_retention_days']??self::DEFAULT_DAYS;
        // An optional separate admin setting overrides the private PHP config.
        try {
            $p=self::dir($c).'/monitor-retention.txt';
            if(file_exists($p)||is_link($p)) {
                $f=self::open($p,false);
                if(!$f) return 0;
                try {$raw=@fread($f,8);} finally {fclose($f);}
                if(!is_string($raw)||!preg_match('/^(0|[1-9][0-9]?)\n$/D',$raw)) return 0;
                $n=(int)$raw;
            }
        } catch(\Throwable) {return 0;}
        return is_int($n)&&$n>=0&&$n<=90?$n:0;
    }
    public static function begin(array $c,int $started): void {
        self::$context=null;
        if(self::retention($c)>0) self::$context=['config'=>$c,'started'=>$started,'method'=>'unknown','tool'=>'','in'=>0,'media_in'=>0,'media_out'=>0,'guard_hits'=>0];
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
    /** Numeric measurements only; no file identifiers or payloads. */
    public static function mediaIn(int $bytes): void {
        if(self::$context!==null&&$bytes>=0) self::$context['media_in']+=$bytes;
    }
    public static function mediaOut(int $bytes): void {
        if(self::$context!==null&&$bytes>=0) self::$context['media_out']+=$bytes;
    }
    public static function guardBusy(): void {
        if(self::$context!==null) self::$context['guard_hits']++;
    }
    /** Fixed rejection categories only; separate daily budget and no lock retry. */
    public static function security(array $c,string $method,int $status): void {
        if(!in_array($method,self::SECURITY_METHODS,true)) return;
        try {
            self::record($c,['ts'=>time(),'method'=>$method,'tool'=>'','outcome'=>'http_error',
                'http'=>$status,'in'=>0,'out'=>0,'ms'=>0,'media_in'=>0,'media_out'=>0,'guard_hits'=>0,'hold_ms'=>0]);
        } catch(\Throwable) {}
    }
    public static function nativeGuard(array $c,bool $acquired,int $wait,int $held=0): void {
        try {
            self::record($c,['ts'=>time(),'method'=>'native_guard','tool'=>'','outcome'=>$acquired?'ok':'guard_busy',
                'http'=>0,'in'=>0,'out'=>0,'ms'=>max(0,$wait),'media_in'=>0,'media_out'=>0,'guard_hits'=>0,'hold_ms'=>max(0,$held)]);
        } catch(\Throwable) {}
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
                'http'=>$status,'in'=>$ctx['in'],'out'=>max(0,$bytes),'ms'=>max(0,(int)((hrtime(true)-$ctx['started'])/1000000)),
                'media_in'=>$ctx['media_in'],'media_out'=>$ctx['media_out'],'guard_hits'=>$ctx['guard_hits'],'hold_ms'=>0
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
    private static function path(string $dir,string $day,bool $security=false): string {
        return $dir.'/monitor-'.($security?'security-':'').$day.'.txt';
    }
    /** Retry only a contended telemetry lock; never use a blocking flock. */
    private static function locked(string $dir,int $waitUs=0) {
        $f=self::open($dir.'/monitor.lock',true);
        if(!$f) return false;
        $deadline=hrtime(true)+$waitUs*1000;
        do {
            $wouldBlock=0;
            if(@flock($f,LOCK_EX|LOCK_NB,$wouldBlock)) return $f;
            if(!$wouldBlock||$waitUs===0) break;
            $remainingUs=intdiv(max(0,$deadline-hrtime(true)),1000);
            if($remainingUs===0) break;
            usleep(min(self::LOCK_RETRY_US,$remainingUs));
        } while(hrtime(true)<$deadline);
        fclose($f);
        return false;
    }
    /** CSRF and admin session are enforced by the caller. No OAuth rebind. */
    public static function setRetention(array $c,int $days): void {
        if($days<0||$days>90) throw new \RuntimeException('Monitoring retention invalid');
        $dir=self::dir($c);$lock=self::locked($dir);
        if(!$lock) throw new \RuntimeException('Monitoring busy');
        $tmp=null;
        try {
            $p=$dir.'/monitor-retention.txt';
            if((file_exists($p)||is_link($p))&&!self::safe($p)) throw new \RuntimeException('Monitoring storage unavailable');
            $tmp=$dir.'/monitor-setting-'.bin2hex(random_bytes(16)).'.tmp';
            $f=self::open($tmp,true);
            if(!$f) throw new \RuntimeException('Monitoring storage unavailable');
            try {
                $v=$days."\n";
                if(@fwrite($f,$v)!==strlen($v)||!@fflush($f)) throw new \RuntimeException('Monitoring storage unavailable');
            } finally {fclose($f);}
            if(!@rename($tmp,$p)) throw new \RuntimeException('Monitoring storage unavailable');
            $tmp=null;
            if($days>0) self::prune($dir,$days,time());
        } finally {if($tmp!==null) @unlink($tmp);fclose($lock);}
    }
    private static function prune(string $dir,int $days,int $now): void {
        $cutoff=gmdate('Y-m-d',$now-($days-1)*86400);
        foreach(array_merge(glob($dir.'/monitor-????-??-??.txt')?:[],glob($dir.'/monitor-security-????-??-??.txt')?:[]) as $p) {
            if(preg_match('/^monitor-(?:security-)?(\d{4}-\d{2}-\d{2})\.txt$/D',basename($p),$m)&&$m[1]<$cutoff&&self::safe($p)) @unlink($p);
        }
    }
    private static function valid(array $r): bool {
        if(array_keys($r)!==['ts','method','tool','outcome','http','in','out','ms','media_in','media_out','guard_hits','hold_ms']) return false;
        foreach(['ts','http','in','out','ms','media_in','media_out','guard_hits','hold_ms'] as $k) if(!is_int($r[$k])||$r[$k]<0) return false;
        if(in_array($r['method'],self::SECURITY_METHODS,true)) {
            return $r['tool']===''&&$r['outcome']==='http_error'&&in_array($r['http'],[400,401,403],true)&&
                $r['in']===0&&$r['out']===0&&$r['ms']===0&&$r['media_in']===0&&$r['media_out']===0&&$r['guard_hits']===0&&$r['hold_ms']===0;
        }
        return in_array($r['method'],['native_guard','unknown','initialize','ping','notifications/initialized','notifications/cancelled','tools/list','tools/call','resources/list','resources/read'],true)&&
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
            $security=in_array($r['method'],self::SECURITY_METHODS,true);
            $cap=$security?self::MAX_SECURITY_DAY_BYTES:self::MAX_DAY_BYTES;
            $lock=self::locked($dir,$security?0:self::WRITE_LOCK_WAIT_US);
            if(!$lock) return false;
            try {
                $days=self::retention($c);
                if(!$days) return false;
                self::prune($dir,$days,$now);
                $f=self::open(self::path($dir,gmdate('Y-m-d',$now),$security),true);
                if(!$f) return false;
                try {
                    $line=json_encode($r,JSON_THROW_ON_ERROR)."\n";
                    $size=fstat($f)['size'];
                    // A worker killed during append may leave an incomplete line.
                    // Separate that tail from the next record without rewriting
                    // historical bytes or exceeding the daily cap.
                    if($size>0) {
                        if(@fseek($f,-1,SEEK_END)!==0) return false;
                        $last=@fread($f,1);
                        if(!is_string($last)||strlen($last)!==1) return false;
                        if($last!=="\n") $line="\n".$line;
                    }
                    if($size+strlen($line)>$cap||@fseek($f,0,SEEK_END)!==0) return false;
                    if(@fwrite($f,$line)!==strlen($line)||!@fflush($f)) {@ftruncate($f,$size);return false;}
                    return true;
                } finally {fclose($f);}
            } finally {fclose($lock);}
        } catch(\Throwable) {return false;}
    }
    /** Bounded 7-day summary. No raw log data or arbitrary labels are returned. */
    public static function summary(array $c): array {
        $days=self::retention($c);
        $result=['days'=>min(7,$days),'retention'=>$days,'count'=>0,'errors'=>0,'guard_busy'=>0,'in'=>0,'out'=>0,'ms'=>0,'max_ms'=>0,'tools'=>[],'full_days'=>0,'media_in'=>0,'media_out'=>0,'guard_hits'=>0,'native_count'=>0,'native_busy'=>0,'native_wait'=>0,'native_max_wait'=>0,'native_hold'=>0,'security'=>array_fill_keys(self::SECURITY_METHODS,0),'security_full_days'=>0];
        if(!$days) return $result;
        $dir=self::dir($c);$lock=self::locked($dir);
        if(!$lock) throw new \RuntimeException('Monitoring busy');
        $snapshots=[];
        try {
            $days=self::retention($c);
            $result['retention']=$days;$result['days']=min(7,$days);
            if(!$days) return $result;
            self::prune($dir,$days,time());
            $now=time();
            for($i=$result['days']-1;$i>=0;$i--) {
                foreach([false,true] as $security) {
                    $p=self::path($dir,gmdate('Y-m-d',$now-$i*86400),$security);
                    if(!file_exists($p)&&!is_link($p)) continue;
                    $f=self::open($p,false);
                    if(!$f) throw new \RuntimeException('Monitoring unavailable');
                    $size=fstat($f)['size'];
                    $cap=$security?self::MAX_SECURITY_DAY_BYTES:self::MAX_DAY_BYTES;
                    if($size>$cap) {fclose($f);throw new \RuntimeException('Monitoring unavailable');}
                    $snapshots[]=[$f,$size,$security];
                }
            }
        } catch(\Throwable $e) {
            foreach($snapshots as [$f]) fclose($f);
            throw $e;
        } finally {fclose($lock);}
        // Snapshot descriptors and lengths under lock; process outside it.
        // Appends after the captured length cannot enter the summary.
        try {
            foreach($snapshots as [$f,$size,$security]) {
                $cap=$security?self::MAX_SECURITY_DAY_BYTES:self::MAX_DAY_BYTES;
                if($size>=$cap-1024) $result[$security?'security_full_days':'full_days']++;
                $remaining=$size;
                while($remaining>0&&($line=@fgets($f,min(1024,$remaining+1)))!==false) {
                        $remaining-=strlen($line);
                        if(!str_ends_with($line,"\n")) continue;
                        $r=json_decode($line,true);
                        if(!is_array($r)||!self::valid($r)||in_array($r['method'],self::SECURITY_METHODS,true)!==$security) continue;
                        if($security) {$result['security'][$r['method']]++;continue;}
                        if($r['method']==='native_guard') {
                            $result['native_count']++;
                            if($r['outcome']==='guard_busy') $result['native_busy']++;
                            $result['native_wait']+=$r['ms'];
                            $result['native_max_wait']=max($result['native_max_wait'],$r['ms']);
                            $result['native_hold']+=$r['hold_ms'];
                            continue;
                        }
                        $result['count']++;
                        if($r['outcome']!=='ok') $result['errors']++;
                        if($r['outcome']==='guard_busy') $result['guard_busy']++;
                        foreach(['in','out','ms','media_in','media_out','guard_hits'] as $k) $result[$k]+=$r[$k];
                        $result['max_ms']=max($result['max_ms'],$r['ms']);
                        $label=$r['tool']!==''?$r['tool']:$r['method'];
                        $result['tools'][$label]=($result['tools'][$label]??0)+1;
                    }
            }
        } finally {foreach($snapshots as [$f]) fclose($f);}
        arsort($result['tools']);
        return $result;
    }
}
