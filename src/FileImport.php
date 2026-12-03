<?php
declare(strict_types=1);
namespace DokuWikiMcpOAuth;

/** Fetch from the selected HTTPS origin policy; never forward wiki credentials. */
final class FileImport {
    public const LIMIT=MediaMutation::LIMIT;
    public static function validHost(string $host): bool {
        return strlen($host)<=253 && preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?$/D',$host)===1;
    }
    public static function originHost(string $url): string {
        if(strlen($url)>8192||preg_match('/[\x00-\x20\x7f\\\\]/',$url)) throw new MediaMutationException('file_url_denied');
        $u=parse_url($url);
        $host=$u['host']??'';
        if(!$u||($u['scheme']??'')!=='https'||!self::validHost($host)||
            isset($u['user'])||isset($u['pass'])||isset($u['port'])||isset($u['fragment'])||
            !str_starts_with($u['path']??'','/')) throw new MediaMutationException('file_url_denied');
        return $host;
    }
    public static function enabled(array $c): bool {
        return ($c['media_file_public_https']??false)===true || !empty($c['media_file_hosts']);
    }
    public static function hostAllowed(string $host,array $c): bool {
        return self::validHost($host) && (($c['media_file_public_https']??false)===true ||
            in_array($host,$c['media_file_hosts']??[],true));
    }
    public static function host(string $url,array $hosts,bool $publicHttps=false): string {
        $host=self::originHost($url);
        if(!self::hostAllowed($host,['media_file_hosts'=>$hosts,'media_file_public_https'=>$publicHttps])) throw new MediaMutationException('file_url_denied');
        return $host;
    }
    public static function publicIPv4(string $ip): bool {
        if(filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_GLOBAL_RANGE)===false) return false;
        // PHP global-range filters are version-dependent; explicitly exclude
        // multicast/reserved class D/E and other non-unicast edge ranges.
        $octets=explode('.',$ip);
        [$a,$b,$c]=array_map('intval',array_slice($octets,0,3));
        if($a===0||$a>=224||$a===10||$a===127||
            ($a===100&&$b>=64&&$b<=127)||($a===169&&$b===254)||
            ($a===172&&$b>=16&&$b<=31)||($a===192&&$b===168)||
            ($a===192&&$b===0&&($c===0||$c===2))||
            ($a===192&&$b===88&&$c===99)||($a===198&&($b===18||$b===19))||
            ($a===198&&$b===51&&$c===100)||($a===203&&$b===0&&$c===113)) return false;
        return true;
    }
    public static function fetch(array $c,\stdClass $file,string $media): string {
        $bytes='';
        self::download($c,$file,MediaMutation::transferLimit($media),25,
            static function(string $chunk) use (&$bytes): int {$bytes.=$chunk;return strlen($chunk);});
        return $bytes;
    }
    /** The caller holds the stream lane lock; stage is private and fixed by nonce. */
    public static function fetchStream(array $c,\stdClass $file,string $media,string $nonce): array {
        $limit=StreamMedia::limit($c,$media);
        if($limit===0) throw new MediaMutationException('stream_disabled');
        StreamMedia::disk($c['state_dir'],$limit);
        $path=StreamMedia::path($c,$nonce);
        $f=StreamMedia::create($path);
        $hash=hash_init('sha256');$count=0;
        try {
            self::download($c,$file,$limit,StreamMedia::timeout($c),
                static function(string $chunk) use ($f,$hash,&$count,$c): int {
                    if(intdiv($count,8*1048576)!==intdiv($count+strlen($chunk),8*1048576)) StreamMedia::disk($c['state_dir'],0);
                    $n=fwrite($f,$chunk);
                    if($n!==strlen($chunk)) return 0;
                    hash_update($hash,$chunk);$count+=$n;return $n;
                });
            if(!fflush($f)) throw new MediaMutationException('stream_storage_unsafe');
            fclose($f);$f=null;
            $digest=hash_final($hash);
            StreamMedia::verify($path,$count,$digest,$limit);
            return ['size'=>$count,'sha256'=>$digest];
        } catch(\Throwable $e) {
            if(is_resource($f)) fclose($f);
            @unlink($path);throw $e;
        }
    }
    private static function download(array $c,\stdClass $file,int $limit,int $timeout,callable $sink): void {
        $url=$file->download_url;
        $host=self::host($url,$c['media_file_hosts']??[],($c['media_file_public_https']??false)===true);
        $ips=@gethostbynamel($host);
        if(!$ips) throw new MediaMutationException('file_dns_denied');
        foreach($ips as $ip) if(!self::publicIPv4($ip)) throw new MediaMutationException('file_dns_denied');
        // Pin an inspected IPv4 address, retaining TLS verification of the original hostname.
        // No redirects, proxies, credentials, cookies, or response decompression.
        $count=0;$overflow=false;
        $curl=curl_init($url);
        if(!$curl) throw new MediaMutationException('file_fetch_failed');
        try {
            $configured=curl_setopt_array($curl,[
                CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_FOLLOWLOCATION=>false,
                CURLOPT_MAXREDIRS=>0,CURLOPT_PROXY=>'',CURLOPT_NOPROXY=>'*',
                CURLOPT_RESOLVE=>[$host.':443:'.$ips[0]],CURLOPT_IPRESOLVE=>CURL_IPRESOLVE_V4,
                CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>$timeout,CURLOPT_NOSIGNAL=>true,
                CURLOPT_HTTPHEADER=>['Accept-Encoding: identity'],
                CURLOPT_HEADER=>false,CURLOPT_RETURNTRANSFER=>false,
                CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk) use (&$count,&$overflow,$limit,$sink): int {
                    $n=strlen($chunk);
                    if($n>$limit-$count) {$overflow=true;return 0;}
                    if($sink($chunk)!==$n) return 0;
                    $count+=$n;return $n;
                },
            ]);
            if(!$configured) throw new MediaMutationException('file_fetch_failed');
            $ok=curl_exec($curl);
            if($overflow) throw new MediaMutationException('file_too_large');
            if($ok!==true||curl_getinfo($curl,CURLINFO_RESPONSE_CODE)!==200||
                curl_getinfo($curl,CURLINFO_PRIMARY_IP)!==$ips[0]||$count===0) throw new MediaMutationException('file_fetch_failed');
        } finally {
            if(class_exists(Monitoring::class,false)) Monitoring::mediaIn($count);
            curl_close($curl);
        }
    }
}
