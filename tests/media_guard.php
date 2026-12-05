<?php
declare(strict_types=1);
use DokuWikiMcpOAuth\MediaGuard;
require __DIR__.'/../src/MediaGuard.php';
require __DIR__.'/../src/MediaMutation.php';
use DokuWikiMcpOAuth\MediaMutation;
function cleanID(string $id): string {return strtolower($id);}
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
    guardCheck(!MediaMutation::destinationsConfigured([]),'empty policy stays disabled');
    guardCheck(!MediaMutation::destinationAllowed([], 'test:sample.pdf'),'empty policy denies destination');
    guardCheck(MediaMutation::destinationAllowed(['media_write_ids'=>['test:sample.pdf']], 'test:sample.pdf'),'exact ID stays supported');
    guardCheck(!MediaMutation::destinationAllowed(['media_write_ids'=>['test:sample.pdf']], 'test:other.pdf'),'exact policy rejects unlisted destination');
    guardCheck(MediaMutation::destinationAllowed(['media_write_acl_all'=>true], 'test:other.pdf'),'explicit ACL mode accepts unlisted canonical target');
    guardCheck(!MediaMutation::destinationAllowed(['media_write_acl_all'=>true], 'test:../other.pdf'),'ACL mode rejects traversal');
    guardCheck(!MediaMutation::destinationAllowed(['media_write_acl_all'=>true], 'test:other.php'),'ACL mode rejects unsafe extension');
    guardCheck(!MediaMutation::destinationAllowed(['media_write_acl_all'=>'true'], 'test:other.pdf'),'nonboolean mode does not expand policy');
    guardDenied(fn()=>MediaGuard::prepare(['media_write_acl_all'=>true]),'ACL mode blocks guard preparation');
    guardDenied(fn()=>MediaGuard::activate(['media_write_acl_all'=>true]),'ACL mode blocks guard activation');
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
    // A pre-existing coordination lock is never repaired online.
    touch(MediaGuard::path());chmod(MediaGuard::path(),0660);
    $oldInode=fileinode(MediaGuard::path());
    guardDenied(fn()=>MediaGuard::prepare([]),'invalid existing lock is not repaired');
    clearstatcache(true,MediaGuard::path());
    guardCheck(fileinode(MediaGuard::path())===$oldInode&&(fileperms(MediaGuard::path())&0777)===0660,'existing lock unchanged');
    $script='define("DOKU_CONF",$argv[1]."/"); require $argv[2]; DokuWikiMcpOAuth\\MediaGuard::beginNativeRequest();';
    $child=proc_open([PHP_BINARY,'-r',$script,$dir,__DIR__.'/../src/MediaGuard.php'],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($child)) throw new RuntimeException('CLI guard fixture failed');
    fclose($pipes[0]);$stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);
    fclose($pipes[1]);fclose($pipes[2]);$rc=proc_close($child);
    guardCheck($rc===1&&$stdout===''&&str_starts_with($stderr,'media_guard_busy'),'CLI invalid guard fails with stderr and nonzero exit');
    unlink(MediaGuard::path());
    $same=new ReflectionMethod(MediaMutation::class,'sameMediaFilesystem');
    guardCheck($same->invoke(null,$dir,$dir.'/not-created/sub/file.png'),'same-device preflight supports missing namespace without creating it');
    guardCheck(!file_exists($dir.'/not-created'),'filesystem preflight never creates a directory');
    guardCheck(!$same->invoke(null,$dir.'/missing',$dir.'/file.png'),'missing staging directory denied');
    if(is_dir('/dev/shm')&&stat('/dev/shm')['dev']!==stat($dir)['dev']) {
        guardCheck(!$same->invoke(null,$dir,'/dev/shm/mcpoauth-disposable-nonexistent/file.png'),'different-device staging denied');
    } else echo "SKIP distinct filesystem fixture unavailable\n";
    // Simulate inherited permissive ACL mode on a stranded empty marker.
    touch(MediaGuard::pendingPath());chmod(MediaGuard::pendingPath(),0660);
    $d=MediaGuard::diagnostics();
    guardCheck($d['lock']['present']===false&&$d['pending']['mode']==='0660'&&$d['pending']['regular']&&$d['pending']['empty'],'diagnostic distinguishes missing lock and mode mismatch');
    if(function_exists('posix_geteuid')) {
        guardCheck(MediaGuard::canRepairMarker(),'owned empty marker is repairable');
        file_put_contents(MediaGuard::pendingPath(),'not empty');
        guardDenied(fn()=>MediaGuard::prepare([]),'nonempty marker never repaired');
        file_put_contents(MediaGuard::pendingPath(),'');
        $alias=$dir.'/marker-alias';link(MediaGuard::pendingPath(),$alias);
        guardDenied(fn()=>MediaGuard::prepare([]),'multiply linked marker never repaired');
        unlink($alias);
        MediaGuard::prepare([]);
        guardCheck(MediaGuard::status()==='pending'&&!MediaGuard::available(),'owned marker mode repaired without enabling writes');
        // Disposable CLI fixture only, no requests yet.
        unlink(MediaGuard::path());
    } else {
        guardDenied(fn()=>MediaGuard::prepare([]),'unknown ownership prevents repair');
    }
    unlink(MediaGuard::pendingPath());
    // Simulate interruption after marker creation; no new native request has started.
    $old=umask(0077);
    try {touch(MediaGuard::pendingPath());} finally {umask($old);}
    guardCheck(MediaGuard::status()==='incomplete'&&!MediaGuard::available(),'interrupted preparation fails closed');
    if(getenv('MCP_GUARD_ACL_TEST')==='1') {
        // Linux default ACL can override umask during open(O_CREAT).
        exec('setfacl -d -m u::rwx,g::rwx,o::--- '.escapeshellarg($dir),$output,$rc);
        guardCheck($rc===0,'default ACL fixture installed');
        $probe=$dir.'/umask-probe';
        $old=umask(0077);
        try {$test=fopen($probe,'x+b');fclose($test);} finally {umask($old);}
        guardCheck((fileperms($probe)&0777)!==0600,'inherited ACL reproduces umask-only mode mismatch');
        unlink($probe);
    }
    MediaGuard::prepare([]);
    guardCheck(MediaGuard::status()==='pending'&&!MediaGuard::available(),'interrupted preparation resumes');
    if(getenv('MCP_GUARD_ACL_TEST')==='1') {
        guardCheck(MediaGuard::diagnostics()['lock']['mode']==='0600','explicit chmod secures fresh lock despite default ACL');
        // A new marker must be secured as well.
        unlink(MediaGuard::path());unlink(MediaGuard::pendingPath());
        MediaGuard::prepare([]);
        $d=MediaGuard::diagnostics();
        guardCheck($d['lock']['mode']==='0600'&&$d['pending']['mode']==='0600'&&!MediaGuard::available(),'both newly created files secured with default ACL');
    }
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
