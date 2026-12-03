<?php
declare(strict_types=1);
// Only called by the disposable CI fixture, never packaged as a web endpoint.
if(PHP_SAPI!=='cli'||$argc!==4) exit(2);
$wiki=realpath($argv[1]);
if(!$wiki||!str_contains($wiki,'mcpoauth-integration-')) exit(2);
$action=$argv[2];$archive=$argv[3];
define('DOKU_INC',$wiki.'/');
define('NOSESSION',true);
$_SERVER['HTTP_HOST']='localhost:18443';
$_SERVER['DOCUMENT_ROOT']=$wiki;
require DOKU_INC.'inc/init.php';
$root=$wiki.'/lib/plugins/mcpoauth';
require $root.'/vendor/autoload.php';
require $root.'/src/bootstrap.php';
require $root.'/src/Updater.php';
use DokuWikiMcpOAuth\{UpdateLock,Updater,UpdateException};
use function DokuWikiMcpOAuth\config;
function fixtureCheck(bool $ok,string $label): void {
    if(!$ok) throw new RuntimeException('FAIL '.$label);
    echo 'PASS '.$label.PHP_EOL;
}
UpdateLock::acquire(true,true);
$cfg=config();
$before=[];
foreach(['local.php','private.pem','public.pem','oauth.sqlite'] as $name) {
    $before[$name]=hash_file('sha256',$cfg['state_dir'].'/'.$name);
}
$pointer=hash_file('sha256',DOKU_CONF.'mcpoauth.path');
if($action==='install') {
    fixtureCheck(Updater::version()==='0.8.0','installed version before update');
    $zip=new ZipArchive();
    if($zip->open($archive,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true) throw new RuntimeException('Fixture ZIP');
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS));
    foreach($it as $file) {
        if(!$file->isFile()) continue;
        $rel=substr($file->getPathname(),strlen($root)+1);
        if($rel==='manager.dat') continue;
        $body=file_get_contents($file->getPathname());
        if($rel==='VERSION') $body="0.8.1\n";
        if($rel==='plugin.info.txt') $body=str_replace('v0.8.0','v0.8.1',$body);
        $zip->addFromString('mcpoauth/'.$rel,$body);
    }
    $zip->close();
    $sha=hash_file('sha256',$archive);
    // Simulate a dependency present in the old tree but absent from the archive.
    $obsolete=$root.'/vendor/obsolete-fixture.php';
    fixtureCheck(!file_exists($obsolete)&&file_put_contents($obsolete,'<?php /* obsolete dependency */')!==false,'create obsolete vendor fixture');
    // Simulate an interrupted native copy with a new file and a modified old one.
    try {
        Updater::applyPackage($cfg,$archive,'0.8.1',$sha,static function()use($root):void {
            file_put_contents($root.'/VERSION',"0.8.1\n");
            file_put_contents($root.'/src/fault-injection.php','fixture');
            throw new RuntimeException('synthetic installation failure');
        });
        throw new RuntimeException('Failure was not detected');
    } catch(UpdateException $e) {
        fixtureCheck($e->getMessage()==='update_restored','failed install automatically restores old code');
    }
    fixtureCheck(Updater::version()==='0.8.0'&&!file_exists($root.'/src/fault-injection.php')&&!UpdateLock::pending(),'restore removes partial changes');
    fixtureCheck(is_file($obsolete),'rollback preserves old vendor fixture');
    // A native installer may report success even with a stray executable.
    // Install the valid package, then inject an unexpected file without
    // throwing; post-install verification itself must detect and roll back.
    $injected=false;
    try {
        Updater::applyPackage($cfg,$archive,'0.8.1',$sha,static function($package)use($root,&$injected):void {
            $native=new \dokuwiki\plugin\extension\Installer(true);
            $native->installFromArchive($package,'mcpoauth');
            if(($native->getProcessed()['mcpoauth']??null)!==\dokuwiki\plugin\extension\Installer::STATUS_UPDATED)
                throw new RuntimeException('Fixture native installation failed');
            if(file_put_contents($root.'/vendor/unexpected-fixture.php','<?php /* synthetic */')===false) throw new RuntimeException('Fixture injection failed');
            $injected=true;
        });
        throw new RuntimeException('Unexpected installed file was not detected');
    } catch(UpdateException $e) {
        fixtureCheck($e->getMessage()==='update_restored','unexpected installed file triggers rollback');
    }
    fixtureCheck($injected&&Updater::version()==='0.8.0'&&!file_exists($root.'/vendor/unexpected-fixture.php')&&!UpdateLock::pending(),'unexpected file removed by verified rollback');
    Updater::applyPackage($cfg,$archive,'0.8.1',$sha);
    fixtureCheck(!file_exists($obsolete),'obsolete backed-up vendor file pruned after native install');
    fixtureCheck(Updater::version()==='0.8.1'&&Updater::previous($cfg)==='0.8.0'&&!UpdateLock::pending(),'native DokuWiki installer updated same-day version');
    try {
        Updater::applyPackage($cfg,$archive,'0.8.1',$sha);
        throw new RuntimeException('Same version reinstall accepted');
    } catch(UpdateException $e) {fixtureCheck($e->getMessage()==='update_changed','same version update rejected');}
} elseif($action==='rollback') {
    fixtureCheck(Updater::version()==='0.8.1','updated version before rollback');
    Updater::rollback($cfg);
    fixtureCheck(Updater::version()==='0.8.0'&&!UpdateLock::pending(),'manual rollback restores previous version');
    $obsolete=$root.'/vendor/obsolete-fixture.php';
    fixtureCheck(is_file($obsolete)&&file_get_contents($obsolete)==='<?php /* obsolete dependency */','rollback restores exact obsolete vendor bytes');
    fixtureCheck(unlink($obsolete),'remove disposable obsolete fixture after rollback');
} else exit(2);
foreach($before as $name=>$hash) fixtureCheck(hash_file('sha256',$cfg['state_dir'].'/'.$name)===$hash,'OAuth state unchanged: '.$name);
fixtureCheck(hash_file('sha256',DOKU_CONF.'mcpoauth.path')===$pointer,'relative config pointer unchanged');
