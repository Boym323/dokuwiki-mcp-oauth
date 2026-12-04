<?php
declare(strict_types=1);
// Only the disposable CLI test fixture can invoke this.
if(PHP_SAPI!=='cli'||$argc!==6) exit(2);
$wiki=realpath($argv[1]);
if(!$wiki||!str_contains($wiki,'mcpoauth-integration-')) exit(2);
[$mode,$from,$to,$archive]=array_slice($argv,2);
define('DOKU_INC',$wiki.'/');define('NOSESSION',true);
$_SERVER['HTTP_HOST']='localhost:18443';$_SERVER['DOCUMENT_ROOT']=$wiki;
require DOKU_INC.'inc/init.php';
$root=$wiki.'/lib/plugins/mcpoauth';
require $root.'/vendor/autoload.php';
require $root.'/src/bootstrap.php';
require $root.'/src/Updater.php';
use DokuWikiMcpOAuth\{Updater,UpdateLock,UpdateException};
use function DokuWikiMcpOAuth\config;
UpdateLock::acquire(true,true);$cfg=config();
if(Updater::version()!==$from) throw new RuntimeException('Unexpected migration start');
$state=[];
foreach(['local.php','private.pem','public.pem','oauth.sqlite'] as $name)
    $state[$name]=hash_file('sha256',$cfg['state_dir'].'/'.$name);
$pointer=hash_file('sha256',DOKU_CONF.'mcpoauth.path');
try {
if($mode==='deny') {
    try {
        Updater::applyPackage($cfg,$archive,$to,hash_file('sha256',$archive));
        throw new RuntimeException('Direct upgrade should be denied by v0.3.0');
    } catch(UpdateException $e) {if($e->getMessage()!=='update_archive') throw $e;}
    $to=$from;
  } elseif($mode==='deny_rc') {
    // Published 0.8.2 rejects nonnumeric tags before network and archives
    // before native installation. Keep the two distinct failure checks.
    try {
        Updater::check($to);
        throw new RuntimeException('Old updater accepted RC tag');
    } catch(UpdateException $e) {if($e->getMessage()!=='update_tag_invalid') throw $e;}
    try {
        Updater::applyPackage($cfg,$archive,$to,hash_file('sha256',$archive));
        throw new RuntimeException('Old updater accepted RC archive');
    } catch(UpdateException $e) {if($e->getMessage()!=='update_checksum') throw $e;}
    $to=$from;
    echo "PASS published updater denies RC tag and archive before mutation\n";
} elseif($mode==='deny_restored') {
    // An old overlay updater must fail closed on a real removed dependency.
    $snapshot=static function()use($root):array {
        $files=[];
        foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS)) as $f) {
            if(!$f->isFile()||$f->isLink()) throw new RuntimeException('Unexpected fixture file');
            $files[substr($f->getPathname(),strlen($root)+1)]=hash_file('sha256',$f->getPathname());
        }
        ksort($files);return $files;
    };
    $before=$snapshot();
    try {
        Updater::applyPackage($cfg,$archive,$to,hash_file('sha256',$archive));
        throw new RuntimeException('Direct major dependency update unexpectedly accepted');
    } catch(UpdateException $e) {if($e->getMessage()!=='update_restored') throw $e;}
    if($snapshot()!==$before) throw new RuntimeException('Original code not exactly restored');
    $to=$from;
    echo "PASS old updater refuses major dependency transition and restores exact code\n";
} elseif($mode==='install') {
    Updater::applyPackage($cfg,$archive,$to,hash_file('sha256',$archive));
    if(Updater::previous($cfg)!==$from) throw new RuntimeException('Missing previous version');
} elseif($mode==='rollback') {
    Updater::rollback($cfg);
} else exit(2);
if(Updater::version()!==$to||UpdateLock::pending()) throw new RuntimeException('Migration verification failed');
foreach($state as $name=>$hash) if(hash_file('sha256',$cfg['state_dir'].'/'.$name)!==$hash)
    throw new RuntimeException('OAuth state changed: '.$name);
if(hash_file('sha256',DOKU_CONF.'mcpoauth.path')!==$pointer) throw new RuntimeException('Config pointer changed');
echo "PASS pinned migration $mode $from -> $to, OAuth state preserved\n";
} catch(\Throwable $e) {
    fwrite(STDERR,'FAIL migration '.$mode.' '.$from.' -> '.$to.': '.get_class($e).': '.$e->getMessage().PHP_EOL);
    exit(1);
}
