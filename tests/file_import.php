<?php
declare(strict_types=1);
require __DIR__.'/../src/MediaMutation.php';
require __DIR__.'/../src/FileImport.php';
use DokuWikiMcpOAuth\FileImport;
use DokuWikiMcpOAuth\MediaMutationException;

$hosts=['files.example.com'];
foreach([
    ['https://files.example.com/path?token=x',true],
    ['http://files.example.com/path',false],
    ['https://files.example.com.evil.example/path',false],
    ['https://files.example.com@evil.example/path',false],
    ['https://user@files.example.com/path',false],
    ['https://files.example.com:443/path',false],
    ['https://files.example.com/path#fragment',false],
    ['https://files.example.com\\@evil.example/path',false],
    ["https://files.example.com/path\n",false],
    ['https://127.0.0.1/path',false],
    ['https://[::1]/path',false],
    ['https://files.example.com./path',false],
] as [$url,$expected]) {
    try {FileImport::host($url,$hosts);$ok=true;}
    catch(MediaMutationException) {$ok=false;}
    if($ok!==$expected) throw new RuntimeException('file URL policy mismatch');
}
if(FileImport::originHost('https://unconfigured.example.com/path?token=secret')!=='unconfigured.example.com')
    throw new RuntimeException('origin-only probe failed');
foreach(['127.0.0.1','10.0.0.1','172.16.0.1','192.168.1.1','169.254.169.254','100.64.0.1','0.0.0.0','224.0.0.1','240.0.0.1','192.0.2.1','::1'] as $ip)
    if(FileImport::publicIPv4($ip)) throw new RuntimeException('nonpublic IP accepted: '.$ip);
if(!FileImport::publicIPv4('8.8.8.8')) throw new RuntimeException('public IPv4 denied');
foreach([
    ['https://unconfigured.example.com/path',true],
    ['http://unconfigured.example.com/path',false],
    ['https://127.0.0.1/path',false],
    ['https://[::1]/path',false],
    ['https://user@unconfigured.example.com/path',false],
    ['https://unconfigured.example.com:443/path',false],
    ['https://unconfigured.example.com/path#fragment',false],
] as [$url,$expected]) {
    try {FileImport::host($url,[],true);$ok=true;}
    catch(MediaMutationException) {$ok=false;}
    if($ok!==$expected) throw new RuntimeException('public HTTPS URL policy mismatch');
}
if(FileImport::enabled([])||FileImport::enabled(['media_file_public_https'=>'true'])||
    !FileImport::enabled(['media_file_public_https'=>true])||
    !FileImport::enabled(['media_file_hosts'=>$hosts])||
    FileImport::hostAllowed('unconfigured.example.com',['media_file_hosts'=>$hosts])||
    !FileImport::hostAllowed('unconfigured.example.com',['media_file_public_https'=>true]))
    throw new RuntimeException('origin mode mismatch');
foreach(['192.0.0.1','192.88.99.1','198.18.0.1','198.19.255.255','198.51.100.1','203.0.113.1'] as $ip)
    if(FileImport::publicIPv4($ip)) throw new RuntimeException('special-purpose IPv4 accepted');
echo "PASS strict attachment URL and IP policy\n";
echo "PASS public HTTPS is explicit; exact mode and special IP denials preserved\n";

use DokuWikiMcpOAuth\MediaMutation;
if(MediaMutation::largeMemoryBudget(-1,0)||MediaMutation::largeMemoryBudget(128*1024*1024,0)||
    MediaMutation::largeMemoryBudget(256*1024*1024,65*1024*1024)||
    !MediaMutation::largeMemoryBudget(256*1024*1024,32*1024*1024)||
    !MediaMutation::largeFormat('wiki:test.pdf')||MediaMutation::largeFormat('wiki:test.json')||
    MediaMutation::transferLimit('wiki:test.json')!==8388608||
    FileImport::LIMIT!==12582912) throw new RuntimeException('Extended file memory policy mismatch');
echo "PASS conservative extended file memory budget and format gate\n";

foreach([8388607,8388608,8388609,12582912] as $n) {
    $b=base64_encode(str_repeat('x',$n));
    if(MediaMutation::decodedSize($b)!==$n) throw new RuntimeException('Decoded size boundary mismatch');
    unset($b);
}
$oldLimit=ini_get('memory_limit');
try {
    ini_set('memory_limit','128M');
    if(MediaMutation::transferLimit('wiki:test.pdf')!==8388608) throw new RuntimeException('Low memory fallback mismatch');
} finally {ini_set('memory_limit',$oldLimit);}
echo "PASS exact Base64 decoded length boundary and low-memory import fallback\n";
