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
        $limit=MediaMutation::transferLimit($media);
        $url=$file->download_url;
        $host=self::host($url,$c['media_file_hosts']??[],($c['media_file_public_https']??false)===true);
        $ips=@gethostbynamel($host);
        if(!$ips) throw new MediaMutationException('file_dns_denied');
        foreach($ips as $ip) if(!self::publicIPv4($ip)) throw new MediaMutationException('file_dns_denied');
        // Pin an inspected IPv4 address, retaining TLS verification of the original hostname.
        // No redirects, proxies, credentials, cookies, or response decompression.
        $bytes='';$overflow=false;
        $curl=curl_init($url);
        if(!$curl) throw new MediaMutationException('file_fetch_failed');
        try {
            $configured=curl_setopt_array($curl,[
                CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_FOLLOWLOCATION=>false,
                CURLOPT_MAXREDIRS=>0,CURLOPT_PROXY=>'',CURLOPT_NOPROXY=>'*',
                CURLOPT_RESOLVE=>[$host.':443:'.$ips[0]],CURLOPT_IPRESOLVE=>CURL_IPRESOLVE_V4,
                CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>25,CURLOPT_NOSIGNAL=>true,
                CURLOPT_HTTPHEADER=>['Accept-Encoding: identity'],
                CURLOPT_HEADER=>false,CURLOPT_RETURNTRANSFER=>false,
                CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk) use (&$bytes,&$overflow,$limit): int {
                    if(strlen($bytes)+strlen($chunk)>$limit) {$overflow=true;return 0;}
                    $bytes.=$chunk;return strlen($chunk);
                },
            ]);
            if(!$configured) throw new MediaMutationException('file_fetch_failed');
            $ok=curl_exec($curl);
            if($overflow) throw new MediaMutationException('file_too_large');
            if($ok!==true||curl_getinfo($curl,CURLINFO_RESPONSE_CODE)!==200||
                curl_getinfo($curl,CURLINFO_PRIMARY_IP)!==$ips[0]||$bytes==='') throw new MediaMutationException('file_fetch_failed');
            return $bytes;
        } finally {curl_close($curl);}
    }
}
