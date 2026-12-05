<?php
declare(strict_types=1);
require __DIR__.'/../src/Updater.php';
use DokuWikiMcpOAuth\{Updater,UpdateException};
function check(bool $ok,string $label): void {
    if(!$ok) throw new RuntimeException('FAIL '.$label);
    echo 'PASS '.$label.PHP_EOL;
}
function denied(callable $fn,string $key,string $label): void {
    try {$fn();} catch(UpdateException $e) {check($e->getMessage()===$key,$label);return;}
    throw new RuntimeException('FAIL '.$label);
}
function release(string $v,bool $draft=false,bool $preview=true): array {
    $name='mcpoauth-v'.$v.'.zip';
    $url='https://github.com/Boym323/dokuwiki-mcp-oauth/releases/download/v'.$v.'/';
    return ['tag_name'=>'v'.$v,'draft'=>$draft,'prerelease'=>$preview,'body'=>'<script>not trusted</script>',
        'assets'=>[['name'=>$name,'state'=>'uploaded','size'=>100,'browser_download_url'=>$url.$name],
            ['name'=>$name.'.sha256','state'=>'uploaded','size'=>100,'browser_download_url'=>$url.$name.'.sha256']]];
}
$a=release('0.2.10');$b=release('0.2.9');$c=release('1.0.0',true);
check(Updater::select([$b,$c,$a])['version']==='0.2.10','semantic order, draft excluded');
check(Updater::select([$a])['preview']===true,'preview labelled');
check(Updater::select([release('0.3.0',false,false)])['preview']===false,'stable labelled');
$bad=release('9.9.9');$bad['assets'][0]['browser_download_url']='https://evil.example.invalid/a.zip';
check(Updater::select([$bad,$a])['version']==='0.2.10','foreign asset URL rejected');
$bad=release('9.9.9');array_pop($bad['assets']);
check(Updater::select([$bad])===null,'missing checksum asset rejected');
$bad=release('9.9.9');$bad['assets'][0]['size']=1000000000;
check(Updater::select([$bad])===null,'oversized asset rejected');
$bad=release('9.9.9');$bad['assets'][0]['digest']='sha1:abc';
check(Updater::select([$bad])===null,'unexpected digest rejected');
$bad=release('9.9.9');$bad['assets'][]=$bad['assets'][0];
check(Updater::select([$bad])===null,'duplicate asset rejected');
// Exercise the exact discovery logic without live GitHub or DNS in unit tests.
$discover=new ReflectionMethod(Updater::class,'discover');
$confirm=new ReflectionMethod(Updater::class,'confirmSelection');
$apiBody=new ReflectionMethod(Updater::class,'apiBody');
$verifyInstalled=new ReflectionMethod(Updater::class,'verifyInstalled');
$expected=['VERSION'=>str_repeat('a',64),'src/Updater.php'=>str_repeat('b',64)];
$verifyInstalled->invoke(null,$expected,array_reverse($expected,true)+['manager.dat'=>str_repeat('c',64)]);
check(true,'exact installed manifest permits only root installer metadata');
denied(fn()=>$verifyInstalled->invoke(null,$expected,$expected+['src/obsolete.php'=>str_repeat('c',64)]),'update_install','unexpected executable file rejected');
denied(fn()=>$verifyInstalled->invoke(null,$expected,$expected+['src/manager.dat'=>str_repeat('c',64)]),'update_install','nested manager metadata not exempt');
denied(fn()=>$verifyInstalled->invoke(null,$expected,['VERSION'=>$expected['VERSION']]),'update_install','missing installed file rejected');
denied(fn()=>$verifyInstalled->invoke(null,$expected,['VERSION'=>str_repeat('d',64),'src/Updater.php'=>$expected['src/Updater.php']]),'update_install','changed installed file rejected');
check($apiBody->invoke(null,200,'{}',true)==='{}','successful API response preserved');
check($apiBody->invoke(null,404,'',true)===null,'only tag lookup accepts HTTP 404');
denied(fn()=>$apiBody->invoke(null,404,'',false),'update_network','list 404 is an API error');
denied(fn()=>$apiBody->invoke(null,403,'',true),'update_api_denied','HTTP 403 is not missing release');
denied(fn()=>$apiBody->invoke(null,429,'',true),'update_api_denied','HTTP 429 is not missing release');
denied(fn()=>$apiBody->invoke(null,503,'',true),'update_api_unavailable','HTTP 503 is not missing release');
denied(fn()=>$apiBody->invoke(null,302,'',true),'update_network','API redirect rejected');
$listUrl='https://api.github.com/repos/Boym323/dokuwiki-mcp-oauth/releases?per_page=30';
$tagUrl='https://api.github.com/repos/Boym323/dokuwiki-mcp-oauth/releases/tags/v';
$seen=[];
$fetch=static function(array $responses)use(&$seen):callable {
    $seen=[];
    return static function(string $url,bool $allowMissing)use($responses,&$seen):?string {
        $seen[]=[$url,$allowMissing];
        if(!array_key_exists($url,$responses)) throw new RuntimeException('Unexpected network request');
        $r=$responses[$url];
        if($r instanceof Throwable) throw $r;
        return $r===null?null:json_encode($r,JSON_THROW_ON_ERROR);
    };
};
$rc=release('1.0.0-rc.1');
check(Updater::select([$rc])===null,'automatic discovery excludes RC');
check(Updater::select([$rc],true)['version']==='1.0.0-rc.1','explicit RC selection');
check(Updater::select([release('1.0.0-rc.1',false,false)],true)===null,'mislabelled RC denied');
foreach(['1.0.0-rc.0','1.0.0-rc.01','1.0.0-beta.1','1.0.0-rc.1+build','1.0.0-rc.1/../'] as $badVersion)
    check(Updater::select([release($badVersion)],true)===null,'invalid RC tag rejected');
$r=$discover->invoke(null,'0.8.2','1.0.0-rc.1',$fetch([$tagUrl.'1.0.0-rc.1'=>$rc]));
check($r['version']==='1.0.0-rc.1'&&$r['preview']===true&&count($seen)===1,'explicit RC uses exact tag');
$r=$discover->invoke(null,'1.0.0-rc.1',null,$fetch([$listUrl=>[$rc,release('0.8.2',false,false)],$tagUrl.'1.0.0'=>release('1.0.0',false,false)]));
check($r['version']==='1.0.0'&&count($seen)===2,'RC discovers stable final by exact tag');
$r=$discover->invoke(null,'1.0.0-rc.1','1.0.0-rc.2',$fetch([$tagUrl.'1.0.0-rc.2'=>release('1.0.0-rc.2')]));
check($r['version']==='1.0.0-rc.2','explicit next RC');
denied(fn()=>$discover->invoke(null,'1.0.0','1.0.0-rc.1',$fetch([])),'update_changed','stable to same-version RC downgrade denied');
$old=release('0.4.6');$new=release('0.4.7');
$r=$discover->invoke(null,'0.4.6',null,$fetch([$listUrl=>[$old],$tagUrl.'0.4.7'=>$new]));
check($r['version']==='0.4.7'&&$r['source']==='tag'&&$seen===[[$listUrl,false],[$tagUrl.'0.4.7',true]],'stale list recovered via exact next patch');
$r=$discover->invoke(null,'0.4.6',null,$fetch([$listUrl=>[$new],$tagUrl.'0.4.8'=>null]));
check($r['version']==='0.4.7'&&$r['source']==='list'&&count($seen)===2,'next patch 404 retains list candidate');
$r=$discover->invoke(null,'0.4.8',null,$fetch([$listUrl=>[$old],$tagUrl.'0.4.9'=>null]));
check($r['version']==='0.4.6'&&$seen[1][0]===$tagUrl.'0.4.9','next patch uses installed version when list stale');
$r=$discover->invoke(null,'0.4.6',null,$fetch([$listUrl=>[],$tagUrl.'0.4.7'=>$new]));
check($r['version']==='0.4.7'&&$r['source']==='tag','empty list recovered by tag');
$r=$discover->invoke(null,'0.4.6',null,$fetch([$listUrl=>[],$tagUrl.'0.4.7'=>null]));
check($r===null&&count($seen)===2,'bounded discovery with no available release');
$r=$discover->invoke(null,'0.4.999999',null,$fetch([$listUrl=>[]]));
check($r===null&&count($seen)===1,'bounded patch component cannot overflow');
$r=$discover->invoke(null,'0.4.6','0.5.0',$fetch([$tagUrl.'0.5.0'=>release('0.5.0')]));
check($r['version']==='0.5.0'&&$seen===[[$tagUrl.'0.5.0',true]],'explicit version bypasses list entirely');
denied(fn()=>$discover->invoke(null,'0.4.6','../latest',$fetch([])),'update_tag_invalid','invalid tag rejected without network');
denied(fn()=>$discover->invoke(null,'0.4.6','0.4.6',$fetch([])),'update_changed','equal version denied without network');
denied(fn()=>$discover->invoke(null,'0.4.6','0.4.5',$fetch([])),'update_changed','downgrade denied without network');
denied(fn()=>$discover->invoke(null,'0.4.6','0.4.7',$fetch([$tagUrl.'0.4.7'=>null])),'update_tag_missing','explicit 404 distinguished');
denied(fn()=>$discover->invoke(null,'0.4.6',null,$fetch([$listUrl=>[$old],$tagUrl.'0.4.7'=>new UpdateException('update_api_denied')])),'update_api_denied','rate limit never treated as missing tag');
denied(fn()=>$discover->invoke(null,'0.4.6','0.4.7',$fetch([$tagUrl.'0.4.7'=>$old])),'update_release_invalid','mismatched detail tag rejected');
denied(fn()=>$discover->invoke(null,'0.4.6','0.4.7',$fetch([$tagUrl.'0.4.7'=>release('0.4.7',true)])),'update_release_invalid','draft detail rejected');
$bad=$new;array_pop($bad['assets']);
denied(fn()=>$discover->invoke(null,'0.4.6','0.4.7',$fetch([$tagUrl.'0.4.7'=>$bad])),'update_release_invalid','incomplete tag assets rejected');
denied(fn()=>$discover->invoke(null,'0.4.6',null,static fn()=>'{invalid'),'update_api_response','malformed API JSON rejected');
denied(fn()=>$discover->invoke(null,'0.4.6',null,static fn()=>'{}'),'update_api_response','non-list API response rejected');
$r=Updater::select([$new]);$fingerprint=Updater::fingerprint($r);
$confirm->invoke(null,$r,$fingerprint);
$r['source']='tag';
$confirm->invoke(null,$r,$fingerprint);
check(true,'confirmation independent of discovery source');
$r['size']++;
denied(fn()=>$confirm->invoke(null,$r,$fingerprint),'update_changed','metadata change invalidates confirmation');
$r=Updater::select([$new]);$r['digest']='sha256:'.str_repeat('a',64);
denied(fn()=>$confirm->invoke(null,$r,$fingerprint),'update_changed','digest change invalidates confirmation');
denied(fn()=>$confirm->invoke(null,$r,''),'update_changed','missing confirmation fingerprint rejected');
$hash=str_repeat('a',64);
check(Updater::checksum($hash.'  mcpoauth-v0.2.4.zip'."\n",'mcpoauth-v0.2.4.zip')===$hash,'sha256sum format');
denied(fn()=>Updater::checksum($hash.'  wrong.zip','mcpoauth-v0.2.4.zip'),'update_checksum','wrong checksum filename');
denied(fn()=>Updater::checksum($hash.'  mcpoauth-v0.2.4.zip'."\n".$hash.'  x','mcpoauth-v0.2.4.zip'),'update_checksum','multiple checksum lines');
$dir=sys_get_temp_dir().'/mcpoauth-update-test-'.bin2hex(random_bytes(12));
mkdir($dir,0700);
try {
    $path=$dir.'/test.zip';
    $files=['VERSION'=>"0.2.4\n",'plugin.info.txt'=>"base mcpoauth\n",'admin.php'=>'test','mcp.php'=>'test','oauth.php'=>'test',
        'src/Updater.php'=>'test','src/UpdateLock.php'=>'test','vendor/autoload.php'=>'test','lang/en/lang.php'=>'test','lang/cs/lang.php'=>'test'];
    $make=static function(array $extra=[],bool $symlink=false) use($path,$files):string {
        $zip=new ZipArchive();
        if($zip->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true) throw new RuntimeException('Cannot make fixture');
        foreach($files+$extra as $n=>$body) $zip->addFromString('mcpoauth/'.$n,$body);
        if($symlink) {
            $zip->addFromString('mcpoauth/src/link','../other.php');
            $zip->setExternalAttributesName('mcpoauth/src/link',ZipArchive::OPSYS_UNIX,0120777<<16);
        }
        $zip->close();
        return hash_file('sha256',$path);
    };
    $sha=$make();
    $m=Updater::inspect($path,'0.2.4',$sha);
    check(count($m)===count($files)&&$m['VERSION']===hash('sha256',"0.2.4\n"),'valid ZIP manifest');
    denied(fn()=>Updater::inspect($path,'0.2.4',str_repeat('0',64)),'update_checksum','corrupted checksum rejected');
    denied(fn()=>Updater::inspect($path,'0.2.5',$sha),'update_archive','wrong embedded version rejected');
    $sha=$make(['../outside.php'=>'bad']);
    denied(fn()=>Updater::inspect($path,'0.2.4',$sha),'update_archive','path traversal rejected');
    $sha=$make(['src/plugin.info.txt'=>"base other\n"]);
    denied(fn()=>Updater::inspect($path,'0.2.4',$sha),'update_archive','nested extension rejected');
    $sha=$make(['action.php'=>'future native action','remote.php'=>'future native API']);
    $media=Updater::inspect($path,'0.2.4',$sha);
    check(isset($media['action.php'],$media['remote.php']),'future exact native root files accepted');
    $sha=$make(['unknown.php'=>'bad']);
    denied(fn()=>Updater::inspect($path,'0.2.4',$sha),'update_archive','other root files still denied');
    $sha=$make(['local.php'=>'private']);
    denied(fn()=>Updater::inspect($path,'0.2.4',$sha),'update_archive','unapproved root file rejected');
    $sha=$make(['src/UPDATER.PHP'=>'bad']);
    denied(fn()=>Updater::inspect($path,'0.2.4',$sha),'update_archive','case collision rejected');
    $sha=$make(['src/Updater.php/extra'=>'bad']);
    denied(fn()=>Updater::inspect($path,'0.2.4',$sha),'update_archive','file-directory collision rejected');
    $sha=$make([],true);
    denied(fn()=>Updater::inspect($path,'0.2.4',$sha),'update_archive','symlink rejected');
    if(getenv('MCP_UPDATER_NETWORK_TEST')==='1') {
        $get=new ReflectionMethod(Updater::class,'get');
        $url='https://github.com/Boym323/dokuwiki-mcp-oauth/releases/download/v0.8.2/mcpoauth-v0.8.2.zip';
        $name='mcpoauth-v0.8.2.zip';
        $expected='39d0a2a1158251f12ecacec57be2738c79a98d2e680643eb1ab7077225c55d54';
        // Test-only metadata input from the independently authenticated and checked CI baseline.
        // Without it, exercise the unchanged anonymous production API transport and fail on denial.
        $metadataFile=getenv('MCP_UPDATER_METADATA_FILE');
        if($metadataFile!==false&&$metadataFile!=='') {
            check(is_file($metadataFile)&&is_readable($metadataFile),'CI predecessor metadata file available');
            $api=file_get_contents($metadataFile,false,null,0,1048577);
            $metadataLabel='authenticated CI predecessor metadata (not anonymous API transport)';
        } else {
            $api=$get->invoke(null,'https://api.github.com/repos/Boym323/dokuwiki-mcp-oauth/releases/tags/v0.8.2',1048576,true);
            $metadataLabel='real anonymous HTTPS exact predecessor metadata';
        }
        check(is_string($api)&&strlen($api)<=1048576,'bounded predecessor metadata');
        $decoded=json_decode($api,true,512,JSON_THROW_ON_ERROR);
        check(is_array($decoded),'predecessor metadata JSON object');
        $release=Updater::select([$decoded]);
        check($release!==null&&$release['version']==='0.8.2'&&$release['preview']===false&&
            $release['digest']==='sha256:'.$expected,$metadataLabel);
        $sidecar=$get->invoke(null,$url.'.sha256',4096);
        check(Updater::checksum($sidecar,$name)===$expected,'real HTTPS predecessor checksum sidecar');
        $bytes=$get->invoke(null,$url,16*1024*1024);
        check(strlen($bytes)===$release['size']&&hash('sha256',$bytes)===$expected&&
            ($release['digest']===null||$release['digest']==='sha256:'.$expected),'real HTTPS predecessor asset and digest');
        file_put_contents($path,$bytes);
        check(count(Updater::inspect($path,'0.8.2',$expected))>0,'real downloaded predecessor inspected without installation');
        denied(fn()=>$get->invoke(null,'https://untrusted.example.invalid/fixture',4096),'update_network','foreign downloader host denied before network');
        denied(fn()=>$get->invoke(null,$url,16),'update_network','real downloader response limit enforced');
    }
} finally {if(is_file($dir.'/test.zip')) unlink($dir.'/test.zip');rmdir($dir);}
