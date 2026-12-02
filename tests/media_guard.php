<?php
declare(strict_types=1);
use DokuWikiMcpOAuth\MediaGuard;
require __DIR__.'/../src/MediaGuard.php';
$dir=sys_get_temp_dir().'/mcpoauth-guard-'.bin2hex(random_bytes(12));
if(!mkdir($dir,0700)) throw new RuntimeException('fixture directory failed');
define('DOKU_CONF',$dir.'/');
function guardCheck(bool $ok,string $label): void {
    if(!$ok) throw new RuntimeException($label);
    echo "PASS ".$label."\n";
}
function guardDenied(callable $fn,string $label): void {
    $denied=false;
    try {$fn();} catch(RuntimeException) {$denied=true;}
    guardCheck($denied,$label);
}
try {
    guardCheck(MediaGuard::status()==='missing'&&!MediaGuard::available(),'unprepared guard is disabled');
    guardDenied(fn()=>MediaGuard::prepare(['media_write_ids'=>['test:sample.pdf']]),'preparation requires media writes disabled');
    guardCheck(!file_exists(MediaGuard::path())&&!file_exists(MediaGuard::pendingPath()),'denied preparation has no side effects');
    $target=$dir.'/target';
    file_put_contents($target,'unchanged');
    symlink($target,MediaGuard::pendingPath());
    guardDenied(fn()=>MediaGuard::prepare([]),'symlink marker rejected');
    guardCheck(file_get_contents($target)==='unchanged'&&is_link(MediaGuard::pendingPath()),'invalid marker never replaced');
    unlink(MediaGuard::pendingPath());
    symlink($target,MediaGuard::path());
    guardDenied(fn()=>MediaGuard::prepare([]),'symlink guard rejected');
    guardCheck(file_get_contents($target)==='unchanged'&&is_link(MediaGuard::path()),'invalid lock never replaced');
    unlink(MediaGuard::path());
    // Simulate interruption after marker creation; no new native request has started.
    $old=umask(0077);
    try {touch(MediaGuard::pendingPath());} finally {umask($old);}
    guardCheck(MediaGuard::status()==='incomplete'&&!MediaGuard::available(),'interrupted preparation fails closed');
    MediaGuard::prepare([]);
    guardCheck(MediaGuard::status()==='pending'&&!MediaGuard::available(),'interrupted preparation resumes');
    $inode=fileinode(MediaGuard::path());
    MediaGuard::prepare([]);
    guardCheck(fileinode(MediaGuard::path())===$inode,'retry retains stable lock inode');
    guardDenied(fn()=>MediaGuard::activate([]),'activation without native request lock denied');
    MediaGuard::beginNativeRequest();
    guardDenied(fn()=>MediaGuard::upgrade(),'pending guard cannot be upgraded for media access');
    MediaGuard::activate([]);
    guardCheck(MediaGuard::available()&&MediaGuard::exclusive()&&!MediaGuard::pending(),'activation requires native exclusive lock');
    guardCheck(fileinode(MediaGuard::path())===$inode&&(fileperms(MediaGuard::path())&0777)===0600,'guard retains inode and private permissions');
} finally {
    // Disposable CLI fixture only; no concurrent requests.
    foreach([MediaGuard::pendingPath(),MediaGuard::path(),$dir.'/target'] as $path)
        if(file_exists($path)||is_link($path)) unlink($path);
    rmdir($dir);
}
