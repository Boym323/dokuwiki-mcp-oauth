<?php
declare(strict_types=1);
require __DIR__.'/../src/MediaMutation.php';
require __DIR__.'/../src/ToolPolicy.php';
use DokuWikiMcpOAuth\{StreamMedia,MediaFormats,MediaMutation,MediaMutationException,ToolPolicy};

function check(bool $ok,string $label): void {
    if(!$ok) throw new RuntimeException($label);
    echo "PASS ".$label."\n";
}
function denied(callable $fn,string $label): void {
    $ok=false;try {$fn();} catch(MediaMutationException|DomainException $e) {$ok=true;}
    check($ok,$label);
}
umask(0077);
$dir=sys_get_temp_dir().'/mcpoauth-stream-unit-'.bin2hex(random_bytes(12));
if(!mkdir($dir,0700)) throw new RuntimeException('fixture mkdir');
$c=['state_dir'=>$dir,'media_stream_mib'=>128,'media_stream_timeout'=>120];
try {
    check(StreamMedia::limit([],'wiki:model.stl')===0&&StreamMedia::limit($c,'wiki:model.stl')===128*1048576&&
        StreamMedia::limit($c,'wiki:model.3mf')===128*1048576&&StreamMedia::limit($c,'wiki:file.json')===0&&
        StreamMedia::limit($c,'wiki:photo.png')===0&&
        StreamMedia::limit(['media_stream_mib'=>512],'wiki:backup.backup')===StreamMedia::MAX,
        'opt-in streaming only for reviewed binary formats');
    check(StreamMedia::validSettings(0,25)&&StreamMedia::validSettings(512,180)&&
        !StreamMedia::validSettings(513,120)&&!StreamMedia::validSettings(128,181)&&
        !StreamMedia::validSettings('128',120),'strict stream settings bounds');
    denied(fn()=>StreamMedia::disk($dir,StreamMedia::MAX+1),'disk budget rejects oversized request');
    denied(fn()=>StreamMedia::path($c,'../outside'),'no caller path traversal');
    $lock=StreamMedia::acquire($c);
    denied(fn()=>StreamMedia::acquire($c),'one active download lane');
    fclose($lock);
    $nonce=bin2hex(random_bytes(32));
    $path=StreamMedia::path($c,$nonce);
    $f=StreamMedia::create($path);
    $count=intdiv(128*1048576-84,50);
    $size=84+50*$count;
    if(fwrite($f,str_repeat("\0",80).pack('V',$count))!==84||!ftruncate($f,$size)||!fflush($f)) throw new RuntimeException('fixture write');
    fclose($f);
    $sha=hash_file('sha256',$path);
    StreamMedia::verify($path,$size,$sha,128*1048576);
    MediaFormats::validateStream('stl','application/octet-stream',true,$path,$size);
    check(true,'128 MiB boundary binary STL verified under low PHP memory');
    denied(fn()=>StreamMedia::verify($path,$size,str_repeat('0',64),StreamMedia::MAX),'stage digest mismatch denied');
    denied(fn()=>StreamMedia::verify($path,$size, $sha,$size-1),'stage size limit denied');
    denied(fn()=>MediaFormats::validateStream('stl','application/octet-stream',false,$path,$size),'STL forced download remains required');
    denied(fn()=>MediaFormats::validateStream('stl','application/octet-stream',true,$path,$size-50),'STL triangle count mismatch denied');
    denied(fn()=>MediaFormats::validateStream('json','application/json',true,$path,$size),'unreviewed large text validator denied');
    chmod($path,0644);
    denied(fn()=>StreamMedia::verify($path,$size,$sha,StreamMedia::MAX),'nonprivate stage denied');
    chmod($path,0600);
    $link=$dir.'/other';
    symlink($path,$link);
    denied(fn()=>StreamMedia::verify($link,$size,$sha,StreamMedia::MAX),'symlink stage denied');
    unlink($link);
    link($path,$link);
    denied(fn()=>StreamMedia::verify($path,$size,$sha,StreamMedia::MAX),'hardlinked stage denied');
    unlink($link);
    $copy=$dir.'/copy';
    StreamMedia::copy($path,$copy,$size,$sha,StreamMedia::MAX);
    check(hash_file('sha256',$copy)===$sha&&memory_get_peak_usage(true)<32*1048576,'128 MiB disk copy with bounded peak PHP memory');
    unlink($copy);
    touch($path,time()-901);
    $lock=StreamMedia::acquire($c);
    check(!file_exists($path),'expired incoming remnant reaped only with lane lock');
    fclose($lock);
    $req=(object)['jsonrpc'=>'2.0','method'=>'tools/call','params'=>(object)['name'=>'core_uploadMedia','arguments'=>(object)['media'=>'wiki:model.stl','sha256'=>$sha]]];
    $scopes=['wiki:read','wiki:media:write'];
    denied(fn()=>ToolPolicy::assertAllowed($req,$scopes),'external upload without base64 denied');
    denied(fn()=>ToolPolicy::assertAllowed($req,$scopes,false,true),'private stage mode unavailable externally');
    ToolPolicy::assertAllowed($req,$scopes,true,true);
    $req->params->arguments->base64='eA==';
    denied(fn()=>ToolPolicy::assertAllowed($req,$scopes,true,true),'stage and base64 cannot be combined');
    unset($req->params->arguments->base64);
    $req->params->arguments->stage='/tmp/path';
    denied(fn()=>ToolPolicy::assertAllowed($req,$scopes,true,true),'arbitrary stage argument denied');
} finally {
    foreach(new DirectoryIterator($dir) as $e) if(!$e->isDot()) @unlink($e->getPathname());
    @rmdir($dir);
}
