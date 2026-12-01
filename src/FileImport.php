<?php
declare(strict_types=1);
namespace DokuWikiMcpOAuth;

/** Fetch only an explicitly configured provider origin; never forward wiki credentials. */
final class FileImport {
    public const LIMIT=8388608;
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
    public static function host(string $url,array $hosts): string {
        $host=self::originHost($url);
        if(!in_array($host,$hosts,true)) throw new MediaMutationException('file_url_denied');
        return $host;
    }
    public static function publicIPv4(string $ip): bool {
        if(filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_GLOBAL_RANGE)===false) return false;
        // PHP global-range filters are version-dependent; explicitly exclude
        // multicast/reserved class D/E and other non-unicast edge ranges.
        $octets=explode('.',$ip);
        return (int)$octets[0]>0 && (int)$octets[0]<224;
    }
    public static function fetch(array $c,\stdClass $file): string {
        $url=$file->download_url;
        $host=self::host($url,$c['media_file_hosts']??[]);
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
                CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk) use (&$bytes,&$overflow): int {
                    if(strlen($bytes)+strlen($chunk)>self::LIMIT) {$overflow=true;return 0;}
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
