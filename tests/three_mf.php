<?php
declare(strict_types=1);
require __DIR__.'/../src/MediaMutation.php';
use DokuWikiMcpOAuth\{MediaFormats,MediaMutationException};
$dir=$argv[1];
function validate3mf(string $path,bool $download=true): void {
    MediaFormats::validateStream('3mf','application/octet-stream',$download,$path,filesize($path));
}
function denied(callable $fn,string $label): void {
    try {$fn();} catch(MediaMutationException) {echo "PASS ".$label."\n";return;}
    throw new RuntimeException('Accepted '.$label);
}
$path=$dir.'/large.3mf';$hash=hash_file('sha256',$path);
validate3mf($path);
if(hash_file('sha256',$path)!==$hash||memory_get_peak_usage(true)>=32*1048576)
    throw new RuntimeException('3MF mutated or PHP peak exceeded 32 MiB');
echo "PASS 220 MiB expanded 3MF validation under 32 MiB PHP memory limit, unchanged package\n";
validate3mf($dir.'/small.3mf');
echo "PASS small 3MF with required content type and relationship\n";
denied(fn()=>validate3mf($path,false),'3MF forced download remains required');
foreach(['wrong-root','malformed','dtd','entity','wrong-type','external','missing-rel','traversal','duplicate','active','ratio','xml-dtd','symlink','crc','trailing','entries'] as $name)
    denied(fn()=>validate3mf($dir.'/'.$name.'.3mf'),'3MF rejects '.$name);
