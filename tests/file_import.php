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
echo "PASS strict attachment URL and IP policy\n";
