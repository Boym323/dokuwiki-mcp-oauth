<?php
declare(strict_types=1);
require __DIR__.'/../src/ToolPolicy.php';
require __DIR__.'/../src/Monitoring.php';
use DokuWikiMcpOAuth\Monitoring;
function check(bool $ok,string $label): void {if(!$ok) {fwrite(STDERR,"FAIL: $label\n");exit(1);}echo "PASS: $label\n";}
$dir=sys_get_temp_dir().'/mcp-monitor-'.bin2hex(random_bytes(8));
mkdir($dir,0700);
try {
    $c=['state_dir'=>$dir,'monitor_retention_days'=>2];
    $r=['ts'=>time(),'method'=>'tools/call','tool'=>'core_getPage','outcome'=>'ok','http'=>200,'in'=>123,'out'=>456,'ms'=>30,'media_in'=>0,'media_out'=>0,'guard_hits'=>0,'hold_ms'=>0];
    check(Monitoring::record($c,$r),'record fixed metadata');
    $bad=$r;$bad['tool']='secret-user-input';
    check(!Monitoring::record($c,$bad),'reject unknown tool');
    $bad=$r;$bad['token']='secret';
    check(!Monitoring::record($c,$bad),'reject arbitrary fields');
    $old=$dir.'/monitor-'.gmdate('Y-m-d',time()-3*86400).'.txt';
    file_put_contents($old,'old');chmod($old,0600);
    $r['outcome']='guard_busy';$r['ms']=40;
    check(Monitoring::record($c,$r),'second record');
    check(!file_exists($old),'prune expired file');
    $s=Monitoring::summary($c);
    check($s['count']===2&&$s['errors']===1&&$s['guard_busy']===1&&$s['in']===246&&$s['out']===912&&$s['ms']===70&&$s['max_ms']===40,'summary counters');
    check(Monitoring::outcome(['result'=>['isError'=>true,'content'=>[['text'=>'media_guard_busy — retry']]]],200)==='guard_busy','tool guard error');
    check(Monitoring::outcome(['error'=>['code'=>-32602]],200)==='rpc_error','JSON RPC error');
    $f=fopen($dir.'/monitor.lock','r+b');flock($f,LOCK_EX);
    try {
        $start=hrtime(true);
        check(!Monitoring::record($c,$r),'bounded retry under persistent lock contention');
        $elapsed=(hrtime(true)-$start)/1000000;
        check(Monitoring::WRITE_LOCK_WAIT_US===20000&&$elapsed>=15&&$elapsed<500,'retry wait budget with scheduling tolerance');
        try {Monitoring::summary($c);throw new RuntimeException('summary lock unexpectedly acquired');}
        catch(RuntimeException $e) {check($e->getMessage()==='Monitoring busy','summary remains nonblocking');}
    } finally {fclose($f);}
    check(!Monitoring::record(['state_dir'=>$dir,'monitor_retention_days'=>0],$r),'disabled');
    Monitoring::begin($c,hrtime(true));
    Monitoring::input(10,(object)['method'=>'tools/call','params'=>(object)['name'=>'core_getPage']],['core_getPage']);
    Monitoring::mediaIn(2048);Monitoring::mediaOut(30);Monitoring::guardBusy();
    Monitoring::finish([],200,20);
    Monitoring::nativeGuard($c,true,14,50);Monitoring::nativeGuard($c,false,1500);
    $s=Monitoring::summary($c);
    check($s['count']===3&&$s['media_in']===2048&&$s['media_out']===30&&$s['guard_hits']===1,'media counters');
    check($s['native_count']===2&&$s['native_busy']===1&&$s['native_wait']===1514&&$s['native_hold']===50,'native counters separate');
    $securityPath=$dir.'/monitor-security-'.gmdate('Y-m-d').'.txt';
    $securityOld=$dir.'/monitor-security-'.gmdate('Y-m-d',time()-3*86400).'.txt';
    file_put_contents($securityOld,'old');chmod($securityOld,0600);
    Monitoring::security($c,'security_token_denied',401);
    Monitoring::security($c,'security_origin_denied',403);
    Monitoring::security($c,'arbitrary-secret',403);
    Monitoring::security($c,'security_consent_denied',200);
    check(!file_exists($securityOld),'security retention');
    $s=Monitoring::summary($c);
    check($s['security']['security_token_denied']===1&&$s['security']['security_origin_denied']===1&&
        array_sum($s['security'])===2&&$s['count']===3,'fixed security categories separate');
    check(!str_contains(file_get_contents($securityPath),'arbitrary-secret')&&
        (fileperms($securityPath)&0777)===0600,'no arbitrary label and private security file');
    $lock=fopen($dir.'/monitor.lock','r+b');flock($lock,LOCK_EX);
    try {Monitoring::security($c,'security_token_denied',401);}
    finally {fclose($lock);}
    check(Monitoring::summary($c)['security']['security_token_denied']===1,'security record drops under lock contention');
    file_put_contents($securityPath,str_repeat('x',Monitoring::MAX_SECURITY_DAY_BYTES));
    Monitoring::security($c,'security_token_denied',401);
    clearstatcache(true,$securityPath);
    check(filesize($securityPath)===Monitoring::MAX_SECURITY_DAY_BYTES&&Monitoring::record($c,$r),
        'security cap independent of operation log');
    Monitoring::setRetention($c,0);
    Monitoring::security($c,'security_token_denied',401);
    check(array_sum(Monitoring::summary($c)['security'])===0,'security summary disabled');
    unlink($securityPath);
    check(Monitoring::retention($c)===0&&!Monitoring::record($c,$r),'admin disable without deleting');
    Monitoring::setRetention($c,1);
    check(Monitoring::retention($c)===1,'admin setting overrides config');
    $p=$dir.'/monitor-'.gmdate('Y-m-d').'.txt';
    check((fileperms($p)&0777)===0600,'private file mode');
    unlink($p);symlink('/dev/null',$p);
    check(!Monitoring::record($c,$r),'reject symlink');
    unlink($p);file_put_contents($p,str_repeat('x',Monitoring::MAX_DAY_BYTES));chmod($p,0600);
    check(!Monitoring::record($c,$r)&&filesize($p)===Monitoring::MAX_DAY_BYTES,'daily cap enforced');
    unlink($p);file_put_contents($p,'');chmod($p,0644);
    check(!Monitoring::record($c,$r),'reject permissive existing file');
    unlink($p);
    check(Monitoring::record($c,$r),'record before interrupted append');
    file_put_contents($p,'{"ts":',FILE_APPEND);
    check(Monitoring::record($c,$r),'append after interrupted record');
    $recovered=Monitoring::summary($c);
    check($recovered['count']===2&&$recovered['errors']===2,'partial tail cannot swallow next record');
    $other=$dir.'/other';
    link($p,$other);
    check(!Monitoring::record($c,$r),'reject hardlinked audit file');
    unlink($other);
} finally {foreach(glob($dir.'/*')?:[] as $p) unlink($p);rmdir($dir);}
